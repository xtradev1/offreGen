<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\RappelsOffres;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le suivi des offres dans le temps (PLAN.md, lot 7) : le classement 14 jours après la fin de validité, et le courriel
 * du lundi et du mercredi dès 7 h à Zurich (Xavier, 2026-11-30), une fois par jour au plus, seulement si une offre
 * attend ou vient d'être classée, coupé par la case des réglages. Novembre 2026 : lundi 9, mercredi 11, jeudi 12.
 */
final class RappelsOffresTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-11-07 10:00:00', 'UTC');
        // L'offre de A, envoyée le 1er novembre : rouge dès le 8 ; valable jusqu'au 1er décembre (créée le 1er), classée le 15.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']}, cree_le = '2026-11-01 08:00:00', envoyee_le = '2026-11-01 09:00:00' WHERE id = {$this->jeu->offre['a']}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** Un passage du cron à cette heure-là (UTC) : le nombre de courriels envoyés. */
    private function passage(string $quand): int
    {
        $this->horloge->modify($quand);
        return Monde::conteneur($this->horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test'])->rappelsOffres()->envoyer();
    }

    /** @return list<string> */
    private function contenus(): array
    {
        return array_map(static fn (string $f): string => (string) file_get_contents($f), $this->dossiers->courriels());
    }

    public function testLeLundiDesSeptHeuresUneFoisParJour(): void
    {
        // Lundi 9 novembre, 6 h 50 à Zurich : trop tôt.
        self::assertSame(0, $this->passage('2026-11-09 05:50:00'));
        // 7 h 00 à Zurich (6 h UTC) : il part, une fois.
        self::assertSame(1, $this->passage('2026-11-09 06:00:00'));
        self::assertSame(0, $this->passage('2026-11-09 06:10:00'));
        self::assertSame(0, $this->passage('2026-11-09 15:00:00'));
        $courriels = $this->contenus();
        self::assertCount(1, $courriels);
        $texte = $courriels[0];
        self::assertStringContainsString('a@exemple.ch', $texte);
        self::assertStringContainsString('1 offre à relancer', $texte);
        self::assertStringContainsString('Offre a · CHF', $texte);
        self::assertStringContainsString('Client a. Envoyée le 01.11.2026, sans réponse depuis 8 jours.', $texte);
        self::assertStringContainsString('https://exemple.test/?filtre=afaire', $texte);
    }

    public function testNiLeMardiNiLeJeudi(): void
    {
        self::assertSame(0, $this->passage('2026-11-10 08:00:00'));
        self::assertSame(0, $this->passage('2026-11-12 08:00:00'));
        self::assertSame(1, $this->passage('2026-11-11 08:00:00'));
    }

    /** Les jours choisis par l'artisan (D-0481) : le mardi seul, ni le lundi ni le mercredi. Novembre 2026 : mardi 10. */
    public function testLesJoursChoisisParLArtisan(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel_suivi_jours = '2' WHERE id = {$this->jeu->a}");
        self::assertSame(0, $this->passage('2026-11-09 08:00:00'));
        self::assertSame(1, $this->passage('2026-11-10 08:00:00'));
        self::assertSame(0, $this->passage('2026-11-11 08:00:00'));
    }

    public function testLaPhraseDesJours(): void
    {
        $nb = "\u{00A0}";
        self::assertSame("Le lundi et le mercredi, dès 7{$nb}h.", RappelsOffres::phrase([1, 3]));
        self::assertSame("Le mardi, dès 7{$nb}h.", RappelsOffres::phrase([2]));
        self::assertSame("Du lundi au vendredi, dès 7{$nb}h.", RappelsOffres::phrase([1, 2, 3, 4, 5]));
        self::assertSame("Le lundi, le mercredi et le vendredi, dès 7{$nb}h.", RappelsOffres::phrase([1, 3, 5]));
        self::assertSame("Tous les jours, dès 7{$nb}h.", RappelsOffres::phrase([1, 2, 3, 4, 5, 6, 7]));
        self::assertSame([1, 3], RappelsOffres::jours(''));
        self::assertSame([2, 5], RappelsOffres::jours('52x9'));
        self::assertSame('13', RappelsOffres::chiffres([]));
    }

    public function testRienNePartSiRienNAttendNiSiLaCaseEstDecochee(): void
    {
        // Le 5 novembre, rien n'est rouge : un lundi fictif ne change rien, mais l'offre n'est pas à relancer avant le 8.
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-08 09:00:00' WHERE id = {$this->jeu->offre['a']}");
        self::assertSame(0, $this->passage('2026-11-09 08:00:00'));
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-01 09:00:00' WHERE id = {$this->jeu->offre['a']}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel_suivi = 0 WHERE id = {$this->jeu->a}");
        self::assertSame(0, $this->passage('2026-11-11 08:00:00'));
        // Une démonstration n'en reçoit jamais.
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel_suivi = 1, demo = 1 WHERE id = {$this->jeu->a}");
        self::assertSame(0, $this->passage('2026-11-16 08:00:00'));
        self::assertSame([], $this->contenus());
    }

    public function testClasseeSeulePuisNommeeUneFois(): void
    {
        // Mardi 15 décembre : classée par le passage, sans courriel ce jour-là.
        self::assertSame(0, $this->passage('2026-12-15 08:00:00'));
        $offre = BaseDeTest::ligne("SELECT classee_le FROM offre WHERE id = {$this->jeu->offre['a']}");
        self::assertSame('2026-12-15 08:00:00', $offre['classee_le']);
        self::assertSame(1, BaseDeTest::compter('offre_evenement', "offre_id = {$this->jeu->offre['a']} AND genre = 'classee_seule'"));
        // Mercredi 16 : le courriel la nomme.
        self::assertSame(1, $this->passage('2026-12-16 08:00:00'));
        $texte = $this->contenus()[0];
        self::assertStringContainsString('1 offre classée sans réponse', $texte);
        self::assertStringContainsString('Plus valable depuis le 02.12.2026', $texte);
        // Lundi 21 : déjà nommée, plus rien à dire.
        self::assertSame(0, $this->passage('2026-12-21 08:00:00'));
        self::assertCount(1, $this->contenus());
        // Le passage suivant ne la classe pas une deuxième fois.
        self::assertSame(1, BaseDeTest::compter('offre_evenement', "offre_id = {$this->jeu->offre['a']} AND genre = 'classee_seule'"));
    }

    public function testUneOffreAccepteeOuRelanceeDeuxFoisNeReclamePlus(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET relances_depuis_envoi = 2, derniere_relance_le = '2026-11-05 09:00:00' WHERE id = {$this->jeu->offre['a']}");
        self::assertSame(0, $this->passage('2026-11-16 08:00:00'));
        BaseDeTest::pdo()->exec("UPDATE offre SET relances_depuis_envoi = 0, acceptee_le = '2026-11-05 09:00:00' WHERE id = {$this->jeu->offre['a']}");
        self::assertSame(0, $this->passage('2026-11-18 08:00:00'));
        self::assertSame([], $this->contenus());
    }

    public function testLaCaseDesReglages(): void
    {
        $a = new \OffreGen\Tests\Outils\Navigateur(Monde::conteneur());
        $a->connecter('a@exemple.ch');
        $page = (string) $a->get('/reglages/courriels')->getContent();
        self::assertStringContainsString('<input type="checkbox" name="suivi" value="1" checked>', $page);
        self::assertSame(303, $a->post('/reglages/courriels', ['offre_prete' => '1', 'dictee_echec' => '1'])->getStatusCode());
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT courriel_suivi FROM artisan WHERE id = {$this->jeu->a}")['courriel_suivi']);
    }
}
