<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * La refonte 2026-12 (docs/plans/2026-12-08_refonte-pc/PLAN.md, lot 4) : une facture se note payée à la main, le jour
 * du paiement ; « Payées » se compte sur ce jour, par mois, trimestre ou année.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne vide par défaut, que l'ancienne version ignore.
 */
final class Version20261209120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Refonte : jour du paiement d\'une facture';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture ADD payee_le DATE NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE facture DROP COLUMN payee_le');
    }
}
