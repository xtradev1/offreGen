<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\AlertesPayrexx;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\RattrapagePayrexx;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Le premier paiement dont le webhook s'est perdu (essai B1 du 8 décembre, docs/plans/2026-11-23_paiement-payrexx/ETAT.md) :
 * jamais deux paiements pour un abonnement. La page de paiement imitée a la forme relevée chez Payrexx ce jour-là
 * (Gateway 39715069 : la transaction dans invoices[].transactions[], la devise et paymentRequestId sur la facture).
 */
final class RattrapagePayrexxTest extends TestCase
{
    private Jeu $jeu;
    private DepotPayrexx $depot;
    /** @var list<string> */
    private array $alertes = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->depot = new DepotPayrexx($this->jeu->base);
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /** @return array<string, mixed> une tentative Solo au mois, demandée le 8 décembre à 10:39, page 39715069 */
    private function tentative(): array
    {
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-08 10:39:43'));
        $this->depot->noterPage((int) $ligne['id'], 39715069);
        return $this->ligne((int) $ligne['id']);
    }

    /** @return array<string, mixed> */
    private function ligne(int $id): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . $id);
    }

    /** @param list<array<string, mixed>> $transactions */
    private static function page(array $transactions): MockResponse
    {
        return new MockResponse((string) json_encode(['status' => 'success', 'data' => [[
            'id' => 39715069, 'status' => $transactions === [] ? 'waiting' : 'confirmed', 'amount' => 3900, 'currency' => 'CHF',
            'invoices' => [['currency' => 'CHF', 'paymentRequestId' => 39715069, 'referenceId' => 'x', 'transactions' => $transactions]],
        ]]]));
    }

    /**
     * @param array<string, mixed> $tentative
     * @return array<string, mixed>
     */
    private static function transaction(array $tentative, string $statut = 'confirmed', int $montant = 3900): array
    {
        return ['id' => 44808043, 'uuid' => '395bf830', 'amount' => $montant, 'referenceId' => 'test-' . $tentative['numero'],
            'time' => '2026-12-08T11:40:36+01:00', 'status' => $statut, 'mode' => 'TEST', 'subscription' => ['id' => 70225, 'status' => 'active']];
    }

    private function rattrapage(MockResponse $reponse): RattrapagePayrexx
    {
        $alertes = new AlertesPayrexx($this->depot, function (string $sorte): void {
            $this->alertes[] = $sorte;
        }, new NullLogger());
        $traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        }, function (string $sorte) use ($alertes): void {
            $alertes->signaler($sorte, 'détail', self::a('2026-12-08 11:00:00'));
        });
        return new RattrapagePayrexx($this->depot, new Payrexx(new MockHttpClient($reponse), 'dicta-test', 'cle'), $traitement, $alertes);
    }

    /** Payé chez Payrexx, webhook perdu : l'abonnement s'ouvre ; le webhook arrivé ensuite ne compte pas deux fois. */
    public function testUnPaiementSansWebhookOuvreLAbonnement(): void
    {
        $t = $this->tentative();
        $issue = $this->rattrapage(self::page([self::transaction($t)]))->rattraper($t, self::a('2026-12-08 11:05:00'));
        self::assertSame(RattrapagePayrexx::OUVERT, $issue);
        $l = $this->ligne((int) $t['id']);
        self::assertSame(['paye', 70225, '2026-12-08 11:05:00'], [$l['statut'], (int) $l['payrexx_abonnement_id'], $l['verifie_le']]);
        $traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        });
        self::assertSame('rejoue', $traitement->traiter(['transaction' => self::transaction($t) + ['invoice' => ['currency' => 'CHF', 'paymentRequestId' => 39715069]]], self::a('2026-12-08 11:22:16')));
        self::assertSame([], $this->alertes);
    }

    public function testRienDePayeUneNouvelleTentativePeutPartir(): void
    {
        $t = $this->tentative();
        self::assertSame(RattrapagePayrexx::NON_PAYE, $this->rattrapage(self::page([]))->rattraper($t, self::a('2026-12-08 11:05:00')));
        self::assertSame(RattrapagePayrexx::NON_PAYE, $this->rattrapage(self::page([self::transaction($t, 'declined')]))->rattraper($t, self::a('2026-12-08 11:06:00')));
        self::assertSame('attente', $this->ligne((int) $t['id'])['statut']);
    }

    /** TWINT ou 3-D Secure encore en cours : pas de second paiement. */
    public function testUnPaiementEnCoursBloqueUnSecond(): void
    {
        $t = $this->tentative();
        self::assertSame(RattrapagePayrexx::EN_COURS, $this->rattrapage(self::page([self::transaction($t, 'waiting')]))->rattraper($t, self::a('2026-12-08 11:05:00')));
    }

    /** Payé d'un autre montant : rien ne s'ouvre, pas de second paiement, Xavier est alerté. */
    public function testUnMontantFauxNOuvrePasEtAlerte(): void
    {
        $t = $this->tentative();
        $issue = $this->rattrapage(self::page([self::transaction($t, 'confirmed', 100)]))->rattraper($t, self::a('2026-12-08 11:05:00'));
        self::assertSame(RattrapagePayrexx::PAYE_SANS_OUVRIR, $issue);
        self::assertSame('attente', $this->ligne((int) $t['id'])['statut']);
        self::assertSame(['montant', 'abandon'], $this->alertes);
    }

    /** Payrexx ne répond pas : dans le doute, pas de second paiement ; Xavier est alerté. */
    public function testPayrexxMuetBloqueUnSecondPaiementEtAlerte(): void
    {
        $t = $this->tentative();
        $issue = $this->rattrapage(new MockResponse('{"status":"error"}', ['http_code' => 503]))->rattraper($t, self::a('2026-12-08 11:05:00'));
        self::assertSame([RattrapagePayrexx::INJOIGNABLE, ['api']], [$issue, $this->alertes]);
    }

    /** « Mes offres » : 2 minutes après la demande, une question par 10 minutes, 3 jours au plus, jamais après le paiement. */
    public function testQuandDemanderAPayrexx(): void
    {
        $t = $this->tentative();
        self::assertFalse(RattrapagePayrexx::aDemander($t, self::a('2026-12-08 10:41:00')), 'le webhook a encore le temps');
        self::assertTrue(RattrapagePayrexx::aDemander($t, self::a('2026-12-08 10:42:00')));
        self::assertFalse(RattrapagePayrexx::aDemander($t, self::a('2026-12-11 10:40:00')), 'plus de 3 jours');
        $this->depot->noterVerification((int) $t['id'], self::a('2026-12-08 11:00:00'));
        $t = $this->ligne((int) $t['id']);
        self::assertFalse(RattrapagePayrexx::aDemander($t, self::a('2026-12-08 11:09:00')));
        self::assertTrue(RattrapagePayrexx::aDemander($t, self::a('2026-12-08 11:10:00')));
        $this->depot->confirmerPremier((int) $t['id'], 70225, self::a('2026-12-08 11:40:00'));
        self::assertFalse(RattrapagePayrexx::aDemander($this->ligne((int) $t['id']), self::a('2026-12-08 12:00:00')));
    }
}
