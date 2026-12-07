<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * L'acceptation des conditions générales (docs/plans/2026-11-20_pages-juridiques/ETAT.md ; Xavier, 2026-12-04) : la
 * version acceptée et le moment, posés quand le client crée son compte sur l'écran qui les lui fait accepter. Un
 * compte créé avant cette version, ou par un autre chemin, garde les deux colonnes vides : rien ne prouve ce qu'il a
 * accepté.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : deux colonnes NULL par défaut, que l'ancienne version ignore.
 */
final class Version20261206120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conditions générales : version acceptée et moment de l\'acceptation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD conditions_version VARCHAR(20) NULL DEFAULT NULL, ADD conditions_acceptees_le DATETIME NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN conditions_acceptees_le, DROP COLUMN conditions_version');
    }
}
