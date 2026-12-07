<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le parcours d'achat, lot 6 (docs/plans/2026-12-06_parcours-achat/SPEC.md, D3) : la quatrième case de Réglages,
 * Courriels, « Rappels de fin d'offres gratuites », allumée par défaut, rangée comme courriel_offre_prete,
 * courriel_dictee_echec et courriel_suivi.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne avec valeur par défaut, que l'ancienne version ignore.
 */
final class Version20261206170001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Parcours d'achat : case des rappels de fin d'offres gratuites";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD courriel_rappels_gratuits TINYINT(1) NOT NULL DEFAULT 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN courriel_rappels_gratuits');
    }
}
