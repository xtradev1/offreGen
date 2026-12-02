<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\SecondFacteur;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Le service du second facteur, sans écran (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 2). Le compte a est
 * administrateur, l'interrupteur allumé, sans dispense ; b reste un artisan.
 */
final class SecondFacteurTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Conteneur $c;
    private SecondFacteur $sf;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 10:00:00', 'UTC');
        $this->c = Monde::conteneur($this->horloge);
        $this->sf = $this->c->secondFacteur();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
        $this->sf->basculer(true);
    }

    /** Le code que montre l'application du téléphone, à l'heure de l'horloge des tests décalée de $secondes. */
    private function code(string $cle, int $secondes = 0): string
    {
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        return TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp() + $secondes));
    }

    /** @return array{0: string, 1: list<string>} la clé et les codes de secours */
    private function installer(): array
    {
        $cle = $this->sf->nouvelleCle();
        $codes = $this->sf->confirmerInstallation($this->jeu->a, $cle, $this->code($cle));
        self::assertNotNull($codes);
        return [$cle, $codes];
    }

    private function requete(?Cookie $temoin = null): Request
    {
        return Request::create('/', cookies: $temoin === null ? [] : [$temoin->getName() => (string) $temoin->getValue()]);
    }

    private function version(int $id): int
    {
        return (int) BaseDeTest::ligne("SELECT version_session FROM artisan WHERE id = $id")['version_session'];
    }

    public function testLaCleNeuveFaitTrenteDeuxCaracteresBase32(): void
    {
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $this->sf->nouvelleCle());
    }

    public function testUnCodeFauxNInstallePas(): void
    {
        $cle = $this->sf->nouvelleCle();
        self::assertNull($this->sf->confirmerInstallation($this->jeu->a, $cle, '000000' === $this->code($cle) ? '111111' : '000000'));
        self::assertFalse($this->sf->installe($this->jeu->a));
    }

    public function testUnCodeJusteEstAccepte(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(30);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($cle)));
    }

    public function testLesEspacesDansLeCodeSontTolérés(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(30);
        $code = $this->code($cle);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, ' ' . substr($code, 0, 3) . ' ' . substr($code, 3) . ' '));
    }

    public function testUnCodeDuPasSuivantOuPrecedentEstAccepte(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(90);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($cle, -30)));
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($cle, 30)));
    }

    public function testUnCodeDeDeuxPasDEcartEstRefuse(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(300);
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $this->code($cle, 60)));
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $this->code($cle, -60)));
    }

    public function testUnCodeDejaUtiliseEstRefuse(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(30);
        $code = $this->code($cle);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $code));
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $code));
    }

    public function testLeCodeDeLInstallationNeResertPas(): void
    {
        $cle = $this->sf->nouvelleCle();
        $code = $this->code($cle);
        self::assertNotNull($this->sf->confirmerInstallation($this->jeu->a, $cle, $code));
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $code));
    }

    public function testUnCodePlusAncienQueLeDernierAccepteEstRefuse(): void
    {
        [$cle] = $this->installer();
        $this->horloge->sleep(60);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($cle, 30)));
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $this->code($cle)));
    }

    public function testLaCleEnBaseEstChiffree(): void
    {
        [$cle] = $this->installer();
        $enBase = (string) BaseDeTest::ligne("SELECT second_facteur_cle FROM artisan WHERE id = {$this->jeu->a}")['second_facteur_cle'];
        self::assertNotSame('', $enBase);
        self::assertStringNotContainsString($cle, $enBase);
        self::assertStringNotContainsString($cle, (string) base64_decode($enBase, true));
    }

    public function testLInstallationRendDixCodesDeSecoursDifferents(): void
    {
        [, $codes] = $this->installer();
        self::assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/', $code);
        }
        self::assertSame(10, $this->sf->codesRestants($this->jeu->a));
        // En base, l'empreinte seule.
        self::assertSame(0, BaseDeTest::compter('code_secours', "empreinte LIKE '%" . str_replace('-', '', $codes[0]) . "%'"));
    }

    public function testUnCodeDeSecoursSertUneFois(): void
    {
        [, $codes] = $this->installer();
        self::assertTrue($this->sf->utiliserCodeSecours($this->jeu->a, $codes[3]));
        self::assertFalse($this->sf->utiliserCodeSecours($this->jeu->a, $codes[3]));
        self::assertSame(9, $this->sf->codesRestants($this->jeu->a));
    }

    public function testUnCodeDeSecoursSeTapeSansTiretEnMinusculesAvecEspaces(): void
    {
        [, $codes] = $this->installer();
        self::assertTrue($this->sf->utiliserCodeSecours($this->jeu->a, ' ' . strtolower(str_replace('-', ' ', $codes[0]))));
    }

    public function testLeCodeDeSecoursDUnAutreCompteNeSertPas(): void
    {
        [, $codes] = $this->installer();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->b}");
        self::assertFalse($this->sf->utiliserCodeSecours($this->jeu->b, $codes[0]));
    }

    public function testRegenererTueLesAnciensCodes(): void
    {
        [, $anciens] = $this->installer();
        $nouveaux = $this->sf->regenererCodes($this->jeu->a);
        self::assertFalse($this->sf->utiliserCodeSecours($this->jeu->a, $anciens[0]));
        self::assertTrue($this->sf->utiliserCodeSecours($this->jeu->a, $nouveaux[0]));
    }

    public function testUnMembreSansAppareilRetenuEstExige(): void
    {
        $this->installer();
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete()));
    }

    public function testLAppareilRetenuPasseLeCode(): void
    {
        $this->installer();
        $temoin = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        self::assertTrue($temoin->isHttpOnly());
        self::assertSame('lax', $temoin->getSameSite());
        self::assertFalse($this->sf->exige($this->jeu->a, $this->requete($temoin)));
    }

    public function testLAppareilRetenuExpireAuSoixanteEtUniemeJour(): void
    {
        $this->installer();
        $temoin = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        $this->horloge->sleep(60 * 86400 - 60);
        self::assertFalse($this->sf->exige($this->jeu->a, $this->requete($temoin)));
        $this->horloge->sleep(120);
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete($temoin)));
    }

    public function testLeTemoinDUnAutreCompteNeVautRien(): void
    {
        $this->installer();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->b}");
        $temoin = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        self::assertTrue($this->sf->exige($this->jeu->b, $this->requete($temoin)));
    }

    public function testUnTemoinFabriqueNeVautRien(): void
    {
        $this->installer();
        $vrai = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        [$selecteur] = explode('.', (string) $vrai->getValue());
        $faux = Cookie::create(SecondFacteur::TEMOIN, $selecteur . '.' . str_repeat('A', 43));
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete($faux)));
    }

    public function testUnChangementDeMotDePasseOublieLesAppareils(): void
    {
        $this->installer();
        $temoin = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        $this->c->artisans()->remplacerMotDePasse($this->jeu->a, password_hash('un autre mot de passe', PASSWORD_DEFAULT));
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete($temoin)));
    }

    public function testOublierLesAppareils(): void
    {
        $this->installer();
        $temoin = $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        self::assertSame(1, $this->sf->oublierAppareils($this->jeu->a));
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete($temoin)));
    }

    public function testInterrupteurCoupeNExigePlusRienEtGardeLaCle(): void
    {
        [$cle] = $this->installer();
        $this->sf->basculer(false);
        self::assertFalse($this->sf->exige($this->jeu->a, $this->requete()));
        $this->sf->basculer(true);
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete()));
        $this->horloge->sleep(30);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($cle)));
    }

    public function testUnCompteDispenseNEstPasExige(): void
    {
        $this->sf->dispenser($this->jeu->a, true);
        self::assertFalse($this->sf->exige($this->jeu->a, $this->requete()));
        $this->sf->dispenser($this->jeu->a, false);
        self::assertTrue($this->sf->exige($this->jeu->a, $this->requete()));
    }

    public function testUnArtisanNEstJamaisExigeNiDispensable(): void
    {
        self::assertFalse($this->sf->exige($this->jeu->b, $this->requete()));
        $this->expectException(\InvalidArgumentException::class);
        $this->sf->dispenser($this->jeu->b, true);
    }

    public function testModerateurEtCommercialSontExiges(): void
    {
        foreach (['moderateur', 'commercial'] as $role) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET role = '$role' WHERE id = {$this->jeu->b}");
            self::assertTrue($this->sf->exige($this->jeu->b, $this->requete()), $role);
        }
    }

    public function testLaRemiseAZeroEffaceToutEtFermeLesSessions(): void
    {
        $this->installer();
        $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        $avant = $this->version($this->jeu->a);
        $this->sf->reinitialiser($this->jeu->a);
        self::assertFalse($this->sf->installe($this->jeu->a));
        self::assertSame(0, $this->sf->codesRestants($this->jeu->a));
        self::assertSame(0, BaseDeTest::compter('appareil_retenu', "artisan_id = {$this->jeu->a}"));
        self::assertSame($avant + 1, $this->version($this->jeu->a));
    }

    public function testUnNouveauTelephoneRemplaceLaClePasAvantSonCode(): void
    {
        [$ancienne] = $this->installer();
        $nouvelle = $this->sf->nouvelleCle();
        self::assertFalse($this->sf->changerCle($this->jeu->a, $nouvelle, $this->code($ancienne)));
        $this->horloge->sleep(30);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($ancienne)));
        $this->horloge->sleep(30);
        self::assertTrue($this->sf->changerCle($this->jeu->a, $nouvelle, $this->code($nouvelle)));
        $this->horloge->sleep(30);
        self::assertFalse($this->sf->verifierCode($this->jeu->a, $this->code($ancienne)));
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($nouvelle)));
    }

    public function testLeLienDeLApplicationNommeDictaEtLeCompte(): void
    {
        $lien = $this->sf->lienApplication('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'nina@exemple.ch');
        self::assertStringStartsWith('otpauth://totp/Dicta%3Anina%40exemple.ch?', $lien);
        self::assertStringContainsString('secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $lien);
        $svg = $this->sf->qrSvg($lien);
        self::assertStringStartsWith('<svg', ltrim($svg));
    }

    public function testSansCleDuEnvInterrupteurCoupeRienNePlante(): void
    {
        $this->sf->basculer(false);
        $c = Monde::conteneur($this->horloge, ['SECOND_FACTEUR_CLE' => '']);
        self::assertFalse($c->secondFacteur()->exige($this->jeu->a, $this->requete()));
    }

    public function testSansCleDuEnvLInstallationDitQuoiFaire(): void
    {
        $c = Monde::conteneur($this->horloge, ['SECOND_FACTEUR_CLE' => '']);
        $sf = $c->secondFacteur();
        $cle = $sf->nouvelleCle();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SECOND_FACTEUR_CLE');
        $sf->confirmerInstallation($this->jeu->a, $cle, $this->code($cle));
    }

    // Revue du 2026-12-02.

    public function testLeTemoinEstSecureSurUnSiteEnHttps(): void
    {
        $https = Monde::conteneur($this->horloge, ['APP_URL' => 'https://exemple.test'])->secondFacteur()->retenirAppareil($this->jeu->a, 0);
        $http = Monde::conteneur($this->horloge, ['APP_URL' => 'http://localhost:8000'])->secondFacteur()->retenirAppareil($this->jeu->a, 0);
        self::assertSame([true, false], [$https->isSecure(), $http->isSecure()]);
    }

    public function testUneSecondeInstallationNEcrasePasLaPremiere(): void
    {
        [$premiere] = $this->installer();
        $seconde = $this->sf->nouvelleCle();
        try {
            $this->sf->confirmerInstallation($this->jeu->a, $seconde, $this->code($seconde));
            self::fail('La seconde installation a écrasé la première.');
        } catch (\DomainException) {
        }
        self::assertSame(10, $this->sf->codesRestants($this->jeu->a));
        $this->horloge->sleep(30);
        self::assertTrue($this->sf->verifierCode($this->jeu->a, $this->code($premiere)));
    }

    public function testAllumerFermeLesSessionsDEquipeNonDispensees(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', second_facteur_dispense = 1 WHERE id = {$this->jeu->b}");
        $artisan = $this->c->artisans()->creer('artisan@exemple.ch', 'x', 'Artisan', false, null, $this->jeu->maintenant);
        $avant = [$this->version($this->jeu->a), $this->version($this->jeu->b), $this->version($artisan)];
        $this->sf->basculer(false);
        self::assertSame($avant, [$this->version($this->jeu->a), $this->version($this->jeu->b), $this->version($artisan)]);
        $this->sf->basculer(true);
        // L'administrateur repasse par le code ; le dispensé et l'artisan gardent leur session.
        self::assertSame([$avant[0] + 1, $avant[1], $avant[2]], [$this->version($this->jeu->a), $this->version($this->jeu->b), $this->version($artisan)]);
    }

    public function testSoumettreDeNouveauFermeLesSessions(): void
    {
        $this->sf->dispenser($this->jeu->a, true);
        $avant = $this->version($this->jeu->a);
        $this->sf->dispenser($this->jeu->a, false);
        self::assertSame($avant + 1, $this->version($this->jeu->a));
    }

    public function testSansLigneDInterrupteurBasculerLeDit(): void
    {
        BaseDeTest::pdo()->exec("DELETE FROM interrupteur WHERE nom = 'second_facteur'");
        try {
            self::assertFalse($this->sf->basculer(true));
            self::assertFalse($this->sf->interrupteurAllume());
        } finally {
            BaseDeTest::pdo()->exec("INSERT INTO interrupteur (nom, allume) VALUES ('second_facteur', 0)");
        }
    }

    public function testChangerDeTelephoneFermeLesAutresSessionsEtOublieLesAppareils(): void
    {
        $this->installer();
        $this->sf->retenirAppareil($this->jeu->a, $this->version($this->jeu->a));
        $avant = $this->version($this->jeu->a);
        self::assertSame($avant + 1, $this->sf->fermerAutresSessions($this->jeu->a));
        self::assertSame(0, BaseDeTest::compter('appareil_retenu', "artisan_id = {$this->jeu->a}"));
    }
}
