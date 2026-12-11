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
 * « Payer » après un prélèvement refusé (registre D-0270, prototype validé le 11 décembre 2026) : une nouvelle page de
 * paiement, donc un nouvel abonnement chez Payrexx, avec le moyen de paiement que l'artisan choisit ; l'ancien abonnement
 * est résilié dès que ce paiement est confirmé. Payrexx est simulé par un MockHttpClient : rien ne sort.
 */
final class AbonnementReprisePayrexxTest extends TestCase
{
    private const PAYREXX = ['PAYREXX_INSTANCE' => 'dicta-test', 'PAYREXX_CLE' => 'cle-api', 'PAYREXX_MODE' => 'test', 'PAYREXX_PREFIXE' => 'test',
        'PAYREXX_RETOUR_URL' => 'https://easy-offres.xtradev.ch/'];

    private Jeu $jeu;
    private MockClock $horloge;
    /** @var list<array{verbe: string, chemin: string, champs: array<mixed>}> */
    private array $appels = [];
    private int $pages = 0;
    private bool $panneResiliation = false;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-07 09:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Payrexx répond selon l'appel : une page par POST Gateway, la résiliation d'un abonnement, en panne sur demande. */
    private function connecte(): Navigateur
    {
        $c = Monde::conteneur($this->horloge, self::PAYREXX);
        $client = new MockHttpClient(function (string $verbe, string $url, array $options): MockResponse {
            parse_str((string) ($options['body'] ?? ''), $champs);
            $chemin = explode('?', substr($url, strlen('https://api.payrexx.com/v1.19/')))[0];
            $this->appels[] = ['verbe' => $verbe, 'chemin' => $chemin, 'champs' => $champs];
            if ($verbe === 'POST' && $chemin === 'Gateway/') {
                $this->pages++;
                return new MockResponse((string) json_encode(['status' => 'success',
                    'data' => [['id' => 40 + $this->pages, 'link' => 'https://dicta-test.payrexx.com/?payment=p' . $this->pages]]]));
            }
            if ($verbe === 'DELETE' && str_starts_with($chemin, 'Subscription/')) {
                return $this->panneResiliation
                    ? new MockResponse('{"status":"error","message":"Indisponible"}', ['http_code' => 500])
                    : new MockResponse('{"status":"success","data":[{"status":"cancelled"}]}');
            }
            throw new \LogicException("Appel à Payrexx imprévu\u{00A0}: $verbe $chemin");
        });
        $services = new \ReflectionProperty(Conteneur::class, 'services');
        $services->setValue($c, [HttpClientInterface::class => $client] + $services->getValue($c));
        $n = new Navigateur($c);
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** @return array<string, mixed> */
    private function ligne(int $id): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . $id);
    }

    /** @return array<string, mixed> */
    private function dernier(): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    /** @return list<string> */
    private function verbes(): array
    {
        return array_map(static fn (array $a): string => $a['verbe'] . ' ' . $a['chemin'], $this->appels);
    }

    /** @return array<mixed> le webhook d'un paiement confirmé sur cet abonnement de Dicta */
    private static function confirme(int $transaction, string $numero, int $abonnementPayrexx): array
    {
        return ['transaction' => ['id' => $transaction, 'status' => 'confirmed', 'amount' => 3900,
            'invoice' => ['referenceId' => 'test-' . $numero, 'currency' => 'CHF'], 'subscription' => ['id' => $abonnementPayrexx]]];
    }

    /**
     * Abonné le 7 décembre (abonnement 77 chez Payrexx) ; le prélèvement du 7 janvier est refusé ; nous sommes le 8 janvier.
     *
     * @return int l'identifiant de l'abonnement refusé
     */
    private function refuse(Navigateur $n, bool $refus = true): int
    {
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $a = $this->dernier();
        $traitement = $n->c->traitementPayrexx();
        self::assertSame('ouvert', $traitement->traiter(self::confirme(1001, (string) $a['numero'], 77), self::a('2026-12-07 09:02:00')));
        if ($refus) {
            self::assertSame('refuse', $traitement->traiter(['transaction' => ['id' => 1002, 'status' => 'declined', 'amount' => 3900, 'subscription' => ['id' => 77]]],
                self::a('2027-01-07 03:10:00')));
            $this->horloge->modify('2027-01-08 10:00:00');
        }
        $n->c->droitDeDicter()->oublier();
        $this->appels = [];
        return (int) $a['id'];
    }

    public function testPayerOuvreUnePageEtLePaiementRemplaceLAncienAbonnement(): void
    {
        $n = $this->connecte();
        $ancien = $this->refuse($n);

        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('action="/abonnement/payer"', $page);
        self::assertStringContainsString('Payer · CHF 39', $page);
        self::assertStringContainsString('Carte ou TWINT, celui de votre choix.', $page);
        self::assertStringNotContainsString('Changer de carte', $page);

        $r = $n->post('/abonnement/payer', []);
        self::assertSame(['303', 'https://dicta-test.payrexx.com/?payment=p2'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        $nouveau = $this->dernier();
        self::assertNotSame($ancien, (int) $nouveau['id']);
        self::assertSame(['payrexx', 'attente', 'mois', 3900], [$nouveau['moyen'], $nouveau['statut'], $nouveau['rythme'], (int) $nouveau['montant_centimes']]);
        self::assertSame(['POST Gateway/'], $this->verbes());
        self::assertSame(['3900', 'test-' . $nouveau['numero'], 'P1M'],
            [$this->appels[0]['champs']['amount'], $this->appels[0]['champs']['referenceId'], $this->appels[0]['champs']['subscriptionInterval']]);
        self::assertSame('paye', $this->ligne($ancien)['statut'], "l'abonnement refusé ne bouge pas avant le paiement");
        $attente = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([false, 'attente'], [$attente['ouvert'], $attente['motif']], 'tentative en cours sur un refus : toujours bloqué');
        self::assertNotNull($this->ligne($ancien)['refuse_le']);

        // Le paiement confirmé ouvre le nouvel abonnement et résilie l'ancien chez Payrexx, qui le retenterait sinon.
        self::assertSame('ouvert', $n->c->traitementPayrexx()->traiter(self::confirme(2001, (string) $nouveau['numero'], 88), self::a('2027-01-08 10:02:00')));
        self::assertSame(['POST Gateway/', 'DELETE Subscription/77/'], $this->verbes());
        $a = $this->ligne($ancien);
        self::assertSame(['cancelled', null], [$a['payrexx_statut'], $a['refuse_le']]);
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertTrue($droit['ouvert']);
        self::assertSame([(int) $nouveau['id'], 'actif'], [(int) ($droit['abonnement']['id'] ?? 0), $droit['abonnement']['etat'] ?? null]);

        // La résiliation de l'ancien, annoncée ensuite par Payrexx, ne change plus rien.
        self::assertSame('statut', $n->c->traitementPayrexx()->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2027-01-08 10:03:00')));
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        $apres = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringNotContainsString('action="/abonnement/payer"', $apres);
        self::assertStringContainsString('Prochain paiement', $apres);
    }

    /** Page de paiement quittée : la tentative s'annule, l'écran redit « Paiement refusé » et propose de payer. */
    public function testUnAbandonRameneAuRefus(): void
    {
        $n = $this->connecte();
        $ancien = $this->refuse($n);
        $n->get('/abonnement');
        $n->post('/abonnement/payer', []);
        $tentative = (int) $this->dernier()['id'];
        $n->get(substr((string) $this->appels[0]['champs']['cancelRedirectUrl'], strlen('https://easy-offres.xtradev.ch')));
        self::assertSame('annule', $this->ligne($tentative)['statut']);
        $n->c->droitDeDicter()->oublier();
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([false, 'refuse', $ancien], [$droit['ouvert'], $droit['motif'], (int) ($droit['abonnement']['id'] ?? 0)], 'refusé : bloqué, offres gratuites comprises');
        self::assertStringContainsString('action="/abonnement/payer"', (string) $n->get('/abonnement')->getContent());
    }

    /** Onglet de paiement fermé sans retour : 40 minutes plus tard, la tentative ne masque pas le refus ; payée tard, elle ouvre encore. */
    public function testUneTentativePerimeeNeMasquePasLeRefus(): void
    {
        $n = $this->connecte();
        $ancien = $this->refuse($n);
        $n->get('/abonnement');
        $n->post('/abonnement/payer', []);
        $tentative = $this->dernier();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET demande_le = '2027-01-08 09:20:00' WHERE id = " . (int) $tentative['id']);
        $n->c->droitDeDicter()->oublier();
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([false, 'refuse', $ancien], [$droit['ouvert'], $droit['motif'], (int) ($droit['abonnement']['id'] ?? 0)], 'refusé : bloqué, offres gratuites comprises');
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Paiement du 7 janvier refusé', $page);
        self::assertStringContainsString('action="/abonnement/payer"', $page);

        self::assertSame('ouvert', $n->c->traitementPayrexx()->traiter(self::confirme(2001, (string) $tentative['numero'], 88), self::a('2027-01-08 10:05:00')));
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        self::assertSame('cancelled', $this->ligne($ancien)['payrexx_statut']);
    }

    /**
     * Registre D-0270 : pendant 30 jours après le refus, « Payer » garde le prix de l'abonné (son prix de lancement lui
     * reste acquis), ou le prix du jour s'il est plus bas ; ensuite, le prix du jour. Le bouton dit ce que la page demande.
     */
    public function testPayerGardeLePrixDeLAbonneTrenteJours(): void
    {
        $n = $this->connecte();
        $ancien = $this->refuse($n);
        $duJour = (int) $this->ligne($ancien)['montant_centimes'];

        // Un prix de lancement plus bas que le prix du jour : gardé.
        BaseDeTest::pdo()->exec('UPDATE abonnement SET montant_centimes = 3000 WHERE id = ' . $ancien);
        $n->c->droitDeDicter()->oublier();
        self::assertStringContainsString('Payer · CHF 30', self::lisible((string) $n->get('/abonnement')->getContent()));
        self::assertStringContainsString('Payer · CHF 30', self::lisible((string) $n->get('/abonnement/refus')->getContent()));
        $n->post('/abonnement/payer', []);
        self::assertSame(['3000', 3000], [$this->appels[0]['champs']['amount'], (int) $this->dernier()['montant_centimes']]);

        // Un prix plus haut que le prix du jour : le prix du jour.
        $n->get(substr((string) $this->appels[0]['champs']['cancelRedirectUrl'], strlen('https://easy-offres.xtradev.ch')));
        BaseDeTest::pdo()->exec('UPDATE abonnement SET montant_centimes = 9900 WHERE id = ' . $ancien);
        $n->c->droitDeDicter()->oublier();
        $n->get('/abonnement');
        $n->post('/abonnement/payer', []);
        self::assertSame((string) $duJour, $this->appels[1]['champs']['amount']);

        // Plus de 30 jours après le refus : le prix du jour, même si l'ancien était plus bas.
        $n->get(substr((string) $this->appels[1]['champs']['cancelRedirectUrl'], strlen('https://easy-offres.xtradev.ch')));
        BaseDeTest::pdo()->exec("UPDATE abonnement SET montant_centimes = 3000, refuse_le = '2026-12-01 03:00:00' WHERE id = " . $ancien);
        $n->c->droitDeDicter()->oublier();
        self::assertStringContainsString('Payer · CHF ' . intdiv($duJour, 100), self::lisible((string) $n->get('/abonnement')->getContent()));
        $n->post('/abonnement/payer', []);
        self::assertSame((string) $duJour, $this->appels[2]['champs']['amount']);
    }

    /** Sans prélèvement refusé, « Payer » ne crée rien : aucune page, aucun abonnement. */
    public function testSansRefusPayerNeFaitRien(): void
    {
        $n = $this->connecte();
        $actif = $this->refuse($n, false);
        $n->get('/abonnement');
        $r = $n->post('/abonnement/payer', []);
        self::assertSame(['303', '/abonnement'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame([], $this->appels);
        self::assertSame($actif, (int) $this->dernier()['id']);
    }

    /** Payrexx refuse la résiliation de l'ancien abonnement : Xavier est alerté, l'ancien reste noté tel qu'il est chez Payrexx. */
    public function testUneResiliationRefuseeAlerteXavier(): void
    {
        $n = $this->connecte();
        $ancien = $this->refuse($n);
        $n->get('/abonnement');
        $n->post('/abonnement/payer', []);
        $nouveau = $this->dernier();
        $this->panneResiliation = true;
        self::assertSame('ouvert', $n->c->traitementPayrexx()->traiter(self::confirme(2001, (string) $nouveau['numero'], 88), self::a('2027-01-08 10:02:00')));
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert'], 'le client qui a payé dicte, quoi qu\'il arrive à l\'ancien abonnement');
        $a = $this->ligne($ancien);
        self::assertSame('active', $a['payrexx_statut']);
        self::assertNotNull(BaseDeTest::ligne("SELECT envoyee_le FROM alerte_payrexx WHERE sorte = 'api'")['envoyee_le']);
    }
}
