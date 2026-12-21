<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\Parrainage;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Http\ReserveAuTitulaire;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * La rubrique « Parrainage » des réglages (docs/plans/2026-12-19_parrainage/PLAN.md, lot 7 ; maquette validée le
 * 21 décembre 2026, D-0536 ; SPEC P1, P12) : le code du compte, son lien, ses filleuls avec leur état, les mois à venir.
 * A est le parrain. Du filleul, le parrain ne lit que le nom de l'entreprise.
 */
final class ReglagesParrainageTest extends TestCase
{
    private Jeu $jeu;
    private int $numero = 100;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        // Jeu ne vide pas les codes de promotion : un code laissé par un autre test passerait avant un code de parrainage.
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'PEHN7K' WHERE id = {$this->jeu->a}");
    }

    private function connecte(string $courriel = 'a@exemple.ch'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2027-01-15 09:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule', 'APP_URL' => 'https://dicta.test']));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    private function rubrique(Navigateur $n): string
    {
        $r = $n->get('/reglages/parrainage');
        self::assertSame(200, $r->getStatusCode());
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', (string) $r->getContent()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
    }

    /** Un abonnement payé par Payrexx, qui court jusqu'au 1er du mois (ou de l'année) suivant. */
    private function abonnement(int $artisan, string $rythme = 'mois', string $plus = ''): int
    {
        $numero = 'DICTA-TEST-' . ++$this->numero;
        $fin = $rythme === 'an' ? '2027-12-01' : '2027-02-01';
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen, payrexx_statut)
            VALUES ($artisan, 'solo', '$rythme', " . ($rythme === 'an' ? 42000 : 3900) . ", '$numero', '2027-01-01 09:00:00', '2027-01-01', '$fin', '2027-01-06', 'paye', '2027-01-01 09:05:00', 'payrexx', " . ($plus === '' ? "'active'" : "'$plus'") . ')');
        return (int) BaseDeTest::pdo()->lastInsertId();
    }

    /** Un filleul de A : son compte, son abonnement, son parrainage. $confirme : la date où il a payé son deuxième mois. */
    private function filleul(string $nom, ?string $confirme, string $statutPayrexx = ''): int
    {
        $id = (new DepotArtisans($this->jeu->base))->creer($nom . '@exemple.ch', 'x', 'Entreprise ' . strtoupper($nom), false, null, $this->jeu->maintenant);
        $ab = $this->abonnement($id, 'mois', $statutPayrexx);
        BaseDeTest::pdo()->exec("INSERT INTO parrainage (filleul_id, parrain_id, nature, code, abonnement_id, paye_le, confirme_le)
            VALUES ($id, {$this->jeu->a}, 'parrain', 'PEHN7K', $ab, '2027-01-01 09:05:00', " . ($confirme === null ? 'NULL' : "'$confirme'") . ')');
        return $id;
    }

    public function testLeTitulaireVoitSonCodeSonLienEtAucunFilleul(): void
    {
        $n = $this->connecte();
        $page = $this->rubrique($n);
        foreach (['Parrainage', 'PEHN7K', 'Copier le lien', str_replace("\u{00A0}", ' ', Parrainage::PHRASE_MOIS), "Aucun filleul pour l'instant."] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        // La rubrique est dans la liste des réglages, avec le code pour résumé.
        $liste = (string) $n->get('/reglages/courriels')->getContent();
        self::assertStringContainsString('href="/reglages/parrainage"', $liste);
        self::assertStringContainsString('Code PEHN7K', $liste);
    }

    public function testLeCodeSeCreeALaPremiereVisite(): void
    {
        self::assertNull(BaseDeTest::ligne("SELECT code_parrainage FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage']);
        $page = $this->rubrique($this->connecte('b@exemple.ch'));
        $code = (string) BaseDeTest::ligne("SELECT code_parrainage FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage'];
        self::assertTrue(Parrainage::forme($code), $code);
        self::assertStringContainsString($code, $page);
    }

    public function testLesFilleulsEtLeurEtat(): void
    {
        $this->abonnement($this->jeu->a);
        $this->filleul('c', '2027-01-10 09:00:00');
        $this->filleul('d', null);
        $this->filleul('e', null, 'cancelled');
        $n = $this->connecte();
        $page = $this->rubrique($n);
        foreach (['Entreprise C Acquis', 'Entreprise D En attente', 'Entreprise E Sans suite', '1 mois à moitié prix à venir.'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        // SPEC P12 : du filleul, rien d'autre que le nom de son entreprise.
        $html = (string) $n->get('/reglages/parrainage')->getContent();
        foreach (['c@exemple.ch', 'd@exemple.ch', 'DICTA-TEST'] as $interdit) {
            self::assertStringNotContainsString($interdit, $html, $interdit);
        }
    }

    /**
     * Maquette validée le 21 décembre 2026 : l'écran Abonnement d'un parrain dont le mois est posé dit le prochain
     * paiement réduit, puis « Ensuite : CHF 39 ». « Prix réduit encore 1 fois » reste la phrase des codes de promotion.
     */
    public function testLEcranAbonnementDitLeMoisPose(): void
    {
        $ab = $this->abonnement($this->jeu->a);
        $filleul = $this->filleul('c', '2027-01-10 09:00:00');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET montant_centimes = 1950, prix_normal_centimes = 3900, reduit_restant = 1 WHERE id = $ab");
        BaseDeTest::pdo()->exec("UPDATE parrainage SET pose_abonnement_id = $ab WHERE filleul_id = $filleul");
        $r = $this->connecte()->get('/abonnement');
        self::assertSame(200, $r->getStatusCode());
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', (string) $r->getContent()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $page = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
        self::assertStringContainsString('CHF 19.50', $page);
        self::assertStringContainsString('Ensuite : CHF 39', $page);
        self::assertStringNotContainsString('Prix réduit encore', $page);
        // Témoin : la même réduction venue d'un code de promotion garde sa phrase.
        BaseDeTest::pdo()->exec("UPDATE parrainage SET pose_abonnement_id = NULL WHERE filleul_id = $filleul");
        self::assertStringContainsString('Prix réduit encore 1', (string) $this->connecte()->get('/abonnement')->getContent());
    }

    public function testUnCompteGratuitLitQueSonMoisLAttend(): void
    {
        $this->filleul('c', '2027-01-10 09:00:00');
        $page = $this->rubrique($this->connecte());
        self::assertStringContainsString('1 mois à moitié prix vous attend.', $page);
        self::assertStringNotContainsString('à venir', $page);
    }

    public function testUnParrainALAnneeLitSesMoisOfferts(): void
    {
        $this->abonnement($this->jeu->a, 'an');
        $this->filleul('c', '2027-01-10 09:00:00');
        $page = $this->rubrique($this->connecte());
        self::assertStringContainsString(str_replace("\u{00A0}", ' ', Parrainage::PHRASE_AN), $page);
        self::assertStringContainsString('1 mois offert sur votre prochaine année.', $page);
        $this->filleul('d', '2027-01-12 09:00:00');
        self::assertStringContainsString('2 mois offerts sur votre prochaine année.', $this->rubrique($this->connecte()));
    }

    /** D-0528 : un commercial reçoit sa prime, pas de mois : sa phrase ne promet que l'avantage du filleul. */
    public function testUnCommercialLitSaProprePhrase(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->a}");
        $page = $this->rubrique($this->connecte());
        self::assertStringContainsString(Parrainage::PHRASE_COMMERCIAL, $page);
        self::assertStringNotContainsString('Vous payez chacun', $page);
    }

    /** Le code est celui de l'entreprise : la route est réservée au titulaire ; une démonstration n'a pas de code. */
    public function testReserveeAuTitulaireEtFermeeAuxDemonstrations(): void
    {
        self::assertTrue(ReserveAuTitulaire::route('reglages_parrainage'));
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1 WHERE id = {$this->jeu->b}");
        self::assertSame(404, $this->connecte('b@exemple.ch')->get('/reglages/parrainage')->getStatusCode());
    }
}
