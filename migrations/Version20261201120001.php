<?php

declare(strict_types=1);

namespace OffreGen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * La mise en route par le registre (docs/plans/2026-11-21_onboarding/PLAN.md, lot 15) : registre_le note l'entreprise
 * reprise du registre du commerce (R20 : nom et IDE figés) ; tva_pour_dix_mille accepte NULL, la TVA pas encore définie
 * d'un compte gratuit neuf (R24).
 *
 * Additive (docs/DEPLOIEMENT.md, Migrations) : une colonne NULL, une contrainte relâchée ; les comptes existants gardent
 * leur taux. Retour arrière : l'ancienne version ne lit pas un taux NULL. Avant de revenir à elle, remettre les taux NULL
 * (comptes gratuits créés depuis) à 810, ce que fait down().
 */
final class Version20261201120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mise en route : entreprise reprise du registre, TVA non définie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE artisan
            ADD registre_le DATETIME NULL DEFAULT NULL,
            MODIFY tva_pour_dix_mille INT UNSIGNED NULL DEFAULT 810');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE artisan SET tva_pour_dix_mille = 810 WHERE tva_pour_dix_mille IS NULL');
        $this->addSql('ALTER TABLE artisan
            MODIFY tva_pour_dix_mille INT UNSIGNED NOT NULL DEFAULT 810,
            DROP COLUMN registre_le');
    }
}
