<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Remboursement réservé avant l'appel à Payrexx (registre D-0407) : paiement_abonnement.rembourse_demande_le se pose
 * d'abord, en une écriture qui ne passe qu'une fois ; deux clics ou deux onglets ne remboursent pas deux fois.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne nullable.
 */
final class Version20261215200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remboursement réservé avant l\'appel à Payrexx';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_abonnement ADD COLUMN IF NOT EXISTS rembourse_demande_le DATETIME NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_abonnement DROP COLUMN IF EXISTS rembourse_demande_le');
    }
}
