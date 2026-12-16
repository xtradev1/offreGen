<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Une ligne hors TVA dans l'offre d'une entreprise assujettie (question de Xavier du 2026-12-01 : « un article qui était
 * hors TVA, ou à un autre statut TVA, si ça fonctionne toujours »). TvaTest couvrait 2,6 et 3,8 %, pas 0 % de bout en bout.
 * Jeu : « Peinture murale a », 231.25 au taux de l'entreprise (8,1 %), plus une ligne « Débours » de 100.00 passée à 0 %.
 * Libellés (lot 15, R26 ; Z-1 A de Xavier, 2026-12-01) : « hors TVA » sur la ligne du document, aucune ligne « TVA 0 % »
 * dans les totaux, ni à l'écran de l'offre, ni sur le document.
 */
final class TvaHorsTvaTest extends TestCase
{
    public function testUneLigneHorsTvaNePorteAucuneTvaEtLeTotalLeSuit(): void
    {
        $jeu = new Jeu();
        $a = new Navigateur(Monde::conteneur());
        $a->connecter('a@exemple.ch');
        $o = '/offres/' . $jeu->offre['a'];
        $pdo = BaseDeTest::pdo();
        $r = $pdo->prepare('INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, tva_pour_dix_mille) VALUES (?, ?, 9, ?, 1000, ?, 10000, NULL)');
        $r->execute([$jeu->a, $jeu->offre['a'], 'Débours', 'forfait']);
        $id = (int) $pdo->lastInsertId();

        $a->get("$o/lignes/$id");
        self::assertSame(303, $a->post("$o/lignes/$id", ['designation' => 'Débours', 'quantite' => '1', 'unite' => 'forfait', 'prix' => '100', 'tva' => '0'])->getStatusCode());
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT tva_pour_dix_mille FROM ligne WHERE id = $id")['tva_pour_dix_mille']);

        // 231.25 à 8,1 % : 18.73 ; 100.00 sans TVA : 0.00 ; 349.98 arrondi aux 5 centimes : 350.00.
        $offre = (string) $a->get($o)->getContent();
        self::assertMatchesRegularExpression('#TVA 8,1\x{00A0}% sur CHF\x{00A0}231\.25</span><span class="num">CHF\x{00A0}18\.73#u', $offre);
        self::assertDoesNotMatchRegularExpression('#TVA 0\x{00A0}%#u', $offre);
        $document = (string) $a->get("$o/document")->getContent();
        self::assertMatchesRegularExpression('#Débours<span class="doc-tva"> · hors TVA</span>#u', $document);
        self::assertDoesNotMatchRegularExpression('#TVA 0\x{00A0}%#u', $document);
        self::assertMatchesRegularExpression('#TVA 8,1\x{00A0}% sur 231\.25#u', $document);
        self::assertMatchesRegularExpression('#Total TTC.{0,80}CHF\x{00A0}350\.00#su', $document);
    }
}
