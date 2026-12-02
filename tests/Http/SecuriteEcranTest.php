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
 * La rubrique « Sécurité » (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 5 ; maquette, e5 ; SPEC 5 à 7). a est
 * administrateur, second facteur installé, connecté avec son code.
 */
final class SecuriteEcranTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Conteneur $c;
    private SecondFacteur $sf;
    private string $cle = '';
    /** @var list<string> */
    private array $secours = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->c = Monde::conteneur($this->horloge);
        $this->sf = $this->c->secondFacteur();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        $this->sf->basculer(true);
        $this->cle = $this->sf->nouvelleCle();
        $this->secours = $this->sf->confirmerInstallation($this->jeu->a, $this->cle, $this->code()) ?? self::fail('Installation refusée.');
    }

    private function code(?string $cle = null): string
    {
        $cle ??= $this->cle;
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    /** Un pas plus tard, le code suivant n'est pas un rejeu. */
    private function pas(): void
    {
        $this->horloge->sleep(30);
    }

    private function connecte(string $courriel = 'a@exemple.ch', ?string $retenir = null): Navigateur
    {
        $n = new Navigateur($this->c);
        self::assertSame('/connexion/code', $n->connecter($courriel)->headers->get('Location'));
        $n->get('/connexion/code');
        $this->pas();
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code()] + ($retenir === null ? [] : ['retenir' => $retenir]))->getStatusCode());
        return $n;
    }

    public function testLaRubriqueSeVoitDansPlusPourTouteLEquipe(): void
    {
        self::assertStringContainsString('href="/admin/securite"', (string) $this->connecte()->get('/admin/plus')->getContent());
        foreach (['moderateur', 'commercial'] as $role) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET role = '$role', second_facteur_dispense = 1 WHERE id = {$this->jeu->b}");
            $n = new Navigateur($this->c);
            $n->connecter('b@exemple.ch');
            self::assertStringContainsString('href="/admin/securite"', (string) $n->get('/admin/plus')->getContent(), $role);
            self::assertSame(200, $n->get('/admin/securite')->getStatusCode(), $role);
        }
    }

    public function testUnArtisanNeLaVoitPas(): void
    {
        $n = new Navigateur($this->c);
        $n->connecter('b@exemple.ch');
        self::assertSame(404, $n->get('/admin/securite')->getStatusCode());
    }

    public function testLaPageDitLaDateEtCombienDeCodesRestent(): void
    {
        $this->sf->utiliserCodeSecours($this->jeu->a, $this->secours[0]);
        $page = (string) $this->connecte()->get('/admin/securite')->getContent();
        self::assertStringContainsString('Actif depuis le 2 décembre 2026', $page);
        self::assertStringContainsString('Codes de secours&nbsp;: 9 sur 10', $page);
        self::assertStringContainsString('Un code a servi le 2 décembre', $page);
        self::assertStringNotContainsString('Il vous reste', $page);
    }

    public function testADeuxCodesOuMoinsLeRappelSAffiche(): void
    {
        foreach (array_slice($this->secours, 0, 8) as $code) {
            self::assertTrue($this->sf->utiliserCodeSecours($this->jeu->a, $code));
        }
        self::assertStringContainsString('Il vous reste 2 codes de secours', (string) $this->connecte()->get('/admin/securite')->getContent());
    }

    public function testRegenererRefuseUnCodeDeSecours(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite');
        $r = $n->post('/admin/securite/codes', ['code' => $this->secours[1]]);
        self::assertSame(422, $r->getStatusCode());
        self::assertSame(10, $this->sf->codesRestants($this->jeu->a));
    }

    public function testRegenererMontreDixNouveauxCodesEtTueLesAnciens(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite');
        $this->pas();
        self::assertSame('/admin/securite/codes', $n->post('/admin/securite/codes', ['code' => $this->code()])->headers->get('Location'));
        $page = (string) $n->get('/admin/securite/codes')->getContent();
        self::assertSame(10, preg_match_all('#<span>([A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5})</span>#', $page, $m));
        self::assertStringContainsString('action="/admin/securite"', $page);
        self::assertFalse($this->sf->utiliserCodeSecours($this->jeu->a, $this->secours[0]));
        self::assertTrue($this->sf->utiliserCodeSecours($this->jeu->a, $m[1][0]));
    }

    public function testChangerDeTelephoneAvecLAncienCode(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite/telephone');
        $this->pas();
        $etape2 = (string) $n->post('/admin/securite/telephone', ['code' => $this->code()])->getContent();
        self::assertStringContainsString('<svg', $etape2);
        if (preg_match('#<span class="cle-2fa">([A-Z2-7 ]+)</span>#', $etape2, $m) !== 1) {
            self::fail("Pas de clé sur l'étape 2.");
        }
        $nouvelle = str_replace(' ', '', $m[1]);
        // Jusqu'au code du nouveau téléphone, l'ancien reste valable.
        self::assertNotSame($nouvelle, $this->cle);
        self::assertSame('/admin/securite', $n->post('/admin/securite/telephone/nouveau', ['code' => $this->code($nouvelle)])->headers->get('Location'));
        $this->pas();
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $this->code()));
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($nouvelle)));
    }

    public function testChangerDeTelephoneAvecUnCodeDeSecours(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite/telephone');
        $etape2 = $n->post('/admin/securite/telephone', ['code' => $this->secours[2]]);
        self::assertSame(200, $etape2->getStatusCode());
        self::assertStringContainsString('2. Votre nouveau téléphone', (string) $etape2->getContent());
        self::assertSame(9, $this->sf->codesRestants($this->jeu->a));
    }

    public function testUnCodeFauxDuNouveauTelephoneNeRemplaceRien(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite/telephone');
        $this->pas();
        $n->post('/admin/securite/telephone', ['code' => $this->code()]);
        self::assertSame(422, $n->post('/admin/securite/telephone/nouveau', ['code' => '000000'])->getStatusCode());
        $this->pas();
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code()));
    }

    public function testLEtape2ExpireApresDixMinutes(): void
    {
        $n = $this->connecte();
        $n->get('/admin/securite/telephone');
        $this->pas();
        $n->post('/admin/securite/telephone', ['code' => $this->code()]);
        $this->horloge->sleep(11 * 60);
        self::assertSame('/admin/securite/telephone', $n->post('/admin/securite/telephone/nouveau', ['code' => '123456'])->headers->get('Location'));
    }

    public function testLesAppareilsRetenusSontListesPuisOublies(): void
    {
        $n = new Navigateur($this->c);
        $n->connecter('a@exemple.ch');
        $n->get('/connexion/code');
        $this->pas();
        $n->post('/connexion/code', ['code' => $this->code(), 'retenir' => '1'], serveur: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1']);
        self::assertNotNull($n->temoin(SecondFacteur::TEMOIN));
        $page = (string) $n->get('/admin/securite')->getContent();
        self::assertStringContainsString("<span>iPhone, Safari</span><span>jusqu'au 31 janvier</span>", $page);
        $r = $n->post('/admin/securite/appareils', []);
        self::assertSame('/admin/securite', $r->headers->get('Location'));
        self::assertNull($n->temoin(SecondFacteur::TEMOIN));
        self::assertSame(0, BaseDeTest::compter('appareil_retenu', "artisan_id = {$this->jeu->a}"));
        self::assertStringContainsString('Aucun.', (string) $n->get('/admin/securite')->getContent());
    }

    public function testLeLibelleDesAppareils(): void
    {
        self::assertSame('PC, Chrome', SecondFacteur::libelleAppareil('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'));
        self::assertSame('PC, Edge', SecondFacteur::libelleAppareil('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'));
        self::assertSame('Android, Chrome', SecondFacteur::libelleAppareil('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'));
        self::assertSame('Mac, Firefox', SecondFacteur::libelleAppareil('Mozilla/5.0 (Macintosh; Intel Mac OS X 14.1; rv:132.0) Gecko/20100101 Firefox/132.0'));
        self::assertSame('', SecondFacteur::libelleAppareil(''));
    }

    /** Revue du 2026-12-02 : un téléphone volé ne garde pas sa session une fois le téléphone changé. */
    public function testChangerDeTelephoneFermeLesAutresSessions(): void
    {
        $autre = $this->connecte();
        self::assertSame(200, $autre->get('/admin/securite')->getStatusCode());
        $n = $this->connecte();
        $n->get('/admin/securite/telephone');
        $this->pas();
        $etape2 = (string) $n->post('/admin/securite/telephone', ['code' => $this->code()])->getContent();
        if (preg_match('#<span class="cle-2fa">([A-Z2-7 ]+)</span>#', $etape2, $m) !== 1) {
            self::fail("Pas de clé sur l'étape 2.");
        }
        self::assertSame('/admin/securite', $n->post('/admin/securite/telephone/nouveau', ['code' => $this->code(str_replace(' ', '', $m[1]))])->headers->get('Location'));
        self::assertSame(200, $n->get('/admin/securite')->getStatusCode());
        self::assertSame(404, $autre->get('/admin/securite')->getStatusCode());
    }
}
