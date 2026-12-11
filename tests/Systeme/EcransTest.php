<?php

declare(strict_types=1);

namespace OffreGen\Tests\Systeme;

use PHPUnit\Framework\TestCase;

/**
 * Le schéma des écrans reste juste (D-0331) : chaque gabarit de page de l'application figure dans
 * docs/ecrans/ecrans.json, et chaque écran de la liste a encore son gabarit. Un nouvel écran fait échouer ce test
 * tant qu'il n'est pas rangé ; ensuite, python3 outils/schema-ecrans.py refait docs/ecrans/schema.html.
 */
final class EcransTest extends TestCase
{
    private const PARENTS = ['base.html.twig', 'refonte/reglages_cadre.html.twig'];

    /** @return array{0: list<string>, 1: list<string>} gabarits de page, gabarits rangés */
    private function inventaire(): array
    {
        $racine = dirname(__DIR__, 2);
        $donnees = json_decode((string) file_get_contents($racine . '/docs/ecrans/ecrans.json'), true, 512, JSON_THROW_ON_ERROR);
        $ranges = array_merge(array_map(static fn (array $e): string => (string) $e[3], $donnees['ecrans']), $donnees['administration'] ?? []);
        $pages = [];
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $f) {
            $chemin = str_replace('\\', '/', substr((string) $f, strlen($racine . '/templates/')));
            if (!str_ends_with($chemin, '.html.twig')) {
                continue;
            }
            if (preg_match('/\{%\s*extends\s+[\'"]([^\'"]+)[\'"]/', (string) file_get_contents((string) $f), $m) === 1
                && in_array($m[1], self::PARENTS, true) && !in_array($chemin, self::PARENTS, true)) {
                $pages[] = substr($chemin, 0, -strlen('.html.twig'));
            }
        }
        sort($pages);
        return [$pages, array_values(array_unique($ranges))];
    }

    public function testChaqueEcranEstRangeDansLeSchema(): void
    {
        [$pages, $ranges] = $this->inventaire();
        self::assertNotEmpty($pages);
        self::assertSame([], array_values(array_diff($pages, $ranges)),
            'Écran absent de docs/ecrans/ecrans.json : le ranger, puis lancer python3 outils/schema-ecrans.py.');
    }

    public function testChaqueEcranRangeAEncoreSonGabarit(): void
    {
        [, $ranges] = $this->inventaire();
        $racine = dirname(__DIR__, 2) . '/templates/';
        $disparus = array_values(array_filter($ranges, static fn (string $g): bool => !is_file($racine . $g . '.html.twig')));
        self::assertSame([], $disparus, 'Gabarit disparu : le retirer de docs/ecrans/ecrans.json.');
    }
}
