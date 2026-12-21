<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Prorata;
use OffreGen\Compte\CodePromo;
use OffreGen\Compte\Parrainage;
use OffreGen\Compte\BilanGratuit;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\Portee;
use OffreGen\Facture\SectionPaiement;
use OffreGen\Http\Conflit;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\PayrexxRefus;
use OffreGen\Paiement\RattrapagePayrexx;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'abonnement d'un compte gratuit (docs/plans/2026-12-06_parcours-achat, SPEC A et B) : la fenêtre d'abonnement, la
 * demande, l'écran de la facture, son PDF, l'annulation. Tant que Payrexx n'est pas là, le paiement est une QR-facture.
 *
 * Seul un compte gratuit (CompteGratuit::est) prend un abonnement : tout autre compte va aux formules. Sans VENTE_IBAN
 * (FactureAbonnement::venteOuverte), rien ne se crée : la fenêtre propose un appel.
 *
 * @phpstan-import-type LigneAbonnement from \OffreGen\Donnees\DepotAbonnements
 */
final class AbonnementControleur
{
    /**
     * Limites par compte (revue du 6 décembre, correction 2) : chaque demande envoie deux courriels et un PDF, chaque
     * téléchargement rend le PDF. Les demandes se comptent dans la table (une nouvelle session n'y change rien) ; les PDF
     * dans la session, comme les appels au registre d'AdresseControleur. symfony/rate-limiter n'est pas installé : il
     * demanderait aussi un stockage partagé (symfony/cache), deux dépendances pour deux compteurs.
     */
    public const DEMANDES_PAR_JOUR = 3;
    /** Pages de paiement Payrexx ouvertes par compte et par jour : une page abandonnée se rouvre, sans fin. */
    public const TENTATIVES_PAYREXX_PAR_JOUR = 10;
    private const JETON_RETOUR = 'payrexx_retour';
    public const PDF_PAR_HEURE = 30;

    /** La formule achetée : Solo, ou Équipe (comptes Équipe, lot 5) ; posée à l'entrée de chaque action. */
    private string $formule = 'solo';
    /** L'adresse IP de la requête en cours, pour le frein du champ du code (parrainage, SPEC P13). */
    private string $adresseIp = '0.0.0.0';
    /** Le témoin du lien d'un parrain a été lu pour ce compte : la réponse l'efface (revue du 21 décembre 2026). */
    private bool $temoinLu = false;
    /** Le passage de Solo à Équipe en cours (lot 6) : un refus de Payrexx ramène à l'écran Abonnement. */
    private bool $passage = false;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** ?formule= ou le champ formule : une formule qui se prend en ligne, Solo sinon. */
    private static function formuleDe(string $valeur): string
    {
        return in_array($valeur, Abonnement::EN_LIGNE, true) ? $valeur : 'solo';
    }

