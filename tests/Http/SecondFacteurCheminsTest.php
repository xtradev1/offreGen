<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\Ouverture;
use OffreGen\Compte\Role;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tous les chemins qui ouvrent une session (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 3 ; SPEC 2 et 3) : un
 * compte d'équipe n'ouvre aucune page avant son code, les artisans ne voient aucune différence. a est administrateur,
 * l'interrupteur est allumé.
 */
final class SecondFacteurCheminsTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;
    private Conteneur $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-11-07 10:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur($this->horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test']);
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        $this->c->secondFacteur()->basculer(true);
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function navigateur(string $ip = '127.0.0.1'): Navigateur
    {
        return new Navigateur($this->c, $ip);
    }

    private function code(string $cle): string
    {
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    /** Le second facteur installé sur ce compte ; l'horloge avance d'un pas, le code suivant n'est pas un rejeu. */
    private function installer(int $id): string
    {
        $sf = $this->c->secondFacteur();
        $cle = $sf->nouvelleCle();
        self::assertNotNull($sf->confirmerInstallation($id, $cle, $this->code($cle)));
        $this->horloge->sleep(30);
        return $cle;
    }

    private function taperCode(Navigateur $n, string $cle): string
    {
        self::assertSame(200, $n->get('/connexion/code')->getStatusCode());
        $r = $n->post('/connexion/code', ['code' => $this->code($cle)]);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        return (string) $r->headers->get('Location');
    }

    public function testLaConnexionDUnMembreMeneAuCode(): void
    {
        $this->installer($this->jeu->a);
        $r = $this->navigateur()->connecter('a@exemple.ch');
        self::assertSame('/connexion/code', $r->headers->get('Location'));
    }

    public function testEnAttenteAucunePageNeSOuvre(): void
    {
        $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        // L'accueil montre la présentation à qui n'a pas de session : aucun compte n'y est ouvert.
        self::assertStringNotContainsString('<body data-compte=', (string) $n->get('/')->getContent());
        self::assertSame('/connexion', $n->get('/reglages')->headers->get('Location'));
        self::assertSame('/connexion/code', $n->get('/connexion')->headers->get('Location'));
        foreach (['/admin/suivi', '/admin/equipe', '/admin/plus', '/admin/securite/codes'] as $page) {
            self::assertSame(404, $n->get($page)->getStatusCode(), $page);
        }
    }

    public function testLeBonCodeOuvreLaSession(): void
    {
        $cle = $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        self::assertSame('/', $this->taperCode($n, $cle));
        self::assertSame(200, $n->get('/admin/equipe')->getStatusCode());
        // La session ouverte, la page du code n'a plus d'attente : retour à la connexion, qui mène à l'accueil.
        self::assertSame('/connexion', $n->get('/connexion/code')->headers->get('Location'));
    }

    public function testUnMembreSansCleVaALInstallation(): void
    {
        $n = $this->navigateur();
        self::assertSame('/connexion/code', $n->connecter('a@exemple.ch')->headers->get('Location'));
        self::assertSame('/connexion/installer', $n->get('/connexion/code')->headers->get('Location'));
    }

    public function testLeLienDuMotDePasseMeneAuCodeEtGardeLeSecondFacteur(): void
    {
        $cle = $this->installer($this->jeu->a);
        $chemin = (string) parse_url($this->c->liensAcces()->lienDAcces($this->jeu->a), PHP_URL_PATH);
        $n = $this->navigateur();
        self::assertSame(200, $n->get($chemin)->getStatusCode());
        $r = $n->post($chemin, ['mot_de_passe' => 'un mot de passe tout neuf', 'confirmation' => 'un mot de passe tout neuf']);
        self::assertSame('/connexion/code', $r->headers->get('Location'));
        self::assertTrue($this->c->secondFacteur()->installe($this->jeu->a));
        self::assertSame(404, $n->get('/admin/equipe')->getStatusCode());
        self::assertSame('/', $this->taperCode($n, $cle));
        self::assertSame(200, $n->get('/admin/equipe')->getStatusCode());
    }

    public function testLeRetourDUneDemoDEntrainementGardeLeCodePasse(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = 'commercial', entreprise = 'Nina Rey', guide_equipe_le = NULL WHERE id = {$this->jeu->a}");
        $cle = $this->installer($this->jeu->a);
        $nina = $this->navigateur();
        $nina->connecter('a@exemple.ch');
        self::assertSame('/admin/bienvenue', $this->taperCode($nina, $cle));
        $nina->get('/admin/bienvenue?ecran=5');
        self::assertSame(303, $nina->post('/admin/bienvenue/vue', ['suite' => 'guide'])->getStatusCode());
        $nina->get('/admin/demos/nouvelle');
        self::assertSame(303, $nina->post('/admin/demos', ['metier' => 'peintre', 'metier_saisi' => '', 'entreprise' => '', 'courriel' => '', 'entrainement' => '1'])->getStatusCode());
        $id = (int) BaseDeTest::ligne('SELECT id FROM artisan WHERE demo = 1 ORDER BY id DESC LIMIT 1')['id'];
        if (preg_match('#(?:https://exemple\.test)?(/d/[A-Za-z0-9_-]{43})#', (string) $nina->get("/admin/artisans/$id/qr")->getContent(), $m) !== 1) {
            self::fail("Pas de lien d'entrée dans la page du code de la démo.");
        }
        // La démo est un compte d'artisan : elle s'ouvre sans code.
        self::assertSame('/', $nina->post($m[1], [])->headers->get('Location'));
        $nina->get('/');
        self::assertSame('/admin/suivi?guide=fin', $nina->post('/retour-espace', [])->headers->get('Location'));
        self::assertSame(200, $nina->get('/admin/suivi')->getStatusCode());
    }

    public function testUnArtisanSeConnecteCommeAvant(): void
    {
        $n = $this->navigateur();
        self::assertSame('/', $n->connecter('b@exemple.ch')->headers->get('Location'));
        $accueil = $n->get('/');
        self::assertSame(200, $accueil->getStatusCode());
        // La marque que testEnAttenteAucunePageNeSOuvre cherche en vain : elle est là quand un compte est ouvert.
        self::assertStringContainsString('<body data-compte="' . $this->jeu->b . '"', (string) $accueil->getContent());
    }

    public function testUnCompteDeDemoOuDArtisanSOuvreSansCode(): void
    {
        $requete = Request::create('/');
        $requete->setSession(new Session(new MockArraySessionStorage()));
        $artisan = $this->c->authentification()->ouvrirSession($requete, $this->jeu->b, 0);
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1 WHERE id = {$this->jeu->b}");
        $demo = $this->c->authentification()->ouvrirSession($requete, $this->jeu->b, 0);
        $membre = $this->c->authentification()->ouvrirSession($requete, $this->jeu->a, 0);
        self::assertSame([Ouverture::Ouverte, Ouverture::Ouverte, Ouverture::CodeAttendu], [$artisan, $demo, $membre]);
    }

    public function testInterrupteurCoupeLeMembreEntreAuMotDePasse(): void
    {
        $this->installer($this->jeu->a);
        $this->c->secondFacteur()->basculer(false);
        $n = $this->navigateur();
        self::assertSame('/', $n->connecter('a@exemple.ch')->headers->get('Location'));
        self::assertSame(200, $n->get('/admin/equipe')->getStatusCode());
    }

    public function testUnMembreDispenseEntreAuMotDePasse(): void
    {
        $this->c->secondFacteur()->dispenser($this->jeu->a, true);
        $n = $this->navigateur();
        self::assertSame('/', $n->connecter('a@exemple.ch')->headers->get('Location'));
        self::assertSame(200, $n->get('/admin/equipe')->getStatusCode());
    }

    public function testUneAttenteDePlusDeDixMinutesEstJetee(): void
    {
        $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        $this->horloge->sleep(11 * 60);
        self::assertSame('/connexion', $n->get('/connexion/code')->headers->get('Location'));
        self::assertSame(200, $n->get('/connexion')->getStatusCode());
    }

    public function testUnChangementDeMotDePassePendantLAttenteLaJette(): void
    {
        $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        $this->c->artisans()->remplacerMotDePasse($this->jeu->a, password_hash('autre', PASSWORD_DEFAULT));
        self::assertSame('/connexion', $n->get('/connexion/code')->headers->get('Location'));
    }

    public function testSeDeconnecterDepuisLAttente(): void
    {
        $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        $n->get('/connexion/code');
        self::assertSame('/connexion', $n->post('/connexion/abandon', [])->headers->get('Location'));
        self::assertSame(200, $n->get('/connexion')->getStatusCode());
    }

    // Revue du 2026-12-02.

    public function testLeVraiLienDuMotDePasseOublieMeneAuCode(): void
    {
        $cle = $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->get('/mot-de-passe/oubli');
        self::assertSame(200, $n->post('/mot-de-passe/oubli', ['courriel' => 'a@exemple.ch'])->getStatusCode());
        $this->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        if (preg_match('#(/mot-de-passe/[A-Za-z0-9_-]{20,})#', (string) file_get_contents($courriels[0]), $m) !== 1) {
            self::fail("Pas de lien dans le courriel d'oubli.");
        }
        $n->get($m[1]);
        self::assertSame('/connexion/code', $n->post($m[1], ['mot_de_passe' => 'un mot de passe tout neuf', 'confirmation' => 'un mot de passe tout neuf'])->headers->get('Location'));
        self::assertSame(404, $n->get('/admin/equipe')->getStatusCode());
        self::assertSame('/', $this->taperCode($n, $cle));
    }

    public function testUnNouveauMembreVaDeSonLienJusquALInstallation(): void
    {
        $nouveau = $this->c->equipe()->inviter($this->jeu->a, 'Nina Rey', 'nina@exemple.ch', Role::Commercial, 20);
        $chemin = (string) parse_url($this->c->liensAcces()->lienDAcces($nouveau['id']), PHP_URL_PATH);
        $n = $this->navigateur();
        $n->get($chemin);
        $r = $n->post($chemin, ['mot_de_passe' => 'un mot de passe tout neuf', 'confirmation' => 'un mot de passe tout neuf']);
        self::assertSame('/connexion/code', $r->headers->get('Location'));
        self::assertSame('/connexion/installer', $n->get('/connexion/code')->headers->get('Location'));
        self::assertSame(200, $n->get('/connexion/installer')->getStatusCode());
        self::assertSame(404, $n->get('/admin/suivi')->getStatusCode());
    }

    public function testUnArtisanPromuPerdSaSessionOuverte(): void
    {
        $b = $this->navigateur();
        $b->connecter('b@exemple.ch');
        self::assertSame(200, $b->get('/reglages')->getStatusCode());
        $this->c->equipe()->inviter($this->jeu->a, '', 'b@exemple.ch', Role::Moderateur, 20);
        self::assertSame('/connexion', $b->get('/reglages')->headers->get('Location'));
        self::assertSame(404, $b->get('/admin/suivi')->getStatusCode());
        self::assertSame('/connexion/code', $b->connecter('b@exemple.ch')->headers->get('Location'));
    }

    public function testUneSessionOuverteInterrupteurCoupeTombeALAllumage(): void
    {
        $this->installer($this->jeu->a);
        $this->c->secondFacteur()->basculer(false);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        self::assertSame(200, $n->get('/admin/equipe')->getStatusCode());
        $this->c->secondFacteur()->basculer(true);
        self::assertSame(404, $n->get('/admin/equipe')->getStatusCode());
    }

    public function testLaConnexionNEstNoteeReussieQuApresLeCode(): void
    {
        $cle = $this->installer($this->jeu->a);
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        self::assertSame(0, BaseDeTest::compter('journal_connexion', "artisan_id = {$this->jeu->a} AND reussi = 1"));
        $this->taperCode($n, $cle);
        self::assertSame(1, BaseDeTest::compter('journal_connexion', "artisan_id = {$this->jeu->a} AND reussi = 1"));
    }
}
