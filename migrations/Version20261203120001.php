<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * L'essai sans compte de la page de vente (docs/plans/2026-11-27_site-vente/PLAN.md, lot 1) : une ligne par dictée
 * d'un visiteur. Elle relie le navigateur (empreinte de son témoin) au compte de visiteur préparé pour lui et à sa
 * dictée, et porte les compteurs des limites : envois par navigateur, par adresse IP et par jour, essais comptés au
 * choix du métier (Xavier, 2026-11-28).
 *
 * Ni le témoin ni l'adresse IP ne sont gardés en clair : SHA-256 du témoin, empreinte à clé de l'adresse et du jour
 * (EssaisSite::empreinteIp).
 * La ligne survit au compte supprimé (artisan_id remis à NULL) : les essais restent comptables.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve, que l'ancienne version ignore. down() la retire.
 */
final class Version20261203120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Site de vente : essais sans compte';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE essai_site (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                navigateur CHAR(64) NOT NULL,
                ip CHAR(64) NOT NULL,
                artisan_id INT UNSIGNED NULL,
                uuid CHAR(36) NULL,
                cree_le DATETIME NOT NULL,
                metier_le DATETIME NULL,
                courriel VARCHAR(254) NULL,
                courriel_le DATETIME NULL,
                compte_le DATETIME NULL,
                apercus SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                KEY ix_essai_site_navigateur (navigateur, cree_le),
                KEY ix_essai_site_ip (ip, cree_le),
                KEY ix_essai_site_cree (cree_le),
                KEY ix_essai_site_metier (metier_le),
                KEY ix_essai_site_uuid (uuid),
                KEY ix_essai_site_courriel (courriel, courriel_le),
                CONSTRAINT fk_essai_site_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        // Chaque offre envoyée par courriel : le journal porte les limites par essai, par adresse de courriel et par
        // adresse IP (revue de sécurité du 2026-12-03 : compter l'adresse courante de l'essai laissait renvoyer sans fin).
        $this->addSql(<<<'SQL'
            CREATE TABLE essai_site_courriel (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                essai_id INT UNSIGNED NOT NULL,
                ip CHAR(64) NOT NULL,
                courriel VARCHAR(254) NOT NULL,
                cree_le DATETIME NOT NULL,
                KEY ix_essai_site_courriel_essai (essai_id),
                KEY ix_essai_site_courriel_adresse (courriel, cree_le),
                KEY ix_essai_site_courriel_ip (ip, cree_le),
                CONSTRAINT fk_essai_site_courriel_essai FOREIGN KEY (essai_id) REFERENCES essai_site (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE essai_site_courriel');
        $this->addSql('DROP TABLE essai_site');
    }
}
