<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Audit de sécurité du 2026-12-15 (A09) : un compte connecté qui sonde l'administration, un formulaire au jeton
 * refusé, un mot de passe changé ne laissaient aucune trace. journal_securite les garde, à part du journal des
 * connexions et de celui de l'administration. Sans clé étrangère : une ligne survit au compte qu'elle désigne.
 */
final class Version20261215230003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal de sécurité : accès refusés, jetons refusés, mots de passe changés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS journal_securite (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NULL,
                personne_id INT UNSIGNED NULL,
                genre VARCHAR(30) NOT NULL,
                detail VARCHAR(190) NULL,
                ip VARCHAR(45) NOT NULL,
                quand DATETIME NOT NULL,
                KEY ix_securite_quand (quand),
                KEY ix_securite_artisan (artisan_id, quand)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS journal_securite');
    }
}
