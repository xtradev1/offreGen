<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le mode simulé (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 6 ; SPEC E4) : la page de paiement imitée passe
 * par le même traitement que les webhooks de Payrexx, et n'existe jamais en production.
 */
final class PayrexxSimuleTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
    }

    /** @param array<string, string> $env */
    private function connecte(array $env = ['PAYREXX_MODE' => 'simule'], string $courriel = 'a@exemple.ch'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-07 09:00:00', 'UTC'), $env));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    private function sAbonner(Navigateur $n): string
    {
        $n->get('/abonnement/nouveau');
        $r = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame(303, $r->getStatusCode());
        $page = (string) $r->headers->get('Location');
        self::assertMatchesRegularExpression('#^/payrexx/simule/DICTA-2026-\d{4}$#', $page);
        return $page;
    }

    /** @return array<string, mixed> */
    private function abonnement(): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    public function testPaiementAccepteOuvreLAbonnementParLeTraitementDesWebhooks(): void
    {
        $n = $this->connecte();
        $page = $this->sAbonner($n);
        self::assertStringContainsString('Paiement accepté', (string) $n->get($page)->getContent());
        $r = $n->post($page, ['issue' => 'accepte']);
        self::assertSame('/abonnement/retour?payrexx=paye', $r->headers->get('Location'));
        self::assertSame(['payrexx', 'paye'], [$this->abonnement()['moyen'], $this->abonnement()['statut']]);
        self::assertSame('ouvert', BaseDeTest::ligne('SELECT resultat FROM payrexx_evenement')['resultat']);
    }

    public function testCarteRefuseeResteSurLaPage(): void
    {
        $n = $this->connecte();
        $page = $this->sAbonner($n);
        $n->get($page);
        $r = $n->post($page, ['issue' => 'refuse']);
        self::assertSame(402, $r->getStatusCode());
        self::assertStringContainsString('Carte refusée. Essayez une autre carte.', (string) $r->getContent());
        self::assertSame('attente', $this->abonnement()['statut']);
    }

    public function testLaPageExigeLeJetonCsrf(): void
    {
        $n = $this->connecte();
        $page = $this->sAbonner($n);
        self::assertSame(403, $n->post($page, ['issue' => 'accepte'], avecJeton: false)->getStatusCode());
        self::assertSame('attente', $this->abonnement()['statut']);
    }

    /** Jamais en production, ni hors du mode simulé. */
    public function testIntrouvableEnProductionOuHorsDuModeSimule(): void
    {
        $page = $this->sAbonner($this->connecte());
        self::assertSame(404, $this->connecte(['PAYREXX_MODE' => 'simule', 'APP_ENV' => 'prod'])->get($page)->getStatusCode());
        self::assertSame(404, $this->connecte(['PAYREXX_MODE' => ''])->get($page)->getStatusCode());
    }

    public function testLaPageDUnAutreCompteEstIntrouvable(): void
    {
        $page = $this->sAbonner($this->connecte());
        self::assertSame(404, $this->connecte(courriel: 'b@exemple.ch')->get($page)->getStatusCode());
    }
}
