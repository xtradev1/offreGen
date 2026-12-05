<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Adresse\Adresse;
use OffreGen\Client\Rapprochement;
use OffreGen\Client\SaisieClient;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\SaisieRefusee;
use OffreGen\Offre\Totaux;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Onglet Clients (maquette validée par Xavier le 2026-11-12) : la liste, la fiche qui monte par-dessus,
 * et la fenêtre « Client de l'offre » (variante B). Une fiche naît quand l'artisan la crée ou confirme
 * le nom dicté ; elle ne se supprime que sans offre.
 *
 * @phpstan-import-type Client from DepotClients
 * @phpstan-import-type Offre from DepotOffres
 */
final class ClientControleur
{
    private const CHAMPS = ['nom', 'adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite', 'adresse_pays', 'telephone', 'courriel'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function liste(Request $requete): Response
    {
        $clients = $this->clients($requete)->tous();
        return new Response($this->c->twig()->render('clients.html.twig', [
            'clients' => array_map(static fn (array $k): array => $k + [
                'texte' => self::texte($k['nom'] . ' ' . self::localiteDe($k)),
                'localite' => self::localiteDe($k),
                'lettre' => mb_strtoupper(mb_substr(self::texte(Rapprochement::cleDeTri($k['nom'])), 0, 1)),
                'initiales' => mb_strtoupper(mb_substr(Rapprochement::cleDeTri($k['nom']), 0, 2)),
            ], $clients),
        ]));
    }

    /**
     * Nouvelle fiche ; avec ?offre=N, la fiche créée devient le client de cette offre. Avec &dictee=1, sur une offre
     * sans client, elle s'ouvre remplie d'après la dictée : le nom mal écrit par l'IA se corrige avant qu'elle naisse
     * (recette du 2026-11-24, MP-A19, D2 A).
     */
    public function nouveau(Request $requete): Response
    {
        $offre = $this->offreDemandee($requete, $requete->query->getString('offre'));
        $champs = array_fill_keys(self::CHAMPS, '');
        $champs['nom'] = mb_substr($requete->query->getString('nom'), 0, 190);
        $dictee = $requete->query->getString('dictee') === '1' && $offre !== null && $offre['client_id'] === null && $offre['client_dicte'] !== null;
        if ($dictee) {
            $d = self::depuisLaDictee($offre);
            $a = $d['adresse'];
            $champs = ['nom' => $d['nom'], 'adresse_rue' => $a->rue, 'adresse_numero' => $a->numero, 'adresse_npa' => $a->npa,
                       'adresse_localite' => $a->localite, 'adresse_pays' => $a->pays, 'adresse_ancienne' => $d['ancienne'] ?? '',
                       'telephone' => '', 'courriel' => ''];
        }
        return $this->fiche($requete, null, $champs, [], 200, $offre, $dictee);
    }

    /**
     * La fiche telle que la dictée la donne : le nom entendu ; le lieu découpé en champs s'il se lit (« Delémont » donne
     * 2800 Delémont), sinon gardé en texte, à reporter dans les champs.
     *
     * @param Offre $offre
     * @return array{nom: string, adresse: Adresse, ancienne: string|null}
     */
    private static function depuisLaDictee(array $offre): array
    {
        $adresse = Adresse::depuisTexte($offre['lieu_dicte']);
        return ['nom' => mb_substr((string) $offre['client_dicte'], 0, 190), 'adresse' => $adresse ?? new Adresse(),
                'ancienne' => $adresse === null ? $offre['lieu_dicte'] : null];
    }

    /**
     * Où mène le client choisi pour une offre : son PDF quand on venait de « Générer l'offre » (suite=apercu, maquette
     * 25, E6), sinon l'offre. Aucune autre valeur n'est suivie.
     *
     * @param array{id: int} $offre
     */
    private static function apresChoix(Request $requete, array $offre): string
    {
        return '/offres/' . $offre['id'] . (self::suite($requete) === 'apercu' ? '/apercu' : '');
    }

    /** suite=apercu, gardée d'une page à l'autre ; rien d'autre. */
    private static function suite(Request $requete): ?string
    {
        return $requete->request->getString('suite', $requete->query->getString('suite')) === 'apercu' ? 'apercu' : null;
    }

    public function creer(Request $requete): Response
    {
        $offre = $this->offreDemandee($requete, $requete->request->getString('offre'));
        $champs = self::champs($requete);
        // Remplie d'après la dictée (MP-A19) : un refus la réaffiche telle quelle (bandeau, lieu entendu), et le lieu qui
        // ne se découpe pas, laissé tel quel, est gardé en texte à reporter, comme le faisait « Créer la fiche » (revue, I5).
        $dictee = $offre !== null && $requete->request->getString('dictee') === '1';
        $lieu = $dictee ? mb_substr(trim($requete->request->getString('adresse_ancienne')), 0, 300) : '';
        $champs['adresse_ancienne'] = $lieu;
        try {
            $f = SaisieClient::lire($champs);
        } catch (SaisieRefusee $e) {
            return $this->fiche($requete, null, $champs, $e->erreurs, 422, $offre, $dictee);
        }
        if ($lieu !== '' && $f['adresse']->estVide()) {
            $f['ancienne'] = $lieu;
        }
        $maintenant = $this->c->horloge()->now();
        $id = $this->clients($requete)->creer($f, $maintenant);
        if ($offre !== null) {
            $this->offres($requete)->rattacherClient($offre['id'], $id, $maintenant);
            Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($f['nom']) . ' créée pour cette offre');
            return new RedirectResponse(self::apresChoix($requete, $offre), 303);
        }
        Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($f['nom']) . ' créée');
        return new RedirectResponse('/clients#k' . $id, 303);
    }

    /** @param array<string, string> $parametres */
    public function afficher(Request $requete, array $parametres): Response
    {
        $k = $this->client($requete, $parametres);
        $a = DepotClients::adresse($k);
        return $this->fiche($requete, $k, [
            'nom' => $k['nom'], 'adresse_rue' => $a->rue, 'adresse_numero' => $a->numero, 'adresse_npa' => $a->npa,
            'adresse_localite' => $a->localite, 'adresse_pays' => $a->pays,
            // Une fiche d'avant les champs séparés, que la migration n'a pas su découper : son texte, à reporter.
            'adresse_ancienne' => $a->estVide() ? ($k['adresse'] ?? '') : '',
            'telephone' => $k['telephone'] ?? '', 'courriel' => $k['courriel'] ?? '',
        ], [], 200, null);
    }

    /**
     * Enregistrement de la fiche : en JSON pour l'enregistrement au fil de la saisie, sinon retour à la liste.
     *
     * @param array<string, string> $parametres
     */
    public function modifier(Request $requete, array $parametres): Response
    {
        $k = $this->client($requete, $parametres);
        $json = str_contains((string) $requete->headers->get('Accept'), 'application/json');
        $champs = self::champs($requete);
        try {
            $f = SaisieClient::lire($champs);
        } catch (SaisieRefusee $e) {
            return $json ? new JsonResponse(['ok' => false, 'erreurs' => $e->erreurs], 422) : $this->fiche($requete, $k, $champs, $e->erreurs, 422, null);
        }
        $this->clients($requete)->modifier($k['id'], $f, $this->c->horloge()->now());
        if ($json) {
            return new JsonResponse(['ok' => true]);
        }
        Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($f['nom']) . ' enregistrée');
        return new RedirectResponse('/clients#k' . $k['id'], 303);
    }

    /** @param array<string, string> $parametres */
    public function supprimer(Request $requete, array $parametres): Response
    {
        $k = $this->client($requete, $parametres);
        if (!$this->clients($requete)->supprimer($k['id'])) {
            Flash::dire($requete, 'erreur','Ce client a des offres : sa fiche reste, pour que son nom reste sur elles.');
            return new RedirectResponse('/clients/' . $k['id'], 303);
        }
        Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($k['nom']) . ' supprimée');
        return new RedirectResponse('/clients', 303);
    }

    /**
     * « Client de l'offre » : le nom dicté à confirmer, les fiches qui lui ressemblent, puis toutes les fiches.
     *
     * @param array<string, string> $parametres
     */
    public function choixPourOffre(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $clients = $this->clients($requete)->tous();
        $proches = [];
        if ($offre['client_id'] === null && $offre['client_dicte'] !== null) {
            foreach ($clients as $k) {
                $s = Rapprochement::ressemblance($offre['client_dicte'], $k['nom']);
                if ($s >= 0.5) {
                    $proches[] = $k + ['ressemblance' => $s, 'localite' => self::localiteDe($k)];
                }
            }
            usort($proches, static fn (array $x, array $y): int => $y['ressemblance'] <=> $x['ressemblance']);
            $proches = array_slice($proches, 0, 3);
        }
        return new Response($this->c->twig()->render('offre_client.html.twig', [
            'offre' => $offre,
            'suite' => self::suite($requete),
            'proches' => $proches,
            'clients' => array_map(static fn (array $k): array => $k + [
                'localite' => self::localiteDe($k),
                'texte' => self::texte($k['nom'] . ' ' . self::localiteDe($k)),
            ], $clients),
        ]));
    }

    /**
     * Rattache l'offre à une fiche (client=N), ou crée la fiche du nom dicté (creer=1).
     *
     * @param array<string, string> $parametres
     */
    public function choisirPourOffre(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $maintenant = $this->c->horloge()->now();
        // creer=1 : plus aucun gabarit ne l'envoie depuis le 2026-11-24 (MP-A19 : la fiche s'ouvre remplie) ; gardé pour les
        // pages « Pour qui » encore gardées dans les téléphones (14 jours, sw.js), à retirer après le 2026-12-09.
        if ($requete->request->getString('creer') === '1') {
            if ($offre['client_dicte'] === null) {
                return new RedirectResponse('/offres/' . $offre['id'] . '/client', 303);
            }
            $f = self::depuisLaDictee($offre) + ['telephone' => null, 'courriel' => null];
            $id = $this->clients($requete)->creer($f, $maintenant);
            $this->offres($requete)->rattacherClient($offre['id'], $id, $maintenant);
            Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($f['nom']) . ' créée');
            return new RedirectResponse(self::apresChoix($requete, $offre), 303);
        }
        $clientId = Parametres::id(['client' => $requete->request->getString('client')], 'client');
        $k = $this->clients($requete)->parId($clientId) ?? throw new PageIntrouvable();
        $this->offres($requete)->rattacherClient($offre['id'], $k['id'], $maintenant);
        Flash::dire($requete, 'info', 'Client de l\'offre' . "\u{00A0}: " . $k['nom']);
        return new RedirectResponse(self::apresChoix($requete, $offre), 303);
    }

    /**
     * @param Client|null $k la fiche modifiée, null pour une nouvelle
     * @param array<string, string> $champs
     * @param array<string, string> $erreurs
     * @param Offre|null $offre l'offre qui recevra la nouvelle fiche
     * @param bool $dictee remplie d'après la dictée de cette offre (bandeau, lieu entendu)
     */
    private function fiche(Request $requete, ?array $k, array $champs, array $erreurs, int $code, ?array $offre, bool $dictee = false): Response
    {
        $offres = [];
        if ($k !== null) {
            $leurs = $this->clients($requete)->offres($k['id']);
            $r = $this->c->reglages(self::portee($requete))->lire();
            $lignes = $this->offres($requete)->lignesDe(array_column($leurs, 'id'));
            foreach ($leurs as $o) {
                $ro = $r->figesPour($o);
                $offres[] = $o + ['total' => Totaux::calculer($lignes[$o['id']] ?? [], $ro->tvaPourDixMille, $ro->arrondiCinqCentimes, Rabais::liste($o['rabais']))['ttc']];
            }
        }
        return new Response($this->c->twig()->render('client.html.twig', [
            'k' => $k,
            'champs' => $champs,
            'erreurs' => $erreurs,
            'offres' => $offres,
            'offre' => $offre,
            'suite' => $offre === null ? null : self::suite($requete),
            'dictee' => $dictee,
        ]), $code);
    }

    /**
     * La localité d'une fiche : celle des champs, sinon celle du texte d'avant les champs séparés.
     *
     * @param array{localite: string|null, adresse: string|null} $k
     */
    private static function localiteDe(array $k): string
    {
        return $k['localite'] ?? self::localite($k['adresse']);
    }

    /** La localité d'une adresse suisse en texte : la dernière ligne, sans le NPA. */
    public static function localite(?string $adresse): string
    {
        $lignes = array_values(array_filter(array_map('trim', explode("\n", (string) $adresse)), static fn (string $l): bool => $l !== ''));
        $derniere = $lignes === [] ? '' : $lignes[count($lignes) - 1];
        return trim((string) preg_replace('/^\d{4}\s*/', '', $derniere));
    }

    /** Texte de recherche : minuscules sans accents, comme normaliser() dans app.js. */
    private static function texte(string $s): string
    {
        $ascii = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        return $ascii instanceof \Transliterator ? (string) $ascii->transliterate($s) : mb_strtolower($s);
    }

    private static function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }

    private function clients(Request $requete): DepotClients
    {
        return $this->c->clients(self::portee($requete));
    }

    private function offres(Request $requete): DepotOffres
    {
        return $this->c->offres(self::portee($requete));
    }

    /**
     * @param array<string, string> $parametres
     * @return Client
     */
    private function client(Request $requete, array $parametres): array
    {
        return $this->clients($requete)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
    }

    /**
     * @param array<string, string> $parametres
     * @return Offre
     */
    private function offre(Request $requete, array $parametres): array
    {
        return $this->offres($requete)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
    }

    /** @return Offre|null l'offre demandée (?offre=N), à l'artisan ; aucune si le champ est vide */
    private function offreDemandee(Request $requete, string $id): ?array
    {
        return $id === '' ? null : $this->offre($requete, ['id' => $id]);
    }

    /** @return array<string, string> */
    private static function champs(Request $requete): array
    {
        $champs = [];
        foreach (self::CHAMPS as $nom) {
            $champs[$nom] = $requete->request->getString($nom);
        }
        return $champs;
    }
}
