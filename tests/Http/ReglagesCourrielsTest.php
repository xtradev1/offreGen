<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Le courriel « offre prête » (M2 de Xavier, 2026-11-23) : un réglage pour le recevoir ou non, et l'écran d'attente
 * qui dit au serveur que l'artisan suit son offre.
 */
final class ReglagesCourrielsTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    private function navigateur(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        return $n;
    }

    private function reglage(int $artisan, string $colonne = 'courriel_offre_prete'): int
    {
        return (int) BaseDeTest::ligne("SELECT $colonne AS v FROM artisan WHERE id = $artisan")['v'];
    }

    public function testLeReglageSeLitEtSeChange(): void
    {
        $n = $this->navigateur();
        self::assertStringContainsString('href="/reglages/courriels"', (string) $n->get('/reglages')->getContent());
        $page = $n->get('/reglages/courriels');
        self::assertSame(200, $page->getStatusCode());
        // Par défaut, l'artisan est prévenu.
        self::assertStringContainsString('name="offre_prete" value="1" checked', (string) $page->getContent());
        self::assertStringContainsString('name="dictee_echec" value="1" checked', (string) $page->getContent());

        self::assertSame(303, $n->post('/reglages/courriels', [])->getStatusCode());
        self::assertSame(0, $this->reglage($this->jeu->a));
        self::assertSame(0, $this->reglage($this->jeu->a, 'courriel_dictee_echec'));
        // Les interrupteurs sont coupés ; les jours des relances (D-0481) restent cochés, cachés avec leur interrupteur.
        $coupe = (string) $n->get('/reglages/courriels')->getContent();
        foreach (['offre_prete', 'dictee_echec', 'suivi'] as $nom) {
            self::assertStringNotContainsString('name="' . $nom . '" value="1" checked', $coupe, $nom);
        }
        // Le résumé de la rubrique suit le réglage (campagne Haiku, 09.12 : il disait toujours « Prévenu »).
        self::assertStringContainsString('<small>Pas prévenu quand une offre est prête</small>', (string) $n->get('/reglages')->getContent());
        // Le réglage d'un artisan ne touche pas celui d'un autre.
        self::assertSame(1, $this->reglage($this->jeu->b));
        self::assertSame(1, $this->reglage($this->jeu->b, 'courriel_dictee_echec'));

        // Les deux cases sont indépendantes.
        self::assertSame(303, $n->post('/reglages/courriels', ['offre_prete' => '1'])->getStatusCode());
        self::assertSame(1, $this->reglage($this->jeu->a));
        self::assertSame(0, $this->reglage($this->jeu->a, 'courriel_dictee_echec'));
        $n->get('/reglages/courriels');
        self::assertSame(303, $n->post('/reglages/courriels', ['dictee_echec' => '1'])->getStatusCode());
        self::assertSame(0, $this->reglage($this->jeu->a));
        self::assertSame(1, $this->reglage($this->jeu->a, 'courriel_dictee_echec'));
    }

    /** Les jours du courriel des relances (D-0481) : sept cases, la phrase suit ; sans aucun jour, le courriel se coupe. */
    public function testLesJoursDesRelances(): void
    {
        $n = $this->navigateur();
        $page = (string) $n->get('/reglages/courriels')->getContent();
        self::assertStringContainsString('Mes offres à relancer', $page);
        self::assertStringContainsString('name="jours[]" value="1" checked', $page);
        self::assertStringContainsString('name="jours[]" value="3" checked', $page);
        self::assertStringNotContainsString('name="jours[]" value="2" checked', $page);
        self::assertStringContainsString("Le lundi et le mercredi, dès 7\u{00A0}h.", $page);

        self::assertSame(303, $n->post('/reglages/courriels', ['suivi' => '1', 'jours_envoyes' => '1', 'jours' => ['1', '3', '5']])->getStatusCode());
        self::assertSame('135', BaseDeTest::ligne("SELECT courriel_suivi_jours FROM artisan WHERE id = {$this->jeu->a}")['courriel_suivi_jours']);
        self::assertStringContainsString("Le lundi, le mercredi et le vendredi, dès 7\u{00A0}h.", (string) $n->get('/reglages/courriels')->getContent());
        self::assertSame(1, $this->reglage($this->jeu->a, 'courriel_suivi'));

        // Plus aucun jour : le courriel se coupe, les jours reprennent le lundi et le mercredi.
        self::assertSame(303, $n->post('/reglages/courriels', ['suivi' => '1', 'jours_envoyes' => '1'])->getStatusCode());
        self::assertSame(0, $this->reglage($this->jeu->a, 'courriel_suivi'));
        self::assertSame('13', BaseDeTest::ligne("SELECT courriel_suivi_jours FROM artisan WHERE id = {$this->jeu->a}")['courriel_suivi_jours']);
        // Un jour hors de la semaine ne compte pas ; un autre compte n'est pas touché.
        $n->get('/reglages/courriels');
        self::assertSame(303, $n->post('/reglages/courriels', ['suivi' => '1', 'jours_envoyes' => '1', 'jours' => ['9', '7']])->getStatusCode());
        self::assertSame('7', BaseDeTest::ligne("SELECT courriel_suivi_jours FROM artisan WHERE id = {$this->jeu->a}")['courriel_suivi_jours']);
        self::assertSame('13', BaseDeTest::ligne("SELECT courriel_suivi_jours FROM artisan WHERE id = {$this->jeu->b}")['courriel_suivi_jours']);
    }

    public function testLEcranDAttenteDitQueLArtisanSuitSonOffre(): void
    {
        $suivi = static fn (string $uuid): ?string => BaseDeTest::ligne("SELECT suivi_le FROM enregistrement WHERE uuid = '$uuid'")['suivi_le'];
        self::assertNull($suivi($this->jeu->uuid['a']));
        $n = $this->navigateur();
        self::assertSame(200, $n->get("/enregistrements/{$this->jeu->uuid['a']}/etat")->getStatusCode());
        self::assertSame('2026-11-07 10:00:00', $suivi($this->jeu->uuid['a']));
        // L'enregistrement d'un autre artisan n'existe pas pour lui, et n'est pas marqué.
        self::assertSame(404, $n->get("/enregistrements/{$this->jeu->uuid['b']}/etat")->getStatusCode());
        self::assertNull($suivi($this->jeu->uuid['b']));
    }
}
