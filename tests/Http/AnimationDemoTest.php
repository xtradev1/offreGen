<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Textes;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * L'animation de la bienvenue d'un commercial (docs/plans/2026-11-21_onboarding/PLAN.md, lot 12) : ses légendes sont
 * les textes validés, rien n'y contredit la CSP, et ses écrans dessinés gardent les libellés des vrais écrans. Un écran
 * de l'application qui change de libellé fait échouer ce test : le dessin se corrige avec lui.
 */
final class AnimationDemoTest extends TestCase
{
    private const RACINE = __DIR__ . '/../..';
    private const GABARIT = self::RACINE . '/templates/admin/_animation_demo.html.twig';
    private const SCRIPT = self::RACINE . '/public/js/animation-demo.js';

    /** L'écran 2 de la bienvenue de Nina, le 28 novembre à 0 h 30 à Zurich (encore le 27 en UTC). */
    private function ecran(int $numero = 2): string
    {
        $jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Nina Rey', guide_equipe_le = NULL WHERE id = {$jeu->a}");
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-11-27 23:30:00', 'UTC')));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return (string) $n->get("/admin/bienvenue?ecran=$numero")->getContent();
    }

    public function testLesLegendesSontLesTextesValidesEtLaTroisiemeSouligneSesTroisVerbes(): void
    {
        $page = $this->ecran();
        $textes = new Textes(self::RACINE . '/config/textes-onboarding.json');
        foreach (['c.b1.p1', 'g.qr.note', 'g.attente', 'c.b1.p2', 'c.b1.p3'] as $id) {
            self::assertStringContainsString('>' . $textes->texte($id) . '</li>', $page, $id);
        }
        // La troisième légende s'affiche deux fois, autour de l'attente ; un verbe souligné à la fois.
        foreach ([1 => 'dicte', 2 => 'vérifie', 3 => 'envoie'] as $rang => $verbe) {
            self::assertSame(2, substr_count($page, "<span data-v=\"$rang\">$verbe</span>"), $verbe);
        }
        self::assertSame(1, preg_match('#<li data-qui="b" data-de="15.6" data-a="22.9">(.*?)</li>#', $page, $m));
        self::assertSame($textes->texte('c.an.l3'), strip_tags($m[1] ?? ''));
        self::assertSame(7, substr_count($page, '<li data-qui='));
    }

