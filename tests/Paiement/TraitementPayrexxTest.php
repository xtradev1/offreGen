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
        return ['transaction' => ['id' => $id, 'status' => $statut, 'amount' => 4400, 'invoice' => ['referenceId' => $reference ?? $this->reference(), 'currency' => 'CHF'],
            'subscription' => $abonnement === null ? null : ['id' => $abonnement]]];
    }

    /** @return array<string, mixed> */
    private function ligne(): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . (int) $this->abonnement['id']);
    }

    public function testLePremierPaiementOuvreLaDictee(): void
    {
        self::assertSame('ouvert', $this->traitement->traiter($this->transaction(1001, 'confirmed'), self::a('2026-12-07 09:02:00')));
        $l = $this->ligne();
        self::assertSame(['paye', '2026-12-07 09:02:00', 77], [$l['statut'], $l['paye_le'], (int) $l['payrexx_abonnement_id']]);
        self::assertSame(1, $this->oublis, 'le droit de dicter est recalculé');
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
        $sansReference = ['transaction' => ['id' => 1002, 'status' => 'confirmed', 'amount' => 4400, 'subscription' => ['id' => 77]]];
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

    public function testUneReferenceInconnueEstNoteeSansRienChanger(): void
    {
        self::assertSame('inconnu', $this->traitement->traiter($this->transaction(1001, 'confirmed', 'test-DICTA-2026-9999', null), self::a('2026-12-07 09:02:00')));
        self::assertSame('inconnu', BaseDeTest::ligne('SELECT resultat FROM payrexx_evenement')['resultat']);
        self::assertSame('attente', $this->ligne()['statut']);
    }
}
