<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\FactureAbonnement;
use OffreGen\Paiement\WebhookPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les factures des prélèvements par Payrexx sur l'écran « Réglages, Abonnement » (registre D-0228) : chaque paiement
 * confirmé y a sa ligne et son PDF, que seul son compte ouvre.
 */
final class FacturesPayrexxTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
    }

    private function connecte(string $courriel = 'a@exemple.ch'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-07 09:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule']));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    /** S'abonne par la page de paiement imitée, qui passe par le traitement des webhooks. */
    private function abonne(Navigateur $n): void
    {
        $n->get('/abonnement/nouveau');
        $page = (string) $n->post('/abonnement', ['rythme' => 'mois'])->headers->get('Location');
        $n->get($page);
        self::assertSame(303, $n->post($page, ['issue' => 'accepte'])->getStatusCode());
    }

    public function testSansPaiementLEcranNAPasDeFactures(): void
    {
        self::assertStringNotContainsString('titre-factures', (string) $this->connecte()->get('/abonnement')->getContent());
    }

    public function testLePaiementConfirmeASaLigneEtSonPdf(): void
    {
        $n = $this->connecte();
        $this->abonne($n);
        $paiement = BaseDeTest::ligne('SELECT * FROM paiement_abonnement');
        $html = (string) $n->get('/abonnement')->getContent();
        self::assertStringContainsString('<h3 class="titre-factures">Factures</h3>', $html);
        self::assertStringContainsString('href="/abonnement/paiements/' . $paiement['id'] . '/facture.pdf"><span>7 décembre 2026</span><b>CHF' . "\u{00A0}" . '44.00</b>', $html);
        $r = $n->get('/abonnement/paiements/' . $paiement['id'] . '/facture.pdf');
        self::assertSame([200, 'application/pdf'], [$r->getStatusCode(), $r->headers->get('Content-Type')]);
        self::assertStringStartsWith('%PDF-', (string) $r->getContent());
        self::assertStringContainsString('Facture-' . $paiement['numero'] . '.pdf', (string) $r->headers->get('Content-Disposition'));
    }

    /** Les paiements repris du passé n'ont pas été écrits dans l'ordre : la liste suit le jour du paiement. */
    public function testLaListeVaDuPlusRecentAuPlusAncien(): void
    {
        $n = $this->connecte();
        $this->abonne($n);
        $abonnement = (int) BaseDeTest::ligne('SELECT abonnement_id FROM paiement_abonnement')['abonnement_id'];
        BaseDeTest::pdo()->exec("INSERT INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin)
            VALUES ($abonnement, 555, 'DICTA-AVANT', 4400, '2026-11-07 09:00:00', '2026-11-07', '2026-12-07')");
        $html = (string) $n->get('/abonnement')->getContent();
        self::assertLessThan(strpos($html, '7 novembre 2026'), strpos($html, '7 décembre 2026'));
    }

    public function testLaFactureDUnAutreCompteNExistePas(): void
    {
        $this->abonne($this->connecte());
        $id = (int) BaseDeTest::ligne('SELECT id FROM paiement_abonnement')['id'];
        $autre = $this->connecte('b@exemple.ch');
        self::assertSame(404, $autre->get("/abonnement/paiements/$id/facture.pdf")->getStatusCode());
        self::assertStringNotContainsString('titre-factures', (string) $autre->get('/abonnement')->getContent());
    }

    /** Ce que la facture dit du moyen de paiement, d'après ce que Payrexx envoie. */
    public function testLeMoyenDePaiementSeLitDansLeWebhook(): void
    {
        self::assertSame(['marque' => 'visa', 'fin_carte' => '4242'], WebhookPayrexx::moyen(['transaction' => ['payment' => ['brand' => 'Visa', 'cardLast4' => '4242']]]));
        self::assertSame(['marque' => 'twint', 'fin_carte' => null], WebhookPayrexx::moyen(['transaction' => ['payment' => ['brand' => 'twint', 'cardLast4' => '1234']]]));
        self::assertSame(['marque' => null, 'fin_carte' => null], WebhookPayrexx::moyen(['transaction' => ['payment' => ['brand' => '<b>', 'cardLast4' => '42']]]));
        self::assertSame(['marque' => null, 'fin_carte' => null], WebhookPayrexx::moyen(['subscription' => ['id' => 1]]));
        self::assertSame(' par Visa, carte finissant par 4242', FactureAbonnement::moyen('visa', '4242'));
        self::assertSame(' par TWINT', FactureAbonnement::moyen('twint', null));
        self::assertSame('', FactureAbonnement::moyen(null, null));
    }
}
