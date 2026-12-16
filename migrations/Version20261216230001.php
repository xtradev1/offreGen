<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les jours du courriel « mes offres à relancer » (registre D-0481) : les jours ISO choisis par l'artisan, en chiffres
 * (1 = lundi, 7 = dimanche), « 13 » par défaut (lundi et mercredi, la règle d'avant).
 */
final class Version20261216230001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'artisan.courriel_suivi_jours : les jours du courriel des relances (D-0481)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE artisan ADD courriel_suivi_jours VARCHAR(7) NOT NULL DEFAULT '13'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP courriel_suivi_jours');
    }
}
