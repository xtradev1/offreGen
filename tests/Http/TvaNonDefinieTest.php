<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La TVA pas encore définie (lot 15, R24 ; M-4 et O-2 de Xavier, 2026-12-01 : « au lieu de mettre TVA, tu mets juste
 * entreprise non définie, pas de TVA. Puis là, s'il clique, il doit pouvoir rajouter une TVA »). Un compte gratuit neuf
 * naît sans taux (CompteGratuitTest) ; ici, le compte A y est mis à la main.
 * Jeu : une ligne de 12,5 m² à 18.50, soit 231.25.
 */
final class TvaNonDefinieTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $o;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->o = '/offres/' . $this->jeu->offre['a'];
    }

    private function taux(): ?int
    {
        $t = BaseDeTest::ligne("SELECT tva_pour_dix_mille FROM artisan WHERE id = {$this->jeu->a}")['tva_pour_dix_mille'];
        return $t === null ? null : (int) $t;
    }

    public function testLOffreEstSansTvaEtLeDit(): void
    {
        $offre = (string) $this->a->get($this->o)->getContent();
        self::assertStringContainsString('<span>Entreprise non définie, pas de TVA</span><a class="lien" href="' . $this->o . '/tva" data-en-feuille>+ TVA</a>', $offre);
        self::assertStringNotContainsString('TVA 8,1', $offre);
        self::assertMatchesRegularExpression('#<span>Total</span><span class="num" data-total>CHF\x{00A0}231\.25</span>#u', $offre);
        $document = (string) $this->a->get("$this->o/document")->getContent();
        self::assertStringNotContainsString('TVA', $document);
        self::assertStringNotContainsString('Entreprise non définie', $document);
        // Le sommaire des réglages le dit aussi.
        self::assertStringContainsString('TVA non définie', (string) $this->a->get('/reglages')->getContent());
    }

    public function testPlusTvaFixeLeTauxDeLEntreprise(): void
    {
        $feuille = (string) $this->a->get("$this->o/tva")->getContent();
        self::assertStringContainsString("TVA de l'entreprise", $feuille);
        foreach (['0' => 'Non assujetti', '810' => "8,1\u{00A0}%", '260' => "2,6\u{00A0}%", '380' => "3,8\u{00A0}%"] as $v => $texte) {
            self::assertMatchesRegularExpression('#<label class="puce"><input type="radio" name="tva" value="' . $v . '">' . preg_quote($texte, '#') . '</label>#u', $feuille);
        }
        self::assertStringContainsString('Enregistrer', $feuille);

        foreach (['', '999', 'abc'] as $faux) {
            self::assertSame(422, $this->a->post("$this->o/tva", ['tva' => $faux])->getStatusCode(), "taux « $faux »");
            self::assertNull($this->taux());
        }
        $r = $this->a->post("$this->o/tva", ['tva' => '810']);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame($this->o, $r->headers->get('Location'));
        self::assertSame(810, $this->taux());
        $offre = (string) $this->a->get($this->o)->getContent();
        self::assertStringNotContainsString('Entreprise non définie', $offre);
        self::assertMatchesRegularExpression('#TVA 8,1\x{00A0}%</span><span class="num">CHF\x{00A0}18\.73#u', $offre);
    }

    public function testNonAssujettiCompteCommeUnChoix(): void
    {
        $this->a->get("$this->o/tva");
        self::assertSame(303, $this->a->post("$this->o/tva", ['tva' => '0'])->getStatusCode());
        self::assertSame(0, $this->taux());
        self::assertStringNotContainsString('Entreprise non définie', (string) $this->a->get($this->o)->getContent());
    }

    public function testUneAutreRubriqueNeDefinitPasLaTva(): void
    {
        $this->a->get('/reglages/entreprise');
        // Le téléphone seul, enregistré automatiquement : la TVA reste à définir (pas « Non assujetti » en silence).
        self::assertSame(200, $this->a->post('/reglages', ['telephone' => '032 422 00 00', 'retour' => '/reglages/entreprise'], json: true)->getStatusCode());
        self::assertNull($this->taux());
        // La rubrique de la TVA ne coche rien.
        self::assertDoesNotMatchRegularExpression('#name="tva" value="\d+" checked#', (string) $this->a->get('/reglages/tva')->getContent());
    }

    public function testLaFeuilleDUneOffreDUnAutreCompteNExistePas(): void
    {
        $b = new Navigateur(Monde::conteneur(), '198.51.100.30');
        $b->connecter('b@exemple.ch');
        $b->get('/');
        self::assertSame(404, $b->get("$this->o/tva")->getStatusCode());
        $b->get('/');
        self::assertSame(404, $b->post("$this->o/tva", ['tva' => '810'])->getStatusCode());
        self::assertNull($this->taux());
    }
}
