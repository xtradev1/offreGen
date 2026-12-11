<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les prix qu'un membre de l'équipe a vus en dernier (JSON de FormulesControleur::prixAnnonces()), pour lui montrer
 * une fois « Les prix ont évolué » quand ils changent (Xavier, 2026-12-07). NULL : jamais vus, rien à annoncer.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne vide, que l'ancienne version ignore.
 */
final class Version20261207100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Équipe : prix vus, pour annoncer qu'ils ont évolué";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD prix_vus VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN prix_vus');
    }
}
