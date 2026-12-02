<?php

declare(strict_types=1);

namespace OffreGen\Tests\Systeme;

use OffreGen\Http\Conteneur;
use OffreGen\Systeme\Courriel;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les corrections de Xavier sur les courriels du compte (relecture des textes, 2026-12-02 ; chantier
 * 2026-11-24_relecture-textes) : textes exacts, plus de ligne de secours, « mot de passe changé » sans bouton ni lien.
 */
final class CourrielsCorrigesTest extends TestCase
{
    private const NB = "\u{00A0}";
    private Jeu $jeu;
    private Dossiers $dossiers;
    private Conteneur $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->c = Monde::conteneur(new MockClock('2026-11-24 13:35:00', 'UTC'), $this->dossiers->env() + ['APP_URL' => 'https://exemple.test']);
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** @return array{texte: string, html: string} les deux versions du seul courriel écrit */
    private function seulCourriel(): array
    {
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $brut = (string) file_get_contents($courriels[0]);
        $html = strstr($brut, 'Content-Type: text/html');
        self::assertIsString($html, 'Le courriel a une version HTML.');
        return ['texte' => strstr($brut, 'Content-Type: text/html', true) ?: '', 'html' => $html];
    }

    public function testMotDePasseOublie(): void
    {
        $this->c->liensAcces()->demanderOubli('a@exemple.ch');
        $c = $this->seulCourriel();
        self::assertStringContainsString('<p style="margin:0 0 14px;font:16px/1.5 Arial,Helvetica,sans-serif;color:#1F2328">Le lien sert une seule fois et est valable une heure.</p>', $c['html']);
        self::assertStringNotContainsString("ouvrez ce lien dans l'heure", $c['html']);
        self::assertDoesNotMatchRegularExpression('#<p [^>]*></p>#', $c['html'], 'Le texte vidé ne laisse pas de paragraphe vide.');
        self::assertMatchesRegularExpression('#/mot-de-passe/[A-Za-z0-9_-]{20,}#', $c['texte'], 'La version texte garde le lien du bouton.');
    }

    public function testCompteOuvert(): void
    {
        $this->c->liensAcces()->envoyerAcces('a@exemple.ch');
        self::assertStringContainsString(
            'Le lien sert une seule fois. Passé ce délai, demandez un nouveau lien en cliquant sur «' . self::NB . 'Mot de passe oublié' . self::NB . '» sur la page de connexion.',
            html_entity_decode($this->seulCourriel()['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        );
    }

    public function testMotDePasseChangeSansBoutonNiLien(): void
    {
        $this->c->liensAcces()->prevenirMotDePasseChange($this->jeu->a);
        $c = $this->seulCourriel();
        $html = html_entity_decode($c['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        self::assertStringContainsString('Le mot de passe de votre compte a été changé le mardi 24 novembre à 14' . self::NB . 'h' . self::NB . '35.</p>', $html);
        self::assertStringContainsString("Ce n'était pas vous" . self::NB . '? Réinitialisez votre mot de passe dans les plus brefs délais et contactez le support.', $html);
        self::assertStringNotContainsString("Si c'était vous", $html);
        self::assertStringNotContainsString('<a ', $c['html'], 'Ni bouton ni lien.');
        self::assertStringNotContainsString('mot-de-passe/oubli', $c['texte'].$c['html']);
    }

    public function testDicteeEchoueeAuTexteDeXavier(): void
    {
        $lien = 'https://exemple.test/enregistrements/u1';
        $courriel = Courriel::dicteeEchouee(new \DateTimeImmutable('2026-11-24 13:35:00', new \DateTimeZone('UTC')), $lien);
        $html = html_entity_decode($courriel->enHtml('Dicta', 'https://exemple.test'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $p = '<p style="margin:0 0 14px;font:16px/1.5 Arial,Helvetica,sans-serif;color:#1F2328">';
        self::assertStringContainsString('>Votre offre reste à générer</h1>', $html);
        self::assertStringContainsString($p . 'Un incident technique a interrompu le traitement de votre dictée du mardi 24 novembre à 14' . self::NB . 'h' . self::NB . '35.<br>Votre crédit est conservé.</p>' . $p . 'Vous pouvez relancer la création de votre offre en un clic.</p>', $html);
        self::assertStringContainsString('<a href="' . $lien . '"', $html);
        self::assertStringContainsString('>Réessayer maintenant</a>', $html);
        self::assertStringContainsString($p . 'Vous pouvez également effectuer une nouvelle dictée.</p>', $html);
        self::assertStringNotContainsString('pas pu être traitée', $html);

        $texte = $courriel->enTexte('Dicta');
        self::assertStringContainsString("Votre offre reste à générer.\r\n\r\nUn incident technique a interrompu le traitement de votre dictée du mardi 24 novembre à 14" . self::NB . 'h' . self::NB . "35.\r\nVotre crédit est conservé.\r\n\r\nVous pouvez relancer la création de votre offre en un clic.\r\n$lien\r\n\r\nVous pouvez également effectuer une nouvelle dictée.", $texte);
        self::assertDoesNotMatchRegularExpression("/(?<!\r)\n/", $texte, 'Aucun saut de ligne nu dans la version texte.');
    }

    public function testAucunCourrielNeGardeLaLigneDeSecours(): void
    {
        $courriel = Courriel::offrePrete('https://exemple.test/offres/1');
        $html = $courriel->enHtml('Dicta', 'https://exemple.test');
        self::assertStringNotContainsString('ne fonctionne pas', $html);
        self::assertSame(1, substr_count($html, 'https://exemple.test/offres/1'), 'Le lien n\'est plus que dans le bouton.');
        self::assertStringContainsString("\r\nhttps://exemple.test/offres/1", $courriel->enTexte('Dicta'), 'La version texte garde le lien.');
    }
}
