<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Adresse\Adresse;
use OffreGen\Facture\QrFacture;
use OffreGen\Facture\SectionPaiement;
use OffreGen\Http\Formats;
use OffreGen\Offre\DocumentPdf;
use Twig\Environment;

/**
 * La QR-facture d'un abonnement (docs/plans/2026-12-06_parcours-achat/SPEC.md, section B), en attendant Payrexx. Le
 * créancier vient du .env (VENTE_IBAN, VENTE_CREANCIER, VENTE_RUE, VENTE_NPA, VENTE_LOCALITE) : aucun IBAN ni aucune
 * adresse dans le dépôt. Le débiteur est l'entreprise du compte, omis si son adresse ne passe pas la norme
 * (QrFacture::section). Un seul moteur de QR (QrFacture) et de PDF (DocumentPdf).
 *
 * Le PDF se rend à chaque demande, avec les réglages du moment : la référence est figée en base, l'IBAN ne l'est pas.
 */
final class FactureAbonnement
{
    /**
     * @param array{iban: string, creancier: string, rue: string, npa: string, localite: string, ide?: string} $vente
     * @param string $feuille le chemin de public/css/document.css (styles de la section de paiement)
     */
    public function __construct(
        private readonly array $vente,
        private readonly DocumentPdf $documentPdf,
        private readonly Environment $twig,
        private readonly string $feuille,
    ) {
    }

    /** VENTE_IBAN valide et l'adresse du créancier posée (nom, NPA, localité) : sans eux, aucun abonnement ne se crée. */
    public function venteOuverte(): bool
    {
        return $this->iban() !== '' && trim($this->vente['creancier']) !== '' && trim($this->vente['npa']) !== '' && trim($this->vente['localite']) !== '';
    }

    /**
     * La section de paiement, ou la raison de son absence (constantes de QrFacture).
     *
     * @param array{numero: string, reference: string|null, montant_centimes: int} $abonnement
     */
    public function sectionPaiement(array $abonnement, Reglages $debiteur): SectionPaiement|string
    {
        return QrFacture::section(trim($this->vente['creancier']), $this->adresse(), $this->iban(), $abonnement['reference'], $abonnement['numero'],
            $abonnement['montant_centimes'], $debiteur->entreprise, $debiteur->adresse);
    }

    /**
     * Le PDF A4 : en-tête du créancier, la ligne « Dicta Solo, du … au … », le total, « TVA : non assujettie » et la
     * section de paiement au bas de la page. Une facture annulée le dit, sans section.
     *
     * @param array{numero: string, reference: string|null, montant_centimes: int, formule: string, rythme: string, demande_le: string, debut: string, fin: string, echeance: string, statut: string, annule_le: string|null} $abonnement
     */
    public function pdf(array $abonnement, Reglages $debiteur): string
    {
        $annule = $abonnement['statut'] === Abonnement::ANNULE;
        $section = $annule ? null : $this->sectionPaiement($abonnement, $debiteur);
        $qr = $section instanceof SectionPaiement ? $section : null;
        $html = $this->twig->render('document/abonnement.html.twig', [
            'css' => $this->documentPdf->policesCss() . (string) file_get_contents($this->feuille),
            'creancier' => trim($this->vente['creancier']),
            'creancier_adresse' => $this->adresse()->lignes(),
            'debiteur' => $debiteur->entreprise,
            'debiteur_adresse' => $debiteur->adresse->lignes(),
            'numero' => $abonnement['numero'],
            'date' => Formats::dateLongue($abonnement['demande_le']),
            'echeance' => Formats::dateLongue($abonnement['echeance']),
            'ligne' => 'Dicta ' . Abonnement::nom($abonnement['formule']) . ', du ' . Formats::dateLongue($abonnement['debut']) . ' au ' . Formats::dateLongue($abonnement['fin']),
            'montant' => $abonnement['montant_centimes'],
            'annulee' => $annule,
            'annulee_le' => $annule && $abonnement['annule_le'] !== null ? Formats::dateLongue($abonnement['annule_le']) : null,
            'qr' => $qr,
            'sans_section' => $annule || $qr !== null ? null : $section,
            'pdf' => true,
            'qr_place' => $qr === null ? null : 'bas',
        ]);
        return $this->documentPdf->rendre($html);
    }

