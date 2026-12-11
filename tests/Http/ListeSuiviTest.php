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
        preg_match_all('#<a class="o-t" href="/offres/\d+">Offre (\w+)</a>#', $page, $m);
        return $m[1];
    }

    /** @return list<string> les groupes (« #a_envoyer ») et les offres (« prete »), dans l'ordre de la page */
    private function sequence(string $page): array
    {
        preg_match_all('#data-groupe="(\w+)"|<a class="o-t" href="/offres/\d+">Offre (\w+)</a>#', $page, $m, PREG_SET_ORDER);
        return array_map(static fn (array $x): string => ($x[1] ?? '') !== '' ? '#' . $x[1] : ($x[2] ?? ''), $m);
    }

    /**
     * Les groupes de la liste (refonte 2026-12, D-0160) : un par état, comme le prototype : à envoyer, à relancer, en
     * attente, acceptées ; les refusées et les classées ne paraissent qu'avec leur pastille, sous les tuiles (D-0237). Dans un groupe,
     * la dernière travaillée d'abord.
     */
    public function testLesGroupesSuiventLesEtats(): void
    {
        $page = $this->page('/');
        // Refonte 2026-12 (D-0160) : plus de bloc « Nouvelles » ni « Les autres » ; les refusées sont cachées sans filtre.
        // Campagne du 10.12 (D-0236) : la refusée est dans la page, cachée, pour la recherche (groupe « rangees »).
        self::assertSame(['#a_envoyer', 'prete', 'a_renvoyer', 'a_envoyer', '#a_relancer', 'a_relancer', '#attente', 'envoyee', '#acceptees', 'acceptee', '#rangees', 'refusee'], $this->sequence($page));
        self::assertMatchesRegularExpression('#<tr class="groupe" data-groupe="a_envoyer" data-rang="0"><td colspan="4">À envoyer<span>Offres, pas encore envoyées</span> <span class="cache-compte" data-compte hidden>3</span></td></tr>#', $page);
        self::assertMatchesRegularExpression('#data-groupe="a_relancer"[^>]*><td colspan="4">À relancer<span>Sans réponse depuis plus d.une semaine</span> <span class="cache-compte" data-compte hidden>1</span>#', $page);
        self::assertMatchesRegularExpression('#data-groupe="attente"[^>]*><td colspan="4">En attente<span>Envoyées récemment</span> <span class="cache-compte" data-compte hidden>1</span>#', $page);
        self::assertMatchesRegularExpression('#data-groupe="acceptees"[^>]*><td colspan="4">Acceptées <span class="cache-compte" data-compte hidden>1</span>#', $page);
        foreach (['prete' => ['prete', 'Prête'], 'a_envoyer' => ['prete', 'Prête'], 'a_renvoyer' => ['relance', 'Modifiée'], 'a_relancer' => ['relance', 'À relancer'], 'envoyee' => ['attente', 'Envoyée'], 'acceptee' => ['acceptee', 'Acceptée']] as $nom => [$classe, $libelle]) {
            self::assertMatchesRegularExpression('#<tr class="ligne" id="o' . $this->o[$nom] . '"[^>]*>.*?<a class="o-t" href="/offres/' . $this->o[$nom] . '">Offre ' . $nom . '</a>.*?<span class="etat ' . $classe . '">' . $libelle . '</span>#s', $page, $nom);
        }
        // Les refusées : cachées tant que rien n'est cherché, une pastille avec leur nombre, puis leur filtre.
        self::assertMatchesRegularExpression('#<tr class="groupe" data-groupe="rangees" data-rang="100000" hidden>#', $page);
        self::assertMatchesRegularExpression('#<tr class="ligne" id="o' . $this->o['refusee'] . '" hidden data-recherche [^>]*>.*?Offre refusee</a>.*?<span class="etat refusee">Refusée</span>#s', $page);
        self::assertStringNotContainsString('Voir les offres refusées', $page);
        self::assertMatchesRegularExpression('#<nav class="rangees" id="rangees"[^>]*>\s*<a href="/\?filtre=refusees" aria-pressed="false">Refusées <b>1</b></a>\s*</nav>#', $page);
        $refusees = $this->page('/?filtre=refusees');
        self::assertSame(['#refusees', 'refusee'], $this->sequence($refusees));
        self::assertStringContainsString('<a href="/" aria-pressed="true">Refusées <b>1</b></a>', $refusees);
        self::assertStringContainsString('<a class="lien voir-ref" href="/">Toutes les offres</a>', $refusees);
        // Refonte 2026-12 (D-0160) : le tri visible (par client, par montant) n'existe plus ; l'assertion sur les groupes à plat
        // (?tri=client) est retirée, le paramètre restant lu par le contrôleur.
    }

    // Refonte 2026-12 (D-0160) : testLaColonneDuPcSuitLesMemesBlocs supprimé ; la colonne « liste des offres » à côté de
    // l'offre n'existe plus (le prototype n'en a pas), et plus aucune page n'inclut _liste_offres_pc.

    // Refonte 2026-12 (D-0160) : testTroisNouvellesAuPlusDAujourdhuiOuDHier supprimé ; le bloc « Nouvelles » et NOUVELLES_MAX n'existent plus.

    /**
     * Campagne du 10.12 (D-0237, D-0174) : une offre classée s'appelle « Sans réponse », a sa pastille et son filtre, à part
     * des refusées ; une offre archivée est dans la page, cachée, pour que la recherche la trouve (D-0236).
     */
    public function testSansReponseEtArchivesOntLeurPlace(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET classee_le = '2026-11-06 09:00:00' WHERE id = {$this->o['envoyee']}");
        BaseDeTest::pdo()->exec("UPDATE offre SET archivee_le = '2026-11-06 09:00:00' WHERE id = {$this->o['prete']}");
        $page = $this->page('/');
        self::assertMatchesRegularExpression('#<a href="/\?filtre=refusees" aria-pressed="false">Refusées <b>1</b></a>\s*<a href="/\?filtre=sans_reponse" aria-pressed="false">Sans réponse <b>1</b></a>\s*<a href="\#archives" data-ouvrir-archives>Archives <b>1</b></a>#', $page);
        self::assertMatchesRegularExpression('#<tr class="ligne" id="o' . $this->o['envoyee'] . '" hidden data-recherche [^>]*>.*?<span class="etat refusee">Sans réponse</span>#s', $page);
        self::assertMatchesRegularExpression('#<tr class="ligne" hidden data-recherche data-lien="/offres/' . $this->o['prete'] . '"[^>]*>.*?Offre prete</a>.*?<span class="etat prete">Archivée</span>#s', $page);
        self::assertStringNotContainsString('Classée', $page);
        self::assertSame(['#sans_reponse', 'envoyee'], $this->sequence($this->page('/?filtre=sans_reponse')));
        self::assertSame(['#refusees', 'refusee'], $this->sequence($this->page('/?filtre=refusees')));
    }

    public function testLeFiltre(): void
    {
        // Le filtre « À faire » des courriels de rappel reste, nommé dans la ligne du filtre (refonte 2026-12).
        self::assertStringContainsString('<span>À faire (3)</span>', $this->page('/?filtre=afaire'));
        self::assertEqualsCanonicalizing(['a_envoyer', 'a_renvoyer', 'a_relancer'], $this->ordre($this->page('/?filtre=afaire')));
        self::assertEqualsCanonicalizing(['prete', 'a_envoyer', 'a_renvoyer'], $this->ordre($this->page('/?filtre=a_envoyer')));
        self::assertSame(['a_relancer'], $this->ordre($this->page('/?filtre=a_relancer')));
        // « En attente » comme son groupe de la liste : une offre à relancer n'y est pas comptée une seconde fois (10.12).
        self::assertEqualsCanonicalizing(['envoyee', 'a_renvoyer'], $this->ordre($this->page('/?filtre=attente')));
        self::assertSame(['acceptee'], $this->ordre($this->page('/?filtre=acceptees')));
        // Un filtre inconnu montre tout.
        // Refonte 2026-12 (D-0160) : sans filtre, les refusées sont cachées ; depuis le 10.12 elles sont dans la page pour
        // la recherche (7 offres, dont 1 cachée).
        self::assertCount(7, $this->ordre($this->page('/?filtre=autre')));
        self::assertSame(1, substr_count($this->page('/?filtre=autre'), ' hidden data-recherche '));
        self::assertSame(['refusee'], $this->ordre($this->page('/?filtre=refusees')));
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = NULL WHERE id = {$this->o['acceptee']}");
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-05 08:00:00' WHERE id = {$this->o['acceptee']}");
        self::assertStringContainsString('Aucune offre ici.', $this->page('/?filtre=acceptees'));
    }

    public function testLApercuEtMesChiffres(): void
    {
        $page = $this->page('/');
        self::assertStringNotContainsString('offres ce mois', $page);
        // Refonte 2026-12 (D-0090) : les tuiles portent les montants ; l'aperçu devient le lien « Mes chiffres ».
        self::assertStringContainsString('<a class="lien" href="/chiffres" id="apercu-chiffres">Mes chiffres</a>', $page);
        $chiffres = self::texte($this->page('/chiffres'));
        self::assertStringContainsString('Depuis le 1 er janvier 2026', $chiffres);
        self::assertStringContainsString('Acceptées après une relance CHF 108.10 1 offre', $chiffres);
        self::assertStringContainsString('Refusées ou sans réponse CHF 108.10 1 offre', $chiffres);
        self::assertStringContainsString('Part acceptée 50', $chiffres);
        self::assertStringContainsString('En attente de réponse CHF 324.30 3 offres', $chiffres);
        self::assertStringContainsString('Prêtes et pas envoyées CHF 216.20 2 offres', $chiffres);
        self::assertStringContainsString('href="/chiffres"', $this->page('/reglages'));
    }

    /**
     * Les tuiles de l'accueil (refonte 2026-12, D-0090) : nombre et montant TTC par état ; un clic filtre, le second
     * (la tuile allumée) rend la liste entière.
     */
    public function testLesTuilesComptentEtFiltrent(): void
    {
        $page = $this->page('/');
        $sous = ['a_envoyer' => 'CHF 324.30', 'a_relancer' => 'sans réponse depuis 1 semaine', 'attente' => 'CHF 216.20', 'acceptees' => 'dont 1 ce mois, CHF 108.10'];
        foreach (['a_envoyer' => ['À envoyer', 3], 'a_relancer' => ['À relancer', 1], 'attente' => ['En attente', 2], 'acceptees' => ['Acceptées', 1]] as $cle => [$libelle, $n]) {
            self::assertMatchesRegularExpression('#<a class="kpi tuile-o t-' . $cle . '[^"]*" href="/\?filtre=' . $cle . '" aria-pressed="false"><span class="k-l"><i class="pt [a-z]+"></i>' . $libelle . '</span><span class="k-n num t-n">' . $n . '</span><span class="k-s">' . preg_quote($sous[$cle], '#') . '</span></a>#', $page, $cle);
        }
        // Refonte 2026-12 (D-0160) : la tuile allumée est marquée aria-pressed ; son lien rend la liste entière.
        self::assertMatchesRegularExpression('#<a class="kpi tuile-o t-a_relancer[^"]*" href="/" aria-pressed="true">#', $this->page('/?filtre=a_relancer'));
    }

    /**
     * Une liste longue reste courte (refonte 2026-12, D-0129) : cinq offres par bloc, les autres dans la page mais cachées,
     * derrière « Voir les N autres » ; ce lien (sans JavaScript aussi) montre le bloc entier.
     */
    public function testUnBlocLongMontreCinqOffresPuisVoirLesAutres(): void
    {
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        foreach (range(1, 6) as $i) {
            $id = $depot->creerExemple("Offre x$i", [new LigneExtraite('Travail', 1000, 'h', 10000, false, null)],
                new \DateTimeImmutable('2026-11-07 08:0' . $i . ':00', new \DateTimeZone('UTC')), $this->jeu->client['a']);
            BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-11-02 08:0$i:00' WHERE id = $id");
        }
        $page = $this->page('/');
        // Groupe « À envoyer » : prete, a_envoyer, a_renvoyer et les six nouvelles, soit 9 ; 5 montrées, 4 cachées.
        self::assertStringContainsString('<a class="lien voir-plus" href="/?tout=a_envoyer" data-voir-plus="a_envoyer"', $page);
        self::assertStringContainsString('Voir les 4 autres</a>', $page);
        self::assertSame(4, preg_match_all('#<tr class="ligne" id="o\d+" hidden data-plafond#', $page));
        $tout = $this->page('/?tout=a_envoyer');
        self::assertStringNotContainsString('data-voir-plus="a_envoyer"', $tout);
        self::assertSame(0, preg_match_all('#hidden data-plafond#', $tout));
    }

    public function testSansOffreEnvoyeeLeCompteurDuMoisReste(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = NULL, acceptee_le = NULL, refusee_le = NULL WHERE artisan_id = {$this->jeu->a}");
        $page = $this->page('/');
        // Refonte 2026-12 (D-0160) : le compteur « N offres ce mois » n'est plus affiché ; seul #compte-offres reste, caché.
        self::assertStringNotContainsString('offres ce mois', $page);
        self::assertStringContainsString('<span id="compte-offres" hidden>', $page);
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
