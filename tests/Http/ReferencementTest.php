<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Controleur\PresentationControleur;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * L'indexation du site public (Xavier, 2026-12-04) : fermée partout, ouverte par INDEXABLE=1 dans le .env, que seule
 * la production porte. Onze métiers indexés ; « Autre métier » et « Autre prestation » restent hors index (2026-12-03).
 */
final class ReferencementTest extends TestCase
{
    private const NOINDEX = '<meta name="robots" content="noindex">';
    private const OUVERT = ['INDEXABLE' => '1', 'APP_URL' => 'https://dicta.ch'];

    /** @param array<string, string> $env */
    private function lire(string $chemin, array $env = [], int $code = 200): string
    {
        $reponse = (new Navigateur(Monde::conteneur(null, $env)))->get($chemin);
        self::assertSame($code, $reponse->getStatusCode(), $chemin);
        return (string) $reponse->getContent();
    }

    public function testSansLeReglageRienNeSIndexe(): void
    {
        foreach ([[], ['INDEXABLE' => '0'], ['INDEXABLE' => 'oui']] as $env) {
            foreach (['/', '/decouvrir', '/metiers/peintre'] as $chemin) {
                $page = $this->lire($chemin, $env);
                self::assertStringContainsString(self::NOINDEX, $page, $chemin);
                self::assertStringNotContainsString('rel="canonical"', $page, $chemin);
            }
            self::assertSame("User-agent: *\nDisallow: /\n", $this->lire('/robots.txt', $env));
            $this->lire('/sitemap.xml', $env, 404);
        }
    }

    public function testAvecLeReglageLAccueilEtLesMetiersSIndexent(): void
    {
        foreach (['/' => 'https://dicta.ch/', '/decouvrir' => 'https://dicta.ch/', '/metiers/peintre' => 'https://dicta.ch/metiers/peintre',
            '/metiers/poseur-de-sols' => 'https://dicta.ch/metiers/poseur-de-sols'] as $chemin => $canonique) {
            $page = $this->lire($chemin, self::OUVERT);
            self::assertStringNotContainsString('noindex', $page, $chemin);
            self::assertSame(1, substr_count($page, '<link rel="canonical" href="' . $canonique . '">'), $chemin);
        }
    }

    public function testLesDeuxMetiersFourreToutRestentHorsIndex(): void
    {
        $metiers = PresentationControleur::metiers(dirname(__DIR__, 2));
        $horsIndex = array_keys(array_filter($metiers, static fn (array $m): bool => in_array($m['cle'], ['autre', 'prestation'], true)));
        self::assertCount(2, $horsIndex);
        foreach ($horsIndex as $adresse) {
            $page = $this->lire('/metiers/' . $adresse, self::OUVERT);
            self::assertStringContainsString(self::NOINDEX, $page, $adresse);
            self::assertStringNotContainsString('rel="canonical"', $page, $adresse);
        }
        self::assertCount(count($metiers) - 2, PresentationControleur::adressesIndexees(dirname(__DIR__, 2)));
    }

    public function testRobotsEtPlanDuSiteOuverts(): void
    {
        self::assertSame("User-agent: *\nAllow: /\n\nSitemap: https://dicta.ch/sitemap.xml\n", $this->lire('/robots.txt', self::OUVERT));

        $reponse = (new Navigateur(Monde::conteneur(null, self::OUVERT)))->get('/sitemap.xml');
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('application/xml; charset=UTF-8', $reponse->headers->get('Content-Type'));
        $xml = simplexml_load_string((string) $reponse->getContent());
        self::assertNotFalse($xml, 'Le plan du site est du XML lisible.');
        $adresses = [];
        foreach ($xml->url as $url) {
            $adresses[] = (string) $url->loc;
        }
        $attendues = ['https://dicta.ch/'];
        foreach (PresentationControleur::adressesIndexees(dirname(__DIR__, 2)) as $adresse) {
            $attendues[] = 'https://dicta.ch/metiers/' . $adresse;
        }
        self::assertSame($attendues, $adresses);
        self::assertCount(12, $adresses, 'L\'accueil et onze métiers.');
        self::assertNotContains('https://dicta.ch/metiers/artisan', $adresses);
        self::assertNotContains('https://dicta.ch/metiers/service', $adresses);
        // Chaque adresse du plan répond et s'indexe.
        foreach ($adresses as $adresse) {
            self::assertStringNotContainsString('noindex', $this->lire(substr($adresse, strlen('https://dicta.ch')), self::OUVERT), $adresse);
        }
    }

    public function testLApplicationResteHorsIndexMemeOuverte(): void
    {
        foreach (['/connexion', '/mot-de-passe/oubli', '/mentions-legales'] as $chemin) {
            self::assertStringContainsString(self::NOINDEX, $this->lire($chemin, self::OUVERT), $chemin);
        }
    }
}
