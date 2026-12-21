<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * L'isolation du parrainage (docs/plans/2026-12-19_parrainage/PLAN.md, lot 12 ; SPEC P12, P13) : par les routes neuves,
 * un compte ne lit ni ne change rien d'un autre. A et B sont deux parrains ; C est le filleul de B.
 */
final class IsolationParrainageTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private int $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        // Jeu ne vide pas les codes de promotion : un code laissé par un autre test passerait avant un code de parrainage.
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
        $this->horloge = new MockClock('2027-01-15 09:00:00', 'UTC');
        $pdo = BaseDeTest::pdo();
        $pdo->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        $pdo->exec("UPDATE artisan SET code_parrainage = 'PEHN7K' WHERE id = {$this->jeu->a}");
        $pdo->exec("UPDATE artisan SET code_parrainage = 'KRCH42' WHERE id = {$this->jeu->b}");
        $this->c = (new DepotArtisans($this->jeu->base))->creer('c@exemple.ch', (string) password_hash(Jeu::MOT_DE_PASSE, PASSWORD_ARGON2ID), 'Menuiserie Cuenat', false, null, $this->jeu->maintenant);
        $pdo->exec("UPDATE artisan SET offres_max = 5, reglages_faits_le = '2026-11-01 08:00:00' WHERE id = {$this->c}");
        $pdo->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen, payrexx_statut)
            VALUES ({$this->c}, 'solo', 'mois', 3900, 'DICTA-TEST-501', '2027-01-01 09:00:00', '2027-01-01', '2027-02-01', '2027-01-06', 'paye', '2027-01-01 09:05:00', 'payrexx', 'active')");
        $ab = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO parrainage (filleul_id, parrain_id, nature, code, abonnement_id, paye_le, confirme_le)
            VALUES ({$this->c}, {$this->jeu->b}, 'parrain', 'KRCH42', $ab, '2027-01-01 09:05:00', '2027-01-10 09:00:00')");
    }

    private function connecte(string $courriel): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule', 'APP_URL' => 'https://dicta.test']));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    public function testLaRubriqueNeMontreQueSonCodeEtSesFilleuls(): void
    {
        $deB = (string) $this->connecte('b@exemple.ch')->get('/reglages/parrainage')->getContent();
        self::assertStringContainsString('KRCH42', $deB);
        self::assertStringContainsString('Menuiserie Cuenat', $deB);
        // Témoin : ce que B lit existe bien ; A n'en lit rien.
        $deA = (string) $this->connecte('a@exemple.ch')->get('/reglages/parrainage')->getContent();
        self::assertStringContainsString('PEHN7K', $deA);
        foreach (['KRCH42', 'Menuiserie Cuenat', 'Entreprise B', 'b@exemple.ch', 'c@exemple.ch'] as $interdit) {
            self::assertStringNotContainsString($interdit, $deA, $interdit);
        }
        // Le filleul ne lit rien de son parrain dans sa propre rubrique : ni son code, ni son adresse.
        $deC = (string) $this->connecte('c@exemple.ch')->get('/reglages/parrainage')->getContent();
        foreach (['KRCH42', 'PEHN7K', 'b@exemple.ch', 'Entreprise B'] as $interdit) {
            self::assertStringNotContainsString($interdit, $deC, $interdit);
        }
    }

    public function testLaListeDesParrainsEtLArretDUnCodeSontALAdministrateur(): void
    {
        $n = $this->connecte('a@exemple.ch');
        $liste = $n->get('/admin/parrains');
        self::assertContains($liste->getStatusCode(), [403, 404]);
        self::assertStringNotContainsString('KRCH42', (string) $liste->getContent());
        foreach (['arreter', 'rouvrir'] as $geste) {
            // Un jeton CSRF valable : le refus vient du rôle, pas du jeton.
            $n->get('/reglages/parrainage');
            self::assertContains($n->post("/admin/parrains/{$this->jeu->b}/$geste", [])->getStatusCode(), [403, 404], $geste);
        }
        self::assertNull(BaseDeTest::ligne("SELECT code_parrainage_arrete_le FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage_arrete_le']);
        self::assertSame(0, BaseDeTest::compter('journal_admin', "geste LIKE 'code_parrainage%'"));
    }

    public function testSansSessionRienNeSeLit(): void
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, ['APP_URL' => 'https://dicta.test']));
        self::assertNotSame(200, $n->get('/reglages/parrainage')->getStatusCode());
        self::assertNotSame(200, $n->get('/admin/parrains')->getStatusCode());
        // Le lien répond de la même façon pour un code qui existe et pour un code qui n'existe pas (SPEC P13).
        $vrai = $n->get('/p/KRCH42');
        $faux = $n->get('/p/ZZZZZZ');
        self::assertSame([303, '/'], [$vrai->getStatusCode(), $vrai->headers->get('Location')]);
        self::assertSame([303, '/'], [$faux->getStatusCode(), $faux->headers->get('Location')]);
        self::assertSame(strlen((string) $vrai->getContent()), strlen((string) $faux->getContent()));
        self::assertCount(1, $vrai->headers->getCookies());
        self::assertCount(1, $faux->headers->getCookies());
        self::assertStringNotContainsString('Entreprise B', (string) $vrai->getContent());
    }

    /**
     * Revue du 21 décembre 2026 (sécurité, M2) : le code d'un compte fermé ne vaut plus et ne dit plus son nom ; un
     * compte effacé perd son code, et son parrain ne lit plus le nom de l'entreprise.
     */
    public function testUnCompteFermeOuEffaceNeSeLitPlus(): void
    {
        $pdo = BaseDeTest::pdo();
        $a = $this->connecte('a@exemple.ch');
        self::assertStringContainsString('Entreprise B', (string) $a->get('/abonnement/nouveau?code=KRCH42')->getContent(), 'témoin : le code vaut avant la fermeture');
        $pdo->exec("UPDATE artisan SET ferme_le = '2027-01-14 09:00:00' WHERE id = {$this->jeu->b}");
        $ferme = (string) $a->get('/abonnement/nouveau?code=KRCH42')->getContent();
        self::assertStringContainsString('Code non valable.', $ferme);
        self::assertStringNotContainsString('Entreprise B', $ferme);
        $pdo->exec("UPDATE artisan SET ferme_le = NULL WHERE id = {$this->jeu->b}");

        // Le filleul C ferme son compte, puis il est effacé : il a payé, sa ligne reste, sans code ; B ne lit plus son nom.
        $pdo->exec("UPDATE artisan SET code_parrainage = 'CNT7M3', code_recu = 'KRCH42', ferme_le = '2026-12-01 09:00:00' WHERE id = {$this->c}");
        (new \OffreGen\Donnees\DepotDemosFinies($this->jeu->base))->effacerFerme($this->c, new \DateTimeImmutable('2027-01-15 09:00:00', new \DateTimeZone('UTC')));
        $ligne = BaseDeTest::ligne("SELECT courriel, code_parrainage, code_recu FROM artisan WHERE id = {$this->c}");
        self::assertSame(["efface-{$this->c}@efface.invalid", null, null], [$ligne['courriel'], $ligne['code_parrainage'], $ligne['code_recu']]);
        $deB = (string) $this->connecte('b@exemple.ch')->get('/reglages/parrainage')->getContent();
        self::assertStringNotContainsString('Menuiserie Cuenat', $deB);
        self::assertStringContainsString('Compte supprimé', $deB);
        self::assertStringContainsString('Acquis', $deB, 'le mois acquis reste acquis (SPEC P9)');
    }

    /** Du parrain, celui qui tape son code ne lit que le nom de l'entreprise (texte validé, D-0536). */
    public function testLaFenetreNeDitDuParrainQueSonNom(): void
    {
        $html = (string) $this->connecte('a@exemple.ch')->get('/abonnement/nouveau?code=KRCH42')->getContent();
        self::assertStringContainsString('Entreprise B', $html);
        foreach (['b@exemple.ch', 'Menuiserie Cuenat', 'Rue de l'] as $interdit) {
            self::assertStringNotContainsString($interdit, $html, $interdit);
        }
    }
}
