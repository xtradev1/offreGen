<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Xavier, 2026-11-15 : « quand l'offre est générée, affiche-la directement en PDF », puis décision D7 A : dans
 * l'application avec PDF.js (livré avec l'application, pas de CDN), les boutons restent en bas.
 */
final class ApercuPdfTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $offre;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->offre = '/offres/' . $this->jeu->offre['a'];
    }

    public function testGenererLOffreMeneAuPdfDansLApplication(): void
    {
        // Client confirmé : « Générer l'offre » mène droit au PDF (sinon, d'abord « Pour qui est cette offre ? », E6).
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = {$this->jeu->offre['a']}");
        $offre = (string) $this->a->get($this->offre)->getContent();
        // Refonte 2026-12 (D-0160) : « Générer l'offre » devient « Envoyer au client » (formulaire d'envoi, l'aperçu en data-apercu).
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/envoyee\" data-partager-envoi [^>]*data-apercu=\"{$this->offre}/apercu\">.*?Envoyer au client</span></button>#s", $offre);

        $r = $this->a->get($this->offre . '/apercu');
        self::assertSame(200, $r->getStatusCode());
        $page = (string) $r->getContent();
        self::assertMatchesRegularExpression("#<div class=\"pdf-pages\" data-pdf=\"{$this->offre}/pdf\" data-worker=\"/js/vendor/pdfjs-[0-9.]+/pdf\.worker\.min\.js\">#", $page);
        self::assertMatchesRegularExpression('#<script type="module" src="/js/apercu-pdf\.js\?v=[0-9a-f]{12}"></script>#', $page);
        // Les gestes suivants restent en bas : Modifier, Facturer, et le PDF à télécharger. L'offre pas encore acceptée,
        // « Facturer » ouvre d'abord la fenêtre qui le dit (W6 ; recette de Xavier, 2026-12-01).
        self::assertStringContainsString("<a class=\"btn grand\" href=\"{$this->offre}\">Modifier</a>", $page);
        self::assertStringContainsString("<a class=\"btn grand\" href=\"{$this->offre}/facturer/accepter\" data-en-feuille>Facturer</a>", $page);
        // « Partager le PDF » (lot 6, D8 ; libellé du chantier 2026-12-05_audit-ux) : le lien du PDF, que le partage du
        // téléphone prend en charge ; apercu-pdf.js écrit « Télécharger le PDF » là où le navigateur ne partage pas de fichier.
        self::assertMatchesRegularExpression("#<a class=\"btn primary grand\" href=\"{$this->offre}/pdf\" download=\"Offre-\d+\.pdf\" data-partager#", $page);
        // Sans JavaScript, un lien ouvre le PDF.
        self::assertStringContainsString("<noscript><p><a href=\"{$this->offre}/pdf\">Ouvrir le PDF</a></p></noscript>", $page);
        // L'en-tête de page des écrans d'avant (base.html.twig, D-0330) imprime le titre tel quel : ses balises ne
        // sortent pas en texte (« Offre 5<span class="pc-seul"> · PDF</span> » à l'écran, constaté le 2026-12-12).
        self::assertMatchesRegularExpression('#<header class="page-head"><div class="t">.*?<h1>[^<]*<span class="pc-seul"> · PDF</span></h1>#s', $page);
        self::assertStringNotContainsString('&lt;span class=&quot;pc-seul&quot;&gt;', $page);
    }

    /**
     * Constat 7 de l'analyse des parcours (Xavier, 2026-11-26) : l'offre envoyée, le bouton principal devient « Retour
     * aux offres » ; « Renvoyer » et « Facturer » restent à côté, et « Modifier » ramène à l'offre (Xavier, 2026-12-01 :
     * « comment je fais pour revoir mon offre ? »). Modifiée depuis l'envoi, elle retrouve « Partager le PDF ».
     */
    public function testEnvoyeeLeBoutonPrincipalRameneAuxOffres(): void
    {
        $id = $this->jeu->offre['a'];
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']}, envoyee_le = '2026-11-07 11:00:00' WHERE id = $id");
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertSame(1, preg_match('#<div class="actionbar apres-envoi" id="actions-apercu">(.*?)</div>#s', $page, $m));
        $barre = $m[1] ?? '';
        self::assertStringContainsString('<a class="btn primary grand" href="/">Retour aux offres</a>', $barre);
        self::assertMatchesRegularExpression("#<a class=\"btn grand\" href=\"{$this->offre}/pdf\" download=\"Offre-\d+\.pdf\" data-partager data-titre=\"[^\"]+\">.*<span data-libelle-partage data-sans-partage=\"Télécharger\">Renvoyer</span></a>#s", $barre);
        self::assertStringContainsString("<a class=\"btn grand\" href=\"{$this->offre}/facturer/accepter\" data-en-feuille>Facturer</a>", $barre);
        self::assertStringContainsString("<a class=\"btn grand\" href=\"{$this->offre}\">Modifier</a>", $barre);

        // Acceptée, « Facturer » ouvre la facture tout de suite.
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = '2026-11-08 09:00:00' WHERE id = $id");
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertStringContainsString("<a class=\"btn grand\" href=\"{$this->offre}/facturer\" data-en-feuille>Facturer</a>", $page);
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = NULL WHERE id = $id");
        self::assertSame(1, substr_count($barre, 'primary'));

        BaseDeTest::pdo()->exec("UPDATE offre SET modifiee_le = '2026-11-07 12:00:00' WHERE id = $id");
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertSame(1, preg_match('#<div class="actionbar" id="actions-apercu">(.*?)</div>#s', $page, $m));
        self::assertMatchesRegularExpression('#<a class="btn primary grand" href="[^"]+/pdf"[^>]*data-partager[^>]*>.*<span data-libelle-partage>Partager le PDF</span></a>#s', $m[1] ?? '');
        self::assertStringNotContainsString('Retour aux offres', $m[1] ?? '');
    }

    public function testLesFichiersDePdfJsSontLivresAvecLApplication(): void
    {
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        if (preg_match('#data-worker="(/js/vendor/pdfjs-([0-9.]+)/pdf\.worker\.min\.js)"#', $page, $m) !== 1) {
            self::fail('Aucun worker de PDF.js désigné par la page.');
        }
        [, $worker, $version] = $m;
        $racine = dirname(__DIR__, 2) . '/public';
        self::assertFileExists($racine . $worker);
        self::assertFileExists($racine . "/js/vendor/pdfjs-$version/pdf.min.js");
        self::assertStringContainsString("/js/vendor/pdfjs-$version/pdf.min.js", (string) file_get_contents($racine . '/js/apercu-pdf.js'), 'le module importe la même version');
    }

    public function testLOffreDUnAutreArtisanReste404(): void
    {
        self::assertSame(404, $this->a->get('/offres/' . $this->jeu->offre['b'] . '/apercu')->getStatusCode());
    }
}
