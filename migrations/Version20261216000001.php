<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Relecture d'un prélèvement sans issue (registre D-0418) : prelevement.relu_le, la dernière fois que Dicta a demandé
 * l'issue de l'essai à Payrexx. Les lectures suivent 1, 5, 15 et 60 minutes après l'essai, puis chaque heure.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne nullable.
 */
final class Version20261216000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Relecture d\'un prélèvement sans issue à 1, 5, 15 et 60 minutes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE prelevement ADD COLUMN IF NOT EXISTS relu_le DATETIME NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE prelevement DROP COLUMN IF EXISTS relu_le');
    }
}
