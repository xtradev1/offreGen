<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les versions d'une offre (docs/plans/2026-12-05_audit-ux/PLAN-lot1.md, lot A) : chaque PDF sorti de Dicta (partage,
 * téléchargement, acceptation) est gardé avec le contenu de l'offre à cet instant. Le PDF vit en base, comme celui d'une
 * facture émise (facture_pdf) : il part avec l'offre et entre dans la sauvegarde de la base.
 *
 * L'offre retient l'empreinte de sa dernière version sortie (un PDF déjà sorti ne se refait pas) et celle de sa dernière
 * version envoyée (ce que le client a en main : « Modifications à envoyer » se lit contre elle), et la TVA et l'arrondi qu'elle avait à sa sortie : un changement de réglage ne la change plus.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : deux tables neuves, quatre colonnes NULL que l'ancienne version ignore.
 */
final class Version20261205200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Versions d\'une offre : PDF sortis gardés, empreinte, TVA et arrondi figés';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE offre_version (
            id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
            artisan_id INT UNSIGNED NOT NULL,
            offre_id INT UNSIGNED NOT NULL,
            rang SMALLINT UNSIGNED NOT NULL,
            sortie VARCHAR(16) NOT NULL,
            sortie_le DATETIME NOT NULL,
            envoyee_le DATETIME NULL DEFAULT NULL,
            empreinte CHAR(16) NOT NULL,
            contenu JSON NOT NULL,
            total_ttc INT NOT NULL,
            octets INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE INDEX offre_version_rang (artisan_id, offre_id, rang),
            CONSTRAINT offre_version_offre_fk FOREIGN KEY (offre_id) REFERENCES offre (id) ON DELETE CASCADE,
            CONSTRAINT offre_version_artisan_fk FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('CREATE TABLE offre_version_pdf (
            version_id BIGINT UNSIGNED NOT NULL,
            artisan_id INT UNSIGNED NOT NULL,
            contenu MEDIUMBLOB NOT NULL,
            PRIMARY KEY (version_id),
            CONSTRAINT offre_version_pdf_version_fk FOREIGN KEY (version_id) REFERENCES offre_version (id) ON DELETE CASCADE,
            CONSTRAINT offre_version_pdf_artisan_fk FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('ALTER TABLE offre
            ADD version_empreinte CHAR(16) NULL DEFAULT NULL,
            ADD envoyee_empreinte CHAR(16) NULL DEFAULT NULL,
            ADD tva_figee SMALLINT UNSIGNED NULL DEFAULT NULL,
            ADD arrondi_fige TINYINT(1) NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offre DROP COLUMN arrondi_fige, DROP COLUMN tva_figee, DROP COLUMN envoyee_empreinte, DROP COLUMN version_empreinte');
        $this->addSql('DROP TABLE offre_version_pdf');
        $this->addSql('DROP TABLE offre_version');
    }
}
