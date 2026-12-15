<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Formats;
use PHPUnit\Framework\TestCase;

/**
 * La formule de fin ne laisse jamais un mot seul sur sa dernière ligne (Épure, 15.12 : « meilleures. »).
 */
final class SansMotSeulTest extends TestCase
{
    private const NB = "\u{00A0}";

    public function testLeDernierMotEstLieAuPrecedent(): void
    {
        self::assertSame('nos salutations les' . self::NB . 'meilleures.', Formats::sansMotSeul('nos salutations les meilleures.'));
    }

    public function testChaqueLigneEstLiee(): void
    {
        self::assertSame("Merci de votre" . self::NB . "confiance.\nÀ bientôt" . self::NB . "j'espère.", Formats::sansMotSeul("Merci de votre confiance.\nÀ bientôt j'espère."));
    }

    public function testUnGuillemetDejaLieSuitSonMot(): void
    {
        self::assertSame('selon le' . self::NB . '«' . self::NB . 'devis' . self::NB . '»', Formats::sansMotSeul('selon le «' . self::NB . 'devis' . self::NB . '»'));
    }

    public function testUnMotSeulOuUnTexteVideRestentTels(): void
    {
        self::assertSame('Merci.', Formats::sansMotSeul('Merci.'));
        self::assertSame('', Formats::sansMotSeul(null));
    }
}
