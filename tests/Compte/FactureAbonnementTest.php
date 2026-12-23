<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Adresse\Adresse;
use OffreGen\Compte\FactureAbonnement;
use OffreGen\Compte\Reglages;
use OffreGen\Facture\QrFacture;
use OffreGen\Facture\SectionPaiement;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\TextePdf;
use PHPUnit\Framework\TestCase;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\QrBill;

/**
 * La QR-facture d'un abonnement (docs/plans/2026-12-06_parcours-achat/SPEC.md, section B) : le créancier vient du
 * .env (VENTE_*), le débiteur est l'entreprise du compte, la charge utile passe le validateur de sprain/swiss-qr-bill.
 * IBAN d'exemple de la norme (QrFactureTest), aucune adresse réelle.
 *
 * @phpstan-import-type LigneAbonnement from \OffreGen\Donnees\DepotAbonnements
 */
final class FactureAbonnementTest extends TestCase
{
    public const VENTE = ['VENTE_IBAN' => 'CH93 0076 2011 6238 5295 7', 'VENTE_CREANCIER' => 'Créancier Exemple', 'VENTE_RUE' => "Rue de l'Essai 4",
        'VENTE_NPA' => '2800', 'VENTE_LOCALITE' => 'Delémont'];

    /** @param array<string, string> $env */
    private static function facture(array $env = self::VENTE): FactureAbonnement
    {
        return Monde::conteneur(env: $env + ['VENTE_IBAN' => '', 'VENTE_CREANCIER' => '', 'VENTE_RUE' => '', 'VENTE_NPA' => '', 'VENTE_LOCALITE' => ''])->factureAbonnement();
    }

    /** @return LigneAbonnement */
    private static function abonnement(string $statut = 'attente'): array
    {
        return ['id' => 12, 'artisan_id' => 3, 'formule' => 'solo', 'rythme' => 'an', 'montant_centimes' => 46800, 'numero' => 'DICTA-2026-0001',
            'reference' => QrFacture::reference('CH9300762011623852957', 12, 'DICTA-2026-0001'), 'demande_le' => '2026-12-06 10:00:00',
            'debut' => '2026-12-06', 'fin' => '2027-12-06', 'echeance' => '2026-12-16', 'statut' => $statut, 'paye_le' => null, 'marque_par' => null, 'annule_le' => null,
            'moyen' => 'qr', 'payrexx_page_id' => null, 'payrexx_abonnement_id' => null, 'payrexx_statut' => null, 'refuse_le' => null, 'nouvelle_le' => null,
            'verifie_le' => null, 'code_promo_id' => null, 'prix_normal_centimes' => null, 'reduit_restant' => 0, 'dictee_avant_paiement' => 1, 'dictee_ouverte_jusqu_au' => null, 'dictee_fermee_le' => null, 'payrexx_panne' => 0, 'deduction_centimes' => null, 'deduction_jours' => null,
            'payrexx_jeton' => null, 'jeton_marque' => null, 'jeton_fin_carte' => null, 'passage_solo_le' => null];
    }

    private static function debiteur(string $nom = 'Peinture Morel Sàrl', ?Adresse $adresse = null): Reglages
    {
        return new Reglages($nom, 810, true, $adresse ?? new Adresse('Chemin des Essais', '4', '1700', 'Fribourg'));
    }

    public function testLaVenteNeSOuvreQuAvecUnIbanValideEtLAdresseDuCreancier(): void
    {
        self::assertTrue(self::facture()->venteOuverte());
        self::assertFalse(self::facture([])->venteOuverte(), 'Sans réglage : la vente reste fermée (production).');
        self::assertFalse(self::facture(['VENTE_IBAN' => ''] + self::VENTE)->venteOuverte());
        self::assertFalse(self::facture(['VENTE_IBAN' => 'CH93 0076 2011 6238 5295 8'] + self::VENTE)->venteOuverte(), 'Clé fausse.');
        self::assertFalse(self::facture(['VENTE_CREANCIER' => ' '] + self::VENTE)->venteOuverte());
        self::assertFalse(self::facture(['VENTE_NPA' => ''] + self::VENTE)->venteOuverte());
        self::assertFalse(self::facture(['VENTE_LOCALITE' => ''] + self::VENTE)->venteOuverte());
        self::assertTrue(self::facture(['VENTE_RUE' => ''] + self::VENTE)->venteOuverte(), 'Une adresse sans rue passe la norme.');
    }

