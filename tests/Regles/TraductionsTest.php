<?php

declare(strict_types=1);

namespace OffreGen\Tests\Regles;

use OffreGen\Http\Textes;
use OffreGen\Tests\Outils\Traductions;
use PHPUnit\Framework\TestCase;

/**
 * Les langues de l'interface (D-0321) : le français fait foi, une autre langue n'entre dans config/traductions que
 * complète et à jour. Les fixtures (tests/fixtures/traductions) prouvent que chaque écart est vu.
 */
final class TraductionsTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/traductions';
    private const BASE = __DIR__ . '/../../config/textes-onboarding.json';
    private const DOSSIER = __DIR__ . '/../../config/traductions';

    public function testChaqueLangueDuDepotEstCompleteEtAJour(): void
    {
        $fichiers = glob(self::DOSSIER . '/*.json') ?: [];
        if ($fichiers === []) {
            self::markTestSkipped('Aucune langue traduite : le français est seul (D-0321).');
        }
        foreach ($fichiers as $fichier) {
            self::assertSame([], Traductions::ecarts(self::BASE, $fichier), basename($fichier));
        }
    }

    public function testUneTraductionJusteNaAucunEcart(): void
    {
        self::assertSame([], Traductions::ecarts(self::FIXTURES . '/base.json', self::FIXTURES . '/de.json'));
    }

    public function testChaqueEcartEstSignale(): void
    {
        self::assertSame([
            'it a.titre : périmé, le français a changé depuis la traduction',
            'it a.titre : variables différentes du français',
            'it a.gras : balises différentes du français',
            'it a.gras : en double',
            "it a.vieux : n'existe plus en français",
            'it a.lien : manquant',
        ], Traductions::ecarts(self::FIXTURES . '/base.json', self::FIXTURES . '/it.json'));
    }

    public function testUneLangueNonPrevueOuLeFrancaisEnDoubleSontRefuses(): void
    {
        self::assertSame(['es : langue non prévue (fr, de, it, en)'], Traductions::ecarts(self::FIXTURES . '/base.json', '/nulle-part/es.json'));
        self::assertSame(['fr : langue non prévue (fr, de, it, en)'], Traductions::ecarts(self::FIXTURES . '/base.json', '/nulle-part/fr.json'));
    }

    public function testLesTextesSortentDansLaLangueDemandeeEtRetombentSurLeFrancais(): void
    {
        $de = new Textes(self::FIXTURES . '/base.json', 'de', self::FIXTURES);
        self::assertSame('Guten Tag &lt;b&gt;Nina', $de->texte('a.titre', ['prenom' => '<b>Nina']));
        self::assertSame('Ihre Offerte ist bereit.', $de->enClair('a.gras'));

        // it.json n'a pas a.lien : le français sort. Son a.vieux n'existe pas en français : il reste inconnu.
        $it = new Textes(self::FIXTURES . '/base.json', 'it', self::FIXTURES);
        self::assertSame('Lire les <a href="/conditions">conditions</a>.', $it->texte('a.lien'));

        // Pas de fichier en.json : tout sort en français.
        self::assertSame('Bonjour Nina', (new Textes(self::FIXTURES . '/base.json', 'en', self::FIXTURES))->texte('a.titre', ['prenom' => 'Nina']));
        self::assertSame('Bonjour Nina', (new Textes(self::FIXTURES . '/base.json'))->texte('a.titre', ['prenom' => 'Nina']));

        $this->expectException(\OutOfBoundsException::class);
        $it->texte('a.vieux');
    }

    public function testUneLangueInconnueEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Textes(self::FIXTURES . '/base.json', 'es', self::FIXTURES);
    }
}
