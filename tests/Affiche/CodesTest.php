<?php

declare(strict_types=1);

namespace OffreGen\Tests\Affiche;

use OffreGen\Affiche\Codes;
use PHPUnit\Framework\TestCase;

/** Le code d'une affiche (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 2). */
final class CodesTest extends TestCase
{
    public function testUnCodeTireACinqSignesSansSigneAConfondre(): void
    {
        for ($i = 0; $i < 2000; $i++) {
            $code = Codes::tirer();
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}$/', $code);
        }
    }

    public function testLAdresseLueEstRameneeAuCode(): void
    {
        self::assertSame('K7F3Q', Codes::normaliser('k7f3q'));
        self::assertSame('K7F3Q', Codes::normaliser(' K7F3Q '));
        self::assertSame('23456', Codes::normaliser('23456'));
        foreach (['K7F3O', 'K7F31', 'K7F3I', 'K7F3', 'K7F3QQ', '', 'K7F3Q/', '../..'] as $faux) {
            self::assertNull(Codes::normaliser($faux), $faux);
        }
    }

    public function testLeCodeQrPorteLAdresseEnCapitales(): void
    {
        self::assertSame('HTTPS://DICTA.CH/A/K7F3Q', Codes::adresse('K7F3Q', 'https://dicta.ch'));
        self::assertSame('HTTPS://EASY-OFFRES.XTRADEV.CH/A/K7F3Q', Codes::adresse('K7F3Q', 'https://easy-offres.xtradev.ch/'));
        self::assertSame('HTTP://LOCALHOST:8111/A/K7F3Q', Codes::adresse('K7F3Q', 'http://localhost:8111'));
    }
}
