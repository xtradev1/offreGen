<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le compte gratuit, retouches du 30.11 (docs/plans/2026-11-21_onboarding/PLAN.md, lot 13 b) : le moment où est parti
 * le courriel de la première offre (R12), et celui où la fenêtre de la dernière offre gratuite a été montrée (R13). Un
 * compte gratuit créé avant cette version est noté comme servi : il ne reçoit pas ce courriel après coup.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : deux colonnes NULL par défaut, que l'ancienne version ignore.
 */
final class Version20261130090001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compte gratuit : courriel de la première offre et fenêtre de la dernière offre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD premiere_offre_courriel_le DATETIME NULL DEFAULT NULL, ADD fin_gratuite_vue_le DATETIME NULL DEFAULT NULL');
        $this->addSql('UPDATE artisan SET premiere_offre_courriel_le = compte_gratuit_le WHERE compte_gratuit_le IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN fin_gratuite_vue_le, DROP COLUMN premiere_offre_courriel_le');
    }
}
