<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\SecondFacteur;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les écrans du second facteur à la connexion (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 4 ; maquette, e1 à
 * e4) : code, frein, appareil retenu 60 jours, code de secours, installation. a est administrateur, interrupteur allumé.
 */
final class SecondFacteurEcransTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Conteneur $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-11-07 10:00:00', 'UTC');
        $this->c = Monde::conteneur($this->horloge);
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        $this->c->secondFacteur()->basculer(true);
    }

    private function code(string $cle): string
    {
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    /** @return array{0: string, 1: list<string>} */
    private function installer(): array
    {
        $sf = $this->c->secondFacteur();
        $cle = $sf->nouvelleCle();
        $codes = $sf->confirmerInstallation($this->jeu->a, $cle, $this->code($cle));
        self::assertNotNull($codes);
        $this->horloge->sleep(30);
        return [$cle, $codes];
    }

    /** Connecté au mot de passe, sur la page du code. */
    private function enAttente(?Navigateur $n = null): Navigateur
    {
        $n ??= new Navigateur($this->c);
        self::assertSame('/connexion/code', $n->connecter('a@exemple.ch')->headers->get('Location'));
        self::assertSame(200, $n->get('/connexion/code')->getStatusCode());
        return $n;
    }

    private function faux(string $cle): string
    {
        return $this->code($cle) === '000000' ? '111111' : '000000';
    }

    public function testLaPageDuCodeSuitLaMaquetteEtNeSeGardePas(): void
    {
        $this->installer();
        $n = new Navigateur($this->c);
        $n->connecter('a@exemple.ch');
        $page = $n->get('/connexion/code');
        self::assertSame('no-store, private', $page->headers->get('Cache-Control'));
        $html = (string) $page->getContent();
        self::assertStringContainsString('autocomplete="one-time-code"', $html);
        self::assertStringContainsString('inputmode="numeric"', $html);
        self::assertStringContainsString('Se souvenir de cet appareil 60 jours', $html);
        self::assertStringContainsString('href="/connexion/secours"', $html);
    }

    public function testUnCodeFauxRend422EtLeDit(): void
    {
        [$cle] = $this->installer();
        $n = $this->enAttente();
        $r = $n->post('/connexion/code', ['code' => $this->faux($cle)]);
        self::assertSame(422, $r->getStatusCode());
        self::assertStringContainsString('Code incorrect', (string) $r->getContent());
        self::assertSame(404, $n->get('/admin/equipe')->getStatusCode());
    }

    /** Xavier, 2026-12-02 : « 3 codes 5 minutes ». Le troisième code faux bloque, et le dit tout de suite. */
    public function testTroisCodesFauxBloquentMemeLeBonCode(): void
    {
        [$cle] = $this->installer();
        $n = $this->enAttente();
        $statuts = [];
        for ($i = 0; $i < 3; $i++) {
            $statuts[] = $n->post('/connexion/code', ['code' => $this->faux($cle)])->getStatusCode();
        }
        self::assertSame([422, 422, 429], $statuts);
        $r = $n->post('/connexion/code', ['code' => $this->code($cle)]);
        self::assertSame(429, $r->getStatusCode());
        self::assertStringContainsString("Trop d&#039;essais. Réessayez dans 5\u{00A0}minutes.", (string) $r->getContent());
        // Le bon code n'a pas été consommé pendant le blocage : il sert encore après.
        $this->horloge->sleep(5 * 60 + 1);
        $n = $this->enAttente();
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code($cle)])->getStatusCode());
    }

    public function testMotsDePasseFauxEtCodesFauxSAdditionnent(): void
    {
        [$cle] = $this->installer();
        $n = new Navigateur($this->c);
        for ($i = 0; $i < 3; $i++) {
            $n->connecter('a@exemple.ch', 'faux mot de passe');
        }
        $this->enAttente($n);
        $statuts = [];
        foreach ([$this->faux($cle), $this->faux($cle), $this->code($cle)] as $code) {
            $statuts[] = $n->post('/connexion/code', ['code' => $code])->getStatusCode();
        }
        // 3 mots de passe faux + 2 codes faux = 5 : le bon code tombe sur le blocage.
        self::assertSame([422, 422, 429], $statuts);
    }

    public function testSeSouvenirPoseLeTemoinEtLeMembreRevientSansCode(): void
    {
        [$cle] = $this->installer();
        $n = $this->enAttente();
        $r = $n->post('/connexion/code', ['code' => $this->code($cle), 'retenir' => '1']);
        self::assertSame(303, $r->getStatusCode());
        $temoins = $r->headers->getCookies();
        self::assertCount(1, $temoins);
        self::assertSame(SecondFacteur::TEMOIN, $temoins[0]->getName());
        self::assertTrue($temoins[0]->isHttpOnly());
        self::assertSame('lax', $temoins[0]->getSameSite());
        self::assertSame(60 * 86400, $temoins[0]->getExpiresTime() - $this->horloge->now()->getTimestamp());
        // Le lendemain, même navigateur : le mot de passe suffit.
        $n->get('/');
        $n->post('/deconnexion', []);
        $this->horloge->sleep(86400);
        self::assertSame('/', $n->connecter('a@exemple.ch')->headers->get('Location'));
        // Un autre navigateur, ou les données effacées : le code revient.
        $n->get('/');
        $n->post('/deconnexion', []);
        $n->oublierTemoins();
        self::assertSame('/connexion/code', $n->connecter('a@exemple.ch')->headers->get('Location'));
    }

    public function testSansLaCaseAucunTemoin(): void
    {
        [$cle] = $this->installer();
        $n = $this->enAttente();
        $r = $n->post('/connexion/code', ['code' => $this->code($cle)]);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame([], $r->headers->getCookies());
    }

    public function testUnCodeDeSecoursOuvreUneFoisPasDeux(): void
    {
        [, $codes] = $this->installer();
        $n = $this->enAttente();
        self::assertSame(200, $n->get('/connexion/secours')->getStatusCode());
        self::assertSame('/', $n->post('/connexion/secours', ['code' => $codes[0]])->headers->get('Location'));
        $n->get('/');
        $n->get('/');
        $n->post('/deconnexion', []);
        $this->enAttente($n);
        $n->get('/connexion/secours');
        $r = $n->post('/connexion/secours', ['code' => $codes[0]]);
        self::assertSame(422, $r->getStatusCode());
        self::assertStringContainsString('déjà utilisé', (string) $r->getContent());
    }

    public function testLInstallationMontreUnQrEtLaCleEtNEcritRienAvantLePremierCode(): void
    {
        $n = new Navigateur($this->c);
        $n->connecter('a@exemple.ch');
        $page = (string) $n->get('/connexion/installer')->getContent();
        self::assertStringContainsString('<svg', $page);
        if (preg_match('#<span class="cle-2fa">((?:[A-Z2-7]{4} ){7}[A-Z2-7]{4})</span>#', $page, $m) !== 1) {
            self::fail("Pas de clé groupée par quatre sur la page d'installation.");
        }
        self::assertNull(BaseDeTest::ligne("SELECT second_facteur_cle FROM artisan WHERE id = {$this->jeu->a}")['second_facteur_cle']);
        // Rechargée, la page garde la même clé : le téléphone déjà scanné reste juste.
        self::assertStringContainsString($m[1], (string) $n->get('/connexion/installer')->getContent());
        $cle = str_replace(' ', '', $m[1]);
        self::assertSame(422, $n->post('/connexion/installer', ['code' => $this->faux($cle)])->getStatusCode());
        $r = $n->post('/connexion/installer', ['code' => $this->code($cle)]);
        self::assertSame('/admin/securite/codes', $r->headers->get('Location'));
        self::assertTrue($this->c->secondFacteur()->installe($this->jeu->a));
        $codes = (string) $n->get('/admin/securite/codes')->getContent();
        self::assertSame(10, preg_match_all('#<span>[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}</span>#', $codes));
        self::assertStringContainsString('action="/"', $codes);
        // Une seule fois.
        self::assertSame('/admin/securite', $n->get('/admin/securite/codes')->headers->get('Location'));
    }

    public function testUnArtisanNeVoitNiCodeNiInstallation(): void
    {
        $n = new Navigateur($this->c);
        $n->connecter('b@exemple.ch');
        self::assertSame('/connexion', $n->get('/connexion/code')->headers->get('Location'));
        self::assertSame('/connexion', $n->get('/connexion/installer')->headers->get('Location'));
        self::assertSame(404, $n->get('/admin/securite/codes')->getStatusCode());
    }
}
