<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * La facture d'un paiement réduit par un code dit la réduction (registre D-0470) : chaque paiement garde, au moment où
 * il est payé, le prix normal, le code et son pourcentage. L'abonnement efface son prix normal quand la réduction
 * finit (dès le premier paiement pour un code d'un mois) : une facture téléchargée plus tard ne le retrouverait pas.
 * NULL : paiement au prix normal, ou payé avant cette migration.
 */
final class Version20261216210001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'paiement_abonnement : prix normal, code et pourcentage de la réduction au moment du paiement (D-0470)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_abonnement ADD prix_normal_centimes INT UNSIGNED NULL, ADD code_promo VARCHAR(20) NULL, ADD remise_pourcent TINYINT UNSIGNED NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE paiement_abonnement DROP prix_normal_centimes, DROP code_promo, DROP remise_pourcent');
    }
}
