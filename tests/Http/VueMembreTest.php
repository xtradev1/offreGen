<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 8 ; D-0046, D-0109, D-0110, D-0361) : ce que voit
 * un membre. Mes prix (D-0438), des réglages à lui (courriels, mot de passe), qui gère l'entreprise, et un message
 * clair quand l'abonnement n'est pas payé.
 */
final class VueMembreTest extends TestCase
{
    private const MOT_DE_PASSE_LEA = 'Lea-mot-de-passe-2026';

    private Jeu $jeu;
    private int $lea;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        // Un client réel est né compte gratuit (offres_max posé) : c'est là que l'abonnement règle la dictée (DroitDeDicter).
        BaseDeTest::pdo()->exec("UPDATE artisan SET contact_nom = 'Camille Test', offres_max = 5 WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen, payrexx_statut)
            VALUES ({$this->jeu->a}, 'equipe', 'mois', 7900, 'DICTA-TEST-0001', '2026-12-01 09:00:00', '2026-12-01', '2027-01-01', '2026-12-06', 'paye', '2026-12-01 09:05:00', 'payrexx', 'active')");
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le)
            VALUES (:a, 'lea@exemple.ch', 'Léa Essai', :h, 'membre', '2026-12-10 09:00:00', '2026-12-10 09:30:00')");
        $requete->execute(['a' => $this->jeu->a, 'h' => password_hash(self::MOT_DE_PASSE_LEA, PASSWORD_ARGON2ID)]);
        $this->lea = (int) BaseDeTest::pdo()->lastInsertId();
    }

    private function lea(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        self::assertSame(303, $n->connecter('lea@exemple.ch', self::MOT_DE_PASSE_LEA)->getStatusCode());
        return $n;
    }

    /** D-0438 (16.12) : un membre change les prix de l'entreprise ; l'import d'anciennes offres reste au titulaire. */
    public function testUnMembreGereLesPrixSansImporter(): void
    {
        $lea = $this->lea();
        $page = (string) $lea->get('/')->getContent();
        self::assertStringContainsString('href="/catalogue"', $page);
        $catalogue = $lea->get('/catalogue');
        self::assertSame(200, $catalogue->getStatusCode());
        self::assertStringNotContainsString('href="/import-catalogue"', (string) $catalogue->getContent());
        self::assertSame(404, $lea->get('/import-catalogue')->getStatusCode());
        $produit = (int) $this->jeu->produit['a'];
        $lea->get('/catalogue/' . $produit);
        $r = $lea->post('/catalogue/' . $produit, ['designation' => 'Peinture murale a', 'unite' => 'm²', 'prix' => '21.50', 'categorie' => (string) BaseDeTest::ligne("SELECT categorie FROM produit WHERE id = $produit")['categorie']]);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        self::assertSame(2150, (int) BaseDeTest::ligne("SELECT prix_centimes FROM produit WHERE id = $produit")['prix_centimes']);
        self::assertStringContainsString('href="/reglages"', $page);
    }

    public function testLesReglagesDUnMembre(): void
    {
        $page = (string) $this->lea()->get('/reglages/courriels')->getContent();
        self::assertStringContainsString('Entreprise et abonnement', $page);
        self::assertStringContainsString('gérés par Camille Test.', $page);
        self::assertStringContainsString('href="/catalogue"', $page, 'Mes prix dans les réglages d’un membre (D-0438)');
        foreach (['/reglages/entreprise', '/reglages/marque', '/abonnement', '/reglages/equipe'] as $lien) {
            self::assertStringNotContainsString('href="' . $lien . '"', $page, "$lien dans les réglages d'un membre");
        }
        self::assertStringContainsString('href="/reglages/mot-de-passe"', $page);
        $grille = (string) $this->lea()->get('/reglages')->getContent();
        self::assertStringContainsString('lea@exemple.ch', $grille);
        self::assertStringNotContainsString('>a@exemple.ch<', $grille, 'l’adresse du titulaire');
        // Ses courriels à lui ; le suivi de la semaine va au titulaire (D-0110).
        self::assertStringNotContainsString('name="suivi"', $page);
    }

    public function testUnMembreRegleSesCourrielsSansToucherAuxSiensDuTitulaire(): void
    {
        $lea = $this->lea();
        $lea->get('/reglages/courriels');
        self::assertSame(303, $lea->post('/reglages/courriels', ['dictee_echec' => '1'])->getStatusCode());
        self::assertSame(['courriel_offre_prete' => 0, 'courriel_dictee_echec' => 1], BaseDeTest::ligne("SELECT courriel_offre_prete, courriel_dictee_echec FROM personne WHERE id = $this->lea"));
        self::assertSame(['courriel_offre_prete' => 1, 'courriel_suivi' => 1], BaseDeTest::ligne("SELECT courriel_offre_prete, courriel_suivi FROM artisan WHERE id = {$this->jeu->a}"));
    }

    public function testAbonnementNonPayeLeMembreSaitPourquoiEtAQuiParler(): void
    {
        // Refusé le jour de l'échéance : la dictée ferme (D-0429 : refusé avant, elle resterait ouverte jusqu'à l'échéance).
        BaseDeTest::pdo()->exec("UPDATE abonnement SET refuse_le = '2026-12-13 03:00:00', debut = '2026-11-13', fin = '2026-12-13' WHERE artisan_id = {$this->jeu->a}");
        $page = (string) $this->lea()->get('/')->getContent();
        self::assertStringContainsString('<b>Abonnement non payé, dictée fermée.</b> Voir avec Camille Test.', $page);
        self::assertStringContainsString('aria-label="Abonnement non payé, dictée fermée."', $page);
        self::assertStringNotContainsString('href="/abonnement', $page, 'un membre ne paie pas');
    }

    /** D-0446 (16.12) : au plafond du mois, le membre ne voyait qu'un micro au cadenas, sans un mot. */
    public function testAuPlafondLeMembreSaitPourquoiEtAQuiParler(): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 100; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-10 09:00:00', new \DateTimeZone('UTC')));
        }
        $n = $this->lea();
        self::assertSame('quota', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
        $page = (string) $n->get('/')->getContent();
        self::assertStringContainsString('<b>Les 100 offres du mois sont faites.</b> Voir avec Camille Test.', $page);
        self::assertStringNotContainsString('Abonnement non payé', $page);
        self::assertStringNotContainsString('href="/abonnement', $page, 'un membre ne paie pas');
    }

    /** Le titulaire au plafond garde son refus dans la feuille de dictée : l'alerte du membre ne le concerne pas. */
    public function testAuPlafondLeTitulaireNALePasLAlerteDuMembre(): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 100; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-10 09:00:00', new \DateTimeZone('UTC')));
        }
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        $n->connecter('a@exemple.ch');
        self::assertSame('quota', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
        self::assertStringNotContainsString('offres du mois sont faites', (string) $n->get('/')->getContent());
    }

    /** Retiré par le passage à Solo (D-0435) : la connexion dit le minimum, sans parler d'équipe. */
    public function testUnMembreRetireParLePassageASoloLitQueCeCompteNEstPlusValable(): void
    {
        $n = $this->lea();
        BaseDeTest::pdo()->exec("UPDATE personne SET statut = 'retiree', courriel = NULL, mot_de_passe = NULL, version_session = version_session + 1, motif_retrait = 'solo' WHERE id = {$this->lea}");
        $n->get('/reglages/courriels');
        $page = (string) $n->get('/connexion')->getContent();
        self::assertStringContainsString("Ce compte n'est plus valable. Voyez avec votre responsable.", html_entity_decode($page, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        self::assertStringNotContainsString('a été retiré', $page);
    }

    public function testLeTitulaireGardeSonMenu(): void
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        $n->connecter('a@exemple.ch');
        $page = (string) $n->get('/')->getContent();
        self::assertStringContainsString('href="/catalogue"', $page);
        self::assertStringNotContainsString('Abonnement non payé', $page);
    }
}
