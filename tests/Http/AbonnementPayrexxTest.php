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

    /**
     * @param array<string, string> $env
     * @param MockResponse|list<MockResponse>|null $reponse une réponse pour tous les appels, ou une par appel, dans l'ordre
     */
    private function connecte(array $env, MockResponse|array|null $reponse = null): Navigateur
    {
        $c = Monde::conteneur(new MockClock('2026-12-07 09:00:00', 'UTC'), $env);
        $reponse ??= new MockResponse('{"status":"success","data":[{"id":42,"link":"https://dicta-test.payrexx.com/?payment=abc"}]}');
        $client = new MockHttpClient(function (string $verbe, string $url, array $options) use (&$reponse): MockResponse {
            parse_str((string) ($options['body'] ?? ''), $champs);
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'champs' => $champs];
            return is_array($reponse) ? (array_shift($reponse) ?? throw new \LogicException("Appel à Payrexx de trop\u{00A0}: $verbe $url")) : $reponse;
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
        self::assertSame(['3900', 'CHF', 'test-' . $a['numero'], 'P1M', 'P1M', 'P0D'],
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
        self::assertSame(['42000', 'P1D'], [$this->appels[0]['champs']['amount'], $this->appels[0]['champs']['subscriptionInterval']]);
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
    private const PAGE = '{"status":"success","data":[{"id":42,"link":"https://dicta-test.payrexx.com/?payment=abc"}]}';

    /** La page 42 vue chez Payrexx, avec ses transactions (forme relevée le 8 décembre, Gateway 39715069). */
    private function gateway(string $statut): MockResponse
    {
        $transactions = $statut === '' ? [] : [['id' => 44808043, 'amount' => 3900, 'status' => $statut,
            'referenceId' => 'test-' . $this->abonnement()['numero'], 'subscription' => ['id' => 70225, 'status' => 'active']]];
        return new MockResponse((string) json_encode(['status' => 'success', 'data' => [['id' => 42, 'amount' => 3900,
            'invoices' => [['currency' => 'CHF', 'paymentRequestId' => 42, 'transactions' => $transactions]]]]]));
    }

    /** @return list<string> */
    private function verbes(): array
    {
        return array_map(static fn (array $a): string => $a['verbe'] . ' ' . explode('?', substr($a['url'], strlen('https://api.payrexx.com/v1.19/')))[0], $this->appels);
    }

    /**
     * Essai B1 du 8 décembre : payé chez Payrexx, webhook perdu, l'artisan revient payer. Payrexx dit la page payée :
     * l'abonnement s'ouvre, aucune seconde page de paiement.
     */
    public function testUneTentativePayeeSansWebhookNeSePaiePasDeuxFois(): void
    {
        $n = $this->connecte(self::PAYREXX, [new MockResponse(self::PAGE)]);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $premiere = $this->abonnement();
        $r = $this->avecReponses($n, [$this->gateway('confirmed')], fn (): \Symfony\Component\HttpFoundation\Response => $this->revenirPayer($n));
        self::assertSame(['303', '/'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame(['POST Gateway/', 'GET Gateway/42/'], $this->verbes());
        $a = $this->abonnement();
        self::assertSame([$premiere['id'], 'paye', 70225], [$a['id'], $a['statut'], (int) $a['payrexx_abonnement_id']]);
        self::assertSame('actif', $n->c->droitDeDicter()->pour($this->jeu->a)['abonnement']['etat'] ?? null);
    }

    /** Pas payée : l'ancienne page est retirée chez Payrexx, la nouvelle tentative part. */
    public function testUneTentativeNonPayeeEstRetireeAvantLaSuivante(): void
    {
        $n = $this->connecte(self::PAYREXX, [new MockResponse(self::PAGE)]);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $premiere = $this->abonnement();
        $suite = [$this->gateway(''), new MockResponse('{"status":"success","data":[]}'),
            new MockResponse('{"status":"success","data":[{"id":43,"link":"https://dicta-test.payrexx.com/?payment=def"}]}')];
        $r = $this->avecReponses($n, $suite, fn (): \Symfony\Component\HttpFoundation\Response => $this->revenirPayer($n));
        self::assertSame('https://dicta-test.payrexx.com/?payment=def', $r->headers->get('Location'));
        self::assertSame(['POST Gateway/', 'GET Gateway/42/', 'DELETE Gateway/42/', 'POST Gateway/'], $this->verbes());
        self::assertSame('annule', BaseDeTest::ligne('SELECT statut FROM abonnement WHERE id = ' . (int) $premiere['id'])['statut']);
        self::assertSame(['attente', 43], [$this->abonnement()['statut'], (int) $this->abonnement()['payrexx_page_id']]);
    }

    /** Payrexx ne répond pas sur la tentative précédente : dans le doute, aucune seconde page de paiement. */
    public function testPayrexxMuetAucunSecondPaiement(): void
    {
        $n = $this->connecte(self::PAYREXX, [new MockResponse(self::PAGE)]);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $r = $this->avecReponses($n, [new MockResponse('{"status":"error"}', ['http_code' => 503])], fn (): \Symfony\Component\HttpFoundation\Response => $this->revenirPayer($n));
        self::assertSame(409, $r->getStatusCode());
        self::assertStringContainsString('en cours de vérification', (string) $r->getContent());
        self::assertSame(1, BaseDeTest::compter('abonnement', "moyen = 'payrexx'"));
    }

    /** « Mes offres », 5 minutes après la demande : Payrexx dit la page payée, l'abonnement s'ouvre sans webhook. */
    public function testMesOffresRattrapeUnPaiementPerdu(): void
    {
        $n = $this->connecte(self::PAYREXX, [new MockResponse(self::PAGE)]);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET demande_le = '2026-12-07 08:55:00' WHERE id = " . (int) $this->abonnement()['id']);
        $r = $this->avecReponses($n, [$this->gateway('confirmed')], fn (): \Symfony\Component\HttpFoundation\Response => $n->get('/'));
        self::assertSame(200, $r->getStatusCode());
        self::assertSame('paye', $this->abonnement()['statut']);
        self::assertSame(['POST Gateway/', 'GET Gateway/42/'], $this->verbes());
    }

    /** 40 minutes plus tard, la tentative passe pour abandonnée : l'artisan rouvre la fenêtre et paie (« Continuer avec Solo »). */
    private function revenirPayer(Navigateur $n): \Symfony\Component\HttpFoundation\Response
    {
        BaseDeTest::pdo()->exec("UPDATE abonnement SET demande_le = '2026-12-07 08:20:00' WHERE id = " . (int) $this->abonnement()['id']);
        $n->get('/abonnement/nouveau');
        return $n->post('/abonnement', ['rythme' => 'mois']);
    }

    /**
     * Les réponses de Payrexx pour la suite : le client HTTP du conteneur lit la liste passée à connecte() par référence ;
     * ici, une nouvelle liste remplace la vide.
     *
     * @param list<MockResponse> $reponses
     * @param \Closure(): \Symfony\Component\HttpFoundation\Response $faire
     */
    private function avecReponses(Navigateur $n, array $reponses, \Closure $faire): \Symfony\Component\HttpFoundation\Response
    {
        $services = new \ReflectionProperty(Conteneur::class, 'services');
        $client = new MockHttpClient(function (string $verbe, string $url, array $options) use (&$reponses): MockResponse {
            parse_str((string) ($options['body'] ?? ''), $champs);
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'champs' => $champs];
            return array_shift($reponses) ?? throw new \LogicException("Appel à Payrexx de trop\u{00A0}: $verbe $url");
        });
        $tous = $services->getValue($n->c);
        // Payrexx et ce qui le tient gardent l'ancien client : ils sont recréés avec le nouveau.
        foreach ([HttpClientInterface::class, \OffreGen\Paiement\Payrexx::class, \OffreGen\Paiement\RattrapagePayrexx::class, \OffreGen\Paiement\VerificationPayrexx::class] as $cle) {
            unset($tous[$cle]);
        }
        $services->setValue($n->c, [HttpClientInterface::class => $client] + $tous);
        $r = $faire();
        self::assertSame([], $reponses, 'toutes les réponses prévues ont servi');
        return $r;
    }

    public function testSansReglagesPayrexxRienNeChange(): void
    {
        $n = $this->connecte(['PAYREXX_MODE' => '']);
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame([], $this->appels);
        self::assertSame(0, BaseDeTest::compter('abonnement', "moyen = 'payrexx'"));
    }
}
