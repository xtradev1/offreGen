<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 10 ; D-0111, D-0362) : depuis l'administration,
 * Xavier ferme un compte (accès coupé tout de suite, titulaire et membres), le rouvre, change de titulaire ; un compte
 * fermé depuis 30 jours est effacé et son adresse se libère.
 */
final class AdminEquipeTest extends TestCase
{
    private const MOT_DE_PASSE_LEA = 'Lea-mot-de-passe-2026';

    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;
    private int $lea;
    private int $ip = 1;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-14 10:00:00', 'UTC');
        // B est l'administrateur ; A, une entreprise Équipe avec Léa comme membre.
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->b}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET contact_nom = 'Camille Test' WHERE id = {$this->jeu->a}");
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le, courriel_offre_prete)
            VALUES (:a, 'lea@exemple.ch', 'Léa Essai', :h, 'membre', '2026-12-10 09:00:00', '2026-12-10 09:30:00', 0)");
        $requete->execute(['a' => $this->jeu->a, 'h' => password_hash(self::MOT_DE_PASSE_LEA, PASSWORD_ARGON2ID)]);
        $this->lea = (int) BaseDeTest::pdo()->lastInsertId();
        BaseDeTest::pdo()->exec("UPDATE offre SET dicte_par = NULL WHERE id = {$this->jeu->offre['a']}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function navigateur(string $courriel, string $motDePasse = Jeu::MOT_DE_PASSE): Navigateur
    {
        // Une adresse IP par navigateur : les refus attendus ne bloquent pas les connexions suivantes.
        // Payrexx simulé : la résiliation à la fermeture se note sans appeler Payrexx.
        $n = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['PAYREXX_MODE' => 'simule']), '198.51.100.' . $this->ip++);
        $n->connecter($courriel, $motDePasse);
        return $n;
    }

    private function connecte(Navigateur $n): bool
    {
        return $n->get('/reglages')->getStatusCode() !== 303 || $n->get('/reglages')->headers->get('Location') !== '/connexion';
    }

    public function testLaFicheMontreLesUtilisateurs(): void
    {
        $page = (string) $this->navigateur('b@exemple.ch')->get("/admin/artisans/{$this->jeu->a}")->getContent();
        self::assertStringContainsString('Camille Test</b> · a@exemple.ch · Titulaire', $page);
        self::assertStringContainsString('Léa Essai</b> · lea@exemple.ch · Membre', $page);
        self::assertStringContainsString('Faire titulaire', $page);
        self::assertStringContainsString('Fermer le compte', $page);
    }

    public function testFermerCoupeLAccesDeTousPuisRouvrirLeRend(): void
    {
        $titulaire = $this->navigateur('a@exemple.ch');
        $lea = $this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        self::assertTrue($this->connecte($titulaire));
        self::assertTrue($this->connecte($lea));
        $admin = $this->navigateur('b@exemple.ch');
        $admin->get("/admin/artisans/{$this->jeu->a}");
        self::assertSame(303, $admin->post("/admin/artisans/{$this->jeu->a}/fermer", [])->getStatusCode());
        self::assertFalse($this->connecte($titulaire), 'la session du titulaire tombe');
        self::assertFalse($this->connecte($lea), 'la session du membre tombe');
        self::assertFalse($this->connecte($this->navigateur('a@exemple.ch')), 'le titulaire ne se reconnecte pas');
        self::assertFalse($this->connecte($this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA)), 'le membre non plus');
        $fiche = (string) $admin->get("/admin/artisans/{$this->jeu->a}")->getContent();
        self::assertStringContainsString('Fermé le 14 décembre 2026.', $fiche);
        self::assertStringContainsString('Données effacées le 13 janvier 2027.', $fiche);
        $admin->post("/admin/artisans/{$this->jeu->a}/rouvrir", []);
        self::assertTrue($this->connecte($this->navigateur('a@exemple.ch')), 'rouvert, le titulaire entre de nouveau');
    }

    public function testUnCompteFermeDepuisTrenteJoursEstEfface(): void
    {
        $admin = $this->navigateur('b@exemple.ch');
        $admin->get("/admin/artisans/{$this->jeu->a}");
        $admin->post("/admin/artisans/{$this->jeu->a}/fermer", []);
        $c = Monde::conteneur($this->horloge, $this->dossiers->env());
        $this->horloge->modify('+29 days');
        self::assertSame(['effaces' => 0, 'erreurs' => 0], $c->suppressionDemos()->supprimerFermes());
        $this->horloge->modify('+2 days');
        self::assertSame(['effaces' => 1, 'erreurs' => 0], $c->suppressionDemos()->supprimerFermes());
        self::assertSame(0, BaseDeTest::compter('artisan', "id = {$this->jeu->a}"));
        self::assertSame(0, BaseDeTest::compter('personne'));
        self::assertFalse($c->artisans()->adressePrise('a@exemple.ch'), 'les adresses se libèrent');
        self::assertFalse($c->artisans()->adressePrise('lea@exemple.ch'));
        self::assertSame(1, BaseDeTest::compter('artisan', "id = {$this->jeu->b}"), 'les autres comptes restent');
    }

    public function testUnMembreDevientTitulaire(): void
    {
        $admin = $this->navigateur('b@exemple.ch');
        $admin->get("/admin/artisans/{$this->jeu->a}");
        self::assertSame(303, $admin->post("/admin/artisans/{$this->jeu->a}/titulaire", ['personne' => (string) $this->lea])->getStatusCode());
        self::assertSame(['courriel' => 'lea@exemple.ch', 'contact_nom' => 'Léa Essai', 'courriel_offre_prete' => 0], BaseDeTest::ligne("SELECT courriel, contact_nom, courriel_offre_prete FROM artisan WHERE id = {$this->jeu->a}"));
        self::assertSame(['courriel' => 'a@exemple.ch', 'nom' => 'Camille Test', 'statut' => 'membre', 'courriel_offre_prete' => 1], BaseDeTest::ligne("SELECT courriel, nom, statut, courriel_offre_prete FROM personne WHERE id = $this->lea"));
        // L'offre du titulaire d'avant est désormais celle du membre qu'il est devenu.
        self::assertSame(['dicte_par' => $this->lea], BaseDeTest::ligne("SELECT dicte_par FROM offre WHERE id = {$this->jeu->offre['a']}"));
        // Léa entre en titulaire, Camille en membre : chacun avec son mot de passe.
        $camille = $this->navigateur('a@exemple.ch');
        self::assertSame(404, $camille->get('/reglages/entreprise')->getStatusCode(), 'l’ancien titulaire est membre');
        $lea = $this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        self::assertSame(200, $lea->get('/reglages/entreprise')->getStatusCode(), 'la nouvelle titulaire règle l’entreprise');
    }

    /** Revue du 14.12 : un compte payant fermé garde ses abonnements (factures de Dicta), anonymisé ; ses adresses se libèrent. */
    public function testUnCompteFermeQuiAPayeEstAnonymiseEtGardeSesFactures(): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen, payrexx_statut)
            VALUES ({$this->jeu->a}, 'equipe', 'mois', 7900, 'DICTA-TEST-0001', '2026-12-01 09:00:00', '2026-12-01', '2027-01-01', '2026-12-06', 'paye', '2026-12-01 09:05:00', 'payrexx', 'active')");
        $admin = $this->navigateur('b@exemple.ch');
        $admin->get("/admin/artisans/{$this->jeu->a}");
        $admin->post("/admin/artisans/{$this->jeu->a}/fermer", []);
        self::assertSame(['payrexx_statut' => 'cancelled'], BaseDeTest::ligne("SELECT payrexx_statut FROM abonnement WHERE artisan_id = {$this->jeu->a}"), 'le renouvellement s’arrête');
        $c = Monde::conteneur($this->horloge, $this->dossiers->env());
        $this->horloge->modify('+31 days');
        self::assertSame(['effaces' => 1, 'erreurs' => 0], $c->suppressionDemos()->supprimerFermes());
        self::assertSame(1, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"), 'la facture de Dicta reste');
        self::assertSame(0, BaseDeTest::compter('offre', "artisan_id = {$this->jeu->a}"));
        self::assertSame(0, BaseDeTest::compter('personne'));
        self::assertFalse($c->artisans()->adressePrise('a@exemple.ch'));
        self::assertFalse($c->artisans()->adressePrise('lea@exemple.ch'));
        // Une seule fois : la nuit suivante, il n'y a plus rien à effacer.
        self::assertSame(['effaces' => 0, 'erreurs' => 0], $c->suppressionDemos()->supprimerFermes());
    }

    /** Revue du 14.12 : un lien d'oubli ouvert avant le changement de titulaire ne vaut plus rien après. */
    public function testChangerDeTitulaireFermeLesLiensOuverts(): void
    {
        $c = Monde::conteneur($this->horloge, $this->dossiers->env());
        $c->liensAcces()->demanderOubli('a@exemple.ch');
        self::assertSame(1, BaseDeTest::compter('jeton_acces', 'utilise_le IS NULL'));
        $admin = $this->navigateur('b@exemple.ch');
        $admin->get("/admin/artisans/{$this->jeu->a}");
        $admin->post("/admin/artisans/{$this->jeu->a}/titulaire", ['personne' => (string) $this->lea]);
        self::assertSame(0, BaseDeTest::compter('jeton_acces', 'utilise_le IS NULL'));
    }

    public function testUnCommercialNeFermeRien(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = 'commercial' WHERE id = {$this->jeu->b}");
        $commercial = $this->navigateur('b@exemple.ch');
        $commercial->get('/admin');
        self::assertSame(404, $commercial->post("/admin/artisans/{$this->jeu->a}/fermer", ['_csrf' => 'x'])->getStatusCode());
        self::assertSame(['ferme_le' => null], BaseDeTest::ligne("SELECT ferme_le FROM artisan WHERE id = {$this->jeu->a}"));
    }
}
