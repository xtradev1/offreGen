<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le nom d'une ligne rangée au catalogue, changé à la main sur l'offre (Xavier, 2026-12-04 : « Travertin » devient
 * « Travertins ») : la ligne demande une fois « Mettre aussi ce nom au catalogue ? ». La colonne garde la question en
 * attente jusqu'à sa réponse.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne avec valeur par défaut, que l'ancienne version ignore.
 * down() la retire.
 */
final class Version20261204200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ligne : nom changé à la main, question du catalogue en attente';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ligne ADD nom_a_ranger TINYINT(1) NOT NULL DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ligne DROP COLUMN nom_a_ranger');
    }
}
