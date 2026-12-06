<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Le parcours d'achat d'un compte gratuit (docs/plans/2026-12-06_parcours-achat) : la fenêtre d'abonnement, la demande,
 * l'écran de la facture.
 */
final class AbonnementTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        // A devient un compte gratuit (CompteGratuit::est) : 5 offres en tout.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur());
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    public function testLaFenetreLaDemandeEtLaFactureSeSuivent(): void
    {
        $n = $this->connecte();
        self::assertSame(200, $n->get('/abonnement/nouveau')->getStatusCode());
        $demande = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame(303, $demande->getStatusCode());
        self::assertSame('/abonnement', $demande->headers->get('Location'));
        $facture = $n->get('/abonnement');
        self::assertSame(200, $facture->getStatusCode());
        self::assertStringContainsString('Votre abonnement est ouvert', (string) $facture->getContent());
    }
}
