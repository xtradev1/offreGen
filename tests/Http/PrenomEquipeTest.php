<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Le prénom d'un membre de l'équipe, que lisent ses clients quand ils demandent un appel : obligatoire, sans valeur par
 * défaut affichée (Xavier, 2026-12-07 : « si c'est vide, ça marche pas » ; « il faut pas mettre Nina par défaut »).
 */
final class PrenomEquipeTest extends TestCase
{
    public function testLePrenomEstObligatoire(): void
    {
        $jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$jeu->a}");
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        $page = str_replace("\u{00A0}", ' ', (string) $n->get('/admin/plus')->getContent());
        self::assertStringContainsString('autocomplete="given-name" required', $page);
        self::assertStringContainsString('Vos clients le lisent quand ils demandent un appel.</small>', $page);
        self::assertStringNotContainsString('Vide', $page);

        self::assertSame(303, $n->post('/admin/plus/nom', ['nom' => 'Nina'])->getStatusCode());
        self::assertSame('Nina', BaseDeTest::ligne("SELECT nom_affiche FROM artisan WHERE id = {$jeu->a}")['nom_affiche']);
        // Vide : refusé, le prénom reste.
        $n->get('/admin/plus');
        self::assertSame(303, $n->post('/admin/plus/nom', ['nom' => '   '])->getStatusCode());
        self::assertSame('Nina', BaseDeTest::ligne("SELECT nom_affiche FROM artisan WHERE id = {$jeu->a}")['nom_affiche']);
        self::assertStringContainsString('Indiquez votre prénom', str_replace("\u{00A0}", ' ', (string) $n->get('/admin/plus')->getContent()));
    }
}
