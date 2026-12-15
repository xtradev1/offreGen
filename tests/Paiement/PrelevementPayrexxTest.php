<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\AlertesPayrexx;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\PrelevementPayrexx;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Les prélèvements lancés par Dicta sur le moyen enregistré chez Payrexx (registre D-0399) : enregistrement au premier
 * paiement, une seule demande par échéance, issue par le webhook, changement de moyen, relecture d'un webhook perdu.
 */
final class PrelevementPayrexxTest extends TestCase
{
    private Jeu $jeu;
    private DepotPayrexx $depot;
    private TraitementPayrexx $traitement;
    /** @var array<string, mixed> */
    private array $abonnement;
    /** @var list<array{verbe: string, url: string, corps: string}> */
    private array $appels = [];
    /** @var list<MockResponse> les réponses de Payrexx, dans l'ordre */
    private array $reponses = [];
    /** @var list<array{string, string}> */
    private array $alertes = [];
    /** @var list<string> */
    private array $avis = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->depot = new DepotPayrexx($this->jeu->base);
        $this->traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        }, null, null, function (string $sorte): void {
            $this->avis[] = $sorte;
        });
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:00:00'));
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function reference(): string
    {
        return 'test-' . $this->abonnement['numero'];
    }

    /** @return array<string, mixed> */
    private function ligne(): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . (int) $this->abonnement['id']);
    }

    /** @param array<string, mixed> $champs */
    private function webhook(int $id, string $statut, array $champs = [], ?string $quand = null): string
    {
        return $this->traitement->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => 3900, 'referenceId' => $this->reference(),
            'invoice' => ['referenceId' => $this->reference(), 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => '4242']] + $champs],
            self::a($quand ?? '2026-12-07 09:05:00'));
    }

    private function prelevement(): PrelevementPayrexx
    {
        $http = new MockHttpClient(function (string $verbe, string $url, array $options): MockResponse {
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'corps' => (string) ($options['body'] ?? '')];
            return array_shift($this->reponses) ?? new MockResponse('{"status":"error","message":"plus de réponse prévue"}', ['http_code' => 500]);
        });
        $alertes = new AlertesPayrexx($this->depot, function (string $sorte, string $texte): void {
            $this->alertes[] = [$sorte, $texte];
        }, new NullLogger());
        return new PrelevementPayrexx($this->depot, new Payrexx($http, 'xtradev', 'cle'), $this->traitement, $alertes, 'test');
    }

    /** Premier paiement : l'enregistrement arrive, puis le prélèvement qu'il porte. */
    private function ouvrir(): void
    {
        self::assertSame('enregistre', $this->webhook(800, 'authorized'));
        self::assertSame('ouvert', $this->webhook(801, 'confirmed', ['preAuthorizationId' => 800]));
    }

    public function testLePremierPaiementNoteLeMoyenEnregistre(): void
    {
        $this->ouvrir();
        $ligne = $this->ligne();
        self::assertSame(800, (int) $ligne['payrexx_jeton']);
        self::assertSame('visa', $ligne['jeton_marque']);
        self::assertSame('4242', $ligne['jeton_fin_carte']);
        self::assertSame('2027-01-07', $ligne['fin']);
        self::assertNull($ligne['payrexx_abonnement_id']);
    }

    public function testSansSonWebhookLEnregistrementSeLitDansLePrelevement(): void
    {
        self::assertSame('ouvert', $this->webhook(801, 'confirmed', ['preAuthorizationId' => 800]));
        self::assertSame(800, (int) $this->ligne()['payrexx_jeton']);
    }

    public function testRienAPreleverAvantLEcheance(): void
    {
        $this->ouvrir();
        $bilan = $this->prelevement()->preleverTout(self::a('2027-01-05 23:30:00'));
        self::assertSame(0, $bilan['demandes']);
        self::assertSame([], $this->appels);
    }

    public function testUneEcheanceNeSePreleveQuUneFois(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"success","data":[{"id":900,"status":"waiting"}]}');
        $prelevement = $this->prelevement();
        // 2027-01-07 00:30 à Zurich : le jour de l'échéance.
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:30:00'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 05:00:00'))['demandes']);
        // Le second passage relit la transaction restée sans webhook (GET), il ne prélève pas une seconde fois.
        self::assertSame(['POST', 'GET'], array_column($this->appels, 'verbe'));
        self::assertSame('https://api.payrexx.com/v1.19/Transaction/800/?instance=xtradev', $this->appels[0]['url']);
        parse_str($this->appels[0]['corps'], $champs);
        self::assertSame('3900', $champs['amount']);
        self::assertSame($this->reference(), $champs['referenceId']);
        $p = BaseDeTest::ligne('SELECT * FROM prelevement WHERE abonnement_id = ' . (int) $this->abonnement['id']);
        self::assertSame('2027-01-07', $p['echeance']);
        self::assertSame(900, (int) $p['transaction_id']);
        self::assertSame('waiting', $p['statut']);
    }

    public function testLeWebhookDuPrelevementRenouvelleEtFacture(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"success","data":[{"id":900,"status":"waiting"}]}');
        $this->prelevement()->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame('renouvele', $this->webhook(900, 'confirmed', ['preAuthorizationId' => 800], '2027-01-06 23:31:00'));
        $ligne = $this->ligne();
        self::assertSame('2027-01-07', $ligne['debut']);
        self::assertSame('2027-02-07', $ligne['fin']);
        self::assertSame('confirmed', BaseDeTest::ligne('SELECT statut FROM prelevement WHERE transaction_id = 900')['statut']);
        self::assertSame(2, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM paiement_abonnement WHERE abonnement_id = ' . (int) $this->abonnement['id'])['n']);
        self::assertSame(['ouvert', 'renouvele'], $this->avis);
    }

    public function testUnPrelevementRefuseFermeLaDictee(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"success","data":[{"id":900,"status":"declined"}]}');
        $this->prelevement()->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame('refuse', $this->webhook(900, 'declined', [], '2027-01-06 23:31:00'));
        self::assertNotNull($this->ligne()['refuse_le']);
        self::assertSame(['ouvert', 'refuse'], $this->avis);
        // Refusé : la tâche suivante ne prélève plus rien, le client paie lui-même (« Payer »).
        self::assertSame(0, $this->prelevement()->preleverTout(self::a('2027-01-08 05:00:00'))['demandes']);
    }

    public function testUneErreurDAppelNeRelanceRienEtAlerte(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"error","message":"panne"}', ['http_code' => 502]);
        $prelevement = $this->prelevement();
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:30:00'))['erreurs']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 05:00:00'))['demandes']);
        self::assertCount(1, $this->appels);
        self::assertSame('api', $this->alertes[0][0]);
        self::assertStringContainsString('à vérifier chez Payrexx', $this->alertes[0][1]);
    }

    public function testUnArretOuUnAbonnementTenuParPayrexxNeSePreleventPas(): void
    {
        $this->ouvrir();
        $this->depot->noterStatut((int) $this->abonnement['id'], 'cancelled', self::a('2026-12-20 10:00:00'));
        self::assertSame(0, $this->prelevement()->preleverTout(self::a('2027-01-07 05:00:00'))['demandes']);
        self::assertSame([], $this->appels);
    }

    public function testChangerDeMoyenRemplaceLEnregistrement(): void
    {
        $this->ouvrir();
        self::assertSame('enregistre', $this->traitement->traiter(['transaction' => ['id' => 950, 'status' => 'authorized', 'amount' => 0, 'referenceId' => $this->reference(),
            'payment' => ['brand' => 'twint']]], self::a('2026-12-20 10:00:00')));
        $ligne = $this->ligne();
        self::assertSame(950, (int) $ligne['payrexx_jeton']);
        // D-0405 : un nouveau moyen sur un abonnement payé écrit au client ; l'enregistrement du premier paiement, non.
        self::assertSame(['ouvert', 'moyen'], $this->avis);
        self::assertSame('twint', $ligne['jeton_marque']);
        self::assertNull($ligne['jeton_fin_carte']);
        self::assertSame('2027-01-07', $ligne['fin']);
    }

    public function testUnWebhookPerduSeRattrapeEnRelisantLaTransaction(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"success","data":[{"id":900,"status":"waiting"}]}');
        $prelevement = $this->prelevement();
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $this->reponses[] = new MockResponse(json_encode(['status' => 'success', 'data' => [['id' => 900, 'status' => 'confirmed', 'amount' => 3900,
            'referenceId' => $this->reference(), 'preAuthorizationId' => 800, 'invoice' => ['currency' => 'CHF']]]], JSON_THROW_ON_ERROR));
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 00:30:00'))['relus']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame('GET', $this->appels[1]['verbe']);
    }

    public function testSurLeSiteDeTestLaPeriodeSuitLIntervalleDEssai(): void
    {
        $depot = new DepotPayrexx($this->jeu->base, 'P1D');
        self::assertTrue($depot->confirmerPremier((int) $this->abonnement['id'], null, self::a('2026-12-07 09:05:00')));
        self::assertSame('2026-12-08', $this->ligne()['fin']);
        $depot->renouveler((int) $this->abonnement['id'], self::a('2026-12-08 00:30:00'));
        self::assertSame('2026-12-08', $this->ligne()['debut']);
        self::assertSame('2026-12-09', $this->ligne()['fin']);
    }

    public function testLeRemboursementVaSurLaTransaction(): void
    {
        $http = new MockHttpClient(function (string $verbe, string $url): MockResponse {
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'corps' => ''];
            return new MockResponse('{"status":"success","data":[{"id":990,"status":"refunded"}]}');
        });
        (new Payrexx($http, 'xtradev', 'cle'))->rembourser(801);
        self::assertSame('POST', $this->appels[0]['verbe']);
        self::assertSame('https://api.payrexx.com/v1.19/Transaction/801/refund/?instance=xtradev', $this->appels[0]['url']);
    }

    public function testUnePageQuiEnregistreLeMoyen(): void
    {
        $corps = '';
        $http = new MockHttpClient(function (string $verbe, string $url, array $options) use (&$corps): MockResponse {
            $corps = (string) $options['body'];
            return new MockResponse('{"status":"success","data":[{"id":1,"link":"https://xtradev.payrexx.com/?payment=a"}]}');
        });
        $payrexx = new Payrexx($http, 'xtradev', 'cle');
        $payrexx->creerPage(3900, 'test-X', 'Abonnement', 'https://t.exemple/', null, [], null, true);
        parse_str($corps, $champs);
        self::assertSame('1', $champs['preAuthorization']);
        self::assertSame('1', $champs['chargeOnAuthorization']);
        self::assertArrayNotHasKey('subscriptionState', $champs);
        $payrexx->creerPage(0, 'test-X', 'Moyen', 'https://t.exemple/', null, [], null, true);
        parse_str($corps, $champs);
        self::assertSame('0', $champs['amount']);
        self::assertSame('1', $champs['preAuthorization']);
        self::assertArrayNotHasKey('chargeOnAuthorization', $champs);
    }
}
