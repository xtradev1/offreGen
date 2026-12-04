<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Remise à zéro du second facteur d'un autre compte, confirmée par la personne (Xavier, 2026-12-02 : « ça envoie une
 * demande de reset à l'adresse mail du gars. Et lui, il peut cliquer dessus »). Une demande par ligne : qui la fait,
 * pour qui, l'empreinte du jeton envoyé par courriel, une heure de validité, un seul usage.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve ; l'ancienne version l'ignore. down() la retire.
 */
final class Version20261202200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Second facteur : demandes de remise à zéro confirmées par courriel';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE second_facteur_remise (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                demandeur_id INT UNSIGNED NOT NULL,
                empreinte CHAR(64) NOT NULL,
                cree_le DATETIME NOT NULL,
                expire_le DATETIME NOT NULL,
                utilise_le DATETIME NULL,
                UNIQUE KEY ux_remise_empreinte (empreinte),
                KEY ix_remise_artisan (artisan_id),
                CONSTRAINT fk_remise_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE,
                CONSTRAINT fk_remise_demandeur FOREIGN KEY (demandeur_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE second_facteur_remise');
    }
}
