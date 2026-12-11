<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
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

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** La fenêtre d'abonnement, ?rythme=mois (par défaut) ou an. Un abonnement qui court ramène à sa facture (SPEC A6). */
    public function nouveau(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if ($this->enCours($id) !== null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $rythme = $requete->query->getString('rythme');
        return $this->fenetre(isset(Abonnement::MOIS[$rythme]) ? $rythme : 'mois', null, 200);
    }

    public function creer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $rythme = $requete->request->getString('rythme');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if (!isset(Abonnement::MOIS[$rythme])) {
            return $this->fenetre('mois', 'Choisissez au mois ou à l\'année.', 422);
        }
        if ($this->c->payrexxSimule()) {
            return $this->creerSimule($id, $rythme);
        }
        $payrexx = $this->c->payrexx();
        if ($payrexx !== null) {
            return $this->creerPayrexx($requete, $id, $rythme, $payrexx);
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
            $abonnement = $depot->ouvrir('solo', $rythme, $maintenant, $facture->iban());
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
        $portee = new Portee($id);
        $abonnement = $this->enCours($id);
        if ($abonnement === null) {
            $gratuit = $this->c->etatCompteGratuit($id);
            return $this->page('abonnement.html.twig', ['abonnement' => null, 'epuise' => $gratuit !== null && $gratuit['epuise'], 'offres' => $gratuit['offres'] ?? 0,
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
                + ['paiements' => $this->paiementsVus($portee), 'reprise' => $reprise]);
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
    private function creerPayrexx(Request $requete, int $id, string $rythme, Payrexx $payrexx, bool $reprise = false): Response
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
            $abonnement = $depot->ouvrirPayrexx('solo', $rythme, $maintenant, $reprise);
        } catch (\DomainException) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->c->droitDeDicter()->oublier();
        // Un jeton propre à la tentative : un lien « abandon » venu d'ailleurs n'annule rien (revue sécurité du 8 décembre, 6).
        $jeton = bin2hex(random_bytes(12));
        $requete->getSession()->set(self::JETON_RETOUR, $jeton);
        try {
            $donnees = $payrexx->creerPage($abonnement['montant_centimes'], $this->c->prefixePayrexx() . '-' . $abonnement['numero'],
                'Abonnement Dicta Solo, ' . ($rythme === 'an' ? 'annuel' : 'mensuel'), $this->adresseDeRetour($requete) . '?t=' . $jeton, $this->periodicite($rythme), [],
                $this->c->artisans()->parId($id)['courriel'] ?? null);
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
        if (!$reprise) {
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
        if ($this->c->payrexxSimule()) {
            return $this->creerSimule($id, $refuse['rythme'], true);
        }
        $payrexx = $this->c->payrexx();
        return $payrexx === null ? new RedirectResponse('/abonnement', 303) : $this->creerPayrexx($requete, $id, $refuse['rythme'], $payrexx, true);
    }

    /** Mode simulé (SPEC E4) : la tentative s'ouvre comme avec Payrexx, la page de paiement est celle de Dicta. */
    private function creerSimule(int $id, string $rythme, bool $reprise = false): Response
    {
        try {
            $abonnement = $this->c->abonnements(new Portee($id))->ouvrirPayrexx('solo', $rythme, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()), $reprise);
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
        $montant = Abonnement::prix(Abonnement::montant($ligne['formule'], $ligne['rythme']));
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
        return [
            'abonnement' => $abonnement,
            'payrexx' => true,
            'etat' => $etat,
            'arrete' => $arrete,
            'quota_mois' => $quota,
            'compteur' => $ouvert ? ['dictees' => $quota - ($droit['restantes'] ?? $quota), 'quota' => $quota,
                'repart' => Abonnement::dateEnClair($derniere ? $abonnement['fin'] : $fenetre['suivante'], $maintenant)] : null,
            'fin' => Abonnement::dateEnClair($abonnement['fin'], $maintenant),
            'montant' => Abonnement::prix($abonnement['montant_centimes']),
            'refuse_le' => $abonnement['refuse_le'] === null ? null : Abonnement::dateEnClair(Dates::depuisBase($abonnement['refuse_le']), $maintenant),
            'simule' => $this->c->payrexxSimule(),
            'refus' => $droit['ouvert'] ? null : $droit['refus'],
        ];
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
        if (!$this->c->payrexxSimule()) {
            try {
                if ($payrexx === null || $abonnement['payrexx_abonnement_id'] === null) {
                    throw new PayrexxRefus('Abonnement Payrexx inconnu.');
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

    /**
     * « Changer de carte » et « Payer » (D-0029) : l'espace de l'abonnement chez Payrexx. Le lien vient de l'API ; son nom
     * n'est pas documenté (PLAN, décision fragile 3, essai C7) : sans lien, l'artisan est renvoyé au courriel de Payrexx.
     */
    public function carte(Request $requete): Response
    {
        $abonnement = $this->enCours($requete->attributes->getInt('_artisan'));
        if ($abonnement === null || $abonnement['moyen'] !== 'payrexx') {
            return new RedirectResponse('/abonnement', 303);
        }
        // Prélèvement refusé : l'écran Abonnement porte « Payer » (registre D-0270).
        if (Abonnement::etat($abonnement, \DateTimeImmutable::createFromInterface($this->c->horloge()->now())) === 'refuse') {
            return new RedirectResponse('/abonnement', 303);
        }
        if ($this->c->payrexxSimule()) {
            return new RedirectResponse('/payrexx/simule/' . $abonnement['numero'], 303);
        }
        $payrexx = $this->c->payrexx();
        if ($payrexx !== null && $abonnement['payrexx_abonnement_id'] !== null) {
            try {
                $donnees = $payrexx->abonnement($abonnement['payrexx_abonnement_id']);
                $ligne = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
                foreach (['link', 'customerPortalLink', 'manageLink'] as $cle) {
                    if (is_string($ligne[$cle] ?? null) && self::chezPayrexx($ligne[$cle])) {
                        return new RedirectResponse($ligne[$cle], 303);
                    }
                }
            } catch (PayrexxRefus $e) {
                $this->c->journal()->error('Payrexx : lecture de l\'abonnement refusée (' . $e->getCode() . ') : ' . $e->getMessage());
                $this->c->alertesPayrexx()->signaler('api', 'lecture de ' . $abonnement['numero'] . ' : ' . $e->getMessage(), \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
            }
        }
        Flash::dire($requete, 'info', "Ouvrez le lien « Gérer l'abonnement » du dernier courriel de Payrexx.");
        return new RedirectResponse('/abonnement', 303);
    }

    /** La fenêtre du prélèvement refusé (maquette validée P2 B) ; sans refus, l'écran Abonnement. */
    public function refus(Request $requete): Response
    {
        $droit = $this->c->droitDeDicter()->pour($requete->attributes->getInt('_artisan'));
        if ($droit['motif'] !== 'refuse') {
            return new RedirectResponse('/abonnement', 303);
        }
        return $this->page('abonnement_refus.html.twig', ['montant' => Abonnement::prix((int) ($droit['abonnement']['montant_centimes'] ?? 0))]);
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
     * Le rythme chez Payrexx : un mois ou un an, sans préavis. En mode test seulement, PAYREXX_INTERVALLE_TEST (P1D) fait
     * renouveler chaque jour (SPEC E1).
     *
     * @return array{intervalle: string, periode: string, preavis: string}
     */
    private function periodicite(string $rythme): array
    {
        $test = $this->c->parametre('PAYREXX_MODE') === 'test' ? $this->c->parametre('PAYREXX_INTERVALLE_TEST') : '';
        $duree = preg_match('/^P\d+[DMY]$/', $test) === 1 ? $test : ($rythme === 'an' ? 'P1Y' : 'P1M');
        return ['intervalle' => $duree, 'periode' => $duree, 'preavis' => 'P0D'];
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

    private function fenetre(string $rythme, ?string $erreur, int $code): Response
    {
        return $this->page('abonnement_nouveau.html.twig', [
            'rythme' => $rythme,
            'prix' => Abonnement::prix(Abonnement::montant('solo', $rythme)),
            // Les deux cartes : les montants de Compte\Abonnement (revue du 6 décembre, correction 7).
            'quota_mois' => Abonnement::offres('solo'),
            'jours_pour_payer' => Abonnement::JOURS_POUR_PAYER,
            'mois' => Abonnement::prix(Abonnement::parMois('solo', 'mois')),
            'an_par_mois' => Abonnement::prix(Abonnement::parMois('solo', 'an')),
            'an' => Abonnement::prix(Abonnement::montant('solo', 'an')),
            'vente' => $this->c->payrexxSimule() || $this->c->payrexx() !== null || $this->c->factureAbonnement()->venteOuverte(),
            // Paiement en ligne (Payrexx ou mode simulé) : la fenêtre de la maquette validée (docs/plans/2026-11-23_paiement-payrexx).
            'en_ligne' => $this->c->payrexxSimule() || $this->c->payrexx() !== null,
            'economie' => Abonnement::prix(Abonnement::montant('solo', 'mois') * 12 - Abonnement::montant('solo', 'an')),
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
