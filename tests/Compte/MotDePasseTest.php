<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\MotDePasse;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/** Audit du 2026-12-15 (D-0417) : seule la longueur comptait, « 1234567890 » passait. */
final class MotDePasseTest extends TestCase
{
    public function testUnMotDePasseCourantEstRefuseSansEgardALaCasse(): void
    {
        foreach (['1234567890', 'qwertzuiop', 'QWERTZUIOP', 'MotDePasse', 'password123'] as $courant) {
            self::assertSame(MotDePasse::COURANT, MotDePasse::erreur($courant, $courant), $courant);
        }
    }

    public function testUnePhraseOuUnMotDePasseOrdinairePasse(): void
    {
        self::assertNull(MotDePasse::erreur('pinceau vert du mardi', 'pinceau vert du mardi'));
        self::assertNull(MotDePasse::erreur(Jeu::MOT_DE_PASSE, Jeu::MOT_DE_PASSE));
    }

    public function testLesAutresReglesPassentAvant(): void
    {
        self::assertStringContainsString('10 caractères', (string) MotDePasse::erreur('123456', '123456'));
        self::assertSame('Les deux mots de passe ne sont pas les mêmes.', MotDePasse::erreur('1234567890', '1234567891'));
    }

    public function testSansLaListeLeSiteContinueDeServir(): void
    {
        self::assertFalse(MotDePasse::courant('1234567890', sys_get_temp_dir() . '/offregen-liste-absente.txt'));
    }
}
