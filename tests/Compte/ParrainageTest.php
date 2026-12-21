<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Parrainage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Les règles du parrainage (docs/plans/2026-12-19_parrainage/SPEC.md, tableau 4.1 ; registre D-0506, D-0527) : au mois,
 * la moitié du prix ; à l'année, un mois offert ; un seul mois par prélèvement mensuel du parrain, six au plus par
 * prélèvement annuel ; les paliers d'alerte.
 */
final class ParrainageTest extends TestCase
{
    /** Revue du 21 décembre (M6) : à l'année, la rubrique n'annonce pas plus de mois que le prochain prélèvement n'en porte. */
    public function testLaRubriqueNAnnoncePasPlusDeSixMoisALAnnee(): void
    {
        self::assertSame('6 mois offerts sur votre prochaine année.', Parrainage::resume(8, 'an'));
        self::assertSame('2 mois offerts sur votre prochaine année.', Parrainage::resume(2, 'an'));
        self::assertSame('8 mois à moitié prix à venir.', Parrainage::resume(8, 'mois'));
    }

    /** @return iterable<string, array{int, string, int, int}> prix normal, rythme, prix avec l'avantage, avantage */
    public static function tableau41(): iterable
    {
        yield 'Solo au mois, lancement' => [Abonnement::FORMULES['solo']['mois'], 'mois', 1950, 1950];
        yield "Solo à l'année, lancement" => [Abonnement::FORMULES['solo']['an'], 'an', 38500, 3500];
        yield 'Équipe au mois, lancement' => [Abonnement::FORMULES['equipe']['mois'], 'mois', 3950, 3950];
        yield "Équipe à l'année, lancement" => [Abonnement::FORMULES['equipe']['an'], 'an', 78100, 7100];
        yield 'Solo au mois, plein tarif' => [Abonnement::FORMULES['solo']['plein'], 'mois', 2450, 2450];
        yield "Solo à l'année, plein tarif (D-0308)" => [52800, 'an', 48400, 4400];
        yield 'Équipe au mois, plein tarif' => [Abonnement::FORMULES['equipe']['plein'], 'mois', 4950, 4950];
        yield "Équipe à l'année, plein tarif (D-0308)" => [106800, 'an', 97900, 8900];
    }

    #[DataProvider('tableau41')]
    public function testLAvantageDUnParrainage(int $normal, string $rythme, int $reduit, int $avantage): void
    {
        self::assertSame($avantage, Parrainage::avantage($normal, $rythme));
        self::assertSame(['code_id' => null, 'montant' => $reduit, 'normal' => $normal, 'periodes' => 1], Parrainage::reductionFilleul($normal, $rythme));
    }

    /** Un prix qui ne tombe pas rond : le prix réduit est arrondi à 5 centimes en faveur du client (D-0338). */
    public function testLePrixReduitEstArrondiEnFaveurDuClient(): void
    {
        self::assertSame(1955, Parrainage::avantage(3905, 'mois'));
        self::assertSame(3505, Parrainage::avantage(42010, 'an'));
        self::assertSame(38505, Parrainage::reductionFilleul(42010, 'an')['montant']);
    }

    public function testUnParrainAuMoisPrendUnSeulMoisParPrelevement(): void
    {
        self::assertSame(['montant' => 1950, 'normal' => 3900, 'mois' => 1], Parrainage::reductionParrain(3900, 'mois', 1));
        self::assertSame(['montant' => 1950, 'normal' => 3900, 'mois' => 1], Parrainage::reductionParrain(3900, 'mois', 3));
        self::assertSame(['montant' => 3900, 'normal' => 3900, 'mois' => 0], Parrainage::reductionParrain(3900, 'mois', 0));
    }

