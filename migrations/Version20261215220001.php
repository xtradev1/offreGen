<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nouveaux essais d'un prélèvement (registre D-0410) : tant que Payrexx n'a pas confirmé, Dicta redemande, 12 heures
 * après le premier essai, puis toutes les 24 heures.
 *
 * - prelevement.tentative : le rang de l'essai dans son échéance. La clé unique passe à (abonnement, échéance, rang) :
 *   deux tâches ne lancent jamais le même essai, et un essai suivant ne part qu'après l'issue du précédent.
 * - abonnement.jeton_le : quand le moyen de paiement a été enregistré ; un nouveau moyen ouvre une nouvelle série.
 *
 * La table prelevement n'est pas encore en production (Version20261215160001 part avec celle-ci).
 */
final class Version20261215220001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nouveaux essais des prélèvements : rang de l\'essai, date du moyen enregistré';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS jeton_le DATETIME NULL');
        $this->addSql('ALTER TABLE prelevement ADD COLUMN IF NOT EXISTS tentative TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER echeance');
        // La nouvelle clé d'abord : la clé étrangère sur abonnement_id garde toujours un index.
        $this->addSql('ALTER TABLE prelevement ADD UNIQUE KEY IF NOT EXISTS uq_prelevement_tentative (abonnement_id, echeance, tentative)');
        $this->addSql('ALTER TABLE prelevement DROP INDEX IF EXISTS uq_prelevement_echeance');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM prelevement WHERE tentative > 1');
        $this->addSql('ALTER TABLE prelevement ADD UNIQUE KEY IF NOT EXISTS uq_prelevement_echeance (abonnement_id, echeance)');
        $this->addSql('ALTER TABLE prelevement DROP INDEX IF EXISTS uq_prelevement_tentative');
        $this->addSql('ALTER TABLE prelevement DROP COLUMN IF EXISTS tentative');
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS jeton_le');
    }
}
