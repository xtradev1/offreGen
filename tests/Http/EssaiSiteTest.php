<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\TranscripteurFactice;
use OffreGen\Compte\EssaisSite;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Donnees\Statut;
use OffreGen\Http\Controleur\EssaiControleur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OffreGen\Tests\Outils\TextePdf;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'essai sans compte de la page de vente (docs/plans/2026-11-27_site-vente, lots 2 et 3) : un visiteur dicte, choisit
 * son métier, corrige son offre, la reçoit par courriel et crée son compte gratuit. Par les routes, comme la fenêtre
 * de la page : transcription et extraction sont les doublures de développement.
 */
final class EssaiSiteTest extends TestCase
{
    private Dossiers $dossiers;
    private MockClock $horloge;
    /** @var array<int, string> le jeton CSRF de chaque navigateur, lu une fois dans la page */
    private array $jetons = [];

    protected function setUp(): void
    {
        new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-03 09:00:00', 'UTC');
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function visiteur(string $ip = '203.0.113.7'): Navigateur
    {
        return new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env()), $ip);
    }

    /**
     * Un POST de la fenêtre : le jeton vient de la balise meta de la page, comme dans public/js/essai.js.
     *
     * @param array<string, string> $champs
     * @param array<string, UploadedFile> $fichiers
     */
    private function poster(Navigateur $n, string $chemin, array $champs = [], array $fichiers = []): Response
    {
        $cle = spl_object_id($n);
        if (!isset($this->jetons[$cle])) {
            // « /decouvrir » : la page de vente, session ouverte ou non (« / » montre ses offres à l'artisan connecté).
            self::assertSame(1, preg_match('/<meta name="csrf" content="([^"]+)">/', (string) $n->get('/decouvrir')->getContent(), $m));
            $this->jetons[$cle] = html_entity_decode($m[1] ?? '', ENT_QUOTES);
        }
        return $n->post($chemin, $champs + ['_csrf' => $this->jetons[$cle]], $fichiers, json: true);
    }

    /** @return array<string, mixed> */
    private static function json(Response $r): array
    {
        $d = json_decode((string) $r->getContent(), true);
        self::assertIsArray($d, (string) $r->getContent());
        /** @var array<string, mixed> $d */
        return $d;
    }

    /** @return array<string, mixed> */
    private function etat(Navigateur $n): array
    {
        $r = $n->get('/essai/etat');
        self::assertSame(200, $r->getStatusCode(), (string) $r->getContent());
        return self::json($r);
    }

    private function dicter(Navigateur $n, string $metier = ''): Response
    {
        return $this->poster($n, '/essai/dictee', ['duree_ms' => '21000', 'metier' => $metier], ['audio' => $this->dossiers->envoi('visite.webm', 'dictee.webm')]);
    }

    /**
     * Une offre d'essai rédigée : dictée, transcription, métier, extraction.
     *
     * @return array<string, mixed> l'état « prêt »
     */
    private function offre(Navigateur $n, string $metier = 'peintre', string $entreprise = 'Peinture Test Sàrl'): array
    {
        self::assertSame(201, $this->dicter($n)->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => $metier, 'entreprise' => $entreprise])->getStatusCode());
        $n->c->apresReponse()->executer();
        $etat = $this->etat($n);
        self::assertSame('pret', $etat['etat']);
        return $etat;
    }

    /**
     * @param array<string, mixed> $etat
     * @return list<array<string, mixed>>
     */
    private static function lignes(array $etat): array
    {
        self::assertIsArray($etat['offre']);
        self::assertIsArray($etat['offre']['lignes']);
        /** @var list<array<string, mixed>> */
        return $etat['offre']['lignes'];
    }

    /** @param list<array<string, mixed>> $saisies */
    private function corriger(Navigateur $n, array $saisies, string $entreprise = ''): Response
    {
        return $this->poster($n, '/essai/offre', ['entreprise' => $entreprise, 'lignes' => (string) json_encode($saisies)]);
    }

    public function testLaDicteeCreeUnCompteDeVisiteurEtAttendLeMetier(): void
    {
        $n = $this->visiteur();
        $offres = BaseDeTest::compter('offre');
        $reponse = $this->dicter($n);

        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame('no-store, private', $reponse->headers->get('Cache-Control'));
        self::assertSame('transcription', self::json($reponse)['etat']);
        $temoin = $reponse->headers->getCookies()[0];
        self::assertSame([EssaiControleur::TEMOIN, true, 'lax', '/'], [$temoin->getName(), $temoin->isHttpOnly(), $temoin->getSameSite(), $temoin->getPath()]);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', (string) $temoin->getValue());

        // La base ne garde ni le témoin ni l'adresse IP, seulement leurs empreintes.
        $essai = BaseDeTest::ligne('SELECT navigateur, ip, artisan_id, uuid, metier_le FROM essai_site');
        self::assertSame(EssaisSite::empreinte((string) $temoin->getValue()), $essai['navigateur']);
        self::assertSame(EssaisSite::empreinteIp('203.0.113.7', $this->horloge->now(), $n->c->cleEmpreintes()), $essai['ip']);
        self::assertNotSame(hash('sha256', '203.0.113.7|2026-12-03'), $essai['ip'], 'Sans la clé du site, l\'empreinte ne se recalcule pas.');
        self::assertNull($essai['metier_le']);
        $compte = BaseDeTest::ligne("SELECT courriel, entreprise, demo, demo_fin, cree_par, offres_offertes, metier FROM artisan WHERE id = {$essai['artisan_id']}");
        self::assertMatchesRegularExpression('/^visiteur-[0-9a-f]{16}@essai\.invalid$/', (string) $compte['courriel']);
        self::assertSame([1, null, 1, null, '2026-12-03 09:00:00'], [$compte['demo'], $compte['cree_par'], $compte['offres_offertes'], $compte['metier'], $compte['demo_fin']]);
        // Aucun mot de passe ne vaut pour ce compte : personne ne s'y connecte.
        self::assertSame('*', BaseDeTest::ligne("SELECT mot_de_passe FROM artisan WHERE id = {$essai['artisan_id']}")['mot_de_passe']);
        $intrus = $this->visiteur('198.51.100.77');
        $intrus->get('/connexion');
        self::assertNotSame(303, $intrus->post('/connexion', ['courriel' => (string) $compte['courriel'], 'mot_de_passe' => '*'])->getStatusCode());
        self::assertSame(Statut::RECU, BaseDeTest::ligne("SELECT statut FROM enregistrement WHERE uuid = '{$essai['uuid']}'")['statut']);

        // Le traitement transcrit, puis s'arrête : sans métier, pas de catalogue, donc pas d'offre.
        $n->c->apresReponse()->executer();
        $etat = $this->etat($n);
        self::assertSame('metier', $etat['etat']);
        self::assertSame(implode(' ', array_slice(explode(' ', TranscripteurFactice::TEXTE), 0, 12)) . '…', $etat['debut']);
        self::assertNull($etat['offre']);
        self::assertNull($etat['metier']);
        self::assertSame(2, $etat['restants']);
        self::assertSame($offres, BaseDeTest::compter('offre'));
        self::assertSame(Statut::TRANSCRIT, BaseDeTest::ligne("SELECT statut FROM enregistrement WHERE uuid = '{$essai['uuid']}'")['statut']);
    }

    public function testUneDicteeQuiAttendLeMetierSortDeLaFileEtDeLaVeille(): void
    {
        $n = $this->visiteur();
        $file = $n->c->fileTraitement();
        // Le jeu de données porte ses propres dictées en cours : on compte celles qui s'ajoutent.
        $avant = $file->enAttente($this->horloge->now())['en_cours'];
        $this->dicter($n);
        $uuid = (string) BaseDeTest::ligne('SELECT uuid FROM essai_site')['uuid'];
        self::assertSame($avant + 1, $file->enAttente($this->horloge->now())['en_cours'], 'Reçue, pas encore transcrite : elle est dans la file.');
        $n->c->apresReponse()->executer();

        // Le visiteur est reparti : ni cron ni alerte, des jours durant.
        $this->horloge->modify('+3 days');
        self::assertNotContains($uuid, $file->aReprendre($this->horloge->now(), 20));
        self::assertSame($avant, $file->enAttente($this->horloge->now())['en_cours']);
        self::assertSame(Statut::TRANSCRIT, $n->c->traiteur()->avancer($uuid));
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT tentatives FROM enregistrement WHERE uuid = '$uuid'")['tentatives']);
    }

    public function testLeMetierChoisiFaitRedigerLOffreAuxPrixDExemple(): void
    {
        $n = $this->visiteur();
        $this->dicter($n);
        $n->c->apresReponse()->executer();

        $reponse = $this->poster($n, '/essai/metier', ['metier' => 'carreleur', 'entreprise' => "  Carrelages\tDupont  "]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame(['redaction', 'carreleur', 1], [self::json($reponse)['etat'], self::json($reponse)['metier'], self::json($reponse)['restants']]);
        $uuid = (string) BaseDeTest::ligne('SELECT uuid FROM essai_site')['uuid'];
        self::assertContains($uuid, $n->c->fileTraitement()->aReprendre($this->horloge->now(), 20), 'Le métier choisi, la dictée revient dans la file.');

        $n->c->apresReponse()->executer();
        $etat = $this->etat($n);
        self::assertSame('pret', $etat['etat']);
        self::assertIsArray($etat['offre']);
        self::assertSame([1, 'Carrelages Dupont', TranscripteurFactice::TEXTE], [$etat['offre']['numero'], $etat['offre']['entreprise'], $etat['offre']['dictee']]);
        $lignes = self::lignes($etat);
        self::assertCount(3, $lignes);
        $total = 0;
        foreach ($lignes as $l) {
            self::assertGreaterThan(0, $l['prix'], 'Le catalogue de départ est chiffré aux prix d\'exemple.');
            self::assertSame([$l['prix'], 'exemple', 'ligne', false], [$l['prix_exemple'], $l['choix'], $l['nature'], $l['retiree']]);
            $total += (int) round($l['quantite'] * $l['prix'] / 1000);
        }
        self::assertSame($total, $etat['offre']['total']);
        $compte = BaseDeTest::ligne('SELECT metier, activite, entreprise FROM artisan WHERE demo = 1');
        self::assertSame(['carreleur', 'batiment', 'Carrelages Dupont'], [$compte['metier'], $compte['activite'], $compte['entreprise']]);
        self::assertSame([], $this->dossiers->courriels(), 'Aucun courriel « offre prête » pour un visiteur.');
    }

    public function testLeMetierDeLaPageEstPoseDesLaDictee(): void
    {
        $n = $this->visiteur();
        self::assertSame(201, $this->dicter($n, 'paysagiste')->getStatusCode());
        $id = (int) BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id'];
        self::assertSame('paysagiste', BaseDeTest::ligne("SELECT metier FROM artisan WHERE id = $id")['metier']);
        self::assertGreaterThan(0, BaseDeTest::compter('produit', "artisan_id = $id"));
        // Pressenti n'est pas choisi : l'essai ne compte pas encore, et un autre métier le remplace.
        $n->c->apresReponse()->executer();
        self::assertSame(['metier', null, 2], [$this->etat($n)['etat'], $this->etat($n)['metier'], $this->etat($n)['restants']]);
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'conseil', 'entreprise' => ''])->getStatusCode());
        $compte = BaseDeTest::ligne("SELECT metier, activite, entreprise FROM artisan WHERE id = $id");
        self::assertSame(['conseil', 'prestations', EssaisSite::ENTREPRISE_PROVISOIRE], [$compte['metier'], $compte['activite'], $compte['entreprise']]);
        $n->c->apresReponse()->executer();
        self::assertSame('', $this->etat($n)['offre']['entreprise'] ?? null, 'Sans nom tapé, la fenêtre montre « Votre entreprise » elle-même.');
    }

    public function testUnMetierInconnuOuChangeApresCoupEstRefuse(): void
    {
        $n = $this->visiteur();
        $this->dicter($n);
        $n->c->apresReponse()->executer();
        self::assertSame(422, $this->poster($n, '/essai/metier', ['metier' => 'astronaute', 'entreprise' => ''])->getStatusCode());
        self::assertSame(2, $this->etat($n)['restants'], 'Un refus ne compte pas un essai.');
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'peintre', 'entreprise' => ''])->getStatusCode());
        $n->c->apresReponse()->executer();
        // Même métier, redemandé (double toucher) : rien ne change, rien ne se recompte.
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'peintre', 'entreprise' => 'Atelier'])->getStatusCode());
        self::assertSame([1, 'Atelier'], [$this->etat($n)['restants'], $this->etat($n)['offre']['entreprise'] ?? null]);
        $refus = $this->poster($n, '/essai/metier', ['metier' => 'macon', 'entreprise' => '']);
        self::assertSame(422, $refus->getStatusCode());
        self::assertSame('Pour changer de métier, refaites la dictée.', self::json($refus)['erreur']);
        self::assertSame(1, BaseDeTest::compter('offre', 'artisan_id = (SELECT artisan_id FROM essai_site)'));
    }

    public function testDeuxOffresParNavigateurEtTroisParAdresseIp(): void
    {
        $premier = $this->visiteur();
        $this->offre($premier);
        self::assertSame(0, $this->offre($premier)['restants']);
        $refus = $this->dicter($premier);
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame(['essais', "Vous avez dicté vos offres d'essai du jour."], [self::json($refus)['limite'], self::json($refus)['erreur']]);
        // L'offre en cours reste là.
        self::assertSame('pret', $this->etat($premier)['etat']);

        // Un autre navigateur derrière la même adresse : une offre encore, puis plus rien.
        $second = $this->visiteur();
        self::assertSame(0, $this->offre($second)['restants']);
        self::assertSame(429, $this->dicter($second)->getStatusCode());
        // Une autre adresse n'est pas touchée ; le lendemain, tout repart.
        self::assertSame(1, $this->offre($this->visiteur('198.51.100.9'))['restants']);
        $this->horloge->modify('+25 hours');
        self::assertSame(201, $this->dicter($premier)->getStatusCode());
    }

    public function testLaLimiteSeReverifieAuChoixDuMetier(): void
    {
        // Trois dictées envoyées avant tout choix (onglets ouverts ensemble) : la troisième offre est refusée au métier.
        $n = $this->visiteur();
        $this->offre($n);
        $autre = $this->visiteur();
        $this->dicter($autre);
        $autre->c->apresReponse()->executer();
        $dernier = $this->visiteur();
        $this->dicter($dernier);
        $dernier->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($autre, '/essai/metier', ['metier' => 'peintre', 'entreprise' => ''])->getStatusCode());
        $this->offre($this->visiteur());
        $refus = $this->poster($dernier, '/essai/metier', ['metier' => 'peintre', 'entreprise' => '']);
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame('essais', self::json($refus)['limite']);
        self::assertSame('metier', $this->etat($dernier)['etat']);
    }

    public function testSixEnvoisParNavigateurPuisRefus(): void
    {
        $n = $this->visiteur();
        for ($i = 0; $i < EssaisSite::ENVOIS_PAR_NAVIGATEUR; $i++) {
            self::assertSame(201, $this->dicter($n)->getStatusCode(), "envoi $i");
        }
        $refus = $this->dicter($n);
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame('envois', self::json($refus)['limite']);
        self::assertSame(EssaisSite::ENVOIS_PAR_NAVIGATEUR, BaseDeTest::compter('enregistrement', "nom_origine = 'essai-site'"));
    }

    public function testUnEnvoiQuiNEstPasUneDicteeEstRefuse(): void
    {
        $n = $this->visiteur();
        $comptes = BaseDeTest::compter('artisan');
        $cas = [
            'pas un audio' => [['duree_ms' => '20000'], ['audio' => $this->dossiers->envoi('pas-une-image.png', 'dictee.webm', 'images')], 'audio reconnu'],
            'trop court' => [['duree_ms' => '2000'], ['audio' => $this->dossiers->envoi('visite.webm')], '5 secondes'],
            'sans fichier' => [['duree_ms' => '20000'], [], "n'est pas arrivé"],
        ];
        $gros = $this->dossiers->racine . '/gros.webm';
        file_put_contents($gros, str_repeat('x', EssaisSite::OCTETS_MAX + 1));
        $cas['trop gros'] = [['duree_ms' => '20000'], ['audio' => new UploadedFile($gros, 'dictee.webm', null, UPLOAD_ERR_OK, true)], 'Mo'];
        foreach ($cas as $nom => [$champs, $fichiers, $mot]) {
            $r = $this->poster($n, '/essai/dictee', $champs, $fichiers);
            self::assertSame(422, $r->getStatusCode(), $nom);
            self::assertStringContainsString($mot, (string) self::json($r)['erreur'], $nom);
        }
        self::assertSame($comptes, BaseDeTest::compter('artisan'), 'Un refus ne laisse ni compte ni fichier.');
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame([], glob($this->dossiers->env()['AUDIO_DOSSIER'] . '/*/*') ?: []);
    }

    public function testSansJetonNiTemoinRienNEstLuNiEcrit(): void
    {
        $n = $this->visiteur();
        self::assertSame(403, $n->post('/essai/dictee', ['duree_ms' => '20000'], ['audio' => $this->dossiers->envoi('visite.webm')], avecJeton: false)->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame(['etat' => 'aucun'], $this->etat($n));
        self::assertSame(404, $n->get('/essai/apercu.pdf')->getStatusCode());
        foreach (['/essai/metier' => ['metier' => 'peintre'], '/essai/offre' => ['lignes' => '[]'], '/essai/courriel' => ['courriel' => 'x@exemple.ch']] as $chemin => $champs) {
            self::assertSame(404, $this->poster($n, $chemin, $champs)->getStatusCode(), $chemin);
        }
    }

    /** Le chemin « /d/… » du bouton « Créer mon compte gratuit », lu dans un courriel parti à cette adresse. */
    private function lienPour(string $courriel): string
    {
        foreach ($this->dossiers->courriels() as $fichier) {
            $eml = (string) file_get_contents($fichier);
            if (str_contains($eml, "To: $courriel") && preg_match('#http://localhost:8000(/d/[A-Za-z0-9_-]{43})#', $eml, $m) === 1) {
                return $m[1];
            }
        }
        self::fail("Aucun courriel avec un lien pour $courriel.");
    }

    /** Le visiteur reçoit son offre à cette adresse, puis crée son compte par le bouton du courriel. */
    private function creerCompteParLeCourriel(Navigateur $n, string $courriel): Response
    {
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => $courriel])->getStatusCode());
        $n->c->apresReponse()->executer();
        // Comme lui : il ouvre l'écran du lien, puis touche « Créer mon compte gratuit ».
        $lien = $this->lienPour($courriel);
        self::assertSame(200, $n->get($lien)->getStatusCode());
        return $n->post($lien, ['courriel' => '', 'mot_de_passe' => 'un-mot-de-passe-long']);
    }

    public function testUnNavigateurNeLitNiNeChangeLEssaiDUnAutre(): void
    {
        $a = $this->visiteur();
        $b = $this->visiteur('198.51.100.9');
        $ligneA = self::lignes($this->offre($a, 'peintre', 'Entreprise A'))[0];
        // B n'a pas d'essai : rien à lire, même avec un témoin de bonne forme mais inventé.
        self::assertSame(['etat' => 'aucun'], $this->etat($b));
        self::assertSame(404, $b->get('/essai/apercu.pdf')->getStatusCode());
        $ligneB = self::lignes($this->offre($b, 'macon', 'Entreprise B'))[0];
        self::assertNotSame($ligneA['id'], $ligneB['id']);

        // B envoie le numéro d'une ligne de A : refusé, et la ligne de A n'a pas bougé.
        $vol = $this->corriger($b, [['id' => $ligneA['id'], 'quantite' => 1000, 'prix' => 1, 'choix' => 'mien', 'retiree' => false]]);
        self::assertSame(422, $vol->getStatusCode());
        self::assertSame('Ligne inconnue.', self::json($vol)['erreur']);
        self::assertSame($ligneA, self::lignes($this->etat($a))[0]);
        self::assertSame('Entreprise A', $this->etat($a)['offre']['entreprise'] ?? null);
        // Le PDF de B porte l'entreprise de B, jamais celle de A.
        $pdf = implode("\n", TextePdf::pages((string) $b->get('/essai/apercu.pdf')->getContent()));
        self::assertStringContainsString('Entreprise B', $pdf);
        self::assertStringNotContainsString('Entreprise A', $pdf);
    }

    /**
     * Audit du 2026-12-15 : le compte d'un visiteur porte une date de fin de démo. Un membre de l'équipe qui voit tous
     * les comptes s'émettait un lien d'entrée, lisait l'offre dictée et prenait le compte, sans trace.
     */
    public function testLEquipeNeSEmetAucunLienVersLeCompteDUnVisiteur(): void
    {
        $this->dicter($this->visiteur());
        $id = (int) BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id'];
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1 WHERE courriel = 'a@exemple.ch'");
        $admin = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env()));
        self::assertSame(303, $admin->connecter('a@exemple.ch')->getStatusCode());

        self::assertSame(404, $admin->get("/admin/artisans/$id/qr")->getStatusCode());
        $admin->get('/admin/demos/nouvelle');
        self::assertSame(404, $admin->post("/admin/artisans/$id/message", [])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('jeton_acces', "artisan_id = $id"));
    }

    /** Xavier, 2026-12-15 (D-0423) : le plafond du jour de tout le site se règle, pour ne pas fermer la page à de vrais visiteurs. */
    public function testLePlafondDuJourSeReglePourToutLeSite(): void
    {
        $regle = fn (string $ip, string $plafond): Navigateur => new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['ESSAIS_PAR_JOUR' => $plafond]), $ip);
        // Chaque navigateur reste en variable : l'outil d'envoi garde son jeton par objet.
        $premier = $regle('203.0.113.7', '1');
        self::assertSame('pret', $this->offre($premier)['etat']);
        $second = $regle('198.51.100.2', '1');
        $refus = $this->dicter($second);
        self::assertSame(429, $refus->getStatusCode(), (string) $refus->getContent());
        // Le plafond relevé, le visiteur suivant passe ; un réglage illisible vaut 300.
        $troisieme = $regle('198.51.100.3', '2');
        self::assertSame(201, $this->dicter($troisieme)->getStatusCode());
        self::assertSame(300, $regle('198.51.100.4', 'beaucoup')->c->essaisParJour());
    }

    public function testLeVisiteurCorrigeSonOffre(): void
    {
        $n = $this->visiteur();
        $lignes = self::lignes($this->offre($n));
        [$un, $deux, $trois] = $lignes;
        // La doublure d'extraction ne dicte pas de prix : on en pose un, comme l'extraction réelle (ligne « à vérifier »).
        BaseDeTest::pdo()->exec("UPDATE ligne SET prix_dicte_centimes = 2600, a_verifier = 1 WHERE id = {$deux['id']}");
        self::assertNull(self::lignes($this->etat($n))[1]['choix'], 'Un prix dicté attend d\'être pris ou laissé.');

        // Quantité changée seule : le prix dicté reste à trancher.
        self::assertSame(200, $this->corriger($n, [['id' => $deux['id'], 'quantite' => 4000, 'prix' => null, 'choix' => null, 'retiree' => false]])->getStatusCode());
        self::assertSame([4000, null, $deux['prix']], [self::lignes($this->etat($n))[1]['quantite'], self::lignes($this->etat($n))[1]['choix'], self::lignes($this->etat($n))[1]['prix']]);

        $reponse = $this->corriger($n, [
            // Un prix à lui : la ligne le prend, et le produit du catalogue aussi (« le compte garde ces prix »).
            ['id' => $un['id'], 'quantite' => 20000, 'prix' => 1234, 'choix' => 'mien', 'retiree' => false],
            // Le prix dicté, pris.
            ['id' => $deux['id'], 'quantite' => 4000, 'prix' => null, 'choix' => 'dicte', 'retiree' => false],
            // Une quantité à zéro retire la ligne.
            ['id' => $trois['id'], 'quantite' => 0, 'prix' => null, 'choix' => null, 'retiree' => false],
        ], 'Peinture Morand');
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $etat = self::json($reponse);
        $apres = self::lignes($etat);
        self::assertCount(2, $apres);
        self::assertSame([20000, 1234, 'mien'], [$apres[0]['quantite'], $apres[0]['prix'], $apres[0]['choix']]);
        self::assertSame([4000, 2600, 'dicte'], [$apres[1]['quantite'], $apres[1]['prix'], $apres[1]['choix']]);
        self::assertSame(20 * 1234 + 4 * 2600, $etat['offre']['total'] ?? null);
        self::assertSame('Peinture Morand', $etat['offre']['entreprise'] ?? null);
        $produit = BaseDeTest::ligne("SELECT p.prix_centimes, p.prix_exemple_centimes FROM produit p JOIN ligne l ON l.produit_id = p.id WHERE l.id = {$un['id']}");
        self::assertSame([1234, null], [$produit['prix_centimes'], $produit['prix_exemple_centimes']]);

        // La ligne retirée se remet ; le prix d'exemple se reprend.
        self::assertSame(200, $this->corriger($n, [
            ['id' => $trois['id'], 'quantite' => $trois['quantite'], 'prix' => null, 'choix' => null, 'retiree' => false],
            ['id' => $deux['id'], 'quantite' => 4000, 'prix' => null, 'choix' => 'exemple', 'retiree' => false],
        ])->getStatusCode());
        $fin = self::lignes($this->etat($n));
        self::assertCount(3, $fin);
        self::assertSame([$deux['prix_exemple'], 'exemple', null], [$fin[1]['prix'], $fin[1]['choix'], $fin[1]['prix_dicte']]);

        // Hors bornes ou illisible : rien n'est écrit.
        self::assertSame(422, $this->corriger($n, [['id' => $un['id'], 'quantite' => -1, 'prix' => null, 'choix' => null, 'retiree' => false]])->getStatusCode());
        self::assertSame(422, $this->corriger($n, [['id' => $un['id'], 'quantite' => 1000, 'prix' => 99_999_999, 'choix' => 'mien', 'retiree' => false]])->getStatusCode());
        self::assertSame(422, $this->poster($n, '/essai/offre', ['lignes' => '{"id":1}'])->getStatusCode());
        self::assertSame($fin, self::lignes($this->etat($n)));
    }

    public function testLOffrePartEnPdfAvecLeLienDuCompte(): void
    {
        $n = $this->visiteur();
        $lignes = self::lignes($this->offre($n, 'peintre', 'Peinture Morand'));
        $this->corriger($n, [['id' => $lignes[0]['id'], 'quantite' => 10000, 'prix' => 3100, 'choix' => 'mien', 'retiree' => false]]);
        $apercu = $n->get('/essai/apercu.pdf');
        self::assertSame([200, 'application/pdf'], [$apercu->getStatusCode(), $apercu->headers->get('Content-Type')]);
        self::assertStringContainsString('no-store', (string) $apercu->headers->get('Cache-Control'));
        $texte = implode("\n", TextePdf::pages((string) $apercu->getContent()));
        self::assertStringContainsString('Peinture Morand', $texte);
        self::assertStringContainsString('31.00', $texte, 'Le PDF porte le prix corrigé.');

        self::assertSame(422, $this->poster($n, '/essai/courriel', ['courriel' => 'pas-une-adresse'])->getStatusCode());
        self::assertSame(422, $this->poster($n, '/essai/courriel', ['courriel' => '  '])->getStatusCode());
        // Le client dicté par le visiteur : un inconnu y met ce qu'il veut.
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = NULL, client_dicte = 'Banque cantonale' ORDER BY id DESC LIMIT 1");
        $reponse = $this->poster($n, '/essai/courriel', ['courriel' => ' Paul@Morand.Example ']);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame('paul@morand.example', self::json($reponse)['courriel']);
        self::assertArrayNotHasKey('compte', self::json($reponse));
        self::assertCount(0, $this->dossiers->courriels(), 'Le courriel part après la réponse.');
        $n->c->apresReponse()->executer();

        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $eml = (string) file_get_contents($courriels[0]);
        self::assertStringContainsString('To: paul@morand.example', $eml);
        self::assertStringContainsString('Content-Type: application/pdf; name="Offre-1.pdf"', $eml);
        self::assertStringContainsString('Gardez vos prix.', $eml, 'Il a mis un prix à lui.');
        // Audit du 2026-12-15 (D-0414) : l'objet et le titre ne portent plus le nom du client dicté par un inconnu.
        self::assertSame(1, preg_match('/^Subject: (.*)\r$/m', $eml, $objet));
        self::assertSame('Votre offre', iconv_mime_decode($objet[1] ?? '', 0, 'UTF-8'));
        self::assertStringContainsString('Voici votre offre, en PDF', $eml);
        self::assertStringNotContainsString('pour Banque cantonale', $eml);
        self::assertSame(1, preg_match('#http://localhost:8000(/d/[A-Za-z0-9_-]{43})#', $eml, $m));
        self::assertSame(1, preg_match('/filename="Offre-1\.pdf"\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)--/', $eml, $piece));
        self::assertStringContainsString('Peinture Morand', implode("\n", TextePdf::pages((string) base64_decode($piece[1] ?? '', true))));

        // Le lien du courriel ouvre l'écran du compte gratuit, l'adresse déjà remplie et figée, et le crée.
        $page = $n->get($m[1] ?? '');
        self::assertSame(200, $page->getStatusCode());
        self::assertMatchesRegularExpression('/<input id="courriel"[^>]* value="paul@morand\.example"[^>]* readonly>/', (string) $page->getContent());
        // Xavier, 2026-12-03 : le compte prend l'adresse qui a reçu le lien. Une autre adresse envoyée par le
        // formulaire n'est pas lue : rien ne la prouve.
        self::assertSame(303, $n->post($m[1] ?? '', ['courriel' => 'tiers@exemple.ch', 'mot_de_passe' => 'un-mot-de-passe-long'])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('artisan', "courriel = 'tiers@exemple.ch'"));
        self::assertNotNull(BaseDeTest::ligne('SELECT compte_le FROM essai_site')['compte_le']);
        $compte = BaseDeTest::ligne("SELECT demo, offres_max, premiere_offre_courriel_le FROM artisan WHERE courriel = 'paul@morand.example'");
        self::assertSame([0, 6], [$compte['demo'], $compte['offres_max']]);
        self::assertNotNull($compte['premiere_offre_courriel_le'], 'Le courriel « première offre » du cron ferait doublon.');
        self::assertSame(['etat' => 'aucun'], $this->etat($n), 'Compte créé par le lien du courriel : le témoin n\'en lit plus l\'offre.');
        self::assertSame(404, $n->get('/essai/apercu.pdf')->getStatusCode());
    }

    public function testUnEssaiNEnvoieSonOffreQueDeuxFois(): void
    {
        // Revue de sécurité du 2026-12-03 : un seul essai envoyait son PDF à autant d'adresses qu'on voulait.
        $n = $this->visiteur();
        $this->offre($n);
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'un@exemple.ch'])->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'deux@exemple.ch'])->getStatusCode(), 'Une adresse corrigée.');
        $refus = $this->poster($n, '/essai/courriel', ['courriel' => 'trois@exemple.ch']);
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame('courriels', self::json($refus)['limite']);
        // Le refus ne change pas l'adresse de l'essai, et rien de plus ne part.
        self::assertSame('deux@exemple.ch', $this->etat($n)['courriel']);
        $n->c->apresReponse()->executer();
        self::assertCount(2, $this->dossiers->courriels());
        self::assertSame(2, BaseDeTest::compter('essai_site_courriel'));
    }

    public function testUneAdresseIpv6ComptePourSonPrefixe(): void
    {
        $cle = Monde::conteneur()->cleEmpreintes();
        $jour = $this->horloge->now();
        self::assertSame(EssaisSite::empreinteIp('2a02:aa11:8242:bb00:e4ce:1238:d464:1', $jour, $cle), EssaisSite::empreinteIp('2a02:aa11:8242:bb00::2', $jour, $cle));
        self::assertNotSame(EssaisSite::empreinteIp('2a02:aa11:8242:bb00::2', $jour, $cle), EssaisSite::empreinteIp('2a02:aa11:8242:bb01::2', $jour, $cle));
        self::assertNotSame(EssaisSite::empreinteIp('203.0.113.7', $jour, $cle), EssaisSite::empreinteIp('203.0.113.8', $jour, $cle));
        self::assertNotSame(EssaisSite::empreinteIp('203.0.113.7', $jour, $cle), EssaisSite::empreinteIp('203.0.113.7', $jour->modify('+1 day'), $cle));
    }

    public function testLAudioEstEffaceQuandLOffreEstPrete(): void
    {
        $n = $this->visiteur();
        $this->dicter($n);
        $uuid = (string) BaseDeTest::ligne('SELECT uuid FROM essai_site')['uuid'];
        $audios = fn (): array => glob($this->dossiers->env()['AUDIO_DOSSIER'] . '/*/*') ?: [];
        self::assertCount(1, $audios());
        $n->c->apresReponse()->executer();
        $this->etat($n);
        self::assertCount(1, $audios(), 'Transcrite, pas encore rédigée : l\'audio reste, la rédaction peut encore échouer.');
        $this->poster($n, '/essai/metier', ['metier' => 'peintre', 'entreprise' => '']);
        $n->c->apresReponse()->executer();
        self::assertSame('pret', $this->etat($n)['etat']);
        self::assertCount(0, $audios());
        self::assertNull(BaseDeTest::ligne("SELECT fichier FROM enregistrement WHERE uuid = '$uuid'")['fichier']);
        self::assertSame('pret', $this->etat($n)['etat'], 'Relue, l\'offre est toujours là.');
    }

    public function testUneDicteeEnEchecNeCoutePasUnEssai(): void
    {
        $n = $this->visiteur();
        $this->dicter($n);
        $n->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'peintre', 'entreprise' => ''])->getStatusCode());
        self::assertSame(1, $this->etat($n)['restants']);
        // La rédaction échoue pour de bon (cinq tentatives) : le visiteur n'a rien reçu, l'essai lui est rendu.
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'echec' WHERE uuid = (SELECT uuid FROM essai_site)");
        $etat = $this->etat($n);
        self::assertSame(['echec', 2], [$etat['etat'], $etat['restants']]);
        self::assertSame("Dicta n'a pas pu rédiger cette offre. Refaites la dictée.", $etat['erreur']);
    }

    /** Ce que rend l'IA d'une dictée muette : l'offre du dernier essai, rédigée, sans aucune ligne. */
    private static function viderDerniereOffre(): void
    {
        BaseDeTest::pdo()->exec('DELETE FROM ligne WHERE offre_id IN (SELECT id FROM offre WHERE artisan_id = (SELECT artisan_id FROM essai_site ORDER BY id DESC LIMIT 1))');
    }

    public function testUneOffreSansLigneNeCoutePasUnEssaiEtSeRedicte(): void
    {
        // Xavier, 2026-12-04 : un testeur a envoyé deux dictées muettes, qui ont pris ses deux offres du jour.
        $n = $this->visiteur();
        for ($i = 0; $i < 2; $i++) {
            $this->offre($n);
            self::viderDerniereOffre();
            $etat = $this->etat($n);
            self::assertSame(['echec', EssaisSite::OFFRE_VIDE, null, 2], [$etat['etat'], $etat['erreur'], $etat['offre'], $etat['restants']], "offre vide $i");
            self::assertNotSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'vide@exemple.ch'])->getStatusCode(), 'Une offre vide ne part pas.');
        }
        // Deux offres avec des lignes, elles, prennent les deux essais du jour.
        self::assertSame(1, $this->offre($n)['restants']);
        self::assertSame(0, $this->offre($n)['restants']);
        $refus = $this->dicter($n);
        self::assertSame([429, 'essais'], [$refus->getStatusCode(), self::json($refus)['limite']]);
        // À la limite, la dernière offre a des lignes : l'écran de la limite mène à son courriel.
        $etat = $this->etat($n);
        self::assertSame(['pret', 0], [$etat['etat'], $etat['restants']]);
        self::assertNotEmpty(self::lignes($etat));
        // Sauf limite de l'adresse IP, partagée : un autre navigateur n'a alors aucune offre à recevoir, la fenêtre ne
        // lui laisse que le lien des questions (essai.js, limite()).
        // Le voisin reste nommé : un navigateur détruit rendrait son numéro d'objet, et son jeton, au suivant.
        $voisin = $this->visiteur();
        $this->offre($voisin);
        $tiers = $this->visiteur();
        self::assertSame(429, $this->dicter($tiers)->getStatusCode());
        self::assertSame('aucun', $this->etat($tiers)['etat']);
    }

    public function testDesOffresVidesRestentDansLaLimiteDesEnvois(): void
    {
        $n = $this->visiteur();
        for ($i = 0; $i < EssaisSite::ENVOIS_PAR_NAVIGATEUR; $i++) {
            $this->offre($n);
            self::viderDerniereOffre();
            self::assertSame(2, $this->etat($n)['restants'], "envoi $i");
        }
        $refus = $this->dicter($n);
        self::assertSame([429, 'envois'], [$refus->getStatusCode(), self::json($refus)['limite']]);
    }

    public function testUneOffreVideeParLeVisiteurCompteToujours(): void
    {
        $n = $this->visiteur();
        $saisies = array_map(static fn (array $l): array => ['id' => $l['id'], 'quantite' => 0, 'prix' => null, 'choix' => null, 'retiree' => true], self::lignes($this->offre($n)));
        self::assertSame(200, $this->corriger($n, $saisies)->getStatusCode());
        $etat = $this->etat($n);
        self::assertSame(['pret', 1, []], [$etat['etat'], $etat['restants'], $etat['offre']['lignes'] ?? null], 'Vider son offre à la main ne rend pas un essai.');
    }

    public function testLesEssaisSansCompteSontPurgesAvecLeurAdresse(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $this->poster($n, '/essai/courriel', ['courriel' => 'paul@morand.example']);
        $this->horloge->modify('+31 days');
        $n->c->suppressionDemos()->supprimer();
        // Le compte est parti, sa ligne d'essai aussi dès qu'elle a 30 jours : plus d'adresse de courriel sans compte.
        self::assertSame(1, $n->c->essaisSite()->purger());
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame(0, BaseDeTest::compter('essai_site_courriel'));
        // Un essai devenu compte reste : c'est par lui qu'on sait d'où vient le compte.
        $autre = $this->visiteur('198.51.100.9');
        $this->offre($autre);
        self::assertSame(303, $this->creerCompteParLeCourriel($autre, 'anne@exemple.ch')->getStatusCode());
        BaseDeTest::pdo()->exec("UPDATE artisan SET acces_en_attente = 0 WHERE courriel = 'anne@exemple.ch'");
        $this->horloge->modify('+31 days');
        $autre->c->suppressionDemos()->supprimer();
        self::assertSame(0, $autre->c->essaisSite()->purger());
        self::assertSame(1, BaseDeTest::compter('essai_site'));
    }

    public function testLApercuDuPdfEstCompte(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $apercu = $n->get('/essai/apercu.pdf');
        self::assertSame(200, $apercu->getStatusCode());
        self::assertMatchesRegularExpression('/^0\.\d{3}$/', (string) $apercu->headers->get(EssaiControleur::ENTETE_COUPE), 'La coupe : une part de la hauteur de la page.');
        BaseDeTest::pdo()->exec('UPDATE essai_site SET apercus = ' . EssaisSite::APERCUS_PAR_ESSAI);
        self::assertSame(429, $n->get('/essai/apercu.pdf')->getStatusCode());
    }

    public function testTroisOffresParAdresseDeCourrielEtParJour(): void
    {
        foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3'] as $ip) {
            $n = $this->visiteur($ip);
            $this->offre($n);
            self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'cible@exemple.ch'])->getStatusCode());
        }
        $n = $this->visiteur('203.0.113.4');
        $this->offre($n);
        $refus = $this->poster($n, '/essai/courriel', ['courriel' => 'Cible@exemple.ch']);
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame('courriels', self::json($refus)['limite']);
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'autre@exemple.ch'])->getStatusCode());
    }

    public function testLeCompteGratuitSOuvreAvecLOffreEtCinqOffresDePlus(): void
    {
        $n = $this->visiteur();
        $etat = $this->offre($n, 'peintre', 'Peinture Morand');
        // Xavier, 2026-12-03 : aucune route ne crée le compte depuis la fenêtre. Le bouton du courriel seul, qui
        // prouve l'adresse.
        self::assertSame(404, $this->poster($n, '/essai/compte')->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('artisan', 'demo = 0 AND compte_gratuit_le IS NOT NULL'));

        $reponse = $this->creerCompteParLeCourriel($n, 'paul@morand.example');
        self::assertSame(303, $reponse->getStatusCode(), (string) $reponse->getContent());
        // Xavier, 2026-12-03 : le mot de passe est choisi sur l'écran du lien. Il entre aussitôt, sans autre étape.
        self::assertSame('/', $reponse->headers->get('Location'));
        self::assertSame(0, $n->c->apresReponse()->nombre(), 'Aucun courriel « Créez votre mot de passe » ne part.');
        // Le lien a servi : il ne rouvre rien.
        self::assertSame(410, $this->visiteur('198.51.100.30')->get($this->lienPour('paul@morand.example'))->getStatusCode());
        $compte = BaseDeTest::ligne("SELECT id, demo, demo_fin, offres_max, acces_en_attente, compte_gratuit_le, entreprise, metier FROM artisan WHERE courriel = 'paul@morand.example'");
        self::assertSame([0, null, 6, 0, 'Peinture Morand', 'peintre'], [$compte['demo'], $compte['demo_fin'], $compte['offres_max'], $compte['acces_en_attente'], $compte['entreprise'], $compte['metier']]);
        self::assertNotNull($compte['compte_gratuit_le']);
        self::assertNotNull(BaseDeTest::ligne('SELECT compte_le FROM essai_site')['compte_le']);
        // Aucun lien « créer mon mot de passe » n'attend : le compte est complet, il s'ouvre ailleurs avec ce mot de passe.
        self::assertSame(0, BaseDeTest::compter('jeton_acces', "artisan_id = {$compte['id']} AND motif = 'acces'"));
        self::assertSame(303, $this->visiteur('198.51.100.31')->connecter('paul@morand.example', 'un-mot-de-passe-long')->getStatusCode());
        self::assertNotSame(303, $this->visiteur('198.51.100.32')->connecter('paul@morand.example', 'un-autre-mot-de-passe')->getStatusCode());

        // La session est ouverte : il lit son offre dans l'application, et il lui reste 5 offres.
        $id = (int) BaseDeTest::ligne("SELECT id FROM offre WHERE artisan_id = {$compte['id']}")['id'];
        $page = $n->get("/offres/$id");
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString((string) self::lignes($etat)[0]['designation'], html_entity_decode((string) $page->getContent()));
        self::assertSame(5, $n->c->plafondEssai((int) $compte['id'])?->restantes);
        // Le compte est créé : le témoin du navigateur n'en lit ni n'en change plus rien. Pour lui, plus d'essai en cours.
        // (La session vient de s'ouvrir : le jeton de la page d'avant ne vaut plus, la page se relit.)
        unset($this->jetons[spl_object_id($n)]);
        self::assertSame(['etat' => 'aucun'], $this->etat($n));
        self::assertSame(404, $n->get('/essai/apercu.pdf')->getStatusCode());
        $ligne = self::lignes($etat)[0];
        self::assertSame(409, $this->corriger($n, [['id' => $ligne['id'], 'quantite' => 1000, 'prix' => 1, 'choix' => 'mien', 'retiree' => false]])->getStatusCode());
        self::assertSame(409, $this->poster($n, '/essai/courriel', ['courriel' => 'tiers@exemple.ch'])->getStatusCode());
        self::assertSame($ligne['prix'], (int) BaseDeTest::ligne("SELECT prix_centimes FROM ligne WHERE id = {$ligne['id']}")['prix_centimes']);
        // Une seconde demande ne crée rien de plus.
        self::assertSame(1, BaseDeTest::compter('artisan', "courriel = 'paul@morand.example'"));
    }

    public function testApresLeCompteLeMicroOuvreUneNouvelleDictee(): void
    {
        // Xavier, 2026-12-04 : déconnecté après avoir créé son compte, il touchait le micro et tombait sur la connexion.
        $n = $this->visiteur();
        $this->offre($n, 'peintre', 'Peinture Morand');
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'paul@morand.example'])->getStatusCode());
        $n->c->apresReponse()->executer();
        // Le lien s'ouvre ailleurs (le téléphone, la messagerie) : ce navigateur-ci reste sans session.
        $ailleurs = $this->visiteur('198.51.100.40');
        $lien = $this->lienPour('paul@morand.example');
        self::assertSame(200, $ailleurs->get($lien)->getStatusCode());
        self::assertSame(303, $ailleurs->post($lien, ['courriel' => '', 'mot_de_passe' => 'un-mot-de-passe-long'])->getStatusCode());
        $compte = (int) BaseDeTest::ligne("SELECT id FROM artisan WHERE courriel = 'paul@morand.example'")['id'];

        // Pour le navigateur de l'essai : aucun essai en cours, et une nouvelle dictée part.
        self::assertSame(['etat' => 'aucun'], $this->etat($n));
        self::assertSame(201, $this->dicter($n)->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'carreleur', 'entreprise' => 'Carrelage Favre'])->getStatusCode());
        $n->c->apresReponse()->executer();
        $etat = $this->etat($n);
        self::assertSame('pret', $etat['etat']);
        self::assertArrayNotHasKey('compte', $etat);
        // Un second essai, sur un compte de visiteur neuf : le compte créé n'a rien reçu.
        self::assertSame(2, BaseDeTest::compter('essai_site'));
        $essais = [
            BaseDeTest::ligne('SELECT artisan_id, compte_le FROM essai_site ORDER BY id LIMIT 1'),
            BaseDeTest::ligne('SELECT artisan_id, compte_le FROM essai_site ORDER BY id DESC LIMIT 1'),
        ];
        self::assertSame($compte, (int) $essais[0]['artisan_id']);
        self::assertNotNull($essais[0]['compte_le']);
        self::assertNotSame($compte, (int) $essais[1]['artisan_id']);
        self::assertNull($essais[1]['compte_le']);
        self::assertSame(1, BaseDeTest::compter('offre', "artisan_id = $compte"));
        self::assertSame(1, (int) BaseDeTest::ligne('SELECT demo FROM artisan WHERE id = ' . (int) $essais[1]['artisan_id'])['demo']);
    }

    public function testUneAdresseDejaPriseNeCreePasDeCompte(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        // La fenêtre ne dit pas qu'un compte existe : seul celui qui tient la boîte de l'adresse l'apprend.
        $refus = $this->creerCompteParLeCourriel($n, 'a@exemple.ch');
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('Un compte existe déjà avec cette adresse. Connectez-vous.', html_entity_decode((string) $refus->getContent()));
        self::assertSame(1, BaseDeTest::compter('artisan', 'demo = 1'), 'Le compte de visiteur reste préparé.');
        self::assertSame(1, BaseDeTest::compter('artisan', "courriel = 'a@exemple.ch'"));
        // Il corrige l'adresse dans la fenêtre : le compte se crée par le lien parti à la nouvelle.
        self::assertSame(303, $this->creerCompteParLeCourriel($n, 'neuf@exemple.ch')->getStatusCode());
        self::assertSame(0, BaseDeTest::ligne("SELECT demo FROM artisan WHERE courriel = 'neuf@exemple.ch'")['demo']);
    }

    public function testUnLienNeVautQuePourLAdresseQuiLARecu(): void
    {
        // Sans cela : faire partir l'offre chez soi, garder le lien, corriger l'adresse vers celle d'un tiers, puis
        // ouvrir le lien gardé créait un compte au nom du tiers.
        $n = $this->visiteur();
        $this->offre($n);
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'moi@exemple.ch'])->getStatusCode());
        $n->c->apresReponse()->executer();
        $mien = $this->lienPour('moi@exemple.ch');
        self::assertSame(200, $n->get($mien)->getStatusCode());
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'tiers@exemple.ch'])->getStatusCode());
        // Dès la réponse, avant même que le second courriel parte : le premier lien ne vaut plus.
        self::assertSame(410, $n->get($mien)->getStatusCode());
        // L'écran gardé ouvert avant la correction ne passe pas non plus (le jeton vient d'un autre formulaire).
        $n->get('/connexion');
        self::assertSame(410, $n->post($mien, ['courriel' => 'moi@exemple.ch'])->getStatusCode());
        $n->c->apresReponse()->executer();
        $n->get('/connexion');
        self::assertSame(410, $n->post($mien, ['courriel' => ''])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('artisan', "courriel IN ('moi@exemple.ch', 'tiers@exemple.ch')"));
        // Le lien parti chez le tiers est bon, pour qui ouvre la boîte du tiers.
        self::assertSame(200, $n->get($this->lienPour('tiers@exemple.ch'))->getStatusCode());
    }

    public function testUnEnvoiDepasseParUneAdresseCorrigeeNePartPas(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        // Deux demandes coup sur coup : la première n'a pas encore envoyé son courriel quand l'adresse change.
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'avant@exemple.ch'])->getStatusCode());
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'apres@exemple.ch'])->getStatusCode());
        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        self::assertStringContainsString('To: apres@exemple.ch', (string) file_get_contents($courriels[0]));
        self::assertSame(1, BaseDeTest::compter('jeton_acces', "motif = 'demo_site' AND utilise_le IS NULL"));
    }

    public function testLaMemeAdresseRedemandeeGardeSonPremierLien(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $this->poster($n, '/essai/courriel', ['courriel' => 'moi@exemple.ch']);
        $n->c->apresReponse()->executer();
        $premier = $this->lienPour('moi@exemple.ch');
        $this->poster($n, '/essai/courriel', ['courriel' => 'Moi@exemple.ch']);
        $n->c->apresReponse()->executer();
        self::assertCount(2, $this->dossiers->courriels());
        self::assertSame(200, $n->get($premier)->getStatusCode());
        self::assertSame(303, $n->post($premier, ['courriel' => '', 'mot_de_passe' => 'un-mot-de-passe-long'])->getStatusCode(), 'Le premier courriel reçu reste bon : même adresse.');
    }

    public function testLEcranDuLienDemandeLeMotDePasseEtLeRefuseSansConsommerLeLien(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $this->poster($n, '/essai/courriel', ['courriel' => 'lea@exemple.ch']);
        $n->c->apresReponse()->executer();
        $lien = $this->lienPour('lea@exemple.ch');
        $ecran = html_entity_decode((string) $n->get($lien)->getContent(), ENT_QUOTES);
        self::assertStringContainsString('name="mot_de_passe" type="password" autocomplete="new-password" minlength="10"', $ecran);
        self::assertStringContainsString('autocomplete="username"', $ecran, 'Un gestionnaire de mots de passe rattache le mot de passe à cette adresse.');
        self::assertStringContainsString("C'est l'adresse de votre compte.", $ecran);
        self::assertStringNotContainsString('un lien pour créer votre mot de passe', $ecran);
        self::assertStringNotContainsString('juste après', $ecran);
        // Sans mot de passe, ou trop court : refusé, dit, et le lien reste bon.
        foreach ([['courriel' => ''], ['courriel' => '', 'mot_de_passe' => 'court']] as $champs) {
            $refus = $n->post($lien, $champs);
            self::assertSame(422, $refus->getStatusCode());
            self::assertStringContainsString('Le mot de passe doit compter 10 caractères au moins.', html_entity_decode((string) $refus->getContent(), ENT_QUOTES));
        }
        self::assertSame(0, BaseDeTest::compter('artisan', 'demo = 0 AND compte_gratuit_le IS NOT NULL'));
        self::assertSame(200, $n->get($lien)->getStatusCode());
        self::assertSame(303, $n->post($lien, ['courriel' => '', 'mot_de_passe' => 'un-mot-de-passe-long'])->getStatusCode());
        self::assertSame(1, BaseDeTest::compter('artisan', "courriel = 'lea@exemple.ch' AND demo = 0 AND acces_en_attente = 0"));
    }

    public function testAvecDesCourrielsLeCompteDuSiteNEnvoiePasDeLienDeMotDePasse(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $this->poster($n, '/essai/courriel', ['courriel' => 'marc@exemple.ch']);
        $n->c->apresReponse()->executer();
        $lien = $this->lienPour('marc@exemple.ch');
        // Le site en service envoie des courriels : c'est là que partait « Créez votre mot de passe ».
        $reel = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['MESSAGERIE' => 'smtp', 'MAILER_DSN' => 'null://null', 'COURRIELS_EXPEDITEUR' => 'Dicta <notifications@exemple.ch>']), '203.0.113.7');
        self::assertSame(200, $reel->get($lien)->getStatusCode());
        $creation = $reel->post($lien, ['courriel' => '', 'mot_de_passe' => 'un-mot-de-passe-long']);
        self::assertSame(303, $creation->getStatusCode());
        self::assertSame('/', $creation->headers->get('Location'));
        self::assertSame(0, $reel->c->apresReponse()->nombre(), 'Aucun courriel à la création : le mot de passe est choisi.');
        $id = (int) BaseDeTest::ligne("SELECT id FROM artisan WHERE courriel = 'marc@exemple.ch'")['id'];
        self::assertSame(0, BaseDeTest::compter('jeton_acces', "artisan_id = $id AND motif = 'acces'"));
        // La session est ouverte : un compte neuf arrive sur sa mise en route, jamais sur la connexion.
        self::assertSame('/bienvenue/entreprise', $reel->get('/')->headers->get('Location'));
    }

    public function testUneAdresseJetableEstRefusee(): void
    {
        // Xavier, 2026-12-03 : « les fake mails, genre Yopmail et compagnie, refusés par défaut ».
        $n = $this->visiteur();
        $this->offre($n);
        foreach (['paul@yopmail.com', ' Paul@Mailinator.COM ', 'paul@boite.yopmail.fr'] as $jetable) {
            $refus = $this->poster($n, '/essai/courriel', ['courriel' => $jetable]);
            self::assertSame(422, $refus->getStatusCode(), $jetable);
            self::assertSame("Dicta n'accepte pas les adresses jetables. Indiquez votre adresse habituelle.", self::json($refus)['erreur']);
        }
        // Refusée avant toute écriture : ni adresse notée, ni envoi compté, ni courriel.
        self::assertNull($this->etat($n)['courriel']);
        self::assertSame(0, BaseDeTest::compter('essai_site_courriel'));
        $n->c->apresReponse()->executer();
        self::assertCount(0, $this->dossiers->courriels());
        self::assertSame(200, $this->poster($n, '/essai/courriel', ['courriel' => 'paul@bluewin.ch'])->getStatusCode());
    }

    public function testLaListeDesAdressesJetables(): void
    {
        foreach (['a@yopmail.com', 'a@YOPMAIL.com', 'a@x.y.guerrillamail.com', 'a@jetable.org'] as $jetable) {
            self::assertTrue(\OffreGen\Compte\AdressesJetables::est($jetable), $jetable);
        }
        foreach (['a@gmail.com', 'a@bluewin.ch', 'a@hotmail.com', 'a@proton.me', 'a@exemple.ch', 'a@pasyopmail.com', 'sans-arobase', 'a@com'] as $bonne) {
            self::assertFalse(\OffreGen\Compte\AdressesJetables::est($bonne), $bonne);
        }
        // Liste absente : aucune adresse refusée, le site continue de servir.
        self::assertFalse(\OffreGen\Compte\AdressesJetables::est('a@yopmail.com', $this->dossiers->env()['AUDIO_DOSSIER'] . '/absente.txt'));
    }

    public function testUnCompteDeVisiteurNonReclamePartAuBoutDeTrenteJours(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $id = (int) BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id'];
        $this->horloge->modify('+29 days');
        self::assertSame(0, $n->c->suppressionDemos()->supprimer()['supprimees']);
        $this->horloge->modify('+2 days');
        self::assertSame(['supprimees' => 1, 'gratuits' => 0, 'erreurs' => 0], $n->c->suppressionDemos()->supprimer());
        self::assertSame(0, BaseDeTest::compter('artisan', "id = $id"));
        self::assertSame(0, BaseDeTest::compter('offre', "artisan_id = $id"));
        // L'essai reste comptable, sans son compte ; le navigateur n'a plus rien à lire.
        self::assertNull(BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id']);
        self::assertSame(['etat' => 'aucun'], $this->etat($n));
    }

    public function testUnCompteDeVisiteurNEstPasUneDemoDesCommerciaux(): void
    {
        $n = $this->visiteur();
        $this->offre($n);
        $id = (int) BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id'];
        // Aucun rappel de démo ne part vers un visiteur, même quand il a donné son adresse.
        $this->poster($n, '/essai/courriel', ['courriel' => 'paul@morand.example']);
        self::assertSame([], $n->c->depotEquipe()->demosARappeler($this->horloge->now(), $this->horloge->now()->modify('+3 days')));
        self::assertFalse($n->c->depotEquipe()->demoOuverte($id));
        // La liste des artisans de l'administration ne le montre pas tant qu'il n'est pas réclamé ; créé, il y entre.
        $tout = new PorteeEquipe($id, true);
        self::assertNotContains($id, array_column($n->c->depotEquipe()->artisans($tout, 'demos', ''), 'id'));
        self::assertNotContains($id, array_column($n->c->depotEquipe()->artisans($tout, 'tous', ''), 'id'));
        self::assertSame(303, $this->creerCompteParLeCourriel($n, 'paul@morand.example')->getStatusCode());
        self::assertContains($id, array_column($n->c->depotEquipe()->artisans($tout, 'essais', ''), 'id'));
    }

    /** Une affiche remise à un lieu ; son code. (Suivi des affiches, docs/plans/2026-12-11_affiches-qr, lot 5.) */
    private function afficheRemise(): string
    {
        $c = Monde::conteneur($this->horloge, $this->dossiers->env());
        $equipier = (int) BaseDeTest::ligne("SELECT id FROM artisan WHERE courriel = 'a@exemple.ch'")['id'];
        $c->affiches()->preparerLot(1, 'A4', $equipier);
        $code = (string) BaseDeTest::ligne('SELECT code FROM affiche')['code'];
        $lieu = $c->depotAffiches()->creerLieu('Comptoir du bâtiment', 'Delémont', $equipier, new \DateTimeImmutable('2026-12-03 08:00:00'));
        $c->affiches()->remettre($code, $lieu, null, null, $equipier);
        return $code;
    }

    /** Le scan d'un visiteur : le jeton de l'adresse de la page de vente. */
    private function scanner(Navigateur $n, string $code): string
    {
        $reponse = $n->get('/A/' . $code);
        self::assertSame(302, $reponse->getStatusCode());
        if (preg_match('#^/\?p=([A-Za-z0-9_-]{43})$#', (string) $reponse->headers->get('Location'), $m) !== 1) {
            self::fail('Pas de jeton : ' . $reponse->headers->get('Location'));
        }
        return $m[1];
    }

    /** @return array<string, string|null> étape => détail, dans l'ordre des heures */
    private static function etapes(): array
    {
        $requete = BaseDeTest::pdo()->query('SELECT etape, detail FROM parcours_etape ORDER BY le, id');
        self::assertNotFalse($requete);
        $etapes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $etapes[(string) $l['etape']] = $l['detail'] === null ? null : (string) $l['detail'];
        }
        return $etapes;
    }

    /** D-0259 : chaque étape datée, jusqu'au compte, avec le courriel de la personne. */
    public function testUnScanSuitLeVisiteurJusquASonCompte(): void
    {
        $code = $this->afficheRemise();
        $n = $this->visiteur();
        $jeton = $this->scanner($n, $code);
        foreach (['page', 'essai', 'micro', 'essai'] as $etape) {
            self::assertSame(204, $this->poster($n, '/affiches/etape', ['p' => $jeton, 'etape' => $etape])->getStatusCode());
        }
        self::assertSame(204, $this->poster($n, '/affiches/etape', ['p' => $jeton, 'etape' => 'compte'])->getStatusCode(), 'étape hors liste : ignorée, sans le dire');
        $this->horloge->modify('+1 minute');
        self::assertSame(201, $this->poster($n, '/essai/dictee', ['duree_ms' => '21000', 'metier' => '', 'parcours' => $jeton], ['audio' => $this->dossiers->envoi('visite.webm', 'dictee.webm')])->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertSame(200, $this->poster($n, '/essai/metier', ['metier' => 'peintre', 'entreprise' => 'Peinture Morand'])->getStatusCode());
        $n->c->apresReponse()->executer();
        $this->horloge->modify('+2 minutes');
        self::assertSame(303, $this->creerCompteParLeCourriel($n, 'paul@morand.example')->getStatusCode());

        $etapes = self::etapes();
        self::assertSame(['scan', 'page', 'essai', 'micro', 'dictee', 'metier', 'courriel', 'compte'], array_keys($etapes));
        self::assertSame('21 s', $etapes['dictee']);
        self::assertNotNull($etapes['metier']);
        $parcours = BaseDeTest::ligne('SELECT p.courriel, p.artisan_id, p.lieu_id, a.courriel AS compte FROM parcours p LEFT JOIN artisan a ON a.id = p.artisan_id');
        self::assertSame(['paul@morand.example', 'paul@morand.example'], [$parcours['courriel'], $parcours['compte']]);
        self::assertNotNull($parcours['lieu_id'], 'le lieu du moment du scan');
        self::assertSame(1, BaseDeTest::compter('essai_site', 'parcours_id IS NOT NULL'));
    }

    public function testUneDicteeRefaiteApresUnRechargementGardeLeParcours(): void
    {
        $n = $this->visiteur();
        $jeton = $this->scanner($n, $this->afficheRemise());
        $this->poster($n, '/essai/dictee', ['duree_ms' => '21000', 'metier' => '', 'parcours' => $jeton], ['audio' => $this->dossiers->envoi('visite.webm', 'dictee.webm')]);
        // La page rechargée a perdu le jeton : le témoin de l'essai désigne le même navigateur.
        $this->poster($n, '/essai/dictee', ['duree_ms' => '21000', 'metier' => ''], ['audio' => $this->dossiers->envoi('visite.webm', 'dictee.webm')]);
        self::assertSame(2, BaseDeTest::compter('essai_site'));
        self::assertSame(2, BaseDeTest::compter('essai_site', 'parcours_id = (SELECT id FROM parcours)'));
    }

    public function testUnEssaiSansAfficheNOuvreAucunParcours(): void
    {
        $n = $this->visiteur();
        self::assertSame(201, $this->dicter($n)->getStatusCode());
        self::assertSame(201, $this->poster($n, '/essai/dictee', ['duree_ms' => '21000', 'metier' => '', 'parcours' => str_repeat('A', 43)], ['audio' => $this->dossiers->envoi('visite.webm', 'dictee.webm')])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('parcours'));
        self::assertSame(0, BaseDeTest::compter('essai_site', 'parcours_id IS NOT NULL'));
    }
}
