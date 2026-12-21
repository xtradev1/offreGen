<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use PHPUnit\Framework\TestCase;

/**
 * Le code de parrainage (docs/plans/2026-12-19_parrainage/PLAN.md, lot 1) : les colonnes du compte, de l'abonnement et
 * de la facture d'un prélèvement, et la table des parrainages. Toutes nullables ou avec une valeur par défaut :
 * l'ancienne version tourne sur la base migrée.
 */
final class ColonnesParrainageTest extends TestCase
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

    public function testLeComptePorteSonCodeSonArretEtLeCodeRecu(): void
    {
        self::assertSame([
            'code_parrainage' => ['char(6)', 'YES', 'NULL'],
            'code_parrainage_arrete_le' => ['datetime', 'YES', 'NULL'],
            'code_recu' => ['char(6)', 'YES', 'NULL'],
        ], self::colonnes('artisan', "COLUMN_NAME IN ('code_parrainage', 'code_parrainage_arrete_le', 'code_recu')"));
    }

    /** Deux comptes ne portent jamais le même code. */
    public function testLeCodeDUnCompteEstUnique(): void
    {
        self::assertSame(1, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artisan' AND COLUMN_NAME = 'code_parrainage' AND NON_UNIQUE = 0"));
    }

    public function testLAbonnementPorteSonParrainEtSaNature(): void
    {
        self::assertSame([
            'parrain_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'parrain_nature' => ['varchar(10)', 'YES', 'NULL'],
        ], self::colonnes('abonnement', "COLUMN_NAME IN ('parrain_id', 'parrain_nature')"));
    }

    public function testLaFactureDUnPrelevementPorteLeRabaisDuParrainage(): void
    {
        self::assertSame([
            'parrainage' => ['varchar(10)', 'YES', 'NULL'],
            'parrainage_mois' => ['tinyint(3) unsigned', 'YES', 'NULL'],
        ], self::colonnes('paiement_abonnement', "COLUMN_NAME IN ('parrainage', 'parrainage_mois')"));
    }

    public function testLaTableDesParrainages(): void
    {
        self::assertSame([
            'abonnement_id' => ['int(10) unsigned', 'NO', null],
            'code' => ['char(6)', 'YES', 'NULL'],
            'confirme_le' => ['datetime', 'YES', 'NULL'],
            'filleul_id' => ['int(10) unsigned', 'NO', null],
            'id' => ['int(10) unsigned', 'NO', null],
            'nature' => ['varchar(10)', 'NO', null],
            'parrain_id' => ['int(10) unsigned', 'NO', null],
            'paye_le' => ['datetime', 'NO', null],
            'pose_abonnement_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'pris_centimes' => ['int(10) unsigned', 'YES', 'NULL'],
            'pris_le' => ['datetime', 'YES', 'NULL'],
            'regarder' => ['tinyint(1)', 'NO', '0'],
        ], self::colonnes('parrainage'));
    }

    /** Le frein de la saisie (lot 11) : les codes refusés, par compte et par empreinte de l'adresse IP. */
    public function testLaTableDesCodesRefuses(): void
    {
        self::assertSame([
            'artisan_id' => ['int(10) unsigned', 'NO', null],
            'id' => ['int(10) unsigned', 'NO', null],
            'ip' => ['char(64)', 'NO', null],
            'quand' => ['datetime', 'NO', null],
        ], self::colonnes('parrainage_essai'));
    }

    /** Un seul parrain par compte, pour toujours (SPEC P2). */
    public function testUnFilleulNAQuUnParrain(): void
    {
        self::assertSame(1, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'parrainage' AND COLUMN_NAME = 'filleul_id' AND NON_UNIQUE = 0"));
    }
}
