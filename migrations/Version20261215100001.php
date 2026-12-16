<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * La civilité du client (D-0388, D-0390, Xavier, 15.12) : « madame », « monsieur », ou rien (« Autre » : une famille, une
 * entreprise, un couple). La formule d'appel « selon le client » la lit avant de deviner d'après le nom.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne nullable.
 */
final class Version20261215100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Civilité du client';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE client ADD civilite VARCHAR(8) NULL AFTER nom");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client DROP COLUMN civilite');
    }
}
