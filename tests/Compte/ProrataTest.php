<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Prorata;
use PHPUnit\Framework\TestCase;

/**
 * Passage de Solo à Équipe (comptes Équipe, D-0357, D-0112) : la part non utilisée de Solo, au jour près, arrondie aux
 * 5 centimes en faveur du client.
 */
final class ProrataTest extends TestCase
{
    private static function d(string $jour): \DateTimeImmutable
    {
        return new \DateTimeImmutable($jour, new \DateTimeZone('Europe/Zurich'));
    }

    /** @return array{centimes: int, jours: int} */
    private static function deduction(int $paye, string $debut, string $fin, string $jour): array
    {
        return Prorata::deduction($paye, self::d($debut), self::d($fin), self::d($jour));
    }

    public function testLExempleDuPrototype(): void
    {
        // 39 francs du 1er au 31 décembre, passage le 14 : 18 jours, 22.645 arrondi à 22.65.
        self::assertSame(['centimes' => 2265, 'jours' => 18], self::deduction(3900, '2026-12-01', '2027-01-01', '2026-12-14'));
    }

    public function testLArrondiVaToujoursAuClient(): void
    {
        // 3900 × 10 / 30 = 1300 tout rond : rien à arrondir.
        self::assertSame(['centimes' => 1300, 'jours' => 10], self::deduction(3900, '2026-11-01', '2026-12-01', '2026-11-21'));
        // 3900 × 1 / 31 = 125,8 : 130, jamais 125.
        self::assertSame(['centimes' => 130, 'jours' => 1], self::deduction(3900, '2026-12-01', '2027-01-01', '2026-12-31'));
    }

    public function testLeJourDuPassageCompteCommeNonUtilise(): void
    {
        // Passage le premier jour : tout est rendu.
        self::assertSame(['centimes' => 3900, 'jours' => 31], self::deduction(3900, '2026-12-01', '2027-01-01', '2026-12-01'));
        // Le jour où la période suivante commence : plus rien.
        self::assertSame(['centimes' => 0, 'jours' => 0], self::deduction(3900, '2026-12-01', '2027-01-01', '2027-01-01'));
    }

    public function testSoloALAnnee(): void
    {
        // 420 francs du 1er mars 2026 au 1er mars 2027 (365 jours), passage le 14 décembre : 77 jours, 88.6027 arrondi à 88.65.
        self::assertSame(['centimes' => 8865, 'jours' => 77], self::deduction(42000, '2026-03-01', '2027-03-01', '2026-12-14'));
    }

    public function testUnMontantReduitParUnCodeSeDeduitTelQuilAEtePaye(): void
    {
        // Le client a payé 19.50 (code de promotion) : la déduction part de ce qu'il a payé.
        self::assertSame(['centimes' => 1135, 'jours' => 18], self::deduction(1950, '2026-12-01', '2027-01-01', '2026-12-14'));
    }

    public function testUnChangementDHeureNeDecaleRien(): void
    {
        // Le 29 mars 2026, Zurich passe à l'heure d'été : la période de mars compte toujours 31 jours.
        self::assertSame(['centimes' => 1260, 'jours' => 10], self::deduction(3900, '2026-03-01', '2026-04-01', '2026-03-22'));
    }
}
