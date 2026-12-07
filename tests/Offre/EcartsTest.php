<?php

declare(strict_types=1);

namespace OffreGen\Tests\Offre;

use OffreGen\Offre\Contenu;
use OffreGen\Offre\Ecarts;
use PHPUnit\Framework\TestCase;

/**
 * « Ce qui a changé » entre deux versions d'une offre (docs/plans/2026-12-05_audit-ux/SPEC.md, point 20). Xavier,
 * 2026-12-05 : « une version avec regroupement par produit ».
 */
final class EcartsTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function offre(): array
    {
        return ['titre' => 'Salon', 'client_id' => 4, 'client_nom' => 'Madame Chapuis', 'client_adresse' => "Rue du Lac 3\n2800 Delémont",
            'rabais' => null, 'conditions' => null, 'texte_avant' => null, 'texte_apres' => null];
    }

    /** @return list<array<string, mixed>> */
    private static function lignes(): array
    {
        $ligne = ['offerte' => 0, 'piece' => null, 'nature' => 'ligne', 'remplace_id' => null, 'retenue' => 0, 'tva_pour_dix_mille' => null];
        return [
            ['id' => 1, 'rang' => 1, 'designation' => 'Nettoyage final', 'quantite_milliemes' => 2000, 'unite' => 'h', 'prix_centimes' => 6000] + $ligne,
            ['id' => 2, 'rang' => 2, 'designation' => 'Peinture des murs', 'quantite_milliemes' => 30000, 'unite' => 'm²', 'prix_centimes' => 2800] + $ligne,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     * @param array<string, mixed> $offre
     * @return array<string, mixed>
     */
    private static function contenu(array $lignes, array $offre = [], int $tva = 0): array
    {
        return Contenu::de($offre + self::offre(), $lignes, $tva, true);
    }

    public function testDeuxContenusEgauxNOntAucunEcart(): void
    {
        self::assertSame([], Ecarts::entre(self::contenu(self::lignes()), self::contenu(self::lignes())));
    }

    public function testLesChangementsDUnProduitSontSousSonNom(): void
    {
        $lignes = self::lignes();
        $lignes[1] = ['quantite_milliemes' => 3000, 'prix_centimes' => 3200] + $lignes[1];
        $lignes[0] = ['quantite_milliemes' => 3000] + $lignes[0];
        $ecarts = Ecarts::entre(self::contenu(self::lignes()), self::contenu($lignes));
        self::assertSame([
            ['nom' => 'Nettoyage final', 'changements' => [['quoi' => 'Quantité', 'avant' => "2\u{00A0}h", 'apres' => "3\u{00A0}h"]]],
            ['nom' => 'Peinture des murs', 'changements' => [
                ['quoi' => 'Quantité', 'avant' => "30\u{00A0}m²", 'apres' => "3\u{00A0}m²"],
                ['quoi' => 'Prix', 'avant' => '28.00', 'apres' => '32.00'],
            ]],
        ], $ecarts);
    }

    public function testUneLigneAjouteeEtUneLigneRetiree(): void
    {
        $lignes = [self::lignes()[0], ['id' => 3, 'rang' => 3, 'designation' => 'Protection du sol', 'quantite_milliemes' => 20000, 'unite' => 'm²', 'prix_centimes' => 500] + self::lignes()[0]];
        $ecarts = Ecarts::entre(self::contenu(self::lignes()), self::contenu($lignes));
        self::assertSame([
            ['nom' => 'Protection du sol', 'changements' => [['quoi' => 'Ajoutée', 'avant' => '', 'apres' => "20\u{00A0}m² à 5.00"]]],
            ['nom' => 'Peinture des murs', 'changements' => [['quoi' => 'Retirée', 'avant' => "30\u{00A0}m² à 28.00", 'apres' => '']]],
        ], $ecarts);
    }

    public function testUneLigneRecreeeSeRetrouveParSonNom(): void
    {
        // Une ancienne version reprise : les mêmes lignes, d'autres identifiants, un prix changé depuis.
        $recreees = [['id' => 41] + self::lignes()[0], ['id' => 42, 'prix_centimes' => 3000] + self::lignes()[1]];
        self::assertSame([['nom' => 'Peinture des murs', 'changements' => [['quoi' => 'Prix', 'avant' => '28.00', 'apres' => '30.00']]]],
            Ecarts::entre(self::contenu(self::lignes()), self::contenu($recreees)));
    }

    public function testCeQuiTientALOffreEntiereVientALaFin(): void
    {
        $apres = self::contenu(self::lignes(), ['titre' => 'Salon et couloir', 'client_nom' => 'Monsieur Chapuis',
            'rabais' => '[{"libelle":"Rabais","pour_dix_mille":500,"centimes":null}]', 'texte_apres' => 'Travaux dès janvier.'], 810);
        $ecarts = Ecarts::entre(self::contenu(self::lignes()), $apres);
        self::assertCount(1, $ecarts);
        self::assertSame('L\'offre', $ecarts[0]['nom']);
        self::assertSame([
            ['quoi' => 'Objet', 'avant' => 'Salon', 'apres' => 'Salon et couloir'],
            ['quoi' => 'Client', 'avant' => 'Madame Chapuis, Rue du Lac 3, 2800 Delémont', 'apres' => 'Monsieur Chapuis, Rue du Lac 3, 2800 Delémont'],
            ['quoi' => 'TVA', 'avant' => 'sans TVA', 'apres' => \OffreGen\Http\Formats::taux(810)],
            ['quoi' => 'Rabais', 'avant' => '', 'apres' => 'modifié'],
            ['quoi' => 'Texte après les lignes', 'avant' => '', 'apres' => 'modifié'],
        ], $ecarts[0]['changements']);
    }
}
