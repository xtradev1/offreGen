<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Page de l'offre : les lignes plus haut (constat 3 de l'analyse des parcours, Xavier, 2026-11-26). Tant qu'ils sont
 * vides, « Représenté par » et « Texte avant les lignes » tiennent sur une ligne de deux liens ; remplis, ils reprennent
 * leur place : la carte du représentant sous le client, le texte dans son champ.
 */
final class OffreLignesPlusHautTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $offre;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->offre = '/offres/' . $this->jeu->offre['a'];
    }

    private function page(): string
    {
        $reponse = $this->a->get($this->offre);
        self::assertSame(200, $reponse->getStatusCode());
        return (string) $reponse->getContent();
    }

    public function testVidesLeRepresentantEtLeTexteSontDeuxLiensSurUneLigne(): void
    {
        $page = $this->page();
        // Refonte 2026-12 (D-0160) : la ligne des ajouts (#ajouts-offre) disparaît. Le représentant est un lien dans la carte
        // client ; les textes sont dans un bloc replié « Textes au-dessus et en dessous », fermé tant qu'ils sont vides.
        self::assertSame(1, preg_match('#<small id="carte-representant">(.*?)</small>#s', $page, $m), 'le représentant, dans la carte client');
        // Sans représentant, la carte n'en dit rien ; il s'ajoute par un lien discret tout en bas de l'offre (D-0204).
        self::assertSame('', $m[1] ?? null);
        self::assertStringContainsString("<a href=\"{$this->offre}/representant\" data-en-feuille>Ajouter un représentant</a>", $page);
        self::assertSame(1, preg_match('#<details class="textes-o" id="avant-lignes">\s*<summary>Textes au-dessus et en dessous</summary>(.*?)</details>#s', $page, $d), 'le bloc des textes, replié');
        self::assertStringContainsString('<textarea class="message court" id="texte-avant" name="texte"', $d[1] ?? '', 'le champ est dans le bloc replié');
        self::assertStringNotContainsString('Ajouter une régie, un architecte', $page);
        // Les fenêtres qui changent l'offre redemandent ces morceaux avec le reste de l'en-tête.
        self::assertMatchesRegularExpression('#data-fenetre="[^"]*\bavant-lignes\b[^"]*"#', $page);
        self::assertMatchesRegularExpression('#data-fenetre="[^"]*\bcarte-representant\b[^"]*"#', $page);
    }

    public function testRemplisIlsReprennentLeurPlace(): void
    {
        $regie = (int) BaseDeTest::ligne("SELECT id FROM client WHERE artisan_id = {$this->jeu->a} LIMIT 1")['id'];
        BaseDeTest::pdo()->exec("UPDATE offre SET representant_id = $regie, texte_avant = 'Suite à notre visite.' WHERE id = {$this->jeu->offre['a']}");
        $page = $this->page();
        self::assertStringContainsString('<small id="carte-representant"><a href="' . $this->offre . '/representant" data-en-feuille>Représenté par Client a</a></small>', $page);
        self::assertMatchesRegularExpression('#<details class="textes-o" id="avant-lignes" open>.*?<label for="texte-avant">Au-dessus des lignes</label>\s*<textarea[^>]* id="texte-avant" name="texte"[^>]*>Suite à notre visite\.</textarea>#s', $page);
    }

    public function testUnSeulDesDeuxVideGardeSonLien(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET texte_avant = 'Suite à notre visite.' WHERE id = {$this->jeu->offre['a']}");
        $page = $this->page();
        self::assertStringContainsString('<small id="carte-representant"></small>', $page);
        self::assertStringContainsString('<details class="textes-o" id="avant-lignes" open>', $page);
    }
}
