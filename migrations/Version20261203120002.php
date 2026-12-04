<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le contact de la page de vente (docs/plans/2026-11-27_site-vente/PLAN.md, lot 4) : les questions écrites et les
 * démonstrations réservées par des visiteurs sans compte. Un créneau ne se réserve qu'une fois (clé unique ; une
 * question n'a pas de créneau). L'adresse IP n'est pas gardée : son empreinte du jour sert aux limites.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve, que l'ancienne version ignore. down() la retire.
 */
final class Version20261203120002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Site de vente : questions et démonstrations réservées';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contact_site (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                genre VARCHAR(10) NOT NULL,
                ip CHAR(64) NOT NULL,
                courriel VARCHAR(254) NULL,
                texte TEXT NULL,
                nom VARCHAR(120) NULL,
                telephone VARCHAR(32) NULL,
                creneau DATETIME NULL,
                cree_le DATETIME NOT NULL,
                UNIQUE KEY uq_contact_site_creneau (creneau),
                KEY ix_contact_site_ip (ip, genre, cree_le),
                KEY ix_contact_site_cree (genre, cree_le)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contact_site');
    }
}
