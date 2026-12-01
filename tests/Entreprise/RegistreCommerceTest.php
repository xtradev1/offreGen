<?php

declare(strict_types=1);

namespace OffreGen\Tests\Entreprise;

use OffreGen\Entreprise\RegistreCommerce;
use OffreGen\Entreprise\RegistreIndisponible;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * La recherche au registre du commerce (lot 15, R19), sans jamais l'appeler : la réponse de LINDAS est celle enregistrée
 * le 2026-12-01 pour « Morel » (tests/fixtures/registre-commerce-morel.json, 0,23 seconde).
 */
final class RegistreCommerceTest extends TestCase
{
    public function testLaRequeteNeGardeQueLesMotsEnDebutDeMot(): void
    {
        self::assertSame('+peinture* +morel*', RegistreCommerce::requeteLucene('Peinture Morel'));
        self::assertSame('+morel* +fils* +sa*', RegistreCommerce::requeteLucene('Morel & Fils SA'));
        // Rien de la syntaxe de Lucene ni de SPARQL ne passe.
        self::assertSame('+morel* +or* +label*', RegistreCommerce::requeteLucene('morel") OR label:(*'));
        self::assertSame('+gypserie* +müller*', RegistreCommerce::requeteLucene('Gypserie MÜLLER'));
        self::assertSame('+un* +deux* +trois* +quatre* +cinq* +six*', RegistreCommerce::requeteLucene('un deux trois quatre cinq six sept'));
        foreach (['', 'ab', 'a b c', '  ', '"*"'] as $court) {
            self::assertNull(RegistreCommerce::requeteLucene($court), $court);
        }
    }

    public function testLesEntreprisesDuRegistre(): void
    {
        $requetes = [];
        $http = new MockHttpClient(static function (string $methode, string $url, array $options) use (&$requetes): MockResponse {
            $requetes[] = [$methode, $url, $options];
            return new MockResponse((string) file_get_contents(__DIR__ . '/../fixtures/registre-commerce-morel.json'));
        });
        $trouvees = (new RegistreCommerce($http))->chercher('Morel', 8);

        self::assertCount(1, $requetes);
        [$methode, $url, $options] = $requetes[0];
        self::assertSame(['POST', 'https://lindas.admin.ch/query'], [$methode, $url]);
        self::assertContains('User-Agent: ' . RegistreCommerce::USER_AGENT, $options['headers']);
        self::assertContains('Accept: application/sparql-results+json', $options['headers']);
        parse_str((string) $options['body'], $corps);
        self::assertIsString($corps['query']);
        self::assertStringContainsString('luc:query "label:(+morel*)"', $corps['query']);
        self::assertStringContainsString('LIMIT 8', $corps['query']);
        self::assertSame(3.0, (float) $options['timeout']);

        self::assertCount(8, $trouvees);
        self::assertSame(['nom' => 'MoreLegant, titulaire Morel', 'rue' => 'Route de Lausanne', 'numero' => '341', 'npa' => '1293',
            'localite' => 'Bellevue', 'ide' => 'CHE-224.766.915', 'lieu' => 'Route de Lausanne 341, 1293 Bellevue'], $trouvees[0]->versJson());
        // « c/o Paul Yerly » puis la rue : la rue seule.
        $billens = array_values(array_filter($trouvees, static fn ($e): bool => $e->nom === 'Swiss Morels Sàrl'))[0];
        self::assertSame(["Route de l'Eglise", '11', '1681', 'Billens'], [$billens->adresse->rue, $billens->adresse->numero, $billens->adresse->npa, $billens->adresse->localite]);
    }

    public function testLaSuiteNAppelleJamaisLeVraiRegistre(): void
    {
        // Même avec REGISTRE_COMMERCE=lindas dans le .env de la machine (BaseDeTest::env le retire).
        self::assertInstanceOf(\OffreGen\Entreprise\RegistreCommerceFactice::class, \OffreGen\Tests\Outils\Monde::conteneur()->registreEntreprises());
    }

    public function testUnTexteTropCourtNAppellePasLeRegistre(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => throw new \LogicException('appelé'));
        self::assertSame([], (new RegistreCommerce($http))->chercher('ab', 8));
    }

    public function testUnRegistreEnPanneOuMuetSeDit(): void
    {
        foreach ([new MockResponse('', ['http_code' => 503]), new MockResponse('pas du json'), new MockResponse('', ['error' => 'délai dépassé'])] as $reponse) {
            try {
                (new RegistreCommerce(new MockHttpClient($reponse)))->chercher('Morel', 8);
                self::fail('RegistreIndisponible attendue');
            } catch (RegistreIndisponible) {
                self::addToAssertionCount(1);
            }
        }
        // Une réponse sans résultats lisibles : aucune entreprise, sans erreur.
        self::assertSame([], (new RegistreCommerce(new MockHttpClient(new MockResponse('{"results":{"bindings":[{"nom":{"value":""}}]}}'))))->chercher('Morel', 8));
    }
}
