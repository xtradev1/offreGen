<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Paiement par Payrexx, lot 1 (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, contrat technique, Structures) :
 * - abonnement : le moyen (qr ou payrexx), la page et l'abonnement chez Payrexx, son statut, le refus d'un prélèvement,
 *   le dernier signe de Payrexx et la dernière question posée à son API (SPEC B3, B4) ;
 * - artisan : les dérogations de Xavier, dictée ouverte jusqu'à une date ou fermée (SPEC D2) ;
 * - payrexx_evenement : chaque webhook traité, une seule fois par clé (SPEC A5) ;
 * - alerte_payrexx : un courriel à Xavier par sorte et par heure (SPEC F) ;
 * - l'interrupteur « payrexx_panne », éteint (SPEC D2).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : colonnes nullables ou avec valeur par défaut, tables neuves ; l'ancienne
 * version tourne sur la base migrée. Les abonnements existants deviennent moyen = qr.
 */
final class Version20261207100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paiement par Payrexx : colonnes, événements reçus, alertes, interrupteur de panne';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE abonnement
                ADD moyen VARCHAR(8) NOT NULL DEFAULT 'qr',
                ADD payrexx_page_id INT UNSIGNED NULL,
                ADD payrexx_abonnement_id INT UNSIGNED NULL,
                ADD payrexx_statut VARCHAR(12) NULL,
                ADD refuse_le DATETIME NULL,
                ADD nouvelle_le DATETIME NULL,
                ADD verifie_le DATETIME NULL,
                ADD KEY ix_abonnement_payrexx (payrexx_abonnement_id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE artisan
                ADD dictee_ouverte_jusqu_au DATE NULL,
                ADD dictee_fermee_le DATETIME NULL
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE payrexx_evenement (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                cle CHAR(64) NOT NULL,
                objet VARCHAR(16) NOT NULL,
                objet_id INT UNSIGNED NULL,
                statut VARCHAR(16) NULL,
                reference VARCHAR(40) NULL,
                abonnement_id INT UNSIGNED NULL,
                recu_le DATETIME NOT NULL,
                resultat VARCHAR(24) NOT NULL,
                UNIQUE KEY uq_payrexx_evenement_cle (cle),
                KEY ix_payrexx_evenement_abonnement (abonnement_id, id),
                CONSTRAINT fk_payrexx_evenement_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnement (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE alerte_payrexx (
                sorte VARCHAR(24) NOT NULL PRIMARY KEY,
                envoyee_le DATETIME NULL,
                cas INT UNSIGNED NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql("INSERT INTO interrupteur (nom, allume, change_le) VALUES ('payrexx_panne', 0, NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM interrupteur WHERE nom = 'payrexx_panne'");
        $this->addSql('DROP TABLE alerte_payrexx');
        $this->addSql('DROP TABLE payrexx_evenement');
        $this->addSql('ALTER TABLE artisan DROP COLUMN dictee_ouverte_jusqu_au, DROP COLUMN dictee_fermee_le');
        $this->addSql(<<<'SQL'
            ALTER TABLE abonnement
                DROP KEY ix_abonnement_payrexx,
                DROP COLUMN moyen, DROP COLUMN payrexx_page_id, DROP COLUMN payrexx_abonnement_id, DROP COLUMN payrexx_statut,
                DROP COLUMN refuse_le, DROP COLUMN nouvelle_le, DROP COLUMN verifie_le
            SQL);
    }
}
