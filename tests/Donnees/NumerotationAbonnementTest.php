<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Donnees\DepotAbonnements;
use PHPUnit\Framework\TestCase;

/**
 * La numérotation des factures d'abonnement (DepotAbonnements::ouvrir) réessaie quand deux demandes se croisent : le
 * même numéro refusé par l'index unique (1062), ou l'interblocage que MariaDB tranche en annulant l'une des deux
 * transactions (1213 ; revue du 6 décembre, correction 10). Toute autre erreur remonte.
 */
final class NumerotationAbonnementTest extends TestCase
{
    private static function erreur(int $code): \PDOException
    {
        $e = new \PDOException("Erreur $code");
        $e->errorInfo = ['40001', $code, "Erreur $code"];
        return $e;
    }

    public function testLeDoublonEtLInterblocageSeReessaient(): void
    {
        self::assertTrue(DepotAbonnements::aReessayer(self::erreur(1062)));
        self::assertTrue(DepotAbonnements::aReessayer(self::erreur(1213)));
    }

    public function testUneAutreErreurRemonte(): void
    {
        self::assertFalse(DepotAbonnements::aReessayer(self::erreur(1205)), 'Attente de verrou dépassée : pas un croisement.');
        self::assertFalse(DepotAbonnements::aReessayer(self::erreur(1146)));
        self::assertFalse(DepotAbonnements::aReessayer(new \PDOException('sans code')));
    }
}
