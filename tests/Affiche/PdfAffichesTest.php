<?php

declare(strict_types=1);

namespace OffreGen\Tests\Affiche;

use OffreGen\Affiche\Codes;
use OffreGen\Affiche\PdfAffiches;
use PHPUnit\Framework\TestCase;

/**
 * Le PDF d'un lot d'affiches (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 3). Ce test lit la structure du PDF ; le
 * décodage de chaque code par un lecteur indépendant (OpenCV) est fait à part, preuve dans l'ETAT.md du chantier.
 */
final class PdfAffichesTest extends TestCase
{
    private const PT = 72 / 25.4;

    /** @param list<string> $codes */
    private static function pdf(array $codes, string $format): string
    {
        return (new PdfAffiches(dirname(__DIR__, 2) . '/templates/affiche'))->lot($codes, $format, 'https://dicta.ch');
    }

    /** @return list<string> les flux de contenu des pages qui dessinent un code, dans l'ordre des pages */
    private static function fluxDesCodes(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
        $flux = [];
        foreach ($m[1] as $brut) {
            $texte = @gzuncompress($brut);
            $texte = $texte === false ? $brut : $texte;
            if (str_contains($texte, ' re') && str_ends_with(rtrim($texte), ' f')) {
                $flux[] = $texte;
            }
        }
        return $flux;
    }

    public function testUnePageParCodeALaTailleExacteDuFormat(): void
    {
        foreach (['A4' => [297, 210], 'A3' => [420, 297]] as $format => [$l, $h]) {
            $pdf = self::pdf(['K7F3Q', 'M2R8T', '23456'], $format);
            self::assertSame(3, preg_match_all('#/Type /Page\b(?!s)#', $pdf), $format);
            if (preg_match('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $m) !== 1) {
                self::fail("$format : pas de MediaBox");
            }
            self::assertEqualsWithDelta($l * self::PT, (float) $m[1], 0.05, $format);
            self::assertEqualsWithDelta($h * self::PT, (float) $m[2], 0.05, $format);
            self::assertStringNotContainsString('/Subtype /Image', $pdf, 'tout en vectoriel');
        }
    }

    public function testChaquePageDessineLeCodeDeSonAffiche(): void
    {
        $codes = ['K7F3Q', 'M2R8T', '23456'];
        $flux = self::fluxDesCodes(self::pdf($codes, 'A4'));
        self::assertCount(3, $flux);
        [$cx, $cy, $cote] = PdfAffiches::CODE['A4'];
        foreach ($codes as $i => $code) {
            $carres = PdfAffiches::modules(Codes::adresse($code, 'https://dicta.ch'), $cx, $cy, $cote);
            self::assertSame(count($carres), substr_count($flux[$i], ' re'), $code);
            // Le premier module est le coin du repère haut gauche : il tombe au coin de la boîte du code de l'épreuve.
            if (preg_match('/rg ([\d.]+) ([\d.]+) ([\d.]+) -([\d.]+) re/', $flux[$i], $m) !== 1) {
                self::fail("$code : pas de premier module");
            }
            self::assertEqualsWithDelta(($cx - $cote / 2) * self::PT, (float) $m[1], 0.01);
            self::assertEqualsWithDelta((210 - ($cy - $cote / 2)) * self::PT, (float) $m[2], 0.01);
            self::assertEqualsWithDelta($cote / 25 * self::PT, (float) $m[3], 0.01, '25 modules à dicta.ch, niveau Q');
        }
        self::assertNotSame($flux[0], $flux[1]);
        self::assertNotSame($flux[1], $flux[2]);
    }

    public function testLeCodeEstALaPlaceEtALaTailleDeCeluiDeLEpreuve(): void
    {
        foreach (PdfAffiches::CODE as $format => [$cx, $cy, $cote]) {
            $carres = PdfAffiches::modules('HTTPS://DICTA.CH/A/K7F3Q', $cx, $cy, $cote);
            $xs = array_column($carres, 0);
            $ys = array_column($carres, 1);
            $xd = array_map(static fn (array $c): float => $c[0] + $c[2], $carres);
            $yb = array_map(static fn (array $c): float => $c[1] + $c[2], $carres);
            if ($xs === [] || $ys === [] || $xd === [] || $yb === []) {
                self::fail("$format : aucun module");
            }
            [$gauche, $haut, $droite, $bas] = [min($xs), min($ys), max($xd), max($yb)];
            self::assertEqualsWithDelta($cote, $droite - $gauche, 0.001, $format);
            self::assertEqualsWithDelta($cote, $bas - $haut, 0.001, $format);
            self::assertEqualsWithDelta($cx, ($gauche + $droite) / 2, 0.001, $format);
            self::assertEqualsWithDelta($cy, ($haut + $bas) / 2, 0.001, $format);
        }
    }
}
