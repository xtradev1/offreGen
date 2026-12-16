<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 1) : les membres et les invitées d'une entreprise.
 * Le titulaire reste la ligne `artisan`, comme aujourd'hui.
 *
 * - personne : un membre ou une invitée. courriel NULL une fois retirée (l'adresse se libère) ; mot_de_passe NULL tant
 *   que l'invitée n'a pas rejoint ; statut : invitee, membre, retiree ; vue_offres : le sélecteur « Mes offres » /
 *   « Toutes » (D-0359) ; les deux cases de la rubrique Courriels du membre.
 * - artisan.vue_offres : le même sélecteur pour le titulaire.
 * - offre.dicte_par, enregistrement.personne_id : qui a dicté ; NULL, le titulaire.
 * - jeton_acces.personne_id : le lien d'invitation désigne la personne invitée.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve, des colonnes nullables. Aucune reprise de données.
 */
final class Version20261214200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes Équipe : membres et invitées, qui a dicté';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS personne (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                courriel VARCHAR(190) NULL,
                nom VARCHAR(120) NOT NULL,
                mot_de_passe VARCHAR(255) NULL,
                statut VARCHAR(10) NOT NULL DEFAULT 'invitee',
                version_session INT UNSIGNED NOT NULL DEFAULT 0,
                invitee_le DATETIME NOT NULL,
                rejoint_le DATETIME NULL,
                retiree_le DATETIME NULL,
                vue_offres VARCHAR(8) NULL,
                courriel_offre_prete TINYINT(1) NOT NULL DEFAULT 1,
                courriel_dictee_echec TINYINT(1) NOT NULL DEFAULT 1,
                UNIQUE KEY uq_personne_courriel (courriel),
                KEY ix_personne_artisan (artisan_id),
                CONSTRAINT fk_personne_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE artisan ADD COLUMN IF NOT EXISTS vue_offres VARCHAR(8) NULL');
        $this->addSql('ALTER TABLE offre ADD COLUMN IF NOT EXISTS dicte_par INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE offre ADD CONSTRAINT fk_offre_dicte_par FOREIGN KEY IF NOT EXISTS (dicte_par) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE enregistrement ADD COLUMN IF NOT EXISTS personne_id INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE enregistrement ADD CONSTRAINT fk_enregistrement_personne FOREIGN KEY IF NOT EXISTS (personne_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE jeton_acces ADD COLUMN IF NOT EXISTS personne_id INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE jeton_acces ADD CONSTRAINT fk_jeton_acces_personne FOREIGN KEY IF NOT EXISTS (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE jeton_acces DROP FOREIGN KEY IF EXISTS fk_jeton_acces_personne');
        $this->addSql('ALTER TABLE jeton_acces DROP COLUMN IF EXISTS personne_id');
        $this->addSql('ALTER TABLE enregistrement DROP FOREIGN KEY IF EXISTS fk_enregistrement_personne');
        $this->addSql('ALTER TABLE enregistrement DROP COLUMN IF EXISTS personne_id');
        $this->addSql('ALTER TABLE offre DROP FOREIGN KEY IF EXISTS fk_offre_dicte_par');
        $this->addSql('ALTER TABLE offre DROP COLUMN IF EXISTS dicte_par');
        $this->addSql('ALTER TABLE artisan DROP COLUMN IF EXISTS vue_offres');
        $this->addSql('DROP TABLE IF EXISTS personne');
    }
}
