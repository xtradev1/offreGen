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
        foreach (['vente-donnees.js', 'vente.js', 'metier.js', 'blocs.js', 'essai.js'] as $script) {
            self::assertMatchesRegularExpression('#<script src="/js/' . preg_quote($script, '#') . '\?v=[0-9a-f]+"></script>#', $page, $script);
        }
        self::assertMatchesRegularExpression('#<link rel="stylesheet" href="/css/vente.css\?v=[0-9a-f]+">\s*<link rel="stylesheet" href="/css/blocs.css\?v=[0-9a-f]+">#', $page);
        self::assertStringNotContainsString('/js/site.js', $page, 'site.js anime des sections que l\'accueil en blocs ne porte plus.');
        foreach (['id="marche"', 'id="suivi"', 'id="gain"', 'id="image"', 'id="suisse"', 'id="tarifs"', 'id="questions"', 'id="appel"', 'id="mt-pilule"'] as $section) {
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
        // Accueil en blocs (2026-12-08) : connecté, les cinq boutons de la page disent « Ouvrir Dicta » et les notes de
        // l'essai sans compte ont quitté la page.
        self::assertSame(5, substr_count($page, '<span class="libelle-essai">Ouvrir Dicta</span>'));
        self::assertStringNotContainsString('Dicter ma première offre', $page);
        self::assertStringNotContainsString('gratuit · Sans compte', $page);
        self::assertStringNotContainsString('Sans carte bancaire.', $page);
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
        self::assertStringContainsString('<p class="desc-c">Dicta transforme vos paroles en offre professionnelle avec vos prestations et vos prix. Vous vérifiez, vous envoyez.</p>', $page);
        self::assertMatchesRegularExpression('#<h1>Encore des offres à taper ce soir(&nbsp;|\x{a0})\? <span class="cv-sol">Dictez-les plutôt\.</span></h1>#u', $page);
        self::assertStringNotContainsString('Une application pour les peintres.', $page);
    }

    public function testLaPageSuitLaMaquetteValidee(): void
    {
        $page = str_replace("\u{a0}", '&nbsp;', $this->page());
        // Xavier, 2026-12-08 : l'accueil en blocs (maquette blocs-12), posé par integrer_blocs.py. La page reste sans
        // style ni image en ligne, et rien de la maquette n'arrive au navigateur.
        foreach (['id="video"', 'data-video-ouvrir', '.mp4', '{#', 'data:image', ' style="', 'Maquette', 'mq-', 'id="fil"', 'id="carte-d"'] as $cache) {
            self::assertStringNotContainsString($cache, $page, $cache);
        }
        // Retours d'audit du 2026-12-08 : balises de partage, cinq modèles montrés sur douze, « J'ai fini » caché tant
        // que l'enregistrement ne tourne pas.
        foreach (['<meta property="og:title" content="' . PresentationControleur::TITRE . '">', '<meta property="og:type" content="website">',
                     '<meta property="og:locale" content="fr_CH">', '<meta name="twitter:card" content="summary">',
                     '<p class="bl-douze">Cinq des 12&nbsp;modèles personnalisables inclus</p>'] as $texte) {
            self::assertStringContainsString($texte, $page);
        }
        self::assertMatchesRegularExpression('#<meta property="og:description" content="[^"]{40,}">#', $page);
        self::assertMatchesRegularExpression('#<meta property="og:url" content="[^"]*/">#', $page);
        self::assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/img/dicta-icone-512\.png">#', $page);
        self::assertFileExists(dirname(__DIR__, 2) . '/public/img/dicta-icone-512.png');
        self::assertStringContainsString('.essai .rec:not(.on) .rec-fin{display:none}', (string) file_get_contents(dirname(__DIR__, 2) . '/public/css/blocs.css'));
        // La fenêtre de l'essai s'ouvre à l'arrêt, sur « Commencer l'enregistrement » (Xavier, 2026-12-08, D-0104).
        self::assertStringContainsString('<div class="rec pret" id="rec">', $page);
        self::assertMatchesRegularExpression('#<button type="button" class="rec-go" id="rec-go">.*?</svg></span>Commencer l(\'|&\#039;)enregistrement</button>#s', $page);
        $essai = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/essai.js');
        self::assertStringContainsString("if (s === 'dicter') { pret(); }", $essai);
        self::assertStringContainsString("$('rec-go').addEventListener('click', demander);", $essai);
        self::assertStringContainsString("navigator.permissions.query({ name: 'microphone' })", $essai, 'La ligne du micro se cache une fois l\'accès donné.');
        self::assertSame(3, substr_count($page, 'Essai gratuit · Sans compte · Sans installation'), 'Une seule façon de dire la gratuité.');
        self::assertStringNotContainsString('abo-min-long', $page, 'Plus de minutes dans la phrase de rentabilité.');
        // D-0134 : contact à la première personne, et dans chaque exemple 2 postes, 1 variante sous la ligne qu'elle remplace, 1 option.
        self::assertStringNotContainsString('ontactez-nous', $page);
        self::assertStringContainsString('>Une question, contactez-moi.</button>', $page);
        self::assertStringContainsString('Options et variantes à part', $page);
        $blocs = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/blocs.js');
        self::assertStringContainsString("v.nature === 'variante' && v.remplace === i", $blocs);
        self::assertStringContainsString('.bl-nat-var{', (string) file_get_contents(dirname(__DIR__, 2) . '/public/css/blocs.css'));
        $donnees = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/vente-donnees.js');
        self::assertSame(1, preg_match('/^window\.DICTA_METIERS = (\{.*\});$/m', $donnees, $json));
        $metiers = json_decode($json[1] ?? '', true, 512, JSON_THROW_ON_ERROR);
        foreach (['peintre', 'sanitaire', 'menuisier', 'paysagiste', 'informatique', 'conseil', 'marketing', 'macon'] as $k) {
            $natures = array_map(static fn (array $l): string => $l['nature'] ?? '', $metiers[$k]['lignes']);
            self::assertSame(['' => 2, 'variante' => 1, 'option' => 1], array_count_values($natures) + [], $k);
            foreach ($metiers[$k]['lignes'] as $l) {
                if (($l['nature'] ?? '') === 'variante') {
                    self::assertArrayNotHasKey('nature', $metiers[$k]['lignes'][$l['remplace']], "$k : la variante remplace un poste");
                    self::assertStringContainsString('En variante', $metiers[$k]['dictee'], $k);
                }
            }
            // Chaque ligne d'exemple est au catalogue de départ, à la même catégorie, unité et prix (D-0144).
            $catalogue = [];
            foreach (\OffreGen\Catalogue\CatalogueFictif::produits($k) as $pr) {
                $catalogue[$pr['designation']] = [$pr['categorie'], $pr['unite'], intdiv($pr['prix_centimes'], 100)];
            }
            foreach ($metiers[$k]['lignes'] as $l) {
                self::assertSame([$l['cat'], $l['u'], $l['p']], $catalogue[$l['nom']] ?? null, "$k : {$l['nom']}");
            }
        }
        self::assertMatchesRegularExpression('#<p class="bl-garantie">.*?</p>\s*<details class="bl-relances bl-detail-tarifs">.*?<div class="bl-inclus">.*?<p class="bl-plus">.*?<p class="bl-tva">.*?</details>#s', $page, 'Détail des tarifs replié sous la garantie.');
        // Les témoignages de la maquette portent des noms inventés : ils restent hors de la page.
        foreach (['id="avis"', 'Montavon', 'Koller', 'Aubry', 'Ils dictent leurs offres.'] as $invente) {
            self::assertStringNotContainsString($invente, $page, $invente);
        }
        // Pas de vidéo tant que Xavier ne l'a pas tournée (16.12) : le premier écran montre la dictée et l'offre qu'elle donne.
        self::assertStringNotContainsString('bl-video', $page);
        self::assertMatchesRegularExpression('#<main class="bl">.*?<section id="marche".*?<section id="suivi".*?<section id="gain".*?<section id="image".*?<section id="suisse".*?<section id="tarifs".*?<section id="questions".*?<section id="appel".*?</main>#s', $page, 'Ordre des blocs.');
        self::assertSame(8, substr_count($page, '<details name="faq"'), 'Une seule réponse ouverte à la fois.');
        self::assertMatchesRegularExpression('#<section id="appel".*?data-onglet-vers="question".*?<div class="fin-form" hidden><div class="carte-form agenda" id="agenda">#s', $page);
        foreach (['<b>Offre prête</b>', '<p class="bl-dit" data-bl="phrase">', '<h2>De vos paroles à votre offre.</h2>', '<p class="bl-chapeau">Plus de temps pour votre métier</p>',
                     '<h3>Retrouvez vos soirées.</h3>', '<h3>Facturez sans tout retaper.</h3>',
                     '<span data-v-out="offres">20</span>&nbsp;offres · <span data-v-out="minutes">35&nbsp;min</span> gagnées',
                     'data-v="35" data-min="5" data-max="60" data-u="min">35&nbsp;min', 'data-v="75" data-min="40" data-max="200" data-u="CHF">75&nbsp;CHF',
                     '<h2>Vos offres. Votre entreprise.</h2>', "<b>Vos dictées restent privées</b><p>Pas d'entraînement sur vos dictées.</p>",
                     '<blockquote><p>«&nbsp;La simplicité n’est pas un hasard, c’est un choix.</p><p>Chaque fonctionnalité de Dicta est pensée pour être utile, simple et fiable. Je prends le temps de bien la concevoir et de la tester pour vous en faire gagner.&nbsp;»</p></blockquote>',
                     'Contactez-moi.</a>', "<h2>Essayez d'abord. Décidez ensuite.</h2>", '<summary><span><b>Toutes les fonctions incluses.</b> Voir le détail et les conditions.</span>', 'Votre navigateur va vous demander l', '<p class="bl-sous">Essai sans compte, puis 5&nbsp;offres gratuites avec votre compte.</p>', '<span data-bl="rentable">Rentabilisé dès votre 2e&nbsp;offre du mois.</span>',
                     '<p class="bl-pour">Une personne pour gérer vos offres.</p>', '<p class="bl-pour">Gérez vos offres à plusieurs.</p>',
                     '<div class="lancement"><div class="in"><p>Essai sans compte · Puis 5&nbsp;offres gratuites</p></div></div>',
                     '<a class="logo-lien" href="#" aria-label="Dicta, haut de la page"><svg class="logo"'] as $texte) {
            self::assertStringContainsString($texte, $page);
        }
        self::assertSame(5, substr_count($page, '<span class="libelle-essai">Dicter ma première offre</span>', (int) strpos($page, '<main'), (int) strpos($page, '</main>') - (int) strpos($page, '<main')), 'Un bouton d\'essai par bloc qui en porte.');
        self::assertSame(1, substr_count($page, 'Infomaniak'), 'Infomaniak dit une fois, dans l\'argument de l\'hébergement.');
        // En-tête des captures de Xavier (2026-12-04) : quatre liens, « Se connecter » visible, menu à cinq entrées.
        self::assertStringContainsString('<nav><a href="#marche">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>', $page);
        self::assertStringContainsString('<a class="entrer" href="/connexion">Se connecter</a>', $page);
        self::assertSame(2, substr_count($page, '<a href="#questions">FAQ</a>'), 'La bande et le pied de page disent « FAQ ».');
        self::assertStringContainsString('<a href="#questions"><span>FAQ</span>', $page);
        self::assertMatchesRegularExpression('#<div class="menu-m" id="menu-m" hidden>(<a href="\#[a-z]+"><span>[^<]+</span><svg[^>]*>.*?</svg></a>){5}</div>#s', $page);
        self::assertStringNotContainsString('mic-tete', $page);
        self::assertStringContainsString('<nav aria-label="Navigation"><h3>Navigation</h3><a href="#marche">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>', $page);
        $public = dirname(__DIR__, 2) . '/public';
        $metier = (string) file_get_contents($public . '/js/metier.js');
        self::assertStringNotContainsString('a[href="#fil"]', $metier, 'Aucun lien du fil ne suit le métier : la navigation dit partout « Comment ça marche ».');
        self::assertStringContainsString("(a === 'prestations' ? 'un prestataire' : 'un artisan')", $metier, 'Une critique nomme le groupe, jamais le métier.');
        self::assertStringNotContainsString("texte($('.hero h1'), w.h1);", $metier, 'Le grand titre ne suit plus le métier touché.');
        // Le simulateur compte le prix au mois (capture 5 de Xavier, 2026-12-08).
        self::assertSame(1, substr_count((string) file_get_contents($public . '/js/vente.js'), 'abo = solo ? 39 : 79'));
        foreach (['/js/blocs.js', '/css/blocs.css'] as $fichier) {
            $contenu = (string) file_get_contents($public . $fichier);
            self::assertStringNotContainsString('Maquette', $contenu, $fichier);
            self::assertStringNotContainsString('mq-', $contenu, $fichier);
            self::assertStringNotContainsString('http', $contenu, $fichier);
        }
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
