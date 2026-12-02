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
 * Remise à zéro du second facteur d'un autre compte, confirmée par la personne (Xavier, 2026-12-02 : « ça envoie une
 * demande de reset à l'adresse mail du gars. Et lui, il peut cliquer dessus » ; « Tout le monde » : membres et
 * administrateurs). a est administrateur, second facteur installé ; b est commerciale (Nina Rey), installée aussi.
 */
final class RemiseSecondFacteurTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;
    private Conteneur $c;
    private SecondFacteur $sf;
    /** @var array<int, string> */
    private array $cles = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur($this->horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test']);
        $this->sf = $this->c->secondFacteur();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, entreprise = 'Léa Martin' WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Nina Rey' WHERE id = {$this->jeu->b}");
        $this->sf->basculer(true);
        $this->installer($this->jeu->a);
        $this->installer($this->jeu->b);
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function installer(int $id): void
    {
        $cle = $this->sf->nouvelleCle();
        $this->cles[$id] = $cle;
        $this->sf->confirmerInstallation($id, $cle, $this->code($id)) ?? self::fail('Installation refusée.');
    }

    private function code(int $id): string
    {
        $cle = $this->cles[$id] ?? '';
        if ($cle === '') {
            self::fail("Compte $id sans clé.");
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    private function connecte(int $id, string $courriel): Navigateur
    {
        $n = new Navigateur($this->c);
        $n->connecter($courriel);
        $n->get('/connexion/code');
        $this->horloge->sleep(30);
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code($id)])->getStatusCode());
        return $n;
    }

    /** L'administrateur a demande la remise à zéro de b, code tapé ; rend le chemin du lien reçu par b. */
    private function demander(?Navigateur $admin = null): string
    {
        $n = $admin ?? $this->connecte($this->jeu->a, 'a@exemple.ch');
        $n->get("/admin/equipe/{$this->jeu->b}");
        $this->horloge->sleep(30);
        $r = $n->post("/admin/equipe/{$this->jeu->b}/second-facteur", ['code' => $this->code($this->jeu->a)]);
        self::assertSame("/admin/equipe/{$this->jeu->b}", $r->headers->get('Location'));
        return $this->lienRecu();
    }

    private function lienRecu(): string
    {
        $this->c->apresReponse()->executer();
        $liens = [];
        foreach ($this->dossiers->courriels() as $f) {
            $brut = (string) file_get_contents($f);
            if (str_contains($brut, "To: b@exemple.ch\r\n") && preg_match('#https://exemple\.test(/second-facteur/remise/[A-Za-z0-9_-]{43})\b#', $brut, $m) === 1) {
                $liens[] = $m[1];
            }
        }
        return end($liens) ?: self::fail('Aucun lien de remise à zéro reçu par b.');
    }

    /** Un POST sur le lien avec un jeton de formulaire valable (pris sur /connexion) : seul le lien peut le refuser. */
    private function confirmerAvecJeton(string $lien): int
    {
        $n = new Navigateur($this->c);
        $n->get('/connexion');
        return $n->post($lien, [])->getStatusCode();
    }

    private function journal(string $geste): int
    {
        return BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->b} AND geste = '$geste'");
    }

    public function testSansCodeAucuneDemandeNePart(): void
    {
        $n = $this->connecte($this->jeu->a, 'a@exemple.ch');
        $n->get("/admin/equipe/{$this->jeu->b}");
        $r = $n->post("/admin/equipe/{$this->jeu->b}/second-facteur", ['code' => '000000']);
        self::assertSame(422, $r->getStatusCode());
        $page = (string) $r->getContent();
        self::assertStringContainsString('aucune demande n&#039;est partie', $page);
        self::assertStringContainsString('id="code-remise"', $page);
        self::assertSame(0, BaseDeTest::compter('second_facteur_remise', '1 = 1'));
        $this->c->apresReponse()->executer();
        self::assertSame([], $this->dossiers->courriels());
    }

    public function testLaDemandeNeChangeRienTantQueLaPersonneNaPasConfirme(): void
    {
        $n = $this->connecte($this->jeu->a, 'a@exemple.ch');
        $lien = $this->demander($n);
        self::assertTrue($this->sf->installe($this->jeu->b));
        self::assertSame(1, $this->journal('second_facteur_remise_demandee'));
        self::assertSame(0, $this->journal('second_facteur_reinitialise'));
        self::assertStringContainsString('Remise à zéro demandée', (string) $n->get("/admin/equipe/{$this->jeu->b}")->getContent());
        // Ouvrir le lien (ou un antivirus qui l'ouvre) ne fait rien : il montre la demande.
        $page = (new Navigateur($this->c))->get($lien);
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('no-store, private', $page->headers->get('Cache-Control'));
        self::assertStringContainsString('<b>Léa Martin</b> demande de remettre à zéro', (string) $page->getContent());
        self::assertStringContainsString('<b>b@exemple.ch</b>', (string) $page->getContent());
        self::assertTrue($this->sf->installe($this->jeu->b));
    }

    public function testLaConfirmationRemetAZeroEtFermeLesSessions(): void
    {
        $nina = $this->connecte($this->jeu->b, 'b@exemple.ch');
        self::assertSame(200, $nina->get('/admin/suivi')->getStatusCode());
        $lien = $this->demander();
        $boite = new Navigateur($this->c);
        $boite->get($lien);
        $fait = $boite->post($lien, []);
        self::assertSame(200, $fait->getStatusCode());
        self::assertStringContainsString('est remis à zéro', (string) $fait->getContent());
        self::assertFalse($this->sf->installe($this->jeu->b));
        self::assertSame(404, $nina->get('/admin/suivi')->getStatusCode());
        self::assertSame(1, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->b} AND geste = 'second_facteur_reinitialise' AND detail = 'confirmé par la personne'"));
        // Le lien a servi.
        self::assertSame(410, $this->confirmerAvecJeton($lien));
        self::assertSame(410, (new Navigateur($this->c))->get($lien)->getStatusCode());
        $nina = new Navigateur($this->c);
        $nina->connecter('b@exemple.ch');
        self::assertSame('/connexion/installer', $nina->get('/connexion/code')->headers->get('Location'));
    }

    public function testUnAdministrateurViseConfirmeAussi(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->b}");
        $lien = $this->demander();
        self::assertTrue($this->sf->installe($this->jeu->b));
        $boite = new Navigateur($this->c);
        $boite->get($lien);
        self::assertSame(200, $boite->post($lien, [])->getStatusCode());
        self::assertFalse($this->sf->installe($this->jeu->b));
    }

    public function testLeLienExpireApresUneHeure(): void
    {
        $lien = $this->demander();
        $this->horloge->sleep(3601);
        $boite = new Navigateur($this->c);
        self::assertSame(410, $boite->get($lien)->getStatusCode());
        self::assertSame(410, $this->confirmerAvecJeton($lien));
        self::assertTrue($this->sf->installe($this->jeu->b));
    }

    public function testUneNouvelleDemandeRemplaceLaPrecedente(): void
    {
        $n = $this->connecte($this->jeu->a, 'a@exemple.ch');
        $premier = $this->demander($n);
        $second = $this->demander($n);
        self::assertNotSame($premier, $second);
        self::assertSame(410, (new Navigateur($this->c))->get($premier)->getStatusCode());
        self::assertSame(200, (new Navigateur($this->c))->get($second)->getStatusCode());
    }

    public function testLaDemandeTombeSiLeDemandeurNEstPlusAdministrateur(): void
    {
        $lien = $this->demander();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0 WHERE id = {$this->jeu->a}");
        $boite = new Navigateur($this->c);
        self::assertSame(410, $boite->get($lien)->getStatusCode());
        self::assertSame(410, $this->confirmerAvecJeton($lien));
        self::assertTrue($this->sf->installe($this->jeu->b));
    }

    public function testUnLienInventeNOuvreRien(): void
    {
        $n = new Navigateur($this->c);
        foreach (['abc', str_repeat('A', 43), str_repeat('A', 42) . '!'] as $jeton) {
            self::assertSame(410, $n->get("/second-facteur/remise/$jeton")->getStatusCode(), $jeton);
        }
    }

    public function testSansJetonDeFormulaireRienNeChange(): void
    {
        $lien = $this->demander();
        $boite = new Navigateur($this->c);
        $boite->get($lien);
        self::assertNotSame(200, $boite->post($lien, [], avecJeton: false)->getStatusCode());
        self::assertTrue($this->sf->installe($this->jeu->b));
        self::assertSame(200, (new Navigateur($this->c))->get($lien)->getStatusCode());
    }

    public function testInterrupteurCoupeLaDemandePartSansCode(): void
    {
        $this->sf->basculer(false);
        $n = new Navigateur($this->c);
        $n->connecter('a@exemple.ch');
        $fiche = (string) $n->get("/admin/equipe/{$this->jeu->b}")->getContent();
        self::assertStringNotContainsString('id="code-remise"', $fiche);
        self::assertSame(303, $n->post("/admin/equipe/{$this->jeu->b}/second-facteur", [])->getStatusCode());
        self::assertSame(1, $this->journal('second_facteur_remise_demandee'));
    }
}
