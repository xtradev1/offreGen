<?php

declare(strict_types=1);

namespace OffreGen\Tests\Offre;

use OffreGen\Offre\Contenu;
use PHPUnit\Framework\TestCase;

/**
 * Le contenu d'une offre et son empreinte (docs/plans/2026-12-05_audit-ux, lot A) : ce qui dit si une offre sortie a
 * changé depuis. Xavier, 2026-12-05 : un prix changé puis remis ne doit pas laisser l'offre « à renvoyer ».
 */
final class ContenuTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function offre(): array
    {
        return ['titre' => 'Salon', 'client_id' => 4, 'client_nom' => 'Madame Chapuis', 'client_adresse' => 'Rue du Lac 3, 2800 Delémont',
            'representant_id' => null, 'representant_nom' => null, 'representant_adresse' => null, 'offre_adressee' => 'representant', 'factures_adressees' => 'pa',
            'chantier_adresse' => null, 'rabais' => null, 'conditions' => null, 'texte_avant' => null, 'texte_apres' => ''];
    }

    /** @return list<array<string, mixed>> */
    private static function lignes(): array
    {
        return [
            ['id' => 1, 'rang' => 1, 'designation' => 'Nettoyage final', 'quantite_milliemes' => 2000, 'unite' => 'h', 'prix_centimes' => 6000, 'offerte' => 0,
             'piece' => null, 'nature' => 'normale', 'remplace_id' => null, 'retenue' => 1, 'tva_pour_dix_mille' => null, 'tva_ligne' => null, 'produit_id' => 9, 'categorie' => 'Général'],
            ['id' => 2, 'rang' => 2, 'designation' => 'Peinture des murs', 'quantite_milliemes' => 30000, 'unite' => 'm²', 'prix_centimes' => 2800, 'offerte' => 0,
             'piece' => 'Salon', 'nature' => 'normale', 'remplace_id' => null, 'retenue' => 1, 'tva_pour_dix_mille' => null, 'tva_ligne' => null, 'produit_id' => 12, 'categorie' => 'Peinture'],
        ];
    }

    public function testLeMemeContenuDonneLaMemeEmpreinte(): void
    {
        $a = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        $b = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        self::assertSame($a, $b);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $a);
    }

    public function testUnPrixChangePuisRemisRetrouveLEmpreinte(): void
    {
        $depart = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        $lignes = self::lignes();
        $lignes[1]['prix_centimes'] = 3000;
        self::assertNotSame($depart, Contenu::empreinte(Contenu::de(self::offre(), $lignes, 810, true)));
        $lignes[1]['prix_centimes'] = 2800;
        self::assertSame($depart, Contenu::empreinte(Contenu::de(self::offre(), $lignes, 810, true)));
    }

    /** @return iterable<string, array{array<string, mixed>, array<int, array<string, mixed>>, int, bool}> */
    public static function changements(): iterable
    {
        $o = self::offre();
        $l = self::lignes();
        yield 'la quantité' => [$o, [1 => ['quantite_milliemes' => 3000]], 810, true];
        yield 'la désignation' => [$o, [0 => ['designation' => 'Nettoyage']], 810, true];
        yield 'une ligne offerte' => [$o, [0 => ['offerte' => 1]], 810, true];
        yield 'une pièce' => [$o, [0 => ['piece' => 'Cuisine']], 810, true];
        yield 'le titre' => [['titre' => 'Salon et couloir'] + $o, [], 810, true];
        yield 'un autre client du carnet' => [['client_id' => 5, 'client_nom' => 'Monsieur Chapuis'] + $o, [], 810, true];
        yield 'le nom d\'un client seulement dicté' => [['client_id' => null, 'client_nom' => 'Monsieur Chapuis'] + $o, [], 810, true];
        yield 'un rabais' => [['rabais' => '[{"libelle":"Rabais","pour_dix_mille":500,"centimes":null}]'] + $o, [], 810, true];
        yield 'un texte' => [['texte_avant' => 'Suite à notre visite.'] + $o, [], 810, true];
        yield 'la TVA' => [$o, [], 0, true];
        yield 'l\'arrondi' => [$o, [], 810, false];
    }

    /**
     * @param array<string, mixed> $offre
     * @param array<int, array<string, mixed>> $retouches par place de ligne, les champs changés
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('changements')]
    public function testCeQueLeClientLitChangeLEmpreinte(array $offre, array $retouches, int $tva, bool $arrondi): void
    {
        $depart = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        $lignes = self::lignes();
        foreach ($retouches as $place => $champs) {
            $lignes[$place] = $champs + $lignes[$place];
        }
        self::assertNotSame($depart, Contenu::empreinte(Contenu::de($offre, $lignes, $tva, $arrondi)));
    }

    public function testUneLigneRetireeChangeLEmpreinte(): void
    {
        $depart = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        self::assertNotSame($depart, Contenu::empreinte(Contenu::de(self::offre(), [self::lignes()[0]], 810, true)));
    }

    public function testCeQuiNEstPasLuParLeClientNeChangeRien(): void
    {
        $depart = Contenu::empreinte(Contenu::de(self::offre(), self::lignes(), 810, true));
        $lignes = self::lignes();
        // Le catalogue range le produit ailleurs, la ligne change de place en base, la fiche du client change de numéro.
        $lignes[0]['categorie'] = 'Finitions';
        $lignes[0]['produit_id'] = 77;
        // La fiche du client est corrigée dans le carnet : la même fiche, une autre adresse (revue du 05.12, J5).
        $offre = ['client_adresse' => 'Rue du Lac 5, 2800 Delémont', 'factures_adressees' => 'client', 'texte_apres' => null, 'conditions' => '[]'] + self::offre();
        self::assertSame($depart, Contenu::empreinte(Contenu::de($offre, $lignes, 810, true)));
    }

    public function testLEmpreinteNeTientPasAuxIdentifiantsDesLignes(): void
    {
        $lignes = self::lignes();
        $lignes[1] = ['nature' => 'variante', 'remplace_id' => 1] + $lignes[1];
        $depart = Contenu::empreinte(Contenu::de(self::offre(), $lignes, 810, true));
        // Les mêmes lignes recréées (une ancienne version reprise) : d'autres identifiants, la variante suit sa ligne.
        $recreees = [['id' => 41] + $lignes[0], ['id' => 42, 'remplace_id' => 41] + $lignes[1]];
        self::assertSame($depart, Contenu::empreinte(Contenu::de(self::offre(), $recreees, 810, true)));
        self::assertSame(0, Contenu::de(self::offre(), $recreees, 810, true)['lignes'][1]['remplace']);
    }

    public function testLaRepriseGardeLeProduitEtLeRang(): void
    {
        $contenu = Contenu::de(self::offre(), self::lignes(), 810, true);
        self::assertSame(['id' => 2, 'rang' => 2, 'produit_id' => 12, 'tva_ligne' => null, 'categorie' => 'Peinture'], $contenu['lignes'][1]['_']);
        self::assertSame(4, $contenu['_']['client_id']);
    }
}
