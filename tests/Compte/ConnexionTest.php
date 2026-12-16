<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ConnexionTest extends TestCase
{
    private MockClock $horloge;

    protected function setUp(): void
    {
        new Jeu();
        $this->horloge = new MockClock('2026-11-07 10:00:00', 'UTC');
    }

    private function navigateur(string $ip = '127.0.0.1'): Navigateur
    {
        return new Navigateur(Monde::conteneur($this->horloge), $ip);
    }

    private function lignesJournal(bool $reussi): int
    {
        return BaseDeTest::compter('journal_connexion', 'reussi = ' . ($reussi ? 1 : 0));
    }

    public function testBonMotDePasseRedirigeEtRegenereLaSession(): void
    {
        $n = $this->navigateur();
        $n->get('/connexion');
        $avant = $n->session->getId();
        $reponse = $n->post('/connexion', ['courriel' => 'A@exemple.ch ', 'mot_de_passe' => Jeu::MOT_DE_PASSE]);
        self::assertSame(303, $reponse->getStatusCode());
        self::assertSame('/', $reponse->headers->get('Location'));
        self::assertNotSame($avant, $n->session->getId());
        self::assertSame(200, $n->get('/')->getStatusCode());
        self::assertSame(1, $this->lignesJournal(true));
    }

    public function testMauvaisMotDePasseRend200AvecErreurEtJournal(): void
    {
        $reponse = $this->navigateur()->connecter('a@exemple.ch', 'faux');
        self::assertSame(200, $reponse->getStatusCode());
        self::assertStringContainsString('Courriel ou mot de passe incorrect', (string) $reponse->getContent());
        self::assertSame(1, $this->lignesJournal(false));
    }

    public function testCourrielInconnuRendLaMemeErreur(): void
    {
        $reponse = $this->navigateur()->connecter('personne@exemple.ch', 'faux');
        self::assertSame(200, $reponse->getStatusCode());
        self::assertStringContainsString('Courriel ou mot de passe incorrect', (string) $reponse->getContent());
    }

    public function testSixiemeEssaiRend429MemeAvecLeBonMotDePasse(): void
    {
        $n = $this->navigateur();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(200, $n->connecter('a@exemple.ch', 'faux')->getStatusCode());
        }
        self::assertSame(429, $n->connecter('a@exemple.ch')->getStatusCode());
    }

    public function testLeBlocageViseAussiLAdresseIp(): void
    {
        // Un mot de passe essayé sur beaucoup de comptes : le réseau se ferme au vingtième échec (D-0419).
        $n = $this->navigateur('203.0.113.7');
        for ($i = 0; $i < 19; $i++) {
            $n->connecter("inconnu$i@exemple.ch", 'faux');
        }
        self::assertSame(303, $this->navigateur('203.0.113.7')->connecter('b@exemple.ch')->getStatusCode(), 'Dix-neuf échecs ne ferment pas le réseau.');
        $n->connecter('inconnu19@exemple.ch', 'faux');
        self::assertSame(429, $n->connecter('a@exemple.ch')->getStatusCode());
        // Une autre adresse, pour un autre courriel, n'est pas bloquée.
        self::assertSame(303, $this->navigateur('198.51.100.2')->connecter('b@exemple.ch')->getStatusCode());
    }

    /** Audit du 2026-12-15 (H4) : en IPv6, changer d'adresse dans son préfixe /64 remettait le compteur à zéro. */
    public function testLeBlocageViseToutLePrefixeDUneAdresseIpv6(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->navigateur("2001:db8:1:2::$i")->connecter('a@exemple.ch', 'faux-mot-de-passe');
        }
        self::assertSame(429, $this->navigateur('2001:db8:1:2:aaaa:bbbb:cccc:dddd')->connecter('a@exemple.ch')->getStatusCode());
        // Le préfixe voisin n'est pas touché, et l'adresse exacte reste au journal.
        self::assertSame(303, $this->navigateur('2001:db8:1:3::1')->connecter('a@exemple.ch')->getStatusCode());
        self::assertSame(1, BaseDeTest::compter('journal_connexion', "ip = '2001:db8:1:2::1' AND ip_bloc = 'v6:20010db800010002'"));
    }

    /**
     * Audit du 2026-12-15 (D-0414, réponse A) : cinq mauvais mots de passe tapés par un tiers sur l'adresse d'un artisan
     * le tenaient dehors, lui aussi. Le blocage vise le réseau d'où viennent les échecs.
     */
    public function testUnTiersNeBloquePasLArtisanDepuisUnAutreReseau(): void
    {
        $tiers = $this->navigateur('203.0.113.7');
        for ($i = 0; $i < 5; $i++) {
            $tiers->connecter('a@exemple.ch', 'faux-mot-de-passe');
        }
        self::assertSame(429, $tiers->connecter('a@exemple.ch')->getStatusCode());
        self::assertSame(303, $this->navigateur('198.51.100.2')->connecter('a@exemple.ch')->getStatusCode());
    }

    /** Deux artisans sur le Wi-Fi d'un atelier (Xavier, 2026-12-15, D-0419) : celui qui rate cinq fois attend seul. */
    public function testSurUnReseauPartageCeluiQuiSeTrompeAttendSeul(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->navigateur('203.0.113.7')->connecter('a@exemple.ch', 'faux-mot-de-passe');
        }
        self::assertSame(429, $this->navigateur('203.0.113.7')->connecter('a@exemple.ch')->getStatusCode());
        self::assertSame(303, $this->navigateur('203.0.113.7')->connecter('b@exemple.ch')->getStatusCode());
    }

    /** Une attaque répartie : vingt échecs en une heure sur le même courriel, d'où qu'ils viennent, ferment le courriel. */
    public function testVingtEchecsEnUneHeureFermentLeCourrielPourTousLesReseaux(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            self::assertSame(200, $this->navigateur("198.51.100.$i")->connecter('a@exemple.ch', 'faux-mot-de-passe')->getStatusCode());
        }
        self::assertSame(429, $this->navigateur('203.0.113.99')->connecter('a@exemple.ch')->getStatusCode());
        $this->horloge->modify('+61 minutes');
        self::assertSame(303, $this->navigateur('203.0.113.99')->connecter('a@exemple.ch')->getStatusCode());
    }

    public function testLeBlocageCesseApresQuinzeMinutes(): void
    {
        $n = $this->navigateur();
        for ($i = 0; $i < 5; $i++) {
            $n->connecter('a@exemple.ch', 'faux');
        }
        $this->horloge->modify('+16 minutes');
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
    }

    public function testPostSansJetonRend403(): void
    {
        $n = $this->navigateur();
        $n->get('/connexion');
        $reponse = $n->post('/connexion', ['courriel' => 'a@exemple.ch', 'mot_de_passe' => Jeu::MOT_DE_PASSE], avecJeton: false);
        self::assertSame(403, $reponse->getStatusCode());
        self::assertSame(0, $this->lignesJournal(true));
    }

    public function testPostAvecFauxJetonRend403(): void
    {
        $n = $this->navigateur();
        $n->get('/connexion');
        $reponse = $n->post('/connexion', ['courriel' => 'a@exemple.ch', 'mot_de_passe' => Jeu::MOT_DE_PASSE, '_csrf' => 'invente']);
        self::assertSame(403, $reponse->getStatusCode());
    }

    /** Audit du 2026-12-15 (A09) : ces refus ne laissaient aucune trace. Un inconnu sans session n'écrit rien. */
    public function testUnRefusFaitAUnCompteConnecteResteAuJournalDeSecurite(): void
    {
        $this->navigateur()->get('/admin');
        self::assertSame(0, BaseDeTest::compter('journal_securite'));

        $n = $this->navigateur('203.0.113.7');
        $n->connecter('a@exemple.ch');
        self::assertSame(404, $n->get('/admin')->getStatusCode());
        self::assertSame(403, $n->post('/reglages', ['activite' => 'prestations'], avecJeton: false)->getStatusCode());
        $lignes = BaseDeTest::lire('SELECT genre, detail, ip FROM journal_securite ORDER BY id');
        self::assertSame(['acces_refuse', 'jeton_refuse'], array_column($lignes, 'genre'));
        self::assertSame('203.0.113.7', $lignes[0]['ip']);
        self::assertStringStartsWith('GET admin', (string) $lignes[0]['detail']);
    }

    public function testRouteArtisanSansSessionRedirigeVersConnexion(): void
    {
        $reponse = $this->navigateur()->get('/catalogue');
        self::assertSame(303, $reponse->getStatusCode());
        self::assertSame('/connexion', $reponse->headers->get('Location'));
    }

    public function testDeconnexionFermeLaSession(): void
    {
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        self::assertStringContainsString('action="/deconnexion"', (string) $n->get('/reglages')->getContent());
        self::assertSame(303, $n->post('/deconnexion', [])->getStatusCode());
        self::assertSame(303, $n->get('/catalogue')->getStatusCode());
        // « / » montre désormais la présentation au visiteur sans session (2026-11-20) : plus aucune offre n'y paraît.
        self::assertStringContainsString('Dictez-les plutôt.', (string) $n->get('/')->getContent());
    }

    public function testCompteSupprimeNeGardePasSaSession(): void
    {
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        BaseDeTest::vider();
        self::assertSame(303, $n->get('/catalogue')->getStatusCode());
    }

    /**
     * Revue du 2026-11-18 (M3) : chaque essai refusé pendant le blocage comptait comme un échec et le prolongeait.
     * Quiconque connaît le courriel d'un artisan (il est sur ses offres) le tenait dehors.
     */
    public function testLesEssaisPendantLeBlocageNeLeProlongentPas(): void
    {
        $tiers = $this->navigateur('203.0.113.9');
        for ($i = 0; $i < 5; $i++) {
            $tiers->connecter('a@exemple.ch', 'faux');
        }
        for ($i = 0; $i < 7; $i++) {
            $this->horloge->modify('+2 minutes');
            self::assertSame(429, $tiers->connecter('a@exemple.ch', 'faux')->getStatusCode());
        }
        // 16 minutes après les cinq échecs, l'artisan entre, même si le tiers a continué à frapper.
        $this->horloge->modify('+2 minutes');
        self::assertSame(303, $this->navigateur('198.51.100.4')->connecter('a@exemple.ch')->getStatusCode());
    }

    /** Revue du 2026-11-18 (M5) : une connexion part d'une session neuve, sans rien garder de la précédente. */
    public function testLaConnexionRepartDUneSessionNeuve(): void
    {
        $n = $this->navigateur();
        $n->connecter('a@exemple.ch');
        $n->session->set('laisse_par_a', 'titre de l\'offre de A');
        // Connecté, /connexion renvoie aux offres : le jeton vient d'une page de A, il sert au POST qui suit.
        $n->get('/reglages');
        $jetonAvant = $n->jeton();
        $n->post('/connexion', ['courriel' => 'b@exemple.ch', 'mot_de_passe' => Jeu::MOT_DE_PASSE]);
        self::assertFalse($n->session->has('laisse_par_a'));
        $page = $n->get('/reglages');
        self::assertSame(200, $page->getStatusCode(), (string) $page->headers->get('Location'));
        self::assertNotSame($jetonAvant, $n->jeton());
    }
}
