<?php

declare(strict_types=1);

namespace OffreGen\Tests\Regles;

use OffreGen\Tests\Outils\TexteEnDur;
use PHPUnit\Framework\TestCase;

/**
 * Un nouveau gabarit passe par texte() pour tout ce qu'il affiche, afin d'être traduisible (D-0321, 2026-12-11).
 * Les gabarits plus anciens sont listés dans gabarits-textes-en-dur.txt ; la liste ne fait que rétrécir.
 */
final class TextesEnDurTest extends TestCase
{
    private const GABARITS = __DIR__ . '/../../templates';
    private const LISTE = __DIR__ . '/gabarits-textes-en-dur.txt';

    public function testUnGabaritHorsDeLaListeNEcritAucunTexteEnDur(): void
    {
        $anciens = self::anciens();
        $lus = 0;
        foreach (self::gabarits() as $gabarit => $contenu) {
            if (isset($anciens[$gabarit])) {
                continue;
            }
            $lus++;
            $morceaux = TexteEnDur::morceaux($contenu);
            self::assertSame([], $morceaux, "$gabarit écrit du texte en dur : le poser dans config/textes-onboarding.json et l'afficher par texte()."
                . ' Premiers morceaux : « ' . implode(' », « ', array_slice($morceaux, 0, 5)) . ' ».');
        }
        self::assertGreaterThan(0, $lus);
    }

    public function testLaListeNeGardeQueDesGabaritsQuiEcriventEncoreEnDur(): void
    {
        $gabarits = self::gabarits();
        foreach (array_keys(self::anciens()) as $gabarit) {
            self::assertArrayHasKey($gabarit, $gabarits, "$gabarit n'existe plus : le retirer de gabarits-textes-en-dur.txt");
            self::assertNotSame([], TexteEnDur::morceaux($gabarits[$gabarit]), "$gabarit n'a plus de texte en dur : le retirer de gabarits-textes-en-dur.txt");
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function cas(): iterable
    {
        yield 'nœud de texte' => ['<p>Vos offres</p>', ['Vos offres']];
        yield 'ternaire' => ["{{ x ? 'Envoyer' : 'Annuler' }}", ['Envoyer', 'Annuler']];
        yield 'set' => ["{% set titre = 'Vos offres' %}", ['Vos offres']];
        yield 'attribut lu' => ['<img alt="Logo du site" src="/a.svg">', ['Logo du site']];
        yield 'data-* affiché' => ['<div data-bouton="Créer la facture · {{ m }}"></div>', ['Créer la facture ·']];
        yield 'numéro abrégé' => ['<b>n°&nbsp;{{ n }}</b>', ['n°']];
        yield 'gabarit propre' => ["<p class=\"muted\">{{ texte('c.b1.titre') }}</p>{% include '_x.html.twig' %}<img src=\"/img/a.svg\" alt=\"\"><div data-k=\"b-pdf\"></div>", []];
        yield 'bloc de classe' => ['{% block ecran_classe %} gris{% endblock %}', []];
        yield 'CHF' => ['<td>CHF {{ p }}</td>', []];
        yield 'commentaire et script' => ['{# Texte en commentaire #}<script>alert("Bonjour à tous")</script>', []];
    }

    /** @param list<string> $attendu */
    #[\PHPUnit\Framework\Attributes\DataProvider('cas')]
    public function testLeDetecteur(string $gabarit, array $attendu): void
    {
        self::assertSame($attendu, TexteEnDur::morceaux($gabarit));
    }

    /** @return array<string, true> */
    private static function anciens(): array
    {
        $lignes = file(self::LISTE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_fill_keys(array_filter($lignes, static fn (string $l): bool => !str_starts_with($l, '#')), true);
    }

    /** @return array<string, string> chemin relatif à templates/ => contenu */
    private static function gabarits(): array
    {
        $gabarits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::GABARITS, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with((string) $f, '.twig')) {
                $gabarits[substr((string) $f, strlen(self::GABARITS) + 1)] = (string) file_get_contents((string) $f);
            }
        }
        return $gabarits;
    }
}