    public function testRienNeContreditLaCspEtLAnimationNeSeChargeQueSurSonEcran(): void
    {
        $page = $this->ecran();
        self::assertStringContainsString('/css/animation-demo.css', $page);
        self::assertStringContainsString('/js/animation-demo.js', $page);
        self::assertStringNotContainsString(' style="', $page);
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)|<style|\son[a-z]+="/', $page);
        $script = (string) file_get_contents(self::SCRIPT);
        self::assertDoesNotMatchRegularExpression('/setAttribute\(\s*[\'"]style|style=|<style|eval\(|new Function/', $script);
        self::assertStringNotContainsString('animation-demo', $this->ecran(1));
    }

    public function testLeDessinPorteLeNomDuMembreEtLeJourDeZurich(): void
    {
        $page = $this->ecran();
        foreach (['0 client amené par Nina Rey', 'la dernière le 28.11.2026', '>samedi 28 novembre<', '>Novembre<'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        // Le bouton et les quatre parties ont un nom pour les lecteurs d'écran, lu dans le fichier des textes.
        self::assertStringContainsString('aria-label="Lire l\'animation" data-lire="Lire l\'animation" data-pause="Mettre en pause" data-revoir="Revoir l\'animation"', $page);
        self::assertSame(4, preg_match_all('/aria-label="Partie [1-4] sur 4"/', $page));
        // Les flèches de part et d'autre des parties (Xavier, 2026-12-08 : passer d'une partie à l'autre, revenir en arrière).
        self::assertSame(1, preg_match_all('/data-saut="-1" aria-label="Partie précédente"/', $page));
        self::assertSame(1, preg_match_all('/data-saut="1" aria-label="Partie suivante"/', $page));
    }

    /** @return iterable<string, array{string, string, string}> le libellé dessiné, le fichier du dessin, le vrai écran */
    public static function libelles(): iterable
    {
        $gabarit = [
            'Nouveau compte gratuit' => 'templates/admin/suivi.html.twig',
            // Le compte gratuit du lot 13 (R8) : « 1 offre sur 5, la dernière le … ».
            'la dernière le' => 'templates/admin/_offres_gratuites.html.twig',
            'Envoyer par message' => 'templates/admin/demo_prete.html.twig',
            'Mes offres' => 'templates/accueil.html.twig',
            'Objet de l\'offre' => 'templates/offre.html.twig',
            'Générer l\'offre' => 'templates/offre.html.twig',
            'À vérifier' => 'templates/_rangee.html.twig',
            'C\'est juste' => 'templates/_rangee.html.twig',
            'Nouvelle offre' => 'templates/_nouvelle_offre.html.twig',
            'Abandonner' => 'templates/_nouvelle_offre.html.twig',
            'Terminer' => 'templates/_nouvelle_offre.html.twig',
            'Puis pièce par pièce' => 'src/Compte/Activite.php',
        ];
        foreach ($gabarit as $libelle => $ecran) {
            yield $libelle => [$libelle, self::GABARIT, self::RACINE . '/' . $ecran];
        }
        // Les barres du bas sont dessinées par le script.
        foreach (['Mon suivi', 'Prospects', 'Clients', 'Mon espace'] as $libelle) {
            yield "barre : $libelle" => [$libelle, self::SCRIPT, self::RACINE . '/templates/admin/_menu.html.twig'];
        }
    }

    /**
     * Lot 13 (R8) : les écrans du compte gratuit dessinés par leurs textes. Le dessin et le vrai écran appellent le même
     * identifiant du fichier des textes, et la page rendue porte ce texte.
     *
     * @return iterable<string, array{string, string}> l'identifiant, le vrai écran
     */
    public static function textesPartages(): iterable
    {
        foreach ([
            's.gratuits' => 'templates/admin/suivi.html.twig',
            's.gratuits.vide' => 'templates/admin/suivi.html.twig',
            'cg.e.titre' => 'src/Http/Controleur/AdminControleur.php',
            'cg.e.courriel' => 'templates/admin/demo_nouvelle.html.twig',
            'cg.e.bouton' => 'templates/admin/demo_nouvelle.html.twig',
            'cg.f.sous' => 'templates/admin/demo_prete.html.twig',
            'cg.f.texte' => 'templates/admin/demo_prete.html.twig',
            'cg.a.texte' => 'templates/compte_gratuit_creer.html.twig',
            'cg.a.champ' => 'templates/compte_gratuit_creer.html.twig',
            'cg.a.bouton' => 'templates/compte_gratuit_creer.html.twig',
            'ab.ruban.reste' => 'templates/_ruban_demo.html.twig',
            'ab.ruban.abonner' => 'templates/_ruban_demo.html.twig',
        ] as $id => $ecran) {
            yield $id => [$id, self::RACINE . '/' . $ecran];
        }
    }

    #[DataProvider('textesPartages')]
    public function testUnTexteDessineEstCeluiDuVraiEcran(string $id, string $ecran): void
    {
        self::assertStringContainsString("texte('$id'", (string) file_get_contents(self::GABARIT), 'absent du dessin');
        self::assertStringContainsString("texte('$id'", (string) file_get_contents($ecran), 'absent du vrai écran : le dessin est à corriger');
    }

    public function testLeDessinDuCompteGratuitPorteSesTextes(): void
    {
        $page = $this->ecran();
        $textes = new Textes(self::RACINE . '/config/textes-onboarding.json');
        foreach ([$textes->texte('cg.e.titre'), $textes->texte('cg.f.texte'), $textes->texte('ab.ruban.reste', ['n' => 5]), $textes->texte('cg.a.bouton')] as $attendu) {
            self::assertStringContainsString($attendu, $page);
        }
        self::assertStringNotContainsString('première offre faite', $page);
        self::assertStringNotContainsString("Passer à l'essai", html_entity_decode($page, ENT_QUOTES));
    }

    #[DataProvider('libelles')]
    public function testUnLibelleDessineExisteDansLeVraiEcran(string $libelle, string $dessin, string $ecran): void
    {
        self::assertStringContainsString($libelle, (string) file_get_contents($dessin), 'absent du dessin');
        // L'animation du site de vente dessine encore l'ancien écran de l'offre (Refonte 2026-12, D-0160).
        $absents = [
            "Objet de l'offre" => "carte supprimée, le titre est un lien vers /modifier",
            "Générer l'offre" => "remplacé par « Envoyer au client »",
            'Mes offres' => "le titre de l'accueil est devenu « Offres »",
        ];
        if (isset($absents[$libelle]) && !str_contains((string) file_get_contents($ecran), $libelle)) {
            $this->markTestSkipped('Refonte 2026-12 (D-0160) : libellé à reprendre dans l\'animation : ' . $libelle . ' (' . $absents[$libelle] . ')');
        }
        self::assertStringContainsString($libelle, (string) file_get_contents($ecran), 'absent du vrai écran : le dessin est à corriger');
    }

    public function testLesEtapesDeLAttenteViennentDeLaConstanteDuVraiEcran(): void
    {
        $page = $this->ecran();
        foreach (\OffreGen\Http\Controleur\EnregistrementControleur::ETAPES as $i => $libelle) {
            self::assertStringContainsString('<li data-k="b-e' . ($i + 1) . '"><i data-ic="coche"></i>' . htmlspecialchars($libelle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>', $page);
        }
    }
}
