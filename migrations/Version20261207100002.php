<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * L'audio s'efface 14 jours après l'offre prête ou l'échec, et non plus 30 (Xavier, 2026-12-07 ;
 * Traiteur::CONSERVATION_AUDIO_JOURS). Les enregistrements dont l'audio est encore là avancent leur date de 16 jours :
 * sans cela, la réponse « Où vont mes enregistrements ? » serait fausse pendant un mois. Sans effet tant que
 * PURGE_AUDIO=1 n'est pas posé (la purge ne lit cette date que si elle est allumée).
 *
 * Données seules, aucune colonne : l'ancienne version lit la même table.
 */
final class Version20261207100002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Audio effacé 14 jours après l'offre, au lieu de 30";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE enregistrement SET supprimer_apres = DATE_SUB(supprimer_apres, INTERVAL 16 DAY)
            WHERE supprimer_apres IS NOT NULL AND (fichier IS NOT NULL OR fichiers_suite IS NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE enregistrement SET supprimer_apres = DATE_ADD(supprimer_apres, INTERVAL 16 DAY)
            WHERE supprimer_apres IS NOT NULL AND (fichier IS NOT NULL OR fichiers_suite IS NOT NULL)');
    }
}
