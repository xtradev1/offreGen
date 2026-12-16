<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La relecture ligne par ligne est retirée (D-0437, Xavier, 16.12) : son adresse, gardée dans un historique ou une page
 * en cache, mène à l'offre ; celle d'un autre compte reste introuvable, et la validation d'une ligne n'a plus de route.
 */
final class RelectureTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
    }

    public function testLAncienneRelectureMeneALOffre(): void
    {
        $r = $this->a->get('/offres/' . $this->jeu->offre['a'] . '/relire');
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('/offres/' . $this->jeu->offre['a'], $r->headers->get('Location'));
    }

    public function testLaRelectureDUneOffreDUnAutreCompteResteIntrouvable(): void
    {
        self::assertSame(404, $this->a->get('/offres/' . $this->jeu->offre['b'] . '/relire')->getStatusCode());
    }

    public function testValiderUneLigneNAPlusDeRoute(): void
    {
        $this->a->get('/offres/' . $this->jeu->offre['a']);
        $ligne = \OffreGen\Tests\Outils\BaseDeTest::ligne('SELECT id FROM ligne WHERE offre_id = ' . $this->jeu->offre['a'])['id'];
        $r = $this->a->post('/offres/' . $this->jeu->offre['a'] . '/relire/' . $ligne, ['quantite' => '1', 'prix' => '1']);
        self::assertContains($r->getStatusCode(), [404, 405]);
    }
}
