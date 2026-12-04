<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\AlertesSecondFacteur;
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
 * Un courriel et une ligne de journal par geste sur le second facteur (docs/plans/2026-12-02_second-facteur/PLAN.md,
 * lot 7 ; SPEC 10 ; maquette, e10).
 */
final class AlertesSecondFacteurTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** @param array<string, string> $env */
    private function conteneur(array $env = []): Conteneur
    {
        return Monde::conteneur($this->horloge, $this->dossiers->env() + $env + ['APP_URL' => 'https://exemple.test']);
    }

    /** @return list<array{string, string}> l'objet décodé et le texte de chaque courriel écrit, insécables en espaces */
    private function courriels(): array
    {
        $lus = [];
        foreach ($this->dossiers->courriels() as $fichier) {
            $ecrit = (string) file_get_contents($fichier);
            if (preg_match('#^Subject: =\?UTF-8\?B\?([A-Za-z0-9+/=]+)\?=\r$#m', $ecrit, $m) !== 1) {
                self::fail("Courriel sans objet : $fichier");
            }
            $lus[] = [str_replace("\u{00A0}", ' ', (string) base64_decode($m[1], true)), str_replace("\u{00A0}", ' ', $ecrit)];
        }
        return $lus;
    }

    public function testChaqueGesteEcritUnCourrielEtUneLigneDeJournal(): void
    {
        $c = $this->conteneur();
        foreach (AlertesSecondFacteur::GESTES as $geste) {
            $c->alertesSecondFacteur()->prevenir($geste, $this->jeu->b, $this->jeu->a, 'essai');
        }
        // Le journal tout de suite, les courriels après la réponse.
        self::assertSame(10, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->b} AND detail = 'essai'"));
        self::assertSame([], $this->dossiers->courriels());
        $c->apresReponse()->executer();
        $lus = $this->courriels();
        self::assertCount(10, $lus);
        self::assertCount(10, array_unique(array_column($lus, 0)));
        foreach ($lus as [$objet, $texte]) {
            self::assertStringContainsString("To: b@exemple.ch\r\n", $texte, $objet);
            self::assertStringContainsString("Si ce n'était pas vous, prévenez un administrateur de Dicta tout de suite.", $texte, $objet);
            self::assertStringContainsString('le mercredi 2 décembre à 10 h 00', $texte, $objet);
            self::assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $texte, $objet);
        }
    }

    public function testLeCourrielNommeLeContactDuEnv(): void
    {
        $c = $this->conteneur(['CONTACT_ALERTE_SECURITE' => 'Xavier au 079 000 00 00']);
        $c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::REMIS_A_ZERO, $this->jeu->b, $this->jeu->a);
        $c->apresReponse()->executer();
        [[$objet, $texte]] = $this->courriels();
        self::assertSame('Votre second facteur a été remis à zéro', $objet);
        self::assertStringContainsString("Si ce n'était pas vous, prévenez Xavier au 079 000 00 00 tout de suite.", $texte);
        self::assertStringContainsString('https://exemple.test/connexion', $texte);
    }

    public function testUnGesteInconnuEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->conteneur()->alertesSecondFacteur()->prevenir('second_facteur_vole', $this->jeu->b, $this->jeu->a);
    }

    public function testUnCourrielQuiEchoueNeBloquePasLeGeste(): void
    {
        // Une adresse que la messagerie refuse : l'envoi échoue après la réponse.
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel = 'pas-une-adresse' WHERE id = {$this->jeu->a}");
        $c = $this->conteneur();
        $c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::CODES, $this->jeu->a, $this->jeu->a);
        self::assertSame(1, $c->apresReponse()->nombre());
        // L'envoi lève dans la tâche ; ApresReponse l'attrape et le journalise, rien ne remonte au geste.
        $c->apresReponse()->executer();
        self::assertSame([], $this->dossiers->courriels());
        self::assertSame(1, BaseDeTest::compter('journal_admin', "artisan_id = {$this->jeu->a} AND geste = 'second_facteur_codes'"));
    }

    public function testLInstallationPrevientSansDonnerNiCleNiCodes(): void
    {
        $c = $this->conteneur();
        $c->secondFacteur()->basculer(true);
        $n = new Navigateur($c);
        $n->connecter('a@exemple.ch');
        $page = (string) $n->get('/connexion/installer')->getContent();
        if (preg_match('#<span class="cle-2fa">([A-Z2-7 ]+)</span>#', $page, $m) !== 1) {
            self::fail("Pas de clé sur la page d'installation.");
        }
        $cle = str_replace(' ', '', $m[1]);
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        $n->post('/connexion/installer', ['code' => TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp()))]);
        $codes = (string) $n->get('/admin/securite/codes')->getContent();
        preg_match_all('#<span>([A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5})</span>#', $codes, $secours);
        self::assertCount(10, $secours[1]);
        $c->apresReponse()->executer();
        [[$objet, $texte]] = $this->courriels();
        self::assertSame('Code du téléphone installé sur votre compte', $objet);
        self::assertStringNotContainsString($cle, $texte);
        foreach ($secours[1] as $code) {
            self::assertStringNotContainsString($code, $texte);
        }
        self::assertSame(1, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->a} AND geste = 'second_facteur_installe'"));
    }
}
