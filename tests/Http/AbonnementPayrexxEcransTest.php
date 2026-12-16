<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les écrans de l'abonné payé par Payrexx (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 7 ; maquette validée P1 à
 * P9 ; registre D-0025, D-0026, D-0029, D-0042, D-0047, D-0057). Mode simulé : aucun appel à Payrexx.
 */
final class AbonnementPayrexxEcransTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-20 10:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        // Les offres gratuites restantes, dictées : le compte vit de son abonnement.
        $enregistrements = new \OffreGen\Donnees\DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 4; $i++) {
            $enregistrements->creer(\OffreGen\Audio\Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-01 09:00:00', new \DateTimeZone('UTC')));
        }
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule'] + $this->dossiers->env()));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** Un abonnement Payrexx payé le 7 décembre, posé comme le webhook le laisse. */
    private function abonne(string $autre = ''): int
    {
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', new \DateTimeImmutable('2026-12-07 09:00:00', new \DateTimeZone('UTC')));
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 09:00:00', debut = '2026-12-07', fin = '2027-01-07', payrexx_statut = 'active'"
            . ($autre === '' ? '' : ", $autre") . ' WHERE id = ' . (int) $ligne['id']);
        return (int) $ligne['id'];
    }

    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function testLaFenetreDAbonnementValidee(): void
    {
        $n = $this->connecte();
        $mois = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        foreach (['Vos prochaines offres, en quelques minutes', '25 offres par mois', 'Sans engagement', 'CHF 48 économisés par an', 'Prix hors TVA.',
                  "S'abonner · CHF 39 / mois", 'Carte ou TWINT · Résiliable à tout moment', '30 jours satisfait ou remboursé', 'Sur mesure'] as $texte) {
            self::assertStringContainsString($texte, $mois);
        }
        self::assertStringNotContainsString('au lieu de', $mois, 'D-0042');
        self::assertStringContainsString('data-natif', $mois, 'le navigateur suit la redirection vers Payrexx');
        $an = self::lisible((string) $n->get('/abonnement/nouveau?rythme=an')->getContent());
        self::assertStringContainsString("S'abonner · CHF 420 / an", $an);
        self::assertStringContainsString('Carte ou TWINT · CHF 420 facturés annuellement', $an);
    }

    /** Sans Payrexx ici, le navigateur bloquerait la redirection du formulaire vers la page de paiement. */
    public function testLaPolitiqueDeSecuriteLaisseAllerVersPayrexx(): void
    {
        $csp = (string) $this->connecte()->get('/abonnement/nouveau')->headers->get('Content-Security-Policy');
        self::assertStringContainsString("form-action 'self' https://*.payrexx.com;", $csp);
    }

    public function testLEcranDUnAbonne(): void
    {
        $this->abonne();
        $page = self::lisible((string) $this->connecte()->get('/abonnement')->getContent());
        foreach (['Abonnement ouvert. 25 offres par mois.', 'Dicta Solo, au mois', 'repart le 7 janvier 2027', 'Prochain paiement : 7 janvier 2027, CHF 39',
                  'Arrêter le renouvellement'] as $texte) {
            self::assertStringContainsString($texte, $page);
        }
        self::assertStringNotContainsString('QR-facture', $page);
    }

    /** D-0429 : Dicta prélève 3 jours avant l'échéance ; D-0431 : le premier renouvellement, la garantie passée. */
    public function testLeProchainPaiementTombeTroisJoursAvantLEcheance(): void
    {
        $id = $this->abonne('payrexx_jeton = 800');
        $page = self::lisible((string) $this->connecte()->get('/abonnement')->getContent());
        self::assertStringContainsString('Prochain paiement : 6 janvier 2027, CHF 39', $page, '30 jours après le 7 décembre');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:00:00' WHERE id = $id");
        $page = self::lisible((string) $this->connecte()->get('/abonnement')->getContent());
        self::assertStringContainsString('Prochain paiement : 4 janvier 2027, CHF 39', $page);
    }

    /** D-0431 : arrêté après le prélèvement de la période suivante, l'abonné dicte jusqu'au terme du mois payé. */
    public function testArreterApresLePrelevementLaisseLeMoisPaye(): void
    {
        $id = $this->abonne("payrexx_jeton = 800, debut = '2027-01-07', fin = '2027-02-07'");
        $this->horloge->modify('2027-01-05 10:00:00');
        $n = $this->connecte();
        self::assertStringContainsString("Vous dictez jusqu'au 7 février", self::lisible((string) $n->get('/abonnement')->getContent()));
        $n->post('/abonnement/arreter', []);
        $ligne = BaseDeTest::ligne("SELECT fin, payrexx_statut FROM abonnement WHERE id = $id");
        self::assertSame(['fin' => '2027-02-07', 'payrexx_statut' => 'cancelled'], $ligne);
    }

    /** D-0429 : refusé avant l'échéance, la dictée reste ouverte et l'écran dit le jour où elle fermera. */
    public function testRefuseAvantLEcheanceLaDicteeResteOuverte(): void
    {
        $this->abonne("payrexx_jeton = 800, refuse_le = '2027-01-03 23:30:00'");
        $this->horloge->modify('2027-01-05 10:00:00');
        $n = $this->connecte();
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('refusé. Sans paiement, la dictée ferme le 7 janvier', $page);
        self::assertStringContainsString('Changer de moyen de paiement', $page);
        self::assertStringNotContainsString('Prochain paiement', $page);
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        $this->horloge->modify('2027-01-07 10:00:00');
        self::assertFalse($this->connecte()->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
    }

    /** Passage d'Équipe à Solo (D-0432, D-0435) : la fenêtre, la case « J'ai compris », puis « Garder Équipe ». */
    public function testPasserDEquipeASoloPuisGarderEquipe(): void
    {
        $id = $this->abonne("formule = 'equipe', montant_centimes = 7900, payrexx_jeton = 800");
        BaseDeTest::pdo()->exec("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le)
            VALUES ({$this->jeu->a}, 'noe@exemple.ch', 'Noé Essai', 'x', 'membre', '2026-12-08 09:00:00', '2026-12-08 09:30:00')");
        $n = $this->connecte();
        self::assertStringContainsString('href="/abonnement/solo" data-en-feuille>Passer à Solo', (string) $n->get('/abonnement')->getContent());
        $fenetre = self::lisible(strip_tags((string) $n->get('/abonnement/solo')->getContent()));
        foreach (["Noé Essai perd l'accès le 7 janvier 2027. Ses offres restent dans votre compte.", '25 offres par mois au lieu de 100.',
                  "L'abonnement Équipe court jusqu'au 7 janvier 2027. Ensuite, CHF 39 par mois.", "J'ai compris que mon équipe perd l'accès.",
                  'Passer à Solo', 'Garder Équipe'] as $texte) {
            self::assertStringContainsString($texte, $fenetre);
        }
        self::assertStringNotContainsString('remboursement', $fenetre);
        // Sans la case cochée, rien ne se programme.
        self::assertSame('/abonnement/solo', $n->post('/abonnement/solo', [])->headers->get('Location'));
        self::assertNull(BaseDeTest::ligne("SELECT passage_solo_le FROM abonnement WHERE id = $id")['passage_solo_le']);
        $n->get('/abonnement/solo');
        self::assertSame('/abonnement', $n->post('/abonnement/solo', ['compris' => '1'])->headers->get('Location'));
        self::assertSame('2027-01-07', BaseDeTest::ligne("SELECT passage_solo_le FROM abonnement WHERE id = $id")['passage_solo_le']);
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Passage à Solo le 7 janvier 2027.', $page);
        // Garantie de 30 jours depuis le 7 décembre (D-0431) : le prélèvement au prix de Solo part le 6 janvier.
        self::assertStringContainsString('Prochain paiement : 6 janvier 2027, CHF 39 (Solo)', $page);
        self::assertStringNotContainsString('href="/abonnement/solo"', $page);
        self::assertStringContainsString('href="/abonnement/garder" data-en-feuille>Garder Équipe', $page);
        self::assertStringContainsString('Vous souhaitez finalement garder Équipe', self::lisible((string) $n->get('/abonnement/garder')->getContent()));
        $n->post('/abonnement/garder', []);
        self::assertNull(BaseDeTest::ligne("SELECT passage_solo_le FROM abonnement WHERE id = $id")['passage_solo_le']);
        self::assertStringContainsString('Prochain paiement : 6 janvier 2027, CHF 79', self::lisible((string) $n->get('/abonnement')->getContent()));
    }

    /** Conditions générales art. 7.8 : moins de 4 jours avant l'échéance, le passage glisse au terme de la période suivante. */
    public function testPasserASoloMoinsDe4JoursAvantGlisseDUnePeriode(): void
    {
        $this->abonne("formule = 'equipe', montant_centimes = 7900, payrexx_jeton = 800");
        $this->horloge->modify('2027-01-04 10:00:00');
        $fenetre = self::lisible((string) $this->connecte()->get('/abonnement/solo')->getContent());
        self::assertStringContainsString("L'abonnement Équipe court jusqu'au 7 février.", $fenetre);
    }

    /** D-0026, D-0044 : arrêté, l'accès court jusqu'au bout de la période. */
    public function testArreterLeRenouvellement(): void
    {
        $id = $this->abonne();
        $n = $this->connecte();
        $n->get('/abonnement');
        self::assertSame('/abonnement', $n->post('/abonnement/arreter', [])->headers->get('Location'));
        self::assertSame('cancelled', BaseDeTest::ligne("SELECT payrexx_statut FROM abonnement WHERE id = $id")['payrexx_statut']);
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString("Renouvellement arrêté. Dictée jusqu'au 7 janvier 2027.", $page);
        self::assertStringNotContainsString('Prochain paiement', $page);
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
    }

    /** P2 B : refusé, le ruban et sa fenêtre qui s'ouvre seule ; le micro mène au paiement. */
    public function testUnPrelevementRefuse(): void
    {
        $this->abonne("refuse_le = '2027-01-07 02:00:00'");
        $this->horloge->modify('2027-01-07 10:00:00');
        $n = $this->connecte();
        $accueil = self::lisible((string) $n->get('/')->getContent());
        self::assertStringContainsString('Paiement refusé', $accueil);
        self::assertStringContainsString('href="/abonnement/refus" data-en-feuille data-ouvrir-seul="refus"', $accueil);
        self::assertStringContainsString('class="micro-central verrou" href="/abonnement/refus" data-en-feuille', $accueil, 'le micro mène au paiement');
        self::assertStringNotContainsString('chiffrés en', $accueil, 'un abonné refusé ne voit pas la carte de vente (recette du 7 décembre)');
        $feuille = self::lisible((string) $n->get('/abonnement/refus')->getContent());
        self::assertStringContainsString('La dictée est fermée. Vos offres restent accessibles.', $feuille);
        // Registre D-0270 : un seul bouton, « Payer », avec le montant ; carte ou TWINT au choix.
        self::assertStringContainsString('action="/abonnement/payer"', $feuille);
        self::assertStringContainsString('Payer · CHF 39', $feuille);
        self::assertStringContainsString('Carte ou TWINT, celui de votre choix.', $feuille);
        self::assertStringNotContainsString('Changer de carte', $feuille);
        self::assertStringContainsString('Plus tard', $feuille);
        // Mode simulé : « Payer » ouvre une nouvelle tentative, sur la page de paiement imitée.
        $n->get('/abonnement/refus');
        self::assertStringStartsWith('/payrexx/simule/DICTA-2027-', (string) $n->post('/abonnement/payer', [])->headers->get('Location'));
    }

    /** P1 B : de retour de Payrexx, « Abonnement ouvert » dès que l'abonnement l'est. */
    public function testAuRetourLeBandeauAbonnementOuvert(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/retour?payrexx=paye');
        self::assertStringNotContainsString('Abonnement ouvert', self::lisible((string) $n->get('/')->getContent()), 'pas encore confirmé');
        $this->abonne();
        $n->c->droitDeDicter()->oublier();
        self::assertStringContainsString('Abonnement ouvert. 25 offres par mois.', self::lisible((string) $n->get('/')->getContent()));
        self::assertStringNotContainsString('Abonnement ouvert', self::lisible((string) $n->get('/')->getContent()), 'une seule fois');
    }

    /** SPEC A7, D-0047 : préremplie, envoyée à Xavier. */
    public function testSurMesure(): void
    {
        $n = $this->connecte();
        $page = self::lisible((string) $n->get('/sur-mesure')->getContent());
        self::assertStringContainsString('value="a@exemple.ch"', $page);
        $r = $n->post('/sur-mesure', ['offres' => '200', 'utilisateurs' => '8', 'entreprise' => 'Peinture A', 'courriel' => 'a@exemple.ch', 'telephone' => '032 000 00 00']);
        self::assertSame(['303', '/'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        $n->c->apresReponse()->executer();
        $courriels = implode("\n", array_map(static fn (string $f): string => (string) file_get_contents($f), $this->dossiers->courriels()));
        self::assertStringContainsString('environ 200 offres par mois, 8 utilisateurs', str_replace("\u{00A0}", ' ', $courriels));
        $n->get('/sur-mesure');
        self::assertSame(422, $n->post('/sur-mesure', ['offres' => '', 'utilisateurs' => '8', 'entreprise' => 'Peinture A', 'courriel' => 'a@exemple.ch'])->getStatusCode());
    }
}

