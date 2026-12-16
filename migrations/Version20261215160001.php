<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prélèvements par Dicta (registre D-0399) : Payrexx garde le moyen de paiement enregistré, Dicta prélève lui-même.
 *
 * - abonnement.payrexx_jeton : la transaction d'enregistrement (statut « authorized ») que Dicta prélève à chaque
 *   échéance ; jeton_marque et jeton_fin_carte : le moyen enregistré, montré à l'artisan.
 * - prelevement : une ligne par échéance et par abonnement, écrite AVANT l'appel à Payrexx. La clé unique
 *   (abonnement_id, echeance) interdit un second prélèvement de la même échéance, même si deux tâches tournent ensemble.
 * - paiement_abonnement.rembourse_centimes, rembourse_le : le remboursement demandé depuis l'administration (D-0401).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : colonnes nullables et une table neuve.
 */
final class Version20261215160001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Prélèvements par Dicta : moyen de paiement enregistré, échéances prélevées, remboursements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS payrexx_jeton INT UNSIGNED NULL,
            ADD COLUMN IF NOT EXISTS jeton_marque VARCHAR(24) NULL, ADD COLUMN IF NOT EXISTS jeton_fin_carte CHAR(4) NULL');
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS prelevement (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                abonnement_id INT UNSIGNED NOT NULL,
                echeance DATE NOT NULL,
                montant_centimes INT UNSIGNED NOT NULL,
                transaction_id INT UNSIGNED NULL,
                statut VARCHAR(16) NOT NULL,
                demande_le DATETIME NOT NULL,
                repondu_le DATETIME NULL,
                detail VARCHAR(255) NULL,
                UNIQUE KEY uq_prelevement_echeance (abonnement_id, echeance),
                KEY ix_prelevement_transaction (transaction_id),
                CONSTRAINT fk_prelevement_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnement (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE paiement_abonnement ADD COLUMN IF NOT EXISTS rembourse_centimes INT UNSIGNED NULL,
            ADD COLUMN IF NOT EXISTS rembourse_le DATETIME NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS prelevement');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS payrexx_jeton, DROP COLUMN IF EXISTS jeton_marque, DROP COLUMN IF EXISTS jeton_fin_carte');
        $this->addSql('ALTER TABLE paiement_abonnement DROP COLUMN IF EXISTS rembourse_centimes, DROP COLUMN IF EXISTS rembourse_le');
    }
}
