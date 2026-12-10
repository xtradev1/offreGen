<?php

declare(strict_types=1);

namespace OffreGen\Tests\Facture;

use OffreGen\Facture\Periode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** La période de la tuile « Payées » (refonte 2026-12, D-0142) : ce mois, ce trimestre, cette année. */
final class PeriodeTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, string}> */
    public static function cas(): iterable
    {
        yield 'mois' => ['mois', '2026-12-09', '2026-12-01', '2026-12-31'];
        yield 'février bissextile' => ['mois', '2028-02-15', '2028-02-01', '2028-02-29'];
        yield 'trimestre 4' => ['trimestre', '2026-12-09', '2026-10-01', '2026-12-31'];
        yield 'trimestre 1' => ['trimestre', '2026-01-01', '2026-01-01', '2026-03-31'];
        yield 'trimestre 2, dernier jour' => ['trimestre', '2026-06-30', '2026-04-01', '2026-06-30'];
        yield 'année' => ['annee', '2026-12-09', '2026-01-01', '2026-12-31'];
        yield 'nom inconnu = mois' => ['semaine', '2026-03-31', '2026-03-01', '2026-03-31'];
    }

    #[DataProvider('cas')]
    public function testLesBornes(string $nom, string $jour, string $debut, string $fin): void
    {
        [$d, $f] = Periode::depuis($nom, new \DateTimeImmutable($jour . ' 17:45', new \DateTimeZone('Europe/Zurich')));
        self::assertSame($debut, $d->format('Y-m-d'));
        self::assertSame($fin, $f->format('Y-m-d'));
    }

    public function testUnNomInconnuVautCeMois(): void
    {
        self::assertSame('mois', Periode::nom('xyz'));
        self::assertSame('trimestre', Periode::nom('trimestre'));
    }
}
