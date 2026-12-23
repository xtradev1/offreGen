<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le code de parrainage (docs/plans/2026-12-19_parrainage, PLAN lot 1 ; registre D-0506, D-0526 à D-0528, D-0536).
 *
 * - artisan.code_parrainage : le code du compte, créé à sa première lecture (Donnees\DepotParrainages::codeDe) ;
 *   code_parrainage_arrete_le : arrêté par l'administrateur ; code_recu : le code arrivé par un lien, gardé sur le compte.
 * - abonnement.parrain_id, parrain_nature : le compte dont le code a été saisi pour cet abonnement, et ce qu'il était
 *   alors (parrain ou commercial).
 * - paiement_abonnement.parrainage, parrainage_mois : la ligne de rabais de la facture (filleul ou parrain ; à l'année,
 *   le nombre de mois offerts au parrain).
 * - parrainage : un filleul et son parrain, écrit au premier paiement confirmé du filleul. confirme_le : le filleul a
 *   payé son deuxième mois, ou passé 30 jours à l'année ; pose_abonnement_id : l'abonnement du parrain qui porte ce
 *   mois ; pris_le, pris_centimes : le prélèvement réduit du parrain est confirmé.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve, des colonnes nullables ou avec une valeur par défaut.
 */
final class Version20261221100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Parrainage : le code d\'un compte, le parrain d\'un abonnement, la table des parrainages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan ADD COLUMN IF NOT EXISTS code_parrainage CHAR(6) NULL,
            ADD COLUMN IF NOT EXISTS code_parrainage_arrete_le DATETIME NULL, ADD COLUMN IF NOT EXISTS code_recu CHAR(6) NULL');
        $this->addSql('ALTER TABLE artisan ADD UNIQUE KEY IF NOT EXISTS uq_artisan_code_parrainage (code_parrainage)');
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS parrain_id INT UNSIGNED NULL,
            ADD COLUMN IF NOT EXISTS parrain_nature VARCHAR(10) NULL');
        $this->addSql('ALTER TABLE paiement_abonnement ADD COLUMN IF NOT EXISTS parrainage VARCHAR(10) NULL,
            ADD COLUMN IF NOT EXISTS parrainage_mois TINYINT UNSIGNED NULL');
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS parrainage (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                filleul_id INT UNSIGNED NOT NULL,
                parrain_id INT UNSIGNED NOT NULL,
                nature VARCHAR(10) NOT NULL,
                code CHAR(6) NULL,
                abonnement_id INT UNSIGNED NOT NULL,
                paye_le DATETIME NOT NULL,
                confirme_le DATETIME NULL,
                pose_abonnement_id INT UNSIGNED NULL,
                pris_le DATETIME NULL,
                pris_centimes INT UNSIGNED NULL,
                regarder TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_parrainage_filleul (filleul_id),
                KEY ix_parrainage_parrain (parrain_id, confirme_le),
                KEY ix_parrainage_pose (pose_abonnement_id),
                CONSTRAINT fk_parrainage_filleul FOREIGN KEY (filleul_id) REFERENCES artisan (id) ON DELETE CASCADE,
                CONSTRAINT fk_parrainage_parrain FOREIGN KEY (parrain_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS parrainage');
        $this->addSql('ALTER TABLE paiement_abonnement DROP COLUMN IF EXISTS parrainage_mois, DROP COLUMN IF EXISTS parrainage');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS parrain_nature, DROP COLUMN IF EXISTS parrain_id');
        $this->addSql('ALTER TABLE artisan DROP KEY IF EXISTS uq_artisan_code_parrainage');
        $this->addSql('ALTER TABLE artisan DROP COLUMN IF EXISTS code_recu, DROP COLUMN IF EXISTS code_parrainage_arrete_le, DROP COLUMN IF EXISTS code_parrainage');
    }
}
