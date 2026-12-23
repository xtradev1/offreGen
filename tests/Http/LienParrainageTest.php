<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le lien d'un parrain (docs/plans/2026-12-19_parrainage/PLAN.md, lot 8 ; SPEC P1, P3) : /p/CODE pose un témoin, le
 * code est gardé sur le compte à la première ouverture de la fenêtre d'abonnement et y remplit le champ. Un code par
 * défaut qui ne vaut pas ne s'affiche jamais comme une erreur du client. A s'abonne, B est le parrain.
 */
final class LienParrainageTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'KRCH42' WHERE id = {$this->jeu->b}");
    }

    private function navigateur(): Navigateur
    {
        return new Navigateur(Monde::conteneur(new MockClock('2026-12-21 09:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule']));
    }

    private static function lisible(string $html): string
    {
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
    }

    private function codeRecu(int $artisan): ?string
    {
        $code = BaseDeTest::ligne("SELECT code_recu FROM artisan WHERE id = $artisan")['code_recu'];
        return $code === null ? null : (string) $code;
    }

    public function testLeLienPoseUnTemoinEtRemplitLeChamp(): void
    {
        $n = $this->navigateur();
        $r = $n->get('/p/krch42');
        self::assertSame([303, '/'], [$r->getStatusCode(), $r->headers->get('Location')]);
        self::assertSame('KRCH42', $n->temoin('parrain'));

        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        self::assertNull($this->codeRecu($this->jeu->a));
        $html = (string) $n->get('/abonnement/nouveau')->getContent();
        self::assertStringContainsString('value="KRCH42" readonly', $html);
        $page = self::lisible($html);
        self::assertStringContainsString('CHF 19.50 le premier mois', $page);
        self::assertStringContainsString('Entreprise B verra que vous avez utilisé son code.', $page);
        self::assertSame('KRCH42', $this->codeRecu($this->jeu->a), 'le code est gardé sur le compte');
        self::assertNull($n->temoin('parrain'), 'le témoin lu est effacé : il ne passe pas au compte suivant du même appareil');

        // « Retirer » : le champ revient vide, au prix normal ; le code reste gardé pour une autre visite.
        $retire = self::lisible((string) $n->get('/abonnement/nouveau?rythme=mois&saisir=1')->getContent());
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $retire);
        self::assertStringNotContainsString('Code non valable.', $retire);
    }

    /** Le code gardé sur le compte remplit le champ depuis un autre appareil, sans témoin. */
    public function testLeCodeGardeSuitLeCompte(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_recu = 'KRCH42' WHERE id = {$this->jeu->a}");
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        self::assertNull($n->temoin('parrain'));
        self::assertStringContainsString('value="KRCH42" readonly', (string) $n->get('/abonnement/nouveau')->getContent());
    }

    /** Un code mal formé ne pose rien ; un code bien formé que personne ne porte se pose sans rien révéler, puis s'ignore. */
    public function testUnCodeQuiNeVautPasNeDitRien(): void
    {
        $n = $this->navigateur();
        self::assertSame(303, $n->get('/p/pas-un-code')->getStatusCode());
        self::assertNull($n->temoin('parrain'));
        self::assertSame(303, $n->get('/p/ZZZZZZ')->getStatusCode());
        self::assertSame('ZZZZZZ', $n->temoin('parrain'));
        $n->connecter('a@exemple.ch');
        $page = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $page);
        self::assertStringNotContainsString('Code non valable.', $page);
        self::assertNull($this->codeRecu($this->jeu->a), 'un code que personne ne porte ne se garde pas');
    }

    /**
     * Revue du 21 décembre 2026 (sécurité, M1) : le témoin compte comme une saisie. Chaque témoin qui ne vaut pas est un
     * essai refusé ; après dix, la saisie est fermée et un témoin juste ne dit plus rien, comme un témoin faux.
     */
    public function testLeTemoinNeContournePasLeFrein(): void
    {
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        for ($i = 0; $i < 10; $i++) {
            // Dix lettres de l'alphabet des codes (ni I, ni L, ni O) : chaque lien pose son témoin.
            $n->get('/p/ZZZZZ' . 'ABCDEFGHJK'[$i]);
            $page = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
            self::assertStringNotContainsString('Code non valable.', $page, 'un témoin refusé ne s\'affiche pas comme une erreur');
            self::assertNull($n->temoin('parrain'), "essai $i : le témoin lu est effacé");
        }
        self::assertSame(10, BaseDeTest::compter('parrainage_essai', "artisan_id = {$this->jeu->a}"));

        $n->get('/p/KRCH42');
        $ferme = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringNotContainsString('Entreprise B', $ferme, 'saisie fermée : un code juste ne montre plus le nom');
        self::assertStringNotContainsString("Trop d'essais", $ferme, 'aucune différence entre un témoin juste et un témoin faux');
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $ferme);
        self::assertNull($this->codeRecu($this->jeu->a));
        self::assertSame(10, BaseDeTest::compter('parrainage_essai', "artisan_id = {$this->jeu->a}"), 'une saisie fermée ne compte plus');
    }

    /** Son propre lien ne fait pas de soi son filleul. */
    public function testSonPropreLienNeRemplitRien(): void
    {
        $n = $this->navigateur();
        $n->get('/p/KRCH42');
        $n->connecter('b@exemple.ch');
        $page = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $page);
        self::assertStringNotContainsString('Code non valable.', $page);
        self::assertNull($this->codeRecu($this->jeu->b));
    }
}
