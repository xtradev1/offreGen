<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\MoisGratuit;
use PHPUnit\Framework\TestCase;

/**
 * Les règles de l'abonnement (docs/plans/2026-12-06_parcours-achat/SPEC.md, section A) : période de date à date,
 * échéance, état, fenêtre mensuelle du quota. Dates au calendrier de Zurich.
 */
final class AbonnementTest extends TestCase
{
    private static function utc(string $quand): \DateTimeImmutable
    {
        return new \DateTimeImmutable($quand, new \DateTimeZone('UTC'));
    }

    /** @return array{statut: string, rythme: string, debut: string, fin: string, echeance: string, demande_le: string, dictee_avant_paiement: int} */
    private static function abonnement(string $rythme, string $debut, string $statut = Abonnement::ATTENTE): array
    {
        $periode = Abonnement::periode($rythme, new \DateTimeImmutable($debut . ' 12:00', new \DateTimeZone('Europe/Zurich')));
        return ['statut' => $statut, 'rythme' => $rythme, 'debut' => $periode['debut']->format('Y-m-d'), 'fin' => $periode['fin']->format('Y-m-d'),
            'echeance' => Abonnement::echeance(new \DateTimeImmutable($debut . ' 12:00', new \DateTimeZone('Europe/Zurich')))->format('Y-m-d'),
            'demande_le' => $debut . ' 11:00:00', 'dictee_avant_paiement' => 1];
    }

    public function testLaPeriodeVaDeDateADateAuMoisCommeLeMoisGratuit(): void
    {
        foreach (['2026-12-06', '2027-01-31', '2027-01-30', '2028-01-31', '2026-11-24', '2027-03-31'] as $jour) {
            $debut = new \DateTimeImmutable($jour . ' 09:00', new \DateTimeZone('Europe/Zurich'));
            $p = Abonnement::periode('mois', $debut);
            self::assertSame($jour, $p['debut']->format('Y-m-d'));
            self::assertSame(MoisGratuit::fin($debut)->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('Y-m-d'), $p['fin']->format('Y-m-d'), "Même fin de mois que MoisGratuit pour $jour");
        }
        self::assertSame('2027-02-28', Abonnement::periode('mois', new \DateTimeImmutable('2027-01-31 09:00', new \DateTimeZone('Europe/Zurich')))['fin']->format('Y-m-d'));
    }

    public function testLaPeriodeALAnneeFinitLeMemeJourUnAnPlusTard(): void
    {
        $zurich = new \DateTimeZone('Europe/Zurich');
        self::assertSame('2027-12-06', Abonnement::periode('an', new \DateTimeImmutable('2026-12-06 09:00', $zurich))['fin']->format('Y-m-d'));
        self::assertSame('2029-02-28', Abonnement::periode('an', new \DateTimeImmutable('2028-02-29 09:00', $zurich))['fin']->format('Y-m-d'), 'Un 29 février devient le 28.');
    }

    /**
     * Registre D-0177 : renouvelé, l'abonnement revient au jour du premier paiement, ramené au dernier jour des mois
     * courts (comme Stripe) ; il ne glisse pas du 31 au 28 pour toujours.
     */
    public function testLaPeriodeRenouveleeRevientAuJourDuPremierPaiement(): void
    {
        $z = new \DateTimeZone('Europe/Zurich');
        $suite = static function (string $rythme, string $ancre, string $debut) use ($z): string {
            return Abonnement::periodeAncree($rythme, new \DateTimeImmutable($ancre . ' 10:00', $z), new \DateTimeImmutable($debut, $z))['fin']->format('Y-m-d');
        };
        self::assertSame('2027-03-31', $suite('mois', '2027-01-31', '2027-02-28'), 'Du 28 février, retour au 31 mars.');
        self::assertSame('2027-04-30', $suite('mois', '2027-01-31', '2027-03-31'));
        self::assertSame('2027-05-31', $suite('mois', '2027-01-31', '2027-04-30'));
        self::assertSame('2028-02-29', $suite('mois', '2028-01-31', '2028-01-31'), 'Année bissextile : le 29 février.');
        self::assertSame('2028-03-30', $suite('mois', '2028-01-30', '2028-02-29'));
        self::assertSame('2027-01-31', $suite('mois', '2026-12-31', '2026-12-31'), "Changement d'année.");
        self::assertSame('2027-02-28', $suite('mois', '2026-12-31', '2027-01-31'));
        self::assertSame('2027-03-31', $suite('mois', '2027-01-31', '2027-03-03'), 'Payrexx passé le 3 mars : fin au 31 mars, pas au 3 avril.');
        self::assertSame('2027-01-09', $suite('mois', '2026-12-09', '2026-12-09'), 'Jour ordinaire : rien ne change.');
        self::assertSame('2029-02-28', $suite('an', '2028-02-29', '2028-02-29'));
        self::assertSame('2030-02-28', $suite('an', '2028-02-29', '2029-02-28'));
    }

