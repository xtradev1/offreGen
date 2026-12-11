<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La carte en tête de l'offre (lot 15, R23 ; C-1 et P-3 de Xavier : « votre entreprise n'est pas sur vos offres. Ça
 * suffit ») : tant qu'une donnée de base manque (R25). Rien au rendez-vous : une démo ne la montre pas.
 */
final class CarteEntrepriseTest extends TestCase
{
    private Jeu $jeu;
    private string $o;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->o = '/offres/' . $this->jeu->offre['a'];
    }

    private function offre(): string
    {
        $a = new Navigateur(Monde::conteneur());
        $a->connecter('a@exemple.ch');
        $r = $a->get($this->o);
        self::assertSame(200, $r->getStatusCode());
        return (string) $r->getContent();
    }

    public function testLaCarteTantQuUneDonneeDeBaseManque(): void
    {
        $carte = "<div class=\"avis-ligne\"><span><b>Votre entreprise n'est pas sur vos offres.</b> Sans elle, l'offre ne part pas.</span>"
            . '<a class="btn petit" href="/bienvenue/entreprise?retour=%2Foffres%2F' . $this->jeu->offre['a'] . '">Ajouter mon entreprise</a>';
        self::assertStringNotContainsString('class="avis-ligne"', $this->offre());
        foreach (['tva_pour_dix_mille = NULL', 'adresse_npa = NULL, adresse_localite = NULL', "entreprise = 'Démo Peintre', metier = 'peintre'"] as $manque) {
            $pdo = BaseDeTest::pdo();
            $pdo->exec("UPDATE artisan SET $manque WHERE id = {$this->jeu->a}");
            self::assertStringContainsString($carte, $this->offre(), $manque);
            $pdo->exec("UPDATE artisan SET tva_pour_dix_mille = 810, adresse_npa = '2800', adresse_localite = 'Delémont', entreprise = 'Entreprise A', metier = NULL WHERE id = {$this->jeu->a}");
        }
    }

    public function testRienAuRendezVous(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, demo_fin = '2026-11-20 10:00:00', tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        self::assertStringNotContainsString('class="avis-ligne"', $this->offre());
    }
}
