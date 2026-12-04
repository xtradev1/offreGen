<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Coffre;
use PHPUnit\Framework\TestCase;

/** La clé du .env qui protège le second facteur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 2). */
final class CoffreTest extends TestCase
{
    private static function coffre(string $graine = 'a'): Coffre
    {
        return new Coffre(base64_encode(str_repeat($graine, 32)));
    }

    public function testCeQuiEstChiffreSeDechiffre(): void
    {
        $coffre = self::coffre();
        self::assertSame('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $coffre->dechiffrer($coffre->chiffrer('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP')));
    }

    public function testLeChiffreNeContientPasLeClairEtChangeAChaqueFois(): void
    {
        $coffre = self::coffre();
        $un = $coffre->chiffrer('JBSWY3DPEHPK3PXP');
        self::assertStringNotContainsString('JBSWY3DPEHPK3PXP', $un);
        self::assertNotSame($un, $coffre->chiffrer('JBSWY3DPEHPK3PXP'));
        // Nonce de 24 octets, code d'authentification de 16 : tient dans la colonne VARBINARY(255) avec une clé de 32 caractères.
        self::assertSame(24 + 16 + 16, strlen($un));
    }

    public function testUneAutreCleNeDechiffrePas(): void
    {
        $chiffre = self::coffre('a')->chiffrer('JBSWY3DPEHPK3PXP');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SECOND_FACTEUR_CLE a changé');
        self::coffre('b')->dechiffrer($chiffre);
    }

    public function testUnChiffreTronqueEstRefuse(): void
    {
        $this->expectException(\RuntimeException::class);
        self::coffre()->dechiffrer('court');
    }

    /** @return iterable<string, array{string}> */
    public static function clesFausses(): iterable
    {
        yield 'vide' => [''];
        yield 'trop courte' => [base64_encode(str_repeat('a', 16))];
        yield 'pas du base64' => ['ceci n\'est pas une clé !'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('clesFausses')]
    public function testUneCleFausseEstRefuseeEnDisantQuoiFaire(string $cle): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SECOND_FACTEUR_CLE');
        new Coffre($cle);
    }

    public function testLEmpreinteEstStableEtDependDeLaCle(): void
    {
        self::assertSame(self::coffre('a')->empreinte('ABCDE23456'), self::coffre('a')->empreinte('ABCDE23456'));
        self::assertNotSame(self::coffre('a')->empreinte('ABCDE23456'), self::coffre('b')->empreinte('ABCDE23456'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', self::coffre()->empreinte('ABCDE23456'));
    }
}
