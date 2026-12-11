<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Paiement\AccesPayrexx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Les règles d'accès d'un abonnement payé par Payrexx (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, B1 à B5, D2 ;
 * registre D-0043 à D-0045). Les heures sont en UTC, comme en base ; Zurich est à UTC+1 en hiver.
 */
final class AccesPayrexxTest extends TestCase
{
    /**
     * Un Solo au mois payé le 7 décembre : période du 7 décembre au 7 janvier, prélèvement suivant attendu le 7 janvier.
     *
     * @param array<string, mixed> $autre
     * @return array<string, mixed>
     */
    private static function abonnement(array $autre = []): array
    {
        return $autre + [
            'moyen' => 'payrexx', 'formule' => 'solo', 'rythme' => 'mois', 'statut' => 'paye',
            'debut' => '2026-12-07', 'fin' => '2027-01-07', 'echeance' => '2026-12-12', 'paye_le' => '2026-12-07 09:00:00',
            'payrexx_statut' => 'active', 'refuse_le' => null, 'nouvelle_le' => '2026-12-07 09:00:00', 'verifie_le' => null,
            'dictee_ouverte_jusqu_au' => null, 'dictee_fermee_le' => null, 'payrexx_panne' => 0, 'dictee_avant_paiement' => 0,
        ];
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function cas(): iterable
    {
        yield 'payé, dans la période' => [[], '2026-12-20 10:00:00', 'actif'];
        yield 'jamais payé : rien ne s\'ouvre (A4)' => [['statut' => 'attente', 'paye_le' => null, 'payrexx_statut' => null], '2026-12-07 09:05:00', 'attente'];
        yield 'Équipe jamais payée : pas de sursis non plus (D-0045)' => [['formule' => 'equipe', 'statut' => 'attente', 'paye_le' => null, 'payrexx_statut' => null], '2026-12-07 09:05:00', 'attente'];
        yield 'échéance passée sans nouvelle : personne n\'est bloqué (B1, D-0043)' => [[], '2027-01-12 10:00:00', 'actif'];
        yield 'Solo refusé : bloqué dès la seconde (B3)' => [['refuse_le' => '2027-01-07 02:00:00'], '2027-01-07 02:00:01', 'refuse'];
        yield 'Équipe refusée : sursis à 47 h 59' => [['formule' => 'equipe', 'refuse_le' => '2027-01-07 02:00:00'], '2027-01-09 01:59:59', 'sursis'];
        yield 'Équipe refusée : bloquée à 48 h' => [['formule' => 'equipe', 'refuse_le' => '2027-01-07 02:00:00'], '2027-01-09 02:00:00', 'refuse'];
        yield 'renouvellement arrêté : ouvert jusqu\'au bout de la période' => [['payrexx_statut' => 'in_notice'], '2027-01-07 22:00:00', 'actif'];
        yield 'renouvellement arrêté : fini le lendemain, sans attente (D-0044)' => [['payrexx_statut' => 'in_notice'], '2027-01-07 23:00:00', 'termine'];
        yield 'résilié : même règle' => [['payrexx_statut' => 'cancelled'], '2027-01-08 10:00:00', 'termine'];
        yield 'abandonné par Payrexx après un refus : reste refusé' => [['payrexx_statut' => 'failed', 'refuse_le' => '2027-01-07 02:00:00'], '2027-01-08 10:00:00', 'refuse'];
        yield 'annulé dans Dicta' => [['statut' => 'annule'], '2026-12-20 10:00:00', 'annule'];
        yield 'Xavier ouvre la dictée jusqu\'au 15 janvier (D2)' => [['refuse_le' => '2027-01-07 02:00:00', 'dictee_ouverte_jusqu_au' => '2027-01-15'], '2027-01-15 20:00:00', 'actif'];
        yield 'la dérogation finie, le refus revient' => [['refuse_le' => '2027-01-07 02:00:00', 'dictee_ouverte_jusqu_au' => '2027-01-15'], '2027-01-15 23:30:00', 'refuse'];
        yield 'Xavier ferme la dictée (D2)' => [['dictee_fermee_le' => '2027-01-12 10:00:00'], '2027-01-12 10:00:01', 'ferme'];
        yield 'Payrexx en panne : un refus ne bloque personne (D2)' => [['refuse_le' => '2027-01-07 02:00:00', 'payrexx_panne' => 1], '2027-01-08 10:00:00', 'actif'];
        yield 'la panne ne rouvre pas une dictée fermée par Xavier' => [['dictee_fermee_le' => '2027-01-12 10:00:00', 'payrexx_panne' => 1], '2027-01-12 11:00:00', 'ferme'];
    }

    /** @param array<string, mixed> $autre */
    #[DataProvider('cas')]
    public function testLEtat(array $autre, string $maintenant, string $attendu): void
    {
        self::assertSame($attendu, AccesPayrexx::etat(self::abonnement($autre), self::a($maintenant)));
    }

    /** Un abonnement par QR-facture garde exactement sa règle : Abonnement::etat ne délègue qu'au moyen payrexx. */
    public function testUnAbonnementQrGardeSaRegle(): void
    {
        $qr = ['statut' => 'attente', 'fin' => '2027-01-07', 'echeance' => '2026-12-12', 'dictee_avant_paiement' => 1];
        self::assertSame('actif', Abonnement::etat($qr, self::a('2026-12-10 10:00:00')));
        self::assertSame('retard', Abonnement::etat($qr, self::a('2026-12-13 10:00:00')));
        self::assertSame('retard', Abonnement::etat($qr + ['moyen' => 'qr'], self::a('2026-12-13 10:00:00')));
        self::assertSame('actif', Abonnement::etat(self::abonnement(), self::a('2027-01-12 10:00:00')), 'un abonnement Payrexx passe par AccesPayrexx');
    }

    /** SPEC B4 : 24 heures après le jour de l'échéance sans prélèvement, Dicta questionne Payrexx, au plus une fois par heure. */
    public function testQuandQuestionnerPayrexx(): void
    {
        self::assertFalse(AccesPayrexx::aVerifier(self::abonnement(), self::a('2027-01-07 22:59:59')), 'le jour de l\'échéance');
        self::assertTrue(AccesPayrexx::aVerifier(self::abonnement(), self::a('2027-01-07 23:00:00')), '24 heures après le début du 7 janvier à Zurich');
        self::assertFalse(AccesPayrexx::aVerifier(self::abonnement(['verifie_le' => '2027-01-08 09:30:00']), self::a('2027-01-08 10:00:00')), 'déjà questionné dans l\'heure');
        self::assertTrue(AccesPayrexx::aVerifier(self::abonnement(['verifie_le' => '2027-01-08 09:00:00']), self::a('2027-01-08 10:00:00')));
        self::assertFalse(AccesPayrexx::aVerifier(self::abonnement(['refuse_le' => '2027-01-07 02:00:00']), self::a('2027-01-09 10:00:00')), 'un refus est une nouvelle');
        self::assertFalse(AccesPayrexx::aVerifier(self::abonnement(['payrexx_statut' => 'in_notice']), self::a('2027-01-09 10:00:00')), 'rien n\'est attendu');
        self::assertFalse(AccesPayrexx::aVerifier(self::abonnement(['statut' => 'attente', 'paye_le' => null]), self::a('2027-01-09 10:00:00')));
    }

    public function testLaFinDuSursis(): void
    {
        self::assertNull(AccesPayrexx::finDuSursis(self::abonnement(['refuse_le' => '2027-01-07 02:00:00'])), 'Solo : aucun sursis');
        self::assertEquals(self::a('2027-01-09 02:00:00'), AccesPayrexx::finDuSursis(self::abonnement(['formule' => 'equipe', 'refuse_le' => '2027-01-07 02:00:00'])));
        self::assertNull(AccesPayrexx::finDuSursis(self::abonnement(['formule' => 'equipe'])), 'pas de refus');
    }

    /** D-0041 et SPEC B3 : Équipe, 100 offres et 2 jours ; Solo, 25 offres et aucun jour. */
    public function testLesReglagesDesFormules(): void
    {
        self::assertSame([25, 0], [Abonnement::offres('solo'), Abonnement::graceJours('solo')]);
        self::assertSame([100, 2], [Abonnement::offres('equipe'), Abonnement::graceJours('equipe')]);
    }
}
