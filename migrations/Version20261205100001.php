<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le compte gratuit sans l'essai (Xavier, 2026-12-05 : « créer un compte sans passer par le tunnel de vente ») : chaque
 * demande faite sur la page « /compte-gratuit » prend une ligne d'essai du site, sans dictée. Elle compte dans les
 * limites de courriels de l'essai (par adresse, par adresse IP) et part avec la purge des essais ; elle ne compte pas
 * dans les envois d'audio, que la colonne permet d'écarter.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne avec valeur par défaut, que l'ancienne version ignore.
 * down() la retire.
 */
final class Version20261205100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Essai du site : demande de compte gratuit sans dictée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE essai_site ADD sans_dictee TINYINT(1) NOT NULL DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE essai_site DROP COLUMN sans_dictee');
    }
}
