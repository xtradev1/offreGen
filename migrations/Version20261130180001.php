<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le suivi des offres (docs/plans/2026-11-28_relance-offres/PLAN.md, lot 1) : ce que le client a répondu, les relances
 * notées depuis le dernier envoi, le rappel reporté, l'historique (offre_evenement), et le courriel groupé de l'artisan.
 * premier_envoi_le reprend envoyee_le des offres déjà envoyées : chaque renvoi écrase envoyee_le.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : colonnes NULL ou à valeur par défaut, une table neuve ; l'ancienne
 * version les ignore.
 */
final class Version20261130180001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suivi des offres : réponses, relances, historique, courriel groupé';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre
            ADD premier_envoi_le DATETIME NULL DEFAULT NULL,
            ADD acceptee_le DATETIME NULL DEFAULT NULL,
            ADD acceptee_apres_relance TINYINT(1) NOT NULL DEFAULT 0,
            ADD refusee_le DATETIME NULL DEFAULT NULL,
            ADD refus_motif VARCHAR(20) NULL DEFAULT NULL,
            ADD classee_le DATETIME NULL DEFAULT NULL,
            ADD rouverte_le DATETIME NULL DEFAULT NULL,
            ADD rappel_reporte_au DATE NULL DEFAULT NULL,
            ADD relances_depuis_envoi TINYINT UNSIGNED NOT NULL DEFAULT 0,
            ADD derniere_relance_le DATETIME NULL DEFAULT NULL');
        $this->addSql('UPDATE offre SET premier_envoi_le = envoyee_le WHERE envoyee_le IS NOT NULL');
        $this->addSql('CREATE TABLE offre_evenement (
            id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
            artisan_id INT UNSIGNED NOT NULL,
            offre_id INT UNSIGNED NOT NULL,
            quand DATETIME NOT NULL,
            genre VARCHAR(24) NOT NULL,
            detail JSON NULL DEFAULT NULL,
            annule_le DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            INDEX offre_evenement_offre (artisan_id, offre_id, quand),
            CONSTRAINT offre_evenement_offre_fk FOREIGN KEY (offre_id) REFERENCES offre (id) ON DELETE CASCADE,
            CONSTRAINT offre_evenement_artisan_fk FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('ALTER TABLE artisan
            ADD courriel_suivi TINYINT(1) NOT NULL DEFAULT 1,
            ADD courriel_suivi_envoye_le DATETIME NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN courriel_suivi_envoye_le, DROP COLUMN courriel_suivi');
        $this->addSql('DROP TABLE offre_evenement');
        $this->addSql('ALTER TABLE offre DROP COLUMN derniere_relance_le, DROP COLUMN relances_depuis_envoi, DROP COLUMN rappel_reporte_au,
            DROP COLUMN rouverte_le, DROP COLUMN classee_le, DROP COLUMN refus_motif, DROP COLUMN refusee_le,
            DROP COLUMN acceptee_apres_relance, DROP COLUMN acceptee_le, DROP COLUMN premier_envoi_le');
    }
}