    /** La fenêtre d'abonnement, ?rythme=mois (par défaut) ou an. Un abonnement qui court ramène à sa facture (SPEC A6). */
    public function nouveau(Request $requete): Response
    {
        $this->formule = self::formuleDe($requete->query->getString('formule'));
        $this->adresseIp = $requete->getClientIp() ?? '0.0.0.0';
        $id = $requete->attributes->getInt('_artisan');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if ($this->enCours($id) !== null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $rythme = $requete->query->getString('rythme');
        // Le code voyage dans l'adresse (?code=) : la fenêtre marche sans JavaScript, comme le choix du rythme. Sans code
        // ni « Retirer » (?saisir=1), le code par défaut du compte est repris : celui du commercial qui l'a amené (D-0538).
        $saisi = CodePromo::propre($requete->query->getString('code'));
        $soumis = $requete->query->has('code');
        if (!$soumis && !$requete->query->has('saisir')) {
            $saisi = $this->codeParDefaut($requete, $id, isset(Abonnement::MOIS[$rythme]) ? $rythme : 'mois');
            $soumis = $saisi !== '';
        }
        $reponse = $this->fenetre(isset(Abonnement::MOIS[$rythme]) ? $rythme : 'mois', null, 200, $saisi, true, $id, $soumis);
        if ($this->temoinLu) {
            // Lu une fois, le témoin part : il ne passe pas au compte suivant du même appareil, et ne se relit pas en boucle.
            $reponse->headers->clearCookie(ParrainageControleur::TEMOIN, '/', null,
                $requete->isSecure() || str_starts_with($this->c->parametre('APP_URL'), 'https://'), true, Cookie::SAMESITE_LAX);
        }
        return $reponse;
    }

    public function creer(Request $requete): Response
    {
        $this->formule = self::formuleDe($requete->request->getString('formule'));
        $this->adresseIp = $requete->getClientIp() ?? '0.0.0.0';
        $id = $requete->attributes->getInt('_artisan');
        $rythme = $requete->request->getString('rythme');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if (!isset(Abonnement::MOIS[$rythme])) {
            return $this->fenetre('mois', 'Choisissez au mois ou à l\'année.', 422);
        }
        // Le code est relu au moment de payer : entre l'affichage et le clic, il a pu être arrêté.
        $saisi = CodePromo::propre($requete->request->getString('code'));
        $reduction = null;
        $parrain = null;
        if ($saisi !== '' && ($this->c->payrexxSimule() || $this->c->payrexx() !== null)) {
            // La saisie fermée par le frein (SPEC P13) : la fenêtre le dit, le code n'est pas lu.
            if ($this->tropDEssais($id)) {
                return $this->fenetre($rythme, null, 429, $saisi, true, $id, true);
            }
            $lu = $this->codePour($saisi, null, false, $id, Abonnement::montant($this->formule, $rythme), $rythme);
            if ($lu['refus'] !== null) {
                return $this->fenetre($rythme, null, 422, $saisi, true, $id, true);
            }
            $reduction = $lu['reduction'];
            $parrain = $lu['parrain'];
        }
        // Sans code : un parrain qui s'abonne prend les mois qu'il a acquis (parrainage, SPEC P8).
        if ($reduction === null && ($this->c->payrexxSimule() || $this->c->payrexx() !== null)) {
            $reduction = $this->c->parrainages()->reductionEnAttente($id, Abonnement::montant($this->formule, $rythme), $rythme,
                \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        }
        if ($this->c->payrexxSimule()) {
            return $this->creerSimule($id, $rythme, false, $reduction, null, $parrain);
        }
        $payrexx = $this->c->payrexx();
        if ($payrexx !== null) {
            return $this->creerPayrexx($requete, $id, $rythme, $payrexx, false, $reduction, null, $parrain);
        }
        $facture = $this->c->factureAbonnement();
        if (!$facture->venteOuverte()) {
            return new RedirectResponse('/abonnement/nouveau', 303);
        }
        if ($this->enCours($id) !== null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $portee = new Portee($id);
        $depot = $this->c->abonnements($portee);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($depot->demandesDepuis($maintenant->modify('-24 hours')) >= self::DEMANDES_PAR_JOUR) {
            return $this->fenetre($rythme, "Trois demandes d'abonnement en un jour\u{00A0}: réessayez demain.", 429);
        }
        // La garantie de 30 jours se rappelle tant que le compte n'a jamais payé (SPEC A7, B5).
        $premier = $depot->premierPaiement() === null;
        try {
            $abonnement = $depot->ouvrir($this->formule, $rythme, $maintenant, $facture->iban());
        } catch (\DomainException) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->c->droitDeDicter()->oublier();
        $compte = $this->c->artisans()->parId($id) ?? throw new PageIntrouvable();
        $reglages = $this->c->reglages($portee)->lire();
        $courriels = $this->c->courrielsAbonnement();
        // Le PDF et les deux courriels après la réponse : l'artisan voit sa facture tout de suite.
        $this->c->apresReponse()->ajouter(static function () use ($facture, $courriels, $abonnement, $reglages, $compte, $premier): void {
            $courriels->envoyerFacture($abonnement, $compte['courriel'], $facture->pdf($abonnement, $reglages), $premier);
        });
        $this->c->apresReponse()->ajouter(static function () use ($courriels, $abonnement, $compte, $reglages): void {
            $courriels->avertirDemande($abonnement, $compte['id'], $reglages->entreprise, $compte['courriel']);
        });
        return new RedirectResponse('/abonnement', 303);
    }

    /** L'écran de la facture si un abonnement court (en attente, en retard ou payé), sinon l'état sans abonnement. */
    public function afficher(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        // Retour de la page de changement de moyen (Payrexx ajoute payrexx=paye, echec ou abandon).
        if ($requete->query->getString('moyen') === '1') {
            if ($requete->query->getString('payrexx') === 'paye') {
                Flash::dire($requete, 'info', 'Moyen de paiement enregistré.');
            }
            return new RedirectResponse('/abonnement', 303);
        }
        $portee = new Portee($id);
        $abonnement = $this->enCours($id);
        if ($abonnement === null) {
            $gratuit = $this->c->etatCompteGratuit($id);
            // Compte en essai (Xavier, 15.12, D-0378) : ce qui reste, ce qui a été chiffré, ce que Solo apporte.
            $bilan = $gratuit === null ? null : BilanGratuit::calculer($this->c->offres($portee), $this->c->reglages($portee), $this->c->enregistrements($portee));
            return $this->page('abonnement.html.twig', ['abonnement' => null, 'epuise' => $gratuit !== null && $gratuit['epuise'], 'offres' => $gratuit['offres'] ?? 0,
                'gratuit' => $gratuit, 'bilan' => $bilan !== null && $bilan['offres'] > 0 ? $bilan : null, 'quota_mois' => Abonnement::offres('solo'),
                'paiements' => $this->paiementsVus($portee)]);
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $droit = $this->c->droitDeDicter()->pour($id);
        $etat = Abonnement::etat($abonnement, $maintenant);
        $section = $this->c->factureAbonnement()->sectionPaiement($abonnement, $this->c->reglages($portee)->lire());
        // Le compteur de la rubrique (SPEC, lot du 6 décembre) : les offres dictées de ce mois d'abonnement, jusqu'à la
        // veille du jour où il repart. Seulement quand l'abonnement court : en retard, la dictée est fermée.
        $compteur = null;
        if ($etat === 'actif') {
            $quota = Abonnement::offres($abonnement['formule']);
            $compteur = ['dictees' => $quota - ($droit['restantes'] ?? $quota), 'quota' => $quota,
                'jusqu' => Abonnement::dateEnClair(Abonnement::fenetreDuMois($abonnement, $maintenant)['suivante']->modify('-1 day'), $maintenant)];
        }
        if ($abonnement['moyen'] === 'payrexx') {
            // Une tentative de paiement posée sur un abonnement refusé (« Payer », registre D-0270) : l'artisan revenu sans
            // payer peut réessayer tout de suite.
            $ancien = $etat === 'attente' ? $this->c->abonnements($portee)->dernierPaye() : null;
            $reprise = $ancien !== null && Abonnement::etat($ancien, $maintenant) === 'refuse';
            return $this->page('abonnement.html.twig', $this->vuePayrexx($abonnement, $etat, $droit, $maintenant)
                + ['paiements' => $this->paiementsVus($portee), 'reprise' => $reprise, 'places_libres' => $this->placesLibres($portee, $abonnement),
                   'passage_possible' => $this->calculPassage($id, 'mois') !== null]
                + $this->vueCode($requete, $abonnement, $etat, $id));
        }
        return $this->page('abonnement.html.twig', [
            'abonnement' => $abonnement,
            'etat' => $etat,
            'compteur' => $compteur,
            'demande' => Abonnement::dateEnClair(Dates::depuisBase($abonnement['demande_le']), $maintenant),
            'quota_mois' => Abonnement::offres($abonnement['formule']),
            'adresse' => $this->c->adresseDeContact(),
            'echeance' => Abonnement::dateEnClair($abonnement['echeance'], $maintenant),
            'qr' => $section instanceof SectionPaiement ? $section : null,
            'sans_section' => $section instanceof SectionPaiement ? null : $section,
            'courriel' => $this->c->artisans()->parId($id)['courriel'] ?? '',
            'refus' => $droit['ouvert'] ? null : $droit['refus'],
        ]);
    }

    /**
     * Les places libres d'un abonnement Équipe payé (comptes Équipe, D-0358) : l'encart « Invitez vos collègues » ; 0 pour
     * toute autre formule.
     *
     * @param array{formule: string, statut: string} $abonnement
     */
    private function placesLibres(Portee $portee, array $abonnement): int
    {
        if ($abonnement['formule'] !== 'equipe' || $abonnement['statut'] !== Abonnement::PAYE) {
            return 0;
        }
        return max(0, Abonnement::UTILISATEURS['equipe'] - $this->c->personnes()->placesPrises($portee));
    }

    /** La fenêtre du passage de Solo à Équipe (D-0357, D-0364) ; sans Solo payé par Payrexx, l'écran Abonnement. */
    public function passage(Request $requete): Response
    {
        $calcul = $this->calculPassage($requete->attributes->getInt('_artisan'), $requete->query->getString('rythme'));
        if ($calcul === null) {
            return new RedirectResponse('/abonnement', 303);
        }
        return $this->page('abonnement_passage.html.twig', $calcul + ['erreur' => null]);
    }

    public function passer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $calcul = $this->calculPassage($id, $requete->request->getString('rythme'));
        if ($calcul === null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->formule = 'equipe';
        $this->passage = true;
        // Au retour, « Abonnement ouvert » attend Équipe : Solo, encore actif, ne le dit pas à sa place.
        $requete->getSession()->set('payrexx_formule', 'equipe');
        $deduction = ['centimes' => $calcul['deduction_centimes'], 'jours' => $calcul['jours']];
        if ($this->c->payrexxSimule()) {
            return $this->creerSimule($id, $calcul['rythme'], false, null, $deduction);
        }
        $payrexx = $this->c->payrexx() ?? throw new PageIntrouvable();
        return $this->creerPayrexx($requete, $id, $calcul['rythme'], $payrexx, false, null, $deduction);
    }

    /**
     * Le calcul du passage, ou null sans Solo payé par Payrexx qui court. Depuis Solo à l'année : Équipe à l'année
     * seulement (D-0364). La déduction part du dernier prélèvement de Solo, sa période et son montant (Compte\Prorata).
     *
     * @return array<string, mixed>|null
     */
    private function calculPassage(int $id, string $rythme): ?array
    {
        if (!$this->c->payrexxSimule() && $this->c->payrexx() === null) {
            return null;
        }
        $portee = new Portee($id);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $solo = $this->c->abonnements($portee)->dernierPaye();
        if ($solo === null || $solo['formule'] !== 'solo' || $solo['moyen'] !== 'payrexx' || Abonnement::etat($solo, $maintenant) !== 'actif') {
            return null;
        }
        $paiement = null;
        foreach ($this->c->abonnements($portee)->paiements(12) as $p) {
            if ($p['formule'] === 'solo' && $p['debut'] <= Abonnement::jour($maintenant)->format('Y-m-d') && $p['fin'] > Abonnement::jour($maintenant)->format('Y-m-d')) {
                $paiement = $p;
                break;
            }
        }
        if ($paiement === null) {
            return null;
        }
        $rythmes = $solo['rythme'] === 'an' ? ['an'] : ['mois', 'an'];
        $rythme = in_array($rythme, $rythmes, true) ? $rythme : $rythmes[0];
        $zone = new \DateTimeZone('Europe/Zurich');
        $d = Prorata::deduction($paiement['montant_centimes'], new \DateTimeImmutable($paiement['debut'], $zone), new \DateTimeImmutable($paiement['fin'], $zone), Abonnement::jour($maintenant));
        $prix = Abonnement::montant('equipe', $rythme);
        return [
            'rythme' => $rythme,
            'rythmes' => $rythmes,
            'quota_mois' => Abonnement::offres('equipe'),
            'mois' => Abonnement::prix(Abonnement::parMois('equipe', 'mois')),
            'an_par_mois' => Abonnement::prix(Abonnement::parMois('equipe', 'an')),
            'an' => Abonnement::prix(Abonnement::montant('equipe', 'an')),
            'prix' => Abonnement::prix($prix),
            'deduction' => Abonnement::prix($d['centimes']),
            'deduction_centimes' => $d['centimes'],
            'jours' => $d['jours'],
            'du' => Abonnement::prix(max(0, $prix - $d['centimes'])),
            'suivant' => Abonnement::periode($rythme, $maintenant)['fin']->format('d.m.Y'),
        ];
    }

    /** Passer d'Équipe à Solo (D-0432, maquette validée le 16.12, D-0435) : la fenêtre ; sinon l'écran Abonnement. */
    public function solo(Request $requete): Response
    {
        $calcul = $this->calculSolo($requete->attributes->getInt('_artisan'));
        return $calcul === null ? new RedirectResponse('/abonnement', 303) : $this->page('abonnement_solo.html.twig', $calcul);
    }

    /** Programme le passage : rien ne change avant le jour venu ; le titulaire reçoit un courriel. Case « J'ai compris » requise. */
    public function programmerSolo(Request $requete): Response
    {
        $calcul = $this->calculSolo($requete->attributes->getInt('_artisan'));
        if ($calcul === null || $requete->request->getString('compris') !== '1') {
            return new RedirectResponse($calcul === null ? '/abonnement' : '/abonnement/solo', 303);
        }
        if ($this->c->depotPayrexx()->programmerSolo($calcul['abonnement_id'], $calcul['effet_jour'])) {
            // Un mois de parrain posé sur Équipe est rendu : il se posera sur Solo, à son prix (revue du 21 décembre 2026).
            $this->c->parrainages()->rendre($calcul['abonnement_id']);
            $avis = $this->c->avisAbonnement();
            $this->c->apresReponse()->ajouter(static fn () => $avis->passageSolo($calcul['abonnement_id'], $calcul['liste_noms'], $calcul['effet_jour'], $calcul['limite_jour']));
        }
        return new RedirectResponse('/abonnement', 303);
    }

    /** « Garder Équipe » (D-0435) : la petite fenêtre de confirmation ; sans passage annulable, l'écran Abonnement. */
    public function garder(Request $requete): Response
    {
        return $this->passageProgramme($requete->attributes->getInt('_artisan')) === null ? new RedirectResponse('/abonnement', 303)
            : $this->page('abonnement_garder.html.twig', []);
    }

    public function garderEquipe(Request $requete): Response
    {
        $abonnement = $this->passageProgramme($requete->attributes->getInt('_artisan'));
        if ($abonnement !== null && $this->c->depotPayrexx()->garderEquipe($abonnement['id'])) {
            // Les mois de parrain rendus au moment du passage se reposent sur Équipe.
            $this->c->parrainages()->poser($requete->attributes->getInt('_artisan'), \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
            Flash::dire($requete, 'info', 'Vous gardez Équipe.');
        }
        return new RedirectResponse('/abonnement', 303);
    }

    /**
     * L'abonnement dont le passage à Solo s'annule encore : programmé, et la période de Solo pas encore prélevée.
     *
     * @return array<string, mixed>|null
     */
    private function passageProgramme(int $id): ?array
    {
        $abonnement = $this->enCours($id);
        return $abonnement !== null && $abonnement['moyen'] === 'payrexx' && $abonnement['passage_solo_le'] !== null
            && $abonnement['passage_solo_le'] >= $abonnement['fin'] ? $abonnement : null;
    }

    /**
     * Ce que dit la fenêtre du passage à Solo, ou null quand il n'est pas possible : Équipe payé, prélevé par Dicta, qui
     * court sans refus ni arrêt, sans passage déjà programmé. Conditions générales art. 7.8 : une demande reçue après le
     * quatrième jour qui précède le début d'une période prend effet au terme de cette période.
     *
     * @return array{abonnement_id: int, effet: string, effet_jour: string, limite_jour: string, noms: string, plusieurs: bool, liste_noms: list<string>, offres_solo: int, offres_equipe: int, prix_solo: string, par: string, deja: string|null}|null
     */
    private function calculSolo(int $id): ?array
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $ab = $this->enCours($id);
        if ($ab === null || $ab['moyen'] !== 'payrexx' || $ab['formule'] !== 'equipe' || $ab['statut'] !== Abonnement::PAYE || $ab['payrexx_jeton'] === null
            || $ab['passage_solo_le'] !== null || $ab['refuse_le'] !== null || in_array($ab['payrexx_statut'], \OffreGen\Paiement\AccesPayrexx::FINIS, true)
            || Abonnement::etat($ab, $maintenant) !== 'actif') {
            return null;
        }
        $depot = $this->c->depotPayrexx();
        $aujourdhui = Abonnement::jour($maintenant);
        $echeance = new \DateTimeImmutable($ab['fin'], new \DateTimeZone('Europe/Zurich'));
        $effet = $aujourdhui > $echeance->modify('-' . ($depot->avanceJours() + 1) . ' days') ? Abonnement::periode($ab['rythme'], $echeance)['fin'] : $echeance;
        $portee = new Portee($id);
        $noms = array_map(static fn (array $p): string => $p['nom'], $this->c->personnes()->deLEntreprise($portee));
        // La période suivante déjà prélevée (prélèvement anticipé, D-0429) : la fenêtre le dit.
        $dernier = $this->c->abonnements($portee)->paiements(1)[0] ?? null;
        $deja = $dernier !== null && $dernier['debut'] > $aujourdhui->format('Y-m-d') ? Abonnement::dateEnClair(Dates::depuisBase($dernier['paye_le']), $maintenant) : null;
        return [
            'abonnement_id' => $ab['id'],
            'effet' => Abonnement::dateEnClair($effet, $maintenant),
            'effet_jour' => $effet->format('Y-m-d'),
            'limite_jour' => $effet->modify('-' . $depot->avanceJours() . ' days')->format('Y-m-d'),
            'noms' => \OffreGen\Compte\CourrielsAbonnement::enumerer($noms),
            'plusieurs' => count($noms) > 1,
            'liste_noms' => $noms,
            'offres_solo' => Abonnement::offres('solo'),
            'offres_equipe' => Abonnement::offres('equipe'),
            'prix_solo' => Abonnement::prix(Abonnement::montant('solo', $ab['rythme'])),
            'par' => $ab['rythme'] === 'an' ? 'par an' : 'par mois',
            'deja' => $deja,
        ];
    }

    /** @param array<string, string> $parametres */
    public function pdf(Request $requete, array $parametres): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $abonnement = $this->c->abonnements($portee)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        if (!$this->noterPdf($requete)) {
            return new Response("Trop de téléchargements de la facture\u{00A0}: réessayez dans une heure.", 429,
                ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        return self::reponsePdf($abonnement['numero'], $this->c->factureAbonnement()->pdf($abonnement, $this->c->reglages($portee)->lire()));
    }

    /**
     * La facture d'un prélèvement confirmé par Payrexx, en PDF (registre D-0228). Le paiement d'un autre compte
     * n'existe pas (404).
     *
     * @param array<string, string> $parametres
     */
    public function facturePayee(Request $requete, array $parametres): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $paiement = $this->c->abonnements($portee)->paiement(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        if (!$this->noterPdf($requete)) {
            return new Response("Trop de téléchargements de la facture\u{00A0}: réessayez dans une heure.", 429,
                ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        return self::reponsePdf($paiement['numero'], $this->c->factureAbonnement()->pdfPayee($paiement, $this->c->reglages($portee)->lire()));
    }

    /**
     * Les factures du compte pour l'écran Abonnement : le jour du paiement, le montant, le lien du PDF.
     *
     * @return list<array{id: int, date: string, montant: string}>
     */
    private function paiementsVus(Portee $portee): array
    {
        return array_map(static fn (array $p): array => ['id' => $p['id'], 'date' => \OffreGen\Http\Formats::dateLongue($p['paye_le']),
            'montant' => 'CHF' . "\u{00A0}" . \OffreGen\Http\Formats::montant($p['montant_centimes'])], $this->c->abonnements($portee)->paiements());
    }

    /**
     * Régime Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC A2, PLAN lot 5) : l'abonnement s'ouvre en attente, une
     * page de paiement Payrexx se crée à sa référence (préfixe du site et numéro), l'artisan y part. La dictée ne s'ouvre
     * qu'au webhook du paiement (A4). Payrexx injoignable : la tentative s'annule, l'artisan peut réessayer.
     */
    /**
     * @param array{code_id: int|null, montant: int, normal: int, periodes: int}|null $reduction un code de promotion accepté,
     *        ou la réduction d'un filleul (Compte\Parrainage::reductionFilleul)
     * @param array{centimes: int, jours: int}|null $passage le passage de Solo à Équipe (lot 6)
     * @param array{id: int, nom: string, nature: string}|null $parrain le compte dont le code a été saisi
     */
    private function creerPayrexx(Request $requete, int $id, string $rythme, Payrexx $payrexx, bool $reprise = false, ?array $reduction = null, ?array $passage = null, ?array $parrain = null): Response
    {
        $portee = new Portee($id);
        $depot = $this->c->abonnements($portee);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($depot->demandesDepuis($maintenant->modify('-24 hours')) >= self::TENTATIVES_PAYREXX_PAR_JOUR) {
            return $this->refusDePayer($requete, $reprise, $rythme, "Trop de tentatives de paiement en un jour\u{00A0}: réessayez demain.", 429);
        }
        // Jamais deux paiements (essai B1 du 8 décembre) : la tentative précédente a peut-être été payée sans que le webhook
        // arrive. Payrexx le dit avant qu'une nouvelle page s'ouvre.
        $precedente = $depot->courant();
        if ($precedente !== null && $precedente['moyen'] === 'payrexx' && $precedente['statut'] === Abonnement::ATTENTE
            && $precedente['payrexx_page_id'] !== null) {
            $issue = $this->c->rattrapagePayrexx()->rattraper($precedente, $maintenant);
            if ($issue === RattrapagePayrexx::OUVERT) {
                $this->c->droitDeDicter()->oublier();
                $requete->getSession()->set('payrexx_attendu', true);
                return new RedirectResponse('/', 303);
            }
            if ($issue === RattrapagePayrexx::PAYE_SANS_OUVRIR) {
                return $this->refusDePayer($requete, $reprise, $rythme, "Un paiement a déjà été reçu. Nous vérifions et vous recontactons rapidement.", 409);
            }
            if ($issue !== RattrapagePayrexx::NON_PAYE) {
                return $this->refusDePayer($requete, $reprise, $rythme, "Votre paiement précédent est en cours de vérification. Réessayez dans quelques minutes.", 409);
            }
            // Pas payée : la page de l'ancienne tentative est retirée, un onglet resté ouvert ne peut plus la payer.
            try {
                $payrexx->supprimerPage((int) $precedente['payrexx_page_id']);
            } catch (PayrexxRefus $e) {
                $this->c->journal()->warning('Payrexx : page ' . (int) $precedente['payrexx_page_id'] . ' non retirée : ' . $e->getMessage());
            }
        }
        try {
            $abonnement = $depot->ouvrirPayrexx($this->formule, $rythme, $maintenant, $reprise, $reduction, $passage, $parrain);
        } catch (\DomainException) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->c->droitDeDicter()->oublier();
        // Un jeton propre à la tentative : un lien « abandon » venu d'ailleurs n'annule rien (revue sécurité du 8 décembre, 6).
        $jeton = bin2hex(random_bytes(12));
        $requete->getSession()->set(self::JETON_RETOUR, $jeton);
        try {
            $donnees = $payrexx->creerPage($abonnement['montant_centimes'], $this->c->prefixePayrexx() . '-' . $abonnement['numero'],
                'Abonnement Dicta ' . Abonnement::nom($this->formule) . ', ' . ($rythme === 'an' ? 'annuel' : 'mensuel'), $this->adresseDeRetour($requete) . '?t=' . $jeton, null, [],
                $this->c->artisans()->parId($id)['courriel'] ?? null, true);
            $page = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
            $lien = is_string($page['link'] ?? null) && self::chezPayrexx($page['link']) ? $page['link'] : throw new PayrexxRefus('Page de paiement sans lien chez Payrexx.');
        } catch (PayrexxRefus $e) {
            $depot->annuler($abonnement['id'], $maintenant);
            $this->c->journal()->error('Payrexx : page de paiement refusée (' . $e->getCode() . ') : ' . $e->getMessage());
            $this->c->alertesPayrexx()->signaler('api', 'page de paiement : ' . $e->getMessage(), $maintenant);
            return $this->refusDePayer($requete, $reprise, $rythme, "Le paiement est indisponible pour le moment. Réessayez dans quelques minutes.", 503);
        }
        $pageId = \OffreGen\Paiement\WebhookPayrexx::entier($page['id'] ?? null);
        if ($pageId !== null) {
            $this->c->depotPayrexx()->noterPage($abonnement['id'], $pageId);
        }
        return new RedirectResponse($lien, 303);
    }

    /** Le refus d'ouvrir une page de paiement : dans la fenêtre d'abonnement, ou sur l'écran Abonnement après un prélèvement refusé. */
    private function refusDePayer(Request $requete, bool $reprise, string $rythme, string $message, int $code): Response
    {
        if (!$reprise && !$this->passage) {
            return $this->fenetre($rythme, $message, $code);
        }
        Flash::dire($requete, 'info', $message);
        return new RedirectResponse('/abonnement', 303);
    }

    /**
     * « Payer » après un prélèvement refusé (registre D-0270, prototype validé le 11 décembre 2026) : une nouvelle page de
     * paiement, donc un nouvel abonnement chez Payrexx, avec la carte ou le TWINT que l'artisan choisit. L'abonnement
     * refusé ne bouge pas tant que ce paiement n'est pas confirmé ; il est alors résilié (Paiement\ReprisePayrexx).
     */
    public function payer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $refuse = $this->c->abonnements(new Portee($id))->dernierPaye();
        if ($refuse === null || $refuse['moyen'] !== 'payrexx' || Abonnement::etat($refuse, $maintenant) !== 'refuse' || !$this->gratuit($id)) {
            return new RedirectResponse('/abonnement', 303);
        }
        // Payer de nouveau, c'est reprendre la même formule.
        $this->formule = self::formuleDe($refuse['formule']);
        if ($this->c->payrexxSimule()) {
            return $this->creerSimule($id, $refuse['rythme'], true);
        }
        $payrexx = $this->c->payrexx();
        return $payrexx === null ? new RedirectResponse('/abonnement', 303) : $this->creerPayrexx($requete, $id, $refuse['rythme'], $payrexx, true);
    }

    /** Mode simulé (SPEC E4) : la tentative s'ouvre comme avec Payrexx, la page de paiement est celle de Dicta. */
    /**
     * @param array{code_id: int|null, montant: int, normal: int, periodes: int}|null $reduction
     * @param array{centimes: int, jours: int}|null $passage
     * @param array{id: int, nom: string, nature: string}|null $parrain
     */
    private function creerSimule(int $id, string $rythme, bool $reprise = false, ?array $reduction = null, ?array $passage = null, ?array $parrain = null): Response
    {
        try {
            $abonnement = $this->c->abonnements(new Portee($id))->ouvrirPayrexx($this->formule, $rythme, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()), $reprise, $reduction, $passage, $parrain);
        } catch (\DomainException) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->c->droitDeDicter()->oublier();
        return new RedirectResponse('/payrexx/simule/' . $abonnement['numero'], 303);
    }

    /**
     * La page de paiement imitée (SPEC E4) : « Paiement accepté » fabrique le webhook d'une transaction confirmée et le
     * passe à TraitementPayrexx, comme un vrai ; « Carte refusée » reste sur la page, comme chez Payrexx. Introuvable hors
     * du mode simulé, et pour l'abonnement d'un autre compte.
     *
     * @param array<string, string> $parametres
     */
    public function simule(Request $requete, array $parametres): Response
    {
        if (!$this->c->payrexxSimule()) {
            throw new PageIntrouvable();
        }
        $ligne = $this->c->depotPayrexx()->parNumero($parametres['numero'] ?? '');
        if ($ligne === null || $ligne['artisan_id'] !== $requete->attributes->getInt('_artisan')) {
            throw new PageIntrouvable();
        }
        $refusee = false;
        if ($requete->isMethod('POST')) {
            $issue = $requete->request->getString('issue');
            $renouvellement = $ligne['statut'] === Abonnement::PAYE;
            if ($renouvellement || $issue === 'accepte') {
                // Abonnement payé : la page simule le prélèvement suivant, réussi ou refusé (B2, B3).
                $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
                // Le calendrier comme Payrexx l'envoie (relevé du 9 décembre) : au premier paiement, le jour du prélèvement
                // suivant ; au renouvellement, le jour de celui-ci.
                $jusquAu = $renouvellement ? $ligne['fin'] : Abonnement::periode($ligne['rythme'], $maintenant)['fin']->format('Y-m-d');
                $this->c->traitementPayrexx()->traiter(['transaction' => [
                    'id' => random_int(1_000_000, 9_999_999), 'status' => $issue === 'accepte' ? 'confirmed' : 'declined',
                    'amount' => $ligne['montant_centimes'], 'currency' => 'CHF', 'payment' => ['brand' => 'visa', 'cardLast4' => '4242'],
                    'invoice' => ['referenceId' => $this->c->prefixePayrexx() . '-' . $ligne['numero']],
                    'subscription' => ['id' => 900_000 + $ligne['id'], 'valid_until' => $jusquAu, 'paymentInterval' => $ligne['rythme'] === 'an' ? 'P1Y' : 'P1M'],
                ]], $maintenant);
                return new RedirectResponse($renouvellement ? '/' : '/abonnement/retour?payrexx=paye', 303);
            }
            $refusee = true;
        }
        $montant = Abonnement::prix((int) $ligne['montant_centimes']);
        return $this->page('payrexx_simule.html.twig', ['numero' => $ligne['numero'], 'montant' => $montant,
            'rythme' => $ligne['rythme'], 'refusee' => $refusee, 'renouvellement' => $ligne['statut'] === Abonnement::PAYE], $refusee ? 402 : 200);
    }

    /**
     * L'écran Abonnement d'un abonnement Payrexx (maquette validée, P3 ; D-0025 : une seule date, « repart le »).
     *
     * @param LigneAbonnement $abonnement
     * @param array<string, mixed> $droit
     * @return array<string, mixed>
     */
    private function vuePayrexx(array $abonnement, string $etat, array $droit, \DateTimeImmutable $maintenant): array
    {
        $quota = Abonnement::offres($abonnement['formule']);
        $fenetre = Abonnement::fenetreDuMois($abonnement, $maintenant);
        $derniere = $abonnement['rythme'] === 'mois' || $fenetre['suivante']->format('Y-m-d') > $abonnement['fin'];
        $arrete = in_array($abonnement['payrexx_statut'], \OffreGen\Paiement\AccesPayrexx::FINIS, true);
        $ouvert = $etat === 'actif' || $etat === 'sursis';
        // Dicta prélève d'avance (D-0429) : le prochain paiement tombe 3 jours avant l'échéance, pas avant la fin de la
        // garantie (D-0431), ou aujourd'hui s'il est déjà en cours. Un ancien abonnement tenu par Payrexx (sans moyen
        // enregistré) se prélève à l'échéance.
        $depot = $this->c->depotPayrexx();
        $echeance = new \DateTimeImmutable($abonnement['fin'], new \DateTimeZone('Europe/Zurich'));
        $garantie = $abonnement['paye_le'] === null ? null : $depot->finDeLaGarantie($abonnement['paye_le']);
        $prochain = $abonnement['payrexx_jeton'] === null ? $echeance : max(Abonnement::jour($maintenant),
            $echeance->modify('-' . $depot->avanceJours() . ' days'), $garantie === null ? $echeance->modify('-1 year') : Abonnement::jour($garantie));
        return [
            'abonnement' => $abonnement,
            'payrexx' => true,
            'etat' => $etat,
            'arrete' => $arrete,
            'quota_mois' => $quota,
            'compteur' => $ouvert ? ['dictees' => $quota - ($droit['restantes'] ?? $quota), 'quota' => $quota,
                'repart' => Abonnement::dateEnClair($derniere ? $abonnement['fin'] : $fenetre['suivante'], $maintenant)] : null,
            'fin' => Abonnement::dateEnClair($abonnement['fin'], $maintenant),
            'prochain' => Abonnement::dateEnClair($prochain, $maintenant),
            // Refusé : le bouton « Payer » dit le montant que la nouvelle page demandera (Abonnement::montantDeReprise).
            'montant' => Abonnement::prix($etat === 'refuse' ? Abonnement::montantDeReprise($abonnement, $maintenant) : \OffreGen\Donnees\DepotPayrexx::montantDu($abonnement)),
            // Passage d'Équipe à Solo (D-0432, D-0435) : sa date, le prochain paiement au prix de Solo, les deux liens.
            'passage_solo' => $abonnement['passage_solo_le'] === null ? null : Abonnement::dateEnClair($abonnement['passage_solo_le'], $maintenant),
            'solo_suivant' => \OffreGen\Donnees\DepotPayrexx::passeASolo($abonnement),
            'solo_possible' => $this->calculSolo($abonnement['artisan_id']) !== null,
            'garder_possible' => $this->passageProgramme($abonnement['artisan_id']) !== null,
            'refuse_le' => $abonnement['refuse_le'] === null ? null : Abonnement::dateEnClair(Dates::depuisBase($abonnement['refuse_le']), $maintenant),
            'simule' => $this->c->payrexxSimule(),
            'refus' => $droit['ouvert'] ? null : $droit['refus'],
            // Le moyen enregistré chez Payrexx, que Dicta prélève (registre D-0399) ; null pour un ancien abonnement Payrexx.
            'moyen' => $abonnement['payrexx_jeton'] === null ? null : self::nomDuMoyen($abonnement['jeton_marque'], $abonnement['jeton_fin_carte']),
        ];
    }

    /** « Visa ···· 4242 », « TWINT », « Carte » : le moyen enregistré, en clair. */
    public static function nomDuMoyen(?string $marque, ?string $finCarte): string
    {
        $nom = match ($marque) {
            null, '' => 'Carte',
            'twint' => 'TWINT',
            'visa' => 'Visa',
            'mastercard' => 'Mastercard',
            'american_express', 'amex' => 'American Express',
            'postfinance_card', 'postfinance', 'post-finance-card' => 'PostFinance Card',
            'post-finance-pay', 'postfinance-pay', 'postfinance_pay' => 'PostFinance Pay',
            default => ucfirst(str_replace(['_', '-'], ' ', $marque)),
        };
        return $finCarte === null || $finCarte === '' ? $nom : $nom . " \u{00B7}\u{00B7}\u{00B7}\u{00B7} " . $finCarte;
    }

    /**
     * « Changer de moyen de paiement » (registre D-0266, D-0399) : une page de Payrexx à CHF 0 enregistre la nouvelle carte
     * ou le TWINT ; son webhook (« authorized ») le note sur l'abonnement, et le prochain prélèvement le prend. Rien
     * n'est prélevé, l'abonnement ne change pas.
     */
    public function moyen(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $abonnement = $this->enCours($id);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $payrexx = $this->c->payrexx();
        if ($abonnement === null || $abonnement['moyen'] !== 'payrexx' || $abonnement['statut'] !== Abonnement::PAYE || $payrexx === null
            || $abonnement['payrexx_jeton'] === null || Abonnement::etat($abonnement, $maintenant) !== 'actif') {
            return new RedirectResponse('/abonnement', 303);
        }
        $racine = $this->c->parametre('PAYREXX_RETOUR_URL', $this->c->parametre('APP_URL'));
        $retour = rtrim($racine !== '' ? $racine : $requete->getSchemeAndHttpHost(), '/') . '/abonnement?moyen=1';
        try {
            $donnees = $payrexx->creerPage(0, $this->c->prefixePayrexx() . '-' . $abonnement['numero'], 'Dicta, moyen de paiement', $retour, null, [],
                $this->c->artisans()->parId($id)['courriel'] ?? null, true);
            $page = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
            $lien = is_string($page['link'] ?? null) && self::chezPayrexx($page['link']) ? $page['link'] : throw new PayrexxRefus('Page sans lien chez Payrexx.');
        } catch (PayrexxRefus $e) {
            $this->c->journal()->error('Payrexx : page de changement de moyen refusée (' . $e->getCode() . ') : ' . $e->getMessage());
            $this->c->alertesPayrexx()->signaler('api', 'changement de moyen de ' . $abonnement['numero'] . ' : ' . $e->getMessage(), $maintenant);
            Flash::dire($requete, 'info', 'Indisponible pour le moment. Réessayez dans quelques minutes.');
            return new RedirectResponse('/abonnement', 303);
        }
        return new RedirectResponse($lien, 303);
    }

    /**
     * Un code lu pour un compte : le code, la raison de son refus en mots pour le client, et la réduction qu'il donne sur
     * ce prix (null : aucune à ce rythme).
     *
     * Un code que les promotions ne connaissent pas est cherché chez les parrains (docs/plans/2026-12-19_parrainage, SPEC
     * P2, P3) : il vaut pour un compte qui s'abonne, jamais pour un abonné en cours.
     *
     * @param string|null $rythmeFixe le rythme d'un abonné en cours ; null quand le client choisit encore
     * @return array{code: array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null}|null, refus: string|null, reduction: array{code_id: int|null, montant: int, normal: int, periodes: int}|null, parrain: array{id: int, nom: string, nature: string}|null}
     */
    private function codePour(string $saisi, ?string $rythmeFixe, bool $abonne, int $id, int $normal, string $rythme): array
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $code = $this->c->codesPromo()->parCode($saisi);
        if ($code === null && !$abonne) {
            $parrain = $this->parrainPour($saisi, $id);
            return ['code' => null, 'refus' => $parrain === null ? Parrainage::NON_VALABLE : null,
                'reduction' => $parrain === null ? null : Parrainage::reductionFilleul($normal, $rythme), 'parrain' => $parrain];
        }
        $refus = CodePromo::refus($code, $rythmeFixe, $abonne, $code !== null && $this->c->codesPromo()->dejaUtilise($code['id'], $id), $maintenant);
        return ['code' => $code, 'refus' => $refus, 'reduction' => $code === null || $refus !== null ? null : CodePromo::reduction($code, $rythme, $normal), 'parrain' => null];
    }

    /** Vrai si ce compte, ou l'adresse d'où il écrit, a tapé trop de codes non valables depuis une heure (SPEC P13). */
    private function tropDEssais(int $id): bool
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $essais = $this->c->depotParrainages()->essaisRefuses($id, $this->empreinteIp(), $maintenant->modify('-' . Parrainage::ESSAIS_FENETRE));
        return $essais['compte'] >= Parrainage::ESSAIS_PAR_COMPTE || $essais['adresse'] >= Parrainage::ESSAIS_PAR_ADRESSE;
    }

    /** L'empreinte à clé de l'adresse IP de la requête : l'adresse elle-même n'est jamais gardée (EssaisSite::empreinteIp). */
    private function empreinteIp(): string
    {
        return \OffreGen\Compte\EssaisSite::empreinteIp($this->adresseIp, $this->c->horloge()->now(), $this->c->cleEmpreintes());
    }

    /**
     * Le compte dont ce code fait le parrain de $id, ou null : code inconnu ou arrêté, son propre code, compte qui a
     * déjà payé un abonnement (SPEC P2), ou compte amené par un commercial qui tape le code d'un autre (P10 : une seule
     * origine par compte).
     *
     * @return array{id: int, nom: string, nature: string}|null
     */
    private function parrainPour(string $saisi, int $id): ?array
    {
        $depot = $this->c->depotParrainages();
        $titulaire = $depot->parCode($saisi);
        if ($titulaire === null || $titulaire['arrete'] || $titulaire['artisan_id'] === $id || !$depot->jamaisPaye($id)) {
            return null;
        }
        $commercial = $depot->commercialDe($id);
        if ($commercial !== null && $commercial !== $titulaire['artisan_id']) {
            return null;
        }
        return ['id' => $titulaire['artisan_id'], 'nom' => $titulaire['entreprise'], 'nature' => $titulaire['nature']];
    }

    /**
     * Le code déjà rempli à l'ouverture de la fenêtre : celui du commercial qui a amené le compte (D-0538), sinon le code
     * arrivé par le lien d'un parrain (SPEC P3), gardé sur le compte ou encore dans le témoin du navigateur. Vide s'il n'y
     * en a pas, ou s'il ne vaut pas : un code par défaut refusé ne s'affiche pas comme une erreur du client.
     */
    private function codeParDefaut(Request $requete, int $id, string $rythme): string
    {
        if (!$this->c->payrexxSimule() && $this->c->payrexx() === null) {
            return '';
        }
        $depot = $this->c->depotParrainages();
        $vaut = fn (string $code): bool => $this->codePour($code, null, false, $id, Abonnement::montant($this->formule, $rythme), $rythme)['refus'] === null;
        $temoin = strtoupper($requete->cookies->getString(ParrainageControleur::TEMOIN));
        $commercial = $depot->commercialDe($id);
        if ($commercial !== null) {
            // Le compte a déjà son origine (SPEC P10) : un témoin n'y change rien, il part.
            $this->temoinLu = $temoin !== '';
            $code = $depot->codeDe($commercial);
            return $vaut($code) ? $code : '';
        }
        $recu = $depot->codeRecu($id);
        if ($recu !== null) {
            $this->temoinLu = $temoin !== '';
            return $vaut($recu) ? $recu : '';
        }
        if ($temoin === '') {
            return '';
        }
        // Le témoin est une valeur choisie par le navigateur : il compte comme une saisie (revue du 21 décembre 2026).
        // Saisie fermée : il n'est pas lu, juste ou faux, et il attend. Sinon il est lu une fois, puis effacé ; un témoin
        // qui ne vaut pas est un essai refusé (SPEC P13), sans message : le client n'a rien tapé.
        if ($this->tropDEssais($id)) {
            return '';
        }
        $this->temoinLu = true;
        if (!Parrainage::forme($temoin)) {
            return '';
        }
        if (!$vaut($temoin)) {
            $depot->noterEssaiRefuse($id, $this->empreinteIp(), \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
            return '';
        }
        // Gardé sur le compte, pour le retrouver depuis un autre appareil.
        $depot->garderCodeRecu($id, $temoin);
        return $temoin;
    }

    /**
     * Un abonné en cours peut-il prendre un code : abonnement Payrexx payé, qui se renouvelle, sans réduction en cours.
     *
     * @param LigneAbonnement $abonnement
     */
    private static function codePossible(array $abonnement, string $etat): bool
    {
        return $abonnement['moyen'] === 'payrexx' && $abonnement['statut'] === Abonnement::PAYE && $etat === 'actif' && $abonnement['prix_normal_centimes'] === null
            && !in_array($abonnement['payrexx_statut'], \OffreGen\Paiement\AccesPayrexx::FINIS, true);
    }

    /**
     * Ce que l'écran Abonnement dit d'un code (registre D-0338) : la réduction en cours, et le champ où un abonné tape
     * un code. Le code refusé revient par l'adresse (?code=) : son message s'affiche sous le champ.
     *
     * @param LigneAbonnement $abonnement
     * @return array<string, mixed>
     */
    private function vueCode(Request $requete, array $abonnement, string $etat, int $id): array
    {
        $vue = ['reduction' => null, 'code_possible' => self::codePossible($abonnement, $etat), 'code_champ' => false, 'code_saisi' => '', 'code_erreur' => null];
        if ($abonnement['prix_normal_centimes'] !== null) {
            // Un mois de parrainage posé se dit « Ensuite : … » (maquette validée le 21 décembre 2026) ; « encore n fois » reste aux codes.
            $pose = $this->c->depotParrainages()->moisPosesSur($abonnement['id']) > 0;
            $vue['reduction'] = ['restant' => $pose ? 0 : $abonnement['reduit_restant'], 'normal' => Abonnement::prix($abonnement['prix_normal_centimes'])];
        }
        if ($vue['code_possible']) {
            $saisi = CodePromo::propre($requete->query->getString('code'));
            $vue['code_champ'] = $requete->query->has('saisir') || $requete->query->has('code');
            $vue['code_saisi'] = $saisi;
            if ($requete->query->has('code')) {
                $vue['code_erreur'] = $saisi === '' ? 'Saisissez votre code.'
                    : $this->codePour($saisi, $abonnement['rythme'], true, $id, $abonnement['montant_centimes'], $abonnement['rythme'])['refus'];
            }
        }
        return $vue;
    }

    /**
     * Un abonné en cours prend un code (registre D-0338) : le prix réduit est posé chez Payrexx pour les prélèvements à
     * venir (PUT Subscription), puis sur la ligne. Un code refusé ramène à l'écran, son message sous le champ.
     */
    public function code(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $abonnement = $this->enCours($id);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($abonnement === null || !self::codePossible($abonnement, Abonnement::etat($abonnement, $maintenant))) {
            return new RedirectResponse('/abonnement', 303);
        }
        $saisi = CodePromo::propre($requete->request->getString('code'));
        $lu = $saisi === '' ? null : $this->codePour($saisi, $abonnement['rythme'], true, $id, $abonnement['montant_centimes'], $abonnement['rythme']);
        // Un abonné en cours prend un code de promotion, jamais celui d'un parrain (codePour le refuse déjà).
        if ($lu === null || $lu['refus'] !== null || $lu['reduction'] === null || $lu['reduction']['code_id'] === null) {
            return new RedirectResponse('/abonnement?code=' . rawurlencode($saisi), 303);
        }
        // Un abonnement prélevé par Dicta (registre D-0399) prend le prix réduit sur sa ligne seule ; un ancien abonnement
        // tenu par Payrexx (site de test) le reçoit encore chez Payrexx.
        if (!$this->c->payrexxSimule() && $abonnement['payrexx_abonnement_id'] !== null) {
            try {
                $payrexx = $this->c->payrexx();
                if ($payrexx === null) {
                    throw new PayrexxRefus('Payrexx non réglé.');
                }
                $payrexx->modifierMontant($abonnement['payrexx_abonnement_id'], $lu['reduction']['montant']);
            } catch (PayrexxRefus $e) {
                $this->c->journal()->error('Payrexx : prix réduit refusé (' . $e->getCode() . ') : ' . $e->getMessage());
                $this->c->alertesPayrexx()->signaler('api', 'code ' . $saisi . ' sur ' . $abonnement['numero'] . ' : ' . $e->getMessage(), $maintenant);
                Flash::dire($requete, 'info', "Le code n'a pas été appliqué. Réessayez dans quelques minutes.");
                return new RedirectResponse('/abonnement', 303);
            }
        }
        $this->c->abonnements(new Portee($id))->reduire($abonnement['id'], ['code_id' => $lu['reduction']['code_id']] + $lu['reduction'], $maintenant);
        Flash::dire($requete, 'info', 'Code appliqué.');
        return new RedirectResponse('/abonnement', 303);
    }

    /**
     * « Arrêter le renouvellement » (SPEC C1, D-0026) : résilié chez Payrexx ; l'accès court jusqu'au bout de la période
     * payée (D-0044), quelle que soit la façon dont Payrexx résilie (PLAN, décision fragile 3).
     */
    public function arreter(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $abonnement = $this->enCours($id);
        if ($abonnement === null || $abonnement['moyen'] !== 'payrexx' || $abonnement['statut'] !== Abonnement::PAYE
            || in_array($abonnement['payrexx_statut'], \OffreGen\Paiement\AccesPayrexx::FINIS, true)) {
            return new RedirectResponse('/abonnement', 303);
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $payrexx = $this->c->payrexx();
        // Prélevé par Dicta (registre D-0399) : arrêter, c'est ne plus prélever, rien à dire à Payrexx.
        if (!$this->c->payrexxSimule() && $abonnement['payrexx_abonnement_id'] !== null) {
            try {
                if ($payrexx === null) {
                    throw new PayrexxRefus('Payrexx non réglé.');
                }
                $payrexx->resilier($abonnement['payrexx_abonnement_id']);
            } catch (PayrexxRefus $e) {
                $this->c->journal()->error('Payrexx : résiliation refusée (' . $e->getCode() . ') : ' . $e->getMessage());
                $this->c->alertesPayrexx()->signaler('api', 'résiliation de ' . $abonnement['numero'] . ' : ' . $e->getMessage(), $maintenant);
                Flash::dire($requete, 'info', "Le renouvellement n'a pas été arrêté. Réessayez dans quelques minutes.");
                return new RedirectResponse('/abonnement', 303);
            }
        }
        // Entre cette écriture et le webhook de Payrexx qui suit la résiliation, un seul note l'arrêt : lui seul écrit au
        // client (registre D-0268).
        if ($this->c->depotPayrexx()->noterStatut($abonnement['id'], 'cancelled', $maintenant)) {
            $this->c->avisAbonnement()->envoyer(\OffreGen\Compte\AvisAbonnement::ARRETE, $abonnement['id'], null);
        }
        $this->c->droitDeDicter()->oublier();
        Flash::dire($requete, 'info', 'Renouvellement arrêté.');
        return new RedirectResponse('/abonnement', 303);
    }

    /** La fenêtre du prélèvement refusé (maquette validée P2 B) ; sans refus, l'écran Abonnement. */
    public function refus(Request $requete): Response
    {
        $droit = $this->c->droitDeDicter()->pour($requete->attributes->getInt('_artisan'));
        if ($droit['motif'] !== 'refuse') {
            return new RedirectResponse('/abonnement', 303);
        }
        $refuse = $this->c->abonnements(new Portee($requete->attributes->getInt('_artisan')))->dernierPaye();
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        return $this->page('abonnement_refus.html.twig', ['montant' => Abonnement::prix($refuse === null ? 0 : Abonnement::montantDeReprise($refuse, $maintenant))]);
    }

    /** La fenêtre « Sur mesure » (SPEC A7, D-0047) : entreprise et courriel préremplis par le compte. */
    public function surMesure(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $compte = $this->c->artisans()->parId($id) ?? throw new PageIntrouvable();
        $champs = ['offres' => '', 'utilisateurs' => '', 'entreprise' => $this->c->reglages(new Portee($id))->lire()->entreprise,
            'courriel' => $compte['courriel'], 'telephone' => ''];
        $erreur = null;
        if ($requete->isMethod('POST')) {
            foreach (array_keys($champs) as $cle) {
                $champs[$cle] = trim($requete->request->getString($cle));
            }
            $offres = filter_var($champs['offres'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
            $utilisateurs = filter_var($champs['utilisateurs'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            $erreur = match (true) {
                $offres === false => "Indiquez le nombre d'offres par mois, environ.",
                $utilisateurs === false => "Indiquez le nombre d'utilisateurs, environ.",
                $champs['entreprise'] === '' || mb_strlen($champs['entreprise']) > 120 => "Indiquez votre entreprise.",
                filter_var($champs['courriel'], FILTER_VALIDATE_EMAIL) === false => 'Indiquez une adresse de courriel valable.',
                mb_strlen($champs['telephone']) > 40 => 'Ce numéro de téléphone est trop long.',
                !$this->noterSurMesure($requete) => "Vous avez déjà envoyé votre demande. Je vous réponds par courriel.",
                default => null,
            };
            if ($erreur === null) {
                $demande = ['offres' => (int) $offres, 'utilisateurs' => (int) $utilisateurs, 'entreprise' => $champs['entreprise'],
                    'courriel' => $champs['courriel'], 'telephone' => $champs['telephone']];
                $courriels = $this->c->courrielsAbonnement();
                $this->c->apresReponse()->ajouter(static function () use ($courriels, $demande, $id): void {
                    $courriels->avertirSurMesure($demande, $id);
                });
                Flash::dire($requete, 'info', 'Demande envoyée. Réponse par courriel.');
                return new RedirectResponse('/', 303);
            }
        }
        return $this->page('sur_mesure.html.twig', ['champs' => $champs, 'erreur' => $erreur], $erreur === null ? 200 : 422);
    }

    /** Trois demandes « Sur mesure » par session et par jour : faux au-delà. */
    private function noterSurMesure(Request $requete): bool
    {
        $maintenant = $this->c->horloge()->now()->getTimestamp();
        $session = $requete->getSession();
        $faites = array_values(array_filter((array) $session->get('sur_mesure', []), static fn (mixed $t): bool => is_int($t) && $t > $maintenant - 86400));
        if (count($faites) >= 3) {
            return false;
        }
        $faites[] = $maintenant;
        $session->set('sur_mesure', $faites);
        return true;
    }

    /**
     * Le retour de la page de Payrexx (P1 B : vers « Mes offres »). Paiement abandonné ou échoué : la tentative s'annule,
     * rien n'a été prélevé. Payé : « Mes offres » attend le webhook.
     */
    public function retour(Request $requete): Response
    {
        $issue = $requete->query->getString('payrexx');
        $attendu = $requete->getSession()->get(self::JETON_RETOUR);
        $jetonValide = is_string($attendu) && $attendu !== '' && hash_equals($attendu, $requete->query->getString('t'));
        if (($issue === 'echec' || $issue === 'abandon') && !$jetonValide) {
            return new RedirectResponse('/', 303);
        }
        if ($issue === 'echec' || $issue === 'abandon') {
            $depot = $this->c->abonnements(new Portee($requete->attributes->getInt('_artisan')));
            $courant = $depot->courant();
            if ($courant !== null && $courant['moyen'] === 'payrexx' && $courant['statut'] === Abonnement::ATTENTE) {
                $depot->annuler($courant['id'], \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
                $this->c->droitDeDicter()->oublier();
            }
            Flash::dire($requete, 'info', "Paiement non abouti. Rien n'a été prélevé.");
        } elseif ($issue === 'paye') {
            // « Mes offres » dira « Abonnement ouvert » quand le webhook aura ouvert l'abonnement (AccueilControleur).
            $requete->getSession()->set('payrexx_attendu', true);
        }
        return new RedirectResponse('/', 303);
    }

    /** L'adresse où Payrexx renvoie l'artisan : PAYREXX_RETOUR_URL, sinon APP_URL ; jamais l'en-tête Host (revue sécurité, 7). */
    private function adresseDeRetour(Request $requete): string
    {
        $racine = $this->c->parametre('PAYREXX_RETOUR_URL', $this->c->parametre('APP_URL'));
        return rtrim($racine !== '' ? $racine : $requete->getSchemeAndHttpHost(), '/') . '/abonnement/retour';
    }

    /** Une adresse https de Payrexx (revue sécurité du 8 décembre, 7) : on ne redirige l'artisan nulle part ailleurs. */
    private static function chezPayrexx(string $url): bool
    {
        $morceaux = parse_url($url);
        $hote = is_array($morceaux) ? strtolower((string) ($morceaux['host'] ?? '')) : '';
        return ($morceaux['scheme'] ?? '') === 'https' && ($hote === 'payrexx.com' || str_ends_with($hote, '.payrexx.com'));
    }

    /**
     * L'artisan annule une facture pas encore payée (SPEC B6) : la dictée se referme. Payée ou déjà annulée : 409.
     *
     * @param array<string, string> $parametres
     */
    public function annuler(Request $requete, array $parametres): Response
    {
        $depot = $this->c->abonnements(new Portee($requete->attributes->getInt('_artisan')));
        $abonnement = $depot->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        if (!$depot->annuler($abonnement['id'], \DateTimeImmutable::createFromInterface($this->c->horloge()->now()))) {
            throw new Conflit("Cette facture est déjà payée ou annulée\u{00A0}: elle ne s'annule plus ici.");
        }
        $this->c->droitDeDicter()->oublier();
        Flash::dire($requete, 'info', 'Abonnement annulé');
        return new RedirectResponse('/abonnement', 303);
    }

    /** Le PDF d'une facture d'abonnement, jamais gardé en cache (il se rend à chaque demande). */
    public static function reponsePdf(string $numero, string $pdf): Response
    {
        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Facture-' . $numero . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Un PDF de plus dans l'heure glissante de la session ; faux au-delà de PDF_PAR_HEURE (rien n'est noté). */
    private function noterPdf(Request $requete): bool
    {
        $maintenant = $this->c->horloge()->now()->getTimestamp();
        $session = $requete->getSession();
        $rendus = array_values(array_filter((array) $session->get('abonnement_pdf', []), static fn (mixed $t): bool => is_int($t) && $t > $maintenant - 3600));
        if (count($rendus) >= self::PDF_PAR_HEURE) {
            return false;
        }
        $rendus[] = $maintenant;
        $session->set('abonnement_pdf', $rendus);
        return true;
    }

    private function gratuit(int $id): bool
    {
        $compte = $this->c->artisans()->parId($id);
        return $compte !== null && CompteGratuit::est($compte);
    }

    /**
     * L'abonnement qui court encore : en attente, en retard de paiement ou payé, période pas finie.
     *
     * @return LigneAbonnement|null
     */
    private function enCours(int $id): ?array
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $abonnement = $this->c->abonnements(new Portee($id))->enVigueur($maintenant);
        return $abonnement !== null && Abonnement::court(Abonnement::etat($abonnement, $maintenant)) ? $abonnement : null;
    }

    /**
     * @param string $saisi le code tapé (?code=), déjà nettoyé : promotion ou parrainage
     * @param bool $champ sans effet depuis D-0536 : le champ du code est toujours visible quand le paiement est en ligne
     * @param bool $soumis le champ a été envoyé : vide, il le dit
     */
    private function fenetre(string $rythme, ?string $erreur, int $code, string $saisi = '', bool $champ = false, ?int $artisan = null, bool $soumis = false): Response
    {
        $enLigne = $this->c->payrexxSimule() || $this->c->payrexx() !== null;
        $normal = ['mois' => Abonnement::montant($this->formule, 'mois'), 'an' => Abonnement::montant($this->formule, 'an')];
        // Le code accepté change le prix des deux cartes ; chacune garde son prix si le code ne donne rien à son rythme.
        $promo = ['code' => '', 'saisi' => $saisi, 'champ' => $enLigne, 'erreur' => null, 'mois' => null, 'an' => null, 'parrain' => null, 'credit' => false, 'grace' => null];
        if ($enLigne && $artisan !== null) {
            if ($saisi === '') {
                $promo['erreur'] = $soumis ? 'Saisissez votre code.' : null;
            } elseif ($soumis && $this->tropDEssais($artisan)) {
                $promo['erreur'] = Parrainage::TROP_D_ESSAIS;
            } else {
                $lu = $this->codePour($saisi, null, false, $artisan, $normal[$rythme], $rythme);
                $promo['erreur'] = $lu['refus'];
                // Un code soumis et refusé comme non valable compte pour le frein (SPEC P13).
                if ($soumis && $lu['refus'] === Parrainage::NON_VALABLE) {
                    $this->c->depotParrainages()->noterEssaiRefuse($artisan, $this->empreinteIp(), \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
                }
                if ($lu['refus'] === null && ($lu['code'] !== null || $lu['parrain'] !== null)) {
                    $promo['code'] = $lu['code']['code'] ?? $saisi;
                    $promo['parrain'] = $lu['parrain'];
                    foreach (['mois', 'an'] as $r) {
                        $reduction = $lu['code'] !== null ? CodePromo::reduction($lu['code'], $r, $normal[$r]) : Parrainage::reductionFilleul($normal[$r], $r);
                        $promo[$r] = $reduction === null ? null : ['prix' => Abonnement::prix($reduction['montant']), 'periodes' => $reduction['periodes'], 'centimes' => $reduction['montant']];
                    }
                }
            }
        }
        // Sans code accepté : un parrain qui s'abonne voit ses mois acquis sur les deux cartes (parrainage, SPEC P8).
        if ($enLigne && $artisan !== null && $promo['code'] === '') {
            foreach (['mois', 'an'] as $r) {
                $credit = $this->c->parrainages()->reductionEnAttente($artisan, $normal[$r], $r, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
                if ($credit !== null) {
                    $promo[$r] = ['prix' => Abonnement::prix($credit['montant']), 'periodes' => 1, 'centimes' => $credit['montant']];
                    $promo['credit'] = true;
                    // « Votre mois à moitié prix, grâce à … » (maquette validée le 21 décembre 2026) : le filleul du mois pris.
                    $promo['grace'] = $this->c->depotParrainages()->filleulDuProchainMois($artisan);
                }
            }
        }
        $du = $promo[$rythme]['centimes'] ?? $normal[$rythme];
        return $this->page('abonnement_nouveau.html.twig', [
            'rythme' => $rythme,
            'promo' => $promo,
            'prix' => Abonnement::prix($du),
            // Les deux cartes : les montants de Compte\Abonnement (revue du 6 décembre, correction 7).
            'formule' => $this->formule,
            'nom_formule' => Abonnement::nom($this->formule),
            'utilisateurs' => Abonnement::UTILISATEURS[$this->formule] . ' utilisateur' . (Abonnement::UTILISATEURS[$this->formule] > 1 ? 's' : ''),
            'quota_mois' => Abonnement::offres($this->formule),
            'jours_pour_payer' => Abonnement::JOURS_POUR_PAYER,
            'mois' => Abonnement::prix(Abonnement::parMois($this->formule, 'mois')),
            'an_par_mois' => Abonnement::prix(Abonnement::parMois($this->formule, 'an')),
            'an' => Abonnement::prix(Abonnement::montant($this->formule, 'an')),
            'vente' => $this->c->payrexxSimule() || $this->c->payrexx() !== null || $this->c->factureAbonnement()->venteOuverte(),
            // Paiement en ligne (Payrexx ou mode simulé) : la fenêtre de la maquette validée (docs/plans/2026-11-23_paiement-payrexx).
            'en_ligne' => $this->c->payrexxSimule() || $this->c->payrexx() !== null,
            'economie' => Abonnement::prix(Abonnement::montant($this->formule, 'mois') * 12 - Abonnement::montant($this->formule, 'an')),
            'erreur' => $erreur,
        ], $code);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        // La rubrique « Abonnement » s'ouvre dans le cadre des réglages : il lui faut la liste des rubriques.
        if ($gabarit === 'abonnement.html.twig') {
            $id = $this->c->garde()->artisanCourant();
            $vars['sommaire'] = $id === null ? null : ReglagesControleur::sommaire($this->c, new Portee($id));
        }
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
