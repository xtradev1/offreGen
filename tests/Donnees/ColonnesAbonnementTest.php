<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use PHPUnit\Framework\TestCase;

/**
 * Parcours d'achat (docs/plans/2026-12-06_parcours-achat/PLAN.md, lot 1) : la table des abonnements et les colonnes du
 * compte pour les rappels, l'avis à Xavier et le « Vu » de l'administration. Toutes nullables ou avec une valeur par
 * défaut : l'ancienne version tourne sur la base migrée.
 */
final class ColonnesAbonnementTest extends TestCase
{
    /** @return array<string, array{string, string, string|null}> */
    private static function colonnes(string $table, string $condition = '1'): array
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND $condition"
        );
        self::assertNotFalse($requete);
        $colonnes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $colonnes[(string) $c['COLUMN_NAME']] = [(string) $c['COLUMN_TYPE'], (string) $c['IS_NULLABLE'], $c['COLUMN_DEFAULT'] === null ? null : (string) $c['COLUMN_DEFAULT']];
        }
        ksort($colonnes);
        return $colonnes;
    }

    /** Codes de promotion (registre D-0318) : le code, le prix normal à retrouver, les prélèvements réduits restants. */
    public function testLAbonnementPorteSaReduction(): void
    {
        self::assertSame([
            'code_promo_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'prix_normal_centimes' => ['int(10) unsigned', 'YES', 'NULL'],
            'reduit_restant' => ['smallint(5) unsigned', 'NO', '0'],
        ], self::colonnes('abonnement', "COLUMN_NAME IN ('code_promo_id', 'prix_normal_centimes', 'reduit_restant')"));
        // Comptes Équipe (lot 6, D-0357) : la déduction du passage de Solo à Équipe, pour la facture.
        self::assertSame([
            'deduction_centimes' => ['int(10) unsigned', 'YES', 'NULL'],
            'deduction_jours' => ['smallint(5) unsigned', 'YES', 'NULL'],
        ], self::colonnes('abonnement', "COLUMN_NAME IN ('deduction_centimes', 'deduction_jours')"));
    }

    public function testLaTableDesAbonnementsALesColonnesDuPlan(): void
    {
        self::assertSame([
            'annule_le' => ['datetime', 'YES', 'NULL'],
            'artisan_id' => ['int(10) unsigned', 'NO', null],
            'debut' => ['date', 'NO', null],
            'demande_le' => ['datetime', 'NO', null],
            'echeance' => ['date', 'NO', null],
            'fin' => ['date', 'NO', null],
            'formule' => ['varchar(16)', 'NO', null],
            'id' => ['int(10) unsigned', 'NO', null],
            'marque_par' => ['int(10) unsigned', 'YES', 'NULL'],
            'montant_centimes' => ['int(10) unsigned', 'NO', null],
            'numero' => ['varchar(20)', 'NO', null],
            'paye_le' => ['datetime', 'YES', 'NULL'],
            'reference' => ['varchar(32)', 'YES', 'NULL'],
            'rythme' => ['varchar(8)', 'NO', null],
            'statut' => ['varchar(8)', 'NO', "'attente'"],
        ], self::colonnes('abonnement', "COLUMN_NAME NOT IN ('passage_solo_le', 'moyen', 'nouvelle_le', 'payrexx_abonnement_id', 'payrexx_page_id', 'payrexx_statut', 'refuse_le', 'verifie_le', 'code_promo_id', 'prix_normal_centimes', 'reduit_restant', 'deduction_centimes', 'deduction_jours', 'payrexx_jeton', 'jeton_marque', 'jeton_fin_carte', 'jeton_le', 'parrain_id', 'parrain_nature')"));
        // Les colonnes de Payrexx (docs/plans/2026-11-23_paiement-payrexx, lot 1) : ColonnesPayrexxTest.
        // Celles du parrainage (docs/plans/2026-12-19_parrainage, lot 1) : ColonnesParrainageTest.
    }

    /** Un numéro de facture ne sert qu'une fois ; une facture empêche d'effacer son compte, son marqueur peut partir. */
    public function testLeNumeroEstUniqueEtLaFactureRetientLeCompte(): void
    {
        self::assertSame(1, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'abonnement' AND COLUMN_NAME = 'numero' AND NON_UNIQUE = 0"));
        $regles = BaseDeTest::pdo()->query(
            "SELECT k.COLUMN_NAME, r.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS r
             JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME
             WHERE r.CONSTRAINT_SCHEMA = DATABASE() AND r.TABLE_NAME = 'abonnement' ORDER BY k.COLUMN_NAME"
        );
        self::assertNotFalse($regles);
        self::assertSame([['artisan_id', 'RESTRICT'], ['marque_par', 'SET NULL']], $regles->fetchAll(\PDO::FETCH_NUM));
    }

    public function testLeCompteALesColonnesDesRappelsEtDeLAdministration(): void
    {
        self::assertSame([
            'avis_plafond_le' => ['datetime', 'YES', 'NULL'],
            'plafond_vu_le' => ['datetime', 'YES', 'NULL'],
            'rappel_gratuit_4_le' => ['datetime', 'YES', 'NULL'],
            'rappel_gratuit_5_le' => ['datetime', 'YES', 'NULL'],
            'rappel_gratuit_j2_le' => ['datetime', 'YES', 'NULL'],
            'rappel_gratuit_j7_le' => ['datetime', 'YES', 'NULL'],
            'rappel_offre_vu' => ['tinyint(3) unsigned', 'NO', '0'],
        ], self::colonnes('artisan', "COLUMN_NAME IN ('avis_plafond_le', 'plafond_vu_le', 'rappel_gratuit_4_le', 'rappel_gratuit_5_le', 'rappel_gratuit_j2_le', 'rappel_gratuit_j7_le', 'rappel_offre_vu')"));
    }
}
