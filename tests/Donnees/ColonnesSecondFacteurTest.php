<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use PHPUnit\Framework\TestCase;

/**
 * Second facteur des comptes d'équipe (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 1) : colonnes du compte, codes
 * de secours, appareils retenus, interrupteur général posé coupé.
 */
final class ColonnesSecondFacteurTest extends TestCase
{
    public function testLesColonnesDuCompteExistentAvecLeursDefauts(): void
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artisan' AND COLUMN_NAME LIKE 'second\\_facteur\\_%'"
        );
        self::assertNotFalse($requete);
        $colonnes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $colonnes[$c['COLUMN_NAME']] = [$c['COLUMN_TYPE'], $c['IS_NULLABLE'], $c['COLUMN_DEFAULT']];
        }
        ksort($colonnes);
        // Un compte d'avant la migration n'a ni clé ni dispense : il installera à sa connexion suivante, interrupteur allumé.
        self::assertSame([
            'second_facteur_cle' => ['varbinary(255)', 'YES', 'NULL'],
            'second_facteur_dispense' => ['tinyint(1)', 'NO', '0'],
            'second_facteur_le' => ['datetime', 'YES', 'NULL'],
            'second_facteur_pas' => ['bigint(20) unsigned', 'YES', 'NULL'],
        ], $colonnes);
    }

    public function testLesTablesDuSecondFacteurExistent(): void
    {
        foreach (['code_secours', 'appareil_retenu', 'interrupteur', 'second_facteur_echec'] as $table) {
            self::assertSame(1, BaseDeTest::compter('information_schema.TABLES', "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'"), $table);
        }
    }

    public function testCodesEtAppareilsPartentAvecLeCompte(): void
    {
        $regles = BaseDeTest::pdo()->query(
            "SELECT TABLE_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ('code_secours', 'appareil_retenu') ORDER BY TABLE_NAME"
        );
        self::assertNotFalse($regles);
        self::assertSame([['appareil_retenu', 'CASCADE'], ['code_secours', 'CASCADE']], $regles->fetchAll(\PDO::FETCH_NUM));
    }

    /** La migration le pose coupé ; vider() le remet coupé après un test qui l'allume. */
    public function testLaBaseDeTestRemetLInterrupteurCoupe(): void
    {
        BaseDeTest::pdo()->exec("UPDATE interrupteur SET allume = 1 WHERE nom = 'second_facteur'");
        BaseDeTest::vider();
        $ligne = BaseDeTest::ligne("SELECT allume, change_le FROM interrupteur WHERE nom = 'second_facteur'");
        self::assertSame([0, null], [(int) $ligne['allume'], $ligne['change_le']]);
    }
}
