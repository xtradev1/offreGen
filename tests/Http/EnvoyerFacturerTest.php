<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Envoyer (D8, maquette 24) et facturer en trois touchers (maquette 25, réponses de Xavier du 2026-11-15).
 * D8 : « Envoyer » passe par le partage du téléphone, le PDF joint ; l'offre est notée envoyée quand le partage a
 * réussi. Ensuite, l'action principale de l'offre devient « Facturer », qui s'ouvre dans une feuille.
 * E1 : la feuille montre l'aperçu ; rien n'est créé avant « Créer la facture ». E2 : le bouton s'appelle « Créer la
 * facture ». E3 : pas de page de confirmation. E4 : 20/30/40/50 % ou un montant en CHF, TVA comprise. E5 : la facture
 * créée s'ouvre en PDF ; un brouillon ne sert qu'à corriger les lignes d'une finale et n'a pas encore de numéro.
 *
 * L'offre du jeu : 12,5 m² à 18.50, soit 231.25 HT, 18.73 de TVA, 250.00 TTC arrondi.
 */
final class EnvoyerFacturerTest extends TestCase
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
        // Une offre avec son client et un plan de trois acomptes, comme la démo.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = {$this->jeu->offre['a']}");
        $this->a->get('/reglages');
        $this->a->post('/reglages', ['paiement_type' => 'acomptes', 'paiement_acomptes_choix' => '30/30/40', 'retour' => '/reglages']);
    }

    private function page(string $chemin): string
    {
        $reponse = $this->a->get($chemin);
        self::assertSame(200, $reponse->getStatusCode(), $chemin);
        return (string) $reponse->getContent();
    }

    /**
     * @param array<string, string> $champs
     * @return array{int, string} le code et l'adresse de la redirection
     */
    private function facturer(array $champs): array
    {
        $this->page($this->offre . '/facturer');
        $r = $this->a->post($this->offre . '/facturer', $champs + ['genre' => 'acompte', 'pourcent' => '30', 'numero' => '2026-050', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer']);
        return [$r->getStatusCode(), (string) ($r->headers->get('Location') ?? $r->getContent())];
    }

    public function testEnvoyerPartageLePdfEtNoteLEnvoi(): void
    {
        $apercu = $this->page($this->offre . '/apercu');
        self::assertMatchesRegularExpression("#<a class=\"btn primary grand\" href=\"{$this->offre}/pdf\" download=\"Offre-\d+\.pdf\" data-partager data-titre=\"[^\"]+\">.*<span data-libelle-partage>Partager le PDF</span></a>#s", $apercu);
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/envoyee\" data-apres-partage>#", $apercu);

        self::assertNull(BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = {$this->jeu->offre['a']}")['envoyee_le']);
        $r = $this->a->post($this->offre . '/envoyee', []);
        self::assertSame(303, $r->getStatusCode());
        self::assertNotNull(BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = {$this->jeu->offre['a']}")['envoyee_le']);
        $offre = $this->page($this->offre);
        // Refonte 2026-12 (D-0160) : la pastille dit « Envoyée », la date passe dans l'avis sous le titre.
        self::assertMatchesRegularExpression('#<span id="etat-offre" class="etat attente">Envoyée</span>#', $offre);
        self::assertMatchesRegularExpression('#<div class="avis-envoyee"><span>Notée envoyée le \d{2}\.\d{2}\.\d{4}&nbsp;: une modification crée une nouvelle version\.</span><form method="post" action="/offres/\d+/annuler/envoi">#', $offre);
        // Refonte 2026-12 (D-0160) : l'offre envoyée propose « Relancer » ; « Facturer » n'est plus sur l'écran de l'offre avant son
        // acceptation (il reste sur l'aperçu, qui ouvre d'abord « Cette offre n'est pas encore acceptée », W6).
        self::assertMatchesRegularExpression("#<a class=\"btn primary garder \" href=\"{$this->offre}/relancer\" data-en-feuille>.*?Relancer</a>#s", $offre);
        // D-0078 : « Elle est acceptée » note l'acceptation d'un geste, sans fenêtre (campagne Haiku, 09.12).
        self::assertMatchesRegularExpression("#<form class=\"f-geste\" method=\"post\" action=\"{$this->offre}/reponse\">.*?name=\"reponse\" value=\"acceptee\"><button class=\"btn \" type=\"submit\">Elle est acceptée</button></form>#s", $offre);
        // D-0229 (1) : la barre du bas du téléphone ne porte plus « Elle est acceptée » (touchée par erreur à la place d'un
        // onglet) ; elle garde le total, l'œil du PDF et « Relancer ».
        self::assertSame(1, preg_match('#<div class="barre-bas mobile-seul" id="actions-offre">(.*?)\n  </div>#s', $offre, $barre));
        $barre = $barre[1] ?? '';
        self::assertStringNotContainsString('Elle est acceptée', $barre);
        self::assertStringContainsString('aria-label="Voir le PDF"', $barre);
        self::assertStringContainsString('Relancer</a>', $barre);
        self::assertStringContainsString("{$this->offre}/facturer/accepter", $this->page($this->offre . '/apercu'));
    }

    /** La feuille : l'acompte suivant choisi, les puces, le bouton qui dit le montant ; plus de « Vérifier avant d'émettre ». */
    public function testLaFeuilleFacturer(): void
    {
        $page = $this->page($this->offre . '/facturer');
        // D-0276 : sans IBAN dans les réglages, le formulaire le porte, et une fenêtre prévient avant de créer (app.js).
        self::assertSame('', (string) BaseDeTest::ligne("SELECT COALESCE(iban, '') AS i FROM artisan WHERE id = {$this->jeu->a}")['i']);
        self::assertMatchesRegularExpression('#<form id="facturer" method="post" action="' . $this->offre . '/facturer" data-sans-iban data-facturer data-apercu="' . $this->offre . '/facturer/apercu" data-sortir>#', $page);
        BaseDeTest::pdo()->exec("UPDATE artisan SET iban = 'CH9300762011623852957' WHERE id = {$this->jeu->a}");
        $page = $this->page($this->offre . '/facturer');
        self::assertMatchesRegularExpression('#<form id="facturer" method="post" action="' . $this->offre . '/facturer" data-facturer data-apercu="' . $this->offre . '/facturer/apercu" data-sortir>#', $page);
        foreach (['20', '30', '40', '50', 'chf'] as $v) {
            self::assertMatchesRegularExpression('#<input type="radio" name="pourcent" value="' . $v . '"' . ($v === '30' ? ' checked' : '') . '>#', $page, $v);
        }
        self::assertMatchesRegularExpression('#<input id="montant" name="montant"[^>]*inputmode="decimal"#', $page);
        // 30 % de 231.25 HT = 69.38, TVA 5.62, 75.00 TTC.
        self::assertStringContainsString("<button class=\"btn primary grand\" type=\"submit\" form=\"facturer\" name=\"suite\" value=\"creer\" data-bouton-creer data-attente=\"Création…\">Créer la facture · CHF\u{00A0}75.00</button>", $page);
        self::assertStringContainsString('data-apercu-mini', $page);
        self::assertStringContainsString('Aperçu', $page);
        self::assertStringNotContainsString('Vérifier avant', $page);
        self::assertStringNotContainsString('Émettre', $page);
    }

    /** Trois touchers : Facturer (GET), Créer la facture (POST), et le PDF prêt à envoyer. */
    public function testCreerLaFactureLEmetEtOuvreSonPdf(): void
    {
        [$code, $vers] = $this->facturer(['pourcent' => '25']);
        self::assertSame(303, $code, $vers);
        $f = BaseDeTest::ligne("SELECT * FROM facture WHERE numero = '2026-050'");
        self::assertSame(['emise', 25, null], [$f['statut'], (int) $f['acompte_pourcent'], $f['acompte_nombre']]);
        self::assertSame("/factures/{$f['id']}/apercu", $vers);
        self::assertStringContainsString("Acompte 1 (25\u{00A0}%), selon offre", (string) BaseDeTest::ligne("SELECT designation FROM facture_ligne WHERE facture_id = {$f['id']}")['designation'],
            'Hors plan : pas de « sur 3 ».');

        $apercu = $this->page("/factures/{$f['id']}/apercu");
        self::assertMatchesRegularExpression("#data-pdf=\"/factures/{$f['id']}/pdf\"#", $apercu);
        self::assertMatchesRegularExpression("#href=\"/factures/{$f['id']}/pdf\" download=\"Facture-2026-050\.pdf\" data-partager#", $apercu);
    }

    public function testLAcompteDuPlanGardeSonRang(): void
    {
        $this->facturer([]);
        $f = BaseDeTest::ligne("SELECT * FROM facture WHERE numero = '2026-050'");
        self::assertSame([30, 3], [(int) $f['acompte_pourcent'], (int) $f['acompte_nombre']]);
        self::assertStringContainsString("Acompte 1 sur 3 (30\u{00A0}%)", (string) BaseDeTest::ligne("SELECT designation FROM facture_ligne WHERE facture_id = {$f['id']}")['designation']);
    }

    /** E4 : un montant tapé TVA comprise ; la facture tombe dessus. */
    public function testUnAcompteEnFrancsTvaComprise(): void
    {
        [$code, $vers] = $this->facturer(['pourcent' => 'chf', 'montant' => "100.00"]);
        self::assertSame(303, $code, $vers);
        $f = BaseDeTest::ligne("SELECT * FROM facture WHERE numero = '2026-050'");
        self::assertSame(['emise', 10000, null], [$f['statut'], (int) $f['ttc'], $f['acompte_pourcent']]);
        self::assertSame("Acompte 1, selon offre n°\u{00A0}1", (string) BaseDeTest::ligne("SELECT designation FROM facture_ligne WHERE facture_id = {$f['id']}")['designation']);
    }

    public function testUnMontantImpossibleEstRefuseSansRienEcrire(): void
    {
        foreach (['' => 'Indiquez le montant', '0' => 'Indiquez le montant', 'abc' => 'Indiquez le montant', '250.05' => 'reste à facturer'] as $montant => $message) {
            [$code, $page] = $this->facturer(['pourcent' => 'chf', 'montant' => (string) $montant]);
            self::assertSame(422, $code, "montant « $montant »");
            self::assertStringContainsString($message, $page, "montant « $montant »");
        }
        [$code, $page] = $this->facturer(['pourcent' => '120']);
        self::assertSame(422, $code);
        self::assertStringContainsString('Pourcentage entier, de 1 à 100', $page);
        self::assertSame(0, BaseDeTest::compter('facture'));
    }

    /** E1 : l'aperçu se recalcule à chaque choix, et n'écrit rien. */
    public function testLApercuNEcritRien(): void
    {
        $this->page($this->offre . '/facturer');
        $apercu = $this->page($this->offre . '/facturer/apercu?genre=acompte&pourcent=chf&montant=100&numero=2026-050&date=2026-11-07&echeance=2026-12-07');
        self::assertStringContainsString('data-a-payer="10000"', $apercu);
        self::assertStringContainsString("data-bouton=\"Créer la facture · CHF\u{00A0}100.00\"", $apercu);
        self::assertStringContainsString('<article class="paper apercu">', $apercu);
        self::assertStringContainsString('2026-050', $apercu);
        $finale = $this->page($this->offre . '/facturer/apercu?genre=finale&numero=2026-050&date=2026-11-07&echeance=2026-12-07');
        self::assertStringContainsString('data-a-payer="25000"', $finale);
        self::assertStringContainsString('Peinture murale a', $finale);
        $refus = $this->a->get($this->offre . '/facturer/apercu?genre=acompte&pourcent=chf&montant=9999');
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('reste à facturer', (string) $refus->getContent());
        self::assertSame(0, BaseDeTest::compter('facture'));
    }

    /**
     * Audit du 10.12 : un brouillon de la finale n'est pas une facture créée. La liste le range sous « Brouillons » (il
     * figurait sous « À encaisser 1 » à côté de la tuile « 0 facture ») ; « Facturer » le dit et y mène (l'écran disait
     * « Cette offre est facturée en entier »).
     */
    public function testUnBrouillonSeDitBrouillonDansLaListeEtSurFacturer(): void
    {
        [$code, $vers] = $this->facturer(['genre' => 'finale', 'numero' => '2026-001', 'suite' => 'corriger']);
        self::assertSame(303, $code, $vers);
        $id = BaseDeTest::ligne('SELECT id FROM facture')['id'];

        $liste = $this->page('/factures');
        self::assertMatchesRegularExpression('#<tr class="groupe"><td colspan="3">Brouillons<span>1</span>#', $liste);
        self::assertStringNotContainsString('<td colspan="3">À encaisser<span>', $liste);
        // Filtrée sur « À encaisser », la liste ne montre pas le brouillon : la tuile ne le compte pas.
        self::assertStringNotContainsString('<td colspan="3">Brouillons<span>', $this->page('/factures?filtre=encaisser'));

        $facturer = $this->page($this->offre . '/facturer');
        self::assertStringContainsString('Une facture en brouillon attend pour cette offre', $facturer);
        self::assertStringContainsString('<a class="btn primary" href="/factures/' . $id . '" data-sortir>Reprendre le brouillon</a>', $facturer);
        self::assertStringNotContainsString('facturée en entier', $facturer);

        // D-0276 sur le brouillon (Xavier, 15.12) : ses deux « Créer la facture » préviennent aussi qu'il manque l'IBAN.
        self::assertStringContainsString('<form id="creer-facture" method="post" action="/factures/' . $id . '/emettre" data-sans-iban>', $this->page('/factures/' . $id));
        self::assertStringContainsString('<form id="creer-facture-doc" method="post" action="/factures/' . $id . '/emettre" data-sans-iban>', $this->page('/factures/' . $id . '/document'));
        BaseDeTest::pdo()->exec("UPDATE artisan SET iban = 'CH9300762011623852957' WHERE id = {$this->jeu->a}");
        self::assertStringContainsString('<form id="creer-facture" method="post" action="/factures/' . $id . '/emettre">', $this->page('/factures/' . $id));
        self::assertStringContainsString('<form id="creer-facture-doc" method="post" action="/factures/' . $id . '/emettre">', $this->page('/factures/' . $id . '/document'));
    }

    /** E5 : « Corriger des lignes » ouvre un brouillon de la finale, sans numéro ; un acompte n'en a pas besoin. */
    public function testCorrigerDesLignesSeulementPourLaFinale(): void
    {
        [$code] = $this->facturer(['suite' => 'corriger']);
        self::assertSame(422, $code);
        self::assertSame(0, BaseDeTest::compter('facture'));

        $proposes = $this->page($this->offre . '/facturer');
        self::assertMatchesRegularExpression('#name="numero" value="(2026-001)"#', $proposes);
        [$code, $vers] = $this->facturer(['genre' => 'finale', 'numero' => '2026-001', 'suite' => 'corriger']);
        self::assertSame(303, $code, $vers);
        $f = BaseDeTest::ligne('SELECT * FROM facture');
        self::assertSame(['brouillon', null, 'finale'], [$f['statut'], $f['numero'], $f['genre']]);
        self::assertSame("/factures/{$f['id']}", $vers);
        // Un numéro tapé, différent du proposé, reste réservé au brouillon.
        BaseDeTest::pdo()->exec('DELETE FROM facture');
        $this->facturer(['genre' => 'finale', 'numero' => 'F-7', 'suite' => 'corriger']);
        self::assertSame('F-7', BaseDeTest::ligne('SELECT numero FROM facture')['numero']);
    }

    /** Revue du 25 : un double toucher (ou un réseau lent qui renvoie) ne crée qu'une facture. */
    public function testUnDoubleEnvoiNeCreeQuUneFacture(): void
    {
        $page = $this->page($this->offre . '/facturer');
        self::assertSame(1, preg_match('#<input type="hidden" name="jeton" value="([a-f0-9]{32})">#', $page, $m), 'La feuille porte un jeton.');
        $champs = ['genre' => 'acompte', 'pourcent' => '30', 'numero' => '2026-050', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer', 'jeton' => $m[1] ?? ''];
        $premier = $this->a->post($this->offre . '/facturer', $champs);
        $this->page($this->offre . '/facturer'); // le jeton CSRF du navigateur de test ; le jeton de la feuille reste le premier
        $second = $this->a->post($this->offre . '/facturer', ['numero' => '2026-051'] + $champs);
        self::assertSame(1, BaseDeTest::compter('facture'));
        self::assertSame($premier->headers->get('Location'), $second->headers->get('Location'), 'Le second envoi retrouve la facture du premier.');
        self::assertMatchesRegularExpression('#<button class="btn primary grand" type="submit" form="facturer" name="suite" value="creer" data-bouton-creer data-attente="Création…">#', $page);
    }

    /**
     * Revue du 25 : un acompte refait (« Annuler et refaire ») qui attend en brouillon ne serait pas déduit par la
     * finale ; la finale ne s'émet donc pas tant qu'il attend, et un acompte ne s'émet plus après la finale émise.
     */
    public function testUnAcompteEnBrouillonEtLaFinaleNeSeCroisentPas(): void
    {
        [, $vers] = $this->facturer([]);
        $acompte = (int) BaseDeTest::ligne("SELECT id FROM facture WHERE numero = '2026-050'")['id'];
        $this->page("/factures/$acompte/annuler");
        $this->a->post("/factures/$acompte/annuler", ['refaire' => '1']);
        $refait = (int) BaseDeTest::ligne("SELECT id FROM facture WHERE genre = 'acompte' AND statut = 'brouillon'")['id'];
        [$code, $page] = $this->facturer(['genre' => 'finale', 'numero' => '']);
        self::assertSame(422, $code);
        self::assertStringContainsString('attend en brouillon', $page);
        self::assertSame(0, BaseDeTest::compter('facture', "genre = 'finale'"));

        // Finale émise par la base (cas d'avant ce contrôle) : l'acompte refait ne s'émet plus.
        $artisan = $this->jeu->a;
        BaseDeTest::pdo()->exec("INSERT INTO facture (artisan_id, offre_id, numero, genre, statut, date_facture, echeance, titre, client_nom, tva_pour_dix_mille, arrondi_cinq, ht, tva, arrondi, ttc, deja_facture, a_payer, cree_le, emise_le)
            VALUES ($artisan, {$this->jeu->offre['a']}, '2026-099', 'finale', 'emise', '2026-11-07', '2026-12-07', 'Offre a', 'Client a', 810, 1, 23125, 1873, 2, 25000, 0, 25000, NOW(), NOW())");
        $this->page("/factures/$refait");
        $r = $this->a->post("/factures/$refait/emettre", []);
        self::assertSame("/factures/$refait", $r->headers->get('Location'));
        self::assertSame(1, BaseDeTest::compter('facture', "id = $refait AND statut = 'brouillon'"));
        self::assertStringContainsString('finale', $this->page("/factures/$refait"));
    }

    /**
     * Campagne du 10.12, C10 (D-0238) : une avance annulée puis refaite sous un autre libellé. La finale déduit sous le
     * libellé de l'avance réellement émise ; avant, elle gardait celui de l'avance annulée (« 30 % » pour 40 %).
     */
    public function testLaFinaleDeduitSousLeLibelleDeLAvanceRefaite(): void
    {
        $this->facturer([]);
        $acompte = (int) BaseDeTest::ligne("SELECT id FROM facture WHERE numero = '2026-050'")['id'];
        $this->page("/factures/$acompte/annuler");
        $this->a->post("/factures/$acompte/annuler", ['refaire' => '1']);
        $refait = (int) BaseDeTest::ligne("SELECT id FROM facture WHERE genre = 'acompte' AND statut = 'brouillon'")['id'];
        self::assertStringContainsString('30', (string) BaseDeTest::ligne("SELECT libelle FROM facture WHERE id = $refait")['libelle']);
        BaseDeTest::pdo()->exec("UPDATE facture_ligne SET designation = 'Acompte 1 (40 %), selon offre', prix_centimes = 9250 WHERE facture_id = $refait");
        $this->page("/factures/$refait");
        $this->a->post("/factures/$refait/emettre", []);
        self::assertSame(1, BaseDeTest::compter('facture', "id = $refait AND statut = 'emise'"));
        self::assertSame('Acompte 1 (40 %), selon offre', BaseDeTest::ligne("SELECT libelle FROM facture WHERE id = $refait")['libelle']);

        $this->facturer(['genre' => 'finale', 'numero' => '', 'suite' => 'corriger']);
        $finale = (int) BaseDeTest::ligne("SELECT id FROM facture WHERE genre = 'finale'")['id'];
        $page = $this->page("/factures/$finale/document");
        self::assertStringContainsString('Acompte 1 (40 %), selon offre, facture', $page);
        self::assertStringNotContainsString("(30\u{00A0}%)", $page);
    }

    /**
     * Campagne du 10.12 (D-0248) : « Autre » prend une part en pour cent ou en francs ; l'écran dit ce qui est déjà
     * facturé, et une part plus grande que le reste est barrée et ne se choisit pas.
     */
    public function testUneAvanceAutreEtLesPartsQuiDepassent(): void
    {
        $page = $this->page($this->offre . '/facturer');
        self::assertStringContainsString('<span>Autre</span>', $page);
        self::assertStringContainsString('<label for="montant">Votre part</label>', $page);
        self::assertStringContainsString('<select name="montant_unite" aria-label="Unité de la part"><option value="pourcent" selected>%</option><option value="chf">CHF</option></select>', $page);
        self::assertStringNotContainsString('Déjà facturé', $page);
        self::assertStringNotContainsString('class="part trop"', $page);

        // 30 % (le plan), puis « Autre » : 10 %.
        $this->facturer([]);
        [$code] = $this->facturer(['pourcent' => 'chf', 'montant' => '10', 'montant_unite' => 'pourcent', 'numero' => '2026-051']);
        self::assertSame(303, $code);
        $dix = BaseDeTest::ligne("SELECT acompte_pourcent, ttc FROM facture WHERE numero = '2026-051'");
        self::assertSame(10, (int) $dix['acompte_pourcent']);
        $trente = (int) BaseDeTest::ligne("SELECT ttc FROM facture WHERE numero = '2026-050'")['ttc'];
        self::assertEqualsWithDelta($trente / 3, (int) $dix['ttc'], 5, 'Dix pour cent : le tiers de trente, à cinq centimes près.');
        $page = $this->page($this->offre . '/facturer');
        self::assertStringContainsString("Déjà facturé&nbsp;: 40&nbsp;%. Il reste <b>60&nbsp;%</b>.", $page);
        self::assertStringNotContainsString('class="part trop"', $page);

        // 50 % de plus : il reste 10 %, toutes les parts proposées dépassent ; « Autre » est coché d'office.
        $this->facturer(['pourcent' => '50', 'numero' => '2026-052']);
        $page = $this->page($this->offre . '/facturer');
        self::assertStringContainsString("Déjà facturé&nbsp;: 90&nbsp;%. Il reste <b>10&nbsp;%</b>.", $page);
        self::assertSame(substr_count($page, 'name="pourcent" value="') - 1, substr_count($page, '<label class="part trop"><input type="radio" name="pourcent" value="'));
        self::assertMatchesRegularExpression('#<label class="part trop"><input type="radio" name="pourcent" value="\d+" disabled>#', $page);
        self::assertStringContainsString('<input type="radio" name="pourcent" value="chf" checked>', $page);

        // Une part tapée plus grande que le reste : refusée, rien n'est créé.
        [$code, $page] = $this->facturer(['pourcent' => 'chf', 'montant' => '20', 'montant_unite' => 'pourcent', 'numero' => '2026-053']);
        self::assertSame(422, $code);
        self::assertStringContainsString('Plus que le reste à facturer', $page);
        self::assertSame(0, BaseDeTest::compter('facture', "numero = '2026-053'"));
        // En francs, comme avant.
        [$code] = $this->facturer(['pourcent' => 'chf', 'montant' => '5', 'montant_unite' => 'chf', 'numero' => '2026-054']);
        self::assertSame(303, $code);
        self::assertSame(500, (int) BaseDeTest::ligne("SELECT ttc FROM facture WHERE numero = '2026-054'")['ttc']);
    }

    /**
     * Campagne du 10.12 (D-0241, D-0237) : sur PC le PDF est seulement téléchargé, le message le dit ; le bandeau garde le
     * retour en arrière ; au téléphone la réponse du client se note aussi sur l'onglet « Offre » ; une offre modifiée
     * depuis l'envoi le dit.
     */
    public function testLOffreEnvoyeeDitSonEtat(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = NULL WHERE id = {$this->jeu->offre['a']}");
        $this->page($this->offre);
        self::assertSame(303, $this->a->post($this->offre . '/envoyee', ['telecharge' => '1'])->getStatusCode());
        $page = $this->page($this->offre);
        self::assertStringContainsString("PDF téléchargé\u{00A0}: à vous de l&#039;envoyer. Offre notée envoyée, rappel dans 7 jours.", $page);
        self::assertMatchesRegularExpression('#action="' . $this->offre . '/annuler/envoi"><input type="hidden" name="_csrf" value="[^"]+"><button class="lien" type="submit">Pas encore partie&nbsp;\?</button></form></div>#', $page);
        self::assertMatchesRegularExpression('#<div class="reponse-offre mobile-seul"><div class="suivi-reponse">\s*<p>Votre client a répondu&nbsp;\?</p>\s*<form method="post" action="' . $this->offre . '/reponse">#', $page);
        self::assertStringContainsString('<a class="btn refuser" href="' . $this->offre . '/refus" data-en-feuille>', $page);

        BaseDeTest::pdo()->exec("UPDATE ligne SET prix_centimes = prix_centimes + 100 WHERE offre_id = {$this->jeu->offre['a']}");
        $page = $this->page($this->offre);
        self::assertMatchesRegularExpression('#<p class="avis-envoyee">Modifiée depuis l\'envoi du \d{2}\.\d{2}\.\d{4}&nbsp;: votre client a l\'ancienne version\.</p>#', $page);
        self::assertStringNotContainsString('Pas encore partie', $page);

        // Sans la marque du téléchargement (le partage du téléphone), le message d'avant.
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = NULL, envoyee_empreinte = NULL WHERE id = {$this->jeu->offre['a']}");
        $this->page($this->offre);
        $this->a->post($this->offre . '/envoyee', []);
        self::assertStringContainsString('Envoi noté. Sans réponse, Dicta vous la rappelle dans 7 jours.', $this->page($this->offre));
    }

    /** Campagne du 10.12 (D-0238) : l'écran « Facturer » prévient quand le client n'a pas encore accepté l'offre. */
    public function testFacturerUneOffrePasEncoreAccepteeLeDit(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = NULL WHERE id = {$this->jeu->offre['a']}");
        self::assertStringContainsString('<p class="alerte warn">Ce client n\'a pas encore accepté cette offre. La facturer la note acceptée.</p>', $this->page($this->offre . '/facturer'));
        BaseDeTest::pdo()->exec("UPDATE offre SET acceptee_le = '2026-11-06 10:00:00' WHERE id = {$this->jeu->offre['a']}");
        self::assertStringNotContainsString('pas encore accepté', $this->page($this->offre . '/facturer'));
    }

    /** E1 : si l'émission est empêchée (ligne sans prix), rien ne reste en base ; la feuille dit pourquoi. */
    public function testUneEmissionEmpecheeNeLaissePasDeBrouillon(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET prix_centimes = 0 WHERE offre_id = {$this->jeu->offre['a']}");
        [$code, $page] = $this->facturer(['genre' => 'finale']);
        self::assertSame(422, $code);
        self::assertStringContainsString('ligne sans prix', $page);
        self::assertSame(0, BaseDeTest::compter('facture'));
    }
}
