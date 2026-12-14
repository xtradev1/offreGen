<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 6 ; D-0357) : le passage de Solo à Équipe garde ce
 * qui a été déduit du premier paiement, pour la facture (trois lignes : Équipe, Solo non utilisé, total).
 *
 * - abonnement.deduction_centimes : la part non utilisée de Solo, déduite ; NULL hors passage.
 * - abonnement.deduction_jours : les jours non utilisés ; NULL hors passage.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : deux colonnes nullables.
 */
final class Version20261214210001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes Équipe : la déduction du passage de Solo à Équipe';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS deduction_centimes INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS deduction_jours SMALLINT UNSIGNED NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS deduction_jours');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS deduction_centimes');
    }
}
