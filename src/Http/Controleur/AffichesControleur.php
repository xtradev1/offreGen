<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Affiche\Affiches;
use OffreGen\Affiche\Codes;
use OffreGen\Compte\EssaisSite;
use OffreGen\Compte\Role;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le suivi des affiches (docs/plans/2026-12-11_affiches-qr) : le scan d'une affiche, les étapes d'une visite, le suivi
 * dans l'administration.
 */
final class AffichesControleur
{
    /** Les étapes d'un parcours, dans l'ordre, et leur libellé (étapes validées, D-0262). */
    public const ETAPES = [
        'scan' => 'Scan', 'page' => 'Page de vente', 'essai' => 'Essai ouvert', 'micro' => 'Micro accordé', 'micro_refuse' => 'Micro refusé',
        'dictee' => 'Dictée envoyée', 'offre' => "Offre d'essai affichée", 'metier' => 'Métier choisi', 'courriel' => 'Courriel donné',
        'compte' => 'Compte créé', 'premiere' => 'Première offre', 'abonnement' => 'Abonnement payé',
    ];

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Le code d'une affiche, lu par un appareil photo. Un membre de l'équipe connecté voit l'écran de remise (D-0251,
     * variante B de la maquette, D-0262) ; tout autre visiteur part vers la page de vente. Le scan de l'équipe ne compte
     * pas dans les chiffres.
     *
     * @param array<string, string> $p
     */
    public function ouvrir(Request $requete, array $p): Response
    {
        $code = Codes::normaliser($p['code']);
        if ($this->membre($requete)) {
            if ($code === null || $this->c->depotAffiches()->affiche($code) === null) {
                throw new PageIntrouvable();
            }
            return $this->ecranRemise($code, $requete->query->getBoolean('nouveau'));
        }
        $jeton = $code === null ? null : $this->c->parcours()->ouvrir($code, $requete->headers->get('User-Agent'));
        $reponse = new RedirectResponse($jeton === null ? '/' : '/?p=' . $jeton, 302);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /** @param array<string, string> $p */
    public function remettre(Request $requete, array $p): Response
    {
        $code = Codes::normaliser($p['code']) ?? throw new PageIntrouvable();
        $lieu = $requete->request->getString('lieu');
        $saisie = ['nom' => $requete->request->getString('nom'), 'localite' => $requete->request->getString('localite')];
        try {
            $remise = $this->c->affiches()->remettre($code, ctype_digit($lieu) ? (int) $lieu : null, $saisie['nom'], $saisie['localite'], $this->acteur());
        } catch (\InvalidArgumentException $e) {
            return $this->ecranRemise($code, true, $e->getMessage(), $saisie, 422);
        }
        if ($remise === null) {
            throw new PageIntrouvable();
        }
        if ($remise['deja']) {
            Flash::dire($requete, 'info', 'Déjà remise à ' . $remise['nom'] . '.');
        } else {
            Flash::dire($requete, 'annuler', ['action' => '/a/' . $code . '/remise/' . $remise['remise'] . '/annuler', 'texte' => 'Remise à ' . $remise['nom'] . '.']);
        }
        return new RedirectResponse('/a/' . $code, 303);
    }

    /** @param array<string, string> $p */
    public function annuler(Request $requete, array $p): Response
    {
        $code = Codes::normaliser($p['code']) ?? throw new PageIntrouvable();
        $annulee = ctype_digit($p['remise']) && $this->c->affiches()->annulerRemise($code, (int) $p['remise']);
        Flash::dire($requete, $annulee ? 'info' : 'erreur', $annulee ? 'Remise annulée.' : 'Cette remise ne peut plus être annulée.');
        return new RedirectResponse('/a/' . $code, 303);
    }

    /** @param array{nom: string, localite: string} $saisie */
    private function ecranRemise(string $code, bool $nouveau, ?string $erreur = null, array $saisie = ['nom' => '', 'localite' => ''], int $statut = 200): Response
    {
        $depot = $this->c->depotAffiches();
        $affiche = $depot->affiche($code) ?? throw new PageIntrouvable();
        return $this->page('admin/affiche_remise.html.twig', ['titre' => 'Affiche ' . $code, 'code' => $code, 'actuel' => $depot->lieuActuel($affiche['id']),
            'lieux' => $depot->lieux(), 'nouveau' => $nouveau, 'erreur' => $erreur, 'saisie' => $saisie, 'max_nom' => Affiches::NOM_MAX, 'max_localite' => Affiches::LOCALITE_MAX], $statut);
    }

    /**
     * Un membre de l'équipe connecté. Sur cette route publique, le noyau ne pose ni le compte ni le rôle : posés ici, ils
     * servent au cadre des pages d'administration.
     */
    private function membre(Request $requete): bool
    {
        $garde = $this->c->garde();
        $artisan = $garde->artisan($requete);
        $role = $artisan === null ? null : $garde->role($artisan);
        if ($artisan === null || $role === null) {
            return false;
        }
        $requete->attributes->set('_artisan', $artisan);
        $requete->attributes->set('_role', $role);
        return true;
    }

    /** Une étape signalée par la page de vente ; 204 dans tous les cas : rien ne dit si le jeton existe. */
    public function etape(Request $requete): Response
    {
        $this->c->parcours()->noterEtape($requete->request->getString('p'), $requete->request->getString('etape'));
        return new Response('', 204);
    }

    /** Les affiches, lieu par lieu (variante A, D-0262) : combien d'affiches, de scans, d'essais, de courriels, de comptes, d'abonnés. */
    public function tableau(): Response
    {
        $suivi = $this->c->depotParcours();
        $chiffres = $suivi->chiffresParLieu();
        $affiches = $suivi->affichesParLieu();
        $zero = ['scans' => 0, 'essais' => 0, 'courriels' => 0, 'comptes' => 0, 'abonnes' => 0];
        $lieux = array_map(static fn (array $l): array => $l + ['affiches' => $affiches[$l['id']] ?? 0] + ($chiffres[$l['id']] ?? $zero), $this->c->depotAffiches()->lieux());
        $total = $this->c->depotParcours()->nombreAffiches();
        $sans = ['affiches' => $total - array_sum($affiches)] + ($chiffres['sans'] ?? $zero);
        $somme = ['affiches' => $total];
        foreach (array_keys($zero) as $cle) {
            $somme[$cle] = array_sum(array_column($lieux, $cle)) + $sans[$cle];
        }
        return $this->page('admin/affiches.html.twig', ['titre' => 'Affiches', 'lieux' => $lieux, 'sans' => $sans, 'total' => $somme]);
    }

    /** @param array<string, string> $p */
    public function lieu(array $p): Response
    {
        $lieu = ctype_digit($p['id']) ? $this->c->depotAffiches()->lieu((int) $p['id']) : null;
        if ($lieu === null) {
            throw new PageIntrouvable();
        }
        $suivi = $this->c->depotParcours();
        $entonnoir = $suivi->entonnoir($lieu['id']);
        $etapes = [];
        foreach (self::ETAPES as $cle => $libelle) {
            if ($cle !== 'micro_refuse') {
                $etapes[] = ['libelle' => $libelle, 'n' => $entonnoir[$cle] ?? 0];
            }
        }
        $parcours = array_map(fn (array $x): array => $x + ['qui' => self::qui($x['entreprise'], $x['courriel']), 'jusqua' => self::ETAPES[$x['derniere']] ?? $x['derniere'],
            'duree' => $x['derniere_le'] === $x['commence_le'] ? null : self::duree($x['commence_le'], $x['derniere_le'])], $suivi->parcoursDuLieu($lieu['id']));
        return $this->page('admin/affiches_lieu.html.twig', ['titre' => $lieu['nom'], 'lieu' => $lieu, 'etapes' => $etapes, 'parcours' => $parcours,
            'affiches' => $suivi->affichesDuLieu($lieu['id'])]);
    }

    /** @param array<string, string> $p */
    public function parcours(array $p): Response
    {
        $frise = ctype_digit($p['id']) ? $this->c->depotParcours()->frise((int) $p['id']) : null;
        if ($frise === null) {
            throw new PageIntrouvable();
        }
        $lieu = $frise['lieu_id'] === null ? null : $this->c->depotAffiches()->lieu($frise['lieu_id']);
        $faites = array_column($frise['etapes'], 'etape');
        $lignes = [];
        foreach ($frise['etapes'] as $i => $e) {
            $lignes[] = ['libelle' => self::ETAPES[$e['etape']] ?? $e['etape'], 'detail' => $e['detail'], 'le' => $e['le'],
                'ecart' => $i === 0 ? null : self::duree($frise['etapes'][$i - 1]['le'], $e['le'])];
        }
        $reste = [];
        foreach (self::ETAPES as $cle => $libelle) {
            if (!in_array($cle, $faites, true) && !($cle === 'micro' && in_array('micro_refuse', $faites, true)) && !($cle === 'micro_refuse')) {
                $reste[] = $libelle;
            }
        }
        $resume = null;
        if (count($frise['etapes']) >= 2) {
            $dernier = $frise['etapes'][count($frise['etapes']) - 1];
            $resume = ['jusqua' => self::ETAPES[$dernier['etape']] ?? $dernier['etape'], 'duree' => self::duree($frise['etapes'][0]['le'], $dernier['le'])];
        }
        return $this->page('admin/affiches_parcours.html.twig', ['titre' => self::qui($frise['entreprise'], $frise['courriel']), 'frise' => $frise, 'lieu' => $lieu,
            'lignes' => $lignes, 'reste' => $reste, 'resume' => $resume]);
    }

    /** Qui : le nom de l'entreprise du compte, sinon le courriel donné, sinon personne de connu. */
    public static function qui(?string $entreprise, ?string $courriel): string
    {
        if ($entreprise !== null && $entreprise !== '' && $entreprise !== EssaisSite::ENTREPRISE_PROVISOIRE) {
            return $entreprise;
        }
        return $courriel ?? 'Anonyme';
    }

    /** L'écart entre deux heures de la base : « même minute », « 4 min », « 2 h 5 min », « 3 jours ». */
    public static function duree(string $debut, string $fin): string
    {
        $minutes = intdiv((new \DateTimeImmutable($fin, new \DateTimeZone('UTC')))->getTimestamp() - (new \DateTimeImmutable($debut, new \DateTimeZone('UTC')))->getTimestamp(), 60);
        if ($minutes < 1) {
            return 'même minute';
        }
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        if ($minutes < 1440) {
            return intdiv($minutes, 60) . ' h' . ($minutes % 60 > 0 ? ' ' . ($minutes % 60) . ' min' : '');
        }
        $jours = intdiv($minutes, 1440);
        return $jours . ($jours > 1 ? ' jours' : ' jour');
    }

    /**
     * « Préparer des affiches » (écran validé, D-0265) et les lots déjà faits.
     *
     * @param array{nombre: string, format: string}|null $saisie
     */
    public function lots(?string $erreur = null, ?array $saisie = null, int $code = 200): Response
    {
        $depot = $this->c->depotAffiches();
        $lots = array_map(static fn (array $l): array => $l + ['codes' => $depot->codesDuLot($l['id'])], $depot->lots());
        return $this->page('admin/affiches_lots.html.twig', ['titre' => 'Préparer des affiches', 'lots' => $lots, 'erreur' => $erreur,
            'saisie' => $saisie ?? ['nombre' => '20', 'format' => 'A4'], 'max' => Affiches::LOT_MAX], $code);
    }

    public function preparer(Request $requete): Response
    {
        $saisie = ['nombre' => $requete->request->getString('nombre'), 'format' => $requete->request->getString('format')];
        $nombre = ImportControleur::entier($saisie['nombre'], 1, Affiches::LOT_MAX);
        if ($nombre === null) {
            return $this->lots('Un nombre entre 1 et ' . Affiches::LOT_MAX . '.', $saisie, 422);
        }
        if (!in_array($saisie['format'], Affiches::FORMATS, true)) {
            return $this->lots('Choisissez A4 ou A3.', $saisie, 422);
        }
        $lot = $this->c->affiches()->preparerLot($nombre, $saisie['format'], $this->acteur());
        return new RedirectResponse('/admin/affiches/lots/' . $lot, 303);
    }

    /** @param array<string, string> $p */
    public function lot(array $p): Response
    {
        $lot = ctype_digit($p['id']) ? $this->c->depotAffiches()->lot((int) $p['id']) : null;
        if ($lot === null) {
            throw new PageIntrouvable();
        }
        return $this->page('admin/affiches_lot.html.twig', ['titre' => $lot['nombre'] . ' affiche' . ($lot['nombre'] > 1 ? 's' : '') . ' prête' . ($lot['nombre'] > 1 ? 's' : ''), 'lot' => $lot]);
    }

    /**
     * Le PDF du lot, une page par code, téléchargé (impression X : taille exacte du format, D-0265).
     *
     * @param array<string, string> $p
     */
    public function pdf(array $p): Response
    {
        $lot = ctype_digit($p['id']) ? $this->c->depotAffiches()->lot((int) $p['id']) : null;
        if ($lot === null) {
            throw new PageIntrouvable();
        }
        $pdf = $this->c->pdfAffiches()->lot($this->c->depotAffiches()->codesDuLot($lot['id']), $lot['format'], $this->c->parametre('APP_URL', 'http://localhost:8000'));
        $nom = 'affiches-dicta-' . substr($lot['cree_le'], 0, 10) . '-' . $lot['format'] . '.pdf';
        return new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $nom . '"', 'Cache-Control' => 'no-store']);
    }

    /**
     * Même cadre que les pages d'AdminControleur : rôle, demandes d'appel en attente sur l'onglet, rien dans le cache.
     *
     * @param array<string, mixed> $vars
     */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        $role = $this->c->garde()->roleCourant() ?? throw new \LogicException("Route d'administration sans rôle.");
        $vars += ['role' => $role, 'actif' => 'plus', 'appels_en_attente' => $this->c->depotAppels()->nombreARappeler(new PorteeEquipe($this->acteur(), $role !== Role::Commercial))];
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    private function acteur(): int
    {
        return $this->c->garde()->artisanCourant() ?? throw new \LogicException("Route d'administration sans compte.");
    }
}