    /** SPEC, cas 5 et 10 : un mois offert par filleul, six au plus, la moitié du prélèvement annuel. */
    public function testUnParrainALAnneePrendSixMoisAuPlus(): void
    {
        self::assertSame(['montant' => 38500, 'normal' => 42000, 'mois' => 1], Parrainage::reductionParrain(42000, 'an', 1));
        self::assertSame(['montant' => 28000, 'normal' => 42000, 'mois' => 4], Parrainage::reductionParrain(42000, 'an', 4));
        self::assertSame(['montant' => 21000, 'normal' => 42000, 'mois' => 6], Parrainage::reductionParrain(42000, 'an', 14));
        self::assertSame(['montant' => 42600, 'normal' => 85200, 'mois' => 6], Parrainage::reductionParrain(85200, 'an', 6));
    }

    /** SPEC, tableau 4.3 : avec l'avantage après le deuxième paiement, ce que la triche rapporte et coûte. */
    public function testLaTricheDuTableau43(): void
    {
        $fauxFilleul = 3900 - Parrainage::avantage(3900, 'mois') + 3900;
        self::assertSame(5850, $fauxFilleul);
        self::assertSame(-3900, Parrainage::avantage(3900, 'mois') - $fauxFilleul);
        self::assertSame(-900, Parrainage::avantage(9900, 'mois') - $fauxFilleul);
        self::assertSame(-2350, Parrainage::avantage(42000, 'an') - $fauxFilleul);
        // La brèche connue et acceptée (D-0538) : un parrain en Équipe à l'année.
        self::assertSame(1250, Parrainage::avantage(85200, 'an') - $fauxFilleul);
    }

    /** @return iterable<string, array{int, int, int|null}> */
    public static function paliers(): iterable
    {
        yield 'neuf filleuls : rien' => [8, 9, null];
        yield 'le dixième' => [9, 10, 10];
        yield 'déjà dix : rien' => [10, 11, null];
        yield 'le vingt-cinquième' => [24, 25, 25];
        yield 'le cinquantième' => [49, 50, 50];
        yield 'le centième' => [99, 100, 100];
        yield 'deux paliers sautés : le plus haut' => [9, 26, 25];
        yield 'au-delà de cent : rien' => [100, 140, null];
    }

    #[DataProvider('paliers')]
    public function testLesPaliersDAlerte(int $avant, int $apres, ?int $palier): void
    {
        self::assertSame($palier, Parrainage::palierFranchi($avant, $apres));
    }

    public function testLaLigneDeLaFacture(): void
    {
        self::assertSame('Parrainage, code KRCH42, premier mois à moitié prix', Parrainage::ligneDeFacture('filleul', 'mois', 'KRCH42', 1));
        self::assertSame('Parrainage, code KRCH42, un mois offert', Parrainage::ligneDeFacture('filleul', 'an', 'KRCH42', 1));
        self::assertSame('Parrainage, premier mois à moitié prix', Parrainage::ligneDeFacture('filleul', 'mois', null, 1));
        self::assertSame('Parrainage, un mois à moitié prix', Parrainage::ligneDeFacture('parrain', 'mois', null, 1));
        self::assertSame('Parrainage, un mois offert', Parrainage::ligneDeFacture('parrain', 'an', null, 1));
        self::assertSame('Parrainage, 4 mois offerts', Parrainage::ligneDeFacture('parrain', 'an', null, 4));
    }

    public function testLaFormeDUnCode(): void
    {
        self::assertTrue(Parrainage::forme('KRCH42'));
        self::assertTrue(Parrainage::forme('PEHN7K'));
        self::assertFalse(Parrainage::forme('KRCH4'));
        self::assertFalse(Parrainage::forme('KRCH422'));
        self::assertFalse(Parrainage::forme('krch42'));
        // Les caractères qui se confondent n'existent pas dans un code : O et 0, I, 1 et L.
        foreach (['ROCH42', 'KRCH40', 'RICH42', 'KRCH12', 'KLCH42'] as $code) {
            self::assertFalse(Parrainage::forme($code), $code);
        }
    }

    public function testUnCodeTireALaBonneForme(): void
    {
        $codes = [];
        for ($i = 0; $i < 200; $i++) {
            $code = Parrainage::tirer();
            self::assertTrue(Parrainage::forme($code), $code);
            $codes[$code] = true;
        }
        self::assertGreaterThan(190, count($codes));
    }
}
