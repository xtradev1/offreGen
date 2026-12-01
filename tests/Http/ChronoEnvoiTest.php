<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\DureeAudio;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Sous-chantier 31 (PLAN, lot 5) : la réception chronométrée, le navigateur, l'origine et la durée de la dictée, puis la
 * durée d'envoi que le téléphone envoie après coup (D6 de Xavier, 2026-11-24).
 */
final class ChronoEnvoiTest extends TestCase
{
    private const SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private Dossiers $dossiers;

    protected function setUp(): void
    {
        new Jeu();
        $this->dossiers = new Dossiers();
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /** @param array<string, string> $env */
    private function navigateur(array $env = []): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + $env + ['TRAITEMENT_IMMEDIAT' => '0', 'DUREE_MIN_SECONDES' => '0']));
        $n->connecter('a@exemple.ch');
        $n->get('/import');
        return $n;
    }

    /**
     * @param array<string, string> $champs
     * @param array<string, float> $serveur
     */
    private function importer(Navigateur $n, array $champs, array $serveur = []): string
    {
        $r = $n->post('/import', $champs, ['audio' => $this->dossiers->envoi('visite.m4a')], entetes: ['User-Agent' => self::SAFARI], serveur: $serveur);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        return basename((string) $r->headers->get('Location'));
    }

    /** @return array<string, mixed> */
    private function dictee(string $uuid): array
    {
        return BaseDeTest::ligne("SELECT id, navigateur, origine, duree_ms FROM enregistrement WHERE uuid = '$uuid'");
    }

    /** @return list<array{etape: string, processus: string, duree_ms: int, debut: string, fin: string}> */
    private function etapes(string $uuid): array
    {
        $r = BaseDeTest::pdo()->query("SELECT d.etape, d.processus, d.duree_ms, d.debut, d.fin FROM dictee_etape d JOIN enregistrement e ON e.id = d.enregistrement_id
            WHERE e.uuid = '$uuid' ORDER BY d.debut, d.id");
        self::assertNotFalse($r);
        /** @var list<array{etape: string, processus: string, duree_ms: int, debut: string, fin: string}> */
        return $r->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testLaReceptionGardeLeNavigateurLOrigineEtLaDureeDuTelephone(): void
    {
        // ffprobe introuvable, comme sur le site web d'Infomaniak : la durée du téléphone est gardée.
        $uuid = $this->importer($this->navigateur(['FFPROBE' => '/inexistant/ffprobe']), ['origine' => 'micro', 'duree_ms' => '94000']);

        $d = $this->dictee($uuid);
        self::assertSame([self::SAFARI, 'micro', 94000], [$d['navigateur'], $d['origine'], $d['duree_ms']]);
        $etapes = $this->etapes($uuid);
        self::assertSame([['reception', 'web']], array_map(static fn (array $e): array => [$e['etape'], $e['processus']], $etapes));
    }

    public function testLaDureeMesureeAuServeurPasseAvantCelleDuTelephoneEtLesValeursFaussesSontIgnorees(): void
    {
        $uuid = $this->importer($this->navigateur(), ['origine' => 'scanner', 'duree_ms' => '-5']);
        $d = $this->dictee($uuid);
        self::assertNull($d['origine']);
        $mesure = (new DureeAudio())->secondes(dirname(__DIR__) . '/fixtures/audio/visite.m4a');
        self::assertNotNull($mesure, 'ffprobe présent en local');
        self::assertSame((int) round($mesure * 1000), $d['duree_ms']);
    }

    public function testLEnvoiDuTelephoneSePlaceJusteAvantLaReceptionUneSeuleFois(): void
    {
        $n = $this->navigateur(['FFPROBE' => '/inexistant/ffprobe']);
        $uuid = $this->importer($n, ['origine' => 'fichier']);
        // Le téléphone est sur l'écran d'attente quand il envoie la durée : le jeton vient de cette page.
        $n->get("/enregistrements/$uuid");
        $jeton = $n->jeton();

        self::assertSame(204, $n->post("/enregistrements/$uuid/envoi", ['envoi_ms' => '3800', '_csrf' => $jeton])->getStatusCode());
        self::assertSame(204, $n->post("/enregistrements/$uuid/envoi", ['envoi_ms' => '9999', '_csrf' => $jeton])->getStatusCode(), 'renvoyé : ignoré');
        self::assertSame(422, $n->post("/enregistrements/$uuid/envoi", ['envoi_ms' => 'beaucoup', '_csrf' => $jeton])->getStatusCode());

        $etapes = $this->etapes($uuid);
        self::assertSame(['envoi', 'reception'], array_column($etapes, 'etape'));
        self::assertSame(['telephone', 3800], [$etapes[0]['processus'], $etapes[0]['duree_ms']]);
        // Chantier envoi-reseau-faible : le téléphone mesure jusqu'à la réponse, qui part à la fin de la réception.
        self::assertSame($etapes[1]['fin'], $etapes[0]['fin'], 'l\'envoi finit avec la réception');
    }

    /**
     * Chantier envoi-reseau-faible (lot 1) : PHP lit le corps de la requête avant de lancer le script. De l'arrivée de la
     * requête (REQUEST_TIME_FLOAT) au début du script, c'est le transfert du fichier ; ensuite, le travail du serveur.
     * Dictée 86 du test : 30 s de « réception » dont 0,1 s de travail.
     */
    public function testLeTransfertEtLaReceptionSontSepares(): void
    {
        $n = $this->navigateur();
        $maintenant = microtime(true);
        $uuid = $this->importer($n, ['origine' => 'micro'], ['REQUEST_TIME_FLOAT' => $maintenant - 5.0, 'OFFREGEN_DEBUT_SCRIPT' => $maintenant - 0.2]);

        $etapes = $this->etapes($uuid);
        self::assertSame([['transfert', 'web'], ['reception', 'web']], array_map(static fn (array $e): array => [$e['etape'], $e['processus']], $etapes));
        self::assertEqualsWithDelta(4800, $etapes[0]['duree_ms'], 2, 'transfert : de l\'arrivée de la requête au début du script');
        self::assertGreaterThanOrEqual(200, $etapes[1]['duree_ms']);
        self::assertLessThan(3000, $etapes[1]['duree_ms'], 'réception : le travail du serveur seulement');
        self::assertSame($etapes[1]['debut'], $etapes[0]['fin'], 'la réception commence où le transfert finit');

        $n->get("/enregistrements/$uuid");
        self::assertSame(204, $n->post("/enregistrements/$uuid/envoi", ['envoi_ms' => '5100', '_csrf' => $n->jeton()])->getStatusCode());
        $etapes = $this->etapes($uuid);
        self::assertSame(['envoi', 'transfert', 'reception'], array_column($etapes, 'etape'));
        self::assertSame($etapes[2]['fin'], $etapes[0]['fin'], 'l\'attente du téléphone finit avec la réponse');
        // Le traitement n'a pas commencé : le chronomètre notera l'attente depuis la fin de la réception (Chronometre).
        $id = (int) $this->dictee($uuid)['id'];
        self::assertTrue(Monde::conteneur(env: $this->dossiers->env())->etapes()->seulementReception($id));
    }

    /** Une heure de début du script avant l'arrivée de la requête ne veut rien dire : la réception seule, comme avant. */
    public function testDesHeuresIncoherentesDonnentLaReceptionSeule(): void
    {
        $maintenant = microtime(true);
        $uuid = $this->importer($this->navigateur(), [], ['REQUEST_TIME_FLOAT' => $maintenant - 0.2, 'OFFREGEN_DEBUT_SCRIPT' => $maintenant - 5.0]);
        self::assertSame(['reception'], array_column($this->etapes($uuid), 'etape'));
    }

    public function testSansJetonLEnvoiEstRefuse(): void
    {
        $n = $this->navigateur();
        $uuid = $this->importer($n, []);
        $n->get("/enregistrements/$uuid");
        self::assertSame(403, $n->post("/enregistrements/$uuid/envoi", ['envoi_ms' => '3800'], avecJeton: false)->getStatusCode());
        self::assertSame(['reception'], array_column($this->etapes($uuid), 'etape'));
    }
}
