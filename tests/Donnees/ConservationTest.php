<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Donnees\Conservation;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/** Durées de conservation (audit du 2026-12-15, D-0414) : ce qui a passé son terme part, le reste ne bouge pas. */
final class ConservationTest extends TestCase
{
    public function testChaqueTablePerdCeQuiAPasseSonTermeEtRienDAutre(): void
    {
        $jeu = new Jeu();
        $pdo = BaseDeTest::pdo();
        $pdo->exec("INSERT INTO journal_connexion (artisan_id, courriel_essaye, ip, ip_bloc, reussi, quand) VALUES
            (NULL, 'vieux@exemple.ch', '203.0.113.7', '203.0.113.7', 0, '2025-12-14 10:00:00'),
            (NULL, 'recent@exemple.ch', '203.0.113.7', '203.0.113.7', 0, '2025-12-16 10:00:00')");
        $pdo->exec("INSERT INTO contact_site (genre, ip, courriel, texte, creneau, cree_le) VALUES
            ('question', REPEAT('a', 64), 'vieux@exemple.ch', 'Une question', NULL, '2025-12-14 10:00:00'),
            ('question', REPEAT('a', 64), 'recent@exemple.ch', 'Une question', NULL, '2025-12-16 10:00:00'),
            ('demo', REPEAT('a', 64), 'avenir@exemple.ch', NULL, '2027-01-10 09:00:00', '2025-12-01 10:00:00')");
        $prospect = "INSERT INTO prospect (entreprise, nom_cle, localite, derniere_action_le, compte_id, cree_le) VALUES ";
        $pdo->exec($prospect . "('Vieille fiche', 'vieille fiche', 'Delémont', '2024-12-14 10:00:00', NULL, '2024-12-01 10:00:00'),
            ('Fiche récente', 'fiche recente', 'Delémont', '2024-12-16 10:00:00', NULL, '2024-12-01 10:00:00'),
            ('Devenue cliente', 'devenue cliente', 'Delémont', '2024-01-01 10:00:00', {$jeu->a}, '2024-01-01 10:00:00')");
        $vieille = (int) BaseDeTest::ligne("SELECT id FROM prospect WHERE entreprise = 'Vieille fiche'")['id'];
        $pdo->exec("INSERT INTO prospect_note (prospect_id, auteur_id, texte, cree_le) VALUES ($vieille, {$jeu->a}, 'Pas intéressé', '2024-12-14 10:00:00')");

        $purge = (new Conservation($jeu->base))->purger(new \DateTimeImmutable('2026-12-15 10:00:00', new \DateTimeZone('UTC')));

        self::assertSame(['connexions' => 1, 'contacts' => 1, 'prospects' => 1], $purge);
        self::assertSame(['recent@exemple.ch'], array_column(BaseDeTest::lire('SELECT courriel_essaye FROM journal_connexion'), 'courriel_essaye'));
        self::assertSame(['recent@exemple.ch', 'avenir@exemple.ch'], array_column(BaseDeTest::lire('SELECT courriel FROM contact_site ORDER BY id'), 'courriel'));
        self::assertSame(['Fiche récente', 'Devenue cliente'], array_column(BaseDeTest::lire('SELECT entreprise FROM prospect ORDER BY id'), 'entreprise'));
        self::assertSame(0, BaseDeTest::compter('prospect_note'));
    }
}
