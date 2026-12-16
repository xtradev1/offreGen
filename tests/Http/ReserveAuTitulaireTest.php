<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\ReserveAuTitulaire;
use OffreGen\Http\Route;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 3) : un membre reçoit 404 sur chaque page du
 * titulaire, même en tapant l'adresse ; le titulaire les garde ; un membre garde ses offres, ses courriels et son mot
 * de passe.
 */
final class ReserveAuTitulaireTest extends TestCase
{
    private const MOT_DE_PASSE_LEA = 'Lea-mot-de-passe-2026';

    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le)
            VALUES (:a, 'lea@exemple.ch', 'Léa Essai', :h, 'membre', '2026-12-10 09:00:00', '2026-12-10 09:30:00')");
        $requete->execute(['a' => $this->jeu->a, 'h' => password_hash(self::MOT_DE_PASSE_LEA, PASSWORD_ARGON2ID)]);
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ({$this->jeu->a}, 'equipe', 'mois', 7900, 'DICTA-TEST-0001', '2026-12-01 09:00:00', '2026-12-01', '2026-12-31', '2026-12-06', 'paye', '2026-12-01 09:05:00')");
    }

    private function navigateur(string $courriel, string $motDePasse = Jeu::MOT_DE_PASSE): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        self::assertSame(303, $n->connecter($courriel, $motDePasse)->getStatusCode());
        return $n;
    }

    /** @return list<Route> les routes réservées, chacune une seule fois */
    private function reservees(Navigateur $n): array
    {
        return array_values(array_filter($n->c->noyau()->routes(), static fn (Route $r): bool => ReserveAuTitulaire::route($r->nom)));
    }

    private function chemin(Route $route): string
    {
        // Les identifiants de A, quand la route en désigne un : le refus vient du droit, pas d'une ressource absente.
        return (string) preg_replace('/\{[a-z_]+\}/', (string) $this->jeu->produit['a'], $route->chemin);
    }

    public function testChaqueNomDeLaListeEstUneRouteArtisan(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $routes = [];
        foreach ($n->c->noyau()->routes() as $r) {
            $routes[$r->nom] = $r->droit;
        }
        foreach (ReserveAuTitulaire::ROUTES as $nom) {
            self::assertSame(Route::ARTISAN, $routes[$nom] ?? null, "$nom n'est pas une route artisan");
        }
        foreach (ReserveAuTitulaire::PREFIXES as $prefixe) {
            self::assertNotEmpty(array_filter(array_keys($routes), static fn (string $nom): bool => str_starts_with($nom, $prefixe)), "aucune route $prefixe");
        }
        // Les cinq rubriques de l'entreprise, l'abonnement, l'import et l'équipe au moins ; plus le catalogue (D-0438).
        self::assertGreaterThan(30, count($this->reservees($n)));
        foreach (['catalogue', 'produit', 'produit_modifier', 'produit_supprimer', 'vos_prix', 'vos_prix_agir'] as $nom) {
            self::assertFalse(ReserveAuTitulaire::route($nom), "$nom réservée au titulaire");
        }
        self::assertTrue(ReserveAuTitulaire::route('import_catalogue'));
    }

    public function testUnMembreRecoit404SurChaquePageDuTitulaire(): void
    {
        $lea = $this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        $lea->get('/reglages/courriels');
        $jeton = $lea->jeton();
        $avant = BaseDeTest::ligne("SELECT entreprise, logo_fichier FROM artisan WHERE id = {$this->jeu->a}");
        foreach ($this->reservees($lea) as $route) {
            $chemin = $this->chemin($route);
            foreach ($route->verbes as $verbe) {
                $reponse = $verbe === 'GET' ? $lea->get($chemin) : $lea->post($chemin, ['_csrf' => $jeton, 'entreprise' => 'Prise par Léa']);
                self::assertSame(404, $reponse->getStatusCode(), "$verbe $chemin ({$route->nom}) ouverte à un membre");
            }
        }
        self::assertSame($avant, BaseDeTest::ligne("SELECT entreprise, logo_fichier FROM artisan WHERE id = {$this->jeu->a}"));
    }

    public function testLeTitulaireGardeSesPages(): void
    {
        $a = $this->navigateur('a@exemple.ch');
        foreach (['/reglages', '/reglages/entreprise', '/reglages/tva', '/reglages/equipe', '/catalogue', '/abonnement', '/formules'] as $chemin) {
            self::assertNotSame(404, $a->get($chemin)->getStatusCode(), "$chemin fermée au titulaire");
        }
    }

    public function testUnMembreGardeSesOffresSesCourrielsEtSonMotDePasse(): void
    {
        $lea = $this->navigateur('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        foreach (['/', '/reglages/courriels', '/reglages/mot-de-passe', '/offres/' . $this->jeu->offre['a'], '/catalogue', '/catalogue/' . $this->jeu->produit['a']] as $chemin) {
            self::assertSame(200, $lea->get($chemin)->getStatusCode(), "$chemin fermée au membre");
        }
        // L'onglet « Réglages » montre au membre ce qu'il peut régler, au téléphone comme sur PC.
        $reglages = (string) $lea->get('/reglages')->getContent();
        self::assertStringContainsString('href="/reglages/courriels"', $reglages);
        self::assertStringContainsString('href="/reglages/mot-de-passe"', $reglages);
        self::assertStringNotContainsString('href="/reglages/entreprise"', $reglages);
    }
}
