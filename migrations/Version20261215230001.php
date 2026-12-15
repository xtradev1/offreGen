<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Audit de sécurité du 2026-12-15 (H6) : une lecture d'offre par le modèle ne comptait que réussie. Une lecture en
 * échec, pourtant payée, pouvait se redemander sans fin. import_catalogue.tentatives compte chaque lecture demandée,
 * avant l'appel.
 */
final class Version20261215230001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Import du catalogue : lectures demandées comptées avant l\'appel au modèle';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_catalogue ADD COLUMN IF NOT EXISTS tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER offres');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_catalogue DROP COLUMN IF EXISTS tentatives');
    }
}
