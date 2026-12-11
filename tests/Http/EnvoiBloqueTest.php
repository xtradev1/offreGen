<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Adresse\Adresse;
use OffreGen\Compte\Demos;
use OffreGen\Compte\DonneesDeBase;
use OffreGen\Compte\Reglages;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Rien ne part sans les données de base de l'entreprise (lot 15, R25 ; Xavier, 2026-12-01 : « qu'on ne puisse pas envoyer
 * si on n'a pas configuré ces données », « dans tous les cas ») : le nom (le nom provisoire d'une démo ne compte pas),
 * l'adresse, la TVA définie. Remplace l'avertissement du nom provisoire et son « Envoyer quand même » (O7, lot 5).
 * Les comptes du jeu ont ces données (Jeu) ; chaque test en retire une.
 */
final class EnvoiBloqueTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $o;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->o = '/offres/' . $this->jeu->offre['a'];
    }

    public function testLeNomProvisoireSeReconnaitParSonMetier(): void
    {
        self::assertTrue(Demos::estNomProvisoire('Démo Peintre', 'peintre', null));
        // Le nom provisoire depuis le 2026-12-07 : le métier seul.
        self::assertTrue(Demos::estNomProvisoire('Peintre', 'peintre', null));
        self::assertFalse(Demos::estNomProvisoire('Peinture Roux', 'peintre', null));
        self::assertTrue(Demos::estNomProvisoire('Démo Couvreur', 'autre', 'Couvreur'));
        self::assertFalse(Demos::estNomProvisoire('Peinture Morand Sàrl', 'peintre', null));
        self::assertFalse(Demos::estNomProvisoire('Démo Peintre', null, null));
        self::assertFalse(Demos::estNomProvisoire('Démo Plâtrier', 'peintre', ''));
    }

    public function testLesDonneesDeBase(): void
    {
        $adresse = new Adresse('Rue du Stand', '12', '2800', 'Delémont');
        $peintre = ['entreprise' => 'Peinture Morel Sàrl', 'metier' => 'peintre', 'metier_saisi' => null];
        self::assertSame([], DonneesDeBase::manquantes(new Reglages('Peinture Morel Sàrl', 810, true, $adresse), $peintre));
        // « Non assujetti » est un choix.
        self::assertSame([], DonneesDeBase::manquantes(new Reglages('Peinture Morel Sàrl', 0, true, $adresse), $peintre));
        self::assertSame(['tva'], DonneesDeBase::manquantes(new Reglages('Peinture Morel Sàrl', 0, true, $adresse, tvaDefinie: false), $peintre));
        self::assertSame(['adresse'], DonneesDeBase::manquantes(new Reglages('Peinture Morel Sàrl', 810, true), $peintre));
        // Sans NPA ou sans localité, l'adresse manque : « Delémont, le… » ne s'écrirait pas.
        self::assertSame(['adresse'], DonneesDeBase::manquantes(new Reglages('Peinture Morel Sàrl', 810, true, new Adresse('Rue du Stand', '12', '2800', '')), $peintre));
        $provisoire = ['entreprise' => 'Démo Peintre', 'metier' => 'peintre', 'metier_saisi' => null];
        self::assertSame(['nom', 'adresse', 'tva'], DonneesDeBase::manquantes(new Reglages('Démo Peintre', 0, true, tvaDefinie: false), $provisoire));
    }

    private function apercu(): string
    {
        $r = $this->a->get("$this->o/apercu");
        self::assertSame(200, $r->getStatusCode());
        return (string) $r->getContent();
    }

    private function envoyee(): ?string
    {
        $v = BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = {$this->jeu->offre['a']}")['envoyee_le'];
        return is_string($v) ? $v : null;
    }

    /** @return array<string, array{string}> une donnée de base retirée au compte A, par cas */
    public static function manques(): array
    {
        return [
            'nom provisoire' => ["entreprise = 'Démo Peintre', metier = 'peintre', metier_saisi = NULL"],
            'démo au nom provisoire' => ["entreprise = 'Démo Peintre', metier = 'peintre', metier_saisi = NULL, demo = 1, demo_fin = '2026-11-20 10:00:00'"],
            'sans adresse' => ['adresse_rue = NULL, adresse_numero = NULL, adresse_npa = NULL, adresse_localite = NULL, adresse_pays = NULL, adresse = NULL'],
            'sans TVA' => ['tva_pour_dix_mille = NULL'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('manques')]
    public function testSansDonneesDeBaseRienNePart(string $sql): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET $sql WHERE id = {$this->jeu->a}");
        $page = $this->apercu();
        foreach (['data-envoi-bloque', "Votre entreprise d'abord", "Ajoutez le nom, l'adresse et la TVA de votre entreprise, puis envoyez.",
                  'href="/bienvenue/entreprise?retour=%2Foffres%2F' . $this->jeu->offre['a'] . '%2Fapercu">Ajouter mon entreprise</a>',
                  "Revenir à l'aperçu"] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertStringNotContainsString('Envoyer quand même', $page);
        // La route qui note l'envoi refuse aussi : rien n'est noté.
        self::assertSame(409, $this->a->post("$this->o/envoyee", [])->getStatusCode());
        self::assertNull($this->envoyee());
    }

    public function testAvecSesDonneesDeBaseLEnvoiPart(): void
    {
        $page = $this->apercu();
        self::assertStringNotContainsString('data-envoi-bloque', $page);
        self::assertStringContainsString('data-partager', $page);
        self::assertSame(303, $this->a->post("$this->o/envoyee", [])->getStatusCode());
        self::assertNotNull($this->envoyee());
    }

    public function testUneFactureNeSEmetNiNePartSansElles(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = {$this->jeu->offre['a']}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        $this->a->get("$this->o/facturer");
        $refus = $this->a->post("$this->o/facturer", ['genre' => 'finale', 'numero' => '2026-050', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString(htmlspecialchars("La facture n'est pas créée\u{00A0}: ajoutez d'abord le nom, l'adresse et la TVA de votre entreprise.", ENT_QUOTES), (string) $refus->getContent());
        self::assertSame(0, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM facture')['n']);

        // Émise quand tout y est ; puis la TVA retirée (cas d'école) : l'aperçu bloque et l'envoi n'est pas noté.
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 810 WHERE id = {$this->jeu->a}");
        $this->a->get("$this->o/facturer");
        self::assertSame(303, $this->a->post("$this->o/facturer", ['genre' => 'finale', 'numero' => '2026-050', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer'])->getStatusCode());
        $f = (int) BaseDeTest::ligne('SELECT id FROM facture')['id'];
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        $page = (string) $this->a->get("/factures/$f/apercu")->getContent();
        self::assertStringContainsString('data-envoi-bloque', $page);
        self::assertStringContainsString('retour=%2Ffactures%2F' . $f . '%2Fapercu', $page);
        self::assertSame(409, $this->a->post("/factures/$f/envoyee", [])->getStatusCode());
        self::assertNull(BaseDeTest::ligne("SELECT envoyee_le FROM facture WHERE id = $f")['envoyee_le']);
    }
}
