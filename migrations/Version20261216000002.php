<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Passage d'Équipe à Solo (registre D-0432, D-0435) :
 * - abonnement.passage_solo_le : le jour où l'abonnement passe à Solo ; le prélèvement de cette échéance se fait au prix
 *   de Solo, et ce jour-là les membres perdent l'accès. NULL sans passage programmé.
 * - paiement_abonnement.formule : la formule que ce paiement a payée, quand elle diffère de celle de l'abonnement au
 *   moment du paiement (le prélèvement anticipé du passage) ; NULL : celle de l'abonnement.
 * - personne.motif_retrait : « solo » quand le passage a retiré ce membre ; sa connexion le lui dit sans parler d'équipe.
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : trois colonnes nullables.
 */
final class Version20261216000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Passage d\'Équipe à Solo au terme de la période payée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement ADD COLUMN IF NOT EXISTS passage_solo_le DATE NULL');
        $this->addSql('ALTER TABLE paiement_abonnement ADD COLUMN IF NOT EXISTS formule VARCHAR(16) NULL');
        $this->addSql('ALTER TABLE personne ADD COLUMN IF NOT EXISTS motif_retrait VARCHAR(16) NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE abonnement DROP COLUMN IF EXISTS passage_solo_le');
        $this->addSql('ALTER TABLE paiement_abonnement DROP COLUMN IF EXISTS formule');
        $this->addSql('ALTER TABLE personne DROP COLUMN IF EXISTS motif_retrait');
    }
}
