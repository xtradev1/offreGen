<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\Statut;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Compte\FactureAbonnementTest;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les écrans du parcours d'achat d'un compte gratuit (docs/plans/2026-12-06_parcours-achat/SPEC.md, section C ;
 * maquette MAQUETTE-app/achat.js, version retm) : un test par écran et par état. Gratuit avec des offres restantes,
 * dernière offre, offres faites, abonné, facture en retard, abonnement terminé, vente fermée.
 *
 * A est un compte gratuit à 5 offres ; le jeu lui donne une dictée (sans durée) et son offre de CHF 231.25 sans TVA.
 */
final class ParcoursAchatTest extends TestCase
{
    private const IBAN = 'CH9300762011623852957';

    private Jeu $jeu;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-06 10:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5, tva_pour_dix_mille = 0, arrondi_cinq_centimes = 0 WHERE id = {$this->jeu->a}");
    }

    /** @param array<string, string> $vente les réglages VENTE_* ; [] : vente fermée */
    private function connecte(array $vente = FactureAbonnementTest::VENTE): Navigateur
    {
        $env = $vente + ['VENTE_IBAN' => '', 'VENTE_CREANCIER' => '', 'VENTE_RUE' => '', 'VENTE_NPA' => '', 'VENTE_LOCALITE' => '',
            'COURRIELS_REPONSE_A' => 'contact@exemple.ch'];
        $n = new Navigateur(Monde::conteneur($this->horloge, $env));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** Le texte d'une page : insécables en espaces, entités rendues. Les balises restent. */
    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Le texte seul : sans balises, espaces regroupés. */
    private static function texte(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', strip_tags(self::lisible($html)));
    }

    private function page(Navigateur $n, string $chemin): string
    {
        $r = $n->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return self::lisible((string) $r->getContent());
    }

    /**
     * Une dictée prête de A et son offre, d'une ligne à ce prix.
     *
     * @return int l'offre
     */
    private function dictee(int $dureeMs = 120_000, int $prixCentimes = 100_000, string $quand = '2026-12-05 09:00:00'): int
    {
        $portee = new Portee($this->jeu->a);
        $e = (new DepotEnregistrements($this->jeu->base, $portee))->creer(Uuid::v4(), 'x.m4a', 'audio/mp4', 10, 'x.m4a', new \DateTimeImmutable($quand, new \DateTimeZone('UTC')), dureeMs: $dureeMs);
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = '" . Statut::PRET . "', pret_le = '$quand' WHERE id = $e");
        return (new DepotOffres($this->jeu->base, $portee))->creerDepuisEnregistrement($e, 'Offre', [new LigneExtraite('Travaux', 1000, 'forfait', $prixCentimes, false, null)], new \DateTimeImmutable($quand));
    }

    /** @return list<int> les offres créées */
    private function dicter(int $nombre): array
    {
        $offres = [];
        for ($i = 0; $i < $nombre; $i++) {
            $offres[] = $this->dictee(quand: sprintf('2026-12-06 09:%02d:00', $i));
        }
        return $offres;
    }

    /** @return array<string, mixed> */
    private function abonner(string $rythme = 'mois', bool $paye = false): array
    {
        $a = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrir('solo', $rythme, \DateTimeImmutable::createFromInterface($this->horloge->now()), self::IBAN);
        if ($paye) {
            BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 08:00:00' WHERE id = {$a['id']}");
        }
        return $a;
    }

    // C1 : le ruban.

    public function testRubanGratuitAvecDesOffresRestantes(): void
    {
        $n = $this->connecte();
        foreach (['/', '/clients', '/catalogue', '/reglages'] as $ecran) {
            $page = $this->page($n, $ecran);
            self::assertStringContainsString('<div class="ruban-demo ruban-gratuit" role="note">', $page, $ecran);
            self::assertStringContainsString('<b>Plus que 4 offres gratuites</b>', $page, $ecran);
            // D-0316 : un seul bouton principal par écran ; celui du ruban est un bouton simple.
            self::assertStringContainsString('<a class="btn" href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $page, $ecran);
            // Une fenêtre du bas sur chaque écran, une seule : le bouton s'y ouvre.
            self::assertSame(1, substr_count($page, 'data-feuille-page'), $ecran);
        }
        $page = $this->page($n, '/');
        self::assertSame(1, preg_match('#<span class="jauge-offres" aria-hidden="true">(.*?)</span>#', $page, $m));
        self::assertSame(4, substr_count($m[1] ?? '', '<i class="on"></i>'));
        self::assertSame(5, substr_count($m[1] ?? '', '<i'));
        // Deux offres restantes : la couleur d'alerte.
        $this->dicter(2);
        $page = $this->page($n, '/');
        self::assertStringContainsString('<div class="ruban-demo ruban-gratuit ruban-alerte" role="note">', $page);
        self::assertStringContainsString('<b>Plus que 2 offres gratuites</b>', $page);
        self::assertStringContainsString('<a class="btn" href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $page);
        // Une offre sur l'écran de l'offre : sa propre fenêtre du bas sert, aucune seconde.
        self::assertSame(1, substr_count($this->page($n, "/offres/{$this->jeu->offre['a']}"), 'data-feuille-page'));
    }

    public function testRubanDerniereOffreGratuite(): void
    {
        $this->dicter(3);
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<div class="ruban-demo ruban-gratuit ruban-alerte" role="note">', $page);
        self::assertStringContainsString('<b>Dernière offre gratuite</b>', $page);
        self::assertSame(1, preg_match('#<span class="jauge-offres" aria-hidden="true">(.*?)</span>#', $page, $m));
        self::assertSame(1, substr_count($m[1] ?? '', '<i class="on"></i>'));
    }

    public function testRubanOffresGratuitesFaites(): void
    {
        $this->dicter(4);
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<div class="ruban-demo ruban-gratuit ruban-alerte" role="note">', $page);
        self::assertStringContainsString('<b>Vos 5 offres gratuites sont faites</b>', $page);
        self::assertStringNotContainsString('jauge-offres', $page);
        self::assertStringContainsString('href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $page);
    }

    public function testAbonneNiRubanNiCarteNiCompteurDEssai(): void
    {
        $this->dicter(4);
        $this->abonner();
        $n = $this->connecte();
        $page = $this->page($n, '/');
        self::assertStringNotContainsString('ruban-gratuit', $page);
        self::assertStringNotContainsString('class="valeur"', $page);
        // Le plafond gratuit ne parle plus : « Compte d'essai : 0 offre restante » à quelqu'un qui vient de s'abonner.
        self::assertStringNotContainsString("Compte d'essai", $page);
        self::assertStringNotContainsString('offre restante', $page);
        self::assertStringContainsString('<button class="micro-central" type="button" aria-label="Dicter une offre"', $page);
        self::assertStringNotContainsString('verrou', $page);
        // Aucun bouton « S'abonner » : la fenêtre du bas des abonnements n'est pas posée.
        self::assertStringNotContainsString('data-feuille-page', $page);
        // Payé, de même.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $page = $this->page($n, '/');
        self::assertStringNotContainsString('ruban-gratuit', $page);
        self::assertStringNotContainsString("Compte d'essai", $page);
    }

    public function testFactureEnRetardRubanEtCadenasMenentALaFacture(): void
    {
        $this->dicter(4);
        $this->abonner();
        $this->horloge->modify('2026-12-17 10:00:00');
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<div class="ruban-demo ruban-gratuit ruban-alerte" role="note">', $page);
        self::assertStringContainsString('<span><b>Paiement en attente</b> · dictée fermée</span>', $page);
        self::assertStringContainsString('<a class="btn" href="/abonnement">Voir la facture</a>', $page);
        self::assertStringContainsString('<a class="micro-central verrou" href="/abonnement" aria-label="Voir la facture">', $page);
        self::assertStringContainsString('<em class="bulle mobile-seul">Voir la facture</em>', $page);
        self::assertStringNotContainsString("Compte d'essai", $page);
        self::assertStringNotContainsString('class="valeur"', $page, 'Une facture demandée : la carte ne pousse plus à l\'achat.');
    }

    public function testAbonnementTermineRubanEtCadenasReprennent(): void
    {
        $this->dicter(4);
        $this->abonner(paye: true);
        $this->horloge->modify('2027-01-07 10:00:00');
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<b>Abonnement terminé le 6 janvier</b>', $page);
        self::assertStringContainsString('<a class="btn" href="/abonnement/nouveau" data-en-feuille>Reprendre un abonnement</a>', $page);
        self::assertStringContainsString('<a class="micro-central verrou" href="/abonnement/nouveau" data-en-feuille aria-label="S\'abonner pour dicter">', $page);
        self::assertStringContainsString('<em class="bulle mobile-seul">S\'abonner pour dicter</em>', $page);
    }

    // C2 : la carte en haut de « Mes offres ».

    public function testCarteChiffresDesLaPremiereOffre(): void
    {
        $n = $this->connecte();
        $page = $this->page($n, '/');
        // L'offre du jeu, sans durée de dictée : le montant, au singulier, et aucune minute inventée.
        self::assertStringContainsString('<div class="avis valeur">', $page);
        self::assertStringContainsString('<b>CHF 231 chiffrés en 1 offre</b>', $page);
        self::assertStringNotContainsString('de dictée.', $page);
        self::assertStringContainsString('<a class="btn primary" href="/abonnement/nouveau" data-en-feuille>Continuer avec Solo · dès CHF 35 par mois</a>', $page);
        $this->dictee(150_000, 407_875);
        $this->dictee(170_000, 100_000);
        $page = $this->page($n, '/');
        self::assertStringContainsString('<b>CHF 5’310 chiffrés en 3 offres</b>', $page, '231.25 + 4’078.75 + 1’000 = 5’310.');
        self::assertStringContainsString('<span>5 minutes de dictée.</span>', $page);
    }

    public function testCarteAbsenteSansOffre(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET supprimee_le = '2026-12-01 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        self::assertStringNotContainsString('class="valeur"', $this->page($this->connecte(), '/'));
    }

    // C3 : la fenêtre après la 3e et la 4e offre.

    public function testFenetreApresLaTroisiemeEtLaQuatriemeOffreUneFoisChacune(): void
    {
        [$deuxieme, $troisieme, $quatrieme] = $this->dicter(3);
        $n = $this->connecte();
        self::assertStringNotContainsString('data-rappel-achat', $this->page($n, "/offres/$deuxieme"), 'La 2e offre : rien.');
        $page = $this->page($n, "/offres/$troisieme");
        self::assertStringContainsString('<div class="feuille-fond ouvert" data-rappel-achat>', $page);
        self::assertStringContainsString('<h2 id="rappel-titre">Offre prête en 2 minutes</h2>', $page);
        self::assertStringContainsString('<p>Il vous reste 1 offre gratuite.</p>', $page, 'Le compte a déjà dicté sa 4e : il en reste une.');
        self::assertStringContainsString('<a class="btn primary large principal" href="/abonnement/nouveau" data-en-feuille>S\'abonner · dès CHF 35 par mois</a>', $page);
        self::assertStringContainsString("<a class=\"btn large\" href=\"/offres/$troisieme\">Continuer</a>", $page);
        self::assertSame(3, (int) BaseDeTest::ligne("SELECT rappel_offre_vu AS r FROM artisan WHERE id = {$this->jeu->a}")['r']);
        $suivante = $this->page($n, "/offres/$troisieme");
        self::assertStringNotContainsString('data-rappel-achat', $suivante, 'Une seule fois.');
        $page = $this->page($n, "/offres/$quatrieme");
        self::assertStringContainsString('data-rappel-achat', $page);
        self::assertSame(4, (int) BaseDeTest::ligne("SELECT rappel_offre_vu AS r FROM artisan WHERE id = {$this->jeu->a}")['r']);
        // La 3e rouverte après la 4e : le rang déjà montré est dépassé.
        self::assertStringNotContainsString('data-rappel-achat', $this->page($n, "/offres/$troisieme"));
    }

    /**
     * Revue du 6 décembre, correction 3 : le service worker précharge les offres (public/sw.js, en-tête X-Version-Garde).
     * Cette lecture ne montre ni ne note aucune fenêtre : l'artisan n'a rien vu.
     */
    public function testLePrechargementNeConsommeNiLaFenetreNiLaFinGratuite(): void
    {
        [, $troisieme] = $this->dicter(3);
        $n = $this->connecte();
        $prechargee = $n->get("/offres/$troisieme", ['X-Version-Garde' => '2026-12-06 09:01:00']);
        self::assertSame(200, $prechargee->getStatusCode());
        self::assertStringNotContainsString('data-rappel-achat', (string) $prechargee->getContent());
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT rappel_offre_vu AS r FROM artisan WHERE id = {$this->jeu->a}")['r']);
        self::assertStringContainsString('data-rappel-achat', $this->page($n, "/offres/$troisieme"), 'Ouverte ensuite par l\'artisan : elle paraît.');

        [$derniere] = $this->dicter(1);
        $prechargee = (string) $n->get("/offres/$derniere", ['X-Version-Garde' => '2026-12-06 09:00:00'])->getContent();
        self::assertStringNotContainsString('data-fin-gratuite', $prechargee);
        self::assertNull(BaseDeTest::ligne("SELECT fin_gratuite_vue_le AS v FROM artisan WHERE id = {$this->jeu->a}")['v']);
        self::assertStringContainsString('data-fin-gratuite', $this->page($n, "/offres/$derniere"));
    }

    /** Correction 3 : la fenêtre « Offre prête » ne surgit pas sur une offre de plus de 24 heures (comptes existants). */
    public function testFenetreApresLOffreSeulementPourUneOffreDeMoinsDeVingtQuatreHeures(): void
    {
        [, $troisieme] = $this->dicter(2);
        BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-12-05 09:59:59' WHERE id = $troisieme");
        $n = $this->connecte();
        self::assertStringNotContainsString('data-rappel-achat', $this->page($n, "/offres/$troisieme"));
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT rappel_offre_vu AS r FROM artisan WHERE id = {$this->jeu->a}")['r'], 'Rien de noté.');
        BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-12-05 10:00:01' WHERE id = $troisieme");
        self::assertStringContainsString('data-rappel-achat', $this->page($n, "/offres/$troisieme"));
    }

    public function testFenetreApresLOffreDitLesOffresRestantesEtSeTaitPourUnAbonne(): void
    {
        [, $troisieme] = $this->dicter(2);
        $n = $this->connecte();
        $page = $this->page($n, "/offres/$troisieme");
        self::assertStringContainsString('<p>Il vous reste 2 offres gratuites.</p>', $page);
        // Abonné : plus de fenêtre.
        BaseDeTest::pdo()->exec("UPDATE artisan SET rappel_offre_vu = 0 WHERE id = {$this->jeu->a}");
        $this->abonner();
        self::assertStringNotContainsString('data-rappel-achat', $this->page($n, "/offres/$troisieme"));
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT rappel_offre_vu AS r FROM artisan WHERE id = {$this->jeu->a}")['r']);
    }

    // C4 : la fenêtre de la dernière offre gratuite.

    public function testFenetreDeLaDerniereOffreGratuite(): void
    {
        $offres = $this->dicter(4);
        $derniere = end($offres);
        $page = $this->page($this->connecte(), "/offres/$derniere");
        self::assertStringNotContainsString('data-rappel-achat', $page, 'La dernière : la fenêtre de fin, seule.');
        self::assertStringContainsString("C'était votre dernière offre gratuite", $page);
        self::assertSame(1, preg_match('#<div class="feuille-fond ouvert" data-fin-gratuite>(.*?)</div>\s*</div>#s', $page, $m));
        $fenetre = $m[1] ?? '';
        $ordre = ['<a class="btn primary large principal" href="/abonnement/nouveau" data-en-feuille>S\'abonner à Solo</a>',
            '<p class="garantie">30 jours satisfait ou remboursé.</p>', '<a class="btn large" href="/formules">Voir les formules</a>',
            "<p class=\"liens\"><a class=\"lien\" href=\"/offres/$derniere\">Plus tard</a></p>"];
        $position = -1;
        foreach ($ordre as $morceau) {
            $ici = strpos($fenetre, $morceau);
            self::assertNotFalse($ici, $morceau);
            self::assertGreaterThan($position, $ici, $morceau);
            $position = $ici;
        }
    }

    // C5 : le micro au cadenas.

    public function testCadenasAuxOffresGratuitesFaites(): void
    {
        $this->dicter(4);
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<a class="micro-central verrou" href="/abonnement/nouveau" data-en-feuille aria-label="S\'abonner pour dicter">', $page);
        self::assertStringContainsString('<em class="bulle mobile-seul">S\'abonner pour dicter</em><b class="pc-seul">S\'abonner pour dicter</b>', $page);
        self::assertStringNotContainsString('<button class="micro-central"', $page);
        self::assertStringNotContainsString('href="/formules" aria-label="Dicter une offre"', $page);
    }

    public function testCadenasAuQuotaOuvreLaFeuilleQuiDitQuandLaDicteeReprend(): void
    {
        $this->dicter(4);
        $this->abonner(paye: true);
        $this->horloge->modify('2026-12-08 10:00:00');
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 25; $i++) {
            $depot->creer(Uuid::v4(), 'x.m4a', 'audio/mp4', 10, 'x.m4a', new \DateTimeImmutable('2026-12-07 09:00:00', new \DateTimeZone('UTC')));
        }
        $page = $this->page($this->connecte(), '/');
        self::assertStringContainsString('<button class="micro-central verrou" type="button" aria-label="Dicter une offre" aria-keyshortcuts="D" data-enregistrer>', $page);
        self::assertStringContainsString('data-epuise="Vous avez dicté vos 25 offres de ce mois. Votre abonnement se termine le 6 janvier 2027."', $page);
        self::assertStringNotContainsString('class="bulle', $page, 'Abonné : rien à acheter, pas de bulle.');
        self::assertStringNotContainsString('ruban-gratuit', $page);
    }

    public function testUnCompteAuPlafondQuiNEstPasGratuitGardeSonMicro(): void
    {
        // Un essai (date de fin) au bout de ses offres : il ne s'abonne pas ici, son micro ouvre la feuille et son refus.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1, essai_fin = '2026-12-31 22:59:59' WHERE id = {$this->jeu->a}");
        $page = $this->page($this->connecte(), '/');
        self::assertStringNotContainsString('verrou', $page);
        self::assertStringNotContainsString('ruban-gratuit', $page);
        self::assertStringContainsString('<button class="micro-central" type="button" aria-label="Dicter une offre"', $page);
    }

    // C6 : la fenêtre d'abonnement.

    public function testFenetreDAbonnementHabillee(): void
    {
        $this->dicter(4);
        $n = $this->connecte();
        $page = $this->page($n, '/abonnement/nouveau');
        self::assertStringContainsString('<p class="sous">25 offres par mois, 1 utilisateur.</p>', $page);
        self::assertStringContainsString('<a class="choix-rythme" href="/abonnement/nouveau?rythme=mois" aria-current="true"><b>Au mois</b><span>CHF 39 par mois</span><small>Sans engagement</small></a>', $page);
        self::assertStringContainsString('<a class="choix-rythme" href="/abonnement/nouveau?rythme=an"><b>À l\'année</b><span>CHF 35 par mois</span><small>CHF 420 facturés annuellement</small></a>', $page);
        self::assertStringContainsString('<form id="abonnement" method="post" action="/abonnement" data-sortir>', $page);
        self::assertStringContainsString('<button class="btn primary large principal" type="submit">S\'abonner · CHF 39</button>', $page);
        self::assertStringContainsString('<p class="garantie">30 jours satisfait ou remboursé. Au mois, sans engagement.</p>', $page);
        self::assertStringContainsString('<a class="lien" href="/formules" data-sortir>Équipe ou sur mesure</a>', $page);
        $an = $this->page($n, '/abonnement/nouveau?rythme=an');
        self::assertStringContainsString('href="/abonnement/nouveau?rythme=an" aria-current="true"', $an);
        self::assertStringContainsString('S\'abonner · CHF 420</button>', $an);
        self::assertStringContainsString('<p class="garantie">30 jours satisfait ou remboursé.</p>', $an, 'À l\'année : pas « au mois, sans engagement ».');
    }

    public function testVenteFermeeLaFenetreProposeUnAppel(): void
    {
        $this->dicter(4);
        $n = $this->connecte([]);
        $accueil = $this->page($n, '/');
        self::assertStringContainsString('href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $accueil, 'Le ruban reste : la fenêtre dit pourquoi.');
        $page = $this->page($n, '/abonnement/nouveau');
        self::assertStringContainsString("Le paiement en ligne arrive très prochainement. D'ici là, réservez un appel pour vous abonner.", $page);
        self::assertStringContainsString('<a class="btn primary large principal" href="/demander-un-appel" data-sortir>Réserver un appel</a>', $page);
        self::assertStringNotContainsString('choix-rythme', $page);
        self::assertStringNotContainsString('action="/abonnement"', $page);
    }

    // C7 : la page des formules.

    public function testFormulesBasculeChoisirSoloEtGarantie(): void
    {
        $n = $this->connecte();
        $page = $this->page($n, '/formules');
        self::assertStringContainsString('<nav class="bascule" aria-label="Rythme de paiement"><a href="/formules?rythme=mois" aria-current="true"><b>Au mois</b><small>Sans engagement</small></a><a href="/formules?rythme=an"><b>À l\'année</b><small>Facturation annuelle</small></a></nav>', $page);
        self::assertStringContainsString('<h2 class="formules-titre">Choisissez votre formule</h2>', $page);
        self::assertStringContainsString('<a class="btn primary" href="/abonnement/nouveau?rythme=mois" data-en-feuille>Choisir Solo</a>', $page);
        // Comptes Équipe (prototype validé le 14.12) : Équipe s'achète comme Solo.
        self::assertStringContainsString('<a class="btn" href="/abonnement/nouveau?formule=equipe&rythme=mois" data-en-feuille>Choisir Équipe</a>', $page);
        self::assertStringContainsString('<b>30 jours satisfait ou remboursé</b>', $page);
        self::assertStringContainsString('<span>Sur votre premier abonnement.</span>', $page);
        // « Besoin de plus ? » reste sur appel. La carte recommandée est encadrée.
        self::assertSame(0, substr_count($page, '<a class="btn" href="/demander-un-appel">Réserver un appel</a>'));
        self::assertStringContainsString('<a class="btn" href="/demander-un-appel">Parlons-en<svg', $page);
        self::assertSame(1, substr_count($page, '<section class="card formule en-avant" aria-labelledby="formule-solo">'));
        $texte = self::texte($page);
        // D-0356 : le montant facturé sous le prix, puis l'économie ou « Sans engagement. ».
        self::assertStringContainsString('Une personne pour gérer vos offres. 39 francs par mois Facturé chaque mois Sans engagement.', $texte);
        self::assertStringContainsString('Gérez vos offres à plusieurs. 79 francs par mois Facturé chaque mois Sans engagement.', $texte);
        $an = self::texte($this->page($n, '/formules?rythme=an'));
        self::assertStringContainsString('Une personne pour gérer vos offres. 35 francs par mois 420 francs facturés annuellement. Économisez 48 francs par an', $an);
        self::assertStringContainsString('Gérez vos offres à plusieurs. 71 francs par mois 852 francs facturés annuellement. Économisez 96 francs par an', $an);
        self::assertStringContainsString('href="/abonnement/nouveau?rythme=an" data-en-feuille>Choisir Solo</a>', $this->page($n, '/formules?rythme=an'));
    }

    public function testFormulesSansAchatPourUnCompteQuiNEstPasGratuit(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = NULL WHERE id = {$this->jeu->a}");
        $page = $this->page($this->connecte(), '/formules');
        self::assertStringNotContainsString('Choisir Solo', $page);
        self::assertStringNotContainsString('class="bascule"', $page);
        self::assertStringNotContainsString('30 jours satisfait', $page);
        // Il lit les prix, sans titre de choix ni bouton sur les cartes ; « Besoin de plus ? » reste.
        self::assertStringNotContainsString('Choisissez votre formule', $page);
        self::assertStringNotContainsString('Réserver un appel', $page);
        self::assertStringContainsString('<b>39</b> <span>francs par mois</span>', self::lisible($page));
        self::assertStringContainsString('<a class="btn" href="/demander-un-appel">Parlons-en<svg', $page);
    }

    // C8 : la rubrique « Abonnement » des réglages et l'écran de la facture.

    public function testReglagesSansAbonnement(): void
    {
        $this->dicter(4);
        $n = $this->connecte();
        $reglages = $this->page($n, '/reglages');
        // Refonte 2026-12 : la rubrique dans la liste des réglages (refonte/_reglages_liste.html.twig).
        self::assertStringContainsString('<a class="rub" href="/abonnement" aria-current="false">', $reglages);
        self::assertStringContainsString('<b>Abonnement</b><small>Vous avez utilisé vos 5 offres gratuites.</small>', $reglages);
        $page = $this->page($n, '/abonnement');
        self::assertStringContainsString('Vous avez utilisé vos 5 offres gratuites.', $page);
        self::assertStringContainsString('<a class="btn primary large principal" href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $page);
    }

    public function testReglagesAbonneEtatCompteurPaiementRemboursement(): void
    {
        $this->dicter(4);
        $this->abonner(paye: true);
        $this->horloge->modify('2026-12-10 10:00:00');
        $this->dictee(quand: '2026-12-09 08:00:00');
        $this->dictee(quand: '2026-12-09 08:30:00');
        $n = $this->connecte();
        $reglages = $this->page($n, '/reglages');
        self::assertStringContainsString('<b>Abonnement</b><small>Dicta Solo, au mois, jusqu\'au 6 janvier 2027</small>', $reglages);
        $page = $this->page($n, '/abonnement');
        foreach (['Vous êtes abonné à Dicta Solo. 25 offres par mois.', 'Dicta Solo, au mois, jusqu\'au 6 janvier 2027', '2 offres dictées sur 25 jusqu\'au 6 janvier 2027',
                     'Facture du 6 décembre : payée', 'Pour demander un remboursement, écrivez-moi : contact@exemple.ch.'] as $attendu) {
            self::assertStringContainsString($attendu, self::texte($page), $attendu);
        }
    }

    public function testEcranDeLaFactureEnAttente(): void
    {
        $this->dicter(4);
        $this->abonner('an');
        $page = $this->page($this->connecte(), '/abonnement');
        $texte = self::texte($page);
        foreach (['Votre abonnement est ouvert', 'Vous pouvez dicter dès maintenant : 25 offres par mois.', 'Dicta Solo, à l\'année, jusqu\'au 6 décembre 2027',
                     '0 offre dictée sur 25 jusqu\'au 5 janvier 2027', 'Facture du 6 décembre : à payer d\'ici le 11 décembre', 'Votre QR-facture, à payer d\'ici le 11 décembre',
                     'Télécharger la facture (PDF)', 'Annuler cet abonnement'] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        // La rubrique s'ouvre dans le cadre des réglages (2026-12-11) : la liste des rubriques à côté, le micro dans le menu.
        self::assertStringContainsString('<section class="carte liste-rub cache-m" id="liste-rub">', $page);
        self::assertMatchesRegularExpression('#<a class="rub" href="/abonnement" aria-current="true">#', $page);
    }

    public function testUnCompteSansPlafondNAPasDeRubriqueAbonnement(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = NULL WHERE id = {$this->jeu->a}");
        self::assertStringNotContainsString('href="/abonnement"', $this->page($this->connecte(), '/reglages'));
    }
}
