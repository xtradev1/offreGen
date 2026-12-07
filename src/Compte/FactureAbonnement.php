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
     * @param array{iban: string, creancier: string, rue: string, npa: string, localite: string} $vente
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
            'ligne' => 'Dicta ' . ucfirst($abonnement['formule']) . ', du ' . Formats::dateLongue($abonnement['debut']) . ' au ' . Formats::dateLongue($abonnement['fin']),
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
