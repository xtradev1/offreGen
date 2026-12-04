<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Envoi pendant la dictée (docs/plans/2026-12-01_envoi-reseau-faible/PLAN-C.md, lot 1) : debit_ko_s garde le débit
 * que le téléphone a mesuré sur ses paquets. Une dictée envoyée par paquets n'a presque plus rien à transférer à la
 * fin : le serveur ne peut plus mesurer le débit lui-même.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne NULL ; l'ancienne version l'ignore. down() la retire.
 */
final class Version20261202210001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Envoi par paquets : débit mesuré par le téléphone';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE enregistrement ADD debit_ko_s SMALLINT UNSIGNED NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE enregistrement DROP COLUMN debit_ko_s');
    }
}
