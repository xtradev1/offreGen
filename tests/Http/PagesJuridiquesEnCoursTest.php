<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Xavier, 2026-12-04 : tant que les trois pages juridiques ne sont pas finies, chacune ne montre que son titre et
 * « En cours de rédaction. ». Les textes en projet ne se lisent que là où le .env porte PAGES_JURIDIQUES=publiees
 * (les autres tests, par BaseDeTest::env).
 */
final class PagesJuridiquesEnCoursTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        return [
            'mentions' => ['/mentions-legales', 'Mentions légales'],
            'données' => ['/protection-des-donnees', 'Protection des données'],
            'conditions' => ['/conditions', "Conditions d'utilisation"],
        ];
    }

    #[DataProvider('pages')]
    public function testSansLeReglageLaPageNeMontreQueSonTitre(string $chemin, string $titre): void
    {
        foreach (['', 'oui', '1'] as $valeur) {
            $reponse = (new Navigateur(Monde::conteneur(null, ['PAGES_JURIDIQUES' => $valeur])))->get($chemin);
            self::assertSame(200, $reponse->getStatusCode());
            $page = (string) $reponse->getContent();
            self::assertStringContainsString('<h1>' . htmlspecialchars($titre, ENT_QUOTES) . '</h1>', $page);
            self::assertStringContainsString('<p>En cours de rédaction.</p>', $page);
            self::assertStringContainsString('<meta name="robots" content="noindex">', $page);
            // Rien des textes en projet : ni bandeau, ni passage à compléter, ni article.
            foreach (['Projet de texte', 'a-completer', 'brouillon', '<h2', 'Infomaniak', 'IDE'] as $absent) {
                self::assertStringNotContainsString($absent, $page, $absent);
            }
            // Le pied de page relie toujours les trois pages et marque celle qu'on lit.
            self::assertSame(1, substr_count($page, '<a href="' . $chemin . '" aria-current="page">'));
            foreach (array_column(self::pages(), 0) as $autre) {
                self::assertStringContainsString('<a href="' . $autre . '"', $page);
            }
            // CSP fermée : ni style ni script.
            self::assertStringNotContainsString(' style=', $page);
            self::assertStringNotContainsString('<script', $page);
        }
    }

    #[DataProvider('pages')]
    public function testAvecLeReglageLeTexteEnProjetSeLit(string $chemin, string $titre): void
    {
        $page = (string) (new Navigateur(Monde::conteneur(null, ['PAGES_JURIDIQUES' => 'publiees'])))->get($chemin)->getContent();
        self::assertStringNotContainsString('<p>En cours de rédaction.</p>', $page);
        self::assertStringContainsString('<h2', $page);
    }
}
