<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le second facteur des comptes d'équipe (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 1) : la clé TOTP chiffrée
 * de chaque compte, le dernier pas accepté (rejeu), la dispense ; les codes de secours ; les appareils retenus 60 jours ;
 * l'interrupteur général, posé coupé (décision fragile 3 du plan) : il s'allume par bin/second-facteur une fois les
 * comptes de recette dispensés. appareil_retenu.appareil : un libellé lisible tiré du navigateur (« iPhone, Safari »),
 * montré dans la rubrique « Sécurité » (écran e5 de la maquette).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : des colonnes NULL ou à valeur par défaut, trois tables neuves.
 * L'ancienne version ignore tout cela. down() retire le tout, clés et codes compris.
 */
final class Version20261202120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Second facteur : clé, codes de secours, appareils retenus, interrupteur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan
            ADD second_facteur_cle VARBINARY(255) NULL DEFAULT NULL,
            ADD second_facteur_le DATETIME NULL DEFAULT NULL,
            ADD second_facteur_pas BIGINT UNSIGNED NULL DEFAULT NULL,
            ADD second_facteur_dispense TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql('CREATE TABLE code_secours (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                empreinte CHAR(64) NOT NULL,
                utilise_le DATETIME NULL DEFAULT NULL,
                cree_le DATETIME NOT NULL,
                KEY ix_code_secours_artisan (artisan_id, utilise_le),
                CONSTRAINT fk_code_secours_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('CREATE TABLE appareil_retenu (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                selecteur CHAR(16) NOT NULL,
                empreinte CHAR(64) NOT NULL,
                version_session INT UNSIGNED NOT NULL,
                appareil VARCHAR(60) NOT NULL DEFAULT \'\',
                expire_le DATETIME NOT NULL,
                cree_le DATETIME NOT NULL,
                UNIQUE KEY ux_appareil_selecteur (selecteur),
                KEY ix_appareil_artisan (artisan_id),
                CONSTRAINT fk_appareil_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('CREATE TABLE interrupteur (
                nom VARCHAR(40) NOT NULL PRIMARY KEY,
                allume TINYINT(1) NOT NULL,
                change_le DATETIME NULL DEFAULT NULL
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql("INSERT INTO interrupteur (nom, allume, change_le) VALUES ('second_facteur', 0, NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE interrupteur');
        $this->addSql('DROP TABLE appareil_retenu');
        $this->addSql('DROP TABLE code_secours');
        $this->addSql('ALTER TABLE artisan
            DROP COLUMN second_facteur_cle,
            DROP COLUMN second_facteur_le,
            DROP COLUMN second_facteur_pas,
            DROP COLUMN second_facteur_dispense');
    }
}
