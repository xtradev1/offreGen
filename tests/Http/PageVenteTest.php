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
        foreach (['id="fil"', 'id="clients"', 'id="gain"', 'id="tarifs"', 'id="questions"', 'id="appel"', 'id="mt-pilule"'] as $section) {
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
        self::assertStringContainsString('Ouvrez votre courriel et cliquez sur', $page);
    }

    public function testLEssaiRetientUneDicteeMuetteEtMontreLaConsigneDuCompteEnPremier(): void
    {
        $page = str_replace("\u{a0}", '&nbsp;', $this->page());
        $racine = dirname(__DIR__, 2);
        // Xavier, 2026-12-05, d'après son dessin : l'offre partie, le bloc dit que l'offre est prête, où elle est partie,
        // puis « Et si on continuait ? », trois points, la consigne du compte dans sa carte, et la note dessous.
        self::assertMatchesRegularExpression('#<h3 id="envoi-titre">Votre première offre est prête&nbsp;!</h3>'
            . '<p class="envoi-adresse" role="status">Elle a été envoyée à <b id="envoye-courriel"></b></p>'
            . '<button type="button" class="lien-refaire" id="corriger">Corriger l\'adresse</button></div>'
            . '<div class="envoi-suite"><h3>Et si on continuait&nbsp;\?</h3>'
            . '<ul class="envoi-liste"><li>Retrouvez votre première offre</li><li>Créez 5&nbsp;offres gratuites de plus</li><li>Sans carte bancaire</li></ul>'
            . '<div class="consigne-compte" id="consigne-compte"><p class="consigne-titre"><svg[^>]*>.*?</svg>À vous de jouer&nbsp;!</p>'
            . '<p id="compte-suite">Ouvrez votre courriel et cliquez sur «&nbsp;Créer mon compte gratuit&nbsp;»\.</p></div>'
            . '<p class="note">Courriel introuvable&nbsp;\? Vérifiez vos indésirables\.</p></div></div>#u', $page);
        self::assertSame(1, substr_count($page, 'id="consigne-compte"'));
        foreach (['compte-titre', 'compte-texte', 'Mettez vos prix et votre logo', 'Gardez vos prix', 'Votre offre arrive à'] as $parti) {
            self::assertStringNotContainsString($parti, $page, $parti);
        }
        $essai = (string) file_get_contents($racine . '/public/js/essai.js');
        self::assertStringNotContainsString('compte-titre', $essai);
        self::assertStringNotContainsString('compte-texte', $essai);
        self::assertStringContainsString("\$('consigne-compte').scrollIntoView({ block: 'center' });", $essai);
        // Le micro muet : l'alerte de l'essai reprend la mesure et les textes de l'écran de dictée de l'application.
        self::assertStringContainsString('<p class="reponse" id="rec-refus" role="alert" hidden></p>', $page);
        preg_match_all('/data-silence="([^"]+)"/', (string) file_get_contents($racine . '/templates/_nouvelle_offre.html.twig'), $textes);
        self::assertCount(2, $textes[1]);
        self::assertStringContainsString('var MUET_TITRE = "' . $textes[1][0] . '", MUET_TEXTE = "' . $textes[1][1] . '";', $essai);
        $app = (string) file_get_contents($racine . '/public/js/app.js');
        foreach (['SILENCE_MS', 'SEUIL_VOIX'] as $reglage) {
            self::assertSame(1, preg_match('/const ' . $reglage . ' = ([0-9.]+);/', $app, $valeur), $reglage);
            self::assertStringContainsString('var ' . $reglage . ' = ' . ($valeur[1] ?? '') . ';', $essai, $reglage);
        }
        self::assertStringContainsString('if (sansVoix()) { liberer(); refusMicro(MUET_TITRE, MUET_TEXTE); return; }', $essai, 'Une dictée sans voix ne part pas.');
    }

    public function testLaLimiteDuJourMeneAuCourrielDeLaDerniereOffre(): void
    {
        $page = str_replace("\u{a0}", '&nbsp;', $this->page());
        // Xavier, 2026-12-04 au soir, variante A : deux boutons vers l'étape du courriel, le lien des questions gardé,
        // aucun compteur d'essais.
        self::assertMatchesRegularExpression('#<div class="ecr" data-s="limite"><div class="limite"><h3>Vous avez dicté vos deux offres d\'essai du jour\.</h3>'
            . '<p>[^<]*</p><div class="limite-choix" id="limite-choix" hidden><button type="button" class="btn p g" data-aller="pdf">Recevoir mon offre</button>'
            . '<button type="button" class="btn s g" data-aller="pdf">Créer mon compte gratuit</button></div>'
            . '<p>Ou <a href="\#appel" data-vers-appel>posez-nous votre question</a>\.</p></div></div>#u', $page);
        self::assertStringNotContainsString('Reprendre mon offre</button>', $page);
        self::assertDoesNotMatchRegularExpression('/Essai\s*(&nbsp;)?\d\s*(&nbsp;)?sur/u', $page);
        $essai = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/essai.js');
        self::assertStringContainsString("if (s === 'limite') { limite(); }", $essai);
        self::assertStringContainsString("choix.hidden = !(e.essai && e.essai.etat === 'pret' && e.lignes.length);", $essai);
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
        // La carte de la Suisse : la ville où le chantier est posé porte le micro « Votre chantier » (Xavier, 2026-12-04).
        self::assertStringContainsString("lieu.getAttribute('aria-pressed') === 'true'", (string) file_get_contents($racine . '/public/js/vente.js'));
        self::assertStringContainsString('id="carte-d"', $page);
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
            // La phrase par métier n'est plus dans la page (maquette validée le 2026-12-04) : elle reste sa description.
            self::assertSame(0, substr_count($page, htmlspecialchars($m['intro'], ENT_QUOTES) . '</p>'), "$adresse : la phrase par métier a quitté la page.");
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
        self::assertStringContainsString('<p class="desc-c">Dictez, vérifiez, envoyez. Vos offres sont chiffrées avec vos prix, directement depuis votre téléphone.</p>', $page);
        self::assertStringNotContainsString('Une application pour les peintres.', $page);
    }

    public function testLaPageSuitLaMaquetteValidee(): void
    {
        $page = $this->page();
        // Xavier, 2026-12-04 : la vidéo en une ligne, les études dans le fil, le contact en un seul bloc, sans « Ce que
        // Dicta fait pour vous » ni « Touchez un modèle ou une couleur ».
        // Xavier, 2026-12-04 au soir : la vidéo est cachée tant que la définitive manque. Elle reste dans le gabarit en
        // commentaire Twig (integrer.py, cacher_video) : rien d'elle n'arrive au navigateur.
        foreach (['id="video"', 'video-ligne', 'video-lien', 'data-video-ouvrir', 'id="video-d"', '.mp4', 'Vidéo cachée', '{#'] as $cache) {
            self::assertStringNotContainsString($cache, $page, $cache);
        }
        self::assertMatchesRegularExpression('#<section id="fil".*?<div id="clients" class="clients-c">.*?</section>#s', $page, 'Les études sont dans la section du fil.');
        self::assertStringNotContainsString('<section id="clients"', $page);
        self::assertStringContainsString("disent qu'un artisan les a laissés sans nouvelles.", $page);
        self::assertStringNotContainsString('id="produit"', $page);
        self::assertStringNotContainsString('Touchez un modèle', $page);
        self::assertStringNotContainsString('faq-appel', $page);
        self::assertSame(8, substr_count($page, '<details class="q-f" name="faq"'), 'Une seule réponse ouverte à la fois.');
        self::assertMatchesRegularExpression('#<section id="appel".*?Votre prochaine offre commence par votre voix\..*?data-onglet-vers="question".*?data-onglet-vers="moment".*?<div class="fin-form" hidden><div class="carte-form agenda" id="agenda">#s', $page);
        self::assertSame(1, substr_count($page, 'Toutes les fonctionnalités comprises dans chaque abonnement.'));
        // Textes de Xavier du 2026-12-04 au soir.
        foreach (['<h2 class="faq-t">Vos questions.</h2>', 'Dicta fonctionne aussi sur ordinateur.', 'Offres PDF avec votre en-tête',
                     '<h2>Vos offres avec votre identité.</h2>', 'votre identité visuelle sur chacune de vos offres et factures.',
                     'Mardi après-midi chez Madame Lachat, à Delémont.', 'Mardi à 16&nbsp;h&nbsp;40, chez la cliente', 'Mardi à 16&nbsp;h&nbsp;45, dans la camionnette',
                     '<p>Comme à un collègue, pièce par pièce.</p>', "<h3>L'offre part après votre vérification.</h3>",
                     '<h2>Ce que Dicta vous fait gagner.</h2>', '<p class="reg-titre">Calculez le gain pour votre entreprise.</p>',
                     '<span data-v-out="offres">20</span>&nbsp;offres × <span data-v-out="minutes">30&nbsp;min</span> gagnées sur chacune',
                     '<a class="logo-lien" href="#" aria-label="Dicta, haut de la page"><svg class="logo"'] as $texte) {
            self::assertStringContainsString($texte, str_replace("\u{a0}", '&nbsp;', $page));
        }
        self::assertMatchesRegularExpression('#<h2>Votre voix, vos prix, vos clients(&nbsp;|\x{a0}): tout reste en Suisse\.</h2>#u', $page);
        // Phrases raccourcies par Xavier le 2026-12-04 : formules et arguments de la Suisse.
        foreach (['<p class="pour">Une personne pour gérer vos offres.</p>', '<p class="pour">Gérez vos offres à plusieurs.</p>',
                     "<p class=\"pour\">Dicta s'adapte à vos besoins.</p>", '<b>Hébergement suisse</b><p>Chez Infomaniak.</p>',
                     '<b>Intelligence artificielle en Suisse</b><p>Traitement de vos dictées en Suisse.</p>',
                     "<b>Vos dictées restent privées</b><p>Aucun entraînement de l'IA sur vos dictées.</p>",
                     '<b>Développée dans le Jura</b><p>À Delémont, par XtraDev.</p>'] as $texte) {
            self::assertStringContainsString($texte, $page);
        }
        self::assertSame(1, substr_count($page, 'Infomaniak'), 'Infomaniak dit une fois, dans l\'argument de l\'hébergement.');
        self::assertStringNotContainsString('compris-f', $page, 'La liste « Tout est inclus » n\'est plus répétée dans chaque carte.');
        // En-tête des captures de Xavier (2026-12-04) : quatre liens, « Se connecter » visible, menu à cinq entrées.
        self::assertStringContainsString('<nav><a href="#fil">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>', $page);
        self::assertStringContainsString('<a class="entrer" href="/connexion">Se connecter</a>', $page);
        self::assertSame(2, substr_count($page, '<a href="#questions">FAQ</a>'), 'La bande et le pied de page disent « FAQ ».');
        self::assertStringContainsString('<a href="#questions"><span>FAQ</span>', $page);
        self::assertStringNotContainsString('Questions fréquentes', $page);
        self::assertMatchesRegularExpression('#<div class="menu-m" id="menu-m" hidden>(<a href="\#[a-z]+"><span>[^<]+</span><svg[^>]*>.*?</svg></a>){5}</div>#s', $page);
        self::assertStringNotContainsString('mic-tete', $page);
        self::assertStringContainsString('<span class="l-court">5&nbsp;offres gratuites · Dès 39&nbsp;francs / mois</span>', $page);
        $metier = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/metier.js');
        self::assertStringNotContainsString('a[href="#fil"]', $metier, 'Aucun lien du fil ne suit le métier : la navigation dit partout « Comment ça marche ».');
        self::assertStringContainsString('<nav aria-label="Navigation"><h3>Navigation</h3><a href="#fil">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>', $page);
        self::assertStringContainsString("(a === 'prestations' ? 'un prestataire' : 'un artisan')", $metier, 'Une critique nomme le groupe, jamais le métier.');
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
        // Vidéo cachée (Xavier, 2026-12-04) : son affiche était le seul fichier cité en dur, la liste est vide tant
        // qu'elle l'est. La boucle garde tout fichier que la page citera de nouveau.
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
