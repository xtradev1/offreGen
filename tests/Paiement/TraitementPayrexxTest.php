<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/**
 * Ce qu'un webhook signé change (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 4 ; SPEC A4, A5, B2, B3, B5, E2).
 * La forme des corps suit la doc de Payrexx ; elle reste à confirmer par les essais C1 et C3 (PLAN, décision fragile 2).
 */
final class TraitementPayrexxTest extends TestCase
{
    private Jeu $jeu;
    private TraitementPayrexx $traitement;
    private int $oublis = 0;
    /** @var array<string, mixed> */
    private array $abonnement;
    /** @var list<array{string, string}> les alertes à Xavier : sorte, détail */
    private array $alertes = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->traitement = new TraitementPayrexx(new DepotPayrexx($this->jeu->base), 'test', function (): void {
            $this->oublis++;
        });
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:00:00'));
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function reference(): string
    {
        return 'test-' . $this->abonnement['numero'];
    }

    /** @return array<mixed> */
    private function transaction(int $id, string $statut, ?string $reference = null, ?int $abonnement = 77): array
    {
        return ['transaction' => ['id' => $id, 'status' => $statut, 'amount' => 3900, 'invoice' => ['referenceId' => $reference ?? $this->reference(), 'currency' => 'CHF'],
            'subscription' => $abonnement === null ? null : ['id' => $abonnement]]];
    }

