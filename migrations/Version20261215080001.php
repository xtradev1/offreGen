<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 10a ; D-0111) : Xavier ferme un compte à la demande
 * de son titulaire. artisan.ferme_le : le moment de la fermeture ; NULL, compte ouvert. Les données partent 30 jours
 * après (Compte\SuppressionDemos::supprimerFermes).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne nullable.
 */
final class Version20261215080001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes Équipe : la fermeture d\'un compte par l\'administrateur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD COLUMN IF NOT EXISTS ferme_le DATETIME NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN IF EXISTS ferme_le');
    }
}
