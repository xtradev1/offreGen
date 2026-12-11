<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Les routes du suivi des affiches, nées du traceur (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 0) : un code inconnu,
 * le jeton du formulaire des étapes, le droit du tableau. Le contenu : AffichesLotsTest, AffichesRemiseTest,
 * AffichesSuiviTest, ParcoursTest, EssaiSiteTest.
 */
final class AffichesTraceurTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    /** Lot 5 : le jeton fixe est remplacé par le vrai ; un code inconnu mène à la page de vente sans rien ouvrir. */
    public function testUnCodeInconnuMeneALaPageDeVenteSansJeton(): void
    {
        $reponse = (new Navigateur(Monde::conteneur()))->get('/a/K7F3Q');
        self::assertSame(302, $reponse->getStatusCode());
        self::assertSame('/', $reponse->headers->get('Location'));
        self::assertSame(0, BaseDeTest::compter('parcours'));
    }

    public function testUneEtapeDemandeLeJetonDuFormulaire(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->get('/connexion');   // la page de vente porte le jeton dans une balise meta ; ce formulaire-ci, dans un champ
        $jeton = $n->jeton();
        self::assertSame(403, $n->post('/affiches/etape', ['p' => 'TRACEUR', 'etape' => 'page'], avecJeton: false)->getStatusCode());
        self::assertSame(204, $n->post('/affiches/etape', ['p' => 'TRACEUR', 'etape' => 'page', '_csrf' => $jeton], avecJeton: false)->getStatusCode());
    }

    public function testLeTableauDesAffichesNExisteQuePourLAdministrateur(): void
    {
        self::assertSame(404, (new Navigateur(Monde::conteneur()))->get('/admin/affiches')->getStatusCode());

        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = 'commercial' WHERE id = {$this->jeu->a}");
        $commercial = new Navigateur(Monde::conteneur());
        $commercial->connecter('a@exemple.ch');
        self::assertSame(404, $commercial->get('/admin/affiches')->getStatusCode());

        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = NULL WHERE id = {$this->jeu->a}");
        $admin = new Navigateur(Monde::conteneur());
        $admin->connecter('a@exemple.ch');
        $page = $admin->get('/admin/affiches');
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('<h1>Affiches</h1>', (string) $page->getContent());
    }
}
