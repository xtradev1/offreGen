<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\Statut;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

final class ImportTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /**
     * Les fichiers de format (visite.*) durent une seconde : ces tests coupent le minimum de durée,
     * vérifié à part par testEnregistrementDeMoinsDeCinqSecondesRefuse.
     */
    private function navigateurConnecte(string $immediat = '0', string $dureeMin = '0'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => $immediat, 'DUREE_MIN_SECONDES' => $dureeMin]));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        self::assertSame(200, $n->get('/')->getStatusCode());
        return $n;
    }

    public function testAudioValideRangeHorsDePublicEtCreeUnEnregistrementRecu(): void
    {
        $n = $this->navigateurConnecte();
        $reponse = $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a', 'Visite Dupont.m4a')]);

        self::assertSame(303, $reponse->getStatusCode());
        self::assertMatchesRegularExpression('#^/enregistrements/[0-9a-f-]{36}$#', (string) $reponse->headers->get('Location'));
        $uuid = substr((string) $reponse->headers->get('Location'), strlen('/enregistrements/'));
        $ligne = BaseDeTest::ligne("SELECT artisan_id, statut, type_mime, nom_origine, fichier FROM enregistrement WHERE uuid = '$uuid'");
        self::assertSame([$this->jeu->a, Statut::RECU, 'audio/x-m4a', 'Visite Dupont.m4a', "{$this->jeu->a}/$uuid.m4a"],
            [$ligne['artisan_id'], $ligne['statut'], $ligne['type_mime'], $ligne['nom_origine'], $ligne['fichier']]);
        $chemin = $this->dossiers->env()['AUDIO_DOSSIER'] . "/{$this->jeu->a}/$uuid.m4a";
        self::assertFileExists($chemin);
        self::assertSame('0600', substr(sprintf('%o', fileperms($chemin)), -4));
        // Sans traitement immédiat, rien n'a été programmé.
        self::assertSame(0, $n->c->apresReponse()->nombre());
    }

    public function testEnregistrementDeMoinsDeCinqSecondesRefuse(): void
    {
        // Règle de Xavier (2026-11-12), avec le minimum par défaut de l'application.
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0']));
        $n->connecter('a@exemple.ch');
        $n->get('/');
        $avant = BaseDeTest::compter('enregistrement');

        $court = $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')]);
        self::assertSame(422, $court->getStatusCode());
        self::assertStringContainsString('Enregistrement non pris en compte : 5 secondes au minimum.', (string) $court->getContent());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
        self::assertSame([], glob($this->dossiers->env()['AUDIO_DOSSIER'] . '/*/*') ?: []);
        // Le WebM du navigateur, sans durée annoncée, est mesuré quand même.
        $n->get('/');
        self::assertSame(422, $n->post('/import', [], ['audio' => $this->dossiers->envoi('court-sans-duree.webm')])->getStatusCode());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));

        $n->get('/');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('dictee-peintre.ogg')])->getStatusCode());
        self::assertSame($avant + 1, BaseDeTest::compter('enregistrement'));
    }

    public function testEnregistrementTropLongRefuse(): void
    {
        // Règle de Xavier (2026-11-17) : une heure au plus. Ici le maximum est ramené à 5 secondes pour un fichier de test.
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0', 'DUREE_MAX_SECONDES' => '5']));
        $n->connecter('a@exemple.ch');
        $n->get('/');
        $avant = BaseDeTest::compter('enregistrement');

        $long = $n->post('/import', [], ['audio' => $this->dossiers->envoi('dictee-peintre.ogg')]);
        self::assertSame(422, $long->getStatusCode());
        self::assertStringContainsString('Enregistrement trop long : 5 secondes au maximum.', (string) $long->getContent());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
        self::assertSame([], glob($this->dossiers->env()['AUDIO_DOSSIER'] . '/*/*') ?: []);
    }

    public function testLimiteParDefautTrenteMinutes(): void
    {
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0']));
        $n->connecter('a@exemple.ch');
        $n->get('/');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('dictee-peintre.ogg')])->getStatusCode());
        // La page porte la limite que le navigateur applique à l'enregistrement.
        self::assertStringContainsString('data-duree-max="1800"', (string) $n->get('/')->getContent());
    }

    public function testFauxAudioRefuse422SansRienGarder(): void
    {
        $n = $this->navigateurConnecte();
        $avant = BaseDeTest::compter('enregistrement');
        $reponse = $n->post('/import', [], ['audio' => $this->dossiers->envoi('texte.m4a')]);
        self::assertSame(422, $reponse->getStatusCode());
        self::assertStringContainsString("pas un enregistrement audio reconnu", (string) $reponse->getContent());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
        self::assertSame([], glob($this->dossiers->env()['AUDIO_DOSSIER'] . '/*/*'));
    }

    public function testSansFichier422(): void
    {
        self::assertSame(422, $this->navigateurConnecte()->post('/import', [])->getStatusCode());
    }

    public function testCompteDemoAuPlafond429(): void
    {
        // Le jeu a déjà importé un enregistrement pour A aujourd'hui ; plafond à 1.
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, plafond_jour = 1 WHERE id = {$this->jeu->a}");
        $n = $this->navigateurConnecte();
        $avant = BaseDeTest::compter('enregistrement');
        $reponse = $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.mp3')]);
        self::assertSame(429, $reponse->getStatusCode());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
    }

    public function testCompteDemoSousLePlafondAccepte(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, plafond_jour = 2 WHERE id = {$this->jeu->a}");
        $reponse = $this->navigateurConnecte()->post('/import', [], ['audio' => $this->dossiers->envoi('visite.mp3')]);
        self::assertSame(303, $reponse->getStatusCode());
    }

    public function testCompteDEssaiAuPlafondTotal429SansRienGarder(): void
    {
        // Décision de Xavier (2026-11-17) : un compte d'essai a un nombre d'offres fixe, tous jours confondus.
        // Le jeu a déjà un enregistrement pour A ; un compte qui n'est pas de démonstration est plafonné aussi.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1 WHERE id = {$this->jeu->a}");
        $n = $this->navigateurConnecte();
        $avant = BaseDeTest::compter('enregistrement');
        $reponse = $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.mp3')]);
        self::assertSame(429, $reponse->getStatusCode());
        // Sans mois gratuit, un compte à plafond est un compte gratuit (lot 13 du chantier onboarding, R6 et R7).
        self::assertStringContainsString('Pour continuer, choisissez votre formule.', (string) $reponse->getContent());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
    }

    /**
     * Audit du 2026-12-15 : le plafond se lisait en tête d'envoi, la dictée s'écrivait plus loin, sans verrou. Une
     * dictée attend désormais le tour de son compte : tenu ici par une autre connexion, comme le ferait une autre
     * session en train de compter et d'écrire, l'envoi ne garde rien.
     */
    public function testLaDicteeSEcritAuTourDeSonCompte(): void
    {
        $n = $this->navigateurConnecte();
        $autre = BaseDeTest::fabrique()->pdo();
        $tenu = $autre->query("SELECT GET_LOCK('offregen-compte-{$this->jeu->a}', 0)");
        self::assertNotFalse($tenu);
        self::assertSame(1, (int) $tenu->fetchColumn());
        $avant = BaseDeTest::compter('enregistrement');

        self::assertSame(422, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')])->getStatusCode());
        self::assertSame($avant, BaseDeTest::compter('enregistrement'));
        self::assertSame([], glob($this->dossiers->env()['AUDIO_DOSSIER'] . "/{$this->jeu->a}/*") ?: [], 'Aucun fichier ne reste sans sa ligne.');

        $rendu = $autre->query("SELECT RELEASE_LOCK('offregen-compte-{$this->jeu->a}')");
        self::assertNotFalse($rendu);
        $rendu->fetchAll();
        $n->get('/');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')])->getStatusCode());
        self::assertSame($avant + 1, BaseDeTest::compter('enregistrement'));
    }

    public function testCompteDEssaiEpuiseLeMicroPrevientAvantDeParler(): void
    {
        // Prévenir avant la dictée : refuser à l'envoi ferait perdre 30 minutes de parole.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 1 WHERE id = {$this->jeu->a}");
        $page = (string) $this->navigateurConnecte()->get('/')->getContent();
        // Une seule offre : le singulier (onboarding, lot 13 b ; Xavier, 2026-11-30).
        self::assertStringContainsString('data-epuise="Vous avez utilisé votre offre gratuite.', $page);
        self::assertStringContainsString('Pour continuer, choisissez votre formule."', $page);
    }

    public function testCompteDEssaiSousLePlafondAccepteEtCompteCeQuiReste(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 3 WHERE id = {$this->jeu->a}");
        $n = $this->navigateurConnecte();
        // Un compte gratuit (lot 13, R6 ; ruban du parcours d'achat) : le ruban compte les offres restantes.
        self::assertStringContainsString('<b>Plus que 2 offres gratuites</b>', (string) $n->get('/')->getContent());
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.mp3')])->getStatusCode());
        self::assertStringContainsString('<b>Dernière offre gratuite</b>', (string) $n->get('/')->getContent());
    }

    public function testCompteSansPlafondNeMontreRien(): void
    {
        $page = (string) $this->navigateurConnecte()->get('/')->getContent();
        self::assertStringNotContainsString('data-epuise', $page);
        self::assertStringNotContainsString('Compte d&#039;essai', $page);
    }

    public function testImportSansConnexionRedirige(): void
    {
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env()));
        self::assertSame(303, $n->get('/import')->getStatusCode());
    }

    public function testTraitementImmediatProduitLOffreSansCron(): void
    {
        $n = $this->navigateurConnecte('1');
        $reponse = $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.ogg')]);
        $uuid = substr((string) $reponse->headers->get('Location'), strlen('/enregistrements/'));
        self::assertSame(1, $n->c->apresReponse()->nombre());

        // Ce que public/index.php fait une fois la réponse partie.
        $n->c->apresReponse()->executer();

        self::assertSame(1, BaseDeTest::compter('enregistrement', "uuid = '$uuid' AND statut = 'pret' AND supprimer_apres IS NOT NULL"));
        self::assertSame(1, BaseDeTest::compter('offre o JOIN enregistrement e ON e.id = o.enregistrement_id', "e.uuid = '$uuid'"));
        self::assertCount(1, $this->dossiers->courriels());
        self::assertStringContainsString('To: a@exemple.ch', (string) file_get_contents($this->dossiers->courriels()[0]));
    }
}
