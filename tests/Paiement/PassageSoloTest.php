<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\AlertesPayrexx;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\PrelevementPayrexx;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Passage d'Équipe à Solo (D-0432, D-0435) : l'échéance du passage se prélève au prix de Solo, sous le nom de Solo ; le
 * jour venu, l'abonnement devient Solo, les membres sont retirés et les invitations annulées.
 */
final class PassageSoloTest extends TestCase
{
    private Jeu $jeu;
    private DepotPayrexx $depot;
    private TraitementPayrexx $traitement;
    /** @var array<string, mixed> */
    private array $abonnement;
    /** @var list<array{verbe: string, url: string, corps: string}> */
    private array $appels = [];
    /** @var list<MockResponse> */
    private array $reponses = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->depot = new DepotPayrexx($this->jeu->base);
        $this->traitement = new TraitementPayrexx($this->depot, 'test', static function (): void {
        });
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('equipe', 'mois', self::a('2026-12-07 09:00:00'));
        // Équipe payé le 7 décembre, moyen enregistré ; la garantie est passée (premier paiement un mois plus tôt).
        self::assertSame('enregistre', $this->webhook(800, 'authorized', 7900));
        self::assertSame('ouvert', $this->webhook(801, 'confirmed', 7900, ['preAuthorizationId' => 800]));
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = '2026-11-07 09:05:00' WHERE id = " . $this->id());
        BaseDeTest::pdo()->exec("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le) VALUES
            ({$this->jeu->a}, 'noe@exemple.ch', 'Noé Essai', 'x', 'membre', '2026-12-08 09:00:00', '2026-12-08 09:30:00'),
            ({$this->jeu->a}, 'lea@exemple.ch', 'Léa Essai', NULL, 'invitee', '2026-12-09 09:00:00', NULL)");
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function id(): int
    {
        return (int) $this->abonnement['id'];
    }

    /** @param array<string, mixed> $champs */
    private function webhook(int $id, string $statut, int $montant, array $champs = []): string
    {
        $reference = 'test-' . $this->abonnement['numero'];
        return $this->traitement->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => $montant, 'referenceId' => $reference,
            'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => '4242']] + $champs],
            self::a('2026-12-07 09:05:00'));
    }

    private function prelevement(): PrelevementPayrexx
    {
        $http = new MockHttpClient(function (string $verbe, string $url, array $options): MockResponse {
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'corps' => (string) ($options['body'] ?? '')];
            return array_shift($this->reponses) ?? new MockResponse('{"status":"error","message":"plus de réponse prévue"}', ['http_code' => 500]);
        });
        $alertes = new AlertesPayrexx($this->depot, static function (): void {
        }, new NullLogger());
        return new PrelevementPayrexx($this->depot, new Payrexx($http, 'xtradev', 'cle'), $this->traitement, $alertes, 'test');
    }

    /** @return array<string, mixed> */
    private function ligne(): array
    {
        return BaseDeTest::ligne('SELECT * FROM abonnement WHERE id = ' . $this->id());
    }

    public function testLePassageSePreleveAuPrixDeSoloPuisSAppliqueLeJourVenu(): void
    {
        self::assertTrue($this->depot->programmerSolo($this->id(), '2027-01-07'));
        self::assertFalse($this->depot->programmerSolo($this->id(), '2027-01-07'), 'une seule fois');
        $this->reponses[] = new MockResponse((string) json_encode(['status' => 'success', 'data' => [['id' => 900, 'status' => 'confirmed', 'amount' => 3900,
            'referenceId' => 'test-' . $this->abonnement['numero'], 'invoice' => ['currency' => 'CHF']]]]));
        $prelevement = $this->prelevement();
        // 2027-01-04 00:30 à Zurich : 3 jours avant l'échéance du 7 janvier, au prix de Solo, sous le nom de Solo.
        self::assertSame(1, $prelevement->preleverTout(self::a('2027-01-03 23:30:00'))['demandes']);
        parse_str($this->appels[0]['corps'], $champs);
        self::assertSame('3900', $champs['amount']);
        self::assertIsString($champs['purpose']);
        self::assertStringContainsString('Solo', $champs['purpose']);
        $ligne = $this->ligne();
        self::assertSame('2027-02-07', $ligne['fin'], 'le paiement au prix de Solo renouvelle, il ne vaut pas « montant faux »');
        self::assertSame('equipe', $ligne['formule'], 'Équipe court jusqu\'au 7 janvier');
        self::assertSame('solo', BaseDeTest::ligne('SELECT formule FROM paiement_abonnement WHERE transaction_id = 900')['formule'], 'la facture dit Solo');
        self::assertFalse($this->depot->garderEquipe($this->id()), 'la période de Solo est prélevée : plus de retour');
        self::assertSame('membre', BaseDeTest::ligne("SELECT statut FROM personne WHERE nom = 'Noé Essai'")['statut']);

        // 2027-01-07 00:30 à Zurich : le jour du passage.
        $prelevement->preleverTout(self::a('2027-01-06 23:30:00'));
        $ligne = $this->ligne();
        self::assertSame(['solo', 3900, null], [$ligne['formule'], (int) $ligne['montant_centimes'], $ligne['passage_solo_le']]);
        $noe = BaseDeTest::ligne("SELECT statut, courriel, motif_retrait FROM personne WHERE nom = 'Noé Essai'");
        self::assertSame(['statut' => 'retiree', 'courriel' => null, 'motif_retrait' => 'solo'], $noe);
        self::assertSame('annulee', BaseDeTest::ligne("SELECT statut FROM personne WHERE nom = 'Léa Essai'")['statut']);
    }

    public function testGarderEquipeAnnuleLePassageAvantLePrelevement(): void
    {
        self::assertTrue($this->depot->programmerSolo($this->id(), '2027-01-07'));
        self::assertTrue($this->depot->garderEquipe($this->id()));
        self::assertNull($this->ligne()['passage_solo_le']);
        self::assertSame(0, $this->depot->appliquerPassagesSolo(self::a('2027-01-08 10:00:00')));
        self::assertSame('equipe', $this->ligne()['formule']);
    }

    public function testUnPaiementAuPrixDEquipeSurLEcheanceDuPassageEstUnMontantFaux(): void
    {
        self::assertTrue($this->depot->programmerSolo($this->id(), '2027-01-07'));
        self::assertSame('montant_faux', $this->webhook(901, 'confirmed', 7900));
        self::assertSame('renouvele', $this->webhook(902, 'confirmed', 3900));
    }
}
