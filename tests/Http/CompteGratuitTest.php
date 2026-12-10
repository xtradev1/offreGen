<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\CompteGratuit;
use OffreGen\Compte\ConditionsGenerales;
use OffreGen\Compte\Demos;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le compte gratuit ouvert par un commercial (docs/plans/2026-11-21_onboarding/PLAN.md, lot 13, règles R1 à R10) : le
 * commercial prépare, le client crée son compte sur son téléphone, 5 offres en tout, le ruban, la page des formules,
 * le suivi du commercial. La démo d'entraînement d'un membre garde son parcours.
 */
final class CompteGratuitTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;

    protected function setUp(): void
    {
        // A est Nina, commerciale, qui a déjà vu sa bienvenue ; B, un artisan sans rôle.
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Nina Rey', guide_equipe_le = '2026-11-01 08:00:00' WHERE id = {$this->jeu->a}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** @param array<string, string> $env */
    private function navigateur(?string $courriel = 'a@exemple.ch', string $ip = '127.0.0.1', array $env = [], ?MockClock $horloge = null): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test'] + $env), $ip);
        if ($courriel !== null) {
            self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        }
        return $n;
    }

    /** Une page lisible : insécables en espaces, entités de Twig rendues. */
    private static function lisible(string $page): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($page, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Nina prépare un compte gratuit de peintre ; le chemin du lien qu'elle envoie par message. Le lien du code QR n'est
     * écrit nulle part en clair sur la page (G-2) : seul le dessin du code le porte.
     *
     * @return array{int, string} le compte préparé et le chemin de son lien
     */
    private function preparer(Navigateur $nina, string $courriel = ''): array
    {
        $nina->get('/admin/demos/nouvelle');
        self::assertSame(303, $nina->post('/admin/demos', ['metier' => 'peintre', 'metier_saisi' => '', 'entreprise' => '', 'courriel' => $courriel])->getStatusCode());
        $id = (int) BaseDeTest::ligne('SELECT id FROM artisan WHERE demo = 1 ORDER BY id DESC LIMIT 1')['id'];
        $nina->get("/admin/artisans/$id");
        self::assertSame(1, preg_match('#https://exemple\.test(/d/[A-Za-z0-9_-]{43})#', (string) $nina->post("/admin/artisans/$id/message", [])->getContent(), $m));
        return [$id, $m[1] ?? ''];
    }

    /**
     * Le client crée son compte gratuit avec ce courriel, sur son téléphone.
     *
     * @return array{Navigateur, int} son navigateur, connecté, et son compte
     */
    private function creer(string $courriel = 'info@peinture-morand.ch'): array
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $client = $this->navigateur(null, '198.51.100.20');
        $client->get($lien);
        self::assertSame(303, $client->post($lien, ['courriel' => $courriel])->getStatusCode());
        return [$client, $id];
    }

    private function dicter(int $artisan, int $nombre): void
    {
        $deja = (int) BaseDeTest::ligne("SELECT COUNT(*) AS n FROM enregistrement WHERE artisan_id = $artisan")['n'];
        for ($i = $deja; $i < $deja + $nombre; $i++) {
            $uuid = sprintf('77777777-7777-4777-8777-%06d%06d', $artisan, $i);
            BaseDeTest::pdo()->exec("INSERT INTO enregistrement (artisan_id, uuid, nom_origine, type_mime, taille, fichier, statut, recu_le)
                VALUES ($artisan, '$uuid', 'x.webm', 'audio/webm', 10, NULL, 'pret', '2026-11-07 09:00:00')");
        }
    }

    /** @return array<string, mixed> */
    private function compte(int $id): array
    {
        return BaseDeTest::ligne("SELECT courriel, demo, demo_fin, offres_max, essai_fin, cree_par, apporte_par, acces_en_attente, compte_gratuit_le, entrainement,
            premiere_offre_courriel_le, fin_gratuite_vue_le, tva_pour_dix_mille FROM artisan WHERE id = $id");
    }

    /** Une offre dictée et prête, sans TVA : une ligne de CHF 2’160.00. @return int son identifiant */
    private function offre(int $artisan, string $titre = 'Chambre et couloir à repeindre'): int
    {
        $pdo = BaseDeTest::pdo();
        $pdo->exec("UPDATE artisan SET tva_pour_dix_mille = 0, arrondi_cinq_centimes = 0 WHERE id = $artisan");
        $pdo->prepare('INSERT INTO offre (artisan_id, numero, titre, cree_le) VALUES (?, ?, ?, ?)')
            ->execute([$artisan, BaseDeTest::compter('offre', "artisan_id = $artisan") + 1, $titre, '2026-11-07 10:05:00']);
        $offre = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier)
            VALUES ($artisan, $offre, 1, 'Peinture des murs', 1000, 'forfait', 216000, 0)");
        return $offre;
    }

    /** La passe de chaque minute (bin/traiter-file), à cette heure. @return int les courriels de première offre envoyés */
    private function passe(string $quand): int
    {
        return Monde::conteneur(new MockClock($quand, 'UTC'), $this->dossiers->env() + ['APP_URL' => 'https://exemple.test'])->bienvenueGratuite()->envoyer();
    }

    /** @return list<string> les courriels écrits à cette adresse, dans l'ordre */
    private function courrielsA(string $adresse): array
    {
        return array_values(array_filter(
            array_map(static fn (string $f): string => (string) file_get_contents($f), $this->dossiers->courriels()),
            static fn (string $c): bool => str_contains($c, "To: $adresse\r\n"),
        ));
    }

    /**
     * L'objet décodé et la version texte d'un courriel écrit, insécables en espaces.
     *
     * @return array{string, string}
     */
    private static function lu(string $ecrit): array
    {
        // MessagerieFichier écrit l'objet en un seul mot encodé, base64.
        self::assertSame(1, preg_match('#^Subject: =\?UTF-8\?B\?([A-Za-z0-9+/=]+)\?=\r$#m', $ecrit, $m));
        $objet = base64_decode($m[1] ?? '', true);
        return [str_replace("\u{00A0}", ' ', (string) $objet), str_replace("\u{00A0}", ' ', (string) strstr($ecrit, '<!doctype', true))];
    }

    // R11 (lot 13 b) : les offres d'exemple partent à la création ; le catalogue et ses prix d'exemple restent.

    public function testLesOffresDExemplePartentALaCreationEtLesPrixRestent(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        self::assertGreaterThan(0, BaseDeTest::compter('offre', "artisan_id = $id AND exemple = 1"), 'la démo préparée montre des exemples');
        $prix = BaseDeTest::compter('produit', "artisan_id = $id AND prix_exemple_centimes IS NOT NULL");
        self::assertGreaterThan(0, $prix);
        $client = $this->navigateur(null, '198.51.100.20');
        $client->get($lien);
        self::assertSame(303, $client->post($lien, ['courriel' => 'info@peinture-morand.ch'])->getStatusCode());
        foreach (['offre', 'client', 'facture'] as $table) {
            self::assertSame(0, BaseDeTest::compter($table, "artisan_id = $id"), $table);
        }
        self::assertSame($prix, BaseDeTest::compter('produit', "artisan_id = $id AND prix_exemple_centimes IS NOT NULL"), "les prix d'exemple chiffrent la première offre");
    }

    // Lot 13 b (Xavier, 2026-11-30) : une dictée en échec est rendue ; 10 offres au plus, celles offertes comprises.

    public function testUneDicteeEnEchecNeComptePas(): void
    {
        [, $id] = $this->creer();
        $this->dicter($id, 2);
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'echec' WHERE artisan_id = $id ORDER BY id LIMIT 1");
        self::assertSame(CompteGratuit::OFFRES - 1, Monde::conteneur()->plafondEssai($id)?->restantes, "toute offre qui n'est pas allée jusqu'au bout, on la rend");
    }

    public function testLesOffresOffertesSAjoutentJusquaDix(): void
    {
        foreach ([3 => 8, 8 => CompteGratuit::OFFRES_MAX] as $offertes => $attendu) {
            [$id, $lien] = $this->preparer($this->navigateur());
            BaseDeTest::pdo()->exec("UPDATE artisan SET offres_offertes = $offertes, offres_max = offres_max + $offertes WHERE id = $id");
            $client = $this->navigateur(null, '198.51.100.20');
            $client->get($lien);
            self::assertSame(303, $client->post($lien, ['courriel' => "client$offertes@peinture-morand.ch"])->getStatusCode());
            self::assertSame($attendu, $this->compte($id)['offres_max'], "$offertes offertes");
        }
        // Après la création, le commercial offre encore, jusqu'à 10 en tout.
        $nina = $this->navigateur();
        $nina->get('/admin/plus');
        self::assertSame(422, $nina->post("/admin/artisans/$id/offres", ['ajout' => '2'])->getStatusCode(), 'déjà 10');
        [, $autre] = $this->creer('autre@peinture-morand.ch');
        $nina->get('/admin/plus');
        self::assertSame(303, $nina->post("/admin/artisans/$autre/offres", ['ajout' => '5'])->getStatusCode());
        self::assertSame(CompteGratuit::OFFRES_MAX, $this->compte($autre)['offres_max']);
        $nina->get('/admin/plus');
        self::assertSame(422, $nina->post("/admin/artisans/$autre/offres", ['ajout' => '2'])->getStatusCode());
    }

    public function testUneSeuleOffreGratuiteSeDitAuSingulier(): void
    {
        // Un compte gratuit de l'administration, à une offre.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1 WHERE id = {$this->jeu->b}");
        $offre = $this->offre($this->jeu->b);
        $this->dicter($this->jeu->b, 1);
        $b = $this->navigateur('b@exemple.ch');
        $page = self::lisible((string) $b->get("/offres/$offre")->getContent());
        self::assertStringContainsString("Votre offre reste dans votre compte : vous pouvez la corriger et l'envoyer.", $page);
        // Le ruban du parcours d'achat : son singulier (texte non relu, signalé au rapport du lot 5).
        self::assertStringContainsString('<b>Votre offre gratuite est faite</b>', $page);
        $formules = self::lisible((string) $b->get('/formules')->getContent());
        self::assertStringContainsString('Vous avez utilisé votre offre gratuite', $formules);
        self::assertStringContainsString("Elle reste dans votre compte : vous pouvez la corriger et l'envoyer. Pour dicter la suivante, choisissez votre formule.", $formules);
        self::assertStringNotContainsString('vos 1 offres', $page . $formules);
    }

    // R1 : 5 offres en tout, celle du rendez-vous comprise.

    public function testLaPremiereDicteeCompteCommeLesAutres(): void
    {
        [, $id] = $this->creer();
        $plafond = static fn (): ?int => Monde::conteneur()->plafondEssai($id)?->restantes;
        self::assertSame(CompteGratuit::OFFRES, $plafond());
        $this->dicter($id, 1);
        self::assertSame(CompteGratuit::OFFRES - 1, $plafond(), 'la dictée du rendez-vous compte');
        // Une démo aussi : plus aucune dictée offerte.
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, offres_max = " . Demos::OFFRES . ", demo_fin = '2026-11-14 10:00:00' WHERE id = {$this->jeu->b}");
        BaseDeTest::pdo()->exec("DELETE FROM offre WHERE artisan_id = {$this->jeu->b}");
        self::assertSame(Demos::OFFRES - 1, Monde::conteneur()->plafondEssai($this->jeu->b)?->restantes);
    }

    public function testPlusAucunEcranNeParleDUneDicteeOfferte(): void
    {
        [, $id] = $this->creer();
        $this->dicter($id, 1);
        $nina = $this->navigateur();
        $pages = self::lisible((string) $nina->get('/admin/suivi')->getContent() . $nina->get("/admin/artisans/$id")->getContent()
            . $nina->get('/admin/artisans')->getContent() . $nina->get('/admin/questions')->getContent() . $nina->get('/admin/bienvenue?ecran=2')->getContent());
        foreach (['première offre faite', 'Offres comptées', 'est offerte', 'La dictée du rendez-vous compte-t-elle'] as $disparu) {
            self::assertStringNotContainsString($disparu, $pages, $disparu);
        }
        self::assertFalse(defined(Demos::class . '::OFFERTES'));
    }

    // R2 et R3 : le commercial prépare, le code QR.

    public function testLeCommercialPrepareLeCompte(): void
    {
        $nina = $this->navigateur();
        $formulaire = self::lisible((string) $nina->get('/admin/demos/nouvelle')->getContent());
        foreach (['Nouveau compte gratuit', 'Courriel du client', 'Laissé vide : votre client le tape en créant son compte.', 'Préparer le compte', 'Entreprise'] as $texte) {
            self::assertStringContainsString($texte, $formulaire, $texte);
        }
        foreach (['Nouvelle démo', 'Créer la démo', 'Courriel du prospect'] as $ancien) {
            self::assertStringNotContainsString($ancien, $formulaire, $ancien);
        }

        [$id] = $this->preparer($nina);
        // Techniquement une démo tant que le client ne l'a pas ouverte : adresse fabriquée, sept jours, 5 offres.
        $prepare = $this->compte($id);
        self::assertMatchesRegularExpression('/^demo-[0-9a-f]{16}@demo\.invalid$/', (string) $prepare['courriel']);
        self::assertSame([1, CompteGratuit::OFFRES, 0], [$prepare['demo'], $prepare['offres_max'], $prepare['entrainement']]);
        self::assertStringStartsWith('2026-11-14', (string) $prepare['demo_fin']);

        $qr = self::lisible((string) $nina->get("/admin/artisans/$id/qr")->getContent());
        self::assertStringContainsString('Compte gratuit · Peintre', $qr);
        self::assertStringContainsString("Faites scanner ce code avec l'appareil photo du téléphone de votre client. Il est valable 1 heure et sert une seule fois. C'est votre client qui crée son compte, sur son téléphone.", $qr);
        self::assertStringContainsString('Envoyer par message', $qr);
        // G-2 : le commercial ne l'ouvre pas sur son appareil.
        self::assertStringNotContainsString('Ouvrir la démo sur cet appareil', $qr);
        self::assertSame(0, preg_match('#/d/[A-Za-z0-9_-]{43}#', $qr), 'aucun lien en clair à toucher');
    }

    // R4 : le client crée son compte.

    public function testLeClientCreeSonCompteSurSonTelephone(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $client = $this->navigateur(null, '198.51.100.20');
        foreach ([1, 2] as $_) {
            $ecran = $client->get($lien);
            self::assertSame(200, $ecran->getStatusCode());
        }
        $page = self::lisible((string) $ecran->getContent());
        foreach ([
            'Votre compte gratuit vous attend.', "Des lignes et des prix d'exemple pour votre métier, peintre, y sont déjà. Vous avez 5 offres gratuites à dicter, sans carte bancaire.",
            'Votre courriel', "C'est l'adresse de votre compte.", 'Vous créez votre mot de passe juste après.',
            'Nina, qui vous a présenté Dicta, reçoit aussi cette adresse pour vous recontacter.',
            'href="/conditions"', 'href="/protection-des-donnees"', 'Créer mon compte gratuit',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        // Ouvrir la page ne consomme rien (aperçus de lien des messageries).
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT COUNT(*) AS n FROM jeton_acces WHERE artisan_id = $id AND utilise_le IS NULL")['n']);

        // Vide, faux, ou déjà pris : refusé, le lien reste bon, rien ne change.
        $pris = 'Un compte existe déjà avec ce courriel. Connectez-vous, ou indiquez un autre courriel.';
        // Une adresse jetable est refusée là où le client tape la sienne (Xavier, 2026-12-03).
        $jetable = "Dicta n'accepte pas les adresses jetables. Indiquez votre adresse habituelle.";
        foreach (['' => 'Indiquez votre courriel.', 'pas une adresse' => 'Ce courriel ne semble pas valide.', ' B@exemple.ch ' => $pris, 'paul@yopmail.com' => $jetable] as $faux => $message) {
            $refus = $client->post($lien, ['courriel' => (string) $faux]);
            self::assertSame(422, $refus->getStatusCode(), "courriel « $faux »");
            self::assertStringContainsString($message, self::lisible((string) $refus->getContent()));
        }
        self::assertSame(1, $this->compte($id)['demo']);
        self::assertSame(810, $this->compte($id)['tva_pour_dix_mille']);
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT COUNT(*) AS n FROM jeton_acces WHERE artisan_id = $id AND utilise_le IS NULL")['n']);

        $creation = $client->post($lien, ['courriel' => ' Info@Peinture-Morand.ch ']);
        self::assertSame(303, $creation->getStatusCode());
        // Ce site n'envoie pas de courriels : le choix du mot de passe s'ouvre tout de suite.
        self::assertMatchesRegularExpression('#^/mot-de-passe/[A-Za-z0-9_-]{43}$#', (string) $creation->headers->get('Location'));
        $compte = $this->compte($id);
        self::assertSame(['info@peinture-morand.ch', 0, null, CompteGratuit::OFFRES, null, $this->jeu->a, $this->jeu->a, 1, '2026-11-07 10:00:00'], [
            $compte['courriel'], $compte['demo'], $compte['demo_fin'], $compte['offres_max'], $compte['essai_fin'], $compte['cree_par'], $compte['apporte_par'],
            $compte['acces_en_attente'], $compte['compte_gratuit_le'],
        ]);
        $journal = BaseDeTest::ligne('SELECT acteur_id, artisan_id, geste FROM journal_admin ORDER BY id DESC LIMIT 1');
        self::assertSame([$id, $id, 'compte_gratuit_cree'], array_values($journal));
        // Le compte naît sans TVA définie (lot 15, R24) : le taux de la démo ne vaut pas choix du client.
        self::assertNull($compte['tva_pour_dix_mille']);

        // La session est ouverte : le client est sur ses offres.
        self::assertSame(200, $client->get('/')->getStatusCode());
        // Le lien a servi : il ne rouvre rien, pour personne.
        $autre = $this->navigateur(null, '198.51.100.21');
        self::assertSame(410, $autre->get($lien)->getStatusCode());
        $autre->get('/connexion');
        self::assertSame(410, $autre->post($lien, ['courriel' => 'x@exemple.ch'])->getStatusCode());
        // Chez Nina : un compte gratuit, amené par elle.
        $fiche = self::lisible((string) $this->navigateur()->get("/admin/artisans/$id")->getContent());
        self::assertStringContainsString('Compte gratuit · info@peinture-morand.ch', $fiche);
        self::assertStringContainsString('Compte gratuit créé', $fiche);
    }

    // L'écran fait accepter les conditions : le compte en garde la version et le moment (Xavier, 2026-12-04).

    public function testLaCreationGardeLaVersionDesConditionsAcceptees(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $acceptation = static fn (int $compte): array => array_values(BaseDeTest::ligne("SELECT conditions_version, conditions_acceptees_le FROM artisan WHERE id = $compte"));
        // Préparé par Nina, le compte n'a rien accepté : le client n'a pas encore vu l'écran.
        self::assertSame([null, null], $acceptation($id));
        $client = $this->navigateur(null, '198.51.100.20');
        self::assertStringContainsString('vous acceptez les <a href="/conditions">conditions générales</a>', self::lisible((string) $client->get($lien)->getContent()));
        // Un courriel refusé ne vaut pas acceptation.
        self::assertSame(422, $client->post($lien, ['courriel' => 'pas une adresse'])->getStatusCode());
        self::assertSame([null, null], $acceptation($id));
        self::assertSame(303, $client->post($lien, ['courriel' => 'info@peinture-morand.ch'])->getStatusCode());
        self::assertSame([ConditionsGenerales::VERSION, '2026-11-07 10:00:00'], $acceptation($id));
        // Un compte qui n'est pas passé par cet écran n'a rien accepté.
        self::assertSame([null, null], $acceptation($this->jeu->b));
    }

    public function testLeCourrielTapeParLeCommercialSuffitSaufSIlEstDejaPris(): void
    {
        $nina = $this->navigateur();
        [$id, $lien] = $this->preparer($nina, 'info@peinture-morand.ch');
        $client = $this->navigateur(null, '198.51.100.20');
        self::assertStringContainsString('value="info@peinture-morand.ch"', (string) $client->get($lien)->getContent());
        self::assertSame(303, $client->post($lien, ['courriel' => ''])->getStatusCode());
        self::assertSame('info@peinture-morand.ch', $this->compte($id)['courriel']);

        // Le commercial a tapé le courriel d'un compte qui existe : le client en tape un autre.
        [$id2, $lien2] = $this->preparer($nina, 'b@exemple.ch');
        $client2 = $this->navigateur(null, '198.51.100.22');
        $client2->get($lien2);
        self::assertSame(422, $client2->post($lien2, ['courriel' => ''])->getStatusCode());
        self::assertSame(1, $this->compte($id2)['demo']);
        self::assertSame(303, $client2->post($lien2, ['courriel' => 'contact@carrelage-buchs.ch'])->getStatusCode());
        self::assertSame('contact@carrelage-buchs.ch', $this->compte($id2)['courriel']);
    }

    // R5, puis R12 (lot 13 b ; Xavier, 2026-11-30 : « que ça fasse un mail direct. Et une fois que le gars a fait sa première
    // offre, il reçoit un deuxième mail ») : un courriel à la création, un autre à la première offre.

    public function testAvecDesCourrielsLeClientArriveSurSesOffresEtLeCourrielPartToutDeSuite(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $client = $this->navigateur(null, '198.51.100.20', ['MESSAGERIE' => 'smtp', 'MAILER_DSN' => 'null://null', 'COURRIELS_EXPEDITEUR' => 'Dicta <notifications@exemple.ch>']);
        $page = self::lisible((string) $client->get($lien)->getContent());
        self::assertStringContainsString('Vous y recevez un lien pour créer votre mot de passe.', $page);
        self::assertStringNotContainsString('juste après', $page);
        $creation = $client->post($lien, ['courriel' => 'info@peinture-morand.ch']);
        self::assertSame('/', $creation->headers->get('Location'));
        self::assertSame(1, $client->c->apresReponse()->nombre(), 'le courriel de la création, sans attendre');
        $client->c->apresReponse()->executer();
        // Le lien de premier accès : 7 jours, une fois.
        $jeton = BaseDeTest::ligne("SELECT motif, TIMESTAMPDIFF(DAY, cree_le, expire_le) AS jours FROM jeton_acces WHERE artisan_id = $id ORDER BY id DESC LIMIT 1");
        self::assertSame(['acces', 7], [$jeton['motif'], (int) $jeton['jours']]);
    }

    public function testLeCourrielDeLaCreation(): void
    {
        [, $id] = $this->creer();
        Monde::conteneur(null, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test'])->bienvenueGratuite()->accueillir($id, 'info@peinture-morand.ch', 5, 'Nina');
        [$ecrit] = $this->courrielsA('info@peinture-morand.ch');
        [$objet, $texte] = self::lu($ecrit);
        self::assertSame('Créez votre mot de passe Dicta', $objet);
        self::assertStringContainsString("Reply-To: info@xtradev.ch\r\n", $ecrit);
        foreach ([
            "Bonjour,\r\n\r\nVotre compte gratuit est ouvert.\r\n\r\nIl reste une étape pour le garder : créer votre mot de passe. Le bouton ouvre la page où vous le créez.\r\nhttps://exemple.test/mot-de-passe/",
            'Lien valable 7 jours, une seule fois.',
            'Vous avez 5 offres gratuites, sans carte bancaire. Pour la première, touchez le micro et décrivez les travaux comme à un collègue.',
            "Une question ? Répondez à ce courriel : c'est moi qui fais Dicta, à Delémont.",
            "Ce compte a été ouvert à cette adresse lors d'un rendez-vous avec Nina. Ce n'était pas vous ? Ne faites rien : sans mot de passe créé, le compte est supprimé après 30 jours. Lien expiré ? Sur la page de connexion, touchez « Mot de passe oublié » : vous recevez un nouveau lien pour créer le vôtre.",
            "Xavier Freléchoz, XtraDev, Delémont\r\nDicta",
        ] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        // Pas de numéro de téléphone dans la signature (Xavier, 2026-11-30 : « pour l'instant, je veux pas »).
        self::assertStringNotContainsString('+41', $ecrit);
        self::assertStringNotContainsString('ses offres', $texte);
    }

    public function testLaPremiereOffreSansMotDePasseLeRedemande(): void
    {
        [, $id] = $this->creer();
        self::assertSame(0, $this->passe('2026-11-07 10:30:00'), 'pas encore d\'offre');
        $this->dicter($id, 1);
        $this->offre($id);
        self::assertSame(1, $this->passe('2026-11-07 10:06:00'));
        self::assertSame(0, $this->passe('2026-11-07 10:07:00'), 'une seule fois');
        self::assertSame('2026-11-07 10:06:00', $this->compte($id)['premiere_offre_courriel_le']);

        [$ecrit] = $this->courrielsA('info@peinture-morand.ch');
        [$objet, $texte] = self::lu($ecrit);
        self::assertSame('Votre offre « Chambre et couloir à repeindre » est prête dans Dicta', $objet);
        foreach ([
            "Bonjour,\r\n\r\nVotre première offre est prête : Chambre et couloir à repeindre, CHF 2’160.00.\r\n\r\nIl reste une étape pour garder votre compte : créer votre mot de passe. Le bouton ouvre la page où vous le créez ; votre offre s'affiche ensuite.\r\nhttps://exemple.test/mot-de-passe/",
            'Lien valable 7 jours, une seule fois.',
            'Il vous reste 4 offres gratuites, sans carte bancaire. Vous pouvez dicter la prochaine sur le chantier, pendant la visite.',
            "Avant d'envoyer une offre, ajoutez le nom et l'adresse de votre entreprise.",
            "Ce n'était pas vous ? Ne faites rien : sans mot de passe créé, le compte et ses offres sont supprimés après 30 jours.",
        ] as $attendu) {
            self::assertStringContainsString($attendu, $texte, $attendu);
        }
        // La recherche dans le registre du commerce n'existe pas encore : rien ne la promet.
        self::assertStringNotContainsString('registre', $texte);
        self::assertStringNotContainsString('&amp;', $ecrit);
    }

    public function testLaPremiereOffreAvecMotDePasseMeneALOffre(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $client = $this->navigateur(null, '198.51.100.20');
        $client->get($lien);
        $motDePasse = (string) $client->post($lien, ['courriel' => 'info@peinture-morand.ch'])->headers->get('Location');
        $client->get($motDePasse);
        self::assertSame(303, $client->post($motDePasse, ['mot_de_passe' => 'un-mot-de-passe-long'])->getStatusCode());
        $this->dicter($id, 1);
        $offre = $this->offre($id);
        self::assertSame(1, $this->passe('2026-11-07 10:06:00'));

        [$ecrit] = $this->courrielsA('info@peinture-morand.ch');
        [$objet, $texte] = self::lu($ecrit);
        self::assertSame('Votre offre « Chambre et couloir à repeindre » est prête dans Dicta', $objet);
        self::assertStringContainsString("Bonjour,\r\n\r\nVotre première offre est prête : Chambre et couloir à repeindre, CHF 2’160.00.\r\n\r\nRelisez-la dans Dicta. Avant de l'envoyer à votre client, ajoutez le nom et l'adresse de votre entreprise.\r\nhttps://exemple.test/offres/$offre", $texte);
        self::assertSame(1, substr_count($texte, 'ajoutez le nom'), 'la phrase de l\'entreprise, une fois');
        self::assertStringContainsString('Il vous reste 4 offres gratuites', $texte);
        self::assertStringContainsString('>Voir mon offre<', $ecrit);
        foreach (['mot de passe', 'Lien valable', "Ce n'était pas vous"] as $absent) {
            self::assertStringNotContainsString($absent, $texte, $absent);
        }
    }

    public function testRienPourUnAutreCompteNiPourUnCompteDejaServi(): void
    {
        // Un compte à l'essai, avec une offre : ce n'est pas un compte gratuit créé par son client.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 10, essai_fin = '2026-12-07 10:00:00' WHERE id = {$this->jeu->b}");
        $this->offre($this->jeu->b);
        // Un compte gratuit créé avant le lot 13 b : la migration le note servi.
        [, $id] = $this->creer();
        $this->offre($id);
        BaseDeTest::pdo()->exec("UPDATE artisan SET premiere_offre_courriel_le = compte_gratuit_le WHERE id = $id");
        self::assertSame(0, $this->passe('2026-11-07 11:00:00'));
        self::assertSame([], $this->dossiers->courriels());
    }

    // R15 (lot 13 b) : l'écran où le client crée son mot de passe.

    public function testLeClientCreeSonMotDePasseEnUnChampEtVaASaPremiereOffre(): void
    {
        [$id, $lien] = $this->preparer($this->navigateur());
        $client = $this->navigateur(null, '198.51.100.20');
        $client->get($lien);
        $motDePasse = (string) $client->post($lien, ['courriel' => 'info@peinture-morand.ch'])->headers->get('Location');
        $page = self::lisible((string) $client->get($motDePasse)->getContent());
        foreach (['<h1>Créez votre mot de passe</h1>', '>Mot de passe</label>', 'Enregistrer et dicter ma première offre'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertStringNotContainsString('name="confirmation"', $page);
        self::assertStringNotContainsString('Nouveau mot de passe', $page);
        // Trop court : refusé, même écran.
        $refus = $client->post($motDePasse, ['mot_de_passe' => 'court']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('<h1>Créez votre mot de passe</h1>', self::lisible((string) $refus->getContent()));

        // Une offre est prête : le bouton l'ouvre.
        $offre = $this->offre($id);
        self::assertStringContainsString('Enregistrer et ouvrir mon offre', self::lisible((string) $client->get($motDePasse)->getContent()));
        $choix = $client->post($motDePasse, ['mot_de_passe' => 'un-mot-de-passe-long']);
        self::assertSame("/offres/$offre", $choix->headers->get('Location'));
        self::assertSame(0, $this->compte($id)['acces_en_attente']);
        self::assertSame(303, $this->navigateur(null, '198.51.100.31')->connecter('info@peinture-morand.ch', 'un-mot-de-passe-long')->getStatusCode());
    }

    public function testUnCompteQuiAvaitSonMotDePasseGardeLaPageHabituelle(): void
    {
        [, $id] = $this->creer();
        BaseDeTest::pdo()->exec("UPDATE artisan SET acces_en_attente = 0 WHERE id = $id");
        $visiteur = $this->navigateur(null, '198.51.100.30');
        $visiteur->get('/mot-de-passe/oubli');
        $visiteur->post('/mot-de-passe/oubli', ['courriel' => 'info@peinture-morand.ch']);
        $visiteur->c->apresReponse()->executer();
        self::assertSame(1, preg_match('#https://exemple\.test(/mot-de-passe/[A-Za-z0-9_-]{43})#', $this->courrielsA('info@peinture-morand.ch')[0] ?? '', $m));
        $page = self::lisible((string) $visiteur->get($m[1] ?? '')->getContent());
        self::assertStringContainsString('Nouveau mot de passe', $page);
        self::assertStringContainsString('name="confirmation"', $page);
    }

    public function testMotDePasseOubliMarchePourUnCompteSansMotDePasse(): void
    {
        [, $id] = $this->creer();
        $visiteur = $this->navigateur(null, '198.51.100.30');
        $visiteur->get('/mot-de-passe/oubli');
        self::assertSame(200, $visiteur->post('/mot-de-passe/oubli', ['courriel' => 'info@peinture-morand.ch'])->getStatusCode());
        $visiteur->c->apresReponse()->executer();
        $courriels = array_values(array_filter(
            array_map(static fn (string $f): string => (string) file_get_contents($f), $this->dossiers->courriels()),
            static fn (string $c): bool => str_contains($c, "To: info@peinture-morand.ch\r\n"),
        ));
        self::assertCount(1, $courriels);
        self::assertSame(1, preg_match('#https://exemple\.test(/mot-de-passe/[A-Za-z0-9_-]{43})#', $courriels[0], $m));
        $lien = $m[1] ?? '';
        $visiteur->get($lien);
        self::assertSame(303, $visiteur->post($lien, ['mot_de_passe' => 'un-mot-de-passe-long', 'confirmation' => 'un-mot-de-passe-long'])->getStatusCode());
        // Un mot de passe est choisi : le compte n'est plus en attente, il ne sera pas supprimé à 30 jours.
        self::assertSame(0, $this->compte($id)['acces_en_attente']);
        self::assertSame(303, $this->navigateur(null, '198.51.100.31')->connecter('info@peinture-morand.ch', 'un-mot-de-passe-long')->getStatusCode());
    }

    // R6 : le ruban.

    public function testLeRubanCompteLesOffresRestantes(): void
    {
        [$client, $id] = $this->creer();
        // Le ruban du parcours d'achat (lot 5) : les offres restantes et « S'abonner » ; le détail est dans ParcoursAchatTest.
        foreach (['/', '/catalogue', '/clients'] as $ecran) {
            $page = self::lisible((string) $client->get($ecran)->getContent());
            self::assertStringContainsString('<b>Plus que 5 offres gratuites</b>', $page, $ecran);
            self::assertStringContainsString('href="/abonnement/nouveau" data-en-feuille>S\'abonner</a>', $page, $ecran);
            self::assertStringNotContainsString('href="/passer-a-l-essai"', $page, $ecran);
        }
        // Un seul compteur : la ligne « Compte d'essai » des offres ne double pas le ruban.
        self::assertStringNotContainsString("Compte d'essai", self::lisible((string) $client->get('/')->getContent()));
        $this->dicter($id, 4);
        self::assertStringContainsString('<b>Dernière offre gratuite</b>', (string) $client->get('/')->getContent());
        $this->dicter($id, 1);
        self::assertStringContainsString('<b>Vos 5 offres gratuites sont faites</b>', (string) $client->get('/')->getContent());
    }

    public function testLeRubanVautPourTouteCompteAPlafondSansMoisGratuitHorsEquipe(): void
    {
        // Un compte ouvert par l'administration, à 3 offres : un compte gratuit.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 3 WHERE id = {$this->jeu->b}");
        $b = $this->navigateur('b@exemple.ch', '198.51.100.40');
        self::assertStringContainsString('<b>Plus que 2 offres gratuites</b>', (string) $b->get('/catalogue')->getContent());
        // Un mois gratuit garde son ruban ; un compte sans plafond n'en a pas.
        BaseDeTest::pdo()->exec("UPDATE artisan SET essai_fin = '2026-12-07 22:59:59' WHERE id = {$this->jeu->b}");
        $page = (string) $b->get('/catalogue')->getContent();
        self::assertStringNotContainsString('ruban-gratuit', $page);
        self::assertStringContainsString('<b>Mois gratuit</b>', $page);
        BaseDeTest::pdo()->exec("UPDATE artisan SET essai_fin = NULL, offres_max = NULL WHERE id = {$this->jeu->b}");
        self::assertStringNotContainsString('ruban-gratuit', (string) $b->get('/catalogue')->getContent());
        // L'espace artisan d'un membre de l'équipe n'est pas un compte gratuit.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 10 WHERE id = {$this->jeu->a}");
        self::assertStringNotContainsString('ruban-gratuit', (string) $this->navigateur()->get('/catalogue')->getContent());
    }

    // R7 : les formules et la fin.

    public function testLaPageDesFormules(): void
    {
        [$client] = $this->creer();
        $reponse = $client->get('/formules');
        self::assertSame(200, $reponse->getStatusCode());
        $page = self::lisible((string) $reponse->getContent());
        foreach ([
            '<h1>Les formules</h1>', '<h2 class="formules-titre">Choisissez votre formule</h2>', 'Moins de temps sur vos offres. Plus de temps pour votre métier.',
            'Prix de lancement*', '<b>Au mois</b><small>Sans engagement</small>', "<b>À l'année</b><small>Facturation annuelle</small>",
            '>Solo</h3>', 'Une personne pour gérer vos offres.', '<b>44</b> <span>francs par mois</span>', 'Au mois, sans engagement.', '20 offres par mois', '1 utilisateur',
            "Moins cher qu'une heure de votre temps.",
            '>Équipe</h3>', 'Gérez vos offres à plusieurs.', '<b>88</b> <span>francs par mois</span>', '100 offres par mois', '3 utilisateurs',
            'Réserver un appel', "Bientôt disponible.", 'Inclus dans toutes les formules',
            'Besoin de plus ?', 'Plus de 100 offres par mois ou davantage de collaborateurs ?', 'Parlons-en',
            '* Prix de lancement réservé aux 50 premiers clients, conservé tant que votre abonnement reste actif.', "Prix en CHF. TVA en sus dès l'assujettissement.",
            'href="/demander-un-appel"', 'Voir mes offres',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        // Ce qui est inclus se dit une fois, sous les cartes (image de Xavier du 2026-12-06 ; avant, sur chaque carte).
        foreach (['Données hébergées en Suisse', "Dictées jusqu'à 30 minutes", 'Offres PDF à votre en-tête', 'Factures avec QR-facture', "Lignes et prix d'exemple pour votre métier", 'Rappels de suivi des offres'] as $point) {
            self::assertSame(1, substr_count($page, "<span>$point</span></li>"), $point);
        }
        self::assertStringNotContainsString('Sur mesure', $page);
        self::assertStringNotContainsString('pour 3 personnes', $page);
        // Le parcours d'achat (lot 5) : « Choisir Solo » ouvre la fenêtre d'abonnement ; Équipe reste sur appel.
        self::assertStringContainsString('Choisir Solo', $page);
        self::assertStringNotContainsString('Choisir Équipe', $page);
        self::assertStringNotContainsString('Vous avez utilisé', $page);
        // Réservée à un compte connecté.
        self::assertSame('/connexion', $this->navigateur(null, '198.51.100.50')->get('/formules')->headers->get('Location'));
    }

    public function testAuPlafondLeMicroMeneAuxFormulesEtCorrigerEtEnvoyerRestentPossibles(): void
    {
        [$client, $id] = $this->creer();
        $this->dicter($id, CompteGratuit::OFFRES);
        $page = self::lisible((string) $client->get('/formules')->getContent());
        self::assertStringContainsString('<h2 class="formules-titre">Vous avez utilisé vos 5 offres gratuites</h2>', $page);
        self::assertStringContainsString("Elles restent dans votre compte : vous pouvez toujours les corriger et les envoyer. Pour continuer à dicter vos offres comme jusqu'ici, choisissez votre formule.", $page);
        self::assertStringContainsString('<h3 id="formule-solo">Solo</h3>', $page);

        // Le micro de la barre, au cadenas, ouvre la fenêtre d'abonnement (parcours d'achat, lot 5) ; l'envoi d'une
        // dictée est refusé avec la phrase du fichier des textes.
        $offres = (string) $client->get('/')->getContent();
        self::assertSame(1, preg_match('#<a class="micro-central verrou" href="/abonnement/nouveau" data-en-feuille#', $offres));
        self::assertStringNotContainsString('<button class="micro-central"', $offres);
        $refus = 'Vous avez utilisé vos 5 offres gratuites. Pour continuer, choisissez votre formule.';
        self::assertStringContainsString('data-epuise="' . $refus . '"', self::lisible($offres));
        $client->get('/import');
        $import = $client->post('/import', []);
        self::assertSame(429, $import->getStatusCode());
        self::assertStringContainsString($refus, self::lisible((string) $import->getContent()));

        // Corriger une ligne et envoyer l'offre restent possibles.
        $offre = $this->offre($id);
        $ligne = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = $offre ORDER BY id LIMIT 1")['id'];
        $client->get("/offres/$offre/lignes/$ligne");
        self::assertSame(303, $client->post("/offres/$offre/lignes/$ligne", ['quantite' => '7'])->getStatusCode());
        self::assertSame(7000, (int) BaseDeTest::ligne("SELECT quantite_milliemes AS q FROM ligne WHERE id = $ligne")['q']);
        // Pas avant que l'entreprise ait son nom (« Démo Peintre » est provisoire), son adresse et sa TVA (lot 15, R25) ; ensuite, oui.
        $client->get("/offres/$offre/apercu");
        self::assertSame(409, $client->post("/offres/$offre/envoyee", [])->getStatusCode());
        BaseDeTest::pdo()->exec("UPDATE artisan SET entreprise = 'Peinture Morand', adresse_npa = '2800', adresse_localite = 'Delémont', tva_pour_dix_mille = 0 WHERE id = $id");
        $client->get("/offres/$offre/apercu");
        self::assertSame(303, $client->post("/offres/$offre/envoyee", [])->getStatusCode());
        self::assertNotNull(BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = $offre")['envoyee_le']);
    }

    /**
     * Au plafond, le guide « touchez le micro » ne se montre plus : son anneau couvrait le micro devenu lien vers les
     * formules, et le toucher ne menait nulle part (parcours au navigateur du 2026-11-29).
     */
    public function testAuPlafondLeGuideDuMicroNeCouvrePasLeLienDesFormules(): void
    {
        [$client, $id] = $this->creer();
        self::assertStringContainsString('data-guide="artisan"', (string) $client->get('/')->getContent(), 'tant qu\'il reste des offres, le guide se montre');
        $this->dicter($id, CompteGratuit::OFFRES);
        self::assertStringNotContainsString('data-guide="artisan"', (string) $client->get('/')->getContent());
    }

    // R13 (lot 13 b) : la fenêtre de la dernière offre gratuite.

    public function testLaFenetreDeLaDerniereOffreSOuvreUneFois(): void
    {
        [$client, $id] = $this->creer();
        $offre = $this->offre($id);
        $this->dicter($id, CompteGratuit::OFFRES - 1);
        self::assertStringNotContainsString("C'était votre dernière offre gratuite", self::lisible((string) $client->get("/offres/$offre")->getContent()), 'il reste une offre');
        self::assertNull($this->compte($id)['fin_gratuite_vue_le']);
        $this->dicter($id, 1);
        $page = self::lisible((string) $client->get("/offres/$offre")->getContent());
        foreach ([
            "C'était votre dernière offre gratuite",
            'Vos 5 offres restent dans votre compte : vous pouvez les corriger et les envoyer. Pour dicter la suivante, choisissez votre formule.',
            'Solo, CHF 44 par mois.', 'Prix de lancement, réservé aux 50 premiers clients.',
            "S'abonner à Solo", '30 jours satisfait ou remboursé.', 'href="/formules"', 'Voir les formules', "href=\"/offres/$offre\"", 'Plus tard',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertSame('2026-11-07 10:00:00', $this->compte($id)['fin_gratuite_vue_le']);
        self::assertStringNotContainsString("C'était votre dernière offre gratuite", self::lisible((string) $client->get("/offres/$offre")->getContent()), 'une seule fois');
    }

    public function testLaFenetreNeSOuvrePasPourUnCompteALEssai(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1, essai_fin = '2026-12-07 10:00:00' WHERE id = {$this->jeu->b}");
        $offre = $this->offre($this->jeu->b);
        $this->dicter($this->jeu->b, 1);
        $page = self::lisible((string) $this->navigateur('b@exemple.ch')->get("/offres/$offre")->getContent());
        self::assertStringContainsString('Chambre et couloir à repeindre', $page);
        self::assertStringNotContainsString("C'était votre dernière offre gratuite", $page);
    }

    // R8 : le suivi du commercial.

    public function testLeCompteGratuitResteDansLeSuiviEtLaListeDuCommercial(): void
    {
        [, $id] = $this->creer();
        $this->dicter($id, 2);
        $nina = $this->navigateur();
        $suivi = self::lisible((string) $nina->get('/admin/suivi')->getContent());
        self::assertStringContainsString('Comptes gratuits', $suivi);
        self::assertStringContainsString('info@peinture-morand.ch', $suivi);
        self::assertStringContainsString('2 offres sur 5, la dernière le 07.11.2026', $suivi);
        $liste = self::lisible((string) $nina->get('/admin/artisans')->getContent());
        self::assertStringContainsString('2 offres sur 5, la dernière le 07.11.2026', $liste);
        self::assertStringContainsString('Compte gratuit', $liste);
        $this->dicter($id, 1);
        self::assertStringContainsString('3 offres sur 5, la dernière le', self::lisible((string) $nina->get('/admin/suivi')->getContent()));

        // Un autre commercial ne le voit pas.
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Léo Buchs', guide_equipe_le = '2026-11-01 08:00:00' WHERE id = {$this->jeu->b}");
        $leo = $this->navigateur('b@exemple.ch', '198.51.100.60');
        self::assertStringNotContainsString('info@peinture-morand.ch', (string) $leo->get('/admin/suivi')->getContent());
        self::assertStringNotContainsString('info@peinture-morand.ch', (string) $leo->get('/admin/artisans')->getContent());
        self::assertSame(404, $leo->get("/admin/artisans/$id")->getStatusCode());
    }

    // R10 : la démo d'entraînement d'un membre garde son parcours.

    public function testLaDemoDEntrainementGardeTousSonParcours(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET guide_equipe_le = NULL WHERE id = {$this->jeu->a}");
        $nina = $this->navigateur();
        $nina->get('/admin/bienvenue?ecran=5');
        self::assertSame(303, $nina->post('/admin/bienvenue/vue', ['suite' => 'guide'])->getStatusCode());
        $formulaire = self::lisible((string) $nina->get('/admin/demos/nouvelle')->getContent());
        // D-0063 : le compte d'entraînement, avec les mots du vrai formulaire.
        self::assertStringContainsString("Compte d'entraînement", $formulaire);
        self::assertStringContainsString('Préparer le compte', $formulaire);
        self::assertStringNotContainsString('démo', $formulaire);
        self::assertSame(303, $nina->post('/admin/demos', ['metier' => 'peintre', 'metier_saisi' => '', 'entreprise' => '', 'courriel' => '', 'entrainement' => '1'])->getStatusCode());
        $id = (int) BaseDeTest::ligne('SELECT id FROM artisan WHERE demo = 1 ORDER BY id DESC LIMIT 1')['id'];
        $adresse = $this->compte($id)['courriel'];
        self::assertSame([1, Demos::OFFRES], [$this->compte($id)['entrainement'], $this->compte($id)['offres_max']]);
        $qr = self::lisible((string) $nina->get("/admin/artisans/$id/qr")->getContent());
        self::assertStringContainsString("Compte d'entraînement · Peintre", $qr);
        self::assertStringContainsString('Ouvrir le compte sur cet appareil', $qr);
        self::assertSame(1, preg_match('#action="(/d/[A-Za-z0-9_-]{43})"#', $qr, $m));
        $entree = $m[1] ?? '';
        // L'écran d'entrée d'un autre appareil reste celui de la démo.
        $ailleurs = self::lisible((string) $this->navigateur(null, '198.51.100.70')->get($entree)->getContent());
        self::assertStringContainsString('Votre démo est prête.', $ailleurs);
        self::assertStringNotContainsString('Créer mon compte gratuit', $ailleurs);

        self::assertSame('/', $nina->post($entree, [])->headers->get('Location'));
        // Toujours une démo, à son adresse fabriquée ; aucun compte gratuit créé.
        self::assertSame([1, $adresse, 0], [$this->compte($id)['demo'], $this->compte($id)['courriel'], $this->compte($id)['acces_en_attente']]);
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT COUNT(*) AS n FROM journal_admin WHERE geste = 'compte_gratuit_cree'")['n']);
        $offres = (string) $nina->get('/')->getContent();
        // Ouvert, il se lit comme le compte gratuit d'un client (Xavier, 2026-12-07) : plus le mot « démo ».
        self::assertStringContainsString('<b>Compte gratuit</b> · entraînement', $offres);
        // Assemblage avec la refonte (10.12) : l'accueil de la refonte n'a plus la ligne « entreprise (compte …) » (prototype,
        // D-0160) ; le ruban ci-dessus dit seul « Compte gratuit · entraînement ».
        self::assertStringNotContainsString('<b>Démo</b>', $offres);
        self::assertStringContainsString('Revenir à mon espace', $offres);
        self::assertStringNotContainsString('ruban-gratuit', $offres);
        // Hors du suivi et des clients.
        $nina->post('/retour-espace', []);
        self::assertStringContainsString('Aucun compte gratuit.', (string) $nina->get('/admin/suivi')->getContent());
    }
}
