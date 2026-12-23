<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\CodePromo;
use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Compte\RecapitulatifAdmin;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotCodesPromo;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\DepotRecapitulatif;
use OffreGen\Donnees\Portee;
use OffreGen\Systeme\Messagerie;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Le récapitulatif de Xavier (registre D-0084). */
final class RecapitulatifAdminTest extends TestCase
{
    private const NB = "\u{00A0}";

    private Jeu $jeu;
    private MessagerieNotee $messagerie;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->messagerie = new MessagerieNotee();
        // Les codes de promotion ne partent pas avec le jeu : sans ce ménage, ce fichier lancé deux fois de suite échouait
        // sur un code en double (constaté le 21 décembre 2026, chantier du parrainage).
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
    }

    private static function utc(string $quand): \DateTimeImmutable
    {
        return new \DateTimeImmutable($quand, new \DateTimeZone('UTC'));
    }

    private function recap(string $maintenantUtc, string $mode = 'jour'): RecapitulatifAdmin
    {
        $horloge = new MockClock($maintenantUtc, 'UTC');
        $courriels = new CourrielsAbonnement($this->messagerie, $horloge, 'Xavier', 'info@xtradev.ch', 'Dicta', 'https://dicta.test');
        return new RecapitulatifAdmin(new DepotRecapitulatif($this->jeu->base), $courriels, $horloge, $mode);
    }

    private function gratuit(int $id, string $quandUtc): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET compte_gratuit_le = '$quandUtc' WHERE id = $id");
    }

    /** Un abonnement Payrexx payé : la demande, puis le premier prélèvement. */
    private function abonne(int $artisan, string $quandUtc): int
    {
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($artisan)))->ouvrirPayrexx('solo', 'mois', self::utc($quandUtc));
        (new DepotPayrexx($this->jeu->base))->confirmerPremier($ligne['id'], 500 + $artisan, self::utc($quandUtc)->modify('+5 minutes'));
        return $ligne['id'];
    }

    private function evenement(string $cle, int $abonnement, string $objet, string $statut, string $resultat, string $quandUtc, int $objetId = 1): void
    {
        $depot = new DepotPayrexx($this->jeu->base);
        $id = $depot->enregistrerEvenement($cle, ['objet' => $objet, 'id' => $objetId, 'statut' => $statut, 'reference' => null], $abonnement, self::utc($quandUtc));
        self::assertNotNull($id);
        $depot->noterResultat($id, $resultat);
    }

    public function testLaVeilleDeZurichEnUnCourriel(): void
    {
        // Mercredi 9 décembre, 7 h 05 à Zurich : la veille va du 7 décembre 23 h au 8 décembre 23 h en UTC.
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        $this->gratuit($this->jeu->b, '2026-12-07 22:59:59'); // le 7 à Zurich : pas dans la veille
        $demo = (new DepotArtisans($this->jeu->base))->creer('demo@exemple.ch', 'x', 'Démo', true, null, self::utc('2026-12-08 08:00:00'));
        $this->gratuit($demo, '2026-12-08 08:00:00');
        $this->abonne($this->jeu->a, '2026-12-08 09:00:00');
        $b = $this->abonne($this->jeu->b, '2026-11-08 09:00:00');
        $this->evenement('k1', $b, 'transaction', 'confirmed', 'renouvele', '2026-12-08 12:00:00');
        $this->evenement('k2', $b, 'subscription', 'cancelled', 'statut', '2026-12-08 13:00:00');
        $this->evenement('k3', $b, 'transaction', 'confirmed', 'rejoue', '2026-12-08 14:00:00');

        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();

        self::assertNotNull($contenu);
        self::assertSame('Dicta' . self::NB . ': 1 nouvel abonné (CHF' . self::NB . '39), 1 compte gratuit, 2 autres changements', $contenu['sujet']);
        self::assertSame('Le point du mardi 8 décembre', $contenu['titre']);
        self::assertSame([
            'Nouveaux abonnés' . self::NB . ':',
            '- Entreprise A, Solo au mois, CHF' . self::NB . '39, par carte',
            'Comptes gratuits' . self::NB . ':',
            '- Entreprise A (a@exemple.ch)',
            'Renouvelés' . self::NB . ':',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '39',
            'Renouvellement arrêté' . self::NB . ':',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '39',
        ], $contenu['lignes']);
    }

    public function testLeCourrielPartAXavier(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertTrue($this->recap('2026-12-09 06:05:00')->envoyer());
        self::assertCount(1, $this->messagerie->recus);
        self::assertSame('info@xtradev.ch', $this->messagerie->recus[0][0]);
        self::assertStringContainsString('Entreprise A (a@exemple.ch)', $this->messagerie->recus[0][2]);
    }

    public function testRienDeNouveauRienNePart(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-01 10:00:00');
        self::assertFalse($this->recap('2026-12-09 06:05:00')->envoyer());
        self::assertSame([], $this->messagerie->recus);
    }

    public function testAucunCoupeLEnvoi(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertNull($this->recap('2026-12-09 06:05:00', 'aucun')->contenu());
    }

    public function testUnReglageInconnuVautJour(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertNotNull($this->recap('2026-12-09 06:05:00', 'mensuel')->contenu());
    }

    public function testLaSemainePartLeLundiEtCouvreSeptJours(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        $this->gratuit($this->jeu->b, '2026-12-13 20:00:00');
        self::assertNull($this->recap('2026-12-09 06:05:00', 'semaine')->contenu());
        $contenu = $this->recap('2026-12-14 06:05:00', 'semaine')->contenu();
        self::assertNotNull($contenu);
        self::assertSame('Le point du 7 au 13 décembre', $contenu['titre']);
        self::assertSame('2 comptes gratuits.', $contenu['texte']);
    }

    /** Un compte qui avait déjà payé un abonnement n'est pas un nouvel abonné. */
    public function testUnAbonnementReprisNEstPasUnNouvelAbonne(): void
    {
        $ancien = $this->abonne($this->jeu->a, '2026-10-01 09:00:00');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', annule_le = '2026-11-01 09:00:00' WHERE id = $ancien");
        $this->abonne($this->jeu->a, '2026-12-08 09:00:00');
        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();
        self::assertNotNull($contenu);
        self::assertSame('1 autre changement.', $contenu['texte']);
        self::assertSame('Abonnements repris' . self::NB . ':', $contenu['lignes'][0]);
    }

    /** Un abonnement pris avec un code, payé et prélevé : le prélèvement est noté au prix réduit, puis la réduction s'use. */
    private function abonneAvecCode(int $artisan, int $code, int $duree, int $transaction, string $quandUtc): int
    {
        $reduction = CodePromo::reduction(['id' => $code, 'mois_pourcent' => 20, 'duree_mois' => $duree, 'an_pourcent' => 0], 'mois', 3900);
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($artisan)))->ouvrirPayrexx('solo', 'mois', self::utc($quandUtc), false, $reduction);
        (new DepotPayrexx($this->jeu->base))->confirmerPremier($ligne['id'], 500 + $artisan, self::utc($quandUtc));
        $this->preleve($ligne['id'], $transaction, 3120, $quandUtc);
        return $ligne['id'];
    }

    /** Un prélèvement confirmé, comme le note le webhook : la facture, une période réduite de moins, le prix normal remis à la fin. */
    private function preleve(int $abonnement, int $transaction, int $centimes, string $quandUtc): void
    {
        $depot = new DepotPayrexx($this->jeu->base);
        $depot->noterPaiement($abonnement, $transaction, $centimes, self::utc($quandUtc), 'twint', null);
        $depot->compterPeriodeReduite($abonnement);
        $depot->ramenerAuPrixNormal($abonnement);
    }

    /**
     * Le récapitulatif donne le montant prélevé et le code (D-0375). Le prix de l'abonnement repasse à CHF 39 dès que la
     * réduction est usée : le lire montrait CHF 39 à Xavier pour des clients prélevés à CHF 31.20 (essais du 14.12).
     */
    /** Parrainage (D-0529, D-0539) : un parrain qui atteint 10, 25, 50 ou 100 filleuls payants a sa ligne, une seule fois. */
    public function testUnParrainQuiFranchitUnPalierASaLigne(): void
    {
        $artisans = new DepotArtisans($this->jeu->base);
        for ($i = 1; $i <= 10; $i++) {
            $filleul = $artisans->creer("f$i@exemple.ch", 'x', "Filleul $i", false, null, $this->jeu->maintenant);
            // Neuf filleuls confirmés avant la veille, le dixième la veille (8 décembre, heure de Zurich).
            $confirme = $i < 10 ? '2026-12-01 09:00:00' : '2026-12-08 10:00:00';
            BaseDeTest::pdo()->exec("INSERT INTO parrainage (filleul_id, parrain_id, nature, code, abonnement_id, paye_le, confirme_le)
                VALUES ($filleul, {$this->jeu->b}, 'parrain', 'KRCH42', $i, '2026-11-01 09:00:00', '$confirme')");
        }
        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();
        self::assertNotNull($contenu, 'un palier franchi suffit à faire partir le récapitulatif');
        self::assertSame('Dicta' . self::NB . ': 1 autre changement', $contenu['sujet']);
        self::assertSame(['Parrains' . self::NB . ':', '- Entreprise B a 10 filleuls payants.'], $contenu['lignes']);
        // Le lendemain, le palier est déjà dit : plus rien.
        self::assertNull($this->recap('2026-12-10 06:05:00')->contenu());
        // Un commercial ne figure pas : son code ne lui donne aucun mois (D-0528).
        BaseDeTest::pdo()->exec("UPDATE parrainage SET nature = 'commercial'");
        self::assertNull($this->recap('2026-12-09 06:05:00')->contenu());
    }

    /** Un premier paiement réduit par un parrainage se lit « avec parrainage », jamais avec le nom d'un ancien code. */
    public function testUnPaiementReduitParUnParrainageLeDit(): void
    {
        $depot = new DepotPayrexx($this->jeu->base);
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::utc('2026-12-08 09:00:00'), false,
            ['code_id' => null, 'montant' => 1950, 'normal' => 3900, 'periodes' => 1], null, ['id' => $this->jeu->b, 'nature' => 'parrain']);
        $depot->confirmerPremier($ligne['id'], 700, self::utc('2026-12-08 09:05:00'));
        $depot->noterPaiement($ligne['id'], 9100, 1950, self::utc('2026-12-08 09:05:00'), 'visa', '4242');
        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();
        self::assertNotNull($contenu);
        self::assertSame(['Nouveaux abonnés' . self::NB . ':', '- Entreprise A, Solo au mois, CHF' . self::NB . '19.50 avec parrainage, par carte'], $contenu['lignes']);
    }

    public function testLeMontantPreleveEtLeCodePlutotQueLePrixDuJour(): void
    {
        $codes = new DepotCodesPromo($this->jeu->base);
        $unMois = $codes->creer(['code' => 'ESSAI1', 'mois' => 20, 'duree' => 1, 'an' => 0, 'cible' => 'tous', 'fin' => '2027-01-31'], self::utc('2026-11-01 08:00:00'));
        $deuxMois = $codes->creer(['code' => 'ESSAI2', 'mois' => 20, 'duree' => 2, 'an' => 0, 'cible' => 'tous', 'fin' => '2027-01-31'], self::utc('2026-11-01 08:00:00'));

        // A : un mois réduit, payé le 8 décembre ; son prix est déjà revenu à CHF 39.
        $this->abonneAvecCode($this->jeu->a, $unMois, 1, 9001, '2026-12-08 09:00:00');
        // B : deux mois réduits depuis le 8 novembre ; le second prélèvement réduit tombe le 8 décembre, puis CHF 39.
        $b = $this->abonneAvecCode($this->jeu->b, $deuxMois, 2, 9002, '2026-11-08 09:00:00');
        $this->preleve($b, 9003, 3120, '2026-12-08 12:00:00');
        $this->evenement('r1', $b, 'transaction', 'confirmed', 'renouvele', '2026-12-08 12:00:00', 9003);
        $this->preleve($b, 9004, 3900, '2026-12-08 13:00:00');
        $this->evenement('r2', $b, 'transaction', 'confirmed', 'renouvele', '2026-12-08 13:00:00', 9004);

        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();

        self::assertNotNull($contenu);
        self::assertSame('Dicta' . self::NB . ': 1 nouvel abonné (CHF' . self::NB . '31.20), 2 autres changements', $contenu['sujet']);
        self::assertSame([
            'Nouveaux abonnés' . self::NB . ':',
            '- Entreprise A, Solo au mois, CHF' . self::NB . '31.20 avec ESSAI1, par carte',
            'Renouvelés' . self::NB . ':',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '31.20 avec ESSAI2',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '39',
        ], $contenu['lignes']);
    }
}

/** Les courriels envoyés, gardés pour le test. */
final class MessagerieNotee implements Messagerie
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    public array $recus = [];

    public function envoyer(string $destinataire, string $sujet, string $texte): void
    {
        $this->recus[] = [$destinataire, $sujet, $texte];
    }
}
