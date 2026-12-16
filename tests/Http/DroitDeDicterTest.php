<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\Statut;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OffreGen\Tests\Outils\RequetesComptees;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le droit de dicter d'un compte gratuit (docs/plans/2026-12-06_parcours-achat/SPEC.md, A2 à A6) : dès la demande
 * d'abonnement, la dictée rouvre ; elle se referme passé l'échéance sans paiement, au terme de la période, à
 * l'annulation, et au quota de 25 offres par mois. Chaque point d'entrée d'une dictée le consulte : l'envoi du
 * fichier, les tranches envoyées pendant qu'on parle, la relance d'un échec ; le micro de la barre et la feuille
 * de dictée le montrent.
 *
 * Un envoi vide suffit à lire le droit : le refus passe avant le fichier (429), un compte ouvert répond « Choisissez
 * un fichier audio. » (422).
 */
final class DroitDeDicterTest extends TestCase
{
    private const IBAN = 'CH9300762011623852957';
    private const REFUS_GRATUIT = 'Vous avez utilisé vos 5 offres gratuites. Pour continuer, choisissez votre formule.';

    private Jeu $jeu;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-06 10:00:00', 'UTC');
        // A : compte gratuit, ses 5 offres dictées (une par le jeu, quatre ici).
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        $this->dicter(4, '2026-12-01 09:00:00');
    }

    private function dicter(int $nombre, string $quand, int $artisan = 0): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($artisan === 0 ? $this->jeu->a : $artisan));
        for ($i = 0; $i < $nombre; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable($quand, new \DateTimeZone('UTC')));
        }
    }

    /** @return array<string, mixed> */
    private function abonner(string $rythme = 'mois', string $quand = '2026-12-06 10:00:00'): array
    {
        return (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))
            ->ouvrir('solo', $rythme, new \DateTimeImmutable($quand, new \DateTimeZone('UTC')), self::IBAN);
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private static function lisible(string $html): string
    {
        return html_entity_decode(str_replace("\u{00A0}", ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * L'envoi d'une dictée, sans fichier : [code, texte de la page].
     *
     * @return array{int, string}
     */
    private function envoyer(Navigateur $n): array
    {
        $n->get('/');
        $r = $n->post('/import', []);
        return [$r->getStatusCode(), self::lisible((string) $r->getContent())];
    }

    private function assertOuvert(Navigateur $n): void
    {
        [$code, $page] = $this->envoyer($n);
        self::assertSame(422, $code, $page);
        self::assertStringContainsString('Choisissez un fichier audio.', $page);
    }

    private function assertRefuse(Navigateur $n, string $phrase): void
    {
        [$code, $page] = $this->envoyer($n);
        self::assertSame(429, $code);
        self::assertStringContainsString($phrase, $page);
    }

    public function testAuPlafondSansAbonnementLaDicteeResteFermee(): void
    {
        $n = $this->connecte();
        $this->assertRefuse($n, self::REFUS_GRATUIT);
        self::assertSame(['ouvert' => false, 'motif' => 'gratuit'], array_slice($n->c->droitDeDicter()->pour($this->jeu->a), 0, 2));
    }

    public function testDesLaDemandeLaDicteeRouvreEtLeMicroDicte(): void
    {
        $this->abonner();
        $n = $this->connecte();
        $this->assertOuvert($n);
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([true, null, 25], [$droit['ouvert'], $droit['motif'], $droit['restantes']]);
        self::assertSame('actif', $droit['abonnement']['etat'] ?? null);
        // Le micro de la barre dicte au lieu de mener aux formules, la feuille de dictée ne refuse plus.
        $page = (string) $n->get('/')->getContent();
        self::assertStringContainsString('<button class="micro-central"', $page);
        self::assertStringNotContainsString('micro-central verrou', $page);
        self::assertStringNotContainsString('data-epuise', $page);
    }

    public function testPasseLEcheanceSansPaiementLaDicteeSeReferme(): void
    {
        $this->abonner();
        $n = $this->connecte();
        $this->horloge->modify('2026-12-11 22:59:00');
        $this->assertOuvert($n);
        $this->horloge->modify('2026-12-11 23:00:00');
        $refus = "Le paiement de votre facture du 6 décembre n'est pas encore arrivé. La dictée reprend dès sa réception.";
        $this->assertRefuse($n, $refus);
        self::assertSame('retard', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
        $page = self::lisible((string) $n->get('/')->getContent());
        self::assertStringContainsString('data-epuise="' . $refus . '"', $page);
        // Le paiement marqué rouvre la dictée.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-12 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $this->assertOuvert($n);
    }

    public function testAuTermeLeCompteRetrouveLesOffresGratuitesFaites(): void
    {
        $this->abonner();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-08 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $n = $this->connecte();
        $this->horloge->modify('2027-01-06 22:59:00');
        $this->assertOuvert($n);
        $this->horloge->modify('2027-01-06 23:00:00');
        $this->assertRefuse($n, self::REFUS_GRATUIT);
        self::assertSame('termine', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
    }

    public function testAnnuleLaDicteeSeReferme(): void
    {
        $abonnement = $this->abonner();
        $n = $this->connecte();
        $this->assertOuvert($n);
        self::assertTrue((new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->annuler((int) $abonnement['id'], $this->horloge->now()));
        $this->assertRefuse($n, self::REFUS_GRATUIT);
        self::assertSame('gratuit', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
    }

    public function testAuMoisLeQuotaDeVingtOffresRefuseJusquALaFin(): void
    {
        $this->abonner();
        $n = $this->connecte();
        // Dictées avant la demande : elles ne comptent pas dans le mois d'abonnement.
        $this->dicter(24, '2026-12-08 08:00:00');
        $this->dicter(1, '2026-12-08 09:00:00');
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = '" . Statut::ECHEC . "' WHERE artisan_id = {$this->jeu->a} AND recu_le = '2026-12-08 09:00:00'");
        $this->horloge->modify('2026-12-10 10:00:00');
        self::assertSame(1, $n->c->droitDeDicter()->pour($this->jeu->a)['restantes'], 'Un échec ne compte pas.');
        $this->assertOuvert($n);
        $this->dicter(1, '2026-12-10 09:00:00');
        $this->assertRefuse($n, 'Vous avez dicté vos 25 offres de ce mois. Votre abonnement se termine le 6 janvier 2027.');
        self::assertSame('quota', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
    }

    /** Le refus dit le nombre de la formule : 100 pour Équipe (le texte disait 25, 16.12). */
    public function testAuPlafondEquipeLeRefusDitCentOffres(): void
    {
        (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))
            ->ouvrir('equipe', 'mois', new \DateTimeImmutable('2026-12-06 10:00:00', new \DateTimeZone('UTC')), self::IBAN);
        $n = $this->connecte();
        $this->horloge->modify('2026-12-10 10:00:00');
        $this->dicter(100, '2026-12-10 09:00:00');
        $this->assertRefuse($n, 'Vous avez dicté vos 100 offres de ce mois.');
    }

    public function testALAnneeLeCompteurRepartChaqueMois(): void
    {
        $this->abonner('an');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-08 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $n = $this->connecte();
        $this->dicter(25, '2026-12-20 08:00:00');
        $this->horloge->modify('2027-01-05 10:00:00');
        $this->assertRefuse($n, 'Vous avez dicté vos 25 offres de ce mois. Le compteur repart le 6 janvier.');
        $this->horloge->modify('2027-01-05 23:00:00');
        $this->assertOuvert($n);
        self::assertSame(25, $n->c->droitDeDicter()->pour($this->jeu->a)['restantes']);
    }

    /**
     * Revue du 6 décembre, correction 1 : un abonnement arrivé à son terme sans paiement a déjà donné sa dictée avant
     * paiement ; le suivant attend le sien, et le paiement ouvre ses 25 offres.
     */
    public function testApresUnAbonnementTermineSansPaiementLeSuivantAttendSonPaiement(): void
    {
        $this->abonner();
        $this->abonner(quand: '2027-01-08 10:00:00');
        $this->horloge->modify('2027-01-08 10:00:00');
        $n = $this->connecte();
        $this->assertRefuse($n, "Le paiement de votre facture du 8 janvier n'est pas encore arrivé. La dictée reprend dès sa réception.");
        self::assertSame('retard', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2027-01-08 11:00:00' WHERE artisan_id = {$this->jeu->a} AND debut = '2027-01-08'");
        $this->assertOuvert($n);
        self::assertSame(25, $n->c->droitDeDicter()->pour($this->jeu->a)['restantes']);
    }

    /** Un abonnement payé puis annulé par l'administration (remboursé) a été payé : il ne retire pas la dictée avant paiement. */
    public function testUnAbonnementPayePuisRembourseLaisseLaDicteeAvantPaiement(): void
    {
        $premier = $this->abonner();
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', paye_le = '2026-12-07 08:00:00', annule_le = '2026-12-08 08:00:00' WHERE id = {$premier['id']}");
        $this->abonner(quand: '2026-12-09 10:00:00');
        $this->horloge->modify('2026-12-09 10:00:00');
        $this->assertOuvert($this->connecte());
    }

    /**
     * Revue du 6 décembre, correction 6 : le droit de dicter se calcule une fois par requête (« Mes offres » le
     * calculait neuf fois : ruban, onglets, feuille de dictée, carte...). Une autre requête le recalcule.
     */
    public function testLeDroitSeCalculeUneFoisParRequete(): void
    {
        $this->abonner();
        $n = $this->connecte();
        $courant = 'FROM abonnement WHERE artisan_id = :a AND statut <> :annule';
        self::assertSame(1, RequetesComptees::compter(BaseDeTest::pdo(), $courant, static fn () => self::assertSame(200, $n->get('/')->getStatusCode())));
        self::assertSame(1, RequetesComptees::compter(BaseDeTest::pdo(), $courant, static fn () => $n->get('/')));
        // Entre deux requêtes, rien n'est gardé : le paiement marqué se voit tout de suite.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-06 11:00:00' WHERE artisan_id = {$this->jeu->a}");
        self::assertSame('paye', $n->c->droitDeDicter()->pour($this->jeu->a)['abonnement']['statut'] ?? null);
    }

    /**
     * Revue du 6 décembre, correction 8 : à l'année, la dernière fenêtre va jusqu'à la fin de l'abonnement ; le compteur
     * ne repart pas, le refus dit la fin.
     */
    public function testALAnneeLaDerniereFenetreDitLaFinDeLAbonnement(): void
    {
        $this->abonner('an');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-08 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $n = $this->connecte();
        $this->dicter(25, '2027-11-10 08:00:00');
        $this->horloge->modify('2027-11-20 10:00:00');
        $this->assertRefuse($n, 'Vous avez dicté vos 25 offres de ce mois. Votre abonnement se termine le 6 décembre.');
        $this->horloge->modify('2027-10-20 10:00:00');
        $this->dicter(25, '2027-10-10 08:00:00');
        $this->assertRefuse($n, 'Vous avez dicté vos 25 offres de ce mois. Le compteur repart le 6 novembre.');
    }

    /** Les tranches envoyées pendant qu'on parle passent par le même droit. */
    public function testLesTranchesSontRefuseesQuandLaDicteeEstFermee(): void
    {
        $n = $this->connecte();
        $n->get('/');
        $r = $n->post('/dictees/' . str_repeat('a', 32) . '/tranches', ['debut' => '0', 'tailles' => '10'], json: true);
        self::assertSame(429, $r->getStatusCode());
        self::assertStringContainsString('offres gratuites', self::lisible((string) $r->getContent()));
    }

    /** Relancer un échec redonne une dictée au traitement : refusé aussi, dictée fermée. */
    public function testLaRelanceDUnEchecEstRefuseeQuandLaDicteeEstFermee(): void
    {
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = '" . Statut::ECHEC . "' WHERE uuid = '{$this->jeu->uuid['a']}'");
        $this->dicter(1, '2026-12-02 09:00:00');
        $n = $this->connecte();
        $n->get('/');
        $r = $n->post('/enregistrements/' . $this->jeu->uuid['a'] . '/reessayer', []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('/', $r->headers->get('Location'));
        self::assertSame(Statut::ECHEC, BaseDeTest::ligne("SELECT statut FROM enregistrement WHERE uuid = '{$this->jeu->uuid['a']}'")['statut']);
    }

    /** Ce qui ne doit pas bouger (SPEC, contraintes) : un compte sans plafond dicte, abonnement ou non. */
    public function testUnCompteSansPlafondNEstPasConcerne(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = NULL WHERE id = {$this->jeu->a}");
        $n = $this->connecte();
        $this->assertOuvert($n);
        self::assertSame(['ouvert' => true, 'motif' => null, 'refus' => null, 'abonnement' => null, 'restantes' => null], $n->c->droitDeDicter()->pour($this->jeu->a));
    }

    public function testLeDroitDUnAutreCompteNeVoitPasCetAbonnement(): void
    {
        $this->abonner();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->b}");
        $this->dicter(4, '2026-12-01 09:00:00', $this->jeu->b);
        $droit = Monde::conteneur($this->horloge)->droitDeDicter()->pour($this->jeu->b);
        self::assertSame([false, 'gratuit', null], [$droit['ouvert'], $droit['motif'], $droit['abonnement']]);
        self::assertSame(Abonnement::ATTENTE, BaseDeTest::ligne("SELECT statut FROM abonnement WHERE artisan_id = {$this->jeu->a}")['statut']);
    }
}