    public function testLaSectionPorteLeCreancierDuEnvEtLEntrepriseDuCompte(): void
    {
        $s = self::facture()->sectionPaiement(self::abonnement(), self::debiteur());
        self::assertInstanceOf(SectionPaiement::class, $s, is_string($s) ? $s : '');
        $l = explode("\n", $s->texte);
        self::assertSame(['SPC', '0200', '1', 'CH9300762011623852957', 'S', 'Créancier Exemple', "Rue de l'Essai 4", '', '2800', 'Delémont', 'CH'], array_slice($l, 0, 11));
        self::assertSame(['468.00', 'CHF', 'S', 'Peinture Morel Sàrl', 'Chemin des Essais', '4', '1700', 'Fribourg', 'CH', 'SCOR', self::abonnement()['reference'], 'Facture n° DICTA-2026-0001', 'EPD'], array_slice($l, 18));
        self::assertSame('CH93 0076 2011 6238 5295 7', $s->compte);
    }

    /** Critère de succès 2 de la SPEC : la charge utile, relue ligne à ligne, passe le validateur de la bibliothèque. */
    public function testLaChargeUtilePasseLeValidateurDeLaBibliotheque(): void
    {
        $s = self::facture()->sectionPaiement(self::abonnement(), self::debiteur());
        self::assertInstanceOf(SectionPaiement::class, $s);
        $l = explode("\n", $s->texte);
        self::assertCount(31, $l);
        $adresse = static fn (int $i): StructuredAddress => $l[$i + 2] === ''
            ? StructuredAddress::createWithoutStreet($l[$i + 1], $l[$i + 4], $l[$i + 5], $l[$i + 6])
            : StructuredAddress::createWithStreet($l[$i + 1], $l[$i + 2], $l[$i + 3] === '' ? null : $l[$i + 3], $l[$i + 4], $l[$i + 5], $l[$i + 6]);
        $bill = QrBill::create()
            ->setCreditor($adresse(4))
            ->setCreditorInformation(CreditorInformation::create($l[3]))
            ->setPaymentAmountInformation(PaymentAmountInformation::create($l[19], (float) $l[18]))
            ->setUltimateDebtor($adresse(20))
            ->setPaymentReference(PaymentReference::create($l[27], $l[28]))
            ->setAdditionalInformation(AdditionalInformation::create($l[29]));
        self::assertSame(0, $bill->getViolations()->count(), (string) $bill->getViolations());
        self::assertSame($s->texte, $bill->getQrCode()->getText(), 'La bibliothèque redonne la même charge utile.');
    }

    public function testUnCompteSansAdresseLaissePayableParVide(): void
    {
        $s = self::facture()->sectionPaiement(self::abonnement(), self::debiteur('Démo Peintre', new Adresse()));
        self::assertInstanceOf(SectionPaiement::class, $s);
        self::assertNull($s->debiteur);
    }

    public function testVenteFermeeLaSectionDitPourquoi(): void
    {
        self::assertSame(QrFacture::SANS_IBAN, self::facture([])->sectionPaiement(self::abonnement(), self::debiteur()));
    }

