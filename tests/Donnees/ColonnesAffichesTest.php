<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use PHPUnit\Framework\TestCase;

/**
 * Suivi des affiches (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 1) : lieux, lots, affiches, remises, parcours et
 * leurs étapes, et le lien d'un essai à son parcours. Additive : `essai_site.parcours_id` est nullable, l'ancienne
 * version tourne sur la base migrée.
 */
final class ColonnesAffichesTest extends TestCase
{
    /** @return array<string, array{string, string}> type et nullabilité, par colonne */
    private static function colonnes(string $table): array
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'"
        );
        self::assertNotFalse($requete);
        $colonnes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $colonnes[(string) $c['COLUMN_NAME']] = [(string) $c['COLUMN_TYPE'], (string) $c['IS_NULLABLE']];
        }
        ksort($colonnes);
        return $colonnes;
    }

    /** @return array<string, string> colonne => table visée et règle de suppression */
    private static function clesEtrangeres(string $table): array
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = '$table' AND k.REFERENCED_TABLE_NAME IS NOT NULL"
        );
        self::assertNotFalse($requete);
        $cles = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $cles[(string) $c['COLUMN_NAME']] = $c['REFERENCED_TABLE_NAME'] . ' ' . $c['DELETE_RULE'];
        }
        ksort($cles);
        return $cles;
    }

    private static function unique(string $table, string $colonnes): bool
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY' GROUP BY INDEX_NAME"
        );
        self::assertNotFalse($requete);
        return in_array($colonnes, $requete->fetchAll(\PDO::FETCH_COLUMN), true);
    }

    public function testLesLieuxLesLotsEtLesAffiches(): void
    {
        self::assertSame(['cree_le' => ['datetime', 'NO'], 'cree_par' => ['int(10) unsigned', 'YES'], 'id' => ['int(10) unsigned', 'NO'],
            'localite' => ['varchar(80)', 'NO'], 'nom' => ['varchar(120)', 'NO']], self::colonnes('affiche_lieu'));
        self::assertSame(['cree_le' => ['datetime', 'NO'], 'cree_par' => ['int(10) unsigned', 'YES'], 'format' => ['char(2)', 'NO'],
            'id' => ['int(10) unsigned', 'NO'], 'nombre' => ['smallint(5) unsigned', 'NO']], self::colonnes('affiche_lot'));
        self::assertSame(['code' => ['char(5)', 'NO'], 'cree_le' => ['datetime', 'NO'], 'id' => ['int(10) unsigned', 'NO'],
            'lot_id' => ['int(10) unsigned', 'NO']], self::colonnes('affiche'));
        self::assertTrue(self::unique('affiche', 'code'), 'deux affiches ne portent jamais le même code');
        self::assertSame(['cree_par' => 'artisan SET NULL'], self::clesEtrangeres('affiche_lieu'));
        self::assertSame(['cree_par' => 'artisan SET NULL'], self::clesEtrangeres('affiche_lot'));
        self::assertSame(['lot_id' => 'affiche_lot CASCADE'], self::clesEtrangeres('affiche'));
    }

    /** Le lieu d'une affiche est sa dernière remise non annulée : l'historique reste, « Annuler » ne l'efface pas. */
    public function testLesRemises(): void
    {
        self::assertSame(['affiche_id' => ['int(10) unsigned', 'NO'], 'annulee_le' => ['datetime', 'YES'], 'id' => ['int(10) unsigned', 'NO'],
            'lieu_id' => ['int(10) unsigned', 'NO'], 'remise_le' => ['datetime', 'NO'], 'remise_par' => ['int(10) unsigned', 'YES']], self::colonnes('affiche_remise'));
        self::assertSame(['affiche_id' => 'affiche CASCADE', 'lieu_id' => 'affiche_lieu CASCADE', 'remise_par' => 'artisan SET NULL'], self::clesEtrangeres('affiche_remise'));
    }

    /**
     * Un parcours garde le lieu du moment du scan (une affiche déplacée ne réécrit pas le passé) ; il part avec le compte
     * qu'il a créé ; seule l'empreinte de son jeton est en base.
     */
    public function testLesParcoursEtLeursEtapes(): void
    {
        self::assertSame(['affiche_id' => ['int(10) unsigned', 'YES'], 'artisan_id' => ['int(10) unsigned', 'YES'], 'commence_le' => ['datetime', 'NO'],
            'courriel' => ['varchar(254)', 'YES'], 'id' => ['int(10) unsigned', 'NO'], 'jeton' => ['char(64)', 'NO'], 'lieu_id' => ['int(10) unsigned', 'YES']],
            self::colonnes('parcours'));
        self::assertTrue(self::unique('parcours', 'jeton'));
        self::assertSame(['affiche_id' => 'affiche SET NULL', 'artisan_id' => 'artisan CASCADE', 'lieu_id' => 'affiche_lieu SET NULL'], self::clesEtrangeres('parcours'));
        self::assertSame(['detail' => ['varchar(40)', 'YES'], 'etape' => ['varchar(16)', 'NO'], 'id' => ['int(10) unsigned', 'NO'],
            'le' => ['datetime', 'NO'], 'parcours_id' => ['int(10) unsigned', 'NO']], self::colonnes('parcours_etape'));
        self::assertTrue(self::unique('parcours_etape', 'parcours_id,etape'), 'la première fois compte');
        self::assertSame(['parcours_id' => 'parcours CASCADE'], self::clesEtrangeres('parcours_etape'));
    }

    public function testUnEssaiConnaitSonParcoursSansObligation(): void
    {
        self::assertSame(['int(10) unsigned', 'YES'], self::colonnes('essai_site')['parcours_id']);
        self::assertSame('parcours SET NULL', self::clesEtrangeres('essai_site')['parcours_id']);
    }
}