    /**
     * Le PDF de la facture d'un prélèvement confirmé par Payrexx (registre D-0228) : même en-tête, la ligne « Dicta
     * Solo, du … au … », le total, « TVA : non assujettie », et à la place de l'échéance le jour et le moyen du paiement.
     *
     * @param array{numero: string, montant_centimes: int, paye_le: string, debut: string, fin: string, marque: string|null, fin_carte: string|null, formule: string, rythme: string, deduction_centimes?: int|null, deduction_jours?: int|null, premier?: int, prix_normal_centimes?: int|string|null, code_promo?: string|null, remise_pourcent?: int|string|null, parrainage?: string|null, parrainage_mois?: int|string|null} $paiement
     */
    public function pdfPayee(array $paiement, Reglages $debiteur): string
    {
        $jour = Formats::dateLongue($paiement['paye_le']);
        $html = $this->twig->render('document/abonnement_paye.html.twig', [
            'css' => $this->documentPdf->policesCss() . (string) file_get_contents($this->feuille),
            'creancier' => trim($this->vente['creancier']),
            'creancier_ligne' => implode(', ', array_filter([trim($this->vente['rue']), trim($this->vente['npa'] . ' ' . $this->vente['localite'])])),
            'debiteur' => $debiteur->entreprise,
            'debiteur_adresse' => $debiteur->adresse->lignes(),
            'numero' => $paiement['numero'],
            'date' => $jour,
            'paiement' => "Payée le $jour" . self::moyen($paiement['marque'], $paiement['fin_carte']),
            'produit' => 'Dicta ' . Abonnement::nom($paiement['formule']),
            // Le premier prélèvement d'un passage de Solo à Équipe (D-0357) : Équipe, Solo non utilisé, total.
            'deduction' => ($paiement['premier'] ?? 0) === 1 && isset($paiement['deduction_centimes']) ? ['centimes' => $paiement['deduction_centimes'], 'jours' => (int) ($paiement['deduction_jours'] ?? 0)] : null,
            // Payé au prix réduit d'un code (D-0470) : le code, son pourcentage et la réduction en francs.
            'remise' => ($paiement['parrainage'] ?? null) === null && ($paiement['code_promo'] ?? null) !== null && ($paiement['prix_normal_centimes'] ?? null) !== null
                ? ['code' => (string) $paiement['code_promo'], 'pourcent' => (int) ($paiement['remise_pourcent'] ?? 0),
                   'centimes' => (int) $paiement['prix_normal_centimes'] - $paiement['montant_centimes']]
                : null,
            // Payé avec le rabais d'un parrainage (docs/plans/2026-12-19_parrainage, D-0536) : sa ligne, à la place de celle d'un code.
            'parrainage' => ($paiement['parrainage'] ?? null) !== null && ($paiement['prix_normal_centimes'] ?? null) !== null
                ? ['libelle' => Parrainage::ligneDeFacture((string) $paiement['parrainage'], $paiement['rythme'], $paiement['code_promo'] ?? null, max(1, (int) ($paiement['parrainage_mois'] ?? 1))),
                   'centimes' => (int) $paiement['prix_normal_centimes'] - $paiement['montant_centimes']]
                : null,
            'rythme' => 'Abonnement ' . ($paiement['rythme'] === 'an' ? 'annuel' : 'mensuel'),
            'periode_1' => 'du ' . Formats::dateLongue($paiement['debut']),
            'periode_2' => 'au ' . Formats::dateLongue($paiement['fin']),
            'ide' => trim($this->vente['ide'] ?? ''),
            'logo_clair' => 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(dirname($this->feuille, 2) . '/img/dicta-logo-clair.svg')),
            'montant' => $paiement['montant_centimes'],
            'pdf' => true,
        ]);
        return $this->documentPdf->rendre($html);
    }

    /** « par Visa, carte finissant par 4242 », « par TWINT », ou rien quand Payrexx n'a pas donné le moyen. */
    public static function moyen(?string $marque, ?string $finCarte): string
    {
        if ($marque === null || $marque === '') {
            return '';
        }
        $nom = ['twint' => 'TWINT', 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'american-express' => 'American Express', 'postfinance-card' => 'PostFinance Card'][$marque] ?? ucfirst($marque);
        return " par $nom" . ($finCarte === null || $finCarte === '' ? '' : ", carte finissant par $finCarte");
    }

    /** L'IBAN du .env, sans espaces ; vide s'il manque ou ne passe pas le contrôle. */
    public function iban(): string
    {
        return Iban::lire($this->vente['iban']) ?? '';
    }

    /** La rue du .env porte son numéro (« Rue de l'Essai 4 ») : la norme l'accepte dans le champ de la rue. */
    private function adresse(): Adresse
    {
        return new Adresse(trim($this->vente['rue']), '', trim($this->vente['npa']), trim($this->vente['localite']));
    }
}
