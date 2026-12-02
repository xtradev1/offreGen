<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\SecondFacteur;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * La fiche d'un membre et le droit administrateur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 6 ; maquette, e6
 * à e9 ; SPEC 7, 8, 12 à 14 ; K1). a est administrateur, second facteur installé ; b est commercial.
 */
final class SecondFacteurAdminTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;
    private Conteneur $c;
    private SecondFacteur $sf;
    /** @var array<int, string> la clé de chaque compte installé */
    private array $cles = [];
    /** @var array<int, list<string>> */
    private array $secours = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur($this->horloge, $this->dossiers->env());
        $this->sf = $this->c->secondFacteur();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Nina Rey' WHERE id = {$this->jeu->b}");
        $this->sf->basculer(true);
        $this->installer($this->jeu->a);
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function installer(int $id): void
    {
        $cle = $this->sf->nouvelleCle();
        $this->cles[$id] = $cle;
        $this->secours[$id] = $this->sf->confirmerInstallation($id, $cle, $this->code($id)) ?? self::fail('Installation refusée.');
    }

    private function code(int $id): string
    {
        $cle = $this->cles[$id] ?? '';
        if ($cle === '') {
            self::fail("Compte $id sans clé.");
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    /** Connecté avec son code (ou sans, si le second facteur ne lui est pas demandé). */
    private function connecte(int $id, string $courriel, bool $retenir = false): Navigateur
    {
        $n = new Navigateur($this->c);
        $r = $n->connecter($courriel);
        if ($r->headers->get('Location') === '/connexion/code') {
            $n->get('/connexion/code');
            $this->horloge->sleep(30);
            self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code($id)] + ($retenir ? ['retenir' => '1'] : []))->getStatusCode());
        }
        return $n;
    }

    private function admin(bool $retenir = false): Navigateur
    {
        return $this->connecte($this->jeu->a, 'a@exemple.ch', $retenir);
    }

    private function fiche(Navigateur $n, int $id): string
    {
        $page = $n->get("/admin/equipe/$id");
        self::assertSame(200, $page->getStatusCode());
        return (string) $page->getContent();
    }

    private function administrateur(int $id): int
    {
        return (int) BaseDeTest::ligne("SELECT administrateur FROM artisan WHERE id = $id")['administrateur'];
    }

    public function testLaFicheMontreLaSecuriteDuMembre(): void
    {
        $this->installer($this->jeu->b);
        $this->sf->utiliserCodeSecours($this->jeu->b, $this->secours[$this->jeu->b][0]);
        $fiche = $this->fiche($this->admin(), $this->jeu->b);
        self::assertStringContainsString('Code du téléphone installé le 2 décembre', $fiche);
        self::assertStringContainsString('0 appareil retenu · 9 codes de secours', $fiche);
        self::assertStringContainsString('Le dernier code de secours a servi le 2 décembre', $fiche);
        self::assertStringContainsString("Appelez d'abord Nina Rey", $fiche);
        self::assertStringContainsString('Donner le droit administrateur', $fiche);
    }

    public function testLaRemiseAZeroRemetLeMembreALInstallationEtFermeSaSession(): void
    {
        $this->installer($this->jeu->b);
        $nina = $this->connecte($this->jeu->b, 'b@exemple.ch');
        self::assertSame(200, $nina->get('/admin/suivi')->getStatusCode());
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        self::assertSame("/admin/equipe/{$this->jeu->b}", $n->post("/admin/equipe/{$this->jeu->b}/second-facteur", [])->headers->get('Location'));
        self::assertFalse($this->sf->installe($this->jeu->b));
        self::assertSame(404, $nina->get('/admin/suivi')->getStatusCode());
        $nina = new Navigateur($this->c);
        $nina->connecter('b@exemple.ch');
        self::assertSame('/connexion/installer', $nina->get('/connexion/code')->headers->get('Location'));
        self::assertSame(1, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->b} AND geste = 'second_facteur_reinitialise'"));
    }

    public function testUnAdministrateurNeTouchePasSaPropreFiche(): void
    {
        $n = $this->admin();
        $n->get('/admin/equipe');
        self::assertSame(404, $n->get("/admin/equipe/{$this->jeu->a}")->getStatusCode());
        foreach (['second-facteur', 'appareils', 'administrateur'] as $geste) {
            $n->get('/admin/plus');
            self::assertSame(404, $n->post("/admin/equipe/{$this->jeu->a}/$geste", ['droit' => 'non', 'code' => $this->code($this->jeu->a)])->getStatusCode(), $geste);
        }
        self::assertTrue($this->sf->installe($this->jeu->a));
        self::assertSame(1, $this->administrateur($this->jeu->a));
    }

    public function testOublierLesAppareilsDUnMembre(): void
    {
        $this->sf->retenirAppareil($this->jeu->b, 0, 'iPhone');
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        $n->post("/admin/equipe/{$this->jeu->b}/appareils", []);
        self::assertSame(0, BaseDeTest::compter('appareil_retenu', "artisan_id = {$this->jeu->b}"));
    }

    public function testDonnerLeDroitAdministrateurExigeUnCodeTape(): void
    {
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        $sans = $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui']);
        self::assertSame(422, $sans->getStatusCode());
        self::assertStringContainsString('le droit administrateur n&#039;a pas changé', (string) $sans->getContent());
        self::assertSame(0, $this->administrateur($this->jeu->b));
        $this->horloge->sleep(30);
        self::assertSame(303, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui', 'code' => $this->code($this->jeu->a)])->getStatusCode());
        self::assertSame(1, $this->administrateur($this->jeu->b));
        self::assertSame(1, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->b} AND geste = 'droit_admin_donne'"));
    }

    public function testLeCodeEstExigeMemeSurUnAppareilRetenu(): void
    {
        $n = $this->admin(true);
        self::assertNotNull($n->temoin(SecondFacteur::TEMOIN));
        $this->fiche($n, $this->jeu->b);
        self::assertSame(422, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui'])->getStatusCode());
        self::assertSame(0, $this->administrateur($this->jeu->b));
    }

    public function testUnCodeDeSecoursNeDonnePasLeDroit(): void
    {
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        self::assertSame(422, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui', 'code' => $this->secours[$this->jeu->a][0]])->getStatusCode());
        self::assertSame(0, $this->administrateur($this->jeu->b));
    }

    public function testLeNouvelAdministrateurVoitLAdministrationAuClicSuivant(): void
    {
        $this->sf->dispenser($this->jeu->b, true);
        $nina = $this->connecte($this->jeu->b, 'b@exemple.ch');
        self::assertSame(404, $nina->get('/admin/equipe')->getStatusCode());
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        $this->horloge->sleep(30);
        $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui', 'code' => $this->code($this->jeu->a)]);
        self::assertSame(200, $nina->get('/admin/equipe')->getStatusCode());
    }

    public function testRetirerLeDroitDUnAutreAdministrateur(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->b}");
        $n = $this->admin();
        $fiche = $this->fiche($n, $this->jeu->b);
        self::assertStringContainsString('Retirer le droit administrateur', $fiche);
        // La fiche d'un administrateur n'offre que la sécurité : ni rôle, ni offres, ni lien d'accès.
        self::assertStringNotContainsString('id="membre"', $fiche);
        self::assertStringNotContainsString("Renvoyer un lien d'accès", $fiche);
        $this->horloge->sleep(30);
        self::assertSame("/admin/equipe/{$this->jeu->b}", $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'non', 'code' => $this->code($this->jeu->a)])->headers->get('Location'));
        self::assertSame(0, $this->administrateur($this->jeu->b));
        self::assertSame(1, BaseDeTest::compter('journal_admin', "artisan_id = {$this->jeu->b} AND geste = 'droit_admin_retire'"));
    }

    public function testLeBandeauSAfficheAuxAdministrateursQuandLInterrupteurEstCoupe(): void
    {
        $n = $this->admin();
        self::assertStringNotContainsString('Second facteur coupé pour tous les comptes', (string) $n->get('/admin/equipe')->getContent());
        $this->sf->basculer(false);
        self::assertStringContainsString('Second facteur coupé pour tous les comptes', (string) $n->get('/admin/equipe')->getContent());
        self::assertStringContainsString('Second facteur coupé pour tous les comptes', (string) $n->get('/admin/plus')->getContent());
    }

    public function testLeBandeauNeSAffichePasAuModerateurNiAuCommercial(): void
    {
        $this->sf->basculer(false);
        foreach (['moderateur', 'commercial'] as $role) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET role = '$role' WHERE id = {$this->jeu->b}");
            $nina = $this->connecte($this->jeu->b, 'b@exemple.ch');
            $page = $nina->get('/admin/plus');
            self::assertSame(200, $page->getStatusCode(), $role);
            self::assertStringNotContainsString('Second facteur coupé', (string) $page->getContent(), $role);
        }
    }

    public function testLaMarqueDispenseSeVoitDansLaListeEtSurLaFiche(): void
    {
        $n = $this->admin();
        self::assertStringNotContainsString('Dispensé du code', (string) $n->get('/admin/equipe')->getContent());
        $this->sf->dispenser($this->jeu->b, true);
        self::assertSame(2, substr_count((string) $n->get('/admin/equipe')->getContent(), 'Dispensé du code'));
        self::assertStringContainsString('Dispensé du second facteur', $this->fiche($n, $this->jeu->b));
    }

    public function testInterrupteurCoupeLeDroitSeDonneSansCode(): void
    {
        $this->sf->basculer(false);
        $n = $this->admin();
        $fiche = $this->fiche($n, $this->jeu->b);
        self::assertStringNotContainsString('id="code-admin"', $fiche);
        self::assertSame(303, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui'])->getStatusCode());
        self::assertSame(1, $this->administrateur($this->jeu->b));
    }

    public function testUnDroitInconnuNExistePas(): void
    {
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        self::assertSame(404, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'peut-etre'])->getStatusCode());
    }

    // Revue du 2026-12-02.

    public function testRallumeParSqlUneSessionSansCodeNeDonnePasLeDroit(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET second_facteur_cle = NULL WHERE id = {$this->jeu->a}");
        $this->sf->basculer(false);
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        // Rallumé par phpMyAdmin : les sessions ouvertes restent, mais le droit exige un code que ce compte n'a pas.
        BaseDeTest::pdo()->exec("UPDATE interrupteur SET allume = 1 WHERE nom = 'second_facteur'");
        self::assertSame(422, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui', 'code' => '123456'])->getStatusCode());
        self::assertSame(0, $this->administrateur($this->jeu->b));
    }

    public function testUnFormulairePerimeNeChangeRienNiNePrevient(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->b}");
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        self::assertSame(303, $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui'])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('journal_admin', "artisan_id = {$this->jeu->b} AND geste LIKE 'droit_admin%'"));
    }

    public function testUneErreurSurLesOffresNOuvrePasLePanneauDuDroit(): void
    {
        $n = $this->admin();
        $this->fiche($n, $this->jeu->b);
        $offres = (string) $n->post("/admin/equipe/{$this->jeu->b}", ['role' => 'commercial', 'offres' => '0'])->getContent();
        self::assertStringNotContainsString('<details class="refaire-2fa" open>', $offres);
        $this->fiche($n, $this->jeu->b);
        $droit = (string) $n->post("/admin/equipe/{$this->jeu->b}/administrateur", ['droit' => 'oui', 'code' => '000000'])->getContent();
        self::assertStringContainsString('<details class="refaire-2fa" open>', $droit);
    }

    public function testLeBandeauEstUnStatutPasUneAlerte(): void
    {
        $this->sf->basculer(false);
        $page = (string) $this->admin()->get('/admin/equipe')->getContent();
        self::assertStringContainsString('<div class="bandeau-coupe" role="status">', $page);
        self::assertStringNotContainsString('role="alert"', $page);
    }
}
