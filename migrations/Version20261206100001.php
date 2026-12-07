<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le parcours d'achat (docs/plans/2026-12-06_parcours-achat/PLAN.md, lot 1).
 *
 * - abonnement : la demande d'un compte, sa période, sa facture (numéro DICTA-AAAA-NNNN, référence figée à la demande)
 *   et son paiement. Une facture retient son compte (pas de ON DELETE CASCADE : une pièce comptable ne s'efface pas
 *   avec le compte) ; le membre qui l'a marquée peut quitter l'équipe.
 * - artisan : la date de chacun des quatre rappels de fin d'offres gratuites, de l'avis à Xavier au plafond, du « Vu »
 *   de l'administration, et le rang de la dernière offre dont la fenêtre « Offre prête » s'est montrée.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve et des colonnes nullables ou avec valeur par défaut, que
 * l'ancienne version ignore. down() les retire.
 */
final class Version20261206100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Parcours d'achat : abonnements, rappels de fin d'offres gratuites";
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE abonnement (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                artisan_id INT UNSIGNED NOT NULL,
                formule VARCHAR(16) NOT NULL,
                rythme VARCHAR(8) NOT NULL,
                montant_centimes INT UNSIGNED NOT NULL,
                numero VARCHAR(20) NOT NULL,
                reference VARCHAR(32) NULL,
                demande_le DATETIME NOT NULL,
                debut DATE NOT NULL,
                fin DATE NOT NULL,
                echeance DATE NOT NULL,
                statut VARCHAR(8) NOT NULL DEFAULT 'attente',
                paye_le DATETIME NULL,
                marque_par INT UNSIGNED NULL,
                annule_le DATETIME NULL,
                UNIQUE KEY uq_abonnement_numero (numero),
                KEY ix_abonnement_artisan (artisan_id, id),
                KEY ix_abonnement_statut (statut),
                CONSTRAINT fk_abonnement_artisan FOREIGN KEY (artisan_id) REFERENCES artisan (id),
                CONSTRAINT fk_abonnement_marque_par FOREIGN KEY (marque_par) REFERENCES artisan (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE artisan
                ADD rappel_gratuit_4_le DATETIME NULL,
                ADD rappel_gratuit_5_le DATETIME NULL,
                ADD rappel_gratuit_j2_le DATETIME NULL,
                ADD rappel_gratuit_j7_le DATETIME NULL,
                ADD avis_plafond_le DATETIME NULL,
                ADD plafond_vu_le DATETIME NULL,
                ADD rappel_offre_vu TINYINT UNSIGNED NOT NULL DEFAULT 0
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan DROP COLUMN rappel_gratuit_4_le, DROP COLUMN rappel_gratuit_5_le, DROP COLUMN rappel_gratuit_j2_le,
            DROP COLUMN rappel_gratuit_j7_le, DROP COLUMN avis_plafond_le, DROP COLUMN plafond_vu_le, DROP COLUMN rappel_offre_vu');
        $this->addSql('DROP TABLE abonnement');
    }
}
