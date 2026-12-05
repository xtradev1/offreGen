<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La mise en route en cinq étapes, par le registre du commerce (lot 15, R19 à R22 ; MAQUETTE-mise-en-route-registre.html,
 * décisions de Xavier des 30.11 et 01.12). Le registre est le registre factice (Entreprise\RegistreCommerceFactice) : la
 * suite n'appelle jamais le vrai.
 */
final class MiseEnRouteTest extends TestCase
{
    private const MOREL = ['nom' => 'Peinture Morel Sàrl', 'ide' => 'CHE-123.456.789', 'rue' => 'Rue du Stand', 'numero' => '12', 'npa' => '2800', 'localite' => 'Delémont'];

    private Jeu $jeu;
    private Navigateur $a;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET reglages_faits_le = NULL, tva_pour_dix_mille = NULL, adresse_rue = NULL, adresse_numero = NULL,
            adresse_npa = NULL, adresse_localite = NULL, adresse_pays = NULL, adresse = NULL WHERE id = {$this->jeu->a}");
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return (string) $r->getContent();
    }

    /** @return array<string, mixed> */
    private function artisan(): array
    {
        return BaseDeTest::ligne("SELECT entreprise, ide, registre_le, adresse_rue, adresse_numero, adresse_npa, adresse_localite, tva_pour_dix_mille,
            telephone, courriel_contact, contact_nom, reglages_faits_le FROM artisan WHERE id = {$this->jeu->a}");
    }

    public function testCinqEtapesParLeRegistre(): void
    {
        self::assertSame('/bienvenue/entreprise', $this->a->get('/')->headers->get('Location'));
        $un = $this->page('/bienvenue/entreprise');
        foreach (['Étape 1 sur 5', 'Votre entreprise', "Nom de l'entreprise", "Source\u{00A0}: registre du commerce (Zefix)",
                  'href="/bienvenue/entreprise?saisie=main">Elle n\'est pas au registre</a>', 'data-registre="/registre/recherche"', '<a class="btn" href="/bienvenue/joindre">Passer</a>'] as $attendu) {
            self::assertStringContainsString($attendu, $un, $attendu);
        }
        // Le nom tapé au rendez-vous, prêt pour la recherche ; ni voix, ni « Passer le guide », ni IBAN, ni activité.
        self::assertStringContainsString('name="q" type="search" value="Entreprise A"', $un);
        foreach (['Passer le guide', 'name="iban"', 'name="activite"', 'name="arrondi"'] as $absent) {
            self::assertStringNotContainsString($absent, $un, $absent);
        }

        // Sans JavaScript : la recherche au serveur, une entreprise par formulaire.
        $resultats = $this->page('/bienvenue/entreprise?q=peinture+morel');
        self::assertStringContainsString('<b>Peinture Morel Sàrl</b>', $resultats);
        self::assertStringContainsString('Rue du Stand 12, 2800 Delémont', $resultats);

        $choix = $this->a->post('/bienvenue/entreprise/registre', self::MOREL);
        self::assertSame('/bienvenue/entreprise', $choix->headers->get('Location'));
        $a = $this->artisan();
        self::assertSame(['Peinture Morel Sàrl', 'CHE-123.456.789', 'Rue du Stand', '12', '2800', 'Delémont'],
            [$a['entreprise'], $a['ide'], $a['adresse_rue'], $a['adresse_numero'], $a['adresse_npa'], $a['adresse_localite']]);
        self::assertNotNull($a['registre_le']);
        $repris = $this->page('/bienvenue/entreprise');
        self::assertStringContainsString('name="entreprise" value="Peinture Morel Sàrl" readonly', $repris);
        self::assertStringContainsString('name="ide" value="CHE-123.456.789" readonly', $repris);
        self::assertStringContainsString("Tel qu'il est inscrit au registre\u{00A0}: la loi le demande sur vos offres.", $repris);
        self::assertStringContainsString("href=\"/bienvenue/entreprise?chercher=1\">Ce n'est pas la bonne\u{00A0}: chercher à nouveau</a>", $repris);
        self::assertSame('/bienvenue/joindre', $this->a->post('/bienvenue/entreprise', ['adresse_rue' => 'Rue du Stand', 'adresse_numero' => '14', 'adresse_npa' => '2800', 'adresse_localite' => 'Delémont'])->headers->get('Location'));
        self::assertSame('14', $this->artisan()['adresse_numero'], "l'adresse reste modifiable");

        $deux = $this->page('/bienvenue/joindre');
        foreach (['Étape 2 sur 5', 'Pour vous joindre', 'name="telephone"', 'name="courriel_contact"', 'name="contact_nom"',
                  '<label class="puce"><input type="radio" name="tva" value="0">Non assujetti</label>',
                  'Numéro de TVA', 'name="ide" value="CHE-123.456.789 TVA"'] as $attendu) {
            self::assertStringContainsString($attendu, $deux, $attendu);
        }
        foreach (['name="iban"', 'name="arrondi"', 'name="activite"'] as $absent) {
            self::assertStringNotContainsString($absent, $deux, $absent);
        }
        self::assertSame('/bienvenue/logo', $this->a->post('/bienvenue/joindre', ['telephone' => '079 123 45 67', 'courriel_contact' => 'luc@exemple.ch',
            'contact_nom' => 'Luc Morel', 'tva' => '810', 'ide' => 'CHE-123.456.789 TVA'])->headers->get('Location'));
        self::assertStringContainsString('Étape 3 sur 5', $this->page('/bienvenue/logo'));
        self::assertSame('/bienvenue/marque', $this->a->post('/bienvenue/logo', [])->headers->get('Location'));
        self::assertStringContainsString('Étape 4 sur 5', $this->page('/bienvenue/marque'));
        self::assertSame('/bienvenue/catalogue', $this->a->post('/bienvenue/marque', ['modele' => 'bandeau'])->headers->get('Location'));
        $cinq = $this->page('/bienvenue/catalogue');
        foreach (['Étape 5 sur 5', 'Votre catalogue', 'Importer mes anciennes offres', 'Terminer'] as $attendu) {
            self::assertStringContainsString($attendu, $cinq, $attendu);
        }
        // Des produits sans prix ne rouvrent plus « Vos prix » dans la mise en route (P-5).
        BaseDeTest::pdo()->exec("UPDATE produit SET prix_centimes = 0 WHERE artisan_id = {$this->jeu->a}");
        self::assertSame('/', $this->a->post('/bienvenue/catalogue', [])->headers->get('Location'));
        $a = $this->artisan();
        self::assertSame([810, '079 123 45 67', 'luc@exemple.ch', 'Luc Morel', 'CHE-123.456.789'],
            [(int) $a['tva_pour_dix_mille'], $a['telephone'], $a['courriel_contact'], $a['contact_nom'], $a['ide']]);
        self::assertNotNull($a['reglages_faits_le']);
    }

    public function testLeNomReprisEstFigeLAdresseNon(): void
    {
        $this->page('/bienvenue/entreprise');
        $this->a->post('/bienvenue/entreprise/registre', self::MOREL);
        $this->page('/bienvenue/entreprise');
        $this->a->post('/bienvenue/entreprise', ['entreprise' => 'Autre nom', 'ide' => 'CHE-999.999.999', 'adresse_rue' => 'Rue du Stand', 'adresse_numero' => '12', 'adresse_npa' => '2800', 'adresse_localite' => 'Delémont']);
        $this->page('/reglages/entreprise');
        $this->a->post('/reglages', ['entreprise' => 'Encore un autre', 'ide' => 'CHE-999.999.999'], json: true);
        self::assertSame(['Peinture Morel Sàrl', 'CHE-123.456.789'], [$this->artisan()['entreprise'], $this->artisan()['ide']]);
        // Dans les réglages aussi : nom et IDE en lecture seule, et la recherche à nouveau.
        $reglages = $this->page('/reglages/entreprise');
        self::assertStringContainsString('name="entreprise" value="Peinture Morel Sàrl" maxlength="190" readonly', $reglages);
        self::assertMatchesRegularExpression('#name="ide" value="CHE-123\.456\.789"[^>]* readonly#', $reglages);
        self::assertStringContainsString('href="/bienvenue/entreprise?chercher=1&amp;retour=%2Freglages%2Fentreprise"', $reglages);
        // Chercher à nouveau montre la recherche, sans rien effacer.
        self::assertStringContainsString('name="q" type="search" value="Peinture Morel Sàrl"', $this->page('/bienvenue/entreprise?chercher=1'));
        self::assertNotNull($this->artisan()['registre_le']);
    }

    public function testHorsDuRegistreALaMain(): void
    {
        $this->page('/bienvenue/entreprise');
        $this->a->post('/bienvenue/entreprise/registre', self::MOREL);
        $main = $this->page('/bienvenue/entreprise?saisie=main');
        self::assertStringContainsString('Tapez le nom et l\'adresse de votre entreprise.', $main);
        self::assertStringContainsString('placeholder="Facultatif"', $main);
        self::assertStringContainsString('href="/bienvenue/entreprise?chercher=1">Chercher à nouveau dans le registre</a>', $main);
        self::assertStringNotContainsString('readonly', $main);
        // Seul contrôle : le nom et l'adresse sont remplis (B-1). Sans adresse, rien n'est écrit.
        $refus = $this->a->post('/bienvenue/entreprise', ['saisie' => 'main', 'entreprise' => 'Luc Morel, peintre', 'ide' => '',
            'adresse_rue' => '', 'adresse_numero' => '', 'adresse_npa' => '', 'adresse_localite' => '']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('Indiquez le NPA.', (string) $refus->getContent());
        self::assertSame('Peinture Morel Sàrl', $this->artisan()['entreprise']);
        $ok = $this->a->post('/bienvenue/entreprise', ['saisie' => 'main', 'entreprise' => 'Luc Morel, peintre', 'ide' => '',
            'adresse_rue' => 'Rue de la Gare', 'adresse_numero' => '3', 'adresse_npa' => '2950', 'adresse_localite' => 'Courgenay']);
        self::assertSame('/bienvenue/joindre', $ok->headers->get('Location'));
        $a = $this->artisan();
        self::assertSame(['Luc Morel, peintre', null, null], [$a['entreprise'], $a['ide'], $a['registre_le']]);
        // Sans IDE ni registre : le numéro de TVA se tape à l'étape 2.
        self::assertMatchesRegularExpression('#name="ide" value=""[^>]*placeholder="CHE-123\.456\.789 TVA"#', $this->page('/bienvenue/joindre'));
    }

    public function testRegistreEnPanneOuvreLaSaisieALaMain(): void
    {
        $page = $this->page('/bienvenue/entreprise?q=panne');
        self::assertStringContainsString("Le registre du commerce ne répond pas\u{00A0}: remplissez les champs vous-même.", $page);
        self::assertStringContainsString('<input type="hidden" name="saisie" value="main">', $page);
    }

    /**
     * « Passer » (Xavier, 2026-12-04 : « il ne faut pas que ce soit plus tard, il faut que ce soit passer ») : à chaque
     * étape, un lien vers la suivante ; rien n'est enregistré, et aucun bouton ne quitte la mise en route d'un coup. La
     * cinquième n'a que « Terminer », qui la termine.
     */
    public function testPasserMeneALEtapeSuivanteSansRienEnregistrer(): void
    {
        $compte = fn (): array => BaseDeTest::ligne("SELECT entreprise, ide, registre_le, adresse_rue, adresse_npa, adresse_localite, tva_pour_dix_mille,
            telephone, courriel_contact, contact_nom, modele, couleur, logo_fichier, reglages_faits_le FROM artisan WHERE id = {$this->jeu->a}");
        $avant = $compte();
        $suite = ['/bienvenue/entreprise' => 'joindre', '/bienvenue/entreprise?saisie=main' => 'joindre', '/bienvenue/joindre' => 'logo',
                  '/bienvenue/logo' => 'marque', '/bienvenue/marque' => 'catalogue'];
        foreach ($suite as $chemin => $suivante) {
            $page = $this->page($chemin);
            self::assertStringContainsString('<a class="btn" href="/bienvenue/' . $suivante . '">Passer</a>', $page, $chemin);
            foreach (['Plus tard', '/bienvenue/passer', 'form="plus-tard"'] as $absent) {
                self::assertStringNotContainsString($absent, $page, "$chemin : $absent");
            }
            // Le lien mène à l'étape suivante, qui s'ouvre sans rien demander.
            $this->page('/bienvenue/' . $suivante);
        }
        $cinq = $this->page('/bienvenue/catalogue');
        self::assertStringNotContainsString('>Passer</a>', $cinq);
        self::assertStringContainsString('>Terminer</button>', $cinq);
        self::assertSame($avant, $compte(), "Passer n'enregistre rien");
        self::assertNull($compte()['reglages_faits_le']);
        // L'ancienne adresse qui quittait tout n'existe plus ; tant que « Terminer » n'est pas touché, l'accueil y ramène.
        self::assertSame(404, $this->a->post('/bienvenue/passer', [])->getStatusCode());
        self::assertSame('/bienvenue/entreprise', $this->a->get('/')->headers->get('Location'));
        $this->page('/bienvenue/catalogue');
        self::assertSame('/', $this->a->post('/bienvenue/catalogue', [])->headers->get('Location'));
        self::assertNotNull($compte()['reglages_faits_le']);
    }

    public function testTerminerRameneDOuLArtisanVient(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET reglages_faits_le = '2026-11-01 08:00:00' WHERE id = {$this->jeu->a}");
        $o = '/offres/' . $this->jeu->offre['a'];
        // Entré par la carte de l'offre, passé d'étape en étape : « Terminer » ramène à l'offre.
        $this->page('/bienvenue/entreprise?retour=' . rawurlencode($o));
        foreach (['joindre', 'logo', 'marque', 'catalogue'] as $etape) {
            $this->page('/bienvenue/' . $etape);
        }
        self::assertSame($o, $this->a->post('/bienvenue/catalogue', [])->headers->get('Location'));
        $this->page('/bienvenue/joindre?retour=' . rawurlencode("$o/apercu"));
        self::assertSame("$o/apercu", $this->a->post('/bienvenue/catalogue', [])->headers->get('Location'));
        // Une adresse d'ailleurs ne sert pas de retour.
        foreach (['https://ailleurs.example', '//ailleurs.example', '/offres/1?x=<b>'] as $faux) {
            $this->page('/bienvenue/entreprise?retour=' . rawurlencode($faux));
            self::assertSame('/', $this->a->post('/bienvenue/catalogue', [])->headers->get('Location'), $faux);
        }
    }

    public function testImporterSesAnciennesOffresTermineLaMiseEnRoute(): void
    {
        $this->page('/bienvenue/catalogue');
        self::assertSame('/import-catalogue', $this->a->post('/bienvenue/catalogue', ['suite' => 'importer'])->headers->get('Location'));
        self::assertNotNull($this->artisan()['reglages_faits_le']);
    }

    public function testLaRechercheAuRegistre(): void
    {
        $json = static fn (string $q, Navigateur $n): array => (array) json_decode((string) $n->get('/registre/recherche?q=' . rawurlencode($q))->getContent(), true);
        $r = $json('morel', $this->a);
        self::assertSame(['Peinture Morel Sàrl', 'Morel Peinture et Plâtrerie SA', 'Luc Morel, Peinture'], array_column((array) $r['entreprises'], 'nom'));
        $premiere = ((array) $r['entreprises'])[0];
        ksort($premiere);
        $attendue = self::MOREL + ['lieu' => 'Rue du Stand 12, 2800 Delémont'];
        ksort($attendue);
        self::assertSame($attendue, $premiere);
        self::assertSame(['entreprises' => []], $json('mo', $this->a));
        self::assertSame(['entreprises' => [], 'indisponible' => true], $json('panne', $this->a));
        // Hors session : la route n'est pas ouverte.
        $inconnu = new Navigateur(Monde::conteneur(), '198.51.100.40');
        self::assertNotSame(200, $inconnu->get('/registre/recherche?q=morel')->getStatusCode());
    }
}
