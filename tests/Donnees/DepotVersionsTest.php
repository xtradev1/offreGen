<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/**
 * Les versions gardées d'une offre (docs/plans/2026-12-05_audit-ux, lot A) : un PDF sorti ne se réécrit jamais, deux
 * sorties du même contenu n'en font qu'une, et l'artisan A ne lit rien de B.
 */
final class DepotVersionsTest extends TestCase
{
    private Jeu $jeu;
    private DepotVersions $a;
    private \DateTimeImmutable $quand;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new DepotVersions($this->jeu->base, new Portee($this->jeu->a));
        $this->quand = new \DateTimeImmutable('2026-12-05 13:00:00', new \DateTimeZone('UTC'));
    }

    public function testUneVersionGardeSonPdfSonContenuEtFigeLOffre(): void
    {
        $offre = $this->jeu->offre['a'];
        $rang = $this->a->ajouter($offre, DepotVersions::TELECHARGEMENT, 'aaaaaaaaaaaaaaaa', ['titre' => 'Salon'], 106000, 810, true, '%PDF-un', $this->quand);
        self::assertSame(1, $rang);
        self::assertSame('%PDF-un', $this->a->pdf($offre, 1));
        $v = $this->a->derniere($offre);
        self::assertNotNull($v);
        self::assertSame(['titre' => 'Salon'], $v['contenu']);
        self::assertSame(106000, $v['total_ttc']);
        self::assertSame(7, $v['octets']);
        self::assertNull($v['envoyee_le']);
        $o = (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->parId($offre);
        self::assertNotNull($o);
        self::assertSame('aaaaaaaaaaaaaaaa', $o['version_empreinte']);
        self::assertSame(810, $o['tva_figee']);
        self::assertSame(1, $o['arrondi_fige']);
    }

    public function testDeuxSortiesDuMemeContenuNEnFontQuUne(): void
    {
        $offre = $this->jeu->offre['a'];
        self::assertSame(1, $this->a->ajouter($offre, DepotVersions::PARTAGE, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-un', $this->quand));
        self::assertNull($this->a->ajouter($offre, DepotVersions::PARTAGE, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-autre', $this->quand));
        self::assertCount(1, $this->a->deOffre($offre));
        self::assertSame('%PDF-un', $this->a->pdf($offre, 1));
    }

    public function testUnContenuChangeFaitUneVersionDePlusEtLAncienPdfReste(): void
    {
        $offre = $this->jeu->offre['a'];
        $this->a->ajouter($offre, DepotVersions::PARTAGE, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-un', $this->quand);
        self::assertSame(2, $this->a->ajouter($offre, DepotVersions::PARTAGE, 'bbbbbbbbbbbbbbbb', [], 200, 0, true, '%PDF-deux', $this->quand->modify('+1 hour')));
        self::assertSame([2, 1], array_column($this->a->deOffre($offre), 'rang'));
        self::assertSame('%PDF-un', $this->a->pdf($offre, 1));
        self::assertSame('%PDF-deux', $this->a->pdf($offre, 2));
        // Revenir au premier contenu fait une troisième version : la deuxième est sortie entre-temps.
        self::assertSame(3, $this->a->ajouter($offre, DepotVersions::PARTAGE, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-trois', $this->quand->modify('+2 hours')));
    }

    public function testLEnvoiVautPourLaDerniereVersionEtSeRetire(): void
    {
        $offre = $this->jeu->offre['a'];
        $this->a->ajouter($offre, DepotVersions::TELECHARGEMENT, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-un', $this->quand);
        $this->a->ajouter($offre, DepotVersions::TELECHARGEMENT, 'bbbbbbbbbbbbbbbb', [], 200, 0, true, '%PDF-deux', $this->quand);
        self::assertNull($this->a->derniereEnvoyee($offre));
        $this->a->noterEnvoi($offre, $this->quand->modify('+1 day'));
        $envoyee = $this->a->derniereEnvoyee($offre);
        self::assertNotNull($envoyee);
        self::assertSame(2, $envoyee['rang']);
        self::assertSame('2026-12-06 13:00:00', $envoyee['envoyee_le']);
        $premiere = $this->a->parRang($offre, 1);
        self::assertNotNull($premiere);
        self::assertNull($premiere['envoyee_le']);
        // « Pas envoyée » : la version envoyée retrouve ce qu'elle était avant, ici jamais envoyée.
        $this->a->remettreEnvoi($offre, 2, null);
        self::assertNull($this->a->derniereEnvoyee($offre));
        // Un renvoi du même contenu retiré : la version garde son premier envoi.
        $this->a->noterEnvoi($offre, $this->quand->modify('+3 days'));
        $this->a->remettreEnvoi($offre, 2, '2026-12-06 13:00:00');
        $envoyee = $this->a->derniereEnvoyee($offre);
        self::assertNotNull($envoyee);
        self::assertSame('2026-12-06 13:00:00', $envoyee['envoyee_le']);
        self::assertSame('bbbbbbbbbbbbbbbb', BaseDeTest::ligne("SELECT envoyee_empreinte FROM offre WHERE id = $offre")['envoyee_empreinte']);
        self::assertCount(2, $this->a->deOffre($offre));
        self::assertSame('%PDF-deux', $this->a->dernierPdf($offre));
    }

    public function testLesVersionsDeBNExistentPasPourA(): void
    {
        $b = new DepotVersions($this->jeu->base, new Portee($this->jeu->b));
        self::assertSame(1, $b->ajouter($this->jeu->offre['b'], DepotVersions::PARTAGE, 'cccccccccccccccc', [], 100, 0, true, '%PDF-b', $this->quand));
        self::assertNull($this->a->ajouter($this->jeu->offre['b'], DepotVersions::PARTAGE, 'dddddddddddddddd', [], 100, 0, true, '%PDF-intrus', $this->quand));
        self::assertSame([], $this->a->deOffre($this->jeu->offre['b']));
        self::assertNull($this->a->parRang($this->jeu->offre['b'], 1));
        self::assertNull($this->a->derniere($this->jeu->offre['b']));
        self::assertNull($this->a->pdf($this->jeu->offre['b'], 1));
        self::assertNull($this->a->dernierPdf($this->jeu->offre['b']));
        $this->a->remettreEnvoi($this->jeu->offre['b'], 1, '2026-12-06 13:00:00');
        self::assertNull($b->derniereEnvoyee($this->jeu->offre['b']));
        $this->a->noterEnvoi($this->jeu->offre['b'], $this->quand);
        self::assertNull($b->derniereEnvoyee($this->jeu->offre['b']));
    }

    public function testUneOffreEffaceeEmporteSesVersionsEtLeursPdf(): void
    {
        $offre = $this->jeu->offre['a'];
        $this->a->ajouter($offre, DepotVersions::PARTAGE, 'aaaaaaaaaaaaaaaa', [], 100, 0, true, '%PDF-un', $this->quand);
        (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->toutEffacer();
        self::assertSame(0, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version')['n']);
        self::assertSame(0, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version_pdf')['n']);
    }
}
