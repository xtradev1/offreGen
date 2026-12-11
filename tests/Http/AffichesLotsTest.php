<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * « Préparer des affiches » (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 2 ; écran validé, D-0265) : combien, A4
 * ou A3, puis un lot de codes neufs. Les droits par rôle de toutes les pages d'administration : DroitsEquipeTest.
 */
final class AffichesLotsTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    /** @return list<string> */
    private static function colonne(string $sql): array
    {
        $requete = BaseDeTest::pdo()->query($sql);
        self::assertNotFalse($requete);
        return array_values(array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN)));
    }

    private function administrateur(): Navigateur
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = NULL WHERE id = {$this->jeu->a}");
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        return $n;
    }

    public function testVingtAffichesA4DonnentVingtCodesNeufs(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/affiches/lots');
        $reponse = $n->post('/admin/affiches/lots', ['nombre' => '20', 'format' => 'A4']);
        self::assertSame(303, $reponse->getStatusCode());
        $lot = (int) self::colonne('SELECT MAX(id) FROM affiche_lot')[0];
        self::assertSame('/admin/affiches/lots/' . $lot, $reponse->headers->get('Location'));
        self::assertSame(['format' => 'A4', 'nombre' => '20', 'cree_par' => (string) $this->jeu->a],
            array_map('strval', BaseDeTest::ligne("SELECT format, nombre, cree_par FROM affiche_lot WHERE id = $lot")));
        $codes = self::colonne("SELECT code FROM affiche WHERE lot_id = $lot");
        self::assertCount(20, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}$/', $code);
        }
        $page = (string) $n->get('/admin/affiches/lots/' . $lot)->getContent();
        self::assertStringContainsString('20 affiches prêtes', $page);
        self::assertStringContainsString('/admin/affiches/lots/' . $lot . '/affiches.pdf', $page);
    }

    public function testUnSecondLotNeReprendAucunCodeDuPremier(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/affiches/lots');
        $n->post('/admin/affiches/lots', ['nombre' => '200', 'format' => 'A3']);
        $n->get('/admin/affiches/lots');
        $n->post('/admin/affiches/lots', ['nombre' => '200', 'format' => 'A4']);
        self::assertSame(400, BaseDeTest::compter('affiche'));
        self::assertSame('400', self::colonne('SELECT COUNT(DISTINCT code) FROM affiche')[0]);
    }

    public function testUnNombreOuUnFormatHorsDesChoixEstRefuse(): void
    {
        $n = $this->administrateur();
        foreach ([['0', 'A4'], ['201', 'A4'], ['vingt', 'A4'], ['20', 'A5'], ['20', '']] as [$nombre, $format]) {
            $n->get('/admin/affiches/lots');
            $reponse = $n->post('/admin/affiches/lots', ['nombre' => $nombre, 'format' => $format]);
            self::assertSame(422, $reponse->getStatusCode(), "$nombre $format");
        }
        self::assertSame(0, BaseDeTest::compter('affiche_lot'));
    }

    public function testLesLotsDejaPreparesSeRetrouvent(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/affiches/lots');
        $n->post('/admin/affiches/lots', ['nombre' => '4', 'format' => 'A4']);
        $page = (string) $n->get('/admin/affiches/lots')->getContent();
        self::assertStringContainsString('Lots déjà préparés', $page);
        foreach (self::colonne('SELECT code FROM affiche') as $code) {
            self::assertStringContainsString($code, $page);
        }
        self::assertSame(404, $n->get('/admin/affiches/lots/999999')->getStatusCode());
    }

    public function testLePdfDuLotSeTelechargeUnePageParAffiche(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/affiches/lots');
        $n->post('/admin/affiches/lots', ['nombre' => '3', 'format' => 'A3']);
        $lot = (int) self::colonne('SELECT MAX(id) FROM affiche_lot')[0];
        $reponse = $n->get('/admin/affiches/lots/' . $lot . '/affiches.pdf');
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        self::assertMatchesRegularExpression('/^attachment; filename="affiches-dicta-\d{4}-\d{2}-\d{2}-A3\.pdf"$/', (string) $reponse->headers->get('Content-Disposition'));
        $pdf = (string) $reponse->getContent();
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(3, preg_match_all('#/Type /Page\b(?!s)#', $pdf));
        self::assertSame(404, $n->get('/admin/affiches/lots/999999/affiches.pdf')->getStatusCode());
    }
}
