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
 * Les codes de promotion vus du client (registre D-0318, D-0337, D-0338, D-0340) : le code tapé dans la fenêtre
 * d'abonnement, le prix réduit demandé à Payrexx, le décompte des prélèvements réduits, le retour au prix normal chez
 * Payrexx, le code d'un abonné en cours. Payrexx est simulé par un MockHttpClient : rien ne sort.
 */
final class AbonnementCodePromoTest extends TestCase
{
    private const PAYREXX = ['PAYREXX_INSTANCE' => 'dicta-test', 'PAYREXX_CLE' => 'cle-api', 'PAYREXX_MODE' => 'test', 'PAYREXX_PREFIXE' => 'test',
        'PAYREXX_RETOUR_URL' => 'https://easy-offres.xtradev.ch/'];

    private Jeu $jeu;
    private MockClock $horloge;
    /** @var list<array{verbe: string, chemin: string, champs: array<mixed>}> */
    private array $appels = [];
    private bool $panneMontant = false;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-12 09:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
        BaseDeTest::pdo()->exec("INSERT INTO code_promo (code, mois_pourcent, duree_mois, an_pourcent, cible, fin, cree_le) VALUES
            ('NOEL', 20, 2, 10, 'tous', '2027-01-06', '2026-12-01 08:00:00'),
            ('FOIRE', 30, 6, 15, 'tous', '2026-11-30', '2026-11-01 08:00:00'),
            ('NEUF', 50, 1, 0, 'nouveaux', '2027-06-30', '2026-12-01 08:00:00'),
            ('FIDELE', 25, 3, 0, 'abonnes', '2027-06-30', '2026-12-01 08:00:00')");
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private static function lisible(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function connecte(): Navigateur
    {
        $c = Monde::conteneur($this->horloge, self::PAYREXX);
        $client = new MockHttpClient(function (string $verbe, string $url, array $options): MockResponse {
            parse_str((string) ($options['body'] ?? ''), $champs);
            $chemin = explode('?', substr($url, strlen('https://api.payrexx.com/v1.19/')))[0];
            $this->appels[] = ['verbe' => $verbe, 'chemin' => $chemin, 'champs' => $champs];
            if ($verbe === 'POST' && $chemin === 'Gateway/') {
                return new MockResponse((string) json_encode(['status' => 'success', 'data' => [['id' => 41, 'link' => 'https://dicta-test.payrexx.com/?payment=p1']]]));
            }
            if ($verbe === 'PUT' && str_starts_with($chemin, 'Subscription/')) {
                return $this->panneMontant
                    ? new MockResponse('{"status":"error","message":"Indisponible"}', ['http_code' => 500])
                    : new MockResponse('{"status":"success","data":[{"status":"active"}]}');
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
    private function dernier(): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    /** Le montant demandé à Payrexx par le $i-ième appel. */
    private function montant(int $i): string
    {
        return (string) ($this->appels[$i]['champs']['amount'] ?? '');
    }

    /** @return list<array<string, mixed>> */
    private function lignes(string $sql): array
    {
        $requete = BaseDeTest::pdo()->query($sql);
        self::assertNotFalse($requete);
        /** @var list<array<string, mixed>> */
        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<string> */
    private function colonne(string $sql): array
    {
        $requete = BaseDeTest::pdo()->query($sql);
        self::assertNotFalse($requete);
        return array_values(array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN)));
    }

    /** @return list<string> */
    private function verbes(): array
    {
        return array_map(static fn (array $a): string => $a['verbe'] . ' ' . $a['chemin'], $this->appels);
    }

    /** @return array<mixed> le webhook d'un prélèvement confirmé */
    private static function confirme(int $transaction, string $numero, int $centimes, int $abonnementPayrexx = 77): array
    {
        return ['transaction' => ['id' => $transaction, 'status' => 'confirmed', 'amount' => $centimes,
            'invoice' => ['referenceId' => 'test-' . $numero, 'currency' => 'CHF'], 'subscription' => ['id' => $abonnementPayrexx]]];
    }

    /** Depuis le parrainage (D-0536), le champ du code est toujours visible : plus de lien « J'ai un code ». */
    public function testLaFenetreMontreLeChampPuisLesPrixReduits(): void
    {
        $n = $this->connecte();
        $depart = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringContainsString('<p class="abo-note">Prix hors TVA.</p>', $depart);
        self::assertStringNotContainsString("J'ai un code", $depart);
        self::assertStringContainsString('<label for="code">Code de parrainage ou de réduction</label>', $depart);
        self::assertStringContainsString('>Appliquer</button>', $depart);
        self::assertStringNotContainsString('champ-etat', $depart);
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $depart);
        self::assertStringContainsString('abo-choix abo-compact', $depart);

        // « Retirer » ramène au champ vide (?saisir=1).
        $champ = self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&saisir=1')->getContent());
        self::assertStringContainsString('<label for="code">Code de parrainage ou de réduction</label>', $champ);
        self::assertStringNotContainsString('champ-etat', $champ);

        self::assertStringContainsString('role="alert">Saisissez votre code.</p>', self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&code=')->getContent()));
        // Un code inconnu : « Code non valable. » (D-0537).
        self::assertStringContainsString('role="alert">Code non valable.</p>', self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&code=nol')->getContent()));
        self::assertStringContainsString("role=\"alert\">Ce code n'est plus valable.</p>", self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&code=FOIRE')->getContent()));

        $applique = self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&code=noel')->getContent());
        self::assertStringContainsString('role="status">Code appliqué.</p>', $applique);
        self::assertStringContainsString('<b class="abo-prix">CHF 31.20</b><span>par mois</span><small>2 mois, puis CHF 39</small>', $applique);
        self::assertStringContainsString('<b class="abo-prix">CHF 378</b><span>la première année</span><small>Puis CHF 420 par an</small>', $applique);
        self::assertStringContainsString("S'abonner · CHF 31.20 / mois", $applique);
        self::assertStringContainsString('<input type="hidden" name="code" value="NOEL">', $applique);
        self::assertStringContainsString('href="/abonnement/nouveau?rythme=an&code=NOEL"', $applique);
        self::assertStringContainsString('value="NOEL" readonly', $applique);
        self::assertStringContainsString('>Retirer</a>', $applique);

        $an = self::lisible((string) $n->get('/abonnement/nouveau?rythme=an&code=NOEL')->getContent());
        self::assertStringContainsString("S'abonner · CHF 378 / an", $an);
        self::assertStringContainsString("Carte ou TWINT · CHF 378 facturés aujourd'hui", $an);

        // Un code sans réduction à l'année : la carte de l'année garde son prix et sa pastille.
        $neuf = self::lisible((string) $n->get('/abonnement/nouveau?rythme=an&code=NEUF')->getContent());
        self::assertStringContainsString('<b class="abo-prix">CHF 19.50</b>', $neuf);
        self::assertStringContainsString('CHF 48 économisés par an', $neuf);
        self::assertStringContainsString("S'abonner · CHF 420 / an", $neuf);
        self::assertStringContainsString('role="alert">Ce code vaut pour les abonnés.</p>', self::lisible((string) $n->get('/abonnement/nouveau?code=FIDELE')->getContent()));
    }

    public function testUnAbonnementAvecUnCodePaieLePrixReduitPuisRevientAuPrixNormal(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?rythme=mois&code=NOEL');
        $r = $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NOEL']);
        self::assertSame(['303', 'https://dicta-test.payrexx.com/?payment=p1'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame('3120', $this->montant(0), 'la page de paiement demande le prix réduit');
        $a = $this->dernier();
        self::assertSame([3120, 3900, 2], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']]);
        $numero = (string) $a['numero'];
        $traitement = $n->c->traitementPayrexx();

        // Premier prélèvement réduit : il en reste un, rien ne change chez Payrexx.
        self::assertSame('ouvert', $traitement->traiter(self::confirme(1001, $numero, 3120), self::a('2026-12-12 09:02:00')));
        $a = $this->dernier();
        self::assertSame([3120, 3900, 1], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']]);
        self::assertSame(['POST Gateway/'], $this->verbes());
        $ecran = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Prix réduit encore 1 fois, puis CHF 39', $ecran);
        self::assertStringNotContainsString("J'ai un code", $ecran, 'une réduction en cours : pas de second code');

        // Un webhook rejoué ne décompte pas deux fois.
        self::assertSame('rejoue', $traitement->traiter(self::confirme(1001, $numero, 3120), self::a('2026-12-12 09:03:00')));
        self::assertSame(1, (int) $this->dernier()['reduit_restant']);

        // Second et dernier prélèvement réduit : le prix normal part chez Payrexx, puis sur la ligne.
        self::assertSame('renouvele', $traitement->traiter(self::confirme(1002, $numero, 3120), self::a('2027-01-12 03:10:00')));
        self::assertSame(['POST Gateway/', 'PUT Subscription/77/'], $this->verbes());
        self::assertSame('3900', $this->montant(1));
        $a = $this->dernier();
        self::assertSame([3900, null, 0], [(int) $a['montant_centimes'], $a['prix_normal_centimes'], (int) $a['reduit_restant']]);

        // Le prélèvement suivant, au prix normal, est accepté ; un prélèvement encore réduit serait refusé.
        self::assertSame('renouvele', $traitement->traiter(self::confirme(1003, $numero, 3900), self::a('2027-02-12 03:10:00')));
        self::assertSame('montant_faux', $traitement->traiter(self::confirme(1004, $numero, 3120), self::a('2027-03-12 03:10:00')));
        self::assertSame(['POST Gateway/', 'PUT Subscription/77/'], $this->verbes(), 'le prix normal ne se pose qu\'une fois');
        self::assertSame([3120, 3120, 3900], array_map('intval', $this->colonne("SELECT montant_centimes FROM paiement_abonnement WHERE abonnement_id = {$a['id']} ORDER BY id")), 'chaque facture porte le montant payé');
        // D-0470 : les deux paiements réduits gardent le prix normal, le code et le pourcentage ; le paiement au prix normal, rien.
        self::assertSame([['3900', 'NOEL', '20'], ['3900', 'NOEL', '20'], [null, null, null]], array_map(
            static fn (array $l): array => [$l['prix_normal_centimes'] === null ? null : (string) $l['prix_normal_centimes'], $l['code_promo'], $l['remise_pourcent'] === null ? null : (string) $l['remise_pourcent']],
            $this->lignes("SELECT prix_normal_centimes, code_promo, remise_pourcent FROM paiement_abonnement WHERE abonnement_id = {$a['id']} ORDER BY id")));
    }

    public function testPayrexxEnPanneALaFinDeLaReductionAlerteEtReessaieAuPrelevementSuivant(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?code=NEUF');
        $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NEUF']);
        $numero = (string) $this->dernier()['numero'];
        self::assertSame('1950', $this->montant(0));
        $this->panneMontant = true;
        self::assertSame('ouvert', $n->c->traitementPayrexx()->traiter(self::confirme(1001, $numero, 1950), self::a('2026-12-12 09:02:00')));
        $a = $this->dernier();
        self::assertSame([1950, 3900, 0], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']], 'Payrexx refuse : la ligne garde le prix réduit');
        self::assertSame(['1'], $this->colonne("SELECT COUNT(*) FROM alerte_payrexx WHERE sorte = 'api'"));

        // Payrexx a encore prélevé le prix réduit : accepté, et le prix normal est retenté.
        $this->panneMontant = false;
        self::assertSame('renouvele', $n->c->traitementPayrexx()->traiter(self::confirme(1002, $numero, 1950), self::a('2027-01-12 03:10:00')));
        $a = $this->dernier();
        self::assertSame([3900, null], [(int) $a['montant_centimes'], $a['prix_normal_centimes']]);
        self::assertSame(['POST Gateway/', 'PUT Subscription/77/', 'PUT Subscription/77/'], $this->verbes());
    }

    /**
     * Un code modifié ou arrêté après coup ne touche pas l'abonné qui l'a déjà (question de Xavier, 14 décembre 2026) :
     * son prix réduit, son prix normal et ses prélèvements réduits restants sont écrits sur sa ligne. Les abonnements
     * suivants prennent les nouvelles conditions.
     */
    public function testUnCodeModifieOuArreteNeChangeRienPourLAbonneQuiLeDeja(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?code=NOEL');
        $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NOEL']);
        $a = $this->dernier();
        $numero = (string) $a['numero'];
        $t = $n->c->traitementPayrexx();
        self::assertSame('ouvert', $t->traiter(self::confirme(1001, $numero, 3120), self::a('2026-12-12 09:02:00')));

        // L'administrateur passe NOEL à 50 % pendant 6 mois, change sa cible, puis l'arrête.
        $codes = $n->c->codesPromo();
        $noel = $codes->parCode('NOEL');
        self::assertNotNull($noel);
        $codes->modifier($noel['id'], ['mois' => 50, 'duree' => 6, 'an' => 0, 'cible' => 'abonnes', 'fin' => '2027-03-31']);
        $codes->arreter($noel['id'], self::a('2026-12-20 10:00:00'));

        // Sa ligne n'a pas bougé : 31.20, un prélèvement réduit encore, puis 39.
        $a = $this->dernier();
        self::assertSame([3120, 3900, 1], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']]);
        $ecran = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Prix réduit encore 1 fois, puis CHF 39', $ecran);
        self::assertStringContainsString('CHF 31.20', $ecran);

        // Le prélèvement suivant, à l'ancien prix réduit, est accepté ; c'était le dernier : le prix normal part chez Payrexx.
        self::assertSame('renouvele', $t->traiter(self::confirme(1002, $numero, 3120), self::a('2027-01-12 03:10:00')));
        self::assertSame(['POST Gateway/', 'PUT Subscription/77/'], $this->verbes());
        self::assertSame('3900', $this->montant(1), 'le prix normal noté le jour du paiement, pas un prix recalculé');
        self::assertSame([3900, null, 0], [(int) $this->dernier()['montant_centimes'], $this->dernier()['prix_normal_centimes'], (int) $this->dernier()['reduit_restant']]);
        self::assertSame(['3120', '3120'], $this->colonne("SELECT montant_centimes FROM paiement_abonnement WHERE abonnement_id = {$a['id']} ORDER BY id"));
    }

    /** Les conditions modifiées valent pour l'abonnement suivant. */
    public function testUnCodeModifieVautPourLesAbonnementsSuivants(): void
    {
        $codes = Monde::conteneur($this->horloge, self::PAYREXX)->codesPromo();
        $noel = $codes->parCode('NOEL');
        self::assertNotNull($noel);
        $codes->modifier($noel['id'], ['mois' => 50, 'duree' => 6, 'an' => 0, 'cible' => 'tous', 'fin' => '2027-03-31']);
        $n = $this->connecte();
        $page = self::lisible((string) $n->get('/abonnement/nouveau?code=NOEL')->getContent());
        self::assertStringContainsString('<b class="abo-prix">CHF 19.50</b><span>par mois</span><small>6 mois, puis CHF 39</small>', $page);
        $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NOEL']);
        self::assertSame('1950', $this->montant(0));
        $a = $this->dernier();
        self::assertSame([1950, 3900, 6], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']]);
    }

    public function testUnCodeArreteEntreLAffichageEtLePaiementEstRefuse(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?code=NOEL');
        BaseDeTest::pdo()->exec("UPDATE code_promo SET arrete_le = '2026-12-12 08:59:00' WHERE code = 'NOEL'");
        $r = $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NOEL']);
        self::assertSame(422, $r->getStatusCode());
        self::assertStringContainsString("Ce code n'est plus valable.", self::lisible((string) $r->getContent()));
        self::assertSame([], $this->appels, 'aucune page de paiement');
    }

    public function testUnCodeNeSertQuUneFoisParCompte(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?code=NOEL');
        $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NOEL']);
        $a = $this->dernier();
        $n->c->traitementPayrexx()->traiter(self::confirme(1001, (string) $a['numero'], 3120), self::a('2026-12-12 09:02:00'));
        // L'abonnement s'arrête ; le client revient pendant que le code vit encore.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET fin = '2026-12-20', payrexx_statut = 'cancelled' WHERE id = {$a['id']}");
        $this->horloge->modify('2026-12-28 10:00:00');
        $n->c->droitDeDicter()->oublier();
        $page = self::lisible((string) $n->get('/abonnement/nouveau?code=NOEL')->getContent());
        self::assertStringContainsString('role="alert">Vous avez déjà utilisé ce code.</p>', $page);
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $page);
    }

    public function testUnAbonneEnCoursPrendUnCode(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $a = $this->dernier();
        $n->c->traitementPayrexx()->traiter(self::confirme(1001, (string) $a['numero'], 3900), self::a('2026-12-12 09:02:00'));
        $n->c->droitDeDicter()->oublier();
        $this->appels = [];

        $ecran = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('<a class="lien" href="/abonnement?saisir=1">J\'ai un code</a>', $ecran);
        self::assertStringContainsString('action="/abonnement/code"', self::lisible((string) $n->get('/abonnement?saisir=1')->getContent()));

        // Un code réservé aux nouveaux abonnés : refusé, le message sous le champ, rien chez Payrexx.
        $r = $n->post('/abonnement/code', ['code' => 'neuf']);
        self::assertSame(['303', '/abonnement?code=NEUF'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertStringContainsString('role="alert">Ce code vaut pour un nouvel abonnement.</p>', self::lisible((string) $n->get('/abonnement?code=NEUF')->getContent()));
        self::assertSame([], $this->appels);

        $r = $n->post('/abonnement/code', ['code' => 'FIDELE']);
        self::assertSame(['303', '/abonnement'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame(['PUT Subscription/77/'], $this->verbes());
        self::assertSame('2925', $this->montant(0), '25 % de moins sur 39 francs');
        $a = $this->dernier();
        self::assertSame([2925, 3900, 3], [(int) $a['montant_centimes'], (int) $a['prix_normal_centimes'], (int) $a['reduit_restant']]);
        $apres = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Code appliqué.', $apres);
        self::assertStringContainsString('CHF 29.25', $apres);
        self::assertStringContainsString('Prix réduit encore 3 fois, puis CHF 39', $apres);

        // Trois prélèvements réduits, puis le prix normal revient chez Payrexx.
        $t = $n->c->traitementPayrexx();
        self::assertSame('renouvele', $t->traiter(self::confirme(1002, (string) $a['numero'], 2925), self::a('2027-01-12 03:10:00')));
        self::assertSame('renouvele', $t->traiter(self::confirme(1003, (string) $a['numero'], 2925), self::a('2027-02-12 03:10:00')));
        self::assertSame(['PUT Subscription/77/'], $this->verbes());
        self::assertSame('renouvele', $t->traiter(self::confirme(1004, (string) $a['numero'], 2925), self::a('2027-03-12 03:10:00')));
        self::assertSame(['PUT Subscription/77/', 'PUT Subscription/77/'], $this->verbes());
        self::assertSame('3900', $this->montant(1));
        self::assertSame([3900, null], [(int) $this->dernier()['montant_centimes'], $this->dernier()['prix_normal_centimes']]);
    }

    /** Trouvé à la recette du 12 décembre : un second code effaçait la trace du premier. */
    public function testUnSecondCodeNEffacePasLUtilisationDuPremier(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau?code=NEUF');
        $n->post('/abonnement', ['rythme' => 'mois', 'code' => 'NEUF']);
        $a = $this->dernier();
        // NEUF : un seul mois réduit ; le prix normal revient aussitôt, l'abonné peut prendre un autre code.
        $n->c->traitementPayrexx()->traiter(self::confirme(1001, (string) $a['numero'], 1950), self::a('2026-12-12 09:02:00'));
        $n->c->droitDeDicter()->oublier();
        $n->get('/abonnement?saisir=1');
        self::assertSame('/abonnement', $n->post('/abonnement/code', ['code' => 'FIDELE'])->headers->get('Location'));
        self::assertSame(['FIDELE', 'NEUF'], $this->colonne("SELECT c.code FROM code_promo_utilisation u JOIN code_promo c ON c.id = u.code_promo_id WHERE u.artisan_id = {$this->jeu->a} ORDER BY c.code"));
        // Les deux réductions passées, aucun des deux codes ne resert.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET prix_normal_centimes = NULL, reduit_restant = 0, montant_centimes = 3900 WHERE id = {$a['id']}");
        $n->get('/abonnement?saisir=1');
        self::assertSame('/abonnement?code=FIDELE', $n->post('/abonnement/code', ['code' => 'FIDELE'])->headers->get('Location'));
        self::assertStringContainsString('Vous avez déjà utilisé ce code.', self::lisible((string) $n->get('/abonnement?code=FIDELE')->getContent()));
    }

    public function testPayrexxRefuseLePrixReduitDUnAbonne(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau');
        $n->post('/abonnement', ['rythme' => 'mois']);
        $a = $this->dernier();
        $n->c->traitementPayrexx()->traiter(self::confirme(1001, (string) $a['numero'], 3900), self::a('2026-12-12 09:02:00'));
        $n->c->droitDeDicter()->oublier();
        $this->panneMontant = true;
        $n->get('/abonnement?saisir=1');
        $n->post('/abonnement/code', ['code' => 'FIDELE']);
        self::assertSame([3900, null, 0], [(int) $this->dernier()['montant_centimes'], $this->dernier()['prix_normal_centimes'], (int) $this->dernier()['reduit_restant']]);
        self::assertStringContainsString("Le code n'a pas été appliqué. Réessayez dans quelques minutes.", self::lisible((string) $n->get('/abonnement')->getContent()));
    }
}
