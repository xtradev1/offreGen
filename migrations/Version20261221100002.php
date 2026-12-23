<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le frein du champ du code (docs/plans/2026-12-19_parrainage, PLAN lot 11 ; SPEC P13) : chaque code refusé comme « non
 * valable » dans la fenêtre d'abonnement laisse une ligne, par compte et par empreinte de l'adresse IP (à clé, elle
 * change chaque jour : Compte\EssaisSite::empreinteIp). Au-delà d'un nombre d'essais par heure, la saisie se ferme :
 * deviner un code révélerait le nom d'une entreprise cliente.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve.
 */
final class Version20261221100002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Parrainage : les codes refusés, pour le frein de la saisie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS parrainage_essai (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                ip CHAR(64) NOT NULL,
                quand DATETIME NOT NULL,
                KEY ix_parrainage_essai_compte (artisan_id, quand),
                KEY ix_parrainage_essai_ip (ip, quand),
                CONSTRAINT fk_parrainage_essai_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS parrainage_essai');
    }
}
