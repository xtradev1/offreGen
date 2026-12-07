<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Compte\FactureAbonnementTest;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OffreGen\Tests\Outils\TextePdf;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le parcours d'achat d'un compte gratuit (docs/plans/2026-12-06_parcours-achat/SPEC.md, sections A et B) : la fenêtre
 * d'abonnement, la demande et ses deux courriels, l'écran de la facture, son PDF, l'annulation, la vente fermée sans
 * VENTE_IBAN.
 */
final class AbonnementTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-06 10:00:00', 'UTC');
        // A devient un compte gratuit (CompteGratuit::est) au bout de ses 5 offres : une dictée par le jeu, quatre ici.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 4; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-01 09:00:00', new \DateTimeZone('UTC')));
        }
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** @param array<string, string> $vente les réglages VENTE_* ; [] : vente fermée */
    private function connecte(array $vente = FactureAbonnementTest::VENTE, string $courriel = 'a@exemple.ch'): Navigateur
    {
        $env = $this->dossiers->env() + $vente + ['VENTE_IBAN' => '', 'VENTE_CREANCIER' => '', 'VENTE_RUE' => '', 'VENTE_NPA' => '', 'VENTE_LOCALITE' => '',
            'COURRIELS_REPONSE_A' => 'contact@exemple.ch', 'APP_URL' => 'https://dicta.exemple.ch'];
        $n = new Navigateur(Monde::conteneur($this->horloge, $env));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function demander(Navigateur $n, string $rythme = 'mois'): string
    {
        // Un abonnement qui court : la fenêtre ramène à la facture, dont la page porte aussi un jeton.
        if ($n->get('/abonnement/nouveau?rythme=' . $rythme)->isRedirect()) {
            $n->get('/abonnement');
        }
        $r = $n->post('/abonnement', ['rythme' => $rythme]);
        self::assertSame(303, $r->getStatusCode());
        return (string) $r->headers->get('Location');
    }

    /** @return array<string, mixed> */
    private function abonnementDe(int $artisan): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = $artisan ORDER BY id DESC LIMIT 1");
    }

    /** @return array<string, string> les courriels partis, par destinataire : texte en clair, sujet décodé en tête */
    private function courriels(): array
    {
        $tous = [];
        foreach ($this->dossiers->courriels() as $f) {
            $brut = (string) file_get_contents($f);
            preg_match('/^To: (.+)\r$/m', $brut, $a);
            preg_match('/^Subject: =\?UTF-8\?B\?(.+)\?=\r$/m', $brut, $s);
            $tous[$a[1] ?? '?'] = base64_decode($s[1] ?? '') . "\n" . str_replace("\u{00A0}", ' ', $brut);
        }
        return $tous;
    }

    public function testLaFenetreProposeLeMoisPuisLAnnee(): void
    {
        $n = $this->connecte();
        $page = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        // Les cartes de la maquette (lot 5) : le prix, puis sa ligne d'explication.
        foreach (['Dicta Solo', '20 offres par mois, 1 utilisateur.', '<span>CHF 44 par mois</span><small>au lieu de CHF 55, sans engagement</small>',
                     '<span>CHF 39 par mois</span><small>CHF 468 facturés annuellement</small>',
                     "S'abonner · CHF 44", "Vous recevez une QR-facture, à payer dans les 5 jours. Le paiement par carte et par TWINT arrive très prochainement.",
                     '30 jours satisfait ou remboursé. Au mois, sans engagement.', 'Équipe ou sur mesure', 'action="/abonnement"', 'name="rythme" value="mois"'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertStringContainsString('href="/formules"', $page);
        $an = self::lisible((string) $n->get('/abonnement/nouveau?rythme=an')->getContent());
        self::assertStringContainsString("S'abonner · CHF 468", $an);
        self::assertStringContainsString('name="rythme" value="an"', $an);
        self::assertStringContainsString('name="rythme" value="mois"', self::lisible((string) $n->get('/abonnement/nouveau?rythme=semaine')->getContent()), 'Rythme inconnu : au mois.');
    }

    public function testLaDemandeOuvreLAbonnementEtEnvoieLaFactureEtLAvis(): void
    {
        $n = $this->connecte();
        self::assertFalse($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        self::assertSame('/abonnement', $this->demander($n, 'an'));
        $a = $this->abonnementDe($this->jeu->a);
        self::assertSame(['solo', 'an', 46800, 'DICTA-2026-0001', '2026-12-06', '2027-12-06', '2026-12-11', 'attente', '2026-12-06 10:00:00'],
            [$a['formule'], $a['rythme'], $a['montant_centimes'], $a['numero'], $a['debut'], $a['fin'], $a['echeance'], $a['statut'], $a['demande_le']]);
        self::assertMatchesRegularExpression('/^RF\d{2}DICTA20260001$/', (string) $a['reference']);
        // La dictée, fermée au plafond, rouvre aussitôt (critère de succès 1).
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);

        self::assertSame([], $this->dossiers->courriels(), 'Les courriels partent après la réponse.');
        $n->c->apresReponse()->executer();
        $courriels = $this->courriels();
        $destinataires = array_keys($courriels);
        sort($destinataires);
        self::assertSame(['a@exemple.ch', 'contact@exemple.ch'], $destinataires);
        $facture = $courriels['a@exemple.ch'];
        foreach (["Votre facture Dicta Solo\n", 'Votre abonnement Dicta Solo est ouvert.',
                     "Vous pouvez dicter dès maintenant : 20 offres par mois. La QR-facture de CHF 468 est jointe, à payer d'ici le 11 décembre.",
                     'Si Dicta ne vous convient pas dans les 30 jours, je vous rembourse.', 'https://dicta.exemple.ch/abonnement',
                     'Reply-To: contact@exemple.ch', 'Content-Type: application/pdf; name="Facture-DICTA-2026-0001.pdf"'] as $attendu) {
            self::assertStringContainsString($attendu, $facture, $attendu);
        }
        $avis = $courriels['contact@exemple.ch'];
        self::assertStringContainsString("Entreprise A (a@exemple.ch) a demandé Dicta Solo, à l'année. Facture DICTA-2026-0001, CHF 468, à payer d'ici le 11 décembre.", $avis);
        self::assertStringContainsString('https://dicta.exemple.ch/admin/artisans/' . $this->jeu->a, $avis);
    }

    public function testLEcranDeLaFactureMontreLaQrFactureEtSesGestes(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $id = (int) $this->abonnementDe($this->jeu->a)['id'];
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        foreach (['Votre abonnement est ouvert', 'Vous pouvez dicter dès maintenant : 20 offres par mois.', "Votre QR-facture, à payer d'ici le 11 décembre",
                     'Le paiement par carte et par TWINT arrive très prochainement. En attendant, réglez cette facture depuis votre banque en ligne.',
                     'Télécharger la facture (PDF)', "href=\"/abonnement/$id/facture.pdf\"", 'La facture est aussi partie à votre adresse, a@exemple.ch.',
                     'Dicter une offre', 'Annuler cet abonnement', 'Annuler votre abonnement ?',
                     'La facture est annulée et la dictée se referme. Vos offres restent dans votre compte.', "action=\"/abonnement/$id/annuler\"",
                     "Annuler l'abonnement", 'Le garder', 'Section paiement', 'CH93 0076 2011 6238 5295 7', 'Créancier Exemple', '44.00'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
    }

    public function testLePdfDeLaFactureEstCeluiDuCompte(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $id = (int) $this->abonnementDe($this->jeu->a)['id'];
        $r = $n->get("/abonnement/$id/facture.pdf");
        self::assertSame(200, $r->getStatusCode());
        self::assertSame('application/pdf', $r->headers->get('Content-Type'));
        self::assertStringContainsString('Facture-DICTA-2026-0001.pdf', (string) $r->headers->get('Content-Disposition'));
        $texte = str_replace("\u{00A0}", ' ', implode('', TextePdf::pages((string) $r->getContent())));
        self::assertStringContainsString('Dicta Solo, du 6 décembre 2026 au 6 janvier 2027', $texte);
        self::assertStringContainsString('Entreprise A', $texte);
        self::assertSame(404, $n->get('/abonnement/999999/facture.pdf')->getStatusCode());
    }

    /**
     * Annuler sans avoir rien dicté (changer d'avis entre le mois et l'année) ne retire pas la dictée avant paiement :
     * seul un abonnement resté sans paiement après avoir servi, ou arrivé à son terme, la retire.
     */
    public function testAnnulerSansAvoirDicteGardeLaDicteeAvantPaiement(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $premier = (int) $this->abonnementDe($this->jeu->a)['id'];
        $n->get('/abonnement');
        self::assertSame(303, $n->post("/abonnement/$premier/annuler", [])->getStatusCode());
        foreach ($this->dossiers->courriels() as $f) {
            unlink($f);
        }

        $this->demander($n, 'an');
        $n->c->apresReponse()->executer();
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([true, 'actif'], [$droit['ouvert'], $droit['abonnement']['etat'] ?? null]);
        $courriel = $this->courriels()['a@exemple.ch'];
        self::assertStringContainsString('Votre abonnement Dicta Solo est ouvert.', $courriel);
        self::assertStringContainsString('Vous pouvez dicter dès maintenant', $courriel);
    }

    /**
     * Revue du 6 décembre, correction 1 : la dictée avant paiement ne s'accorde qu'une fois. S'abonner, dicter ses 20
     * offres, annuler, redemander : la dictée reste fermée jusqu'au paiement ; l'écran de la facture et le ruban le
     * disent comme pour un retard ; le courriel de la facture ne promet plus la dictée. Payé, il dicte ses 20 offres.
     */
    public function testUnAbonnementRedemandeApresUneAnnulationNOuvreLaDicteeQuAuPaiement(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $n->c->apresReponse()->executer();
        self::assertStringContainsString('Vous pouvez dicter dès maintenant : 20 offres par mois.', $this->courriels()['a@exemple.ch'], 'Le premier abonnement ne change pas.');
        self::assertTrue($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 20; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-06 11:00:00', new \DateTimeZone('UTC')));
        }
        self::assertSame('quota', $n->c->droitDeDicter()->pour($this->jeu->a)['motif']);
        $premier = (int) $this->abonnementDe($this->jeu->a)['id'];
        $this->horloge->modify('2026-12-07 10:00:00');
        $n->get('/abonnement');
        self::assertSame(303, $n->post("/abonnement/$premier/annuler", [])->getStatusCode());
        foreach ($this->dossiers->courriels() as $f) {
            unlink($f);
        }

        $this->demander($n);
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([false, 'retard', 'retard'], [$droit['ouvert'], $droit['motif'], $droit['abonnement']['etat'] ?? null]);
        $refus = "Le paiement de votre facture du 7 décembre n'est pas encore arrivé. La dictée reprend dès sa réception.";
        $facture = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString($refus, $facture);
        self::assertStringNotContainsString('Votre abonnement est ouvert', $facture);
        self::assertStringNotContainsString('data-enregistrer', $facture, 'Pas de « Dicter une offre ».');
        self::assertStringContainsString("Votre QR-facture, à payer d'ici le 12 décembre", $facture);
        self::assertStringContainsString('<span><b>Paiement en attente</b> · dictée fermée</span>', self::lisible((string) $n->get('/')->getContent()));
        $n->get('/import');
        self::assertSame(429, $n->post('/import', [])->getStatusCode());
        $n->c->apresReponse()->executer();
        $courriel = $this->courriels()['a@exemple.ch'];
        self::assertStringContainsString("Vous pourrez dicter une fois votre paiement reçu. La QR-facture de CHF 44 est jointe, à payer d'ici le 12 décembre.", $courriel);
        self::assertStringNotContainsString('dès maintenant', $courriel);
        self::assertStringStartsWith("Votre facture Dicta Solo\n", $courriel);
        self::assertStringNotContainsString('est ouvert', $courriel, 'Un abonnement qui attend son paiement ne se dit pas ouvert.');

        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-08 08:00:00' WHERE id = " . (int) $this->abonnementDe($this->jeu->a)['id']);
        $droit = $n->c->droitDeDicter()->pour($this->jeu->a);
        self::assertSame([true, 20], [$droit['ouvert'], $droit['restantes']]);
        self::assertStringContainsString('data-enregistrer', (string) $n->get('/abonnement')->getContent());
    }

    /** Revue du 6 décembre, correction 2 : trois demandes d'abonnement par 24 heures et par compte, puis 429. */
    public function testLesDemandesDAbonnementSontLimiteesATroisParJour(): void
    {
        $n = $this->connecte();
        for ($i = 1; $i <= 3; $i++) {
            $this->demander($n);
            $id = (int) $this->abonnementDe($this->jeu->a)['id'];
            $n->get('/abonnement');
            self::assertSame(303, $n->post("/abonnement/$id/annuler", [])->getStatusCode());
        }
        $n->get('/abonnement/nouveau');
        $r = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame(429, $r->getStatusCode());
        self::assertStringContainsString("Trois demandes d'abonnement en un jour : réessayez demain.", self::lisible((string) $r->getContent()));
        self::assertSame(3, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
        // Une nouvelle session ne remet pas le compte à zéro : la limite vient des demandes du compte.
        $autre = $this->connecte();
        $autre->get('/abonnement/nouveau');
        self::assertSame(429, $autre->post('/abonnement', ['rythme' => 'mois'])->getStatusCode());
        // 24 heures après la première demande, une demande passe.
        $this->horloge->modify('2026-12-07 10:00:00');
        self::assertSame('/abonnement', $this->demander($n));
        self::assertSame(4, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
    }

    /** Revue du 6 décembre, correction 2 : 30 PDF de facture par heure, puis 429. */
    public function testLesPdfDeLaFactureSontLimitesATrenteParHeure(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $id = (int) $this->abonnementDe($this->jeu->a)['id'];
        for ($i = 1; $i <= 30; $i++) {
            self::assertSame(200, $n->get("/abonnement/$id/facture.pdf")->getStatusCode(), "PDF n° $i");
        }
        $r = $n->get("/abonnement/$id/facture.pdf");
        self::assertSame(429, $r->getStatusCode());
        self::assertStringContainsString('Trop de téléchargements de la facture : réessayez dans une heure.', self::lisible((string) $r->getContent()));
        $this->horloge->modify('2026-12-06 11:00:01');
        self::assertSame(200, $n->get("/abonnement/$id/facture.pdf")->getStatusCode());
    }

    /** Revue du 6 décembre, correction 8 : une date d'une autre année se dit avec son année. */
    public function testUneDateDUneAutreAnneeDitSonAnnee(): void
    {
        $n = $this->connecte();
        $this->demander($n, 'an');
        foreach (['/abonnement', '/reglages'] as $ecran) {
            self::assertStringContainsString("Dicta Solo, à l'année, jusqu'au 6 décembre 2027", self::lisible((string) $n->get($ecran)->getContent()), $ecran);
        }
    }

    /** Revue du 6 décembre, correction 9 : un compte à une seule offre gratuite lit le singulier. */
    public function testUneSeuleOffreGratuiteSeDitAuSingulier(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1 WHERE id = {$this->jeu->a}");
        $n = $this->connecte();
        foreach (['/abonnement', '/reglages'] as $ecran) {
            $page = self::lisible((string) $n->get($ecran)->getContent());
            self::assertStringContainsString('Vous avez utilisé votre offre gratuite.', $page, $ecran);
            self::assertStringNotContainsString('vos 1 offres', $page, $ecran);
        }
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->a}");
        foreach (['/abonnement', '/reglages'] as $ecran) {
            self::assertStringContainsString('Vous avez utilisé vos 5 offres gratuites.', self::lisible((string) $n->get($ecran)->getContent()), $ecran);
        }
    }

    /**
     * Revue du 6 décembre, correction 7 : les prix et le quota se lisent dans Compte\Abonnement ; ni la fenêtre
     * d'abonnement, ni l'écran de la facture, ni la page des formules ne les écrivent.
     */
    public function testLesPrixEtLeQuotaNeSontEcritsQuDansAbonnement(): void
    {
        $racine = dirname(__DIR__, 2);
        foreach (['templates/abonnement_nouveau.html.twig', 'templates/abonnement.html.twig', 'src/Http/Controleur/FormulesControleur.php',
                     'src/Http/Controleur/OffreControleur.php'] as $fichier) {
            $source = (string) file_get_contents("$racine/$fichier");
            // Sans les commentaires (Twig, PHP) : ils citent la SPEC.
            $code = (string) preg_replace(['/\{#.*?#\}/s', '#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $source);
            self::assertDoesNotMatchRegularExpression('/(CHF(&nbsp;|\s)*\d|\b(44|55|39|468|88|110|79|948)\b|\b20 offres)/u', $code, $fichier);
        }
        // Les écrans rendent toujours les montants de la formule.
        $n = $this->connecte();
        $an = self::lisible((string) $n->get('/abonnement/nouveau?rythme=an')->getContent());
        foreach (['20 offres par mois, 1 utilisateur.', '<span>CHF 44 par mois</span><small>au lieu de CHF 55, sans engagement</small>',
                     '<span>CHF 39 par mois</span><small>CHF 468 facturés annuellement</small>', "S'abonner · CHF 468"] as $attendu) {
            self::assertStringContainsString($attendu, $an, $attendu);
        }
        $formules = self::lisible((string) $n->get('/formules?rythme=an')->getContent());
        foreach (['<s>55</s> <b>39</b> <span>francs par mois</span>', '468 francs facturés annuellement.', 'Économisez 192 francs par an', '<s>110</s> <b>79</b> <span>francs par mois</span>',
                     '948 francs facturés annuellement.', 'Économisez 372 francs par an', 'Prix de lancement · -20 %*'] as $attendu) {
            self::assertStringContainsString($attendu, $formules, $attendu);
        }
        $mois = self::lisible((string) $n->get('/formules')->getContent());
        foreach (['<s>55</s> <b>44</b> <span>francs par mois</span>', 'Économisez 132 francs par an', '<s>110</s> <b>88</b> <span>francs par mois</span>', 'Économisez 264 francs par an', 'Au mois, sans engagement.'] as $attendu) {
            self::assertStringContainsString($attendu, $mois, $attendu);
        }
    }

    public function testUneSecondeDemandeRameneALaFacture(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        self::assertSame('/abonnement', $this->demander($n, 'an'));
        self::assertSame(1, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
        self::assertSame(303, $n->get('/abonnement/nouveau')->getStatusCode(), 'La fenêtre ramène à la facture.');
        // En retard de paiement, aussi : la facture reste à payer.
        $this->horloge->modify('2026-12-20 10:00:00');
        self::assertSame('/abonnement', $n->get('/abonnement/nouveau')->headers->get('Location'));
    }

    public function testLesNumerosSeSuiventDUnCompteALAutre(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->b}");
        $this->demander($this->connecte());
        $this->demander($this->connecte(courriel: 'b@exemple.ch'));
        self::assertSame('DICTA-2026-0002', $this->abonnementDe($this->jeu->b)['numero']);
    }

    public function testLArtisanAnnuleUneFactureNonPayee(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        $id = (int) $this->abonnementDe($this->jeu->a)['id'];
        $n->get('/abonnement');
        $r = $n->post("/abonnement/$id/annuler", []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('/abonnement', $r->headers->get('Location'));
        $a = $this->abonnementDe($this->jeu->a);
        self::assertSame(['annule', '2026-12-06 10:00:00'], [$a['statut'], $a['annule_le']]);
        self::assertFalse($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert'], 'La dictée se referme.');
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Vous avez utilisé vos 5 offres gratuites.', $page);
        self::assertStringContainsString('href="/abonnement/nouveau"', $page);
        // Une seconde fois : rien à annuler.
        self::assertSame(409, $n->post("/abonnement/$id/annuler", [])->getStatusCode());
        // Une facture payée ne s'annule pas depuis l'application.
        $this->demander($n);
        $paye = (int) $this->abonnementDe($this->jeu->a)['id'];
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 08:00:00' WHERE id = $paye");
        $n->get('/abonnement');
        self::assertSame(409, $n->post("/abonnement/$paye/annuler", [])->getStatusCode());
        self::assertSame('paye', $this->abonnementDe($this->jeu->a)['statut']);
    }

    public function testPayeLEcranLeDitEtUnNouvelAbonnementNeRappellePlusLaGarantie(): void
    {
        $n = $this->connecte();
        $this->demander($n);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 08:00:00' WHERE artisan_id = {$this->jeu->a}");
        $page = self::lisible((string) $n->get('/abonnement')->getContent());
        self::assertStringContainsString('Vous êtes abonné à Dicta Solo. 20 offres par mois.', $page);
        self::assertStringNotContainsString('Annuler cet abonnement', $page);
        self::assertStringNotContainsString('Section paiement', $page);
        // Au terme, un nouvel abonnement : sa facture ne rappelle plus la garantie, déjà donnée au premier paiement.
        $this->horloge->modify('2027-01-07 10:00:00');
        $n->c->apresReponse()->executer();
        foreach ($this->dossiers->courriels() as $f) {
            unlink($f);
        }
        $this->demander($n);
        $n->c->apresReponse()->executer();
        self::assertStringNotContainsString('je vous rembourse', $this->courriels()['a@exemple.ch']);
        self::assertSame('DICTA-2027-0001', $this->abonnementDe($this->jeu->a)['numero'], 'La suite repart à chaque année.');
    }

    /** SPEC B1 : sans VENTE_IBAN, aucun abonnement ne se crée ; la production reste fermée. */
    public function testSansIbanLaVenteResteFermee(): void
    {
        $n = $this->connecte([]);
        $page = self::lisible((string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringContainsString("Le paiement en ligne arrive très prochainement. D'ici là, réservez un appel pour vous abonner.", $page);
        self::assertStringContainsString('href="/demander-un-appel"', $page);
        self::assertStringContainsString('Réserver un appel', $page);
        self::assertStringNotContainsString('action="/abonnement"', $page);
        $r = $n->post('/abonnement', ['rythme' => 'mois']);
        self::assertSame('/abonnement/nouveau', $r->headers->get('Location'));
        self::assertSame(0, BaseDeTest::compter('abonnement'));
        $n->c->apresReponse()->executer();
        self::assertSame([], $this->dossiers->courriels());
    }

    /** Ce qui ne doit pas bouger : un compte sans plafond, une démo, l'équipe n'ont pas d'abonnement à prendre. */
    public function testUnCompteQuiNEstPasGratuitVaAuxFormules(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = NULL WHERE id = {$this->jeu->a}");
        $n = $this->connecte();
        self::assertSame('/formules', $n->get('/abonnement/nouveau')->headers->get('Location'));
        $n->get('/abonnement');
        self::assertSame('/formules', $n->post('/abonnement', ['rythme' => 'mois'])->headers->get('Location'));
        self::assertSame(0, BaseDeTest::compter('abonnement'));
    }

    public function testUnRythmeInconnuNeCreeRien(): void
    {
        $n = $this->connecte();
        $n->get('/abonnement/nouveau');
        self::assertSame(422, $n->post('/abonnement', ['rythme' => 'semaine'])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('abonnement'));
    }
}
