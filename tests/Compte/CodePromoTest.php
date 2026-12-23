<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\CodePromo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Les règles d'un code de promotion (registre D-0223, D-0338, D-0340). */
final class CodePromoTest extends TestCase
{
    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-12 10:00:00', new \DateTimeZone('Europe/Zurich'));
    }

    /**
     * @param array<string, mixed> $avec
     * @return array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null}
     */
    private static function code(array $avec = []): array
    {
        /** @var array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null} */
        return $avec + ['id' => 4, 'code' => 'NOEL', 'mois_pourcent' => 20, 'duree_mois' => 3, 'an_pourcent' => 10, 'cible' => CodePromo::TOUS, 'fin' => '2027-01-06', 'arrete_le' => null];
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function prix(): iterable
    {
        yield '20 % de 39 francs : 31.20' => [3900, 20, 3120];
        yield '10 % de 420 francs : 378' => [42000, 10, 37800];
        yield '31.21 font 31.20, en faveur du client' => [3121, 0, 3120];
        yield '33 % de 39 francs : 26.13 font 26.10' => [3900, 33, 2610];
        yield '100 % : rien à payer' => [3900, 100, 0];
    }

    #[DataProvider('prix')]
    public function testLePrixReduitEstArrondiACinqCentimesEnFaveurDuClient(int $centimes, int $pourcent, int $attendu): void
    {
        self::assertSame($attendu, CodePromo::reduit($centimes, $pourcent));
    }

    public function testUnCodeTapeEstRameneAuxMajusculesChiffresEtTirets(): void
    {
        self::assertSame('NOEL-27', CodePromo::propre("  noel-27 <!>\n"));
        self::assertSame(20, mb_strlen(CodePromo::propre(str_repeat('a', 40))));
    }

    public function testLaReductionSuitLeRythme(): void
    {
        self::assertSame(['code_id' => 4, 'montant' => 3120, 'normal' => 3900, 'periodes' => 3], CodePromo::reduction(self::code(), 'mois', 3900));
        self::assertSame(['code_id' => 4, 'montant' => 37800, 'normal' => 42000, 'periodes' => 1], CodePromo::reduction(self::code(), 'an', 42000));
        self::assertNull(CodePromo::reduction(self::code(['an_pourcent' => 0]), 'an', 42000), "sans réduction à l'année, la carte garde son prix");
    }

    public function testUnCodeVautJusquAuSoirDeSonDernierJour(): void
    {
        self::assertTrue(CodePromo::ouvert(self::code(['fin' => '2026-12-12']), self::maintenant()));
        self::assertFalse(CodePromo::ouvert(self::code(['fin' => '2026-12-11']), self::maintenant()));
        self::assertFalse(CodePromo::ouvert(self::code(['arrete_le' => '2026-12-10 09:00:00']), self::maintenant()));
    }

    public function testLesRefusSeDisentEnMotsPourLeClient(): void
    {
        $m = self::maintenant();
        self::assertNull(CodePromo::refus(self::code(), null, false, false, $m));
        // Un code inconnu : le même message que pour un code de parrainage refusé (D-0537).
        self::assertSame('Code non valable.', CodePromo::refus(null, null, false, false, $m));
        self::assertSame("Ce code n'est plus valable.", CodePromo::refus(self::code(['fin' => '2026-11-30']), null, false, false, $m));
        self::assertSame('Vous avez déjà utilisé ce code.', CodePromo::refus(self::code(), null, false, true, $m));
        self::assertSame('Ce code vaut pour un nouvel abonnement.', CodePromo::refus(self::code(['cible' => CodePromo::NOUVEAUX]), 'mois', true, false, $m));
        self::assertSame('Ce code vaut pour les abonnés.', CodePromo::refus(self::code(['cible' => CodePromo::ABONNES]), null, false, false, $m));
        self::assertNull(CodePromo::refus(self::code(['cible' => CodePromo::ABONNES]), 'mois', true, false, $m));
        self::assertSame('Ce code vaut pour le paiement au mois.', CodePromo::refus(self::code(['an_pourcent' => 0]), 'an', true, false, $m));
        self::assertNull(CodePromo::refus(self::code(['an_pourcent' => 0]), null, false, false, $m), 'le client choisit encore son rythme : le code est accepté');
    }

    public function testLeFormulaireDitTroisErreursAuPlus(): void
    {
        $bon = ['code' => 'PRINTEMPS', 'mois' => '25', 'duree' => '2', 'an' => '0', 'fin' => '2027-03-31', 'cible' => CodePromo::NOUVEAUX];
        self::assertSame([], CodePromo::erreurs($bon, false, self::maintenant()));
        self::assertSame(['code' => 'Ce code existe déjà.'], CodePromo::erreurs($bon, true, self::maintenant()));
        self::assertSame(['mois' => "Une réduction au mois ou à l'année."], CodePromo::erreurs(['mois' => '0'] + $bon, false, self::maintenant()));
        $faux = CodePromo::erreurs(['code' => '', 'mois' => '120', 'duree' => '0', 'an' => 'x', 'fin' => '2026-01-01', 'cible' => 'personne'], false, self::maintenant());
        self::assertCount(3, $faux);
        self::assertSame('Donnez un nom au code.', $faux['code']);
        self::assertSame('Choisissez une date à venir.', $faux['fin']);
    }
}
