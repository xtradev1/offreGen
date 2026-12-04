<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le compte gratuit ouvert par un commercial (docs/plans/2026-11-21_onboarding/PLAN.md, lot 13, R9) : le moment où le
 * client a créé son compte. Sans mot de passe choisi (acces_en_attente), le compte part 30 jours après.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne NULL par défaut, que l'ancienne version ignore.
 */
final class Version20261128130001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compte gratuit : date de création par le client';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD compte_gratuit_le DATETIME NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN compte_gratuit_le');
    }
}
