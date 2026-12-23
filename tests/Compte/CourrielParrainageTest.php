<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Compte\Parrainage;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Systeme\Messagerie;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le courriel au parrain, le jour où son mois est acquis (docs/plans/2026-12-19_parrainage/PLAN.md, lot 10 ; SPEC P5).
 * Textes proposés sur la maquette, pas encore validés par Xavier (Q6). B est le parrain, A le filleul.
 */
final class CourrielParrainageTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private Conteneur $c;
    private int $transaction = 100;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur(new MockClock('2026-12-01 09:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule'] + $this->dossiers->env());
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'KRCH42' WHERE id = {$this->jeu->b}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function abonner(int $artisan, string $quand, ?int $parrain = null): void
    {
        $t = self::a($quand);
        $ab = $this->c->abonnements(new Portee($artisan))->ouvrirPayrexx('solo', 'mois', $t, false,
            $parrain === null ? null : Parrainage::reductionFilleul(Abonnement::montant('solo', 'mois'), 'mois'), null,
            $parrain === null ? null : ['id' => $parrain, 'nature' => Parrainage::PARRAIN]);
        $reference = $this->c->prefixePayrexx() . '-' . $ab['numero'];
        $jeton = ++$this->transaction;
        foreach ([[$jeton, 'authorized', []], [++$this->transaction, 'confirmed', ['preAuthorizationId' => $jeton]]] as [$id, $statut, $plus]) {
            $this->c->traitementPayrexx()->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => $ab['montant_centimes'], 'referenceId' => $reference,
                'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => (string) (1000 + $artisan % 9000)]] + $plus], $t);
        }
    }

    /** @return list<string> les courriels partis à cette adresse : le sujet décodé, puis le texte */
    private function courriels(string $adresse): array
    {
        $recus = [];
        foreach ($this->dossiers->courriels() as $f) {
            $brut = (string) file_get_contents($f);
            if (preg_match('/^To: ' . preg_quote($adresse, '/') . '\r$/m', $brut) !== 1) {
                continue;
            }
            preg_match('/^Subject: =\?UTF-8\?B\?(.+)\?=\r$/m', $brut, $s);
            $recus[] = base64_decode($s[1] ?? '') . "\n" . str_replace("\u{00A0}", ' ', $brut);
        }
        return $recus;
    }

    public function testLeParrainRecoitUnCourrielQuandSonFilleulAPayeSonDeuxiemeMois(): void
    {
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', $this->jeu->b);
        $this->c->prelevementPayrexx()->preleverTout(self::a('2026-12-31 10:00:00'));
        $avant = count(array_filter($this->courriels('b@exemple.ch'), static fn (string $c): bool => str_contains($c, 'moitié prix')));
        self::assertSame(0, $avant, 'rien avant le deuxième paiement du filleul');

        $this->c->prelevementPayrexx()->preleverTout(self::a('2027-01-09 10:00:00'));
        $acquis = array_values(array_filter($this->courriels('b@exemple.ch'), static fn (string $c): bool => str_starts_with($c, "Votre prochain mois est à moitié prix\n")));
        self::assertCount(1, $acquis);
        foreach (['Entreprise A continue avec Dicta.', 'Merci de nous avoir recommandés.', 'Votre code : KRCH42', '/reglages/parrainage', 'Ouvrir Dicta'] as $attendu) {
            self::assertStringContainsString($attendu, $acquis[0], $attendu);
        }
        self::assertDoesNotMatchRegularExpression('/[\x{2014}\x{2013}]/u', $acquis[0]);
        // Le filleul ne reçoit rien de ce courriel.
        self::assertSame([], array_filter($this->courriels('a@exemple.ch'), static fn (string $c): bool => str_contains($c, 'recommandés')));
    }

    /** Le titre suit la situation du parrain : à l'année, un mois offert ; sans abonnement, le mois l'attend. */
    public function testLeTitreSuitLaSituationDuParrain(): void
    {
        $messagerie = new class implements Messagerie {
            /** @var list<array{0: string, 1: string, 2: string}> */
            public array $recus = [];

            public function envoyer(string $destinataire, string $sujet, string $texte): void
            {
                $this->recus[] = [$destinataire, $sujet, $texte];
            }
        };
        $courriels = new CourrielsAbonnement($messagerie, new MockClock('2027-01-09 10:00:00', 'UTC'), 'Xavier', 'info@xtradev.ch', 'Dicta', 'https://dicta.test');
        $courriels->envoyerMoisAcquis('b@exemple.ch', 'Entreprise A', 'KRCH42', 'an');
        $courriels->envoyerMoisAcquis('b@exemple.ch', 'Entreprise A', 'KRCH42', 'gratuit');
        $courriels->envoyerMoisAcquis('b@exemple.ch', 'Entreprise A', 'KRCH42', 'mois');
        self::assertSame(['Un mois vous est offert', 'Un mois à moitié prix vous attend', 'Votre prochain mois est à moitié prix'], array_column($messagerie->recus, 1));
        self::assertStringContainsString('https://dicta.test/reglages/parrainage', $messagerie->recus[0][2]);
    }
}
