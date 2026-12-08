<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * La souscription par Payrexx (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 5 ; SPEC A1 à A4, E1, E2). Payrexx est
 * simulé par un MockHttpClient : rien ne sort.
 */
final class AbonnementPayrexxTest extends TestCase
{
    private const PAYREXX = ['PAYREXX_INSTANCE' => 'dicta-test', 'PAYREXX_CLE' => 'cle-api', 'PAYREXX_MODE' => 'test', 'PAYREXX_PREFIXE' => 'test',
        'PAYREXX_RETOUR_URL' => 'https://easy-offres.xtradev.ch/'];

    private Jeu $jeu;
    /** @var list<array{verbe: string, url: string, champs: array<mixed>}> */
    private array $appels = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
    }

    /** @param array<string, string> $env */
    private function connecte(array $env, ?MockResponse $reponse = null): Navigateur
    {
        $c = Monde::conteneur(new MockClock('2026-12-07 09:00:00', 'UTC'), $env);
        $reponse ??= new MockResponse('{"status":"success","data":[{"id":42,"link":"https://dicta-test.payrexx.com/?payment=abc"}]}');
        $client = new MockHttpClient(function (string $verbe, string $url, array $options) use ($reponse): MockResponse {
            parse_str((string) ($options['body'] ?? ''), $champs);
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'champs' => $champs];
            return $reponse;
        });
        // Le conteneur garde ses services : le client HTTP de Payrexx est remplacé avant le premier appel.
        $services = new \ReflectionProperty(Conteneur::class, 'services');
        $services->setValue($c, [HttpClientInterface::class => $client] + $services->getValue($c));
        $n = new Navigateur($c);
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** @return array<string, mixed> */
    private function abonnement(): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    public function testSAbonnerMeneALaPageDePayrexx(): void
    {
        $n = $this->connecte(self::PAYREXX);
        $n->get('/abonnement/nouveau');
        $r = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('https://dicta-test.payrexx.com/?payment=abc', $r->headers->get('Location'));
        $a = $this->abonnement();
        self::assertSame(['payrexx', 'attente', 42], [$a['moyen'], $a['statut'], (int) $a['payrexx_page_id']]);
        self::assertCount(1, $this->appels);
        $champs = $this->appels[0]['champs'];
        self::assertSame('POST', $this->appels[0]['verbe']);
        self::assertStringStartsWith('https://api.payrexx.com/v1.19/Gateway/', $this->appels[0]['url']);
        self::assertSame(['4400', 'CHF', 'test-' . $a['numero'], 'P1M', 'P1M', 'P0D'],
            [$champs['amount'], $champs['currency'], $champs['referenceId'], $champs['subscriptionInterval'], $champs['subscriptionPeriod'], $champs['subscriptionCancellationInterval']]);
        // Revue sécurité du 8 décembre, 6 : un jeton propre à la tentative dans chaque adresse de retour.
        self::assertMatchesRegularExpression('#^https://easy-offres\.xtradev\.ch/abonnement/retour\?t=[0-9a-f]{24}&payrexx=paye$#', $champs['successRedirectUrl']);
        // A4 : l'abonnement attend le webhook (le compte dicte encore ses offres gratuites restantes, pas plus).
        self::assertSame('attente', $n->c->droitDeDicter()->pour($this->jeu->a)['abonnement']['etat'] ?? null);
    }

    public function testALAnneeEtEnModeTestChaqueJour(): void
    {
        $n = $this->connecte(self::PAYREXX + ['PAYREXX_INTERVALLE_TEST' => 'P1D']);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'an']);
        self::assertSame(['46800', 'P1D'], [$this->appels[0]['champs']['amount'], $this->appels[0]['champs']['subscriptionInterval']]);
    }

    /** E1 : l'intervalle d'un jour ne vaut qu'en mode test. */
    public function testEnLiveLIntervalleDeTestEstIgnore(): void
    {
        $n = $this->connecte(['PAYREXX_MODE' => 'live', 'PAYREXX_INTERVALLE_TEST' => 'P1D'] + self::PAYREXX);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame('P1M', $this->appels[0]['champs']['subscriptionInterval']);
    }

    public function testPayrexxInjoignableLaTentativeSAnnule(): void
    {
        $n = $this->connecte(self::PAYREXX, new MockResponse('{"status":"error","message":"Indisponible"}', ['http_code' => 500]));
        $n->get('/abonnement/nouveau');
        $r = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame(503, $r->getStatusCode());
        self::assertStringContainsString('Le paiement est indisponible pour le moment.', str_replace("\u{00A0}", ' ', (string) $r->getContent()));
        self::assertSame('annule', $this->abonnement()['statut']);
    }

    /** Abandon chez Payrexx : la tentative s'annule, l'artisan réessaie aussitôt. */
    public function testUnAbandonPermetDeReessayer(): void
    {
        $n = $this->connecte(self::PAYREXX);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        // Sans le jeton (lien venu d'ailleurs) : rien n'est annulé.
        $n->get('/abonnement/retour?payrexx=abandon');
        self::assertSame('attente', $this->abonnement()['statut']);
        $r = $n->get(substr((string) $this->appels[0]['champs']['cancelRedirectUrl'], strlen('https://easy-offres.xtradev.ch')));
        self::assertSame(['303', '/'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame('annule', $this->abonnement()['statut']);
        $n->get('/abonnement/nouveau');
        self::assertSame('https://dicta-test.payrexx.com/?payment=abc', $n->post('/abonnement', ['rythme' => 'mois'])->headers->get('Location'));
        self::assertSame('attente', $this->abonnement()['statut']);
    }

    /** A1 : sans PAYREXX_*, le régime d'avant (QR-facture ou appel) ; Payrexx n'est jamais appelé. */
    public function testSansReglagesPayrexxRienNeChange(): void
    {
        $n = $this->connecte(['PAYREXX_MODE' => '']);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame([], $this->appels);
        self::assertSame(0, BaseDeTest::compter('abonnement', "moyen = 'payrexx'"));
    }
}
