<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\CommandeSecondFacteur;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** bin/second-facteur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 8 ; SPEC 9, 12, 13). a est administrateur. */
final class CommandeSecondFacteurTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Dossiers $dossiers;
    private Conteneur $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-02 09:00:00', 'UTC');
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur($this->horloge, $this->dossiers->env());
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE id = {$this->jeu->a}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /**
     * @param list<string> $arguments
     * @return array{code: int, sortie: string}
     */
    private function lancer(array $arguments): array
    {
        $resultat = (new CommandeSecondFacteur($this->c))->executer($arguments);
        $this->c->apresReponse()->executer();
        return $resultat;
    }

    public function testReinitialiserRemetAZeroEtPrevient(): void
    {
        $sf = $this->c->secondFacteur();
        $cle = $sf->nouvelleCle();
        if ($cle === '') {
            self::fail('Clé vide.');
        }
        $sf->confirmerInstallation($this->jeu->a, $cle, TOTP::createFromSecret($cle, $this->horloge)->at(max(0, $this->horloge->now()->getTimestamp())));
        $r = $this->lancer(['a@exemple.ch', 'reinitialiser']);
        self::assertSame(0, $r['code']);
        self::assertStringContainsString('a@exemple.ch : second facteur remis à zéro', $r['sortie']);
        self::assertFalse($sf->installe($this->jeu->a));
        self::assertCount(1, $this->dossiers->courriels());
        self::assertSame(1, BaseDeTest::compter('journal_admin', "acteur_id = {$this->jeu->a} AND artisan_id = {$this->jeu->a} AND geste = 'second_facteur_reinitialise' AND detail = 'bin/second-facteur'"));
    }

    public function testDispenserEtSoumettre(): void
    {
        self::assertSame(0, $this->lancer(['a@exemple.ch', 'dispenser'])['code']);
        self::assertTrue($this->c->secondFacteur()->dispense($this->jeu->a));
        self::assertStringContainsString('dispensé : oui', $this->lancer(['a@exemple.ch', 'etat'])['sortie']);
        self::assertSame(0, $this->lancer(['a@exemple.ch', 'soumettre'])['code']);
        self::assertFalse($this->c->secondFacteur()->dispense($this->jeu->a));
        self::assertCount(2, $this->dossiers->courriels());
    }

    public function testCouperEtAllumerLInterrupteur(): void
    {
        self::assertSame(0, $this->lancer(['--tous', 'allumer'])['code']);
        self::assertTrue($this->c->secondFacteur()->interrupteurAllume());
        self::assertSame(0, $this->lancer(['--tous', 'couper'])['code']);
        self::assertFalse($this->c->secondFacteur()->interrupteurAllume());
        self::assertNotNull(BaseDeTest::ligne("SELECT change_le FROM interrupteur WHERE nom = 'second_facteur'")['change_le']);
    }

    public function testEtatDitToutEnUneLigne(): void
    {
        $this->lancer(['a@exemple.ch', 'dispenser']);
        self::assertSame("Interrupteur : coupé ; comptes dispensés : 1.\n", $this->lancer(['--tous', 'etat'])['sortie']);
        self::assertSame("a@exemple.ch : pas installé ; codes de secours : 0 ; appareils retenus : 0 ; dispensé : oui ; interrupteur : coupé.\n", $this->lancer(['a@exemple.ch', 'etat'])['sortie']);
    }

    public function testUnCourrielInconnuRendUneErreur(): void
    {
        $r = $this->lancer(['personne@exemple.ch', 'reinitialiser']);
        self::assertSame(1, $r['code']);
        self::assertSame("Aucun compte avec le courriel personne@exemple.ch.\n", $r['sortie']);
    }

    public function testUnArtisanNAPasDeSecondFacteur(): void
    {
        $r = $this->lancer(['b@exemple.ch', 'dispenser']);
        self::assertSame(1, $r['code']);
        self::assertStringContainsString("n'est pas un compte d'équipe", $r['sortie']);
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT second_facteur_dispense FROM artisan WHERE id = {$this->jeu->b}")['second_facteur_dispense']);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function usagesFaux(): iterable
    {
        yield 'rien' => [[]];
        yield 'un seul' => [['a@exemple.ch']];
        yield 'geste inconnu' => [['a@exemple.ch', 'supprimer']];
        yield 'tous inconnu' => [['--tous', 'reinitialiser']];
        yield 'trop' => [['a@exemple.ch', 'etat', 'encore']];
    }

    /** @param list<string> $arguments */
    #[\PHPUnit\Framework\Attributes\DataProvider('usagesFaux')]
    public function testUnUsageFauxMontreLUsage(array $arguments): void
    {
        $r = $this->lancer($arguments);
        self::assertSame(2, $r['code']);
        self::assertSame(CommandeSecondFacteur::USAGE, $r['sortie']);
    }
}
