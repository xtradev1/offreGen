<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les codes faux du second facteur, compte par compte (Xavier, 2026-12-02 : « 3 codes 5 minutes, 5 codes faux, ça
 * fait un quart d'heure. Puis après, ben, ça augmente ») : le blocage monte par paliers, un courriel part à chacun.
 * Un code juste efface les échecs du compte.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve ; l'ancienne version l'ignore. down() la retire.
 */
final class Version20261202180001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Second facteur : codes faux par compte, blocage par paliers';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE second_facteur_echec (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                quand DATETIME NOT NULL,
                KEY ix_echec_artisan (artisan_id, quand),
                CONSTRAINT fk_echec_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE second_facteur_echec');
    }
}
