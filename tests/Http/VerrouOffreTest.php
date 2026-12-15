<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Route;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Une offre acceptée est verrouillée (SPEC, point 22 ; W5) : toute route d'écriture d'une offre la refuse (409) et ne
 * change rien, ses fenêtres de modification montrent le verrou. La liste des routes est lue dans le noyau : une route
 * ajoutée plus tard est contrôlée sans qu'on y pense.
 */
final class VerrouOffreTest extends TestCase
{
    /** Ce qui reste permis sur une offre acceptée : la lire, l'envoyer, la facturer, la ranger, la suivre. */
    private const PERMISES = ['offre', 'offre_document', 'offre_pdf', 'offre_apercu', 'offre_envoyee', 'offre_sortir', 'offre_facturer', 'offre_facturer_apercu',
        'offre_facturer_creer', 'offre_archiver', 'offre_supprimer', 'offre_restaurer'];

    private Jeu $jeu;
    private Navigateur $a;
    private int $id;
    private int $ligne;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->id = $this->jeu->offre['a'];
        $this->ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->id}")['id'];
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']}, envoyee_le = '2026-11-02 08:00:00', acceptee_le = '2026-11-05 08:00:00',
            rabais = '[{\"libelle\":\"Rabais\",\"pour_dix_mille\":500,\"centimes\":null}]' WHERE id = {$this->id}");
        BaseDeTest::pdo()->exec("UPDATE ligne SET piece = 'Salon' WHERE id = {$this->ligne}");
    }

    private function chemin(string $modele): string
    {
        return strtr($modele, ['{id}' => (string) $this->id, '{ligne}' => (string) $this->ligne, '{rang}' => '1', '{genre}' => 'envoi']);
    }

    /** @return list<Route> */
    private function routesDeLOffre(string $verbe): array
    {
        return array_values(array_filter($this->a->c->noyau()->routes(), static fn (Route $r): bool => $r->droit === Route::ARTISAN
            && str_starts_with($r->chemin, '/offres/{id}') && in_array($verbe, $r->verbes, true)
            && !in_array($r->nom, self::PERMISES, true) && !str_starts_with($r->nom, 'suivi_')));
    }

    private function etat(): string
    {
        $offre = BaseDeTest::ligne("SELECT * FROM offre WHERE id = {$this->id}");
        $requete = BaseDeTest::pdo()->query("SELECT * FROM ligne WHERE offre_id = {$this->id} ORDER BY id");
        self::assertNotFalse($requete);
        return (string) json_encode([$offre, $requete->fetchAll(\PDO::FETCH_ASSOC)]);
    }

    public function testChaqueEcritureDeLOffreAccepteeEstRefusee(): void
    {
        $routes = $this->routesDeLOffre('POST');
        self::assertGreaterThanOrEqual(20, count($routes), 'les routes d\'écriture d\'une offre');
        $avant = $this->etat();
        foreach ($routes as $r) {
            $this->a->get('/offres/' . $this->id);
            $reponse = $this->a->post($this->chemin($r->chemin), ['quantite' => '99', 'titre' => 'Changée', 'designation' => 'X', 'prix' => '1', 'texte' => 'X', 'ou' => 'avant',
                'libelle' => 'X', 'choix' => '10', 'valeur' => '', 'retenue' => '1', 'nouvelle' => 'Cuisine', 'ancienne' => 'Salon']);
            self::assertSame(409, $reponse->getStatusCode(), $r->nom);
            self::assertStringContainsString('Offre acceptée, verrouillée', html_entity_decode((string) $reponse->getContent(), ENT_QUOTES), $r->nom);
        }
        self::assertSame($avant, $this->etat());
    }

    public function testLesFenetresDeModificationMontrentLeVerrou(): void
    {
        foreach ($this->routesDeLOffre('GET') as $r) {
            $reponse = $this->a->get($this->chemin($r->chemin));
            self::assertSame(200, $reponse->getStatusCode(), $r->nom);
            self::assertStringContainsString('Remettre en attente et modifier', (string) $reponse->getContent(), $r->nom);
        }
    }

    public function testLOffreAccepteeSeLitSansChampsEtDitPourquoi(): void
    {
        $page = html_entity_decode((string) $this->a->get('/offres/' . $this->id)->getContent(), ENT_QUOTES);
        self::assertStringContainsString('Acceptée le 05.11.2026, verrouillée', $page);
        // Refonte 2026-12 (D-0160) : plus de conteneur « rows une figees » ; chaque ligne porte ses valeurs figées en texte.
        self::assertStringContainsString('<span class="champ-u qte fige">', $page);
        self::assertStringContainsString('<span class="champ-u p fige">', $page);
        self::assertStringNotContainsString('name="quantite"', $page);
        self::assertStringNotContainsString('name="prix"', $page);
        self::assertStringNotContainsString('name="unite"', $page);
        // Les textes au-dessus et en dessous restent en lecture seule.
        self::assertMatchesRegularExpression('#<textarea[^>]* id="texte-avant"[^>]* readonly>#', $page);
        self::assertMatchesRegularExpression('#<textarea[^>]* id="texte-apres"[^>]* readonly>#', $page);
    }

    public function testRemettreEnAttenteDeverrouille(): void
    {
        $this->a->get('/offres/' . $this->id . '/verrou');
        $r = $this->a->post('/offres/' . $this->id . '/reponse', ['reponse' => 'attente', 'suite' => 'modifier']);
        self::assertSame('/offres/' . $this->id, $r->headers->get('Location'));
        $this->a->get('/offres/' . $this->id);
        self::assertSame(303, $this->a->post('/offres/' . $this->id . '/lignes/' . $this->ligne, ['quantite' => '14'])->getStatusCode());
        self::assertSame(14000, (int) BaseDeTest::ligne("SELECT quantite_milliemes FROM ligne WHERE id = {$this->ligne}")['quantite_milliemes']);
    }

    public function testLOffreDUnAutreResteIntrouvable(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = '2026-11-05 08:00:00' WHERE id = {$this->jeu->offre['b']}");
        $this->a->get('/offres/' . $this->id);
        self::assertSame(404, $this->a->post('/offres/' . $this->jeu->offre['b'] . '/modifier', ['titre' => 'Volée'])->getStatusCode());
        self::assertSame(404, $this->a->get('/offres/' . $this->jeu->offre['b'] . '/rabais')->getStatusCode());
    }
}
