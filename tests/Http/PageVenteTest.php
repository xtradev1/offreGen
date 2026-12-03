<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Controleur\PresentationControleur;
use OffreGen\Http\Route;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La page de vente (docs/plans/2026-11-27_site-vente, lots 0 et 5) : la page A de la maquette, branchée sur
 * l'application. PresentationTest garde les contrôles de la CSP et des fichiers ; ici, ce que la page A ajoute : la
 * fenêtre de l'essai, le jeton des envois, les adresses par métier, et ce qui ne doit jamais partir en ligne.
 */
final class PageVenteTest extends TestCase
{
    private Navigateur $visiteur;

    protected function setUp(): void
    {
        $this->visiteur = new Navigateur(Monde::conteneur());
    }

    private function page(string $chemin = '/'): string
    {
        $reponse = $this->visiteur->get($chemin);
        self::assertSame(200, $reponse->getStatusCode(), $chemin);
        return (string) $reponse->getContent();
    }

    public function testLaPagePorteLaFenetreDeLEssaiEtSonJeton(): void
    {
        $page = $this->page();
        self::assertStringContainsString('<dialog class="essai" id="essai"', $page);
        self::assertMatchesRegularExpression('/<meta name="csrf" content="[^"]{20,}">/', $page);
        foreach (['vente-donnees.js', 'vente.js', 'metier.js', 'essai.js'] as $script) {
            self::assertMatchesRegularExpression('#<script src="/js/' . preg_quote($script, '#') . '\?v=[0-9a-f]+"></script>#', $page, $script);
        }
        self::assertMatchesRegularExpression('#<link rel="stylesheet" href="/css/vente.css\?v=[0-9a-f]+">#', $page);
        foreach (['id="video"', 'id="fil"', 'id="clients"', 'id="gain"', 'id="tarifs"', 'id="questions"', 'id="appel"', 'id="mt-pilule"'] as $section) {
            self::assertStringContainsString($section, $page, $section);
        }
        // Les emplacements des messages que l'essai réel remplit.
        foreach (['rec-refus', 'metier-refus', 'attente-note', 'offre-refus', 'pdf-attente', 'compte-suite'] as $id) {
            self::assertSame(1, substr_count($page, 'id="' . $id . '"'), $id);
        }
        // Xavier, 2026-12-03 : le compte gratuit se crée par le bouton du courriel, plus dans la fenêtre.
        foreach (['id="creer-compte"', 'id="etat-compte"', 'Un clic suffit'] as $parti) {
            self::assertStringNotContainsString($parti, $page, $parti);
        }
        self::assertStringContainsString('ouvrez le courriel reçu', $page);
    }

    public function testCeQuiNeDoitPasPartirEnLigneNEstPasDansLaPage(): void
    {
        $page = $this->page();
        // Le témoignage inventé de la maquette (Xavier, 2026-12-03 : « Le retirer ») et les notes de maquette.
        foreach (['David R.', 'temoignage', 'Maquette', 'note-maquette', 'MAQUETTE-', 'dicta-video-b'] as $interdit) {
            self::assertStringNotContainsString($interdit, $page, $interdit);
        }
        // L'ancien formulaire « Bon pour essai » est parti avec sa route.
        self::assertStringNotContainsString('action="/essai"', $page);
        self::assertSame(404, $this->visiteur->post('/essai', ['courriel' => 'a@exemple.ch'], avecJeton: false)->getStatusCode());
        self::assertStringContainsString('<html lang="fr-CH" data-page-metier="">', $this->page('/?etat=avant'), 'L\'état « avant l\'ouverture » n\'existe plus.');
    }

    public function testAucunIdentifiantNEstEnDouble(): void
    {
        preg_match_all('/\sid="([^"]+)"/', $this->page(), $m);
        $doubles = array_keys(array_filter(array_count_values($m[1]), static fn (int $n): bool => $n > 1));
        self::assertSame([], $doubles);
    }

    public function testLArtisanConnecteNAPasDeFenetreDEssai(): void
    {
        new Jeu();
        $artisan = new Navigateur(Monde::conteneur());
        $artisan->connecter('a@exemple.ch');
        $page = (string) $artisan->get('/decouvrir')->getContent();
        self::assertStringNotContainsString('<dialog class="essai"', $page);
        self::assertStringNotContainsString('/js/essai.js', $page);
        self::assertStringContainsString('/js/vente.js', $page, 'Ses boutons et ses micros mènent à ses offres (vente.js).');
        $metier = (string) $artisan->get('/metiers/peintre')->getContent();
        self::assertStringNotContainsString('/js/essai.js', $metier, 'Connecté, la page par métier n\'a pas de fenêtre d\'essai non plus.');
        // Les micros de la page sont câblés par vente.js, pour le visiteur comme pour l'artisan connecté : sans ce
        // câblage, un micro qui bat ne répond à rien (Xavier, 2026-12-03).
        $racine = dirname(__DIR__, 2);
        self::assertStringContainsString("micros(versDicta, 'Ouvrir Dicta');", (string) file_get_contents($racine . '/public/js/vente.js'));
        self::assertStringContainsString("window.dictaMicros(ouvrir, 'Dicter ma première offre');", (string) file_get_contents($racine . '/public/js/essai.js'));
    }

