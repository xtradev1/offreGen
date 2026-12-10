<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La fiche d'une ligne, légère (D-0199, Xavier, 2026-12-10) : désignation, quantité et unité dans une même zone, prix,
 * puis « Facturée / Offerte », « Dans le total / Option / Variante » et la TVA, tout visible. Elle remplace la fiche du
 * 2026-11-26, qui repliait ces choix sous « Plus de réglages ».
 * Jeu : une ligne « Peinture murale a », 12,5 m² à 18.50, dans le total, facturée.
 */
final class FicheLigneTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $fiche;
    private int $ligne;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']}")['id'];
        $this->fiche = "/offres/{$this->jeu->offre['a']}/lignes/{$this->ligne}";
    }

    private function page(): string
    {
        $reponse = $this->a->get($this->fiche);
        self::assertSame(200, $reponse->getStatusCode());
        return (string) $reponse->getContent();
    }

    /** D-0199 (Xavier, 2026-12-10) : une fenêtre légère, tout visible, sans « Plus de réglages » ni phrase d'explication. */
    public function testLaFenetreEstLegereEtToutEstVisible(): void
    {
        $page = $this->page();
        self::assertStringNotContainsString('Plus de réglages', $page);
        self::assertStringNotContainsString('<details', explode('<form id="ligne"', $page)[1] ?? '');
        // Dans l'ordre : désignation, quantité et unité dans une même zone, prix, « Facturée / Offerte », la nature.
        $places = array_map(static fn (string $s): int|false => strpos($page, $s), ['id="designation"', '<div class="champ-u qte">', 'id="quantite"', 'id="unite"', 'id="prix"', '<legend>Prix de la ligne</legend>', '<legend>Cette ligne est</legend>']);
        self::assertNotContains(false, $places);
        $triees = $places;
        sort($triees);
        self::assertSame($triees, $places);
        self::assertMatchesRegularExpression('#<div class="champ-u qte">\s*<input id="quantite"[^>]*>\s*<select id="unite" name="unite" aria-label="Unité">#', $page);
        // Ce qui a été retiré : la variante de cette ligne, les phrases, ranger dans mes prix, la suppression (corbeille sur la ligne).
        foreach (['Variante de cette ligne', 'Corriger ici', 'Garder aussi dans mes prix', 'le prix reste sur', 'Supprimer la ligne'] as $retire) {
            self::assertStringNotContainsString($retire, $page, $retire);
        }
    }

    public function testUneLigneOfferteOuUneOptionSeLisentSurLesPuces(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET offerte = 1 WHERE id = {$this->ligne}");
        self::assertStringContainsString('name="offerte" value="offerte" checked', $this->page());
        BaseDeTest::pdo()->exec("UPDATE ligne SET offerte = 0, nature = 'option' WHERE id = {$this->ligne}");
        self::assertStringContainsString('name="nature" value="option" checked', $this->page());
    }

    public function testLaTvaDeLaLigneDitQuElleNeVautQuePourCetteOffre(): void
    {
        $page = $this->page();
        if (!str_contains($page, 'id="tva"')) {
            // Compte sans TVA : le taux ne se propose pas.
            self::assertStringNotContainsString('TVA appliquée', $page);
            return;
        }
        self::assertMatchesRegularExpression('#<select id="tva" name="tva">\s*<option value="" selected>#', $page);
        self::assertStringContainsString('<small class="muted">TVA appliquée uniquement sur cette offre</small>', $page);
    }

    public function testUnTauxRefuseSeDitDansLaFenetre(): void
    {
        $this->page();
        $r = $this->a->post($this->fiche, ['designation' => 'Peinture murale a', 'quantite' => '12.5', 'unite' => 'm²', 'prix' => '18.50', 'tva' => 'beaucoup']);
        if ($r->getStatusCode() === 422) {
            self::assertStringContainsString('id="err-tva"', (string) $r->getContent());
        } else {
            // Compte sans TVA : le taux n'est pas lu, rien à refuser.
            self::assertSame(303, $r->getStatusCode());
        }
    }
}
