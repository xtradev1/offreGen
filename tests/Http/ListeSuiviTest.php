<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * « Mes offres » avec le suivi (PLAN.md, lots 5 et 6) : pastilles, bordures jaune et rouge, les blocs (réponses L1 à L3
 * du 2026-12-01), le filtre, l'aperçu des chiffres et « Mes chiffres ». Horloge : 7 novembre 2026, 10 h (UTC).
 */
final class ListeSuiviTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    /** @var array<string, int> */
    private array $o = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        // Chaque offre : 1 ligne de 100.00 HT, 108.10 TTC.
        foreach (['prete', 'a_envoyer', 'envoyee', 'a_relancer', 'a_renvoyer', 'acceptee', 'refusee'] as $i => $nom) {
            $this->o[$nom] = $depot->creerExemple("Offre $nom", [new LigneExtraite('Travail', 1000, 'h', 10000, false, null)],
                new \DateTimeImmutable('2026-11-07 09:0' . $i . ':00', new \DateTimeZone('UTC')), $this->jeu->client['a']);
        }
        BaseDeTest::pdo()->exec("DELETE FROM offre WHERE id = {$this->jeu->offre['a']}");
        $maj = [
            'a_envoyer' => "cree_le = '2026-11-03 08:00:00'",
            'envoyee' => "envoyee_le = '2026-11-05 08:00:00'",
            'a_relancer' => "cree_le = '2026-10-20 08:00:00', envoyee_le = '2026-10-21 08:00:00'",
            'a_renvoyer' => "envoyee_le = '2026-11-02 08:00:00', modifiee_le = '2026-11-04 08:00:00'",
            'acceptee' => "envoyee_le = '2026-10-21 08:00:00', acceptee_le = '2026-11-02 08:00:00', acceptee_apres_relance = 1, relances_depuis_envoi = 1",
            'refusee' => "envoyee_le = '2026-10-21 08:00:00', refusee_le = '2026-11-03 08:00:00'",
        ];
        foreach ($maj as $nom => $sql) {
            BaseDeTest::pdo()->exec("UPDATE offre SET $sql WHERE id = {$this->o[$nom]}");
        }
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return self::lisible((string) $r->getContent());
    }

    /** Entités décodées, espaces insécables lues comme des espaces : « CHF 108.10 ». */
    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES));
    }

    /** Le texte d'une page, une espace à la place de chaque balise. */
    private static function texte(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', (string) preg_replace('/<[^>]+>/', ' ', $html));
    }

    /** @return list<string> les noms des offres, dans l'ordre de la page */
    private function ordre(string $page): array
    {
        preg_match_all('#<b class="titre">Offre (\w+)</b>#', $page, $m);
        return $m[1];
    }

    /** @return list<string> les blocs (« #nouvelles ») et les offres (« prete »), dans l'ordre de la page */
    private function sequence(string $page): array
    {
        preg_match_all('#data-groupe="(\w+)"|<b class="titre">Offre (\w+)</b>#', $page, $m, PREG_SET_ORDER);
        return array_map(static fn (array $x): string => ($x[1] ?? '') !== '' ? '#' . $x[1] : ($x[2] ?? ''), $m);
    }

    /**
     * Les blocs de la liste (Xavier, 2026-12-01, réponses L1 à L3) : les nouvelles en tête, puis à envoyer (jaune), à
     * relancer (rouge), les autres ; dans chaque bloc, la dernière travaillée d'abord. Dans un bloc, la pastille dit depuis
     * quand ; triée par client ou par montant, la liste perd ses blocs et la pastille redit l'état.
     */
    public function testLesNouvellesEnTetePuisLesBlocs(): void
    {
        $page = $this->page('/');
        self::assertSame(['#nouvelles', 'prete', '#a_envoyer', 'a_renvoyer', 'a_envoyer', '#a_relancer', 'a_relancer', '#autres', 'refusee', 'acceptee', 'envoyee'], $this->sequence($page));
        self::assertStringContainsString('<h5>Nouvelles</h5><span data-compte>1</span></div><span class="bloc-sous">Dictées aujourd\'hui ou hier, pas encore envoyées</span>', $page);
        self::assertStringContainsString('<h5>À envoyer</h5><span data-compte>2</span></div><span class="bloc-sous">Pas encore chez le client</span>', $page);
        self::assertStringContainsString('<h5>À relancer</h5><span data-compte>1</span></div><span class="bloc-sous">Sans réponse depuis 7 jours ou plus</span>', $page);
        self::assertStringContainsString('<h5>Les autres</h5><span data-compte>3</span></div></div>', $page);
        foreach (['a_envoyer' => ['jaune', 'Depuis 4 jours', 'À envoyer'], 'a_renvoyer' => ['jaune', 'Modifiée', 'Modifications à envoyer'], 'a_relancer' => ['rouge', 'Depuis 17 jours', 'À relancer']] as $nom => [$couleur, $bloc, $plat]) {
            self::assertMatchesRegularExpression('#<a class="ocard ' . $couleur . '" href="/offres/' . $this->o[$nom] . '">\s*<span class="l1"><b class="titre">Offre ' . $nom . '</b>\s*<span class="status ' . $couleur . '"><span class="p-bloc">' . $bloc . '</span><span class="p-plat">' . $plat . '</span></span>#', $page, $nom);
        }
        foreach (['prete' => 'relue">Prête', 'envoyee' => 'pret">Envoyée', 'acceptee' => 'relue">Acceptée', 'refusee' => 'annulee">Refusée'] as $nom => $pastille) {
            self::assertMatchesRegularExpression('#<a class="ocard" href="/offres/' . $this->o[$nom] . '">\s*<span class="l1"><b class="titre">Offre ' . $nom . '</b>\s*<span class="status ' . $pastille . '</span>#', $page, $nom);
        }
        self::assertStringContainsString('<div id="liste-offres">', $page);
        // Triée par client : les blocs restent dans la page, cachés par la feuille de style (data-a-plat).
        $parClient = $this->page('/?tri=client');
        self::assertStringContainsString('<div id="liste-offres" data-a-plat>', $parClient);
        self::assertCount(11, $this->sequence($parClient));
    }

    /**
     * La colonne des offres sur PC, à côté d'une offre (Xavier, 2026-12-01 : « aligne aussi la colonne des offres sur
     * PC ») : les mêmes blocs, dans le même ordre ; l'état dit depuis quand, avec le point jaune ou rouge.
     */
    public function testLaColonneDuPcSuitLesMemesBlocs(): void
    {
        $page = $this->page('/offres/' . $this->o['prete']);
        self::assertSame(1, preg_match('#<aside class="colonne-liste".*?</aside>#s', $page, $m));
        $colonne = $m[0] ?? '';
        preg_match_all('#data-groupe="(\w+)"|<b>Offre (\w+)</b>#', $colonne, $x, PREG_SET_ORDER);
        $sequence = array_map(static fn (array $e): string => ($e[1] ?? '') !== '' ? '#' . $e[1] : ($e[2] ?? ''), $x);
        self::assertSame(['#nouvelles', 'prete', '#a_envoyer', 'a_renvoyer', 'a_envoyer', '#a_relancer', 'a_relancer', '#autres', 'refusee', 'acceptee', 'envoyee'], $sequence);
        self::assertStringContainsString('<h5>À relancer</h5><span data-compte>1</span></div></div>', $colonne);
        self::assertMatchesRegularExpression('#id="pc-' . $this->o['a_relancer'] . '"[^>]*>\s*<span class="l1"><b>Offre a_relancer</b>.*?</span>\s*<small><span class="point rouge"></span>[^<]*· Depuis 17 jours</small>#s', $colonne);
        self::assertMatchesRegularExpression('#id="pc-' . $this->o['a_renvoyer'] . '"[^>]*>.*?<small><span class="point jaune"></span>[^<]*· Modifiée</small>#s', $colonne);
        self::assertMatchesRegularExpression('#id="pc-' . $this->o['prete'] . '"[^>]*aria-current="page"[^>]*>.*?<small>[^<]*· Prête</small>#s', $colonne);
    }

    /** « Dictée aujourd'hui ou hier, pas encore envoyée, trois au plus » (L2) : la quatrième va avec les autres. */
    public function testTroisNouvellesAuPlusDAujourdhuiOuDHier(): void
    {
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        foreach ([1, 2, 3] as $i) {
            $depot->creerExemple("Offre n$i", [new LigneExtraite('Travail', 1000, 'h', 10000, false, null)],
                new \DateTimeImmutable("2026-11-07 09:1$i:00", new \DateTimeZone('UTC')), $this->jeu->client['a']);
        }
        $sequence = $this->sequence($this->page('/'));
        self::assertSame(['#nouvelles', 'n3', 'n2', 'n1', '#a_envoyer'], array_slice($sequence, 0, 5));
        self::assertSame(['#autres', 'refusee', 'acceptee', 'envoyee', 'prete'], array_slice($sequence, -5));
        // Dictée hier : encore nouvelle ; avant-hier : à envoyer, en jaune.
        BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-11-06 08:00:00' WHERE titre IN ('Offre n2', 'Offre n3')");
        BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-11-05 08:00:00' WHERE titre = 'Offre n1'");
        $sequence = $this->sequence($this->page('/'));
        self::assertSame(['#nouvelles', 'prete', 'n3', 'n2', '#a_envoyer'], array_slice($sequence, 0, 5));
        self::assertContains('n1', array_slice($sequence, 5, 3));
    }

    public function testLeFiltre(): void
    {
        $page = $this->page('/');
        self::assertStringContainsString('<span>À faire (3)</span>', $page);
        self::assertEqualsCanonicalizing(['a_envoyer', 'a_renvoyer', 'a_relancer'], $this->ordre($this->page('/?filtre=afaire')));
        self::assertEqualsCanonicalizing(['envoyee', 'a_relancer', 'a_renvoyer'], $this->ordre($this->page('/?filtre=attente')));
        self::assertSame(['acceptee'], $this->ordre($this->page('/?filtre=acceptees')));
        // Un filtre inconnu montre tout.
        self::assertCount(7, $this->ordre($this->page('/?filtre=autre')));
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = NULL WHERE id = {$this->o['acceptee']}");
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-05 08:00:00' WHERE id = {$this->o['acceptee']}");
        self::assertStringContainsString('Aucune offre ici.', $this->page('/?filtre=acceptees'));
    }

    public function testLApercuEtMesChiffres(): void
    {
        $page = $this->page('/');
        self::assertStringNotContainsString('offres ce mois', $page);
        self::assertMatchesRegularExpression('#<a class="apercu-chiffres" href="/chiffres" id="apercu-chiffres">\s*<span><small>Acceptées</small><b>CHF 108.10</b></span>\s*<span><small>En attente de réponse</small><b>CHF 324.30</b></span>\s*<span class="gain"><b>CHF 108.10 acceptés après une relance</b>#', $page);
        $chiffres = self::texte($this->page('/chiffres'));
        self::assertStringContainsString('Depuis le 1 er janvier 2026', $chiffres);
        self::assertStringContainsString('Acceptées après une relance CHF 108.10 1 offre', $chiffres);
        self::assertStringContainsString('Refusées ou sans réponse CHF 108.10 1 offre', $chiffres);
        self::assertStringContainsString('Part acceptée 50', $chiffres);
        self::assertStringContainsString('En attente de réponse CHF 324.30 3 offres', $chiffres);
        self::assertStringContainsString('Prêtes et pas envoyées CHF 216.20 2 offres', $chiffres);
        self::assertStringContainsString('href="/chiffres"', $this->page('/plus'));
    }

    public function testSansOffreEnvoyeeLeCompteurDuMoisReste(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = NULL, acceptee_le = NULL, refusee_le = NULL WHERE artisan_id = {$this->jeu->a}");
        $page = $this->page('/');
        self::assertStringContainsString('offres ce mois', $page);
        self::assertStringNotContainsString('apercu-chiffres', $page);
    }

    public function testLesChiffresDeBNeSontPasCeuxDeA(): void
    {
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        $chiffres = self::texte(self::lisible((string) $b->get('/chiffres')->getContent()));
        self::assertStringContainsString('Acceptées CHF 0.00 0 offre', $chiffres);
        self::assertStringContainsString('En attente de réponse CHF 0.00 0 offre', $chiffres);
    }
}
