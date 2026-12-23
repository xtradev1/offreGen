<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;

/**
 * Les courriels de l'abonnement (docs/plans/2026-12-06_parcours-achat/SPEC.md, B5 et E) : la facture à l'artisan,
 * PDF joint ; l'avis à Xavier à chaque demande ; « Paiement reçu, merci » quand l'administration marque payé. Textes de
 * l'artisan relus (SPEC, lot du 6 décembre), signés comme BienvenueGratuite ; l'avis à Xavier est interne.
 *
 * L'avis part à l'adresse de contact de XtraDev (Conteneur::adresseDeContact), celle du formulaire de contact du site.
 */
final class CourrielsAbonnement
{
    private const NB = "\u{00A0}";

    /**
     * Le texte du courriel de la facture quand l'abonnement attend son paiement pour ouvrir la dictée : le compte a déjà
     * eu un abonnement resté sans paiement (revue du 6 décembre, correction 1 ; texte relu, à changer ici seulement).
     */
    private const FACTURE_SANS_DICTEE = "Vous pourrez dicter une fois votre paiement reçu. La QR-facture de {montant} est jointe, à payer d'ici le {echeance}.";

    public function __construct(
        private readonly Messagerie $messagerie,
        private readonly ClockInterface $horloge,
        private readonly string $signataire,
        private readonly string $contact,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
    ) {
    }

    /**
     * @param array{numero: string, formule: string, montant_centimes: int, echeance: string, dictee_avant_paiement: int|bool} $abonnement
     * @param bool $premier le compte n'a encore jamais payé : la garantie de 30 jours est rappelée
     */
    public function envoyerFacture(array $abonnement, string $courriel, string $pdf, bool $premier): void
    {
        $nom = 'Dicta ' . ucfirst($abonnement['formule']);
        $montant = Abonnement::prix($abonnement['montant_centimes']);
        $echeance = Abonnement::dateEnClair($abonnement['echeance'], $this->horloge->now());
        (new Courriel(
            "Votre facture $nom",
            (bool) $abonnement['dictee_avant_paiement'] ? "Votre abonnement $nom est ouvert." : "Votre facture $nom",
            (bool) $abonnement['dictee_avant_paiement']
                ? 'Vous pouvez dicter dès maintenant' . self::NB . ': ' . Abonnement::offres($abonnement['formule']) . " offres par mois. La QR-facture de $montant est jointe, à payer d'ici le $echeance."
                : strtr(self::FACTURE_SANS_DICTEE, ['{montant}' => $montant, '{echeance}' => $echeance]),
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            $premier ? ['Si Dicta ne vous convient pas dans les 30 jours, je vous rembourse.'] : [],
            null,
            $this->signataire,
            $this->contact,
        ))->envoyerAvecPiece($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication, 'Facture-' . $abonnement['numero'] . '.pdf', $pdf);
    }

