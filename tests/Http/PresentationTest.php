<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La page de présentation de Dicta, servie à « / » pour un visiteur sans session : statique, et conforme à la
 * CSP fermée du site (default-src 'self' : ni style en ligne, ni script en ligne, ni ressource d'un autre site).
 * L'artisan connecté trouve à la même adresse la liste de ses offres.
 */
final class PresentationTest extends TestCase
{
    private Navigateur $visiteur;

    protected function setUp(): void
    {
        $this->visiteur = new Navigateur(Monde::conteneur());
    }

    public function testLeVisiteurSansSessionVoitLaPresentation(): void
    {
        $reponse = $this->visiteur->get('/');
        self::assertSame(200, $reponse->getStatusCode());
        $page = (string) $reponse->getContent();
        self::assertStringContainsString('Dictez-les plutôt.', $page);
        self::assertStringContainsString('href="/connexion"', $page);
        self::assertStringContainsString('<meta name="robots" content="noindex">', $page);
    }

    public function testLArtisanConnecteTrouveSesOffres(): void
    {
        new Jeu();
        $artisan = new Navigateur(Monde::conteneur());
        $artisan->connecter('a@exemple.ch');
        $page = (string) $artisan->get('/')->getContent();
        self::assertStringNotContainsString('Dictez votre visite de chantier.', $page);
        self::assertStringContainsString("CHF\u{00A0}250.00", $page);
    }

    public function testLaPageNAPasDAutreAdresseQueDecouvrir(): void
    {
        self::assertSame(404, $this->visiteur->get('/presentation')->getStatusCode());
    }

    public function testLeVisiteurVoitLaPageADecouvrir(): void
    {
        $reponse = $this->visiteur->get('/decouvrir');
        self::assertSame(200, $reponse->getStatusCode());
        $page = (string) $reponse->getContent();
        self::assertStringContainsString('Dictez-les plutôt.', $page);
        self::assertStringContainsString('href="/connexion"', $page);
        self::assertStringContainsString('Dicter ma première offre', $page);
        self::assertStringNotContainsString('Mes offres', $page);
    }

    public function testLArtisanConnecteRevoitLaPageADecouvrir(): void
    {
        new Jeu();
        $artisan = new Navigateur(Monde::conteneur());
        $artisan->connecter('a@exemple.ch');
        $reponse = $artisan->get('/decouvrir');
        self::assertSame(200, $reponse->getStatusCode());
        $page = (string) $reponse->getContent();
        self::assertStringContainsString('Dictez-les plutôt.', $page);
        self::assertSame(3, substr_count($page, 'href="/">Mes offres</a>'), 'En haut, dans le pied de page et dans la barre du pouce.');
        self::assertStringNotContainsString('href="/connexion"', $page);
        self::assertStringNotContainsString('Dicter ma première offre', $page, 'Il a déjà un compte.');
        self::assertStringNotContainsString('Gratuit · Sans compte', $page, 'Il a déjà un compte : les notes des boutons d\'essai ont quitté la page.');
        self::assertStringNotContainsString('class="mic-tete"', $page, 'Le micro de la bande ouvre l\'essai : pas pour lui.');
        self::assertSame(5, substr_count($page, '<span class="libelle-essai">Ouvrir Dicta</span>'), 'Un bouton par bloc qui en porte (accueil en blocs, 2026-12-08).');
    }

    public function testLeLogoDeLApplicationMeneALaPage(): void
    {
        new Jeu();
        $artisan = new Navigateur(Monde::conteneur());
        $artisan->connecter('a@exemple.ch');
        $page = (string) $artisan->get('/')->getContent();
        self::assertStringContainsString('<a class="marque-pc pc-seul" href="/decouvrir"', $page, 'Le logo du menu de gauche, sur ordinateur.');
        foreach (['/clients', '/factures', '/catalogue'] as $chemin) {
            self::assertMatchesRegularExpression('#<header class="bar">.*<a class="vers-site mobile-seul" href="/decouvrir"[^>]*><img class="logo"[^>]*></a></header>#s',
                (string) $artisan->get($chemin)->getContent(), 'Le logo en haut au téléphone : ' . $chemin);
        }
    }

    public function testLaConnexionNAPasDeuxLogos(): void
    {
        self::assertStringNotContainsString('vers-site mobile-seul', (string) $this->visiteur->get('/connexion')->getContent());
    }

    public function testLaPageRespecteLaCspFermee(): void
    {
        $page = (string) $this->visiteur->get('/')->getContent();
        self::assertStringNotContainsString(' style=', $page, 'Un attribut style serait refusé par la CSP.');
        self::assertStringNotContainsString('<style', $page);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $page, 'Un gestionnaire en ligne serait refusé par la CSP.');
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)/', $page, 'Un script en ligne serait refusé par la CSP.');
        // Un lien vers la source d'une étude mène ailleurs sans rien charger : seuls les liens <a> sortent du site.
        self::assertDoesNotMatchRegularExpression('/<(?!a\s)[^>]*\s(?:src|href|action)="(?![\/#])/', $page, 'Une ressource vient d\'un autre site.');
        self::assertDoesNotMatchRegularExpression('/<a\s[^>]*\shref="(?![\/#]|https:\/\/)/', $page, 'Un lien ne mène qu\'à la page, au site ou à une adresse https.');
        preg_match_all('/<a\s[^>]*href="(https?:[^"]+)"[^>]*>/', $page, $sorties);
        foreach ($sorties[0] as $lien) {
            self::assertStringContainsString('rel="noopener', $lien, 'Un lien sortant ne donne pas la page à sa cible.');
        }
    }

    public function testLesRessourcesDeLaPageExistent(): void
    {
        $page = (string) $this->visiteur->get('/')->getContent();
        preg_match_all('/\s(?:src|href)="(\/(?:css|js|img|fonts)\/[^"]+)"/', $page, $trouves);
        self::assertGreaterThanOrEqual(8, count($trouves[1]), 'La feuille, le script et les six modèles au moins.');
        foreach (array_unique($trouves[1]) as $chemin) {
            // L'adresse porte la version de son contenu (fonction fichier(), chantier sans rechargement) : le fichier, sans elle.
            self::assertFileExists(dirname(__DIR__, 2) . '/public' . explode('?', $chemin)[0]);
        }
    }

    public function testLaFeuilleEtLeScriptNAppellentRienDehors(): void
    {
        $public = dirname(__DIR__, 2) . '/public';
        $feuille = (string) file_get_contents($public . '/css/site.css');
        self::assertStringNotContainsString('@import', $feuille);
        self::assertStringNotContainsString('http', $feuille);
        preg_match_all('/url\("([^"]+)"\)/', $feuille, $polices);
        self::assertNotEmpty($polices[1]);
        foreach ($polices[1] as $chemin) {
            self::assertFileExists($public . $chemin);
        }
        self::assertStringNotContainsString('http', (string) file_get_contents($public . '/js/site.js'));
    }
}
