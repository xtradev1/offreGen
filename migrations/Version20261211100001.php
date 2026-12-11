<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Suivi des affiches (docs/plans/2026-12-11_affiches-qr, D-0251, D-0259, D-0262, D-0263).
 *
 * - affiche_lieu : où une affiche est posée (un négoce), nommé par l'équipe au moment de la remise.
 * - affiche_lot, affiche : un lot préparé dans l'administration, un code par affiche imprimée.
 * - affiche_remise : chaque remise d'une affiche à un lieu ; le lieu d'une affiche est sa dernière remise non annulée.
 * - parcours, parcours_etape : une visite venue d'une affiche, et l'heure de chacune de ses étapes. Le parcours garde le
 *   lieu du moment du scan ; seule l'empreinte SHA-256 de son jeton est en base ; il part avec le compte qu'il a créé.
 * - essai_site.parcours_id : l'essai fait pendant cette visite.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : six tables neuves et une colonne nullable.
 */
final class Version20261211100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suivi des affiches : lieux, lots, codes, remises, parcours horodatés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE affiche_lieu (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(120) NOT NULL,
                localite VARCHAR(80) NOT NULL,
                cree_par INT UNSIGNED NULL,
                cree_le DATETIME NOT NULL,
                CONSTRAINT fk_affiche_lieu_cree_par FOREIGN KEY (cree_par) REFERENCES artisan (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE affiche_lot (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                format CHAR(2) NOT NULL,
                nombre SMALLINT UNSIGNED NOT NULL,
                cree_par INT UNSIGNED NULL,
                cree_le DATETIME NOT NULL,
                CONSTRAINT fk_affiche_lot_cree_par FOREIGN KEY (cree_par) REFERENCES artisan (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE affiche (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code CHAR(5) NOT NULL,
                lot_id INT UNSIGNED NOT NULL,
                cree_le DATETIME NOT NULL,
                UNIQUE KEY ux_affiche_code (code),
                CONSTRAINT fk_affiche_lot FOREIGN KEY (lot_id) REFERENCES affiche_lot (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE affiche_remise (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                affiche_id INT UNSIGNED NOT NULL,
                lieu_id INT UNSIGNED NOT NULL,
                remise_par INT UNSIGNED NULL,
                remise_le DATETIME NOT NULL,
                annulee_le DATETIME NULL,
                KEY ix_affiche_remise_affiche (affiche_id, id),
                CONSTRAINT fk_affiche_remise_affiche FOREIGN KEY (affiche_id) REFERENCES affiche (id) ON DELETE CASCADE,
                CONSTRAINT fk_affiche_remise_lieu FOREIGN KEY (lieu_id) REFERENCES affiche_lieu (id) ON DELETE CASCADE,
                CONSTRAINT fk_affiche_remise_par FOREIGN KEY (remise_par) REFERENCES artisan (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE parcours (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                jeton CHAR(64) NOT NULL,
                affiche_id INT UNSIGNED NULL,
                lieu_id INT UNSIGNED NULL,
                artisan_id INT UNSIGNED NULL,
                courriel VARCHAR(254) NULL,
                commence_le DATETIME NOT NULL,
                UNIQUE KEY ux_parcours_jeton (jeton),
                KEY ix_parcours_lieu (lieu_id, commence_le),
                KEY ix_parcours_commence (commence_le),
                CONSTRAINT fk_parcours_affiche FOREIGN KEY (affiche_id) REFERENCES affiche (id) ON DELETE SET NULL,
                CONSTRAINT fk_parcours_lieu FOREIGN KEY (lieu_id) REFERENCES affiche_lieu (id) ON DELETE SET NULL,
                CONSTRAINT fk_parcours_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE parcours_etape (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                parcours_id INT UNSIGNED NOT NULL,
                etape VARCHAR(16) NOT NULL,
                detail VARCHAR(40) NULL,
                le DATETIME NOT NULL,
                UNIQUE KEY ux_parcours_etape (parcours_id, etape),
                CONSTRAINT fk_parcours_etape_parcours FOREIGN KEY (parcours_id) REFERENCES parcours (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE essai_site ADD COLUMN parcours_id INT UNSIGNED NULL, ADD CONSTRAINT fk_essai_site_parcours FOREIGN KEY (parcours_id) REFERENCES parcours (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE essai_site DROP FOREIGN KEY fk_essai_site_parcours, DROP COLUMN parcours_id');
        $this->addSql('DROP TABLE parcours_etape');
        $this->addSql('DROP TABLE parcours');
        $this->addSql('DROP TABLE affiche_remise');
        $this->addSql('DROP TABLE affiche');
        $this->addSql('DROP TABLE affiche_lot');
        $this->addSql('DROP TABLE affiche_lieu');
    }
}
