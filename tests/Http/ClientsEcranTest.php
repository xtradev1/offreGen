<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Adresse\Adresse;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Sous-chantier 17 (maquette validée par Xavier le 2026-11-12) : onglet Clients, fiche qui monte, « Client de
 * l'offre » (variante B). Une fiche ne naît que lorsque l'artisan la crée ou confirme le nom dicté.
 */
final class ClientsEcranTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private DepotClients $clients;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->clients = new DepotClients($this->jeu->base, new Portee($this->jeu->a));
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return (string) $r->getContent();
    }

    private function fiche(string $nom, ?string $adresse = null): int
    {
        $a = $adresse === null ? new Adresse() : (Adresse::depuisTexte($adresse) ?? throw new \LogicException("adresse illisible : $adresse"));
        return $this->clients->creer(['nom' => $nom, 'adresse' => $a, 'telephone' => null, 'courriel' => null], $this->jeu->maintenant);
    }

    private function offreA(): string
    {
        return '/offres/' . $this->jeu->offre['a'];
    }

    /** @return array<string, mixed> */
    private function clientDeLOffre(): array
    {
        return BaseDeTest::ligne("SELECT client_id, client_dicte, lieu_dicte FROM offre WHERE id = {$this->jeu->offre['a']}");
    }

    public function testLaListeSeRangeSansCiviliteEtDitLesOffres(): void
    {
        $rossi = $this->fiche('Mme Rossi', "Rue du Stand 3\n2800 Delémont");
        $this->fiche('M. Schaller', "Route de Glovelier 21\n2854 Bassecourt");
        $this->fiche('Famille Chappuis');
        (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->rattacherClient($this->jeu->offre['a'], $rossi, $this->jeu->maintenant);

        $page = $this->page('/clients');
        self::assertStringContainsString('aria-current="page">', $page);
        self::assertStringContainsString('href="/clients" aria-current="page"', $page);
        // Chappuis, Client a, Rossi, Schaller : « Mme », « M. » et « Famille » ne comptent pas.
        $positions = array_map(static fn (string $n): int|false => strpos($page, "<b>$n</b>"), ['Famille Chappuis', 'Client a', 'Mme Rossi', 'M. Schaller']);
        self::assertNotContains(false, $positions);
        $tries = $positions;
        sort($tries);
        self::assertSame($tries, $positions);
        // Refonte 2026-12 (D-0160) : la liste dit le nombre d'offres et le montant proposé (plus « la dernière le … »).
        self::assertStringContainsString("Delémont&nbsp;· 1&nbsp;offre<span class=\"m-seul m-bloc\">CHF\u{00A0}250.00 proposés</span>", $page);
        self::assertStringContainsString('Bassecourt&nbsp;· aucune offre', $page);
        self::assertStringContainsString('data-texte="mme rossi delemont"', $page, 'la recherche ignore accents et majuscules');
        self::assertStringContainsString('4 clients', $page);
    }

    /**
     * La fenêtre « Nouveau client » s'ouvre par-dessus la fiche de l'écran : leurs formulaires et leurs champs n'ont pas le
     * même id. En double, « Ajouter » (form="client") envoyait la fiche de derrière (campagne Haiku, 09.12).
     */
    public function testLaFicheDeLEcranNePartagePasSesIdAvecNouveauClient(): void
    {
        $ecran = $this->page('/clients/' . $this->jeu->client['a']);
        $nouveau = $this->page('/clients/nouveau');
        self::assertStringContainsString('<form id="client" ', $nouveau);
        self::assertStringContainsString('form="client"', $nouveau);
        self::assertStringContainsString('<form id="fiche-client" ', $ecran);
        foreach (['client', 'nom', 'telephone', 'courriel', 'adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite', 'adresse_pays'] as $id) {
            if (str_contains($nouveau, 'id="' . $id . '"')) {
                self::assertStringNotContainsString('id="' . $id . '"', $ecran, $id);
            }
        }
        self::assertStringContainsString('<label for="fiche-adresse_rue">Rue</label>', $ecran);
    }

    /**
     * Recette de Xavier du 14.12, au téléphone : la fiche monte dans une fenêtre faite pour elle (titre au nom du client,
     * ni en-tête de l'écran, ni carte, ni « Nouvelle offre », que le micro de la barre du bas fait déjà) ; après « Ajouter »,
     * la fenêtre reçoit cette fiche, plus l'écran Clients entier. Sur PC, « Ajouter » mène toujours à l'écran.
     */
    public function testLaFicheMonteDansLaFenetreDuTelephone(): void
    {
        $id = $this->fiche('Mme Rossi', "Rue du Stand 3\n2800 Delémont");
        (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->rattacherClient($this->jeu->offre['a'], $id, $this->jeu->maintenant);

        $liste = $this->page('/clients');
        self::assertStringContainsString("href=\"/clients/$id\" data-fiche-m=\"/clients/$id/fiche\"", $liste, 'la rangée ouvre la fenêtre au téléphone');
        self::assertStringNotContainsString('<div class="fiche-act">', $liste, 'sans téléphone ni courriel, pas de rangée de boutons');
        self::assertDoesNotMatchRegularExpression('#class="btn primary" type="button" data-enregistrer>.*?Nouvelle offre</button>#s', $liste);

        $fenetre = $this->page("/clients/$id/fiche");
        self::assertStringContainsString('<h1>Mme Rossi</h1>', $fenetre, 'le titre de la fenêtre est le nom du client');
        self::assertStringContainsString('<div class="page fiche-fenetre fiche-ouverte" data-feuille-haute>', $fenetre);
        self::assertStringContainsString('<form id="fen-client" class="f-form" method="post" action="/clients/' . $id . '" data-auto>', $fenetre);
        self::assertStringContainsString('<label for="fen-adresse_rue">Rue</label>', $fenetre, 'ses id ne sont pas ceux de la fiche derrière');
        self::assertStringNotContainsString('id="fiche-', $fenetre);
        self::assertDoesNotMatchRegularExpression('#class="btn primary" type="button" data-enregistrer>.*?Nouvelle offre</button>#s', $fenetre);
        self::assertStringNotContainsString('tete-fiche', $fenetre);
        self::assertStringNotContainsString('class="carte', $fenetre);
        self::assertStringContainsString('<a class="mini-l" href="/offres/' . $this->jeu->offre['a'] . '" data-sortir>', $fenetre, 'une offre quitte la fenêtre');

        // « Ajouter » depuis la fenêtre du téléphone : la fiche de la fenêtre ; depuis le PC : l'écran.
        $tel = $this->a->post('/clients', ['nom' => 'M. Schaller', 'fenetre' => '1']);
        $nouveau = (int) BaseDeTest::ligne("SELECT id FROM client WHERE nom = 'M. Schaller'")['id'];
        self::assertSame("/clients/$nouveau/fiche", $tel->headers->get('Location'));
        $this->page('/clients/nouveau');
        $pc = $this->a->post('/clients', ['nom' => 'Famille Chappuis']);
        self::assertMatchesRegularExpression('#^/clients/\d+$#', (string) $pc->headers->get('Location'));

        // Nom effacé dans la fenêtre, sans JavaScript de secours : le refus revient dans la fiche de la fenêtre.
        $this->page('/clients/nouveau');
        $refus = $this->a->post("/clients/$id", ['nom' => '', 'fenetre' => '1']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('<form id="fen-client"', (string) $refus->getContent());
        $this->page('/clients/nouveau');
        self::assertSame("/clients/$id/fiche", $this->a->post("/clients/$id", ['nom' => 'Mme Rossi', 'fenetre' => '1'])->headers->get('Location'));

        // La fiche d'un autre artisan ne s'ouvre pas.
        self::assertSame(404, $this->a->get('/clients/' . $this->jeu->client['b'] . '/fiche')->getStatusCode());
    }

    public function testLaFicheSEnregistreAuFilDeLaSaisie(): void
    {
        $id = $this->jeu->client['a'];
        $fiche = $this->page("/clients/$id");
        self::assertStringContainsString('data-auto', $fiche);
        // Refonte 2026-12 (D-0160) : la fiche est dans l'écran Clients (aside.fiche) ; « Aucune offre. » sous « Offres ».
        self::assertStringContainsString('<aside class="carte fiche">', $fiche);
        self::assertStringContainsString('<p class="muted">Aucune offre.</p>', $fiche);

        // Adresse en champs séparés : rue, numéro, NPA, localité, pays ; la localité prend son nom officiel.
        foreach (['adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite', 'adresse_pays'] as $champ) {
            self::assertStringContainsString('name="' . $champ . '"', $fiche);
        }
        self::assertStringNotContainsString('<textarea', $fiche);
        $ok = $this->a->post("/clients/$id", ['nom' => ' Mme  Rossi ', 'adresse_rue' => 'Rue du Stand', 'adresse_numero' => '3', 'adresse_npa' => '2800',
            'adresse_localite' => 'delemont', 'adresse_pays' => 'CH', 'telephone' => '079 555 44 10', 'courriel' => ''], json: true);
        // D-0211 : le téléphone revient dans son format unique, pour que le champ le montre aussitôt.
        self::assertSame(['ok' => true, 'champs' => ['telephone' => '+41 79 555 44 10']], json_decode((string) $ok->getContent(), true));
        self::assertSame(['nom' => 'Mme Rossi', 'rue' => 'Rue du Stand', 'numero' => '3', 'npa' => '2800', 'localite' => 'Delémont', 'pays' => 'CH', 'adresse' => "Rue du Stand 3\n2800 Delémont"],
            BaseDeTest::ligne("SELECT nom, rue, numero, npa, localite, pays, adresse FROM client WHERE id = $id"));

        $refus = $this->a->post("/clients/$id", ['nom' => 'Mme Rossi', 'courriel' => 'pas-un-courriel', 'adresse_rue' => 'Rue du Stand', 'adresse_npa' => '2801'], json: true);
        self::assertSame(422, $refus->getStatusCode());
        self::assertSame(['adresse_npa', 'courriel'], array_keys((array) (json_decode((string) $refus->getContent(), true)['erreurs'] ?? [])));
        self::assertSame('+41 79 555 44 10', $this->clients->parId($id)['telephone'] ?? null, 'rien ne change');

        // Adresse effacée : plus de texte non plus.
        $this->a->post("/clients/$id", ['nom' => 'Mme Rossi'], json: true);
        self::assertSame(['npa' => null, 'adresse' => null], BaseDeTest::ligne("SELECT npa, adresse FROM client WHERE id = $id"));
    }

    public function testUneAdresseDAvantLesChampsResteAReporter(): void
    {
        // Une fiche que la migration n'a pas su découper : son texte reste, montré pour être reporté.
        $id = $this->fiche('Mme Rossi');
        BaseDeTest::pdo()->exec("UPDATE client SET adresse = 'c/o Dupont\nRue du Stand 3\n2800 Delémont' WHERE id = $id");
        self::assertStringContainsString("Votre adresse d'avant, à reporter dans les champs&nbsp;: <b>c/o Dupont, Rue du Stand 3, 2800 Delémont</b>", $this->page("/clients/$id"));
        // Enregistrer le téléphone sans toucher à l'adresse ne l'efface pas.
        $this->a->post("/clients/$id", ['nom' => 'Mme Rossi', 'telephone' => '079 555 44 10'], json: true);
        self::assertSame("c/o Dupont\nRue du Stand 3\n2800 Delémont", BaseDeTest::ligne("SELECT adresse FROM client WHERE id = $id")['adresse']);
        // Reportée dans les champs : le texte d'avant laisse la place.
        $this->a->post("/clients/$id", ['nom' => 'Mme Rossi', 'adresse_rue' => 'Rue du Stand', 'adresse_numero' => '3', 'adresse_npa' => '2800'], json: true);
        self::assertSame("Rue du Stand 3\n2800 Delémont", BaseDeTest::ligne("SELECT adresse FROM client WHERE id = $id")['adresse']);
        self::assertStringNotContainsString("adresse d'avant", $this->page("/clients/$id"));
    }

    public function testUneNouvelleFichePeutDevenirLeClientDeLOffre(): void
    {
        $page = $this->page('/clients/nouveau?offre=' . $this->jeu->offre['a']);
        self::assertStringContainsString('name="offre" value="' . $this->jeu->offre['a'] . '"', $page);
        self::assertStringNotContainsString('data-auto', $page, 'une fiche neuve attend « Ajouter »');
        $r = $this->a->post('/clients', ['nom' => 'Famille Chappuis', 'adresse' => '', 'telephone' => '', 'courriel' => '', 'offre' => (string) $this->jeu->offre['a']]);
        self::assertSame($this->offreA(), $r->headers->get('Location'));
        $id = (int) BaseDeTest::ligne("SELECT id FROM client WHERE nom = 'Famille Chappuis'")['id'];
        self::assertSame($id, $this->clientDeLOffre()['client_id']);
        self::assertStringContainsString('<b>Famille Chappuis</b>', $this->page($this->offreA()));

        // Sans offre, retour à la liste ; un nom vide est refusé.
        $this->page('/clients/nouveau');
        $refus = $this->a->post('/clients', ['nom' => ' ']);
        self::assertSame(422, $refus->getStatusCode());
        // Campagne du 10.12 (D-0239) : le message de Dicta, le champ marqué d'une étoile, sans la bulle du navigateur.
        self::assertStringContainsString('Un nom est nécessaire pour le client.', (string) $refus->getContent());
        $nouveau = $this->page('/clients/nouveau');
        self::assertStringContainsString('<label for="nom">Nom <span class="obligatoire" aria-hidden="true">*</span></label>', $nouveau);
        self::assertMatchesRegularExpression('#<input id="nom" name="nom" value="" maxlength="190" aria-required="true" autocomplete="off"#', $nouveau);
        self::assertSame('/clients/' . ($id + 1), $this->a->post('/clients', ['nom' => 'M. Schaller'])->headers->get('Location'));
    }

    public function testSeuleLaFicheDUnClientSansOffreSeSupprime(): void
    {
        $avecOffre = $this->fiche('Mme Rossi');
        (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->rattacherClient($this->jeu->offre['a'], $avecOffre, $this->jeu->maintenant);
        // Campagne du 10.12 (D-0237) : le bouton est là, sans formulaire ; touché, il explique pourquoi la fiche reste.
        $fiche = $this->page("/clients/$avecOffre");
        self::assertStringNotContainsString("action=\"/clients/$avecOffre/supprimer\"", $fiche);
        self::assertMatchesRegularExpression('#<button class="btn [a-z-]+" type="button" data-expliquer="Mme Rossi a 1&nbsp;offre" data-expliquer-detail="Sa fiche reste tant que des offres lui sont liées\." data-expliquer-non="Garder la fiche">Supprimer ce client</button>#', $fiche);
        $this->a->post("/clients/$avecOffre/supprimer", []);
        self::assertNotNull($this->clients->parId($avecOffre));

        // Une offre supprimée ne retient pas la fiche ; elle garde le nom et l'adresse en texte.
        BaseDeTest::pdo()->exec("UPDATE client SET adresse = 'Delémont' WHERE id = $avecOffre");
        BaseDeTest::pdo()->exec("UPDATE offre SET supprimee_le = '2026-11-08 10:00:00' WHERE id = {$this->jeu->offre['a']}");
        $this->page("/clients/$avecOffre");
        self::assertSame('/clients', $this->a->post("/clients/$avecOffre/supprimer", [])->headers->get('Location'));
        self::assertNull($this->clients->parId($avecOffre));
        self::assertSame(['client_id' => null, 'client_dicte' => 'Mme Rossi', 'lieu_dicte' => 'Delémont'], $this->clientDeLOffre());
    }

    public function testLeNomDicteSeConfirmeOuRejointUneFiche(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET client_dicte = 'Madame Rossi', lieu_dicte = 'Delémont' WHERE id = {$this->jeu->offre['a']}");
        $rossi = $this->fiche('Mme Rossi', "Rue du Stand 3\n2800 Delémont");
        // En-tête en cartes (décision D3, 2026-11-15) : le nom, puis le lieu dicté dessous.
        // Refonte 2026-12 (D-0160) : la carte client du prototype ; le lieu dicté suit le nom, puis « Client dicté, à confirmer ».
        self::assertStringContainsString('<b>Madame Rossi</b><small>Delémont</small><small class="a-confirmer">Client dicté, à confirmer</small>', $this->page($this->offreA()));

        $choix = $this->page($this->offreA() . '/client');
        self::assertStringContainsString("Créer la fiche «&nbsp;Madame Rossi&nbsp;»", $choix);
        self::assertMatchesRegularExpression('#Ou une fiche qui ressemble</h3>\s*<form[^>]*>.*?<b>Mme Rossi</b><small>Delémont · 100\x{00A0}% de ressemblance#su', $choix);

        // Rejoindre la fiche existante.
        self::assertSame($this->offreA(), $this->a->post($this->offreA() . '/client', ['client' => (string) $rossi])->headers->get('Location'));
        self::assertSame($rossi, $this->clientDeLOffre()['client_id']);
        $offre = $this->page($this->offreA());
        self::assertStringContainsString('<b>Mme Rossi</b><small>Rue du Stand 3, 2800 Delémont</small>', $offre);
        self::assertStringNotContainsString('à confirmer', $offre);

        // Ou confirmer le nom dicté : la fiche naît à ce moment-là, avec le lieu dicté pour adresse, découpé
        // (« Delémont » prend son NPA, 2800, seul au répertoire).
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL WHERE id = {$this->jeu->offre['a']}");
        $avant = BaseDeTest::compter('client', "artisan_id = {$this->jeu->a}");
        $this->page($this->offreA() . '/client');
        $this->a->post($this->offreA() . '/client', ['creer' => '1']);
        self::assertSame($avant + 1, BaseDeTest::compter('client', "artisan_id = {$this->jeu->a}"));
        $nouvelle = BaseDeTest::ligne("SELECT c.nom, c.npa, c.localite, c.adresse FROM client c JOIN offre o ON o.client_id = c.id WHERE o.id = {$this->jeu->offre['a']}");
        self::assertSame(['nom' => 'Madame Rossi', 'npa' => '2800', 'localite' => 'Delémont', 'adresse' => '2800 Delémont'], $nouvelle);

        // Un lieu dicté qui ne se découpe pas reste en texte, à reporter.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Monsieur Tardy', lieu_dicte = 'près de la gare' WHERE id = {$this->jeu->offre['a']}");
        $this->page($this->offreA() . '/client');
        $this->a->post($this->offreA() . '/client', ['creer' => '1']);
        self::assertSame(['npa' => null, 'adresse' => 'près de la gare'],
            BaseDeTest::ligne("SELECT c.npa, c.adresse FROM client c JOIN offre o ON o.client_id = c.id WHERE o.id = {$this->jeu->offre['a']}"));
    }

    /**
     * Recette du 2026-11-24, MP-A19 (D2 A) : « Créer la fiche » ouvre la fiche, remplie d'après la dictée, pour corriger
     * le nom mal écrit par l'IA ; « Enregistrer et voir le PDF » la crée et mène au PDF.
     */
    public function testCreerLaFicheDuNomDicteOuvreLaFicheRemplie(): void
    {
        $o = $this->jeu->offre['a'];
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Madame Gerber-Monin', lieu_dicte = 'Delémont' WHERE id = $o");
        $choix = $this->page($this->offreA() . '/client?suite=apercu');
        self::assertStringContainsString('<a class="btn primary" href="/clients/nouveau?offre=' . $o . '&amp;suite=apercu&amp;dictee=1">Créer la fiche «&nbsp;Madame Gerber-Monin&nbsp;»</a>', $choix);
        self::assertStringNotContainsString('name="creer"', $choix);

        $fiche = $this->page("/clients/nouveau?offre=$o&suite=apercu&dictee=1");
        self::assertStringContainsString('value="Madame Gerber-Monin"', $fiche);
        self::assertMatchesRegularExpression('/name="adresse_npa" value="2800"/', $fiche);
        self::assertMatchesRegularExpression('/name="adresse_localite" value="Delémont"/', $fiche);
        self::assertStringContainsString('Remplie d’après la dictée', $fiche);
        self::assertStringContainsString('Enregistrer et voir le PDF', $fiche);
        self::assertStringContainsString('<input type="hidden" name="suite" value="apercu">', $fiche);
        self::assertSame(0, BaseDeTest::compter('client', "nom LIKE 'Madame Gerber%'"), 'la fiche ne naît qu’à l’enregistrement');

        // Le nom corrigé : la fiche naît, devient le client de l'offre, le PDF suit.
        $r = $this->a->post('/clients', ['nom' => 'Madame Gerber-Monnin', 'adresse_npa' => '2800', 'adresse_localite' => 'Delémont', 'offre' => (string) $o, 'suite' => 'apercu']);
        self::assertSame($this->offreA() . '/apercu', $r->headers->get('Location'));
        self::assertSame(['nom' => 'Madame Gerber-Monnin', 'npa' => '2800'], BaseDeTest::ligne("SELECT c.nom, c.npa FROM client c JOIN offre o ON o.client_id = c.id WHERE o.id = $o"));

        // Un lieu qui ne se découpe pas : à reporter, dit comme un lieu entendu.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Monsieur Tardy', lieu_dicte = 'près de la gare' WHERE id = $o");
        $fiche = $this->page("/clients/nouveau?offre=$o&dictee=1");
        self::assertStringContainsString('Lieu entendu dans la dictée, à reporter dans les champs', $fiche);
        self::assertStringContainsString('<b>près de la gare</b>', $fiche);
        // Refusée (nom vide) : réaffichée remplie d'après la dictée ; enregistrée sans adresse : le lieu gardé en texte.
        $refus = $this->a->post('/clients', ['nom' => ' ', 'offre' => (string) $o, 'dictee' => '1', 'adresse_ancienne' => 'près de la gare']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('Remplie d’après la dictée', (string) $refus->getContent());
        self::assertStringContainsString('<b>près de la gare</b>', (string) $refus->getContent());
        $this->a->post('/clients', ['nom' => 'Monsieur Tardy', 'offre' => (string) $o, 'dictee' => '1', 'adresse_ancienne' => 'près de la gare']);
        self::assertSame(['nom' => 'Monsieur Tardy', 'adresse' => 'près de la gare'], BaseDeTest::ligne("SELECT c.nom, c.adresse FROM client c JOIN offre o ON o.client_id = c.id WHERE o.id = $o"));

        // L'offre d'un autre artisan : introuvable, rien de sa dictée.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Pirate de B' WHERE id = {$this->jeu->offre['b']}");
        $r = $this->a->get('/clients/nouveau?offre=' . $this->jeu->offre['b'] . '&dictee=1');
        self::assertSame(404, $r->getStatusCode());
        self::assertStringNotContainsString('Pirate de B', (string) $r->getContent());
    }

    public function testLaFicheDUnAutreArtisanNeSeRattachePas(): void
    {
        $this->page($this->offreA() . '/client');
        self::assertSame(404, $this->a->post($this->offreA() . '/client', ['client' => (string) $this->jeu->client['b']])->getStatusCode());
        self::assertNull($this->clientDeLOffre()['client_id']);
    }

    /**
     * E6 (maquette 25, Xavier, 2026-11-15) : un client dicté reste « à confirmer », en orange ; « Générer l'offre » le
     * fait confirmer d'abord (« Pour qui est cette offre ? »), puis ouvre le PDF. Plus jamais au moment de facturer.
     */
    public function testGenererLOffreFaitDAbordConfirmerLeClient(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Mme Dictée' WHERE id = {$this->jeu->offre['a']}");
        $offre = $this->page($this->offreA());
        // Refonte 2026-12 (D-0160) : « Générer l'offre » devient « Envoyer au client » ; l'étiquette orange devient une note de la carte client.
        self::assertStringContainsString('<small class="a-confirmer">Client dicté, à confirmer</small>', $offre);
        self::assertMatchesRegularExpression('#<a class="btn primary garder " href="' . preg_quote($this->offreA(), '#') . '/client" data-en-feuille>.*?Envoyer au client</a>#s', $offre); // D-0202 : le client choisi, on reste sur l'offre

        $choix = $this->page($this->offreA() . '/client?suite=apercu');
        self::assertStringContainsString("Pour qui est cette offre\u{00A0}?", $choix);
        self::assertStringContainsString('<form method="post" action="' . $this->offreA() . '/client" class="kchoix-f" data-sortir>', $choix);
        self::assertStringContainsString('<input type="hidden" name="suite" value="apercu">', $choix);
        self::assertStringContainsString('href="/clients/nouveau?offre=' . $this->jeu->offre['a'] . '&amp;suite=apercu"', $choix);

        // Une fiche choisie : le PDF de l'offre suit.
        $r = $this->a->post($this->offreA() . '/client', ['client' => (string) $this->jeu->client['a'], 'suite' => 'apercu']);
        self::assertSame($this->offreA() . '/apercu', $r->headers->get('Location'));
        self::assertMatchesRegularExpression('#<form method="post" action="' . preg_quote($this->offreA(), '#') . '/envoyee" data-partager-envoi [^>]*data-apercu="' . preg_quote($this->offreA(), '#') . '/apercu">.*?Envoyer au client</span></button>#s', $this->page($this->offreA()), 'Client confirmé : l\'envoi directement.');

        // La fiche du nom dicté, ou une nouvelle fiche : pareil.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL WHERE id = {$this->jeu->offre['a']}");
        $this->page($this->offreA() . '/client?suite=apercu');
        self::assertSame($this->offreA() . '/apercu', $this->a->post($this->offreA() . '/client', ['creer' => '1', 'suite' => 'apercu'])->headers->get('Location'));
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL WHERE id = {$this->jeu->offre['a']}");
        $page = $this->page('/clients/nouveau?offre=' . $this->jeu->offre['a'] . '&suite=apercu');
        self::assertStringContainsString('<input type="hidden" name="suite" value="apercu">', $page);
        $r = $this->a->post('/clients', ['nom' => 'Famille Chappuis', 'adresse' => '', 'telephone' => '', 'courriel' => '', 'offre' => (string) $this->jeu->offre['a'], 'suite' => 'apercu']);
        self::assertSame($this->offreA() . '/apercu', $r->headers->get('Location'));

        // Une autre valeur ne mène nulle part ailleurs que l'offre.
        $this->page($this->offreA() . '/client');
        self::assertSame($this->offreA(), $this->a->post($this->offreA() . '/client', ['client' => (string) $this->jeu->client['a'], 'suite' => 'https://ailleurs.example'])->headers->get('Location'));
    }

    /** D-0390 : la civilité s'enregistre avec la fiche ; un formulaire qui ne l'envoie pas la garde. */
    public function testLaCiviliteSEnregistreEtSeGarde(): void
    {
        $id = $this->fiche('Rossi');
        $this->page("/clients/$id");
        self::assertSame(303, $this->a->post("/clients/$id", ['nom' => 'Rossi', 'civilite' => 'monsieur'])->getStatusCode());
        self::assertSame('monsieur', BaseDeTest::ligne("SELECT civilite FROM client WHERE id = $id")['civilite']);
        $this->page("/clients/$id");
        $this->a->post("/clients/$id", ['nom' => 'Rossi', 'telephone' => '079 555 44 10']);
        self::assertSame('monsieur', BaseDeTest::ligne("SELECT civilite FROM client WHERE id = $id")['civilite'], 'sans le champ, elle reste');
        $this->page("/clients/$id");
        $this->a->post("/clients/$id", ['nom' => 'Rossi', 'civilite' => '']);
        self::assertNull(BaseDeTest::ligne("SELECT civilite FROM client WHERE id = $id")['civilite'], '« Autre »');
        self::assertMatchesRegularExpression('#<input type="radio" name="civilite" value="" checked>Autre#', $this->page("/clients/$id"));
    }
}
