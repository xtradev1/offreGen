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
 * Codes faux : blocage par paliers et courriel (Xavier, 2026-12-02 : « s'il y a plus que 3 codes il y a un mail, et
 * puis que ce soit, ça bloque pendant 5 minutes. 3 codes 5 minutes, 5 codes faux, ça fait un quart d'heure. Puis
 * après, ben, ça augmente »). Les réponses aux courriels vont à Xavier (Reply-To), qui reçoit aussi une copie.
 */
final class SecondFacteurBlocageTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;
    private Conteneur $c;
    private string $cle = '';

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur($this->horloge, $this->dossiers->env() + [
            'APP_URL' => 'https://exemple.test',
            'CONTACT_ALERTE_SECURITE' => 'Xavier',
            'CONTACT_ALERTE_COURRIEL' => 'xavier@exemple.test',
        ]);
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        $sf = $this->c->secondFacteur();
        $sf->basculer(true);
        $this->cle = $sf->nouvelleCle();
        self::assertNotNull($sf->confirmerInstallation($this->jeu->a, $this->cle, $this->code()));
        $this->horloge->sleep(30);
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function code(): string
    {
        if ($this->cle === '') {
            self::fail('Clé vide.');
        }
        return TOTP::createFromSecret($this->cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()));
    }

    private function faux(): string
    {
        return $this->code() === '000000' ? '111111' : '000000';
    }

    private function enAttente(): Navigateur
    {
        $n = new Navigateur($this->c);
        self::assertSame('/connexion/code', $n->connecter('a@exemple.ch')->headers->get('Location'));
        $n->get('/connexion/code');
        return $n;
    }

    /** @return list<int> */
    private function fauxCodes(Navigateur $n, int $combien): array
    {
        $statuts = [];
        for ($i = 0; $i < $combien; $i++) {
            $statuts[] = $n->post('/connexion/code', ['code' => $this->faux()])->getStatusCode();
        }
        return $statuts;
    }

    private function message(Navigateur $n): string
    {
        $page = (string) $n->post('/connexion/code', ['code' => $this->code()])->getContent();
        if (preg_match("#Réessayez dans ([^.<]+)\.#u", $page, $m) !== 1) {
            self::fail('Pas de message de blocage.');
        }
        return str_replace("\u{00A0}", ' ', $m[1]);
    }

    /** @return list<string> */
    private function courriels(): array
    {
        $this->c->apresReponse()->executer();
        return array_map(static fn (string $f): string => (string) file_get_contents($f), $this->dossiers->courriels());
    }

    public function testLesPaliersMontent(): void
    {
        $n = $this->enAttente();
        self::assertSame([422, 422, 429], $this->fauxCodes($n, 3));
        self::assertSame('5 minutes', $this->message($n));
        $this->horloge->sleep(5 * 60 + 1);
        self::assertSame([422, 429], $this->fauxCodes($n, 2));
        self::assertSame('15 minutes', $this->message($n));
        $this->horloge->sleep(15 * 60 + 1);
        $n = $this->enAttente();
        self::assertSame([422, 429], $this->fauxCodes($n, 2));
        self::assertSame('1 heure', $this->message($n));
        $this->horloge->sleep(3600 + 1);
        $n = $this->enAttente();
        self::assertSame([422, 429], $this->fauxCodes($n, 2));
        self::assertSame('4 heures', $this->message($n));
    }

    public function testLeBlocageFinitEtLeBonCodeOuvre(): void
    {
        $n = $this->enAttente();
        $this->fauxCodes($n, 3);
        $this->horloge->sleep(4 * 60);
        self::assertSame(429, $n->post('/connexion/code', ['code' => $this->code()])->getStatusCode());
        $this->horloge->sleep(61);
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code()])->getStatusCode());
    }

    public function testUnCodeJusteRemetLeCompteurAZero(): void
    {
        $n = $this->enAttente();
        self::assertSame([422, 422], $this->fauxCodes($n, 2));
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code()])->getStatusCode());
        $this->horloge->sleep(30);
        $n = $this->enAttente();
        self::assertSame([422, 422], $this->fauxCodes($n, 2));
        self::assertSame(0, BaseDeTest::compter('journal_admin', "geste = 'second_facteur_bloque'"));
    }

    public function testAuTroisiemeCodeFauxUnCourrielALaPersonneEtUneCopieAXavier(): void
    {
        $this->fauxCodes($this->enAttente(), 3);
        $courriels = $this->courriels();
        self::assertCount(2, $courriels);
        // Ancré en début de ligne : « Reply-To: xavier@... » contient aussi « To: xavier@... ».
        $personne = array_values(array_filter($courriels, static fn (string $c): bool => preg_match('/^To: a@exemple\.ch\r$/m', $c) === 1));
        $copie = array_values(array_filter($courriels, static fn (string $c): bool => preg_match('/^To: xavier@exemple\.test\r$/m', $c) === 1));
        self::assertCount(1, $personne);
        self::assertCount(1, $copie);
        $texte = str_replace("\u{00A0}", ' ', $personne[0]);
        self::assertStringContainsString("Reply-To: xavier@exemple.test\r\n", $texte);
        self::assertStringContainsString('3 codes faux ont été tapés sur votre compte le mercredi 2 décembre à 10 h 00 : il est bloqué 5 minutes.', $texte);
        self::assertStringContainsString("Si ce n'était pas vous, prévenez Xavier tout de suite.", $texte);
        self::assertStringContainsString('https://exemple.test/mot-de-passe/oubli', $texte);
        self::assertStringContainsString('a@exemple.ch', $copie[0]);
        self::assertSame(1, BaseDeTest::compter('journal_admin', "artisan_id = {$this->jeu->a} AND geste = 'second_facteur_bloque' AND detail = '3 codes faux, compte bloqué 5 minutes'"));
    }

    public function testLesAutresCourrielsRepondentAussiAXavier(): void
    {
        $this->c->alertesSecondFacteur()->prevenir('second_facteur_codes', $this->jeu->a, $this->jeu->a);
        [$courriel] = $this->courriels();
        self::assertStringContainsString("Reply-To: xavier@exemple.test\r\n", $courriel);
        self::assertStringContainsString("prévenez Xavier tout de suite", str_replace("\u{00A0}", ' ', $courriel));
    }

    public function testSansAdresseDeContactNiReplyToNiCopie(): void
    {
        $c = Monde::conteneur($this->horloge, $this->dossiers->env() + ['CONTACT_ALERTE_COURRIEL' => 'pas une adresse']);
        $c->alertesSecondFacteur()->bloque($this->jeu->a, 3, 5);
        $c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        self::assertStringNotContainsString('Reply-To:', (string) file_get_contents($courriels[0]));
    }

    public function testLeBlocageVautAussiDansLaRubriqueSecurite(): void
    {
        $n = $this->enAttente();
        self::assertSame(303, $n->post('/connexion/code', ['code' => $this->code()])->getStatusCode());
        $n->get('/admin/securite');
        for ($i = 0; $i < 3; $i++) {
            $r = $n->post('/admin/securite/codes', ['code' => $this->faux()]);
        }
        self::assertSame(429, $r->getStatusCode());
        $this->horloge->sleep(30);
        self::assertSame(429, $n->post('/admin/securite/codes', ['code' => $this->code()])->getStatusCode());
    }

    public function testDureesEtPaliers(): void
    {
        self::assertSame([0, 5, 5, 15, 15, 60, 240, 1440, 1440], array_map(SecondFacteur::minutesPour(...), [2, 3, 4, 5, 6, 7, 9, 11, 30]));
        self::assertSame(['5 minutes', '1 minute', '1 heure', '2 heures', '24 heures'], array_map(static fn (int $m): string => str_replace("\u{00A0}", ' ', SecondFacteur::duree($m)), [5, 1, 60, 61, 1440]));
    }
}
