<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le droit de dicter d'un compte gratuit abonné par Payrexx (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 2 ;
 * SPEC A4, B1 à B5, D2). Le compte A a fait ses 5 offres gratuites ; son abonnement Payrexx est posé en base comme le
 * webhook le laissera (lots 3 et 4).
 */
final class DroitDeDicterPayrexxTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private int $abonnement;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-20 10:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        $this->dicter(4, '2026-12-01 09:00:00');
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))
            ->ouvrir('solo', 'mois', new \DateTimeImmutable('2026-12-07 09:00:00', new \DateTimeZone('UTC')), '');
        $this->abonnement = (int) $ligne['id'];
        $this->poser("moyen = 'payrexx', statut = 'paye', paye_le = '2026-12-07 09:00:00', payrexx_abonnement_id = 77, payrexx_statut = 'active'");
    }

    private function poser(string $sql): void
    {
        BaseDeTest::pdo()->exec("UPDATE abonnement SET $sql WHERE id = {$this->abonnement}");
    }

    private function dicter(int $nombre, string $quand): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < $nombre; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable($quand, new \DateTimeZone('UTC')));
        }
    }

    /** @return array{0: bool, 1: string|null, 2: string|null} ouvert, motif, phrase */
    private function droit(): array
    {
        $n = new Navigateur(Monde::conteneur($this->horloge));
        $d = $n->c->droitDeDicter()->pour($this->jeu->a);
        return [$d['ouvert'], $d['motif'], $d['refus'] === null ? null : str_replace("\u{00A0}", ' ', $d['refus'])];
    }

    public function testPayeDansLaPeriodeLeCompteDicte(): void
    {
        self::assertSame([true, null, null], $this->droit());
    }

    public function testJamaisPayeLaDicteeResteFermee(): void
    {
        $this->poser("statut = 'attente', paye_le = NULL, payrexx_statut = NULL, demande_le = '2026-12-20 09:45:00'");
        self::assertSame([false, 'attente', 'Paiement en cours de confirmation.'], $this->droit());
        // Revue justesse du 8 décembre, 4 : 30 minutes sans webhook, la tentative ne compte plus (offres gratuites faites).
        $this->horloge->modify('2026-12-20 10:16:00');
        self::assertSame([false, 'gratuit'], array_slice($this->droit(), 0, 2));
    }

    /** D-0066 : Équipe refusée, pendant le délai de grâce, 10 offres au plus (10 % de 100), puis la dictée attend le paiement. */
    public function testLeDelaiDeGraceDonneDixPourCent(): void
    {
        $this->poser("formule = 'equipe', refuse_le = '2027-01-07 03:00:00'");
        $this->horloge->modify('2027-01-08 10:00:00');
        self::assertSame([true, null, null], $this->droit());
        $this->dicter(10, '2027-01-07 12:00:00');
        self::assertSame([false, 'refuse'], array_slice($this->droit(), 0, 2));
        self::assertSame(10, \OffreGen\Compte\DroitDeDicter::offresDeGrace('equipe'));
        self::assertSame(2, \OffreGen\Compte\DroitDeDicter::offresDeGrace('solo'));
    }

    /** Revue justesse du 8 décembre, 2 : échéance passée sans nouvelle, le compteur continue depuis l'échéance. */
    public function testAuDelaDeLEcheanceLeCompteurContinue(): void
    {
        $this->horloge->modify('2027-01-20 10:00:00');
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 20; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2027-01-15 09:00:00', new \DateTimeZone('UTC')));
        }
        self::assertSame([false, 'quota'], array_slice($this->droit(), 0, 2));
    }

    /** B1, D-0043 : l'échéance du 7 janvier passée de cinq jours, sans nouvelle de Payrexx, personne n'est bloqué. */
    public function testSansNouvelleDePayrexxPersonneNEstBloque(): void
    {
        $this->horloge->modify('2027-01-12 10:00:00');
        self::assertSame([true, null, null], $this->droit());
    }

    public function testSoloRefuseEstBloqueToutDeSuite(): void
    {
        $this->horloge->modify('2027-01-07 03:00:00');
        $this->poser("refuse_le = '2027-01-07 02:59:00'");
        self::assertSame([false, 'refuse', 'Paiement refusé. La dictée est fermée, vos offres restent accessibles.'], $this->droit());
    }

    public function testPayrexxEnPanneUnRefusNeBloquePersonne(): void
    {
        $this->horloge->modify('2027-01-07 03:00:00');
        $this->poser("refuse_le = '2027-01-07 02:59:00'");
        BaseDeTest::pdo()->exec("UPDATE interrupteur SET allume = 1 WHERE nom = 'payrexx_panne'");
        self::assertSame([true, null, null], $this->droit());
    }

    /** D-0100 : « Fermer la dictée » coupe tout de suite, même s'il reste des offres gratuites. */
    public function testFermerCoupeMemeAvecDesOffresGratuites(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 50, dictee_fermee_le = '2026-12-20 09:00:00' WHERE id = {$this->jeu->a}");
        $this->poser("statut = 'attente', paye_le = NULL, demande_le = '2026-12-20 08:00:00'");
        self::assertSame([false, 'ferme'], array_slice($this->droit(), 0, 2));
        BaseDeTest::pdo()->exec("UPDATE artisan SET dictee_fermee_le = NULL WHERE id = {$this->jeu->a}");
        self::assertSame([true, null], array_slice($this->droit(), 0, 2));
    }

    public function testXavierFermeOuOuvreLaDictee(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET dictee_fermee_le = '2026-12-20 09:00:00' WHERE id = {$this->jeu->a}");
        self::assertSame([false, 'ferme', 'La dictée est fermée. Vos offres restent accessibles.'], $this->droit());
        BaseDeTest::pdo()->exec("UPDATE artisan SET dictee_fermee_le = NULL, dictee_ouverte_jusqu_au = '2027-01-15' WHERE id = {$this->jeu->a}");
        $this->poser("refuse_le = '2027-01-07 02:59:00'");
        $this->horloge->modify('2027-01-10 10:00:00');
        self::assertSame([true, null, null], $this->droit());
    }

    /** Payrexx renouvelle seul : au quota, la phrase dit quand le compteur repart, pas une fin d'abonnement. */
    public function testAuQuotaLeCompteurRepartAuProchainPrelevement(): void
    {
        $this->dicter(20, '2026-12-10 09:00:00');
        [$ouvert, $motif, $phrase] = $this->droit();
        self::assertSame([false, 'quota'], [$ouvert, $motif]);
        self::assertStringContainsString('Le compteur repart le 7 janvier', (string) $phrase);
    }
}