    /**
     * À Xavier : un compte vient de demander un abonnement. Interne : le compte, la facture, l'échéance.
     *
     * @param array{numero: string, formule: string, rythme: string, montant_centimes: int, echeance: string} $abonnement
     */
    public function avertirDemande(array $abonnement, int $artisanId, string $entreprise, string $courriel): void
    {
        (new Courriel(
            'Abonnement demandé' . self::NB . ": $entreprise",
            'Abonnement demandé' . self::NB . ": $entreprise",
            "$entreprise ($courriel) a demandé Dicta " . ucfirst($abonnement['formule']) . ($abonnement['rythme'] === 'an' ? ", à l'année" : ', au mois')
                . '. Facture ' . $abonnement['numero'] . ', ' . Abonnement::prix($abonnement['montant_centimes']) . ", à payer d'ici le "
                . Abonnement::dateEnClair($abonnement['echeance'], $this->horloge->now()) . '.',
            'Voir sa fiche',
            $this->adresseApplication . '/admin/artisans/' . $artisanId,
        ))->envoyer($this->messagerie, $this->contact, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * À Xavier : une demande « Sur mesure » (docs/plans/2026-11-23_paiement-payrexx, SPEC A7, D-0047). Il répond par
     * courriel ; rien n'est promis à l'écran.
     *
     * @param array{offres: int, utilisateurs: int, entreprise: string, courriel: string, telephone: string} $demande
     */
    public function avertirSurMesure(array $demande, int $artisanId): void
    {
        (new Courriel(
            'Sur mesure' . self::NB . ': ' . $demande['entreprise'],
            'Sur mesure' . self::NB . ': ' . $demande['entreprise'],
            $demande['entreprise'] . ' demande une offre sur mesure' . self::NB . ': environ ' . $demande['offres'] . ' offres par mois, '
                . $demande['utilisateurs'] . ' utilisateur' . ($demande['utilisateurs'] > 1 ? 's' : '') . '. Courriel' . self::NB . ': ' . $demande['courriel']
                . ($demande['telephone'] === '' ? '' : ', téléphone' . self::NB . ': ' . $demande['telephone']) . '.',
            'Voir sa fiche',
            $this->adresseApplication . '/admin/artisans/' . $artisanId,
        ))->envoyer($this->messagerie, $this->contact, $this->nomApplication, $this->adresseApplication);
    }

    /** À Xavier : une alerte du paiement par Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC F). Interne. */
    public function alerterPaiement(string $sorte, string $texte, int $cas): void
    {
        (new Courriel(
            'Paiement' . self::NB . ": $sorte",
            'Paiement' . self::NB . ": $sorte",
            $texte . ($cas > 1 ? " ($cas cas depuis la dernière alerte.)" : ''),
            "Ouvrir l'administration",
            $this->adresseApplication . '/admin',
        ))->envoyer($this->messagerie, $this->contact, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * À Xavier : le récapitulatif des comptes et des abonnements (Compte\RecapitulatifAdmin, registre D-0084). Interne.
     *
     * @param list<string> $lignes
     */
    public function envoyerRecapitulatif(string $sujet, string $titre, string $texte, array $lignes): void
    {
        (new Courriel(
            $sujet,
            $titre,
            $texte,
            "Ouvrir l'administration",
            $this->adresseApplication . '/admin',
            $lignes,
            'Ce récapitulatif part le matin, seulement s\'il y a du nouveau. Réglage RECAPITULATIF du .env' . self::NB . ': jour, semaine ou aucun.',
        ))->envoyer($this->messagerie, $this->contact, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * À Xavier, le jour de la dernière offre gratuite d'un compte (SPEC E2) : le compte et son métier, jamais son
     * téléphone (il se lit dans l'administration, réservé à l'administrateur).
     */
    public function avertirPlafond(int $artisanId, string $entreprise, string $courriel, ?string $metier, int $offres): void
    {
        (new Courriel(
            'Offres gratuites faites' . self::NB . ": $entreprise",
            'Offres gratuites faites' . self::NB . ": $entreprise",
            "$entreprise ($courriel" . ($metier === null ? '' : ", $metier") . ') a dicté sa ' . ($offres === 1 ? '1re' : "{$offres}e") . ' offre gratuite, la dernière.',
            'Voir sa fiche',
            $this->adresseApplication . '/admin/artisans/' . $artisanId,
        ))->envoyer($this->messagerie, $this->contact, $this->nomApplication, $this->adresseApplication);
    }

    /** @param array{formule: string, montant_centimes: int, fin: string} $abonnement */
    public function envoyerPaiementRecu(array $abonnement, string $courriel): void
    {
        (new Courriel(
            'Paiement reçu, merci',
            'Paiement reçu, merci',
            'Votre paiement de ' . Abonnement::prix($abonnement['montant_centimes']) . ' est arrivé. Votre abonnement Dicta ' . ucfirst($abonnement['formule'])
                . " court jusqu'au " . Abonnement::dateEnClair($abonnement['fin'], $this->horloge->now()) . '.',
            '',
            '',
            [],
            null,
            $this->signataire,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Premier paiement confirmé par Payrexx, facture jointe (registre D-0268, courriel validé le 11 décembre 2026 ; tous
     * les courriels de l'abonnement Payrexx sont signés du seul nom du produit).
     *
     * @param array{rythme: string, paye: int, normal: int, periodes: int, retour: string}|null $tarif un code de promotion
     *        (registre D-0225, D-0339) : le prix payé, le prix normal, le nombre de prélèvements réduits, ce premier
     *        compris, et le jour du premier prélèvement au prix normal (AAAA-MM-JJ)
     */
    public function envoyerOuvert(string $formule, string $numero, string $courriel, string $pdf, ?array $tarif = null): void
    {
        $nom = 'Dicta ' . ucfirst($formule);
        $preferentiel = '';
        if ($tarif !== null) {
            $an = $tarif['rythme'] === 'an';
            $preferentiel = "\n\nVotre tarif préférentiel est activé" . self::NB . ': ' . Abonnement::prix($tarif['paye'])
                // Un seul mois réduit : « le premier mois » (D-0351, relu) ; « par mois pendant 1 mois » se lisait mal.
                . ($an ? ' la première année' : ($tarif['periodes'] === 1 ? ' le premier mois' : ' par mois pendant ' . $tarif['periodes'] . self::NB . 'mois'))
                . '. Vous passerez au tarif normal de ' . Abonnement::prix($tarif['normal']) . ($an ? ' par an' : ' par mois')
                . ' le ' . str_replace(' ', self::NB, Abonnement::dateEnClair($tarif['retour'], $this->horloge->now())) . '.';
        }
        (new Courriel(
            "Votre abonnement $nom",
            "Votre abonnement $nom est ouvert.",
            'Votre paiement est bien arrivé, la facture est jointe.' . $preferentiel,
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            [],
            null,
            null,
            $this->contact,
        ))->envoyerAvecPiece($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication, "Facture-$numero.pdf", $pdf);
    }

    /**
     * Au parrain, le jour où un filleul a payé son deuxième mois (docs/plans/2026-12-19_parrainage, SPEC P5). Le titre
     * suit sa situation : au mois, à l'année (un mois offert, D-0527), ou sans abonnement (le mois l'attend). Textes
     * proposés sur la maquette du 19 décembre 2026, pas encore validés par Xavier (Q6).
     */
    public function envoyerMoisAcquis(string $courriel, string $filleul, string $code, string $situation): void
    {
        $titre = match ($situation) {
            'an' => 'Un mois vous est offert',
            'gratuit' => 'Un mois à moitié prix vous attend',
            default => 'Votre prochain mois est à moitié prix',
        };
        (new Courriel(
            $titre,
            $titre,
            $filleul . ' continue avec Dicta. Merci de nous avoir recommandés.',
            'Ouvrir Dicta',
            $this->adresseApplication . '/reglages/parrainage',
            [],
            'Votre code' . self::NB . ': ' . $code,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /** Chaque renouvellement confirmé, facture jointe (registre D-0268). */
    public function envoyerRenouvele(string $formule, string $numero, string $courriel, string $pdf): void
    {
        (new Courriel(
            'Votre facture Dicta ' . ucfirst($formule),
            'Paiement reçu, merci',
            'La facture est jointe.',
            '',
            '',
            [],
            null,
            null,
            $this->contact,
        ))->envoyerAvecPiece($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication, "Facture-$numero.pdf", $pdf);
    }

    /**
     * Prélèvement refusé au renouvellement (registre D-0268). Le bouton dit « Payer », comme le ruban et la fenêtre de
     * refus (registre D-0270) : sur la page de paiement, le client prend la carte ou le TWINT de son choix.
     *
     * @param \DateTimeInterface|null $quand le jour du refus ; null : aujourd'hui
     */
    /** @param string|null $fermeLe le jour où la dictée fermera (Y-m-d), pour un refus reçu avant l'échéance (D-0429) */
    public function envoyerRefuse(int $centimes, ?\DateTimeInterface $quand, string $courriel, ?string $fermeLe = null): void
    {
        $maintenant = $this->horloge->now();
        (new Courriel(
            "Votre paiement Dicta n'a pas abouti",
            'Paiement refusé',
            'Le prélèvement de ' . Abonnement::prix($centimes) . ' du ' . Abonnement::dateEnClair($quand ?? $maintenant, $maintenant) . " a été refusé.\n\n"
                . ($fermeLe === null ? 'La dictée est fermée. Vos offres restent accessibles.'
                    : 'Sans paiement, la dictée ferme le ' . Abonnement::dateEnClair($fermeLe, $maintenant) . '. Changez de moyen de paiement'
                        . self::NB . ': Dicta réessaie aussitôt.'),
            $fermeLe === null ? 'Payer' : 'Changer de moyen de paiement',
            $this->adresseApplication . '/abonnement',
            ['Une question' . self::NB . '? Répondez simplement à ce courriel.'],
            null,
            null,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Passage d'Équipe à Solo programmé (D-0432 ; maquette validée le 16 décembre, D-0435).
     *
     * @param list<string> $noms les personnes qui perdent l'accès
     * @param string $effet le jour du passage (Y-m-d)
     * @param string $limite le dernier jour où « Garder Équipe » l'annule (Y-m-d)
     */
    public function envoyerPassageSolo(string $effet, array $noms, int $centimes, string $rythme, string $limite, string $courriel): void
    {
        $maintenant = $this->horloge->now();
        $date = Abonnement::dateEnClair($effet, $maintenant);
        $qui = self::enumerer($noms);
        $plusieurs = count($noms) > 1;
        (new Courriel(
            'Passage à Solo le ' . $date,
            'Passage à Solo le ' . $date . '.',
            "Votre abonnement passe à Solo le $date. Jusque-là, rien ne change.\n\n"
                . ($qui === '' ? '' : "Ce jour-là, $qui " . ($plusieurs ? 'perdent' : 'perd') . " l'accès à Dicta. " . ($plusieurs ? 'Leurs' : 'Ses') . ' offres restent dans votre compte. ')
                . 'Ensuite, ' . Abonnement::prix($centimes) . ($rythme === 'an' ? ' par an.' : ' par mois.'),
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            ["Vous changez d'avis" . self::NB . '? «' . self::NB . 'Garder Équipe' . self::NB . '» dans Abonnement, avant le ' . Abonnement::dateEnClair($limite, $maintenant) . '.'],
            null,
            null,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * « Noé Essai », « Noé Essai et Léa Essai », « A, B et C ».
     *
     * @param list<string> $noms
     */
    public static function enumerer(array $noms): string
    {
        if (count($noms) < 2) {
            return implode('', $noms);
        }
        return implode(', ', array_slice($noms, 0, -1)) . ' et ' . $noms[count($noms) - 1];
    }

    /** Un prélèvement remboursé depuis l'administration (maquette validée le 15 décembre, D-0405). */
    public function envoyerRembourse(string $numero, int $centimes, string $courriel): void
    {
        (new Courriel(
            'Remboursement de ' . Abonnement::prix($centimes),
            'Remboursement effectué.',
            'Dicta vous a remboursé ' . Abonnement::prix($centimes) . " (facture $numero). Le montant revient sur votre moyen de paiement d'ici quelques jours.",
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            [],
            null,
            null,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /** Un nouveau moyen de paiement enregistré (D-0405, D-0407, mots de Xavier). $moyen : « PostFinance Pay », « Visa ···· 4242 ». */
    public function envoyerMoyen(string $formule, string $moyen, string $courriel): void
    {
        (new Courriel(
            'Nouveau moyen de paiement enregistré',
            'Votre nouveau moyen de paiement a bien été enregistré.',
            'Les prochains paiements de votre abonnement Dicta ' . Abonnement::nom($formule) . " passeront par $moyen.",
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            [],
            null,
            null,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Renouvellement arrêté, par l'artisan ou depuis Payrexx (registre D-0268). $fin : le dernier jour payé (AAAA-MM-JJ).
     */
    public function envoyerArrete(string $formule, string $fin, string $courriel): void
    {
        (new Courriel(
            'Votre renouvellement Dicta est arrêté',
            'Votre renouvellement est arrêté.',
            'Votre demande est bien prise en compte. Votre abonnement Dicta ' . ucfirst($formule) . " reste ouvert jusqu'au "
                . Abonnement::dateEnClair($fin, $this->horloge->now()) . ". Vos offres restent accessibles ensuite.\n\n"
                . 'Quelque chose ne vous convenait pas' . self::NB . '? Dites-le en répondant à ce courriel' . self::NB . ': il y a souvent une solution.',
            'Ouvrir Dicta',
            $this->adresseApplication . '/abonnement',
            [],
            null,
            null,
            $this->contact,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }
}