    /** 23 h 30 à Zurich le 6 décembre, c'est encore le 6 : la période et l'échéance suivent le calendrier suisse. */
    public function testLeJourEstCeluiDeZurich(): void
    {
        $tard = self::utc('2026-12-06 22:30:00');
        self::assertSame('2026-12-06', Abonnement::periode('mois', $tard)['debut']->format('Y-m-d'));
        self::assertSame('2026-12-11', Abonnement::echeance($tard)->format('Y-m-d'));
        self::assertSame('2026-12-12', Abonnement::echeance(self::utc('2026-12-06 23:30:00'))->format('Y-m-d'), 'Minuit passé à Zurich : le 7, échéance le 12.');
    }

    public function testUnRythmeInconnuEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Abonnement::periode('semaine', self::utc('2026-12-06 10:00:00'));
    }

    public function testLeMontantVientDeLaFormule(): void
    {
        self::assertSame(3900, Abonnement::montant('solo', 'mois'));
        self::assertSame(42000, Abonnement::montant('solo', 'an'));
        // Comptes Équipe : Équipe se prend en ligne (D-0308 : 79 par mois, 852 par an).
        self::assertSame([7900, 85200], [Abonnement::montant('equipe', 'mois'), Abonnement::montant('equipe', 'an')]);
        $this->expectException(\InvalidArgumentException::class);
        Abonnement::montant('sur_mesure', 'mois');
    }

    public function testEnAttenteLeCompteEstAbonneJusquALEcheanceIncluse(): void
    {
        $a = self::abonnement('mois', '2026-12-06');
        self::assertSame('2026-12-11', $a['echeance']);
        self::assertSame('actif', Abonnement::etat($a, self::utc('2026-12-06 10:00:00')));
        self::assertSame('actif', Abonnement::etat($a, self::utc('2026-12-11 22:59:00')), 'Le 11 à 23 h 59 à Zurich.');
        self::assertSame('retard', Abonnement::etat($a, self::utc('2026-12-11 23:00:00')), 'Le 12 à minuit à Zurich.');
    }

    /**
     * Revue du 6 décembre, correction 1 : la dictée avant paiement ne s'accorde qu'une fois par compte. Un abonnement
     * demandé après un autre resté sans paiement attend son paiement : en retard dès la demande, actif une fois payé.
     */
    public function testSansDicteeAvantPaiementLAttenteEstEnRetardDesLaDemande(): void
    {
        $a = ['dictee_avant_paiement' => 0] + self::abonnement('mois', '2026-12-06');
        self::assertSame('retard', Abonnement::etat($a, self::utc('2026-12-06 10:00:00')));
        self::assertSame('retard', Abonnement::etat($a, self::utc('2026-12-10 10:00:00')), 'Avant l\'échéance aussi.');
        self::assertSame('actif', Abonnement::etat(['statut' => Abonnement::PAYE] + $a, self::utc('2026-12-06 10:00:00')), 'Payé : la dictée s\'ouvre.');
        self::assertSame('termine', Abonnement::etat($a, self::utc('2027-01-07 10:00:00')));
        self::assertSame('annule', Abonnement::etat(['statut' => Abonnement::ANNULE] + $a, self::utc('2026-12-07 10:00:00')));
    }

    public function testPayeIlCourtJusquALaFinIncluseDeLaPeriode(): void
    {
        $a = self::abonnement('mois', '2026-12-06', Abonnement::PAYE);
        self::assertSame('2027-01-06', $a['fin']);
        self::assertSame('actif', Abonnement::etat($a, self::utc('2026-12-30 10:00:00')));
        self::assertSame('actif', Abonnement::etat($a, self::utc('2027-01-06 22:59:00')));
        self::assertSame('termine', Abonnement::etat($a, self::utc('2027-01-06 23:00:00')));
    }

    public function testAnnuleOuTermineLEmportent(): void
    {
        self::assertSame('annule', Abonnement::etat(self::abonnement('mois', '2026-12-06', Abonnement::ANNULE), self::utc('2026-12-07 10:00:00')));
        self::assertSame('termine', Abonnement::etat(self::abonnement('mois', '2026-12-06'), self::utc('2027-02-01 10:00:00')), 'Impayé et fini : terminé, pas en retard.');
    }

    public function testAuMoisLaFenetreEstToutLaPeriode(): void
    {
        $a = self::abonnement('mois', '2026-12-06');
        foreach (['2026-12-06 10:00:00', '2027-01-06 20:00:00'] as $quand) {
            $f = Abonnement::fenetreDuMois($a, self::utc($quand));
            self::assertSame(['2026-12-06', '2027-01-07'], [$f['debut']->format('Y-m-d'), $f['suivante']->format('Y-m-d')], "Le dernier jour ne rouvre pas 20 offres ($quand).");
        }
    }

    public function testALAnneeLaFenetreRepartChaqueMoisALaDateDuDebut(): void
    {
        $a = self::abonnement('an', '2027-01-31');
        $fenetre = static function (string $quand) use ($a): array {
            $f = Abonnement::fenetreDuMois($a, self::utc($quand));
            return [$f['debut']->format('Y-m-d'), $f['suivante']->format('Y-m-d')];
        };
        self::assertSame(['2027-01-31', '2027-02-28'], $fenetre('2027-02-01 10:00:00'));
        self::assertSame(['2027-02-28', '2027-03-31'], $fenetre('2027-03-01 10:00:00'), 'Le 31 retombe au 28 février, puis revient au 31 mars.');
        self::assertSame(['2027-03-31', '2027-04-30'], $fenetre('2027-04-29 10:00:00'));
        self::assertSame(['2027-12-31', '2028-02-01'], $fenetre('2028-01-31 10:00:00'), 'La dernière fenêtre garde le jour de fin.');
        $debut = Abonnement::fenetreDuMois($a, self::utc('2027-02-01 10:00:00'))['debut'];
        self::assertSame(['Europe/Zurich', '00:00'], [$debut->getTimezone()->getName(), $debut->format('H:i')], 'Minuit de Zurich.');
    }

    /**
     * Dates en clair, comme Formats::dateLongue (SPEC, textes du lot QR-facture : « 16 décembre ») ; avec l'année quand
     * elle n'est pas l'année en cours à Zurich (revue du 6 décembre, correction 8 : « jusqu'au 6 décembre 2027 »).
     */
    public function testLesDatesEtLesPrixEnClair(): void
    {
        $decembre = self::utc('2026-12-06 10:00:00');
        self::assertSame('16 décembre', Abonnement::dateEnClair('2026-12-16', $decembre));
        self::assertSame('1er janvier 2027', Abonnement::dateEnClair('2027-01-01', $decembre));
        self::assertSame('6 décembre 2027', Abonnement::dateEnClair('2027-12-06', $decembre));
        self::assertSame('1er janvier', Abonnement::dateEnClair('2027-01-01', self::utc('2027-01-01 10:00:00')));
        self::assertSame('31 décembre 2026', Abonnement::dateEnClair('2026-12-31', self::utc('2026-12-31 23:30:00')), 'Déjà le 1er janvier 2027 à Zurich.');
        self::assertSame('6 décembre', Abonnement::dateEnClair(new \DateTimeImmutable('2026-12-05 23:30:00', new \DateTimeZone('UTC')), $decembre), 'Le jour de Zurich.');
        self::assertSame("CHF\u{00A0}39", Abonnement::prix(3900));
        self::assertSame("CHF\u{00A0}420", Abonnement::prix(42000));
    }
}
