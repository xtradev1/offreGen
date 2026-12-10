<?php

declare(strict_types=1);

namespace OffreGen\Tests\Client;

use OffreGen\Client\Telephone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Un seul format pour le téléphone d'un client (D-0211, Xavier, 2026-12-10) : quel que soit ce que l'artisan tape, la
 * fiche garde le numéro suisse sous la forme « +41 79 555 44 10 », lisible et prêt à appeler.
 */
final class TelephoneTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function numeros(): iterable
    {
        yield 'mobile, espaces' => ['079 555 44 10', '+41 79 555 44 10'];
        yield 'mobile, collé' => ['0795554410', '+41 79 555 44 10'];
        yield 'fixe, points' => ['032.421.55.00', '+41 32 421 55 00'];
        yield 'barres et tirets' => ['032/421-55-00', '+41 32 421 55 00'];
        yield 'déjà en +41' => ['+41 79 555 44 10', '+41 79 555 44 10'];
        yield '+41 collé' => ['+41795554410', '+41 79 555 44 10'];
        yield '+41 avec le zéro entre parenthèses' => ['+41 (0)79 555 44 10', '+41 79 555 44 10'];
        yield '0041' => ['0041 79 555 44 10', '+41 79 555 44 10'];
        yield 'étranger, laissé avec son indicatif' => ['+33 6 12 34 56 78', '+33 6 12 34 56 78'];
        yield 'étranger en 00' => ['0033 6 12 34 56 78', '+33 6 12 34 56 78'];
        yield 'numéro court, laissé tel quel' => ['144', '144'];
        yield 'vide' => ['', ''];
    }

    #[DataProvider('numeros')]
    public function testUnSeulFormat(string $tape, string $attendu): void
    {
        self::assertSame($attendu, Telephone::formater($tape));
    }

    public function testLeLienDAppelNAQueDesChiffres(): void
    {
        self::assertSame('+41795554410', Telephone::pourAppeler('+41 79 555 44 10'));
        self::assertSame('+41795554410', Telephone::pourAppeler('079 555 44 10'));
    }
}
