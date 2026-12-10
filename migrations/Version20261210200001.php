<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Factures des paiements par Payrexx (registre D-0228 ; docs/plans/2026-11-23_paiement-payrexx, journal du 10 décembre) :
 * une ligne par prélèvement confirmé, avec ce que sa facture doit dire. L'abonnement n'a qu'une ligne, dont la période
 * avance à chaque prélèvement : sans cette table, la période et le moyen de paiement d'un mois passé sont perdus.
 *
 * - numero : le numéro de la facture. Le premier paiement porte le numéro de l'abonnement, les suivants son numéro et
 *   leur rang (« DICTA-2026-0010-02 »).
 * - marque, fin_carte : le moyen de paiement donné par Payrexx (visa, twint ; quatre derniers chiffres d'une carte).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une table neuve. Les paiements déjà reçus sont repris des événements
 * notés (payrexx_evenement) : leur montant est celui de l'abonnement (un paiement d'un autre montant n'a jamais été
 * accepté), leur période est comptée depuis le jour du paiement, leur moyen de paiement reste inconnu. En production,
 * aucun paiement par Payrexx n'existe à cette date : la reprise n'y écrit rien.
 */
final class Version20261210200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paiement par Payrexx : une ligne par prélèvement confirmé, pour sa facture';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE paiement_abonnement (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                abonnement_id INT UNSIGNED NOT NULL,
                transaction_id INT UNSIGNED NOT NULL,
                numero VARCHAR(24) NOT NULL,
                montant_centimes INT UNSIGNED NOT NULL,
                paye_le DATETIME NOT NULL,
                debut DATE NOT NULL,
                fin DATE NOT NULL,
                marque VARCHAR(24) NULL,
                fin_carte CHAR(4) NULL,
                UNIQUE KEY uq_paiement_abonnement_transaction (transaction_id),
                UNIQUE KEY uq_paiement_abonnement_numero (numero),
                KEY ix_paiement_abonnement_abonnement (abonnement_id, id),
                CONSTRAINT fk_paiement_abonnement_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnement (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<'SQL'
            INSERT IGNORE INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin)
            SELECT e.abonnement_id, e.objet_id, IF(e.rang = 1, a.numero, CONCAT(a.numero, '-', LPAD(e.rang, 2, '0'))), a.montant_centimes,
                   e.recu_le, DATE(e.recu_le), DATE(e.recu_le) + INTERVAL IF(a.rythme = 'an', 12, 1) MONTH
            FROM (
                SELECT abonnement_id, objet_id, MIN(recu_le) AS recu_le, ROW_NUMBER() OVER (PARTITION BY abonnement_id ORDER BY MIN(id)) AS rang
                FROM payrexx_evenement
                WHERE objet = 'transaction' AND resultat IN ('ouvert', 'renouvele') AND objet_id IS NOT NULL AND abonnement_id IS NOT NULL
                GROUP BY abonnement_id, objet_id
            ) e
            JOIN abonnement a ON a.id = e.abonnement_id
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE paiement_abonnement');
    }
}
