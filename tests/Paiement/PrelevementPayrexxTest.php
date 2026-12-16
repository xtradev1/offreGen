<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\AccesPayrexx;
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

    /** D-0429, conditions générales art. 7.4 : le prélèvement part dès le troisième jour qui précède l'échéance (7 janvier). */
    public function testRienAPreleverAvantLeTroisiemeJourQuiPrecedeLEcheance(): void
    {
        $this->ouvrir();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:05:00' WHERE id = " . (int) $this->abonnement['id']);
        $prelevement = $this->prelevement();
        // 2027-01-03 23:30 à Zurich : quatre jours avant.
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-03 22:30:00'))['demandes']);
        self::assertSame([], $this->appels);
        // 2027-01-04 00:30 à Zurich : trois jours avant.
        $this->reponse(900, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-03 23:30:00'))['demandes']);
    }

    /** Payé d'avance, la nouvelle période part de l'échéance, pas du jour du paiement. */
    public function testPayeDAvanceLaPeriodePartDeLEcheance(): void
    {
        $this->ouvrir();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:05:00' WHERE id = " . (int) $this->abonnement['id']);
        $this->reponse(900, 'confirmed');
        self::assertSame(1, $this->prelevement()->preleverTout(self::a('2027-01-03 23:30:00'))['demandes']);
        self::assertSame('2027-01-07', $this->ligne()['debut']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame(['ouvert', 'renouvele'], $this->avis);
    }

    /** D-0429 : refusé avant l'échéance, l'abonné dicte jusqu'à la veille ; la dictée ferme au jour de l'échéance. */
    public function testUnRefusAvantLEcheanceLaisseDicterJusquALEcheance(): void
    {
        $this->ouvrir();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:05:00' WHERE id = " . (int) $this->abonnement['id']);
        $this->reponse(900, 'declined');
        $this->prelevement()->preleverTout(self::a('2027-01-03 23:30:00'));
        $ligne = $this->ligne();
        self::assertNotNull($ligne['refuse_le']);
        self::assertSame(['ouvert', 'refuse'], $this->avis, 'un courriel, au premier refus');
        // 2027-01-06 23:30 à Zurich : la veille ; 2027-01-07 00:30 : le jour de l'échéance.
        self::assertSame('actif', AccesPayrexx::etat($ligne, self::a('2027-01-06 22:30:00')));
        self::assertSame('refuse', AccesPayrexx::etat($ligne, self::a('2027-01-06 23:30:00')));
    }

    /** Le refus d'un essai dont l'échéance est déjà payée par une autre voie ne ferme rien. */
    public function testUnRefusDUneEcheanceDejaRenouveleeNeComptePlus(): void
    {
        $this->ouvrir();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:05:00' WHERE id = " . (int) $this->abonnement['id']);
        $this->reponse(900, 'waiting');
        $this->prelevement()->preleverTout(self::a('2027-01-03 23:30:00'));
        self::assertSame('renouvele', $this->webhook(950, 'confirmed', [], '2027-01-04 08:00:00'));
        self::assertSame('note', $this->webhook(900, 'declined', [], '2027-01-04 09:00:00'));
        self::assertNull($this->ligne()['refuse_le']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
    }

    /** D-0431 : le premier renouvellement attend la fin de la garantie de 30 jours (payé le 7 décembre à 10 h 05). */
    public function testLePremierRenouvellementAttendLaFinDeLaGarantie(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-06 09:00:00'))['demandes']);
        self::assertSame([], $this->appels);
        $this->reponse(900, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 09:10:00'))['demandes']);
    }

    /** Sur le site de test, où les périodes durent un jour, la garantie n'attend pas. */
    public function testLaGarantieNAttendPasSurLeSiteDeTest(): void
    {
        self::assertNotNull((new DepotPayrexx($this->jeu->base))->finDeLaGarantie('2026-12-07 09:05:00'));
        self::assertNull((new DepotPayrexx($this->jeu->base, 'P1D'))->finDeLaGarantie('2026-12-07 09:05:00'));
    }

    /** Sur le site de test, l'avance reste plus courte que la période : sinon chaque renouvellement repréleverait. */
    public function testLAvanceResteSousLaPeriodeDeTest(): void
    {
        self::assertSame(3, (new DepotPayrexx($this->jeu->base))->avanceJours());
        self::assertSame(3, (new DepotPayrexx($this->jeu->base, ''))->avanceJours());
        self::assertSame(0, (new DepotPayrexx($this->jeu->base, 'P1D'))->avanceJours());
        self::assertSame(1, (new DepotPayrexx($this->jeu->base, 'P2D'))->avanceJours());
        self::assertSame(3, (new DepotPayrexx($this->jeu->base, 'P1W'))->avanceJours());
        self::assertSame(3, (new DepotPayrexx($this->jeu->base, 'P1M'))->avanceJours());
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

    /** Une réponse de Payrexx à un essai : la transaction $id, avec ce statut. */
    private function reponse(int $id, string $statut): void
    {
        // La réponse entière, comme Payrexx la rend : elle est traitée tout de suite quand elle dit l'issue (D-0426).
        $this->reponses[] = new MockResponse((string) json_encode(['status' => 'success', 'data' => [['id' => $id, 'status' => $statut, 'amount' => 3900,
            'referenceId' => $this->reference(), 'invoice' => ['currency' => 'CHF']]]]));
    }

    /** @return list<string> les jetons prélevés, dans l'ordre (Transaction/{jeton}/ en POST) */
    private function essais(): array
    {
        return array_values(array_map(static fn (array $a): string => (string) preg_replace('#^.*/Transaction/(\d+)/.*$#', '$1', $a['url']),
            array_filter($this->appels, static fn (array $a): bool => $a['verbe'] === 'POST')));
    }

    public function testUnRefusFermeLaDicteeEtDictaRedemande12HeuresApres(): void
    {
        $this->ouvrir();
        $this->reponse(900, 'declined');
        $prelevement = $this->prelevement();
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        // D-0426 : la réponse du prélèvement suffit, la dictée ferme sans attendre le webhook, qui arrive en double.
        self::assertNotNull($this->ligne()['refuse_le']);
        self::assertSame('rejoue', $this->webhook(900, 'declined', [], '2027-01-06 23:31:00'));
        self::assertSame(['ouvert', 'refuse'], $this->avis);
        // D-0410 : rien avant 12 heures, puis un deuxième essai sur le même moyen.
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 10:30:00'))['demandes']);
        $this->reponse(901, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertSame(['800', '800'], $this->essais());
        $rangs = BaseDeTest::pdo()->query('SELECT tentative FROM prelevement ORDER BY id');
        self::assertNotFalse($rangs);
        self::assertSame([1, 2], array_map('intval', $rangs->fetchAll(\PDO::FETCH_COLUMN)));
        // Payé au deuxième essai : la dictée rouvre, un seul courriel de refus est parti.
        self::assertSame('renouvele', $this->webhook(901, 'confirmed', ['preAuthorizationId' => 800], '2027-01-07 11:31:00'));
        self::assertNull($this->ligne()['refuse_le']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame(['ouvert', 'refuse', 'renouvele'], $this->avis);
    }

    /** D-0410 : 12 heures, puis toutes les 24 heures, ESSAIS essais en tout ; puis une alerte, une seule, et plus rien. */
    public function testLesEssaisSuiventToutesLes24HeuresPuisSArretent(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'declined');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $quand = self::a('2027-01-07 11:30:00');
        for ($essai = 2; $essai <= PrelevementPayrexx::ESSAIS; $essai++) {
            // Une heure avant son heure, l'essai ne part pas.
            self::assertSame(0, $prelevement->preleverTout($quand->modify('-1 hour'))['demandes'], "essai $essai trop tôt");
            $this->reponse(900 + $essai, 'declined');
            self::assertSame(1, $prelevement->preleverTout($quand)['demandes'], "essai $essai");
            $quand = $quand->modify('+24 hours');
        }
        self::assertCount(PrelevementPayrexx::ESSAIS, $this->essais());
        self::assertSame([], $this->alertes);
        // Le jour d'après, la série se clôt : une alerte, aucun prélèvement ; ni le lendemain, ni la semaine suivante.
        self::assertSame(0, $prelevement->preleverTout($quand)['demandes']);
        self::assertSame(0, $prelevement->preleverTout($quand->modify('+1 day'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout($quand->modify('+7 days'))['demandes']);
        self::assertCount(PrelevementPayrexx::ESSAIS, $this->essais());
        self::assertSame(['essais'], array_column($this->alertes, 0));
    }

    /** Un nouveau moyen enregistré par le client : un essai part tout de suite, et une nouvelle série commence. */
    public function testUnNouveauMoyenRelanceToutDeSuite(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'declined');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame('enregistre', $this->traitement->traiter(['transaction' => ['id' => 950, 'status' => 'authorized', 'amount' => 0,
            'referenceId' => $this->reference(), 'payment' => ['brand' => 'twint']]], self::a('2027-01-07 02:10:00')));
        $this->reponse(901, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 02:35:00'))['demandes'], 'sans attendre 12 heures');
        self::assertSame(['800', '950'], $this->essais());
        // Le même moyen renvoyé par Payrexx (webhook rejoué) ne rouvre pas de série.
        $jetonLe = $this->ligne()['jeton_le'];
        $this->depot->noterJeton((int) $this->abonnement['id'], 950, 'twint', null, self::a('2027-01-07 03:00:00'));
        self::assertSame($jetonLe, $this->ligne()['jeton_le']);
    }

    /** Une série close repart avec un nouveau moyen. */
    public function testUneSerieCloseRepartAvecUnNouveauMoyen(): void
    {
        $this->ouvrir();
        $id = (int) $this->abonnement['id'];
        for ($r = 1; $r <= PrelevementPayrexx::ESSAIS; $r++) {
            BaseDeTest::pdo()->exec("INSERT INTO prelevement (abonnement_id, echeance, tentative, montant_centimes, transaction_id, statut, demande_le)
                VALUES ($id, '2027-01-07', $r, 3900, " . (900 + $r) . ", 'declined', '2027-01-0" . min(9, $r) . " 10:00:00')");
        }
        $prelevement = $this->prelevement();
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-10 11:00:00'))['demandes']);
        self::assertSame(['essais'], array_column($this->alertes, 0));
        $this->traitement->traiter(['transaction' => ['id' => 960, 'status' => 'authorized', 'amount' => 0, 'referenceId' => $this->reference(),
            'payment' => ['brand' => 'mastercard', 'cardLast4' => '4444']]], self::a('2027-01-11 08:00:00'));
        $this->reponse(970, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-11 08:35:00'))['demandes']);
        self::assertSame(['960'], $this->essais());
        self::assertSame(PrelevementPayrexx::ESSAIS + 2, (int) BaseDeTest::ligne("SELECT MAX(tentative) AS r FROM prelevement WHERE abonnement_id = $id")['r']);
    }

    /** L'argent pris ne se redemande jamais : un essai confirmé, même sans renouvellement (montant faux), bloque la suite. */
    public function testUnEssaiConfirmeNeSeRedemandeJamais(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame('montant_faux', $this->traitement->traiter(['transaction' => ['id' => 900, 'status' => 'confirmed', 'amount' => 100,
            'referenceId' => $this->reference(), 'invoice' => ['currency' => 'CHF']]], self::a('2027-01-06 23:31:00')));
        self::assertSame('2027-01-07', $this->ligne()['fin']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-08 12:00:00'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-12 12:00:00'))['demandes']);
        self::assertSame(['800'], $this->essais());
    }

    /** Un essai encore en cours chez Payrexx (sans issue) : aucun autre ne part, la transaction est relue. */
    public function testUnEssaiEnCoursBloqueLeSuivant(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $this->reponse(900, 'waiting');
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 12:00:00'))['demandes']);
        self::assertSame(['POST', 'GET'], array_column($this->appels, 'verbe'));
    }

    /** @param list<array<string, mixed>> $transactions la réponse de Payrexx à la recherche par référence */
    private function liste(array $transactions): void
    {
        $this->reponses[] = new MockResponse((string) json_encode(['status' => 'success', 'data' => $transactions]));
    }

    /** @return array<string, mixed> l'essai de ce rang */
    private function essai(int $rang): array
    {
        return BaseDeTest::ligne('SELECT * FROM prelevement WHERE abonnement_id = ' . (int) $this->abonnement['id'] . ' AND tentative = ' . $rang);
    }

    public function testUneErreurDAppelAlerteEtSeRedemande12HeuresApres(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('{"status":"error","message":"panne"}', ['http_code' => 502]);
        $prelevement = $this->prelevement();
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:30:00'))['erreurs']);
        self::assertSame('api', $this->alertes[0][0]);
        self::assertStringContainsString('avant tout nouvel essai', $this->alertes[0][1]);
        // L'heure suivante, Dicta cherche l'essai chez Payrexx : rien, l'essai ne bloque plus.
        $this->liste([]);
        $bilan = $prelevement->preleverTout(self::a('2027-01-07 00:30:00'));
        self::assertSame([0, 1], [$bilan['demandes'], $bilan['verifies']]);
        self::assertSame(['POST', 'GET'], array_column($this->appels, 'verbe'));
        $u = parse_url($this->appels[1]['url']);
        self::assertSame('/v1.19/Transaction/', $u['path'] ?? null);
        parse_str($u['query'] ?? '', $q);
        self::assertSame(['instance' => 'xtradev', 'filterReference' => $this->reference(), 'limit' => '100', 'orderByTime' => 'ASC',
            'filterDatetimeUtcGreaterThan' => '2027-01-06 23:29:00', 'filterDatetimeUtcLessThan' => '2027-01-07 00:30:00'], $q);
        self::assertSame('introuvable', $this->essai(1)['statut']);
        // Le deuxième essai part à son heure, une seule recherche a eu lieu.
        $this->reponse(901, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertSame(['POST', 'GET', 'POST'], array_column($this->appels, 'verbe'));
    }

    /** Le trou du 15 décembre : délai dépassé, Payrexx a pris l'argent et son webhook s'est perdu. Rien ne repart. */
    public function testUnPaiementPrisSansReponseNiWebhookSeRetrouveEtNeSePrelevePasDeuxFois(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
        $prelevement = $this->prelevement();
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:30:00'))['erreurs']);
        // Une transaction d'un autre montant ou d'une autre référence ne compte pas ; la bonne est retrouvée.
        $this->liste([
            ['id' => 903, 'status' => 'confirmed', 'amount' => 100, 'referenceId' => $this->reference()],
            ['id' => 904, 'status' => 'confirmed', 'amount' => 3900, 'referenceId' => 'test-AUTRE'],
            ['id' => 905, 'status' => 'confirmed', 'amount' => 3900, 'referenceId' => $this->reference(), 'invoice' => ['currency' => 'CHF']],
        ]);
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 00:30:00'))['verifies']);
        $essai = $this->essai(1);
        self::assertSame([905, 'confirmed'], [(int) $essai['transaction_id'], $essai['statut']]);
        // La période a avancé comme avec le webhook : facture notée, courriel de renouvellement, plus aucun essai.
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame(['ouvert', 'renouvele'], $this->avis);
        self::assertSame(1, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM paiement_abonnement WHERE transaction_id = 905')['n']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-09 11:30:00'))['demandes']);
        self::assertSame(['800'], $this->essais());
    }

    /** Payrexx injoignable pour la recherche aussi : aucun nouvel essai, même un nouveau moyen n'en lance pas. */
    public function testSansRechercheAboutieAucunNouvelEssai(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
        $prelevement = $this->prelevement();
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $this->traitement->traiter(['transaction' => ['id' => 950, 'status' => 'authorized', 'amount' => 0, 'referenceId' => $this->reference(),
            'payment' => ['brand' => 'twint']]], self::a('2027-01-07 02:10:00'));
        foreach (['2027-01-07 11:30:00', '2027-01-08 11:30:00', '2027-01-09 11:30:00'] as $quand) {
            $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
            $bilan = $prelevement->preleverTout(self::a($quand));
            self::assertSame([0, 0], [$bilan['demandes'], $bilan['verifies']], $quand);
        }
        self::assertSame(['800'], $this->essais());
        self::assertSame(DepotPayrexx::ESSAI_A_VERIFIER, $this->essai(1)['statut']);
        self::assertStringContainsString('aucun nouvel essai', $this->alertes[1][1]);
        // Payrexx répond enfin, rien trouvé : le nouveau moyen est prélevé.
        $this->liste([]);
        $this->reponse(951, 'waiting');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-09 12:30:00'))['demandes']);
        self::assertSame(['800', '950'], $this->essais());
    }

    /** Retrouvée en cours chez Payrexx : l'essai attend sa réponse et la relecture le suit, rien d'autre ne part. */
    public function testUneTransactionRetrouveeEnCoursBloqueLaSuite(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
        $prelevement = $this->prelevement();
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $this->liste([['id' => 906, 'status' => 'waiting', 'amount' => 3900, 'referenceId' => $this->reference()]]);
        $prelevement->preleverTout(self::a('2027-01-07 00:30:00'));
        self::assertSame([906, 'waiting'], [(int) $this->essai(1)['transaction_id'], $this->essai(1)['statut']]);
        $this->reponse(906, 'waiting');
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertSame(['800'], $this->essais());
    }

    public function testUnPaiementPasseMalgreLErreurArreteLesEssais(): void
    {
        $this->ouvrir();
        $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
        $prelevement = $this->prelevement();
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:30:00'))['erreurs']);
        // Payrexx avait pris l'argent : son webhook arrive, la période avance.
        self::assertSame('renouvele', $this->webhook(905, 'confirmed', ['preAuthorizationId' => 800], '2027-01-06 23:40:00'));
        // La recherche retrouve la même transaction : rien ne se compte deux fois.
        $this->liste([['id' => 905, 'status' => 'confirmed', 'amount' => 3900, 'referenceId' => $this->reference(), 'invoice' => ['currency' => 'CHF']]]);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 12:00:00'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-08 12:00:00'))['demandes']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame(['ouvert', 'renouvele'], $this->avis);
        self::assertSame(['POST', 'GET'], array_column($this->appels, 'verbe'));
    }

    /** La ligne « Essais » de la fiche (D-0415). */
    public function testLaLigneEssaisDeLaFiche(): void
    {
        $this->ouvrir();
        $id = (int) $this->abonnement['id'];
        $clair = fn (string $quand): ?string => PrelevementPayrexx::essaisEnClair($this->depot->essaisDeLEcheance($id), self::a($quand));
        self::assertNull($clair('2027-01-06 23:00:00'));
        $prelevement = $this->prelevement();
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:35:00'));
        self::assertSame('1 sur 8, réponse de Payrexx attendue', $clair('2027-01-06 23:36:00'));
        $this->webhook(900, 'declined', [], '2027-01-06 23:36:00');
        // 23:35 UTC le 6 janvier, plus 12 heures : 12:35 à Zurich le 7.
        self::assertSame('1 sur 8, prochain le 07.01.2027 12:35', $clair('2027-01-07 00:00:00'));
        self::assertSame("1 sur 8, prochain dans l'heure", $clair('2027-01-07 11:40:00'));
        $this->reponses[] = new MockResponse('', ['error' => 'délai dépassé']);
        $prelevement->preleverTout(self::a('2027-01-07 11:35:00'));
        self::assertSame('2 sur 8, recherche chez Payrexx en cours', $clair('2027-01-07 11:40:00'));
        $this->liste([]);
        $prelevement->preleverTout(self::a('2027-01-07 12:35:00'));
        self::assertSame('2 sur 8, prochain le 08.01.2027 12:35', $clair('2027-01-07 12:40:00'));
        BaseDeTest::pdo()->exec("INSERT INTO prelevement (abonnement_id, echeance, tentative, montant_centimes, statut, demande_le)
            VALUES ($id, '2027-01-07', 3, 3900, 'abandonne', '2027-01-08 11:35:00')");
        self::assertSame("2 sur 8, arrêtés jusqu'à un nouveau moyen de paiement", $clair('2027-01-08 12:00:00'));
        $this->traitement->traiter(['transaction' => ['id' => 950, 'status' => 'authorized', 'amount' => 0, 'referenceId' => $this->reference(),
            'payment' => ['brand' => 'twint']]], self::a('2027-01-08 13:00:00'));
        self::assertSame("0 sur 8, prochain dans l'heure", $clair('2027-01-08 13:05:00'));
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

    /** D-0418 : un essai sans issue se relit 1, 5, 15 et 60 minutes après l'essai, puis chaque heure ; une fois par étape. */
    public function testLeCalendrierDesLectures(): void
    {
        $demande = '2027-01-06 23:00:00';
        $due = static fn (string $quand, ?string $relu = null): bool => PrelevementPayrexx::lectureDue($demande, $relu, self::a($quand));
        self::assertFalse($due('2027-01-06 23:00:59'));
        self::assertTrue($due('2027-01-06 23:01:00'));
        self::assertFalse($due('2027-01-06 23:04:00', '2027-01-06 23:01:00'));
        self::assertTrue($due('2027-01-06 23:05:00', '2027-01-06 23:01:00'));
        self::assertFalse($due('2027-01-06 23:14:00', '2027-01-06 23:05:00'));
        self::assertTrue($due('2027-01-06 23:15:00', '2027-01-06 23:05:00'));
        self::assertFalse($due('2027-01-06 23:59:00', '2027-01-06 23:15:00'));
        self::assertTrue($due('2027-01-07 00:00:00', '2027-01-06 23:15:00'));
        self::assertFalse($due('2027-01-07 00:59:00', '2027-01-07 00:00:00'));
        self::assertTrue($due('2027-01-07 01:00:00', '2027-01-07 00:00:00'));
        // Des étapes sautées (tâche arrêtée) : une seule lecture, pas une par étape manquée.
        self::assertTrue($due('2027-01-07 05:30:00', '2027-01-06 23:01:00'));
        self::assertFalse($due('2027-01-07 05:31:00', '2027-01-07 05:30:00'));
    }

    /** D-0418 : l'avis de Payrexx se perd ; la tâche de chaque minute relit la transaction une minute après l'essai. */
    public function testUnPaiementSansAvisSeLitUneMinuteApres(): void
    {
        $this->ouvrir();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET refuse_le = '2027-01-06 23:00:00' WHERE id = " . (int) $this->abonnement['id']);
        $this->reponse(900, 'waiting');
        $prelevement = $this->prelevement();
        $prelevement->preleverTout(self::a('2027-01-07 05:00:00'));
        // Les minutes suivantes : rien avant 1 minute, une lecture à 1 minute, aucune entre 1 et 5.
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 05:00:30'))['relus']);
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-07 05:01:00'));
        foreach (['05:02:00', '05:03:00', '05:04:00'] as $minute) {
            $prelevement->preleverTout(self::a('2027-01-07 ' . $minute));
        }
        self::assertSame(['POST', 'GET'], array_column($this->appels, 'verbe'));
        // À 5 minutes, Payrexx dit « confirmé » : la période avance, la dictée rouvre.
        $this->reponses[] = new MockResponse((string) json_encode(['status' => 'success', 'data' => [['id' => 900, 'status' => 'confirmed', 'amount' => 3900,
            'referenceId' => $this->reference(), 'invoice' => ['currency' => 'CHF']]]]));
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 05:05:00'))['relus']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertNull($this->ligne()['refuse_le']);
        self::assertSame(['POST', 'GET', 'GET'], array_column($this->appels, 'verbe'));
    }

    /** D-0426 : un prélèvement annulé vaut refus ; le suivant part à son heure. Un remboursement ne ferme rien. */
    public function testUnPrelevementAnnuleFermeLaDictee(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'cancelled');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertNotNull($this->ligne()['refuse_le']);
        self::assertSame(['ouvert', 'refuse'], $this->avis);
        $this->reponse(901, 'confirmed');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertNull($this->ligne()['refuse_le']);
        self::assertSame('2027-02-07', $this->ligne()['fin']);
        self::assertSame(['ouvert', 'refuse', 'renouvele'], $this->avis);
        self::assertSame('note', $this->webhook(901, 'refunded', [], '2027-01-07 12:00:00'));
        self::assertNull($this->ligne()['refuse_le']);
    }

    /** Une réponse sans la référence ni le montant : relue une minute après, puis traitée. */
    public function testUneReponseIncompleteSeRelitUneMinuteApres(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponses[] = new MockResponse('{"status":"success","data":[{"id":900,"status":"declined"}]}');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertNull($this->ligne()['refuse_le']);
        self::assertSame('demande', $this->essai(1)['statut']);
        $this->reponse(900, 'declined');
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-06 23:31:00'))['relus']);
        self::assertNotNull($this->ligne()['refuse_le']);
        self::assertSame('declined', $this->essai(1)['statut']);
    }

    /** D-0426 : en attente au bout d'une heure, c'est un refus pour le client ; l'essai suivant attend l'issue. */
    public function testEncoreEnAttenteAuBoutDUneHeureVautRefus(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:45:00'));
        self::assertNull($this->ligne()['refuse_le'], 'pas avant une heure');
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-07 00:30:00'));
        self::assertNotNull($this->ligne()['refuse_le']);
        self::assertSame(['ouvert', 'refuse'], $this->avis);
        // Le lendemain matin : toujours en attente, aucun nouvel essai, aucun second courriel.
        $this->reponse(900, 'waiting');
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-07 11:30:00'))['demandes']);
        self::assertSame(['800'], $this->essais());
        self::assertSame(['ouvert', 'refuse'], $this->avis);
        // Payrexx confirme enfin : la dictée rouvre.
        self::assertSame('renouvele', $this->webhook(900, 'confirmed', [], '2027-01-07 12:00:00'));
        self::assertNull($this->ligne()['refuse_le']);
    }

    /** D-0426 : 3 jours en attente, Xavier est alerté une fois ; l'échéance reste bloquée. */
    public function testTroisJoursEnAttenteAlerteUneFois(): void
    {
        $this->ouvrir();
        $prelevement = $this->prelevement();
        $this->reponse(900, 'waiting');
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-10 00:00:00'))['demandes']);
        self::assertSame(0, $prelevement->preleverTout(self::a('2027-01-10 02:00:00'))['demandes']);
        self::assertSame(['attente'], array_column($this->alertes, 0));
        self::assertSame(DepotPayrexx::ATTENTE_LONGUE, $this->essai(1)['statut']);
        self::assertSame(['800'], $this->essais());
        self::assertSame('1 sur 8, arrêtés, paiement à vérifier chez Payrexx',
            PrelevementPayrexx::essaisEnClair($this->depot->essaisDeLEcheance((int) $this->abonnement['id']), self::a('2027-01-10 02:00:00')));
    }

    /** D-0426 : un nouveau moyen enregistré fait supprimer l'ancien chez Payrexx, une fois, sauf prélèvement en attente. */
    public function testUnNouveauMoyenFaitSupprimerLAncien(): void
    {
        $supprimes = [];
        $this->traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        }, null, null, null, null, null, function (int $ancien) use (&$supprimes): void {
            $supprimes[] = $ancien;
        });
        $this->ouvrir();
        self::assertSame([], $supprimes, 'le premier moyen ne remplace rien');
        $nouveau = fn (int $id, string $quand): string => $this->traitement->traiter(['transaction' => ['id' => $id, 'status' => 'authorized', 'amount' => 0,
            'referenceId' => $this->reference(), 'payment' => ['brand' => 'twint']]], self::a($quand));
        self::assertSame('enregistre', $nouveau(950, '2026-12-20 10:00:00'));
        self::assertSame([800], $supprimes);
        self::assertSame('rejoue', $nouveau(950, '2026-12-20 10:01:00'));
        self::assertSame([800], $supprimes);
        // Un prélèvement sur 950 attend son issue : 950 n'est pas supprimé quand 960 arrive.
        $this->reponse(970, 'waiting');
        $this->prelevement()->preleverTout(self::a('2027-01-06 23:30:00'));
        self::assertSame('enregistre', $nouveau(960, '2027-01-06 23:40:00'));
        self::assertSame([800], $supprimes);
    }

    public function testSupprimerUnMoyenChezPayrexx(): void
    {
        $vu = [];
        $http = new MockHttpClient(function (string $verbe, string $url) use (&$vu): MockResponse {
            $vu[] = "$verbe $url";
            return new MockResponse('{"status":"success","data":[]}');
        });
        (new Payrexx($http, 'xtradev', 'cle'))->supprimerMoyen(800);
        self::assertSame(['DELETE https://api.payrexx.com/v1.19/Transaction/800/?instance=xtradev'], $vu);
    }
}
