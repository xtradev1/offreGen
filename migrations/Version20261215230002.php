<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Audit de sécurité du 2026-12-15 (H4) : le frein des connexions comparait l'adresse IP exacte. En IPv6, un abonné
 * dispose d'un préfixe /64 entier et changeait d'adresse à chaque essai. journal_connexion.ip_bloc porte ce qui
 * compte pour une adresse (BlocIp) ; la colonne ip garde l'adresse exacte.
 */
final class Version20261215230002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal des connexions : bloc d\'adresses pour le frein (préfixe /64 en IPv6)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE journal_connexion ADD COLUMN IF NOT EXISTS ip_bloc VARCHAR(45) NULL AFTER ip');
        // Les lignes d'avant : seules celles du dernier quart d'heure comptent encore pour le frein.
        $this->addSql('UPDATE journal_connexion SET ip_bloc = ip WHERE ip_bloc IS NULL AND quand >= NOW() - INTERVAL 1 DAY');
        $this->addSql('ALTER TABLE journal_connexion ADD KEY IF NOT EXISTS ix_journal_ip_bloc (ip_bloc, quand)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE journal_connexion DROP INDEX IF EXISTS ix_journal_ip_bloc');
        $this->addSql('ALTER TABLE journal_connexion DROP COLUMN IF EXISTS ip_bloc');
    }
}
