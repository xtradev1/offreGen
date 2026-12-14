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
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 5) : Équipe s'achète dans l'application comme
 * Solo, à 79 par mois ou 852 par an ; rien ne s'ouvre avant le paiement confirmé (Q1 A) ; ensuite la rubrique Équipe
 * et l'invitation s'ouvrent. Mode Payrexx simulé : le même traitement que les webhooks.
 */
final class AchatEquipeTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 09:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule']));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** @return array<string, mixed> */
    private function abonnement(): array
    {
        return BaseDeTest::ligne("SELECT formule, rythme, montant_centimes, statut FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    public function testLaCarteEquipeOuvreSaFenetre(): void
    {
        $n = $this->connecte();
        $formules = (string) $n->get('/formules')->getContent();
        self::assertStringContainsString('href="/abonnement/nouveau?formule=equipe&amp;rythme=mois"', $formules);
        self::assertStringNotContainsString('Bientôt disponible', $formules);
        $fenetre = (string) $n->get('/abonnement/nouveau?formule=equipe&rythme=mois')->getContent();
        self::assertStringContainsString('Dicta Équipe', $fenetre);
        self::assertStringContainsString('100 offres par mois</b> · 3 utilisateurs', $fenetre);
        self::assertStringContainsString("S'abonner · CHF\u{00A0}79 / mois", $fenetre);
        self::assertStringContainsString('name="formule" value="equipe"', $fenetre);
        $an = (string) $n->get('/abonnement/nouveau?formule=equipe&rythme=an')->getContent();
        self::assertStringContainsString("S'abonner · CHF\u{00A0}852 / an", $an);
        self::assertStringContainsString("CHF\u{00A0}852 facturés annuellement", $an);
    }

    public function testRienNeSOuvreAvantLePaiementPuisLEquipeSOuvre(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?formule=equipe&rythme=an');
        $r = $n->post('/abonnement', ['formule' => 'equipe', 'rythme' => 'an']);
        $page = (string) $r->headers->get('Location');
        self::assertMatchesRegularExpression('#^/payrexx/simule/DICTA-2026-\d{4}$#', $page);
        self::assertSame(['formule' => 'equipe', 'rythme' => 'an', 'montant_centimes' => 85200, 'statut' => 'attente'], $this->abonnement());
        self::assertSame(404, $n->get('/reglages/equipe')->getStatusCode(), 'Q1 A : pas d’équipe avant le paiement');
        $n->get($page);
        $n->post($page, ['issue' => 'accepte']);
        self::assertSame('paye', $this->abonnement()['statut']);
        self::assertSame(200, $n->get('/reglages/equipe')->getStatusCode());
        $abonnement = (string) $n->get('/abonnement')->getContent();
        self::assertStringContainsString('Dicta Équipe, à l\'année', $abonnement);
        self::assertStringContainsString('Invitez vos collègues', $abonnement);
        self::assertStringContainsString('2 places libres.', $abonnement);
        self::assertStringContainsString('href="/equipe/inviter"', $abonnement);
    }

    public function testUneFormuleInconnueRetombeSurSolo(): void
    {
        $n = $this->connecte();
        self::assertStringContainsString('Dicta Solo', (string) $n->get('/abonnement/nouveau?formule=sur_mesure')->getContent());
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['formule' => 'sur_mesure', 'rythme' => 'mois']);
        self::assertSame(['formule' => 'solo', 'rythme' => 'mois', 'montant_centimes' => 3900, 'statut' => 'attente'], $this->abonnement());
    }

    /** D-0269 : plus de délai de grâce, Équipe refusée se ferme comme Solo. */
    public function testEquipeNADeDelaiDeGrace(): void
    {
        self::assertSame(0, \OffreGen\Compte\Abonnement::graceJours('equipe'));
    }
}