    public function testLePdfPorteLaLigneLeTotalLaMentionDeLaTvaEtLaSection(): void
    {
        $pdf = self::facture()->pdf(self::abonnement(), self::debiteur());
        self::assertStringStartsWith('%PDF-', $pdf);
        $pages = TextePdf::pages($pdf);
        self::assertCount(1, $pages, 'Une page A4, section de paiement en bas.');
        $texte = str_replace("\u{00A0}", ' ', $pages[0]);
        foreach (['Créancier Exemple', 'DICTA-2026-0001', 'Peinture Morel Sàrl', 'Dicta Solo, du 6 décembre 2026 au 6 décembre 2027', '468.00',
                     'TVA : non assujettie', '16 décembre 2026'] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        // La section est en Helvetica, police du PDF à un octet par caractère, que TextePdf ne lit pas : elle se cherche
        // dans les flux décompressés.
        foreach (['Section paiement', 'Point de d', 'CH93 0076 2011 6238 5295 7', 'DICTA-2026-0001'] as $attendu) {
            self::assertStringContainsString($attendu, self::flux($pdf), $attendu);
        }
        self::assertDoesNotMatchRegularExpression('/[\x{2014}\x{2013}]/u', $texte);
    }

    /** La facture d'un prélèvement confirmé (registre D-0240) : une page, la période, le moyen de paiement, le numéro IDE s'il est réglé. */
    public function testLaFacturePayeePorteLeMoyenLaPeriodeEtLeNumeroIde(): void
    {
        $paiement = ['id' => 4, 'numero' => 'DICTA-2026-0001-02', 'montant_centimes' => 46800, 'paye_le' => '2026-12-10 21:04:00', 'debut' => '2026-12-10',
            'fin' => '2027-12-09', 'marque' => 'visa', 'fin_carte' => '4242', 'formule' => 'solo', 'rythme' => 'an'];
        $pdf = self::facture(['VENTE_IDE' => 'CHE-123.456.789'] + self::VENTE)->pdfPayee($paiement, self::debiteur());
        $pages = TextePdf::pages($pdf);
        self::assertCount(1, $pages, 'Une seule page A4.');
        $texte = str_replace("\u{00A0}", ' ', $pages[0]);
        foreach (['DICTA-2026-0001-02', 'Peinture Morel Sàrl', 'Dicta Solo', 'Abonnement annuel', 'du 10 décembre 2026', 'au 9 décembre 2027', '468.00',
                     'Payée le 10 décembre 2026 par Visa, carte finissant par 4242', 'TVA : non assujettie', 'Créancier Exemple, IDE CHE-123.456.789',
                     "Rue de l'Essai 4, 2800 Delémont"] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        self::assertDoesNotMatchRegularExpression('/[\x{2014}\x{2013}]/u', $texte);

        $sansIde = TextePdf::pages(self::facture()->pdfPayee(['marque' => null, 'fin_carte' => null, 'rythme' => 'mois'] + $paiement, self::debiteur()));
        self::assertCount(1, $sansIde);
        $texte = str_replace("\u{00A0}", ' ', $sansIde[0]);
        self::assertStringNotContainsString('IDE', $texte, 'Sans VENTE_IDE, le pied ne porte que le nom et l\'adresse.');
        self::assertStringContainsString('Abonnement mensuel', $texte);
        self::assertStringContainsString('Payée le 10 décembre 2026', $texte);
        self::assertStringNotContainsString(' par ', $texte, 'Un paiement repris du passé ne connaît pas son moyen.');
    }

    /** Un paiement au prix réduit d'un code (D-0470) : prix normal, ligne du code, total payé. */
    public function testLaFacturePayeeDitLeCodeDeReduction(): void
    {
        $paiement = ['id' => 5, 'numero' => 'DICTA-2026-0031', 'montant_centimes' => 115, 'paye_le' => '2026-12-16 21:10:00', 'debut' => '2026-12-16',
            'fin' => '2027-01-16', 'marque' => 'twint', 'fin_carte' => null, 'formule' => 'solo', 'rythme' => 'mois',
            'prix_normal_centimes' => 3900, 'code_promo' => 'CONTROLE-1612', 'remise_pourcent' => 97];
        $pages = TextePdf::pages(self::facture()->pdfPayee($paiement, self::debiteur()));
        self::assertCount(1, $pages);
        $texte = str_replace("\u{00A0}", ' ', $pages[0]);
        // Aspect A « Lettre » (D-0472) : numéro, date, période et abonnement en tête de colonnes, total, paiement.
        foreach (['39.00', 'Code CONTROLE-1612 (97 %)', '37.85', 'CHF 1.15', 'NUMÉRO', 'PÉRIODE', 'ABONNEMENT', 'Mensuel',
                     'Payée le 16 décembre 2026 par TWINT'] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        $sans = str_replace("\u{00A0}", ' ', TextePdf::pages(self::facture()->pdfPayee(['montant_centimes' => 3900, 'prix_normal_centimes' => null, 'code_promo' => null] + $paiement, self::debiteur()))[0]);
        self::assertStringNotContainsString('Code ', $sans, 'Sans code, pas de ligne de réduction.');
    }

    /** Un paiement réduit par un parrainage (docs/plans/2026-12-19_parrainage, D-0536) : prix normal, ligne du parrainage, total. */
    public function testLaFacturePayeeDitLeParrainage(): void
    {
        $paiement = ['id' => 6, 'numero' => 'DICTA-2026-0042', 'montant_centimes' => 1950, 'paye_le' => '2026-12-21 10:00:00', 'debut' => '2026-12-21',
            'fin' => '2027-01-21', 'marque' => 'twint', 'fin_carte' => null, 'formule' => 'solo', 'rythme' => 'mois',
            'prix_normal_centimes' => 3900, 'code_promo' => 'KRCH42', 'remise_pourcent' => null, 'parrainage' => 'filleul', 'parrainage_mois' => null];
        $texte = static fn (array $avec): string => str_replace("\u{00A0}", ' ', TextePdf::pages(self::facture()->pdfPayee($avec + $paiement, self::debiteur()))[0]);
        $filleul = $texte([]);
        foreach (['39.00', 'Parrainage, code KRCH42, premier mois à moitié prix', '19.50', 'CHF 19.50'] as $attendu) {
            self::assertStringContainsString($attendu, $filleul, $attendu);
        }
        self::assertStringNotContainsString('Code KRCH42 (', $filleul, "La ligne d'un code de promotion ne sort pas pour un parrainage.");
        self::assertDoesNotMatchRegularExpression('/[\x{2014}\x{2013}]/u', $filleul);

        $an = $texte(['montant_centimes' => 38500, 'prix_normal_centimes' => 42000, 'rythme' => 'an', 'fin' => '2027-12-21']);
        foreach (['420.00', 'Parrainage, code KRCH42, un mois offert', '35.00', 'CHF 385.00'] as $attendu) {
            self::assertStringContainsString($attendu, $an, $attendu);
        }
        // Un compte créé par un commercial qui n'a jamais ouvert son code : la ligne se passe du code.
        self::assertStringContainsString('Parrainage, premier mois à moitié prix', $texte(['code_promo' => null]));
        // Le mois du parrain, au mois puis à l'année.
        self::assertStringContainsString('Parrainage, un mois à moitié prix', $texte(['parrainage' => 'parrain', 'code_promo' => null]));
        $parrainAn = $texte(['parrainage' => 'parrain', 'code_promo' => null, 'parrainage_mois' => 3, 'montant_centimes' => 31500, 'prix_normal_centimes' => 42000, 'rythme' => 'an']);
        foreach (['Parrainage, 3 mois offerts', '105.00', 'CHF 315.00'] as $attendu) {
            self::assertStringContainsString($attendu, $parrainAn, $attendu);
        }
    }

    public function testUneFactureAnnuleeNAPlusDeSection(): void
    {
        $texte = str_replace("\u{00A0}", ' ', implode('', TextePdf::pages(self::facture()->pdf(['annule_le' => '2026-12-08 09:00:00'] + self::abonnement('annule'), self::debiteur()))));
        self::assertStringContainsString('Facture annulée', $texte);
        self::assertStringNotContainsString('Section paiement', $texte);
        self::assertStringNotContainsString('Section paiement', self::flux(self::facture()->pdf(['annule_le' => '2026-12-08 09:00:00'] + self::abonnement('annule'), self::debiteur())));
    }

    /** Les flux décompressés du PDF, bruts. */
    private static function flux(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flux);
        return implode("\n", array_map(static fn (string $brut): string => (string) @gzuncompress($brut), $flux[1]));
    }
}
