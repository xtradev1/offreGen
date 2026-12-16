<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Le guide à anneau (chantier 2026-11-21_onboarding, PLAN.md, lots 0 et 3). Depuis le 2026-12-11, un artisan ne le
 * voit plus ; il reste au commercial dans sa démo d'entraînement (ArriveeCommercialTest).
 */
final class GuideTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur());
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private function enDemo(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, demo_fin = DATE_ADD(NOW(), INTERVAL 7 DAY), reglages_faits_le = NOW() WHERE id = {$this->jeu->a}");
    }

    /** Xavier, 2026-12-11 : le guide de l'arrivée est retiré. Ni une démo, ni un essai, ni un compte ordinaire ne le voit. */
    public function testAucunArtisanNeVoitLeGuide(): void
    {
        self::assertStringNotContainsString('data-guide', (string) $this->connecte()->get('/')->getContent(), 'compte ordinaire');
        $this->enDemo();
        $n = $this->connecte();
        $page = (string) $n->get('/')->getContent();
        self::assertStringNotContainsString('data-guide', $page, 'démo');
        self::assertStringNotContainsString('guide.js', $page);
        $dictee = (int) BaseDeTest::ligne("SELECT id FROM offre WHERE artisan_id = {$this->jeu->a} AND enregistrement_id IS NOT NULL LIMIT 1")['id'];
        self::assertGreaterThan(0, $dictee, 'le jeu de test porte une offre dictée');
        self::assertStringNotContainsString('data-guide', (string) $n->get("/offres/$dictee")->getContent(), 'offre dictée');
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 0, demo_fin = NULL, offres_max = 10 WHERE id = {$this->jeu->a}");
        self::assertStringNotContainsString('data-guide', (string) $this->connecte()->get('/')->getContent(), 'essai');
    }

    public function testLesReglagesNeProposentPlusDeLeRevoir(): void
    {
        $this->enDemo();
        $n = $this->connecte();
        self::assertStringNotContainsString('Revoir le guide', (string) $n->get('/reglages')->getContent());
        $n->get('/');
        self::assertSame(404, $n->post('/guide/revoir', ['_csrf' => $n->jeton()])->getStatusCode());
    }

    public function testFiniDemandeLeJetonEtUnEtatConnu(): void
    {
        $this->enDemo();
        $n = $this->connecte();
        $n->get('/');
        $jeton = $n->jeton();
        self::assertSame(403, $n->post('/guide/fini', ['etat' => 'fini'], [], false)->getStatusCode());
        self::assertSame(422, $n->post('/guide/fini', ['etat' => 'autre', '_csrf' => $jeton])->getStatusCode());
        self::assertSame(204, $n->post('/guide/fini', ['etat' => 'fini', '_csrf' => $jeton])->getStatusCode());
        $premiere = BaseDeTest::ligne("SELECT guide_artisan_le FROM artisan WHERE id = {$this->jeu->a}")['guide_artisan_le'];
        self::assertNotNull($premiere);
        // Un second envoi ne déplace pas la date.
        self::assertSame(204, $n->post('/guide/fini', ['etat' => 'quitte', '_csrf' => $jeton])->getStatusCode());
        self::assertSame($premiere, BaseDeTest::ligne("SELECT guide_artisan_le FROM artisan WHERE id = {$this->jeu->a}")['guide_artisan_le']);
    }

    public function testLePassageALEssaiNeRejouePasLeGuide(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, demo_fin = DATE_ADD(NOW(), INTERVAL 7 DAY), metier = 'peintre', iban = 'CH9300762011623852957' WHERE id = {$this->jeu->a}");
        Monde::conteneur()->comptes()->passerEnEssai('a@exemple.ch', 'a@exemple.ch');
        $ligne = BaseDeTest::ligne("SELECT guide_artisan_le, reglages_faits_le, offres_max, iban FROM artisan WHERE id = {$this->jeu->a}");
        self::assertSame('CH9300762011623852957', $ligne['iban'], 'l\x27IBAN tapé dans la démo reste');
        self::assertNotNull($ligne['guide_artisan_le']);
        self::assertNull($ligne['reglages_faits_le'], 'la mise en route s\'ouvre');
        self::assertNotNull($ligne['offres_max']);
    }

    public function testSansSessionLaRouteRenvoieALaConnexion(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->get('/connexion');
        self::assertSame(303, $n->post('/guide/fini', ['etat' => 'fini'])->getStatusCode());
    }
}
