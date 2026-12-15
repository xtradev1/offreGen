<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Le temps d'ouverture d'une fenêtre des réglages, envoyé par le téléphone (D-0379, piste D) : une mesure propre est
 * notée (204), tout le reste est refusé sans rien noter (422), et sans jeton rien ne passe.
 */
final class MesuresTest extends TestCase
{
    protected function setUp(): void
    {
        new Jeu();
    }

    /** @param array<string, string> $champs */
    private static function mesurer(Navigateur $n, array $champs, bool $avecJeton = true): int
    {
        // Le jeton se lit sur la dernière page : une réponse 204 n'en a pas.
        $n->get('/reglages');
        return $n->post('/mesures/ouverture', $champs, avecJeton: $avecJeton)->getStatusCode();
    }

    public function testUneMesurePropreEstAcceptee(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        self::assertSame(204, self::mesurer($n, ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '84', 'connexion' => '4g']));
        self::assertSame(204, self::mesurer($n, ['page' => '/demander-un-appel', 'source' => 'reseau', 'ms' => '412', 'connexion' => '']));
    }

    public function testLeResteEstRefuse(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        foreach ([
            ['page' => 'https://ailleurs.ch/x', 'source' => 'copie', 'ms' => '84', 'connexion' => ''],
            ['page' => '/reglages/conditions<script>', 'source' => 'copie', 'ms' => '84', 'connexion' => ''],
            ['page' => '/reglages/conditions', 'source' => 'autre', 'ms' => '84', 'connexion' => ''],
            ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '-5', 'connexion' => ''],
            ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '123456', 'connexion' => ''],
            ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '84', 'connexion' => "4g\nfaux"],
        ] as $champs) {
            self::assertSame(422, self::mesurer($n, $champs), json_encode($champs, JSON_UNESCAPED_SLASHES) ?: '');
        }
        self::assertNotSame(204, self::mesurer($n, ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '84'], false));
    }

    public function testSansCompteRienNePasse(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->get('/connexion');
        self::assertNotSame(204, $n->post('/mesures/ouverture', ['page' => '/reglages/conditions', 'source' => 'copie', 'ms' => '84'])->getStatusCode());
    }
}
