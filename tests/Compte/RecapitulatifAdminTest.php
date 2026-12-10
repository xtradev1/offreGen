<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Compte\RecapitulatifAdmin;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\DepotRecapitulatif;
use OffreGen\Donnees\Portee;
use OffreGen\Systeme\Messagerie;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Le récapitulatif de Xavier (registre D-0084). */
final class RecapitulatifAdminTest extends TestCase
{
    private const NB = "\u{00A0}";

    private Jeu $jeu;
    private MessagerieNotee $messagerie;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->messagerie = new MessagerieNotee();
    }

    private static function utc(string $quand): \DateTimeImmutable
    {
        return new \DateTimeImmutable($quand, new \DateTimeZone('UTC'));
    }

    private function recap(string $maintenantUtc, string $mode = 'jour'): RecapitulatifAdmin
    {
        $horloge = new MockClock($maintenantUtc, 'UTC');
        $courriels = new CourrielsAbonnement($this->messagerie, $horloge, 'Xavier', 'info@xtradev.ch', 'Dicta', 'https://dicta.test');
        return new RecapitulatifAdmin(new DepotRecapitulatif($this->jeu->base), $courriels, $horloge, $mode);
    }

    private function gratuit(int $id, string $quandUtc): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET compte_gratuit_le = '$quandUtc' WHERE id = $id");
    }

    /** Un abonnement Payrexx payé : la demande, puis le premier prélèvement. */
    private function abonne(int $artisan, string $quandUtc): int
    {
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($artisan)))->ouvrirPayrexx('solo', 'mois', self::utc($quandUtc));
        (new DepotPayrexx($this->jeu->base))->confirmerPremier($ligne['id'], 500 + $artisan, self::utc($quandUtc)->modify('+5 minutes'));
        return $ligne['id'];
    }

    private function evenement(string $cle, int $abonnement, string $objet, string $statut, string $resultat, string $quandUtc): void
    {
        $depot = new DepotPayrexx($this->jeu->base);
        $id = $depot->enregistrerEvenement($cle, ['objet' => $objet, 'id' => 1, 'statut' => $statut, 'reference' => null], $abonnement, self::utc($quandUtc));
        self::assertNotNull($id);
        $depot->noterResultat($id, $resultat);
    }

    public function testLaVeilleDeZurichEnUnCourriel(): void
    {
        // Mercredi 9 décembre, 7 h 05 à Zurich : la veille va du 7 décembre 23 h au 8 décembre 23 h en UTC.
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        $this->gratuit($this->jeu->b, '2026-12-07 22:59:59'); // le 7 à Zurich : pas dans la veille
        $demo = (new DepotArtisans($this->jeu->base))->creer('demo@exemple.ch', 'x', 'Démo', true, null, self::utc('2026-12-08 08:00:00'));
        $this->gratuit($demo, '2026-12-08 08:00:00');
        $this->abonne($this->jeu->a, '2026-12-08 09:00:00');
        $b = $this->abonne($this->jeu->b, '2026-11-08 09:00:00');
        $this->evenement('k1', $b, 'transaction', 'confirmed', 'renouvele', '2026-12-08 12:00:00');
        $this->evenement('k2', $b, 'subscription', 'cancelled', 'statut', '2026-12-08 13:00:00');
        $this->evenement('k3', $b, 'transaction', 'confirmed', 'rejoue', '2026-12-08 14:00:00');

        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();

        self::assertNotNull($contenu);
        self::assertSame('Dicta' . self::NB . ': 1 nouvel abonné (CHF' . self::NB . '44), 1 compte gratuit, 2 autres changements', $contenu['sujet']);
        self::assertSame('Le point du mardi 8 décembre', $contenu['titre']);
        self::assertSame([
            'Nouveaux abonnés' . self::NB . ':',
            '- Entreprise A, Solo au mois, CHF' . self::NB . '44, par carte',
            'Comptes gratuits' . self::NB . ':',
            '- Entreprise A (a@exemple.ch)',
            'Renouvelés' . self::NB . ':',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '44',
            'Renouvellement arrêté' . self::NB . ':',
            '- Entreprise B, Solo au mois, CHF' . self::NB . '44',
        ], $contenu['lignes']);
    }

    public function testLeCourrielPartAXavier(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertTrue($this->recap('2026-12-09 06:05:00')->envoyer());
        self::assertCount(1, $this->messagerie->recus);
        self::assertSame('info@xtradev.ch', $this->messagerie->recus[0][0]);
        self::assertStringContainsString('Entreprise A (a@exemple.ch)', $this->messagerie->recus[0][2]);
    }

    public function testRienDeNouveauRienNePart(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-01 10:00:00');
        self::assertFalse($this->recap('2026-12-09 06:05:00')->envoyer());
        self::assertSame([], $this->messagerie->recus);
    }

    public function testAucunCoupeLEnvoi(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertNull($this->recap('2026-12-09 06:05:00', 'aucun')->contenu());
    }

    public function testUnReglageInconnuVautJour(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        self::assertNotNull($this->recap('2026-12-09 06:05:00', 'mensuel')->contenu());
    }

    public function testLaSemainePartLeLundiEtCouvreSeptJours(): void
    {
        $this->gratuit($this->jeu->a, '2026-12-08 10:00:00');
        $this->gratuit($this->jeu->b, '2026-12-13 20:00:00');
        self::assertNull($this->recap('2026-12-09 06:05:00', 'semaine')->contenu());
        $contenu = $this->recap('2026-12-14 06:05:00', 'semaine')->contenu();
        self::assertNotNull($contenu);
        self::assertSame('Le point du 7 au 13 décembre', $contenu['titre']);
        self::assertSame('2 comptes gratuits.', $contenu['texte']);
    }

    /** Un compte qui avait déjà payé un abonnement n'est pas un nouvel abonné. */
    public function testUnAbonnementReprisNEstPasUnNouvelAbonne(): void
    {
        $ancien = $this->abonne($this->jeu->a, '2026-10-01 09:00:00');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', annule_le = '2026-11-01 09:00:00' WHERE id = $ancien");
        $this->abonne($this->jeu->a, '2026-12-08 09:00:00');
        $contenu = $this->recap('2026-12-09 06:05:00')->contenu();
        self::assertNotNull($contenu);
        self::assertSame('1 autre changement.', $contenu['texte']);
        self::assertSame('Abonnements repris' . self::NB . ':', $contenu['lignes'][0]);
    }
}

/** Les courriels envoyés, gardés pour le test. */
final class MessagerieNotee implements Messagerie
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    public array $recus = [];

    public function envoyer(string $destinataire, string $sujet, string $texte): void
    {
        $this->recus[] = [$destinataire, $sujet, $texte];
    }
}
