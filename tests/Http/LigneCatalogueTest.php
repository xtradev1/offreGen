<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Décision D6 de Xavier (maquette 24, 2026-11-15) : une ligne proposée par l'IA hors catalogue se range en un toucher.
 * « Créer le produit » : le produit naît de la ligne (désignation, unité, prix), la ligne s'y rattache.
 * « Rattacher à un produit » : la ligne devient ce produit (désignation, unité et prix du catalogue, comme
 * l'extraction le fait) et le nom que l'IA avait donné à la ligne devient un synonyme du produit.
 */
final class LigneCatalogueTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private string $offre;
    private int $libre;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->offre = '/offres/' . $this->jeu->offre['a'];
        $pdo = BaseDeTest::pdo();
        $requete = $pdo->prepare('INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier, entendu) VALUES (?, ?, 9, ?, ?, ?, ?, 0, ?)');
        $requete->execute([$this->jeu->a, $this->jeu->offre['a'], 'Crépi de soubassement', 18000, 'm²', 3800, 'refaire le crépi en bas, à peu près dix-huit mètres']);
        $this->libre = (int) $pdo->lastInsertId();
    }

    private function page(string $chemin): string
    {
        $reponse = $this->a->get($chemin);
        self::assertSame(200, $reponse->getStatusCode(), $chemin);
        return (string) $reponse->getContent();
    }

    /** @return array<string, mixed> */
    private function ligneEnBase(): array
    {
        return BaseDeTest::ligne("SELECT * FROM ligne WHERE id = {$this->libre}");
    }

    public function testUneLigneHorsCatalogueMeneALaFicheMettreAuCatalogue(): void
    {
        // 4a (2026-11-20) : une bande sous la ligne, plus deux boutons.
        $page = $this->page($this->offre);
        // Refonte 2026-12 (D-0160) : la bande « Pas dans votre catalogue » devient « Pas dans mes prix · Ajouter » sous le nom.
        self::assertStringContainsString("Pas dans mes prix · <a class=\"note-act\" href=\"{$this->offre}/lignes/{$this->libre}/catalogue\" data-en-feuille", $page);
        self::assertSame(1, substr_count($page, 'Pas dans mes prix'), 'Une ligne déjà au catalogue ne la montre pas.');
        self::assertStringNotContainsString('Créer le produit</button>', $page);
        // 4b : sans produit proche, la fiche s'ouvre sur « Nouveau produit », nom, unité et prix repris.
        $fiche = $this->page("{$this->offre}/lignes/{$this->libre}/catalogue");
        self::assertMatchesRegularExpression('#name="onglet_catalogue" value="nouveau" checked#', $fiche);
        self::assertStringContainsString('value="Crépi de soubassement"', $fiche);
        self::assertMatchesRegularExpression('#id="prix" name="prix" value="38(\.00)?"#', $fiche);
    }

    public function testLaFicheCreeLeProduitDansLaCategorieChoisie(): void
    {
        $this->page("{$this->offre}/lignes/{$this->libre}/catalogue");
        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/produit", ['designation' => 'Crépi de soubassement', 'unite' => 'm²',
            'prix' => '40', 'categorie' => '', 'nouvelle_categorie' => 'Façades']);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        $p = BaseDeTest::ligne("SELECT * FROM produit WHERE artisan_id = {$this->jeu->a} AND designation = 'Crépi de soubassement'");
        self::assertSame(['Façades', 4000], [$p['categorie'], (int) $p['prix_centimes']]);
        self::assertSame((int) $p['id'], (int) $this->ligneEnBase()['produit_id']);
        // Une saisie refusée revient sur la fiche, onglet « Nouveau produit », rien n'est créé.
        $this->page($this->offre);
        $avant = BaseDeTest::compter('produit', "artisan_id = {$this->jeu->a}");
        $pdo = BaseDeTest::pdo();
        $pdo->prepare('INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier, entendu) VALUES (?, ?, 10, ?, 1000, ?, 0, 0, NULL)')
            ->execute([$this->jeu->a, $this->jeu->offre['a'], 'Ponçage des radiateurs', 'forfait']);
        $autre = (int) $pdo->lastInsertId();
        $refus = $this->a->post("{$this->offre}/lignes/$autre/produit", ['designation' => '', 'unite' => 'forfait', 'prix' => '1', 'categorie' => 'Façades', 'nouvelle_categorie' => '']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('Le produit n\'est pas créé', (string) $refus->getContent());
        self::assertMatchesRegularExpression('#name="onglet_catalogue" value="nouveau" checked#', (string) $refus->getContent());
        self::assertSame($avant, BaseDeTest::compter('produit', "artisan_id = {$this->jeu->a}"));
    }

    public function testLaFicheCorrigeAussiLaLigneDeLOffreEtLaValide(): void
    {
        // Xavier, 2026-12-04, en production : « Travers teints » corrigé en « Travertins » sur la fiche. Le catalogue
        // prenait le bon nom, l'offre gardait le faux, et la ligne restait « à vérifier ».
        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 1 WHERE id = {$this->libre}");
        self::assertStringContainsString("{$this->offre}/lignes/{$this->libre}/juste", $this->page($this->offre));
        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/produit", ['designation' => 'Crépi du soubassement, deux couches', 'unite' => 'm',
            'prix' => '45', 'categorie' => '', 'nouvelle_categorie' => 'Façades']);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        $p = BaseDeTest::ligne("SELECT * FROM produit WHERE artisan_id = {$this->jeu->a} AND designation = 'Crépi du soubassement, deux couches'");
        $l = $this->ligneEnBase();
        self::assertSame(['Crépi du soubassement, deux couches', 'm', 4500, 18000, 0, (int) $p['id']],
            [$l['designation'], $l['unite'], (int) $l['prix_centimes'], (int) $l['quantite_milliemes'], (int) $l['a_verifier'], (int) $l['produit_id']]);
        $page = $this->page($this->offre);
        self::assertStringContainsString('Crépi du soubassement, deux couches', $page);
        self::assertStringNotContainsString('Crépi de soubassement', $page, 'L\'ancien nom a quitté l\'offre.');
        self::assertStringNotContainsString("{$this->offre}/lignes/{$this->libre}/juste", $page, 'Plus de « C\'est juste » sur une ligne rangée.');
    }

    public function testLaListeDuChampDAjoutRevientAvecLeProduitCree(): void
    {
        // Xavier, 2026-12-04, en production : un produit créé depuis l'offre ne se proposait à l'ajout d'une ligne
        // qu'après un rechargement. fluide.js demande le morceau « ajout-pc-liste » avec l'envoi de la fiche.
        self::assertStringNotContainsString('Travertin', $this->page($this->offre));
        $this->page("{$this->offre}/lignes/{$this->libre}/catalogue");
        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/produit", ['designation' => 'Travertin, pose', 'unite' => 'm²', 'prix' => '90',
            'categorie' => '', 'nouvelle_categorie' => 'Sols'], entetes: ['X-Morceaux' => 'lignes ajout-pc-liste', 'X-Morceaux-Ici' => $this->offre]);
        self::assertSame(200, $r->getStatusCode(), (string) $r->getContent());
        $corps = (string) $r->getContent();
        self::assertStringNotContainsString('<html', $corps);
        self::assertMatchesRegularExpression('#<ul id="ajout-pc-liste"[^>]*>.*<li role="option" data-id="\d+" data-texte="[^"]*travertin[^"]*" hidden(="")?><span>Travertin, pose</span>#s', $corps);
        self::assertStringContainsString('id="lignes"', $corps);
    }

    public function testChangerLeNomDUneLigneRangeeDemandeSiLeCatalogueSuit(): void
    {
        // Xavier, 2026-12-04 : « Travertin » devient « Travertins » sur l'offre ; la ligne demande une fois si le catalogue suit.
        $ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']} AND produit_id IS NOT NULL ORDER BY id LIMIT 1")['id'];
        $produit = (int) BaseDeTest::ligne("SELECT produit_id FROM ligne WHERE id = $ligne")['produit_id'];
        $nom = static fn (): string => (string) BaseDeTest::ligne("SELECT designation FROM produit WHERE id = $produit")['designation'];
        $question = "{$this->offre}/lignes/$ligne/nom/catalogue";
        $avant = $nom();
        self::assertStringNotContainsString($question, $this->page($this->offre));
        // Une quantité changée ne pose pas la question.
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['quantite' => '3'])->getStatusCode());
        self::assertStringNotContainsString($question, $this->page($this->offre));
        // Le nom changé à la main la pose ; « Non » laisse le catalogue comme il est.
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['designation' => $avant . 's'])->getStatusCode());
        $page = $this->page($this->offre);
        self::assertStringContainsString($question, $page);
        self::assertStringContainsString('Mettre aussi ce nom dans mes prix&nbsp;?', $page);
        // Une quantité changée entre-temps ne retire pas la question.
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['quantite' => '4'])->getStatusCode());
        self::assertStringContainsString($question, $this->page($this->offre));
        self::assertSame(303, $this->a->post($question, ['choix' => 'non'])->getStatusCode());
        self::assertSame($avant, $nom());
        self::assertStringNotContainsString($question, $this->page($this->offre));
        self::assertSame($avant . 's', (string) BaseDeTest::ligne("SELECT designation FROM ligne WHERE id = $ligne")['designation'], 'La ligne garde son nom.');
        // Un nouveau nom repose la question ; « Oui » change le produit.
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['designation' => $avant . ' fin'])->getStatusCode());
        $this->page($this->offre);
        self::assertSame(303, $this->a->post($question, ['choix' => 'oui'])->getStatusCode());
        self::assertSame($avant . ' fin', $nom());
        $page = $this->page($this->offre);
        self::assertStringNotContainsString($question, $page);
        self::assertStringContainsString('Nom changé au catalogue', $page);
        // Sans question en attente : refus, le catalogue ne bouge pas.
        self::assertSame(409, $this->a->post($question, ['choix' => 'oui'])->getStatusCode());
        // Le nom du produit remis tel quel ne pose rien.
        $this->page($this->offre);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['designation' => $avant . ' autre'])->getStatusCode());
        $this->page($this->offre);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne", ['designation' => $avant . ' fin'])->getStatusCode());
        self::assertStringNotContainsString($question, $this->page($this->offre));
    }

    public function testUneLigneHorsCatalogueOuDejaDifferenteNePoseAucuneQuestion(): void
    {
        // Hors catalogue : rien à faire suivre.
        $this->page($this->offre);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/{$this->libre}", ['designation' => 'Crépi du bas'])->getStatusCode());
        self::assertStringNotContainsString('/nom/catalogue', $this->page($this->offre));
        // Une ligne dont le nom différait déjà de son produit (offre d'avant le 2026-12-04) : aucune question sans geste.
        $ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']} AND produit_id IS NOT NULL ORDER BY id LIMIT 1")['id'];
        BaseDeTest::pdo()->exec("UPDATE ligne SET designation = 'Ancien nom' WHERE id = $ligne");
        self::assertStringNotContainsString('/nom/catalogue', $this->page($this->offre));
        // Un autre artisan ne répond pas à la question d'une ligne qui n'est pas la sienne.
        BaseDeTest::pdo()->exec("UPDATE ligne SET nom_a_ranger = 1 WHERE id = $ligne");
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        $b->get('/offres/' . $this->jeu->offre['b']);
        self::assertSame(404, $b->post("{$this->offre}/lignes/$ligne/nom/catalogue", ['choix' => 'oui'])->getStatusCode());
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT nom_a_ranger FROM ligne WHERE id = $ligne")['nom_a_ranger']);
    }

    public function testUneLigneRangeeChangeDeProduitDUnToucher(): void
    {
        // Xavier, 2026-12-04 : l'IA a pris le mauvais produit. La fiche de la ligne mène à la liste ; un toucher, et la
        // ligne prend le nom, l'unité et le prix du bon produit, et garde sa quantité.
        $ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']} AND produit_id IS NOT NULL ORDER BY id LIMIT 1")['id'];
        $avant = BaseDeTest::ligne("SELECT * FROM ligne WHERE id = $ligne");
        $pdo = BaseDeTest::pdo();
        $pdo->prepare('INSERT INTO produit (artisan_id, categorie, designation, unite, prix_centimes) VALUES (?, ?, ?, ?, ?)')
            ->execute([$this->jeu->a, 'Sols', 'Travertin, pose', 'm', 9000]);
        $bon = (int) $pdo->lastInsertId();
        $fiche = $this->page("{$this->offre}/lignes/$ligne");
        self::assertStringContainsString("href=\"{$this->offre}/lignes/$ligne/catalogue?onglet=existant\" data-en-feuille>Changer de produit</a>", $fiche);
        // Une ligne hors catalogue n'a pas ce lien : elle a « Mettre au catalogue ».
        $libre = $this->page("{$this->offre}/lignes/{$this->libre}");
        self::assertStringNotContainsString('Changer de produit', $libre);
        self::assertStringContainsString("href=\"{$this->offre}/lignes/{$this->libre}/catalogue?onglet=existant\" data-en-feuille>Choisir un produit de mes prix</a>", $libre);
        $liste = $this->page("{$this->offre}/lignes/$ligne/catalogue?onglet=existant");
        self::assertMatchesRegularExpression('#name="onglet_catalogue" value="existant" checked#', $liste);
        self::assertStringNotContainsString('devient un mot reconnu', $liste);
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/$ligne/rattacher", ['produit' => (string) $bon])->getStatusCode());
        $apres = BaseDeTest::ligne("SELECT * FROM ligne WHERE id = $ligne");
        self::assertSame(['Travertin, pose', 'm', $bon, (int) $avant['quantite_milliemes']],
            [$apres['designation'], $apres['unite'], (int) $apres['produit_id'], (int) $apres['quantite_milliemes']]);
        // L'ancien nom, celui d'un autre produit, ne devient pas un mot reconnu du nouveau.
        self::assertNull(BaseDeTest::ligne("SELECT synonymes FROM produit WHERE id = $bon")['synonymes']);
    }

    public function testUnPrixLaisseVideSurLaFicheNeVidePasCeluiDeLaLigne(): void
    {
        $this->page("{$this->offre}/lignes/{$this->libre}/catalogue");
        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/produit", ['designation' => 'Crépi de soubassement', 'unite' => 'm²',
            'prix' => '', 'categorie' => '', 'nouvelle_categorie' => 'Façades']);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        $p = BaseDeTest::ligne("SELECT * FROM produit WHERE artisan_id = {$this->jeu->a} AND designation = 'Crépi de soubassement'");
        self::assertSame(0, (int) $p['prix_centimes']);
        self::assertSame(3800, (int) $this->ligneEnBase()['prix_centimes']);
    }

    public function testCreerLeProduitRangeLaLigneAuCatalogueEnUnToucher(): void
    {
        $this->page($this->offre);
        BaseDeTest::pdo()->exec("UPDATE ligne SET a_verifier = 1 WHERE id = {$this->libre}");
        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/produit", []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame(0, (int) $this->ligneEnBase()['a_verifier'], 'Ranger au catalogue valide la ligne.');
        $p = BaseDeTest::ligne("SELECT * FROM produit WHERE artisan_id = {$this->jeu->a} AND designation = 'Crépi de soubassement'");
        self::assertSame(['m²', 3800], [$p['unite'], (int) $p['prix_centimes']]);
        self::assertSame((int) $p['id'], (int) $this->ligneEnBase()['produit_id']);
        self::assertStringContainsString('ajouté au catalogue', $this->page($this->offre));
        self::assertStringNotContainsString('Créer le produit</button>', $this->page($this->offre));
    }

    public function testRattacherReprendLeProduitEtGardeLeMotEnSynonyme(): void
    {
        $pdo = BaseDeTest::pdo();
        $pdo->exec("INSERT INTO produit (artisan_id, categorie, designation, unite, prix_centimes, synonymes) VALUES ({$this->jeu->a}, 'Façade', 'Crépi rustique', 'm²', 4200, 'ribé')");
        $produit = (int) $pdo->lastInsertId();
        $choix = $this->page("{$this->offre}/lignes/{$this->libre}/rattacher");
        self::assertStringContainsString('value="Crépi"', $choix, 'la recherche part du premier mot de la ligne');
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/lignes/{$this->libre}/rattacher\"[^>]*>.*name=\"produit\" value=\"$produit\"#s", $choix);
        self::assertStringContainsString('«&nbsp;Crépi de soubassement&nbsp;» sera ajouté aux synonymes', $choix);

        $r = $this->a->post("{$this->offre}/lignes/{$this->libre}/rattacher", ['produit' => (string) $produit]);
        self::assertSame(303, $r->getStatusCode());
        $l = $this->ligneEnBase();
        self::assertSame([$produit, 'Crépi rustique', 4200, 18000], [(int) $l['produit_id'], $l['designation'], (int) $l['prix_centimes'], (int) $l['quantite_milliemes']]);
        // 4b (2026-11-20) : un autre prix au catalogue ; la ligne garde le sien en note et passe à vérifier.
        self::assertSame([3800, 1], [(int) $l['prix_dicte_centimes'], (int) $l['a_verifier']]);
        self::assertSame('ribé, Crépi de soubassement', BaseDeTest::ligne("SELECT synonymes FROM produit WHERE id = $produit")['synonymes']);
    }

    public function testRattacherGardeLeTauxDeTvaDuProduit(): void
    {
        // Trouvé le 2026-11-17 : le synonyme ajouté réécrivait le produit sans son taux, remis à NULL.
        $pdo = BaseDeTest::pdo();
        $pdo->exec("INSERT INTO produit (artisan_id, categorie, designation, unite, prix_centimes, tva_pour_dix_mille) VALUES ({$this->jeu->a}, 'Façade', 'Crépi rustique', 'm²', 4200, 260)");
        $produit = (int) $pdo->lastInsertId();
        $this->page("{$this->offre}/lignes/{$this->libre}/rattacher");
        self::assertSame(303, $this->a->post("{$this->offre}/lignes/{$this->libre}/rattacher", ['produit' => (string) $produit])->getStatusCode());
        $p = BaseDeTest::ligne("SELECT tva_pour_dix_mille, synonymes FROM produit WHERE id = $produit");
        self::assertSame([260, 'Crépi de soubassement'], [(int) $p['tva_pour_dix_mille'], $p['synonymes']]);
    }

    public function testUneLigneDejaAuCatalogueNeSeRangePasDeNouveau(): void
    {
        $ligneCatalogue = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre['a']} AND produit_id IS NOT NULL")['id'];
        $this->page($this->offre);
        self::assertSame(409, $this->a->post("{$this->offre}/lignes/$ligneCatalogue/produit", [])->getStatusCode());
    }
}
