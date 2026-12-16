<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Adresse\Adresse;
use OffreGen\Compte\Reglages;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Les écrans du sous-chantier 11 : réglages, catalogue, offre modifiable. Chaque écriture passe
 * par le formulaire affiché (jeton repris de la page), comme le ferait le navigateur.
 * Jeu : une ligne « Peinture murale a », 12,5 m² à 18.50, catégorie « Peinture ».
 */
final class EcransTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private int $ligne;
    private string $offre;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->offre = '/offres/' . $this->jeu->offre['a'];
        $this->ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']}")['id'];
    }

    /** @return array<string, mixed> */
    private function ligneEnBase(?int $id = null): array
    {
        return BaseDeTest::ligne('SELECT * FROM ligne WHERE id = ' . ($id ?? $this->ligne));
    }

    private function page(string $chemin): string
    {
        $reponse = $this->a->get($chemin);
        self::assertSame(200, $reponse->getStatusCode(), $chemin);
        return (string) $reponse->getContent();
    }

    // Réglages

    public function testNonAssujettiRetireLaTvaDeLOffre(): void
    {
        $this->page('/reglages');
        self::assertSame(303, $this->a->post('/reglages', ['entreprise' => 'Peinture Exemple', 'tva' => '0', 'arrondi' => '1', 'validite_jours' => '30', 'paiement_jours' => '30'])->getStatusCode());
        self::assertStringContainsString('Réglages enregistrés', $this->page('/reglages'));
        self::assertSame(['entreprise' => 'Peinture Exemple', 'tva_pour_dix_mille' => 0, 'arrondi_cinq_centimes' => 1],
            BaseDeTest::ligne("SELECT entreprise, tva_pour_dix_mille, arrondi_cinq_centimes FROM artisan WHERE id = {$this->jeu->a}"));
        $offre = $this->page($this->offre);
        // 231.25 sans TVA ; arrondi aux 5 centimes : 231.25.
        self::assertStringNotContainsString('TVA', $offre);
        self::assertStringContainsString("CHF\u{00A0}231.25", $offre);
    }

    public function testSansArrondiLeTotalResteAuCentime(): void
    {
        $this->page('/reglages');
        $this->a->post('/reglages', ['entreprise' => 'Entreprise A', 'tva' => '810', 'arrondi' => '0']);
        // 231.25 + 18.73 = 249.98, sans la ligne « Arrondi ».
        $offre = $this->page($this->offre);
        self::assertStringContainsString("CHF\u{00A0}249.98", $offre);
        self::assertStringNotContainsString('Arrondi', $offre);
    }

    public function testReglageFauxRefuseSansRienChanger(): void
    {
        $this->page('/reglages');
        self::assertSame(422, $this->a->post('/reglages', ['entreprise' => '  ', 'tva' => '500', 'arrondi' => '1'])->getStatusCode());
        self::assertSame(['entreprise' => 'Entreprise A', 'tva_pour_dix_mille' => 810],
            BaseDeTest::ligne("SELECT entreprise, tva_pour_dix_mille FROM artisan WHERE id = {$this->jeu->a}"));
    }

    // Catalogue

    public function testLePrixChangeSurPlaceRevientAuFormatDeLaListe(): void
    {
        // Audit du 10.12 (T16) : « 65 » restait sans décimales à côté de « 80.00 » jusqu'au rechargement.
        $this->page('/catalogue');
        $champs = ['designation' => 'Peinture murale a', 'categorie' => 'Peinture', 'unite' => 'm²'];
        $r = $this->a->post('/catalogue/' . $this->jeu->produit['a'] . '/sur-place', $champs + ['prix' => '65'], json: true);
        self::assertSame(200, $r->getStatusCode());
        self::assertSame(['ok' => true, 'prix' => 6500, 'affiche' => '65.00'], json_decode((string) $r->getContent(), true));
        self::assertStringContainsString('value="65.00"', $this->page('/catalogue'));
        // Un prix vidé : le champ reste vide, il montre « Prix ? ».
        $r = $this->a->post('/catalogue/' . $this->jeu->produit['a'] . '/sur-place', $champs + ['prix' => ''], json: true);
        self::assertSame(['ok' => true, 'prix' => 0, 'affiche' => ''], json_decode((string) $r->getContent(), true));
    }

    public function testCatalogueMontreLesProduitsEtLaRechercheMasqueLesAutres(): void
    {
        $page = $this->page('/catalogue');
        // Refonte 2026-12 (D-0160) : « Mes prix » du prototype, chaque produit corrigé sur place (formulaire sur-place).
        self::assertMatchesRegularExpression('/<li class="prod" id="p\d+" data-texte="peinture murale a peinture" data-cat="Peinture">/', $page);
        self::assertMatchesRegularExpression('#<form class="prod-f" method="post" action="/catalogue/\d+/sur-place" data-prix-produit>#', $page);
        self::assertStringContainsString('value="18.50"', $page);
        self::assertStringContainsString('aria-current="page">', $page);
        // D-0218 : au téléphone, une rangée par produit ; le nom ouvre la fiche, la catégorie et l'unité se lisent dessous.
        self::assertMatchesRegularExpression('#<a class="prod-ouvre" href="/catalogue/\d+" data-en-feuille data-monte="Modifier le produit"><b>Peinture murale a</b><small>Peinture&nbsp;· par m²</small></a>#', $page);
        $cherche = $this->page('/catalogue?q=MURALE');
        self::assertMatchesRegularExpression('/data-texte="peinture murale a peinture" data-cat="Peinture">/', $cherche);
        $rien = $this->page('/catalogue?q=fa%C3%A7ade');
        self::assertMatchesRegularExpression('/data-texte="peinture murale a peinture" data-cat="Peinture" hidden>/', $rien);
        self::assertMatchesRegularExpression('/<li class="vide-liste" data-aucun>/', $rien);
    }

    public function testCreerUnProduitPuisLeModifier(): void
    {
        $this->page('/catalogue/nouveau');
        $champs = ['designation' => 'Crépi rustique', 'unite' => 'm²', 'prix' => '34,50', 'categorie' => 'Peinture', 'nouvelle_categorie' => 'Façade', 'synonymes' => 'crépi, rustique'];
        $reponse = $this->a->post('/catalogue', $champs);
        self::assertSame(303, $reponse->getStatusCode());
        $p = BaseDeTest::ligne("SELECT id, categorie, prix_centimes, synonymes FROM produit WHERE designation = 'Crépi rustique' AND artisan_id = {$this->jeu->a}");
        self::assertSame(['categorie' => 'Façade', 'prix_centimes' => 3450, 'synonymes' => 'crépi, rustique'], array_diff_key($p, ['id' => 0]));
        self::assertSame('/catalogue#p' . $p['id'], $reponse->headers->get('Location'));

        $this->page('/catalogue/' . $p['id']);
        self::assertSame(303, $this->a->post('/catalogue/' . $p['id'], ['prix' => ''] + $champs)->getStatusCode());
        self::assertSame(0, BaseDeTest::ligne("SELECT prix_centimes FROM produit WHERE id = {$p['id']}")['prix_centimes']);
        // Sans prix : le champ du prix est rouge et vide (« Prix ? » en indication).
        self::assertMatchesRegularExpression('#<label class="prix-box manque"><span class="devise">CHF</span><input name="prix" inputmode="decimal" value="" placeholder="Prix \?"#', $this->page('/catalogue'));
    }

    public function testModifierUnProduitDExempleEnFaitCeluiDeLArtisan(): void
    {
        // Métiers de la démo (SPEC, passage à l'essai) : un produit d'exemple modifié perd sa marque.
        $id = $this->jeu->produit['a'];
        BaseDeTest::pdo()->exec("UPDATE produit SET prix_exemple_centimes = 1850 WHERE id = $id");
        $this->page("/catalogue/$id");
        $champs = ['designation' => 'Peinture murale a', 'unite' => 'm²', 'prix' => '21', 'categorie' => 'Peinture', 'nouvelle_categorie' => '', 'synonymes' => ''];
        self::assertSame(303, $this->a->post("/catalogue/$id", $champs)->getStatusCode());
        self::assertSame(['prix_centimes' => 2100, 'prix_exemple_centimes' => null],
            BaseDeTest::ligne("SELECT prix_centimes, prix_exemple_centimes FROM produit WHERE id = $id"));
    }

    public function testProduitFauxRefuseEtRienNEstCree(): void
    {
        $this->page('/catalogue/nouveau');
        $reponse = $this->a->post('/catalogue', ['designation' => 'Crépi', 'unite' => 'pce', 'prix' => 'cher', 'categorie' => 'Peinture', 'nouvelle_categorie' => '', 'synonymes' => '']);
        self::assertSame(422, $reponse->getStatusCode());
        self::assertStringContainsString('aria-invalid="true" aria-describedby="err-prix"', (string) $reponse->getContent());
        self::assertSame(0, BaseDeTest::compter('produit', "designation = 'Crépi'"));
    }

    public function testSupprimerUnProduitGardeLaLigneDeLOffre(): void
    {
        $id = $this->jeu->produit['a'];
        $this->page("/catalogue/$id/supprimer");
        self::assertSame(303, $this->a->post("/catalogue/$id/supprimer", [])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('produit', "id = $id"));
        $l = $this->ligneEnBase();
        self::assertSame(['designation' => 'Peinture murale a', 'prix_centimes' => 1850, 'produit_id' => null],
            ['designation' => $l['designation'], 'prix_centimes' => $l['prix_centimes'], 'produit_id' => $l['produit_id']]);
        // Sans produit, la ligne n'a plus de catégorie : son groupe n'a pas de titre (Xavier, 2026-11-23, « Hors catalogue »
        // sur les offres « c'est moche et sert à rien »).
        $page = $this->page($this->offre);
        self::assertStringContainsString('<h3></h3>', $page);
        self::assertStringNotContainsString('Hors catalogue', $page);
    }

    // Offre

    public function testOffreGroupeeParCategorieSansRappelDeLaDictee(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET entendu = 'les murs, douze et demi' WHERE id = {$this->ligne}");
        $page = $this->page($this->offre);
        self::assertStringContainsString('<h3>Peinture</h3>', $page);
        self::assertStringContainsString('name="quantite" value="12.5"', $page);
        self::assertStringContainsString('name="prix" value="18.50"', $page);
        self::assertStringNotContainsString('douze et demi', $page);
        self::assertStringNotContainsString('Entendu', $page);
    }

    public function testCorrigerLaQuantiteRetireAVerifierEtChangeLeTotal(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 1 WHERE id = {$this->ligne}");
        $this->page($this->offre);
        $reponse = $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['quantite' => '20,5']);
        self::assertSame("{$this->offre}#l{$this->ligne}", $reponse->headers->get('Location'));
        $l = $this->ligneEnBase();
        self::assertSame([20500, 0, 1850], [$l['quantite_milliemes'], $l['a_verifier'], $l['prix_centimes']]);
        // 20,5 × 18.50 = 379.25 ; TVA 30.71925 → 30.72 ; 409.97 → 409.95.
        self::assertStringContainsString("CHF\u{00A0}409.95", $this->page($this->offre));
    }

    public function testQuantiteFausseRefuseeAvecUnMessage(): void
    {
        $this->page($this->offre);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['quantite' => '0'])->getStatusCode());
        self::assertSame(12500, $this->ligneEnBase()['quantite_milliemes']);
        self::assertStringContainsString('Rien n&#039;a été modifié.', $this->page($this->offre));
    }

    public function testPrixEffaceDevientPrixManquant(): void
    {
        $this->page($this->offre);
        $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['prix' => '']);
        self::assertSame(0, $this->ligneEnBase()['prix_centimes']);
        self::assertStringContainsString('Prix manquant', $this->page($this->offre));
    }

    public function testCEstJusteRetireAVerifierSansRienChanger(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 1 WHERE id = {$this->ligne}");
        self::assertStringContainsString("C'est juste", $this->page($this->offre));
        $this->a->post("{$this->offre}/lignes/{$this->ligne}/juste", []);
        $l = $this->ligneEnBase();
        self::assertSame([0, 12500, 1850], [$l['a_verifier'], $l['quantite_milliemes'], $l['prix_centimes']]);
    }

    public function testSupprimerPuisAnnuler(): void
    {
        $this->page($this->offre);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/{$this->ligne}/supprimer", [])->getStatusCode());
        $apres = $this->page($this->offre);
        self::assertStringNotContainsString('name="quantite"', $apres);
        self::assertStringContainsString("action=\"{$this->offre}/lignes/{$this->ligne}/restaurer\"", $apres);
        self::assertStringContainsString("CHF\u{00A0}0.00", $apres);
        self::assertNotNull($this->ligneEnBase()['supprimee_le']);

        self::assertSame(303, $this->a->post("{$this->offre}/lignes/{$this->ligne}/restaurer", [])->getStatusCode());
        self::assertNull($this->ligneEnBase()['supprimee_le']);
        self::assertStringContainsString("CHF\u{00A0}250.00", $this->page($this->offre));
    }

    public function testAjouterUnProduitDuCatalogueOuvreSaQuantite(): void
    {
        $this->page("{$this->offre}/ajouter");
        $reponse = $this->a->post("{$this->offre}/lignes", ['produit' => (string) $this->jeu->produit['a']]);
        $nouvelle = (int) BaseDeTest::ligne("SELECT MAX(id) AS id FROM ligne WHERE offre_id = {$this->jeu->offre['a']}")['id'];
        self::assertSame("{$this->offre}#l$nouvelle", $reponse->headers->get('Location'));
        $l = $this->ligneEnBase($nouvelle);
        self::assertSame([2, 1000, 1850, 0, $this->jeu->produit['a']], [$l['rang'], $l['quantite_milliemes'], $l['prix_centimes'], $l['a_verifier'], $l['produit_id']]);
        self::assertStringContainsString("data-focus-ligne=\"$nouvelle\"", $this->page($this->offre));
    }

    /**
     * E7 (maquette 25, Xavier, 2026-11-15, « plus simple et sobre ») : au téléphone, « + » ouvre Ajouter dans une feuille
     * qui reste ouverte après chaque ajout ; une recherche sans résultat propose d'ajouter le texte tapé en ligne libre ;
     * sur PC, une ligne de recherche au bas du tableau.
     */
    public function testAjouterGardeLaFeuilleOuverteEtProposeLeTexteTape(): void
    {
        $offre = $this->page($this->offre);
        self::assertMatchesRegularExpression("#<a class=\"ajout mobile-seul\" href=\"{$this->offre}/ajouter\" data-en-feuille>#", $offre);
        self::assertMatchesRegularExpression("#<form class=\"ajout-pc pc-seul\" method=\"get\" action=\"{$this->offre}/ajouter\" role=\"search\" data-ajout-pc data-poste=\"{$this->offre}/lignes\" data-csrf=\"[^\"]+\">#", $offre);
        self::assertStringContainsString('<li role="option" data-id="' . $this->jeu->produit['a'] . '" data-texte="peinture murale a peinture', $offre);

        $page = $this->page("{$this->offre}/ajouter");
        self::assertStringContainsString('<input type="hidden" name="reste" value="1">', $page);
        // Analyse des parcours (Xavier, 2026-11-26) : la recherche d'abord, « Elle va » dessous, puis la liste ; le texte
        // du champ tient dans sa largeur au téléphone.
        self::assertStringContainsString('placeholder="Chercher ou taper une ligne"', $page);
        $recherche = strpos($page, 'id="cherche"');
        $elleVa = strpos($page, 'class="pieces-ajout nature-ajout"');
        $liste = strpos($page, '<div id="res"');
        self::assertTrue($recherche !== false && $elleVa !== false && $liste !== false && $recherche < $elleVa && $elleVa < $liste, 'recherche, « Elle va », liste');
        self::assertStringContainsString('<form class="pick-libre" method="post" action="' . $this->offre . '/lignes" data-aucun', $page);
        $r = $this->a->post("{$this->offre}/lignes", ['produit' => (string) $this->jeu->produit['a'], 'reste' => '1']);
        $nouvelle = (int) BaseDeTest::ligne("SELECT MAX(id) AS id FROM ligne WHERE offre_id = {$this->jeu->offre['a']}")['id'];
        self::assertSame("{$this->offre}/ajouter?ajoutee=$nouvelle", $r->headers->get('Location'), 'La feuille reste ouverte.');
        self::assertStringContainsString('«&nbsp;Peinture murale a&nbsp;» ajoutée', $this->page("{$this->offre}/ajouter?ajoutee=$nouvelle"));

        // Le texte tapé, en ligne libre, prix à compléter dans l'offre.
        $r = $this->a->post("{$this->offre}/lignes", ['designation' => 'Nettoyage final', 'quantite' => '1', 'unite' => 'forfait', 'prix' => '', 'reste' => '1']);
        $libre = BaseDeTest::ligne("SELECT id, produit_id, prix_centimes, quantite_milliemes FROM ligne WHERE designation = 'Nettoyage final'");
        self::assertSame([null, 0, 1000], [$libre['produit_id'], $libre['prix_centimes'], $libre['quantite_milliemes']]);
        self::assertSame("{$this->offre}/ajouter?ajoutee={$libre['id']}", $r->headers->get('Location'));
        // Une ligne d'une autre offre ne s'annonce pas.
        self::assertStringNotContainsString('ajoutée', $this->page("{$this->offre}/ajouter?ajoutee=999999"));
    }

    public function testLigneLibreGardeeAuCatalogue(): void
    {
        $this->page("{$this->offre}/ajouter");
        $champs = ['designation' => 'Échafaudage roulant', 'quantite' => '2', 'unite' => 'forfait', 'prix' => '150', 'garder' => '1', 'categorie' => 'Peinture', 'nouvelle_categorie' => 'Location'];
        self::assertSame(303, $this->a->post("{$this->offre}/lignes", $champs)->getStatusCode());
        $p = BaseDeTest::ligne("SELECT id, categorie, prix_centimes FROM produit WHERE designation = 'Échafaudage roulant' AND artisan_id = {$this->jeu->a}");
        $l = BaseDeTest::ligne("SELECT produit_id, quantite_milliemes FROM ligne WHERE designation = 'Échafaudage roulant'");
        self::assertSame(['Location', 15000, $p['id'], 2000], [$p['categorie'], $p['prix_centimes'], $l['produit_id'], $l['quantite_milliemes']]);
        self::assertStringContainsString('<h3>Location</h3>', $this->page($this->offre));
    }

    /**
     * Campagne du 10.12 (D-0238) : une remise tapée en prix négatif est refusée, et la fenêtre propose le rabais du même
     * montant, avec le nom tapé ; la fenêtre du rabais s'ouvre préremplie.
     */
    public function testUnPrixNegatifProposeLeRabais(): void
    {
        $this->page("{$this->offre}/ajouter");
        $r = $this->a->post("{$this->offre}/lignes", ['designation' => 'Remise fidélité', 'quantite' => '1', 'unite' => 'forfait', 'prix' => '-50', 'reste' => '1']);
        self::assertSame(422, $r->getStatusCode());
        $page = (string) $r->getContent();
        self::assertMatchesRegularExpression('#<div class="alerte bad rabais-propose" role="alert">Un prix ne peut pas être négatif\.<a class="btn" href="' . $this->offre . '/rabais\?valeur=50(\.00)?&amp;libelle=Remise%20fid%C3%A9lit%C3%A9" data-en-feuille>Ajouter un rabais de CHF\x{00A0}50\.00</a></div>#u', $page);
        self::assertStringNotContainsString('corrigez les champs signalés', $page);
        self::assertSame(0, BaseDeTest::compter('ligne', "designation = 'Remise fidélité'"));
        $rabais = $this->page("{$this->offre}/rabais?valeur=50&libelle=Remise%20fid%C3%A9lit%C3%A9");
        self::assertMatchesRegularExpression('#name="valeur" value="50(\.00)?"#', $rabais);
        self::assertStringContainsString('value="Remise fidélité"', $rabais);
        // Un prix illisible garde le message d'avant.
        $r = $this->a->post("{$this->offre}/lignes", ['designation' => 'Remise', 'quantite' => '1', 'unite' => 'forfait', 'prix' => 'abc', 'reste' => '1']);
        self::assertStringContainsString('corrigez les champs signalés', (string) $r->getContent());
    }

    public function testLigneLibreSansPrixResteHorsCatalogue(): void
    {
        $this->page("{$this->offre}/ajouter");
        $this->a->post("{$this->offre}/lignes", ['designation' => 'Moquette escalier', 'quantite' => '1', 'unite' => 'forfait', 'prix' => '']);
        $l = BaseDeTest::ligne("SELECT produit_id, prix_centimes FROM ligne WHERE designation = 'Moquette escalier'");
        self::assertSame([null, 0], [$l['produit_id'], $l['prix_centimes']]);
        self::assertSame(1, BaseDeTest::compter('produit', "artisan_id = {$this->jeu->a}"));
        $page = $this->page($this->offre);
        // Une ligne libre n'a pas de catégorie : son groupe, en dernier, n'a pas de titre (Xavier, 2026-11-23).
        self::assertStringContainsString('<h3></h3>', $page);
        self::assertStringNotContainsString('Hors catalogue', $page);
        self::assertLessThan(strpos($page, '<h3></h3>'), strpos($page, '<h3>Peinture</h3>'), 'le groupe sans titre vient après les catégories');
        self::assertStringContainsString('Prix manquant', $page);
    }

    public function testPageDeLaLigneChangeDesignationEtUnite(): void
    {
        $this->page("{$this->offre}/lignes/{$this->ligne}");
        $reponse = $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['designation' => 'Murs du salon', 'quantite' => '12.5', 'unite' => 'forfait', 'prix' => '18.50']);
        self::assertSame(303, $reponse->getStatusCode());
        $l = $this->ligneEnBase();
        self::assertSame(['Murs du salon', 'forfait'], [$l['designation'], $l['unite']]);
    }

    public function testPageDeLaLigneFausseRestaureLaSaisie(): void
    {
        $this->page("{$this->offre}/lignes/{$this->ligne}");
        $reponse = $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['designation' => 'Murs', 'quantite' => 'beaucoup', 'unite' => 'm²', 'prix' => '18.50']);
        self::assertSame(422, $reponse->getStatusCode());
        self::assertStringContainsString('value="beaucoup"', (string) $reponse->getContent());
        self::assertSame('Peinture murale a', $this->ligneEnBase()['designation']);
    }

    /**
     * Décision D1 de Xavier (maquette 24, 2026-11-15), qui remplace la variante B du 2026-11-12 : le micro au centre
     * de la barre du bas, sur chaque écran qui a la barre ; Offres, Clients, micro, Factures, Plus (D2).
     */
    /**
     * Refonte PC (docs/plans/2026-12-08_refonte-pc, lot 1 ; D-0089, D-0092) : sur chaque écran du menu, le menu PC
     * porte « Mes prix » et « Se déconnecter » (un formulaire protégé), sans attendre les Réglages.
     */
    public function testLeMenuPcPorteMesPrixEtLaSortie(): void
    {
        foreach (['/', '/clients', '/factures', '/catalogue', '/reglages'] as $chemin) {
            $page = $this->page($chemin);
            self::assertMatchesRegularExpression('#<a class="pc-seul" href="/catalogue"[^>]*>.*?Mes prix</a>#s', $page, $chemin);
            // L'appel n'existe que pendant la démo et l'essai (DemandeAppelTest) : ce compte n'en a pas, le menu ne le montre pas.
            self::assertMatchesRegularExpression('#<div class="menu-bas pc-seul">\s*<form method="post" action="/deconnexion"><input type="hidden" name="_csrf" value="[^"]+">#', $page, $chemin);
            self::assertStringContainsString('Se déconnecter</button></form>', $page, $chemin);
            self::assertStringNotContainsString('>Catalogue</a>', $page, $chemin);
        }
    }

    public function testLeMicroEstAuCentreDeLaBarreSurChaqueEcran(): void
    {
        foreach (['/', '/clients', '/factures', '/catalogue', '/reglages', $this->offre] as $chemin) {
            $page = $this->page($chemin);
            // Au téléphone, les entrées pc-seul sont cachées : restent Offres, Clients, micro, Factures, Réglages (D1, D2, D12 ; D-0197).
            self::assertMatchesRegularExpression('#<nav class="tabs" aria-label="Sections">\s*<a class="marque-pc pc-seul" href="/decouvrir" aria-label="Dicta, le site"><img [^>]*></a>\s*<a href="/"[^>]*>.*Offres</a>\s*<a href="/clients"[^>]*>.*Clients</a>\s*'
                . '<button class="micro-central" type="button" aria-label="Dicter une offre" aria-keyshortcuts="D" data-enregistrer>.*</button>\s*<a href="/factures"[^>]*>.*Factures</a>\s*'
                . '(?:<a class="pc-seul"[^>]*>.*?</a>\s*)*<a class="mobile-seul" href="/reglages"[^>]*>.*Réglages</a>\s*(?:<(a|small) class="pc-seul[^"]*"[^>]*>.*?</\1>\s*)*(?:<div class="menu-bas pc-seul">.*?</div>\s*)?</nav>#s', $page, $chemin);
            // Une seule feuille de dictée et un seul formulaire d'envoi par écran.
            self::assertSame(1, substr_count($page, 'data-etat="enregistrement"'), $chemin);
            self::assertSame(1, substr_count($page, 'id="import"'), $chemin);
            self::assertStringNotContainsString('class="fab-zone"', $page, $chemin);
        }
        $accueil = $this->page('/');
        // Rappel de l'accord du client retiré de l'écran à la demande de Xavier (2026-11-12).
        self::assertStringNotContainsString('demandez son accord', $accueil);
        self::assertStringContainsString('<div class="feuille-fond" data-feuille hidden>', $accueil);
        self::assertStringNotContainsString('<noscript>', $accueil);
        // L'écran « Nouvelle offre » est retiré (D-0290) : son adresse mène aux offres.
        $import = $this->a->get('/import');
        self::assertSame(303, $import->getStatusCode());
        self::assertSame('/', $import->headers->get('Location'));
    }

    /**
     * Décision D3 (maquette 24, 2026-11-15) : le total TTC reste en bas, l'action principale suit l'état de l'offre :
     * « Relire N lignes » tant qu'une ligne est à vérifier ou sans prix, puis « Générer l'offre ». « + » ajoute.
     */
    public function testLOffreGardeSonTotalEnBasEtUneActionSelonSonEtat(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 1 WHERE id = {$this->ligne}");
        $o = $this->jeu->offre['a'];
        BaseDeTest::pdo()->exec("INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier) VALUES ({$this->jeu->a}, $o, 9, 'Crépi', 18000, 'm²', 0, 0)");
        $page = $this->page($this->offre);
        // Refonte 2026-12 (D-0160) : la totalbar devient #total-fixe (barre du bas au téléphone) ; plus de « Relire N lignes » :
        // l'action principale reste « Envoyer au client », et la pastille dit ce qui manque.
        self::assertMatchesRegularExpression('#<div class="t-tot" id="total-fixe" data-total-fixe><small>Total TTC</small><b class="num" data-total-bouton>CHF\x{00A0}[0-9\'’.]+</b></div>#u', $page);
        self::assertMatchesRegularExpression("#<a class=\"ajout mobile-seul\" href=\"{$this->offre}/ajouter\" data-en-feuille>#", $page);
        self::assertStringContainsString('À compléter&nbsp;: 1 prix manque', $page);
        self::assertStringNotContainsString('Relire 2 lignes', $page);
        self::assertStringNotContainsString("href=\"{$this->offre}/apercu\"", $page, 'pas de génération tant que des lignes attendent');

        // D-0202 : un prix manque et le client est confirmé ; l'envoi part quand même d'un geste, après une question.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = $o");
        $page = $this->page($this->offre);
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/envoyee\" data-partager-envoi data-confirmer=\"1 prix manque dans cette offre\" data-confirmer-oui=\"Envoyer quand même\" data-confirmer-non=\"Compléter le prix\"[^>]*>.*?Envoyer au client</span></button>#s", $page);
        self::assertStringNotContainsString("href=\"{$this->offre}/apercu\">", $page);

        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 0, prix_centimes = 1500 WHERE offre_id = $o");
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL WHERE id = $o");
        $page = $this->page($this->offre);
        // Sans client confirmé, « Envoyer au client » le fait confirmer d'abord (maquette 25, E6) ; avec, l'envoi.
        self::assertMatchesRegularExpression("#<a class=\"btn primary garder \" href=\"{$this->offre}/client\" data-en-feuille>.*?Envoyer au client</a>#s", $page);
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = $o");
        $page = $this->page($this->offre);
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/envoyee\" data-partager-envoi [^>]*data-apercu=\"{$this->offre}/apercu\">.*?Envoyer au client</span></button>#s", $page);
        self::assertStringNotContainsString('/relire"', $page);
    }

    /** Le client et l'objet en cartes de 60 px (D3) ; la corbeille reste, écartée du montant (D4 A), et la ligne se glisse (D4 B). */
    public function testLEnTeteEnCartesEtLesLignesSeGlissent(): void
    {
        $page = $this->page($this->offre);
        // Refonte 2026-12 (D-0160) : la carte client du prototype, avec son bouton ; l'objet est le titre, un lien vers la fenêtre.
        self::assertMatchesRegularExpression('#<section class="carte client" id="carte-client">.*?<a class="btn petit" href="/offres/\d+/client" data-en-feuille>Choisir le client</a>#s', $page);
        // Règle de simplicité (mesure du 10.12) : le titre est du texte ; « Objet et chantier » est dans le menu « Plus ».
        // D-0195 : le titre se touche aussi (crayon), pour l'objet et le chantier.
        self::assertMatchesRegularExpression('#<h1 id="titre-offre"><a class="titre-lien" href="/offres/\d+/modifier" data-en-feuille#', $page);
        // D-0200, D-0204 : plus de menu « Plus » en tête ; archiver et supprimer l'offre sont deux liens tout en bas.
        self::assertStringNotContainsString('menu-offre', $page);
        self::assertMatchesRegularExpression('#<div class="liens-offre" id="liens-offre">.*?<form method="post" action="/offres/\d+/archiver">.*?Archiver l\'offre</button></form>\s*<form method="post" action="/offres/\d+/supprimer">.*?Supprimer l\'offre</button></form>#s', $page);
        // D-0198 : la corbeille seule sur la ligne, plus de menu « Plus ».
        self::assertStringNotContainsString('<details class="lg-act">', $page);
        // Refonte 2026-12 (D-0160) : plus de glissement de la ligne (data-glisse-ligne) ; le menu « ⋯ » porte la suppression.
        self::assertMatchesRegularExpression("#<div class=\"lg row\" id=\"l{$this->ligne}\">#", $page);
        self::assertStringContainsString('aria-label="Supprimer la ligne Peinture murale a"', $page);
    }

    /** Décision D2 (2026-11-15) : Catalogue et Réglages sortent de la barre, dans « Plus », avec l'import et la déconnexion. */
    public function testPlusRegroupeCatalogueReglagesImportEtDeconnexion(): void
    {
        $plus = $this->page('/reglages');
        self::assertStringContainsString('href="/catalogue"', $plus);
        // D-0205 : l'onglet « Réglages » ouvre tout de suite les rubriques, sans entrée « Réglages » intermédiaire.
        self::assertStringNotContainsString('<a class="case-r" href="/reglages">', $plus);
        // D-0369 : au téléphone, ces rubriques montent dans la fenêtre au toucher (data-monte, avec leur titre), à la
        // hauteur de leur contenu (data-court, D-0378) ; la grille porte la version des rubriques préparées (D-0379).
        foreach (['entreprise' => 'Mon entreprise', 'marque' => 'Ma marque', 'phrases' => 'Phrases du document', 'conditions' => "Conditions de l'offre", 'tva' => 'TVA et arrondi', 'courriels' => 'Courriels', 'mot-de-passe' => 'Mot de passe'] as $rubrique => $titre) {
            self::assertStringContainsString('<a class="case-r" href="/reglages/' . $rubrique . '" data-en-feuille data-court data-monte="' . $titre . '">', $plus);
        }
        self::assertStringContainsString('<div class="feuille-fond" data-feuille-page hidden data-rafraichir=".reglages-m">', $plus);
        self::assertMatchesRegularExpression('#<nav class="reglages-m" aria-label="Réglages" data-version="[0-9a-f]{16}">#', $plus);
        self::assertStringContainsString(substr((string) preg_replace('#.*data-version="([0-9a-f]{16})".*#s', '$1', $plus), 0, 16), $this->page('/reglages'), 'même version tant que rien ne change');
        // D-0370 : trois groupes, dans cet ordre ; Mes chiffres et Importer avec Mes prix, Abonnement avec le compte.
        // Bornée à la grille : sur la page entière, ces « .*? » épuisent la limite de PCRE. Abonnement (compte gratuit ou
        // abonné seulement) n'est pas sur ce compte de test.
        self::assertSame(1, preg_match('#<nav class="reglages-m".*?</nav>#s', $plus, $grille));
        self::assertMatchesRegularExpression('#Au quotidien</h2>.*?href="/catalogue".*?href="/chiffres".*?href="/import".*?Vos offres</h2>.*?href="/reglages/entreprise".*?href="/reglages/marque".*?href="/reglages/conditions".*?href="/reglages/tva".*?href="/reglages/phrases".*?Votre compte</h2>.*?href="/reglages/courriels".*?href="/reglages/mot-de-passe".*?Se déconnecter#s', $grille[0] ?? '');
        self::assertStringContainsString('<h1>Réglages</h1>', $plus);
        // D-0212 : un point jaune, sans texte, sur la case où il reste quelque chose à faire ; plus de « 1 sans prix ».
        self::assertStringNotContainsString('sans prix</span>', $plus);
        BaseDeTest::pdo()->exec("UPDATE produit SET prix_centimes = 0 WHERE artisan_id = {$this->jeu->a} LIMIT 1");
        self::assertMatchesRegularExpression('#<a class="case-r" href="/catalogue">.*?<b>Mes prix</b><span class="point-a-faire" role="img" aria-label="1 prix manquant"></span></a>#s', $this->page('/reglages'));
        self::assertMatchesRegularExpression('#<a [^>]*href="/import"[^>]*data-importer#', $plus);
        self::assertStringContainsString('action="/deconnexion"', $plus);
        // Analyse des parcours (Xavier, 2026-11-26) : « Se déconnecter » une seule fois au téléphone, en lien discret au
        // bas de « Plus », avec l'adresse du compte ; les Réglages ne le gardent que sur PC, où « Plus » n'existe pas.
        // Refonte 2026-12 (prototype, Plus) : « Se déconnecter » en bouton discret, l'adresse du compte dessous.
        self::assertMatchesRegularExpression('#<form method="post" action="/deconnexion" class="plus-form">.*?<button class="case-r sortir" type="submit">.*?Se déconnecter</b></button></form></div>\s*</nav>\s*<p class="muted compte-m">a@exemple\.ch#s', $plus);
        self::assertStringNotContainsString('<button class="btn large" type="submit">Se déconnecter</button>', $plus);
        self::assertStringContainsString('<form class="compte pc-seul" method="post" action="/deconnexion">', $this->page('/reglages'));
        foreach (['/reglages', '/catalogue', '/reglages', '/reglages/entreprise'] as $chemin) {
            self::assertStringContainsString('<a class="mobile-seul" href="/reglages" aria-current="page">', $this->page($chemin), $chemin);
        }
        self::assertStringNotContainsString('href="/reglages" aria-current="page">', $this->page('/'));
    }

    public function testLaFicheProduitSOuvreParDessusLaListe(): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO produit (artisan_id, categorie, designation, unite, prix_centimes) VALUES ({$this->jeu->a}, 'Sols', 'Parquet', 'm²', 9000)");
        $liste = $this->page('/catalogue');
        // La fermeture remet à jour la liste, les catégories et le compte des produits (campagne Haiku, 09.12).
        self::assertStringContainsString('<div class="feuille-fond" data-feuille-page data-rafraichir="#clist,#categories,#compte-produits" hidden>', $liste);
        // Refonte 2026-12 : la fiche entière s'ouvre par « reconnu par » / « mots reconnus ».
        self::assertMatchesRegularExpression('#<a class="lien-doux" href="/catalogue/\d+" data-en-feuille data-monte="Modifier le produit">#', $liste);
        self::assertStringContainsString('href="/catalogue/nouveau" data-en-feuille data-monte="Nouveau produit">', $liste);
        // Catégorie choisie : les autres produits restent cachés même quand on tape dans la recherche.
        $sols = $this->page('/catalogue?cat=Sols');
        self::assertMatchesRegularExpression('#data-texte="[^"]*peinture[^"]*" data-cat="[^"]*" data-hors-cat hidden>#', $sols);
        self::assertStringContainsString('<a href="/catalogue?cat=Sols" aria-current="true">', $sols);
        self::assertDoesNotMatchRegularExpression('#data-texte="parquet[^"]*" data-cat="[^"]*" data-hors-cat#', $sols);
        // La fiche garde quatre champs visibles ; le reste est replié.
        $fiche = $this->page('/catalogue/nouveau');
        self::assertStringContainsString('<h1>Nouveau produit</h1>', $fiche);
        self::assertStringContainsString('data-premier', $fiche);
        self::assertMatchesRegularExpression('#<details class="plus">\s*<summary>Nouvelle catégorie, mots de la dictée, TVA</summary>#', $fiche);
        self::assertStringContainsString('<h1>Modifier le produit</h1>', $this->page('/catalogue/' . $this->jeu->produit['a']));
    }

    // Sous-chantier 12 : sauvegarde, en-tête, document

    public function testCorrectionDateLOffreEtLaRemonteDansLaListe(): void
    {
        $this->page($this->offre);
        $this->a->post("{$this->offre}/lignes/{$this->ligne}", ['quantite' => '3']);
        self::assertSame('2026-11-07 10:00:00', BaseDeTest::ligne("SELECT modifiee_le FROM offre WHERE id = {$this->jeu->offre['a']}")['modifiee_le']);
        // Refonte 2026-12 (D-0160) : la rangée de l'accueil porte la date de modification, sans le mot « modifiée ».
        $accueil = $this->page('/');
        self::assertStringContainsString('data-modifiee="2026-11-07 10:00:00"', $accueil);
        self::assertStringContainsString('N°&nbsp;1&nbsp;· 07.11.2026 11:00', $accueil);
        self::assertStringContainsString('Enregistrée le 07.11.2026 11:00', $this->page($this->offre));
    }

    public function testNumeroDOffrePropreAChaqueArtisan(): void
    {
        $n = BaseDeTest::ligne("SELECT a.numero AS a, b.numero AS b FROM offre a, offre b WHERE a.id = {$this->jeu->offre['a']} AND b.id = {$this->jeu->offre['b']}");
        self::assertSame(['a' => 1, 'b' => 1], $n);
        // Refonte 2026-12 (D-0160) : le numéro n'est plus le titre (« Offre 1 ») ; il suit le client dans la ligne d'état (« N° 1 »).
        self::assertMatchesRegularExpression('#Client à choisir · N°&nbsp;1</span> <small#', $this->page($this->offre));
    }

    /** L'en-tête ne porte plus que l'objet : le client se choisit dans sa fenêtre (sous-chantier 17). */
    public function testEnteteObjetSeul(): void
    {
        $offre = $this->page($this->offre);
        self::assertStringContainsString('Choisir le client', $offre);
        self::assertStringContainsString('href="' . $this->offre . '/client" data-en-feuille', $offre);
        $entete = $this->page("{$this->offre}/modifier");
        self::assertStringNotContainsString('name="client_nom"', $entete);
        self::assertSame(303, $this->a->post("{$this->offre}/modifier", ['titre' => ' Salon  et cuisine '])->getStatusCode());
        self::assertSame('Salon et cuisine', BaseDeTest::ligne("SELECT titre FROM offre WHERE id = {$this->jeu->offre['a']}")['titre']);
    }

    public function testEnteteSansObjetRefuse(): void
    {
        $this->page("{$this->offre}/modifier");
        self::assertSame(422, $this->a->post("{$this->offre}/modifier", ['titre' => ' '])->getStatusCode());
        self::assertSame('Offre a', BaseDeTest::ligne("SELECT titre FROM offre WHERE id = {$this->jeu->offre['a']}")['titre']);
    }

    // Sous-chantier 21 : liste des offres (réponses de Xavier du 2026-11-12)

    /**
     * Deux offres de plus pour A : Façade (1000.00, client Zoé), Volets (50.00 à vérifier, client Albert).
     *
     * @return array{int, int}
     */
    private function deuxOffresDePlus(): array
    {
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        $clients = new DepotClients($this->jeu->base, new Portee($this->jeu->a));
        $fiche = static fn (string $nom): int => $clients->creer(['nom' => $nom, 'adresse' => new Adresse(), 'telephone' => null, 'courriel' => null], new \DateTimeImmutable('2026-11-07'));
        $facade = $depot->creerExemple('Façade', [new LigneExtraite('Façade', 1000, 'forfait', 100000, false, null)], $this->jeu->maintenant, $fiche('Zoé Modèle'));
        $volets = $depot->creerExemple('Volets', [new LigneExtraite('Volets', 1000, 'forfait', 5000, true, null)], $this->jeu->maintenant, $fiche('Albert Essai'));
        return [$facade, $volets];
    }

    /** Les titres de la section « Offres », dans l'ordre de la page (archives exclues). */
    private function ordre(string $page): string
    {
        // Les offres que la liste montre : celles gardées pour la seule recherche (rangées, archives) viennent après le
        // groupe « rangees » et ne comptent pas (campagne du 10.12).
        $offres = explode('data-groupe="rangees"', explode('data-archives', $page)[0])[0];
        preg_match_all('#<a class="o-t" href="/offres/\d+">([^<]+)</a>#', $offres, $m);
        return implode(', ', $m[1]);
    }

    public function testListeTrieeDeQuatreFacons(): void
    {
        $this->deuxOffresDePlus();
        self::assertSame('Façade, Offre a, Volets', $this->ordre($this->page('/?tri=montant')));
        // Client de A à Z, l'offre sans client à la fin.
        self::assertSame('Volets, Façade, Offre a', $this->ordre($this->page('/?tri=client')));
        self::assertStringStartsWith('Volets', $this->ordre($this->page('/?tri=relire')));
        // Refonte 2026-12 (D-0160) : les boutons de tri (aria-current) n'existent plus ; le paramètre reste lu.
        // Tri inconnu : l'ordre par défaut, sans erreur.
        self::assertSame(200, $this->a->get('/?tri=<script>')->getStatusCode());
        self::assertSame($this->ordre($this->page('/')), $this->ordre($this->page('/?tri=<script>')));
    }

    public function testLaCarteDUneOffrePorteTroisPointsEtLesQuestionsLeursBoutons(): void
    {
        // D-0230 : le mot « Plus » redevient trois points ; le menu (ou la carte glissée, au téléphone) propose « Archiver »
        // et « Supprimer ».
        $accueil = $this->page('/');
        self::assertMatchesRegularExpression('#<details class="lg-act"><summary class="suppr menu-b" aria-label="Plus de gestes : [^"]+"><svg[^>]*>(<circle[^>]*/>){3}</svg></summary><div class="lg-menu" role="menu">#', $accueil);
        self::assertStringNotContainsString('menu-mot', $accueil);
        // Campagne du 10.12 (D-0237) : « Supprimer » demande confirmation dans une fenêtre de Dicta ; « Archiver » reste immédiat.
        self::assertMatchesRegularExpression('#<form method="post" action="/offres/\d+/supprimer" data-confirmer="Supprimer «&nbsp;[^"]+&nbsp;»&nbsp;\?" data-confirmer-oui="Supprimer" data-confirmer-non="Garder l.offre" data-confirmer-danger><input type="hidden" name="_csrf" value="[^"]+"><button class="danger" type="submit" role="menuitem">Supprimer</button></form>#', $accueil);
        self::assertMatchesRegularExpression('#<form method="post" action="/offres/\d+/archiver"><input type="hidden" name="_csrf" value="[^"]+"><button type="submit" role="menuitem">Archiver</button></form>#', $accueil);
        // D-0229 (5) : la question d'une suppression porte les libellés de ses deux boutons (fenêtre de Dicta, fluide.js).
        self::assertMatchesRegularExpression('#data-confirmer="Supprimer la fiche de [^"]+" data-confirmer-oui="Supprimer" data-confirmer-non="Garder la fiche" data-confirmer-danger#', $this->page('/clients'));
    }

    /**
     * Campagne du 10.12 (D-0237) : « Restaurer » depuis les archives dit où l'offre est revenue, avec « Voir » ; une offre
     * refusée revient sous « Refusées », hors de la liste qu'on a sous les yeux.
     */
    public function testRestaurerDitOuLOffreEstRevenue(): void
    {
        [$facade] = $this->deuxOffresDePlus();
        $this->page('/');
        $this->a->post("/offres/$facade/archiver", []);
        $this->page('/');
        self::assertSame(303, $this->a->post("/offres/$facade/restaurer", ['depuis' => 'archives'])->getStatusCode());
        $page = $this->page('/');
        self::assertMatchesRegularExpression('#<div class="snack" role="status"><span>«\x{00A0}Façade[^<]*\x{00A0}» restaurée\.</span><a href="/\#o' . $facade . '">Voir</a></div>#u', $page);

        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-02 09:00:00', refusee_le = '2026-11-05 09:00:00' WHERE id = $facade");
        $this->a->post("/offres/$facade/archiver", []);
        $this->page('/');
        $this->a->post("/offres/$facade/restaurer", ['depuis' => 'archives']);
        $page = $this->page('/');
        self::assertMatchesRegularExpression('#restaurée\x{00A0}: elle est sous «\x{00A0}Refusées\x{00A0}»\.</span><a href="/\?filtre=refusees\#o' . $facade . '">Voir</a>#u', $page);
        // « Annuler » d'une suppression passe par la même adresse, sans ce message.
        $this->a->post("/offres/$facade/archiver", []);
        $this->page('/');
        $this->a->post("/offres/$facade/restaurer", []);
        self::assertStringNotContainsString('restaurée', $this->page('/'));
    }

    public function testArchiverEtSupprimerGardentLeCompteDuMois(): void
    {
        [$facade] = $this->deuxOffresDePlus();
        // Refonte 2026-12 (D-0160) : le compteur visible « N offres ce mois » est supprimé de l'accueil (seul #compte-offres,
        // caché, reste) ; les assertions sur ce texte sont retirées, le reste (archives, restauration, suppression) demeure.
        $this->page('/');

        self::assertSame(303, $this->a->post("/offres/$facade/archiver", [])->getStatusCode());
        $page = $this->page('/');
        self::assertStringNotContainsString('Façade', $this->ordre($page));
        // Le bloc des archives seul : sur la page entière, l'expression d'avant épuisait la limite de retours de PCRE selon la
        // longueur de la page (déploiement du test refusé le 2026-12-11, « Backtrack limit exhausted »).
        self::assertMatchesRegularExpression('#^data-archives[^>]*>\s*<summary><span>Archives</span><span>1</span></summary>.*?Façade#s', (string) strstr($page, 'data-archives'));
        self::assertStringContainsString("action=\"/offres/$facade/restaurer\"", $page);

        $this->a->post("/offres/$facade/restaurer", []);
        self::assertStringContainsString('Façade', $this->ordre($this->page('/')));

        self::assertSame(303, $this->a->post("/offres/$facade/supprimer", [])->getStatusCode());
        $page = $this->page('/');
        self::assertStringNotContainsString('Façade</b>', $page);
        self::assertStringContainsString("«\u{00A0}Façade\u{00A0}» supprimée", $page);
        self::assertSame(404, $this->a->get("/offres/$facade")->getStatusCode());
        // « Annuler » la rend.
        $this->page('/');
        $this->a->post("/offres/$facade/restaurer", []);
        self::assertSame(200, $this->a->get("/offres/$facade")->getStatusCode());
    }

    public function testUnEchecNeComptePasSeRetireOuSeRelance(): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        $muet = '33333333-3333-4333-8333-333333333333';
        $transcrit = '44444444-4444-4444-8444-444444444444';
        $depot->creer($muet, 'visite.webm', 'audio/webm', 10, "{$this->jeu->a}/$muet.webm", $this->jeu->maintenant);
        $depot->creer($transcrit, 'visite2.webm', 'audio/webm', 10, "{$this->jeu->a}/$transcrit.webm", $this->jeu->maintenant);
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'echec', tentatives = 5, erreur = 'x' WHERE uuid IN ('$muet', '$transcrit')");
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET transcription = 'texte' WHERE uuid = '$transcrit'");

        $page = $this->page('/');
        self::assertSame(2, substr_count($page, 'Échec · ne compte pas dans vos offres'));
        // Refonte 2026-12 (D-0160) : plus de texte « 1 offre ce mois » ; l'échec n'entre pas dans le compte caché non plus.
        self::assertStringContainsString('<span id="compte-offres" hidden>1</span>', $page);

        self::assertSame(303, $this->a->post("/enregistrements/$muet/retirer", [])->getStatusCode());
        self::assertSame(1, substr_count($this->page('/'), 'Échec · ne compte pas dans vos offres'));

        // La page de la dictée, où mène le courriel d'échec, porte la relance (texte de Xavier, 2026-12-02).
        $fiche = $this->page("/enregistrements/$transcrit");
        self::assertMatchesRegularExpression('#<form id="reessayer" method="post" action="/enregistrements/' . $transcrit . '/reessayer"><input type="hidden" name="_csrf" value="[^"]+"></form>#', $fiche);
        self::assertStringContainsString('<button class="btn primary" type="submit" form="reessayer">Réessayer maintenant</button>', $fiche);

        // Relancé là où il s'était arrêté : la transcription faite n'est pas refaite (ni payée deux fois).
        $reponse = $this->a->post("/enregistrements/$transcrit/reessayer", []);
        self::assertSame("/enregistrements/$transcrit", $reponse->headers->get('Location'));
        self::assertSame(['statut' => 'transcrit', 'tentatives' => 0, 'erreur' => null],
            BaseDeTest::ligne("SELECT statut, tentatives, erreur FROM enregistrement WHERE uuid = '$transcrit'"));
    }

    public function testLaPreparationAvanceEtapeParEtape(): void
    {
        $uuid = $this->jeu->uuid['a'];
        $page = $this->page("/enregistrements/$uuid");
        // Reçu : l'envoi est fait, la transcription en cours ; app.js interroge l'état de cet enregistrement.
        self::assertMatchesRegularExpression('#<ol class="etapes" data-etapes data-uuid="' . $uuid . '">\s*<li class="done">.*Envoi de l&\#039;enregistrement.*<li class="cur">.*Transcription de la dictée.*<li class="todo">.*Lignes de l&\#039;offre#s', $page);
        // « Offre prête » n'est plus une étape (maquette v2, 2026-11-26) : la liste en compte trois.
        self::assertSame(1, preg_match('#<ol class="etapes" data-etapes data-uuid="' . $uuid . '">(.*?)</ol>#s', $page, $m));
        self::assertSame(3, substr_count($m[1] ?? '', '<li class='));
        self::assertStringContainsString('<noscript><meta http-equiv="refresh" content="5"></noscript>', $page);

        $etat = $this->a->get("/enregistrements/$uuid/etat");
        self::assertSame('no-store, private', $etat->headers->get('Cache-Control'));
        // Les six premiers champs : le suivi. Les suivants disent où arriver (ArriveeDicteeTest).
        self::assertSame(['statut' => 'recu', 'faites' => 1, 'echec' => false, 'essais' => 0, 'interrompu' => false, 'offre' => null], array_slice(json_decode((string) $etat->getContent(), true), 0, 6));

        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'transcrit' WHERE uuid = '$uuid'");
        self::assertSame(2, json_decode((string) $this->a->get("/enregistrements/$uuid/etat")->getContent(), true)['faites']);
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'pret' WHERE uuid = '$uuid'");
        self::assertSame(['statut' => 'pret', 'faites' => 3, 'echec' => false, 'essais' => 0, 'interrompu' => false, 'offre' => $this->jeu->offre['a']],
            array_slice(json_decode((string) $this->a->get("/enregistrements/$uuid/etat")->getContent(), true), 0, 6));
        // Prête : plus de suivi sur la page, le bouton mène à l'offre.
        $page = $this->page("/enregistrements/$uuid");
        self::assertStringNotContainsString('data-uuid', $page);
        self::assertStringContainsString('href="/offres/' . $this->jeu->offre['a'] . '">Voir l\'offre', $page);
    }

    public function testValiditeEtPaiementSeChoisissentDUnToucher(): void
    {
        $page = $this->page('/reglages/conditions');
        // Valeurs par défaut cochées : 30 jours de validité, paiement à 30 jours.
        self::assertStringContainsString('name="validite_choix" value="30" checked', $page);
        self::assertStringContainsString('name="validite_choix" value="autre">Autre', $page);
        self::assertStringNotContainsString('value="90"', $page);
        self::assertStringContainsString('name="paiement_type" value="jours" checked', $page);
        self::assertStringContainsString('name="paiement_jours_choix" value="30" checked', $page);
        self::assertStringContainsString('<span data-phrase>À 30 jours dès la fin des travaux.</span>', $page);

        // Acomptes « Autre » : enregistrés, cochés au retour, et la phrase va dans le document.
        self::assertSame(303, $this->a->post('/reglages', ['entreprise' => 'Peinture Exemple', 'tva' => '810', 'arrondi' => '1',
            'validite_choix' => 'autre', 'validite_jours' => '45', 'paiement_type' => 'acomptes',
            'paiement_acomptes_choix' => 'autre', 'paiement_acomptes' => '20, 30, 50'])->getStatusCode());
        self::assertSame(['validite_jours' => 45, 'paiement_type' => 'acomptes', 'paiement_acomptes' => '20,30,50'],
            BaseDeTest::ligne("SELECT validite_jours, paiement_type, paiement_acomptes FROM artisan WHERE id = {$this->jeu->a}"));
        $page = $this->page('/reglages/conditions');
        self::assertStringContainsString('name="validite_choix" value="autre" checked', $page);
        self::assertStringContainsString('name="paiement_acomptes_choix" value="autre" checked', $page);
        self::assertStringContainsString('value="20, 30, 50"', $page);
        $phrase = "20\u{00A0}% à la commande, 30\u{00A0}% en cours de travaux, 50\u{00A0}% à la fin des travaux.";
        self::assertStringContainsString($phrase, $page);
        // Le document écrit ses espaces insécables « &nbsp; » (filtre « phrase », 2026-11-23).
        self::assertStringContainsString(str_replace("\u{00A0}", '&nbsp;', $phrase), $this->page($this->offre . '/document'));

        // Pas d'offre sans validité ; des acomptes qui ne font pas 100 sont refusés, rien n'est changé.
        $this->page('/reglages');
        $refus = $this->a->post('/reglages', ['entreprise' => 'Peinture Exemple', 'tva' => '810', 'validite_choix' => 'autre', 'validite_jours' => '0',
            'paiement_type' => 'acomptes', 'paiement_acomptes_choix' => 'autre', 'paiement_acomptes' => '30, 30']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString("L&#039;offre doit avoir une durée de validité", (string) $refus->getContent());
        self::assertStringContainsString('De 2 à 4 acomptes qui font 100', (string) $refus->getContent());
        self::assertSame(45, BaseDeTest::ligne("SELECT validite_jours FROM artisan WHERE id = {$this->jeu->a}")['validite_jours']);
    }

    public function testReglagesDeLEnteteNormalisesEtRefuses(): void
    {
        $this->page('/reglages');
        $champs = ['entreprise' => 'Peinture A', 'adresse_rue' => 'Rue', 'adresse_numero' => '1', 'adresse_npa' => '2800', 'adresse_localite' => 'Delémont',
                   'telephone' => '032 422 00 00', 'courriel_contact' => 'info@exemple.ch',
                   'ide' => 'che 123 456 789 tva', 'tva' => '810', 'arrondi' => '1', 'validite_jours' => '45', 'paiement_jours' => '30'];
        self::assertSame(303, $this->a->post('/reglages', $champs)->getStatusCode());
        self::assertSame(['ide' => 'CHE-123.456.789', 'validite_jours' => 45, 'adresse_npa' => '2800'],
            BaseDeTest::ligne("SELECT ide, validite_jours, adresse_npa FROM artisan WHERE id = {$this->jeu->a}"));
        $this->page('/reglages');
        $reponse = $this->a->post('/reglages', ['ide' => 'CHE-12', 'courriel_contact' => 'pas un courriel', 'validite_jours' => '0', 'adresse_npa' => '12'] + $champs);
        self::assertSame(422, $reponse->getStatusCode());
        foreach (['ide', 'courriel_contact', 'validite_jours', 'adresse_npa'] as $champ) {
            self::assertStringContainsString("aria-describedby=\"err-$champ\"", (string) $reponse->getContent(), $champ);
        }
        self::assertSame('CHE-123.456.789', BaseDeTest::ligne("SELECT ide FROM artisan WHERE id = {$this->jeu->a}")['ide']);
    }

    public function testDocumentDeLOffre(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET adresse_rue = 'Rue', adresse_numero = '1', adresse_npa = '2800', adresse_localite = 'Delémont', adresse_pays = 'CH', ide = 'CHE-123.456.789', validite_jours = 30 WHERE id = {$this->jeu->a}");
        // Nom et lieu dictés, pas encore confirmés : le document les porte déjà.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_dicte = 'Madame Exemple', lieu_dicte = 'Rue du Test 4' WHERE id = {$this->jeu->offre['a']}");
        $doc = $this->page("{$this->offre}/document");
        foreach (['Entreprise A', 'Offre n°&nbsp;1', 'Delémont, le 07.11.2026', 'Madame Exemple<br>Rue du Test 4', 'Peinture murale a',
                  '12.5&nbsp;m²', '231.25', 'TVA 8,1', "CHF\u{00A0}250.00", "valable jusqu'au 07.12.2026", 'CHE-123.456.789 TVA'] as $attendu) {
            self::assertStringContainsString($attendu, $doc);
        }
        self::assertStringNotContainsString('À vérifier', $doc);
    }

    public function testDocumentSignaleCeQuiManque(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET prix_centimes = 0 WHERE id = {$this->ligne}");
        Jeu::sansAdresse($this->jeu->a);
        $doc = $this->page("{$this->offre}/document");
        self::assertStringContainsString('1 ligne sans prix', $doc);
        self::assertStringContainsString('Client à compléter', $doc);
        self::assertStringContainsString('Votre adresse manque', $doc);
    }

    public function testPdfDeLOffre(): void
    {
        $reponse = $this->a->get("{$this->offre}/pdf");
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        self::assertSame('inline; filename="Offre-1.pdf"', $reponse->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', (string) $reponse->getContent());
        self::assertGreaterThan(2000, strlen((string) $reponse->getContent()));
    }
}
