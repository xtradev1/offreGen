<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\AlertesPayrexx;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Paiement\VerificationPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Les alertes à Xavier et le filet des 24 heures (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 8 ; SPEC B4, F ;
 * registre D-0043).
 */
final class AlertesEtFiletPayrexxTest extends TestCase
{
    private Jeu $jeu;
    /** @var list<array{string, string, int}> */
    private array $courriels = [];
    private AlertesPayrexx $alertes;
    private DepotPayrexx $depot;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->depot = new DepotPayrexx($this->jeu->base);
        $this->alertes = new AlertesPayrexx($this->depot, function (string $sorte, string $texte, int $cas): void {
            $this->courriels[] = [$sorte, $texte, $cas];
        }, new NullLogger());
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /** @return array<string, mixed> un Solo payé le 7 décembre, prélèvement suivant attendu le 7 janvier */
    private function abonnement(): array
    {
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:00:00'));
        $this->depot->confirmerPremier((int) $ligne['id'], 77, self::a('2026-12-07 09:00:00'));
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . (int) $ligne['id']);
    }

    private function verification(?MockResponse $reponse): VerificationPayrexx
    {
        $payrexx = $reponse === null ? null : new Payrexx(new MockHttpClient($reponse), 'dicta-test', 'cle');
        return new VerificationPayrexx($this->depot, $payrexx, $this->alertes);
    }

    /** SPEC F : une panne ne remplit pas la boîte ; le courriel suivant compte les cas restés sans courriel. */
    public function testUnCourrielParSorteEtParHeure(): void
    {
        $this->alertes->signaler('api', 'un', self::a('2027-01-08 10:00:00'));
        $this->alertes->signaler('api', 'deux', self::a('2027-01-08 10:20:00'));
        $this->alertes->signaler('api', 'trois', self::a('2027-01-08 10:40:00'));
        $this->alertes->signaler('webhook', 'autre sorte', self::a('2027-01-08 10:41:00'));
        self::assertSame([['api', 1], ['webhook', 1]], array_map(static fn (array $c): array => [$c[0], $c[2]], $this->courriels));
        $this->alertes->signaler('api', 'quatre', self::a('2027-01-08 11:00:00'));
        self::assertSame(['api', 3], [$this->courriels[2][0], $this->courriels[2][2]], 'deux cas restés sans courriel, plus celui-ci');
        self::assertStringContainsString('Dernier cas : quatre', $this->courriels[2][1]);
    }

    /** B4 : Payrexx dit l'abonnement en retard ; le refus s'applique. */
    public function testPayrexxDitEnRetard(): void
    {
        $a = $this->abonnement();
        $this->verification(new MockResponse('{"status":"success","data":[{"id":77,"status":"overdue"}]}'))->verifier($a, self::a('2027-01-08 10:00:00'));
        $l = BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . (int) $a['id']);
        self::assertSame(['overdue', '2027-01-08 10:00:00', '2027-01-08 10:00:00'], [$l['payrexx_statut'], $l['refuse_le'], $l['verifie_le']]);
        self::assertSame([], $this->courriels);
    }

    /** B4 : le webhook du prélèvement s'était perdu ; Payrexx dit payé plus loin, la période s'ouvre. */
    public function testUnPrelevementPerduSeRetrouve(): void
    {
        $a = $this->abonnement();
        $this->verification(new MockResponse('{"status":"success","data":[{"id":77,"status":"active","valid_until":"2027-02-07"}]}'))->verifier($a, self::a('2027-01-08 10:00:00'));
        self::assertSame('2027-02-07', BaseDeTest::ligne('SELECT fin FROM abonnement WHERE id = ' . (int) $a['id'])['fin'], 'part de l\'échéance (D-0067)');
    }

    /** B4, D-0043 : rien de clair chez Payrexx, ou pas de réponse : personne n'est bloqué, Xavier est alerté. */
    public function testSansNouvelleXavierEstAlerte(): void
    {
        $a = $this->abonnement();
        $this->verification(new MockResponse('{"status":"success","data":[{"id":77,"status":"active"}]}'))->verifier($a, self::a('2027-01-08 10:00:00'));
        $this->verification(new MockResponse('{"status":"error"}', ['http_code' => 503]))->verifier($a, self::a('2027-01-08 11:30:00'));
        self::assertSame(['silence', 'api'], array_column($this->courriels, 0));
        self::assertNull(BaseDeTest::ligne('SELECT refuse_le FROM abonnement WHERE id = ' . (int) $a['id'])['refuse_le']);
    }

    /** SPEC F : le traitement des webhooks alerte sur un abandon par Payrexx et sur une référence inconnue. */
    public function testLeTraitementAlerte(): void
    {
        $this->abonnement();
        $alertes = [];
        $traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        }, static function (string $sorte, string $detail) use (&$alertes): void {
            $alertes[] = $sorte;
        });
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'failed']], self::a('2027-01-09 04:00:00'));
        $traitement->traiter(['transaction' => ['id' => 5, 'status' => 'confirmed', 'invoice' => ['referenceId' => 'test-DICTA-2026-9999']]], self::a('2027-01-09 04:00:00'));
        self::assertSame(['failed', 'inconnu'], $alertes);
    }
}
