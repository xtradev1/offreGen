<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Codes de promotion (registre D-0223, D-0318, D-0338, D-0340 ; docs/plans/2026-11-23_paiement-payrexx, maquette des
 * codes validée le 12 décembre 2026).
 *
 * - code_promo : un code créé par l'administrateur. mois_pourcent pendant duree_mois prélèvements au mois ; an_pourcent
 *   sur la première année (0 : pas de réduction à l'année) ; cible : nouveaux abonnés, abonnés en cours, ou tous ;
 *   fin : dernier jour où le code s'utilise ; arrete_le : arrêté avant sa date.
 * - code_promo_utilisation : un compte a utilisé un code (une seule fois par compte, registre D-0340) : notée au premier
 *   paiement confirmé, ou quand un abonné en cours prend le code. La ligne reste quand l'abonnement prend un autre code.
 * - abonnement.code_promo_id : le code de la réduction en cours ou passée de cet abonnement.
 * - abonnement.prix_normal_centimes : le prix auquel l'abonnement revient à la fin de la réduction ; NULL hors réduction.
 * - abonnement.reduit_restant : les prélèvements encore dus au prix réduit ; à 0, Dicta remet le prix normal chez Payrexx.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : deux tables neuves, trois colonnes neuves avec une valeur par défaut.
 */
final class Version20261212100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Codes de promotion : la table des codes, et la réduction en cours sur un abonnement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE code_promo (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(20) NOT NULL,
                mois_pourcent TINYINT UNSIGNED NOT NULL,
                duree_mois TINYINT UNSIGNED NOT NULL,
                an_pourcent TINYINT UNSIGNED NOT NULL DEFAULT 0,
                cible VARCHAR(10) NOT NULL DEFAULT 'nouveaux',
                fin DATE NOT NULL,
                arrete_le DATETIME NULL,
                cree_le DATETIME NOT NULL,
                UNIQUE KEY uq_code_promo_code (code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE code_promo_utilisation (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code_promo_id INT UNSIGNED NOT NULL,
                artisan_id INT UNSIGNED NOT NULL,
                abonnement_id INT UNSIGNED NOT NULL,
                utilise_le DATETIME NOT NULL,
                UNIQUE KEY uq_code_promo_utilisation (code_promo_id, artisan_id),
                KEY ix_code_promo_utilisation_artisan (artisan_id),
                CONSTRAINT fk_code_promo_utilisation_code FOREIGN KEY (code_promo_id) REFERENCES code_promo (id) ON DELETE CASCADE,
                CONSTRAINT fk_code_promo_utilisation_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS code_promo_id INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS prix_normal_centimes INT UNSIGNED NULL');
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS reduit_restant SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE abonnement ADD KEY IF NOT EXISTS ix_abonnement_code_promo (code_promo_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement DROP KEY IF EXISTS ix_abonnement_code_promo');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS reduit_restant');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS prix_normal_centimes');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS code_promo_id');
        $this->addSql('DROP TABLE IF EXISTS code_promo_utilisation');
        $this->addSql('DROP TABLE IF EXISTS code_promo');
    }
}
