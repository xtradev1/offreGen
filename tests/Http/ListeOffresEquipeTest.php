<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 7 ; D-0359) : l'offre garde qui l'a dictée ; à
 * plusieurs, la liste a un sélecteur « Mes offres » / « Toutes », retenu pour chaque personne ; « Toutes » dit qui a
 * dicté.
 */
final class ListeOffresEquipeTest extends TestCase
{
    private const MOT_DE_PASSE_LEA = 'Lea-mot-de-passe-2026';

    private Jeu $jeu;
    private int $lea;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET contact_nom = 'Camille Test' WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ({$this->jeu->a}, 'equipe', 'mois', 7900, 'DICTA-TEST-0001', '2026-12-01 09:00:00', '2026-12-01', '2026-12-31', '2026-12-06', 'paye', '2026-12-01 09:05:00')");
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le)
            VALUES (:a, 'lea@exemple.ch', 'Léa Essai', :h, 'membre', '2026-12-10 09:00:00', '2026-12-10 09:30:00')");
        $requete->execute(['a' => $this->jeu->a, 'h' => password_hash(self::MOT_DE_PASSE_LEA, PASSWORD_ARGON2ID)]);
        $this->lea = (int) BaseDeTest::pdo()->lastInsertId();
        // Léa dicte une offre : l'enregistrement la porte, l'offre aussi.
        $portee = new Portee($this->jeu->a);
        $maintenant = new \DateTimeImmutable('2026-12-12 09:00:00');
        $enregistrement = (new DepotEnregistrements($this->jeu->base, $portee))->creer(Uuid::v4(), 'lea.m4a', 'audio/mp4', 1000, 'lea.m4a', $maintenant, personneId: $this->lea);
        (new DepotOffres($this->jeu->base, $portee))->creerDepuisEnregistrement($enregistrement, 'Cuisine de Léa',
            [new LigneExtraite('Peinture murale a', 1000, 'm²', 1850, false, $this->jeu->produit['a'])], $maintenant);
    }

    private function navigateur(string $courriel, string $motDePasse = Jeu::MOT_DE_PASSE): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        self::assertSame(303, $n->connecter($courriel, $motDePasse)->getStatusCode());
        return $n;
    }

    public function testLOffreGardeQuiLADictee(): void
    {
        self::assertSame(['dicte_par' => $this->lea], BaseDeTest::ligne("SELECT dicte_par FROM offre WHERE titre = 'Cuisine de Léa'"));
        self::assertSame(['dicte_par' => null], BaseDeTest::ligne("SELECT dicte_par FROM offre WHERE id = {$this->jeu->offre['a']}"));
    }

    public function testUnMembrePartSurSesOffresPuisVoitTout(): void
    {
        $lea = $this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        $page = (string) $lea->get('/')->getContent();
        self::assertStringContainsString('value="miennes" aria-pressed="true">Mes offres', $page);
        self::assertStringContainsString('Cuisine de Léa', $page);
        self::assertStringNotContainsString('Offre a', $page);
        // Les dictées en cours suivent la même vue : celle du titulaire, encore en préparation, n'y paraît pas.
        self::assertStringNotContainsString('visite-a.m4a', $page);
        self::assertSame('/', $lea->post('/offres/vue', ['vue' => 'toutes'])->headers->get('Location'));
        $toutes = (string) $lea->get('/')->getContent();
        self::assertStringContainsString('value="toutes" aria-pressed="true">Toutes', $toutes);
        self::assertStringContainsString('Offre a', $toutes);
        self::assertStringContainsString('<span class="o-par"><span class="sep"> · </span>Léa</span>', $toutes);
        self::assertStringContainsString('<span class="o-par"><span class="sep"> · </span>Camille</span>', $toutes);
        // Le choix est retenu pour Léa, pas pour le titulaire.
        self::assertSame(['vue_offres' => 'toutes'], BaseDeTest::ligne("SELECT vue_offres FROM personne WHERE id = $this->lea"));
        self::assertSame(['vue_offres' => null], BaseDeTest::ligne("SELECT vue_offres FROM artisan WHERE id = {$this->jeu->a}"));
    }

    public function testLeTitulairePartSurToutes(): void
    {
        $a = $this->navigateur('a@exemple.ch');
        $page = (string) $a->get('/')->getContent();
        self::assertStringContainsString('value="toutes" aria-pressed="true">Toutes', $page);
        self::assertStringContainsString('Cuisine de Léa', $page);
        self::assertStringContainsString('Offre a', $page);
        self::assertStringContainsString('visite-a.m4a', $page, 'sa dictée en préparation paraît dans sa vue');
        $a->post('/offres/vue', ['vue' => 'miennes']);
        $miennes = (string) $a->get('/')->getContent();
        self::assertStringContainsString('Offre a', $miennes);
        self::assertStringNotContainsString('Cuisine de Léa', $miennes);
    }

    public function testUnCompteSeulNAPasDeSelecteur(): void
    {
        $b = $this->navigateur('b@exemple.ch');
        $page = (string) $b->get('/')->getContent();
        self::assertStringNotContainsString('vue-offres', $page);
        self::assertStringNotContainsString('o-par', $page);
    }
}