    public function testChaqueMetierASonAdresseRendueParLeServeur(): void
    {
        $metiers = PresentationControleur::metiers(dirname(__DIR__, 2));
        self::assertCount(13, $metiers);
        foreach ($metiers as $adresse => $m) {
            $page = $this->page('/metiers/' . $adresse);
            self::assertSame(404, $this->visiteur->get('/' . $adresse)->getStatusCode(), "/$adresse : l'adresse courte ne répond plus.");
            self::assertStringContainsString('<html lang="fr-CH" data-page-metier="' . $adresse . '">', $page);
            self::assertStringContainsString('<title>' . htmlspecialchars($m['titre'], ENT_QUOTES) . '</title>', $page);
            self::assertStringContainsString('<h1>' . htmlspecialchars($m['h1'], ENT_QUOTES) . '</h1>', $page);
            self::assertSame(2, substr_count($page, htmlspecialchars($m['intro'], ENT_QUOTES) . '</p>'), "$adresse : l'introduction, grand écran et téléphone.");
            self::assertStringContainsString('<meta name="description" content="' . htmlspecialchars($m['intro'], ENT_QUOTES) . '">', $page);
        }
        $jardinier = $this->page('/metiers/jardinier');
        self::assertStringContainsString('Dicta, pour les jardiniers et paysagistes', $jardinier);
        self::assertStringContainsString('Dictez lors de votre visite.', $jardinier);
        self::assertSame(404, $this->visiteur->get('/metiers/astronaute')->getStatusCode());
        self::assertSame(404, $this->visiteur->get('/metiers')->getStatusCode(), 'La page qui liste les métiers reste à écrire (plan de référencement).');
    }

    public function testSansMetierLaPageSeRegleSurLePeintre(): void
    {
        $page = $this->page();
        self::assertStringContainsString('<html lang="fr-CH" data-page-metier="">', $page);
        self::assertStringContainsString('<title>' . PresentationControleur::TITRE . '</title>', $page);
        self::assertStringContainsString('Une application pour les peintres.', $page);
    }

    public function testUneAdresseDeMetierNeMasqueAucuneRoute(): void
    {
        $c = Monde::conteneur();
        $routes = $c->noyau()->routes();
        $chemins = [];
        foreach ($routes as $route) {
            $chemins[$route->chemin][] = $route->nom;
        }
        foreach (array_keys(PresentationControleur::metiers(dirname(__DIR__, 2))) as $adresse) {
            self::assertSame(['metier_' . str_replace('-', '_', $adresse)], $chemins['/metiers/' . $adresse] ?? [], $adresse);
            self::assertSame(Route::PUBLIC, $routes['metier_' . str_replace('-', '_', $adresse)]->droit);
        }
        self::assertDirectoryDoesNotExist(dirname(__DIR__, 2) . '/public/metiers');
    }

    public function testLesFichiersDeLaPageExistent(): void
    {
        $public = dirname(__DIR__, 2) . '/public';
        $page = $this->page();
        preg_match_all('#"(/(?:img/vente|video)/[^"?]+)"#', $page, $cites);
        self::assertNotEmpty($cites[1]);
        foreach (array_unique($cites[1]) as $chemin) {
            self::assertFileExists($public . $chemin);
        }
        foreach (array_keys(PresentationControleur::metiers(dirname(__DIR__, 2))) as $adresse) {
            $cle = PresentationControleur::metiers(dirname(__DIR__, 2))[$adresse]['cle'];
            self::assertFileExists("$public/img/vente/pdf-$cle-dicte.jpg", 'La démonstration du haut de page montre le PDF du métier.');
        }
        // Scripts et feuille de la page : ni appel au dehors, ni style écrit dans du HTML (CSP fermée).
        foreach (['js/vente.js', 'js/essai.js', 'js/metier.js', 'js/vente-donnees.js', 'css/vente.css'] as $fichier) {
            $contenu = (string) file_get_contents("$public/$fichier");
            self::assertDoesNotMatchRegularExpression('#https?://#', $contenu, $fichier);
            if (str_ends_with($fichier, '.js')) {
                self::assertDoesNotMatchRegularExpression('/(?<![a-z-])style\s*=\s*\\\\?"/', $contenu, "$fichier : un attribut style écrit dans du HTML serait refusé par la CSP.");
            }
            self::assertStringNotContainsString('MAQUETTE-', $contenu, $fichier);
        }
        // Le serveur web ne sert que les extensions de sa liste : la vidéo y est.
        self::assertMatchesRegularExpression('/RewriteCond %\{REQUEST_URI\} !\\\\\.\([^)]*\|mp4\)\$/', (string) file_get_contents("$public/.htaccess"));
    }
}
