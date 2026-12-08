<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/**
 * Les abonnements Payrexx en base (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 3).
 */
final class DepotPayrexxTest extends TestCase
{
    private Jeu $jeu;
    private DepotPayrexx $depot;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->depot = new DepotPayrexx($this->jeu->base);
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /** @return array<string, mixed> */
    private function ouvrir(int $artisan = 0, string $quand = '2026-12-07 09:00:00'): array
    {
        return (new DepotAbonnements($this->jeu->base, new Portee($artisan === 0 ? $this->jeu->a : $artisan)))->ouvrirPayrexx('solo', 'mois', self::a($quand));
    }

    /** @return array<string, mixed> */
    private static function ligne(int $id): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE id = $id");
    }

    public function testOuvrirPoseUnAbonnementPayrexxEnAttenteSansReferenceQr(): void
    {
        $a = $this->ouvrir();
        self::assertSame(['payrexx', 'attente', null], [$a['moyen'], $a['statut'], $a['reference']]);
        self::assertMatchesRegularExpression('/^DICTA-2026-\d{4}$/', $a['numero']);
        self::assertSame((int) $a['id'], $this->depot->parNumero($a['numero'])['id'] ?? null);
    }

    /** Page abandonnée chez Payrexx : la tentative suivante annule l'ancienne au lieu de buter sur « un abonnement court ». */
    public function testUneTentativeJamaisPayeeSeRemplace(): void
    {
        $premiere = $this->ouvrir();
        $seconde = $this->ouvrir(quand: '2026-12-07 09:10:00');
        self::assertNotSame($premiere['id'], $seconde['id']);
        self::assertSame('annule', self::ligne((int) $premiere['id'])['statut']);
        // Payée, elle ne se remplace plus.
        self::assertTrue($this->depot->confirmerPremier((int) $seconde['id'], 77, self::a('2026-12-07 09:12:00')));
        $this->expectException(\DomainException::class);
        $this->ouvrir(quand: '2026-12-07 09:20:00');
    }

    public function testLePremierPaiementOuvreLaPeriodeUneSeuleFois(): void
    {
        $id = (int) $this->ouvrir()['id'];
        self::assertTrue($this->depot->confirmerPremier($id, 77, self::a('2026-12-08 11:00:00')));
        self::assertFalse($this->depot->confirmerPremier($id, 77, self::a('2026-12-08 11:05:00')), 'rejoué');
        $l = self::ligne($id);
        self::assertSame(['paye', '2026-12-08 11:00:00', '2026-12-08', '2027-01-08', 77, 'active'],
            [$l['statut'], $l['paye_le'], $l['debut'], $l['fin'], (int) $l['payrexx_abonnement_id'], $l['payrexx_statut']]);
        self::assertSame($id, $this->depot->parAbonnementPayrexx(77)['id'] ?? null);
    }

    public function testLeRenouvellementAvanceLaPeriodeEtEffaceLeRefus(): void
    {
        $id = (int) $this->ouvrir()['id'];
        $this->depot->confirmerPremier($id, 77, self::a('2026-12-07 09:00:00'));
        $this->depot->refuser($id, self::a('2027-01-07 02:00:00'));
        $this->depot->refuser($id, self::a('2027-01-08 02:00:00'));
        self::assertSame('2027-01-07 02:00:00', self::ligne($id)['refuse_le'], 'le premier refus reste : le délai d\'Équipe ne s\'allonge pas');
        $this->depot->renouveler($id, self::a('2027-01-08 15:00:00'));
        $l = self::ligne($id);
        self::assertSame(['2027-01-07', '2027-02-07', null, '2026-12-07 09:00:00'], [$l['debut'], $l['fin'], $l['refuse_le'], $l['paye_le']],
            'payé le lendemain, la période part quand même de l\'échéance (D-0067) ; paye_le garde le premier paiement (garantie)');
        // Payé plus d'une période après l'échéance : la période part du paiement.
        $this->depot->renouveler($id, self::a('2027-04-20 10:00:00'));
        self::assertSame('2027-04-20', self::ligne($id)['debut']);
    }

    public function testUnEvenementNeSeNoteQuUneFois(): void
    {
        $resume = ['objet' => 'transaction', 'id' => 5, 'statut' => 'confirmed', 'reference' => 'test-DICTA-2026-0001'];
        $premier = $this->depot->enregistrerEvenement(str_repeat('a', 64), $resume, null, self::a('2026-12-07 09:00:00'));
        self::assertNotNull($premier);
        self::assertNull($this->depot->enregistrerEvenement(str_repeat('a', 64), $resume, null, self::a('2026-12-07 09:01:00')));
        $this->depot->noterResultat($premier, 'ouvert');
        self::assertSame('ouvert', BaseDeTest::ligne("SELECT resultat FROM payrexx_evenement WHERE id = $premier")['resultat']);
    }

    /** Une QR-facture n'est jamais touchée par le dépôt de Payrexx. */
    public function testUneQrFactureEstHorsDAtteinte(): void
    {
        $qr = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->b)))->ouvrir('solo', 'mois', self::a('2026-12-07 09:00:00'), '');
        self::assertNull($this->depot->parNumero($qr['numero']));
        self::assertFalse($this->depot->confirmerPremier((int) $qr['id'], 1, self::a('2026-12-07 10:00:00')));
        $this->depot->refuser((int) $qr['id'], self::a('2026-12-07 10:00:00'));
        self::assertNull(self::ligne((int) $qr['id'])['refuse_le']);
    }
}
