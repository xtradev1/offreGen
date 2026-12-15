<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Adresse\Adresse;
use OffreGen\Client\Rapprochement;
use OffreGen\Client\SaisieClient;
use OffreGen\Client\Telephone;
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
    private const CHAMPS = ['nom', 'civilite', 'adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite', 'adresse_pays', 'telephone', 'courriel'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function liste(Request $requete): Response
    {
        // Refonte 2026-12 (prototype) : sur PC, la fiche du premier client s'ouvre à côté de la liste.
        $premier = $this->clients($requete)->tous()[0] ?? null;
        return $this->ecran($requete, $premier === null ? null : $this->clients($requete)->parId($premier['id']), false);
    }

    /**
     * L'écran Clients de la refonte 2026-12 (prototype, ecranClients) : la liste, et la fiche du client $k à côté sur PC
     * (seule au téléphone quand $choisi). Chaque client porte le montant de ses offres en cours (« proposé »).
     *
     * @param Client|null $k
     * @param array<string, string>|null $champs les champs de la fiche, ceux de $k par défaut
     * @param array<string, string> $erreurs
     */
    private function ecran(Request $requete, ?array $k, bool $choisi, ?array $champs = null, array $erreurs = [], int $code = 200): Response
    {
        $portee = self::portee($requete);
        $enCours = $this->c->offres($portee)->liste();
        [$totaux, $aRelire] = AccueilControleur::totauxEtARelire($this->c, $portee, $enCours);
        $etats = SuiviOffreControleur::etats($this->c, $portee, $enCours, $aRelire);
        $propose = [];
        foreach ($enCours as $o) {
            if ($o['client_id'] !== null) {
                $propose[$o['client_id']] = ($propose[$o['client_id']] ?? 0) + (int) $totaux[$o['id']];
            }
        }
        $clients = array_map(static fn (array $c): array => $c + [
            'texte' => self::texte($c['nom'] . ' ' . self::localiteDe($c)),
            'localite' => self::localiteDe($c),
            'initiales' => self::initiales($c['nom']),
            'propose' => $propose[$c['id']] ?? 0,
        ], $this->clients($requete)->tous());
        $offres = [];
        $factures = [];
        if ($k !== null) {
            ['k' => $k, 'champs' => $champs, 'offres' => $offres, 'factures' => $factures] = $this->donneesFiche($requete, $k, $champs, $etats);
        }
        return new Response($this->c->twig()->render('clients.html.twig', [
            'clients' => $clients, 'k' => $k, 'choisi' => $choisi, 'champs' => $champs ?? [], 'erreurs' => $erreurs,
            'offres' => $offres, 'factures' => $factures,
        ]), $code);
    }

    /**
     * Ce que montre la fiche d'un client, à côté de la liste (PC) comme dans la fenêtre (téléphone) : ses champs, ses
     * offres avec leur état et leur total, ses factures avec ce qui reste à payer.
     *
     * @param Client $k
     * @param array<string, string>|null $champs les champs saisis (refus), ceux de $k par défaut
     * @param array<int, \OffreGen\Offre\EtatSuivi> $etats
     * @return array{k: array<string, mixed>, champs: array<string, string>, offres: list<array<string, mixed>>, factures: list<array<string, mixed>>}
     */
    private function donneesFiche(Request $requete, array $k, ?array $champs, array $etats): array
    {
        $offres = [];
        $a = DepotClients::adresse($k);
        $champs ??= [
            'nom' => $k['nom'], 'civilite' => $k['civilite'] ?? SaisieClient::deviner($k['nom']) ?? '', 'adresse_rue' => $a->rue, 'adresse_numero' => $a->numero, 'adresse_npa' => $a->npa,
            'adresse_localite' => $a->localite, 'adresse_pays' => $a->pays,
            'adresse_ancienne' => $a->estVide() ? ($k['adresse'] ?? '') : '',
            'telephone' => Telephone::formater($k['telephone'] ?? ''), 'courriel' => $k['courriel'] ?? '',
        ];
        $libelles = ['a_relire' => ['À compléter', 'relance'], 'prete' => ['Prête', 'prete'], 'a_envoyer' => ['Prête', 'prete'],
            'a_renvoyer' => ['Modifiée', 'relance'], 'envoyee' => ['Envoyée', 'attente'], 'relancee' => ['Relancée', 'attente'],
            'a_relancer' => ['À relancer', 'relance'], 'acceptee' => ['Acceptée', 'acceptee'], 'refusee' => ['Refusée', 'refusee'],
            'classee' => ['Sans réponse', 'refusee']];
        $leurs = $this->clients($requete)->offres($k['id']);
        $portee = self::portee($requete);
        $r = $this->c->reglages($portee)->lire();
        $lignes = $this->offres($requete)->lignesDe(array_column($leurs, 'id'));
        foreach ($leurs as $o) {
            $ro = $r->figesPour($o);
            $offres[] = $o + [
                'total' => Totaux::calculer($lignes[$o['id']] ?? [], $ro->tvaPourDixMille, $ro->arrondiCinqCentimes, Rabais::liste($o['rabais']))['ttc'],
                'etat' => isset($etats[$o['id']]) ? ($libelles[$etats[$o['id']]->cle] ?? null) : null,
            ];
        }
        $ids = array_column($leurs, 'id');
        $depotFactures = $this->c->factures($portee);
        $factures = array_values(array_filter($depotFactures->liste(), static fn (array $f): bool => in_array($f['offre_id'], $ids, true)));
        // Un brouillon n'a pas encore de montant figé (ttc vide) : la fiche montre ce qui reste à payer, comme la
        // liste des factures (erreur 500 du 2026-12-11 sur le test, fiche d'un client avec une facture en brouillon).
        $lignesFactures = $depotFactures->lignesDe(array_column($factures, 'id'));
        $factures = array_map(static fn (array $f): array => $f + ['a_payer_vue' => \OffreGen\Facture\Montants::de($f, $lignesFactures[$f['id']] ?? [], $r,
            $f['statut'] === \OffreGen\Donnees\DepotFactures::BROUILLON ? $depotFactures->dejaFacture($f['offre_id']) : 0)['a_payer']], $factures);
        $k += ['initiales' => self::initiales($k['nom']), 'localite' => $a->localite !== '' ? $a->localite : self::localiteDe($k), 'npa' => $a->npa];
        return ['k' => $k, 'champs' => $champs, 'offres' => $offres, 'factures' => $factures];
    }

    /**
     * La fiche dans la fenêtre du téléphone (demande de Xavier du 14.12).
     *
     * @param Client $k
     * @param array<string, string>|null $champs
     * @param array<string, string> $erreurs
     */
    private function fenetre(Request $requete, array $k, ?array $champs = null, array $erreurs = [], int $code = 200): Response
    {
        $portee = self::portee($requete);
        $enCours = $this->c->offres($portee)->liste();
        $etats = SuiviOffreControleur::etats($this->c, $portee, $enCours, AccueilControleur::totauxEtARelire($this->c, $portee, $enCours)[1]);
        return new Response($this->c->twig()->render('client_fiche.html.twig',
            $this->donneesFiche($requete, $k, $champs, $etats) + ['erreurs' => $erreurs]), $code);
    }

    /**
     * La fenêtre du téléphone ajoute fenetre=1 à ce qu'elle envoie (app.js, fichesEnFenetre ; un champ et pas un en-tête :
     * l'envoi passe par la file de fluide.js) : après un enregistrement, elle reçoit la fiche faite pour elle, au lieu de
     * l'écran Clients entier (titre « Clients », en-tête noir, carte dans la fenêtre, vus par Xavier le 14.12).
     */
    private static function enFenetre(Request $requete): bool
    {
        return $requete->request->getString('fenetre') === '1';
    }

    /** L'adresse de la fiche $id : celle de la fenêtre quand la demande en vient. */
    private static function versLaFiche(Request $requete, int $id): string
    {
        return '/clients/' . $id . (self::enFenetre($requete) ? '/fiche' : '');
    }

    /** Deux lettres pour la pastille : les initiales des deux premiers mots, civilités ignorées. */
    private static function initiales(string $nom): string
    {
        $mots = array_values(array_filter(preg_split('/[\s,]+/u', Rapprochement::cleDeTri($nom)) ?: [], static fn (string $m): bool => $m !== ''));
        $ini = implode('', array_map(static fn (string $m): string => mb_substr($m, 0, 1), array_slice($mots, 0, 2)));
        return mb_strtoupper(mb_strlen($ini) >= 2 ? $ini : mb_substr(Rapprochement::cleDeTri($nom), 0, 2));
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
        $champs['civilite'] = SaisieClient::deviner($champs['nom']) ?? '';
        $dictee = $requete->query->getString('dictee') === '1' && $offre !== null && $offre['client_id'] === null && $offre['client_dicte'] !== null;
        if ($dictee) {
            $d = self::depuisLaDictee($offre);
            $a = $d['adresse'];
            $champs = ['nom' => $d['nom'], 'civilite' => SaisieClient::deviner($d['nom']) ?? '', 'adresse_rue' => $a->rue, 'adresse_numero' => $a->numero, 'adresse_npa' => $a->npa,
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
        // La fiche créée s'ouvre. Avant, la liste surlignait le nouveau client et le panneau montrait le premier de la
        // liste : un téléphone tapé là partait sur le mauvais client (visite du 2026-12-11).
        return new RedirectResponse(self::versLaFiche($requete, $id), 303);
    }

    /** @param array<string, string> $parametres */
    public function afficher(Request $requete, array $parametres): Response
    {
        // Refonte 2026-12 : la fiche dans l'écran Clients (prototype), seule au téléphone.
        return $this->ecran($requete, $this->client($requete, $parametres), true);
    }

    /** @param array<string, string> $parametres */
    public function ficheEnFenetre(Request $requete, array $parametres): Response
    {
        return $this->fenetre($requete, $this->client($requete, $parametres));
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
            if ($json) {
                return new JsonResponse(['ok' => false, 'erreurs' => $e->erreurs], 422);
            }
            return self::enFenetre($requete) ? $this->fenetre($requete, $k, $champs, $e->erreurs, 422) : $this->ecran($requete, $k, true, $champs, $e->erreurs, 422);
        }
        // Un formulaire qui n'envoie pas la civilité (un écran d'avant le 15.12) la laisse telle quelle.
        if (!$requete->request->has('civilite')) {
            $f['civilite'] = $k['civilite'];
        }
        $this->clients($requete)->modifier($k['id'], $f, $this->c->horloge()->now());
        if ($json) {
            // Le téléphone revient dans son format unique (D-0211) : le champ le montre aussitôt.
            return new JsonResponse(['ok' => true, 'champs' => ['telephone' => $f['telephone'] ?? '']]);
        }
        Flash::dire($requete, 'info', 'Fiche ' . Flash::cite($f['nom']) . ' enregistrée');
        return new RedirectResponse(self::versLaFiche($requete, $k['id']), 303);
    }

    /** @param array<string, string> $parametres */
    public function supprimer(Request $requete, array $parametres): Response
    {
        $k = $this->client($requete, $parametres);
        if (!$this->clients($requete)->supprimer($k['id'])) {
            Flash::dire($requete, 'erreur','Ce client a des offres : sa fiche reste, pour que son nom reste sur elles.');
            return new RedirectResponse(self::versLaFiche($requete, $k['id']), 303);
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