    /** @return array<string, mixed> */
    private function ligne(): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . (int) $this->abonnement['id']);
    }

    /**
     * @param list<array{string, int, int|null}> $avis rempli à chaque avis demandé : sorte, abonnement, transaction
     */
    private function traitementQuiAvertit(array &$avis): TraitementPayrexx
    {
        return new TraitementPayrexx(new DepotPayrexx($this->jeu->base), 'test', static function (): void {
        }, null, null, static function (string $sorte, int $abonnement, ?int $transaction) use (&$avis): void {
            $avis[] = [$sorte, $abonnement, $transaction];
        });
    }

    /**
     * @param array<array-key, mixed> $avis
     * @return array{int, mixed} le nombre d'avis et le dernier
     */
    private static function etat(array $avis): array
    {
        return [count($avis), $avis === [] ? null : $avis[array_key_last($avis)]];
    }

    /** Registre D-0268 : un courriel au client par événement, jamais deux pour le même. */
    public function testLesAvisAuClientSuiventLesPaiements(): void
    {
        $avis = [];
        $traitement = $this->traitementQuiAvertit($avis);
        $id = (int) $this->abonnement['id'];
        $suivant = static fn (int $tx, string $statut): array => ['transaction' => ['id' => $tx, 'status' => $statut, 'amount' => 3900, 'subscription' => ['id' => 77]]];

        $traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame([1, ['ouvert', $id, 1001]], self::etat($avis));
        $traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:03:00'));
        self::assertSame(1, self::etat($avis)[0], 'un webhook rejoué n\'avertit pas deux fois');

        $traitement->traiter($suivant(1002, 'confirmed'), self::a('2027-01-07 03:10:00'));
        self::assertSame([2, ['renouvele', $id, 1002]], self::etat($avis));

        $traitement->traiter($suivant(1003, 'declined'), self::a('2027-02-07 03:10:00'));
        self::assertSame([3, ['refuse', $id, 1003]], self::etat($avis));
        $traitement->traiter($suivant(1004, 'failed'), self::a('2027-02-08 03:10:00'));
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'overdue']], self::a('2027-02-08 04:00:00'));
        self::assertSame(3, self::etat($avis)[0], 'les tentatives suivantes de Payrexx n\'avertissent plus');

        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2027-02-09 04:00:00'));
        self::assertSame(3, self::etat($avis)[0], 'un abonnement refusé puis résilié n\'a pas « arrêté son renouvellement »');
    }

    /** Résilié chez Payrexx (par Xavier) : le client reçoit « renouvellement arrêté », une fois. */
    public function testLaResiliationChezPayrexxAvertitUneFois(): void
    {
        $avis = [];
        $traitement = $this->traitementQuiAvertit($avis);
        $id = (int) $this->abonnement['id'];
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2026-12-07 09:01:00'));
        self::assertSame(0, self::etat($avis)[0], 'un abonnement jamais payé n\'avertit pas');

        $traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'active']], self::a('2026-12-08 09:00:00'));
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2026-12-20 10:00:00'));
        self::assertSame([2, ['arrete', $id, null]], self::etat($avis));
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2026-12-21 10:00:00'));
        self::assertSame(2, self::etat($avis)[0], 'le même statut, renvoyé un autre jour, n\'avertit plus');
    }

    /** L'artisan arrête lui-même : Dicta note « cancelled » avant le webhook, qui n'avertit donc pas une seconde fois. */
    public function testLArretNoteParDictaNEstPasAnnonceDeuxFois(): void
    {
        $avis = [];
        $traitement = $this->traitementQuiAvertit($avis);
        $depot = new DepotPayrexx($this->jeu->base);
        $traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertTrue($depot->noterStatut((int) $this->abonnement['id'], 'cancelled', self::a('2026-12-20 10:00:00')), 'premier à noter l\'arrêt');
        self::assertFalse($depot->noterStatut((int) $this->abonnement['id'], 'cancelled', self::a('2026-12-20 10:00:01')));
        $traitement->traiter(['subscription' => ['id' => 77, 'status' => 'cancelled']], self::a('2026-12-20 10:00:02'));
        self::assertSame([1, ['ouvert', (int) $this->abonnement['id'], 1001]], self::etat($avis));
    }

    public function testLePremierPaiementOuvreLaDictee(): void
    {
        self::assertSame('ouvert', $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00')));
        $l = $this->ligne();
        self::assertSame(['paye', '2026-12-07 09:02:00', 77], [$l['statut'], $l['paye_le'], (int) $l['payrexx_abonnement_id']]);
        self::assertSame(1, $this->oublis, 'le droit de dicter est recalculé');
    }

    /** Registre D-0228 : chaque prélèvement confirmé laisse de quoi faire sa facture, une seule fois. */
    public function testChaquePrelevementConfirmeLaisseSaFacture(): void
    {
        $premier = $this->transaction(1001, 'confirmed');
        $premier['transaction']['payment'] = ['brand' => 'visa', 'cardLast4' => '4242'];
        $this->traitement->traiter($premier, self::a('2026-12-07 09:02:00'));
        $this->traitement->traiter($premier, self::a('2026-12-07 09:03:00'));
        $suivant = ['transaction' => ['id' => 1002, 'status' => 'confirmed', 'amount' => 3900, 'subscription' => ['id' => 77], 'payment' => ['brand' => 'twint', 'cardLast4' => '0000']]];
        $this->traitement->traiter($suivant, self::a('2027-01-07 03:10:00'));
        $numero = $this->abonnement['numero'];
        $requete = BaseDeTest::pdo()->query('SELECT numero, transaction_id, montant_centimes, paye_le, debut, fin, marque, fin_carte FROM paiement_abonnement ORDER BY id');
        self::assertNotFalse($requete);
        /** @var list<array<string, mixed>> $lignes */
        $lignes = $requete->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame([
            ['transaction_id' => 1001, 'montant_centimes' => 3900, 'numero' => $numero, 'paye_le' => '2026-12-07 09:02:00', 'debut' => '2026-12-07', 'fin' => '2027-01-07', 'marque' => 'visa', 'fin_carte' => '4242'],
            ['transaction_id' => 1002, 'montant_centimes' => 3900, 'numero' => $numero . '-02', 'paye_le' => '2027-01-07 03:10:00', 'debut' => '2027-01-07', 'fin' => '2027-02-07', 'marque' => 'twint', 'fin_carte' => null],
        ], array_map(static fn (array $l): array => ['transaction_id' => (int) $l['transaction_id'], 'montant_centimes' => (int) $l['montant_centimes']] + $l,
            $lignes));
    }

    /** Un paiement refusé ou d'un autre montant ne fait aucune facture. */
    public function testUnPaiementQuiNOuvreRienNeFaitPasDeFacture(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'declined'), self::a('2026-12-07 09:02:00'));
        $faux = $this->transaction(1003, 'confirmed');
        $faux['transaction']['amount'] = 100;
        self::assertSame('montant_faux', $this->traitement->traiter($faux, self::a('2026-12-07 09:04:00')));
        self::assertSame(0, BaseDeTest::compter('paiement_abonnement'));
    }

    /** SPEC A5 : Payrexx renvoie le même webhook ; il ne compte qu'une fois. */
    public function testUnWebhookRejoueNeCompteQuUneFois(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame('rejoue', $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:03:00')));
        self::assertSame(1, BaseDeTest::compter('payrexx_evenement'));
        self::assertSame('2026-12-07', $this->ligne()['debut']);
    }

    /** A4 : un premier paiement refusé ne change rien ; l'abonnement attend toujours. */
    public function testUnPremierPaiementRefuseNOuvreRien(): void
    {
        self::assertSame('premier_refuse', $this->traitement->traiter($this->transaction(1001, 'declined'), self::a('2026-12-07 09:02:00')));
        self::assertSame(['attente', null], [$this->ligne()['statut'], $this->ligne()['refuse_le']]);
        self::assertSame(0, $this->oublis);
    }

    /** B2 : le prélèvement suivant, retrouvé par l'identifiant de l'abonnement Payrexx, ouvre une nouvelle période. */
    public function testLeRenouvellementOuvreUneNouvellePeriode(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        $sansReference = ['transaction' => ['id' => 1002, 'status' => 'confirmed', 'amount' => 3900, 'subscription' => ['id' => 77]]];
        self::assertSame('renouvele', $this->traitement->traiter($sansReference, self::a('2027-01-07 03:10:00')));
        self::assertSame(['2027-01-07', '2027-02-07'], [$this->ligne()['debut'], $this->ligne()['fin']]);
    }

    /** B3 : un prélèvement refusé au renouvellement date le refus ; le suivant, réussi, l'efface. */
    public function testUnRefusPuisUnPaiementReussi(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame('refuse', $this->traitement->traiter($this->transaction(1002, 'declined'), self::a('2027-01-07 03:10:00')));
        self::assertSame('2027-01-07 03:10:00', $this->ligne()['refuse_le']);
        self::assertSame('renouvele', $this->traitement->traiter($this->transaction(1003, 'confirmed'), self::a('2027-01-08 03:10:00')));
        self::assertNull($this->ligne()['refuse_le']);
    }

    /** B3 et B5 : les statuts de l'abonnement ; overdue vaut refus, in_notice se note seulement. */
    public function testLesStatutsDeLAbonnement(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame('statut', $this->traitement->traiter(['subscription' => ['id' => 77, 'status' => 'in_notice']], self::a('2026-12-20 10:00:00')));
        self::assertSame(['in_notice', null], [$this->ligne()['payrexx_statut'], $this->ligne()['refuse_le']]);
        self::assertSame('refuse', $this->traitement->traiter(['subscription' => ['id' => 77, 'status' => 'overdue']], self::a('2027-01-07 04:00:00')));
        self::assertSame(['overdue', '2027-01-07 04:00:00'], [$this->ligne()['payrexx_statut'], $this->ligne()['refuse_le']]);
        self::assertSame('failed', $this->traitement->traiter(['subscription' => ['id' => 77, 'status' => 'failed']], self::a('2027-01-09 04:00:00')));
        self::assertSame('2027-01-07 04:00:00', $this->ligne()['refuse_le'], 'le premier refus reste');
    }

    /** Revue sécurité du 8 décembre, 2 : un paiement d'un autre montant, d'une autre devise ou sans montant n'ouvre rien. */
    public function testUnPaiementDUnAutreMontantNOuvreRien(): void
    {
        $faux = $this->transaction(1001, 'confirmed');
        $faux['transaction']['amount'] = 100;
        self::assertSame('montant_faux', $this->traitement->traiter($faux, self::a('2026-12-07 09:02:00')));
        $devise = $this->transaction(1002, 'confirmed');
        $devise['transaction']['invoice']['currency'] = 'EUR';
        self::assertSame('montant_faux', $this->traitement->traiter($devise, self::a('2026-12-07 09:02:00')));
        $sans = $this->transaction(1003, 'confirmed');
        unset($sans['transaction']['amount']);
        self::assertSame('montant_faux', $this->traitement->traiter($sans, self::a('2026-12-07 09:02:00')));
        self::assertSame('attente', $this->ligne()['statut']);
    }

    /** Revue justesse du 8 décembre, 1 : un refus reçu avant l'échéance (tentative dépassée, renvoi tardif) ne bloque pas. */
    public function testUnRefusEnRetardNeBloquePas(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame('note', $this->traitement->traiter($this->transaction(1000, 'declined'), self::a('2026-12-07 09:05:00')));
        self::assertNull($this->ligne()['refuse_le']);
    }

    /** Revue du 8 décembre, 3 : un second « overdue », un autre mois, n'est pas un rejeu. */
    public function testUnSecondRetardUnAutreMoisEstTraite(): void
    {
        $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00'));
        self::assertSame('refuse', $this->traitement->traiter(['subscription' => ['id' => 77, 'status' => 'overdue']], self::a('2027-01-07 04:00:00')));
        self::assertSame('renouvele', $this->traitement->traiter($this->transaction(1002, 'confirmed'), self::a('2027-01-08 04:00:00')));
        self::assertSame('refuse', $this->traitement->traiter(['subscription' => ['id' => 77, 'status' => 'overdue']], self::a('2027-02-08 04:00:00')));
        self::assertSame('2027-02-08 04:00:00', $this->ligne()['refuse_le']);
    }

    /** E2 : la référence d'un autre site, ou celle de l'essai de bin/payrexx, ne touche à rien. */
    public function testUnAutrePrefixeEstIgnore(): void
    {
        self::assertSame('autre_site', $this->traitement->traiter($this->transaction(1001, 'confirmed', 'dicta-' . $this->abonnement['numero']), self::a('2026-12-07 09:02:00')));
        self::assertSame('autre_site', $this->traitement->traiter($this->transaction(1002, 'confirmed', 'essai-mois-2026-12-07'), self::a('2026-12-07 09:02:00')));
        self::assertSame('attente', $this->ligne()['statut']);
        self::assertSame(0, $this->oublis);
    }

    /**
     * Une transaction comme celles reçues le 9 décembre : l'objet subscription porte valid_until et paymentInterval.
     *
     * @return array<mixed>
     */
    private function avecCalendrier(int $id, ?string $jusquAu, string $intervalle = 'P1M'): array
    {
        $t = $this->transaction($id, 'confirmed');
        $t['transaction']['subscription'] = ['id' => 77, 'status' => 'active', 'paymentInterval' => $intervalle] + ($jusquAu === null ? [] : ['valid_until' => $jusquAu]);
        return $t;
    }

    /** Un traitement dont les alertes à Xavier sont gardées dans $this->alertes. */
    private function traitementQuiAlerte(?string $intervalleTest = null): TraitementPayrexx
    {
        return new TraitementPayrexx(new DepotPayrexx($this->jeu->base), 'test', static function (): void {
        }, function (string $sorte, string $detail): void {
            $this->alertes[] = [$sorte, $detail];
        }, $intervalleTest);
    }

    /** Registre D-0177 : la fin de la période est le jour du prochain prélèvement donné par Payrexx. */
    public function testLePremierPaiementPrendLaDateDePayrexx(): void
    {
        $t = $this->traitementQuiAlerte();
        self::assertSame('ouvert', $t->traiter($this->avecCalendrier(1001, '2027-01-07'), self::a('2026-12-07 09:02:00')));
        self::assertSame(['2026-12-07', '2027-01-07'], [$this->ligne()['debut'], $this->ligne()['fin']]);
        self::assertSame([], $this->alertes);
    }

    /** D-0177 : Payrexx annonce deux mois au lieu d'un ; rien ne bloque, Dicta suit Payrexx, Xavier est alerté. */
    public function testUneDateDePayrexxEloigneeAlerteSansBloquer(): void
    {
        $t = $this->traitementQuiAlerte();
        self::assertSame('ouvert', $t->traiter($this->avecCalendrier(1001, '2027-02-07'), self::a('2026-12-07 09:02:00')));
        self::assertSame(['paye', '2027-02-07'], [$this->ligne()['statut'], $this->ligne()['fin']]);
        self::assertCount(1, $this->alertes);
        self::assertSame('date', $this->alertes[0][0]);
        self::assertStringContainsString($this->abonnement['numero'], $this->alertes[0][1]);
        self::assertStringContainsString('07.02.2027 chez Payrexx, Dicta l\'attendait le 07.01.2027 (31 jours', $this->alertes[0][1]);
    }

    /** D-0177 : un autre rythme chez Payrexx, ou pas de date du tout, alerte aussi ; sans date, Dicta compte seul. */
    public function testUnRythmeInattenduOuUneDateAbsenteAlertent(): void
    {
        $t = $this->traitementQuiAlerte();
        self::assertSame('ouvert', $t->traiter($this->avecCalendrier(1001, null, 'P2M'), self::a('2026-12-07 09:02:00')));
        self::assertSame('2027-01-07', $this->ligne()['fin']);
        self::assertSame('date', $this->alertes[0][0]);
        self::assertStringContainsString('rythme P2M chez Payrexx au lieu de P1M', $this->alertes[0][1]);
        self::assertStringContainsString('ne donne pas la date du prochain prélèvement', $this->alertes[0][1]);
    }

    /** L'essai au jour (PAYREXX_INTERVALLE_TEST) s'écarte exprès : la date de Payrexx est prise, sans alerte. */
    public function testLEssaiAuJourNAlertePas(): void
    {
        $t = $this->traitementQuiAlerte('P1D');
        self::assertSame('ouvert', $t->traiter($this->avecCalendrier(1001, '2026-12-08', 'P1D'), self::a('2026-12-07 09:02:00')));
        self::assertSame('2026-12-08', $this->ligne()['fin']);
        self::assertSame([], $this->alertes);
    }

    /**
     * Fins de mois, sur quatre prélèvements : pris le 31 janvier, Payrexx annonce le 28 février ; chaque renouvellement
     * porte encore le jour en cours (relevé du 9 décembre). Dicta revient au 31 dès que le mois l'a.
     */
    public function testLesFinsDeMoisSuiventLeJourDuPremierPaiement(): void
    {
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2027-01-31 09:00:00'));
        $t = $this->traitementQuiAlerte();
        $t->traiter($this->avecCalendrier(2001, '2027-02-28'), self::a('2027-01-31 09:02:00'));
        self::assertSame(['2027-01-31', '2027-02-28'], [$this->ligne()['debut'], $this->ligne()['fin']]);
        $suite = [[2002, '2027-02-28', '2027-03-31'], [2003, '2027-03-31', '2027-04-30'], [2004, '2027-04-30', '2027-05-31']];
        foreach ($suite as [$id, $jour, $fin]) {
            self::assertSame('renouvele', $t->traiter($this->avecCalendrier($id, $jour), self::a($jour . ' 00:45:00')));
            self::assertSame([$jour, $fin], [$this->ligne()['debut'], $this->ligne()['fin']], "Prélevé le $jour");
        }
        self::assertSame([], $this->alertes);
    }

    /**
     * Si Payrexx compte comme PHP (31 janvier + 1 mois = 3 mars, puis 3 avril) : 3 jours d'écart à chaque fois, tolérés ;
     * Dicta suit chaque prélèvement de Payrexx. Un écart d'une semaine, lui, alerte.
     */
    public function testPayrexxAuTroisMarsEstTolerePuisUneSemaineAlerte(): void
    {
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2027-01-31 09:00:00'));
        $t = $this->traitementQuiAlerte();
        $t->traiter($this->avecCalendrier(3001, '2027-03-03'), self::a('2027-01-31 09:02:00'));
        self::assertSame('2027-03-03', $this->ligne()['fin']);
        self::assertSame([], $this->alertes, '3 jours : toléré');
        $t->traiter($this->avecCalendrier(3002, '2027-03-03'), self::a('2027-03-03 00:45:00'));
        self::assertSame(['2027-03-03', '2027-03-31'], [$this->ligne()['debut'], $this->ligne()['fin']]);
        self::assertSame([], $this->alertes);
        $t->traiter($this->avecCalendrier(3003, '2027-04-03'), self::a('2027-04-03 00:45:00'));
        self::assertSame(['2027-04-03', '2027-04-30'], [$this->ligne()['debut'], $this->ligne()['fin']], 'Dicta suit le prélèvement de Payrexx');
        self::assertSame([], $this->alertes, '3 avril contre 31 mars : toléré');
        $t->traiter($this->avecCalendrier(3004, '2027-05-07'), self::a('2027-05-07 00:45:00'));
        self::assertSame(['2027-05-07', '2027-05-31'], [$this->ligne()['debut'], $this->ligne()['fin']]);
        self::assertCount(1, $this->alertes);
        self::assertStringContainsString('07.05.2027 chez Payrexx, Dicta l\'attendait le 30.04.2027 (7 jours', $this->derniereAlerte());
    }

    /** Le détail de la dernière alerte, vide s'il n'y en a pas (lu à part : l'analyse statique croit la liste vide après un assertSame([])). */
    private function derniereAlerte(): string
    {
        return $this->alertes === [] ? '' : $this->alertes[array_key_last($this->alertes)][1];
    }

    public function testUneReferenceInconnueEstNoteeSansRienChanger(): void
    {
        self::assertSame('inconnu', $this->traitement->traiter($this->transaction(1001, 'confirmed', 'test-DICTA-2026-9999', null), self::a('2026-12-07 09:02:00')));
        self::assertSame('inconnu', BaseDeTest::ligne('SELECT resultat FROM payrexx_evenement')['resultat']);
        self::assertSame('attente', $this->ligne()['statut']);
    }
}
