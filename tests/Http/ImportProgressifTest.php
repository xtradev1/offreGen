<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Envoi pendant la dictée (docs/plans/2026-12-01_envoi-reseau-faible/PLAN-C.md, lot 3) : les tranches arrivent par
 * paquets pendant qu'on parle, la dictée n'existe qu'après « Terminer » et la réception de tout (règle C7 de Xavier).
 */
final class ImportProgressifTest extends TestCase
{
    private const CLE = '1764680000000-abc123';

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

    private function navigateur(string $courriel = 'a@exemple.ch'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(env: $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0', 'DUREE_MIN_SECONDES' => '0']));
        $n->connecter($courriel);
        $n->get('/');
        return $n;
    }

    /** @return list<string> visite.webm coupé en $nombre tranches */
    private function tranches(int $nombre, string $fixture = 'visite.webm'): array
    {
        $octets = (string) file_get_contents(dirname(__DIR__) . '/fixtures/audio/' . $fixture);
        return str_split($octets, max(1, (int) ceil(strlen($octets) / $nombre)));
    }

    /** @param list<string> $tranches */
    private function paquet(Navigateur $n, int $debut, array $tranches, string $cle = self::CLE, bool $avecJeton = true): \Symfony\Component\HttpFoundation\Response
    {
        $chemin = $this->dossiers->racine . '/paquet-' . bin2hex(random_bytes(4));
        file_put_contents($chemin, implode('', $tranches));
        return $n->post("/dictees/$cle/tranches", [
            'debut' => (string) $debut,
            'tailles' => implode(',', array_map('strlen', $tranches)),
        ], ['paquet' => new UploadedFile($chemin, 'paquet', null, UPLOAD_ERR_OK, true)], avecJeton: $avecJeton, json: true);
    }

    /** @param array<string, string> $champs */
    private function terminer(Navigateur $n, int $total, array $champs = [], string $cle = self::CLE): \Symfony\Component\HttpFoundation\Response
    {
        return $n->post('/import', $champs + ['progressif' => '1', 'cle' => $cle, 'tranches' => (string) $total, 'parties' => '0',
            'origine' => 'micro', 'nom' => 'dictee.webm', 'debit_ko_s' => '13']);
    }

    private function nombreDictees(): int
    {
        return BaseDeTest::compter('enregistrement');
    }

    private function dossierTranches(int $artisan, string $cle = self::CLE): string
    {
        return $this->dossiers->racine . "/audio/en-cours/$artisan/$cle";
    }

    public function testTroisPaquetsPuisTerminerCreentLaDicteeIdentiqueALOriginal(): void
    {
        $n = $this->navigateur();
        $t = $this->tranches(7);
        foreach ([[0, 3], [3, 3], [6, 1]] as $i => [$debut, $nombre]) {
            $r = $this->paquet($n, $debut, array_slice($t, $debut, $nombre));
            self::assertSame(200, $r->getStatusCode(), (string) $r->getContent());
            self::assertSame(['recues' => $debut + $nombre], json_decode((string) $r->getContent(), true), "paquet $i");
        }

        $r = $this->terminer($n, 7);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        $uuid = basename((string) $r->headers->get('Location'));
        $d = BaseDeTest::ligne("SELECT artisan_id, fichier, fichiers_suite, type_mime, taille, statut, cle_client, origine, nom_origine, debit_ko_s FROM enregistrement WHERE uuid = '$uuid'");
        self::assertSame([$this->jeu->a, "{$this->jeu->a}/$uuid.webm", null, 'video/webm', strlen(implode('', $t)), 'recu', self::CLE, 'micro', 'dictee.webm', 13],
            [$d['artisan_id'], $d['fichier'], $d['fichiers_suite'], $d['type_mime'], $d['taille'], $d['statut'], $d['cle_client'], $d['origine'], $d['nom_origine'], $d['debit_ko_s']]);
        self::assertSame(implode('', $t), file_get_contents($this->dossiers->racine . '/audio/' . $d['fichier']));
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->a));
    }

    /** Règle C7 : tant que la personne n'a pas terminé, rien n'existe que des tranches. */
    public function testDesPaquetsSansTerminerNeCreentNiDicteeNiEtapeNiTraitement(): void
    {
        $avant = $this->nombreDictees();
        $etapes = BaseDeTest::compter('dictee_etape');
        $n = $this->navigateur();
        $t = $this->tranches(6);
        $this->paquet($n, 0, array_slice($t, 0, 3));
        $this->paquet($n, 3, array_slice($t, 3, 3));

        self::assertSame($avant, $this->nombreDictees());
        self::assertSame($etapes, BaseDeTest::compter('dictee_etape'));
        self::assertCount(6, glob($this->dossierTranches($this->jeu->a) . '/*') ?: []);
    }

    public function testUneTrancheManquanteRefuseLaDicteeSansRienCreer(): void
    {
        $avant = $this->nombreDictees();
        $n = $this->navigateur();
        $t = $this->tranches(6);
        $this->paquet($n, 0, array_slice($t, 0, 3));
        $this->paquet($n, 4, array_slice($t, 4, 2));

        self::assertSame(409, $this->terminer($n, 6)->getStatusCode());
        self::assertSame($avant, $this->nombreDictees());
        self::assertDirectoryExists($this->dossierTranches($this->jeu->a));

        // Le téléphone envoie alors le fichier entier sous la même clé (revue C, I4) : les tranches sont effacées.
        $n->get('/');
        $r = $n->post('/import', ['cle' => self::CLE, 'origine' => 'micro'], ['audio' => $this->dossiers->envoi('visite.webm')]);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        self::assertSame($avant + 1, $this->nombreDictees());
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->a));
    }

    public function testLesTranchesDUnArtisanNeServentPasAUnAutre(): void
    {
        $na = $this->navigateur();
        $t = $this->tranches(3);
        $this->paquet($na, 0, $t);

        $nb = $this->navigateur('b@exemple.ch');
        self::assertSame(409, $this->terminer($nb, 3)->getStatusCode());
        self::assertDirectoryExists($this->dossierTranches($this->jeu->a));
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->b));
    }

    public function testUneDicteeEnDeuxPartiesDonneLeDebutEtSaSuite(): void
    {
        $n = $this->navigateur();
        $t = [...$this->tranches(2), ...$this->tranches(3)];
        $this->paquet($n, 0, $t);

        $r = $this->terminer($n, 5, ['parties' => '0,2']);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        $uuid = basename((string) $r->headers->get('Location'));
        $d = BaseDeTest::ligne("SELECT fichier, fichiers_suite FROM enregistrement WHERE uuid = '$uuid'");
        self::assertSame(["{$this->jeu->a}/$uuid.webm", json_encode(["{$this->jeu->a}/$uuid-2.webm"], JSON_UNESCAPED_SLASHES)], [$d['fichier'], $d['fichiers_suite']]);
    }

    public function testUneReponsePerdueRenvoieALaMemeDictee(): void
    {
        $n = $this->navigateur();
        $this->paquet($n, 0, $this->tranches(3));
        $premiere = $this->terminer($n, 3);
        $avant = $this->nombreDictees();

        // Le téléphone n'a pas reçu la réponse : il renvoie le même « Terminer », tranches déjà effacées.
        $n->get('/');
        $seconde = $this->terminer($n, 3);
        self::assertSame(303, $seconde->getStatusCode());
        self::assertSame($premiere->headers->get('Location'), $seconde->headers->get('Location'));
        self::assertSame($avant, $this->nombreDictees());
    }

    public function testUnFichierQuiNEstPasDeLAudioEstRefuseEtLesTranchesOubliees(): void
    {
        $n = $this->navigateur();
        $this->paquet($n, 0, ['ceci', ' nest ', 'pas du son']);

        self::assertSame(422, $this->terminer($n, 3)->getStatusCode());
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->a));
    }

    public function testUnPaquetSansJetonEstRefuse(): void
    {
        $r = $this->paquet($this->navigateur(), 0, $this->tranches(2), avecJeton: false);
        self::assertSame(403, $r->getStatusCode());
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->a));
    }

    public function testUnPaquetMalFormeEstRefuseEnJson(): void
    {
        $n = $this->navigateur();
        $chemin = $this->dossiers->racine . '/paquet';
        file_put_contents($chemin, 'abcdef');
        foreach ([
            ['debut' => 'x', 'tailles' => '6'],
            ['debut' => '0', 'tailles' => '3,4'],
            ['debut' => '0', 'tailles' => ''],
        ] as $champs) {
            copy($chemin, $chemin . '-copie');
            $r = $n->post('/dictees/' . self::CLE . '/tranches', $champs, ['paquet' => new UploadedFile($chemin . '-copie', 'paquet', null, UPLOAD_ERR_OK, true)], json: true);
            self::assertSame(422, $r->getStatusCode(), json_encode($champs) ?: '');
            self::assertArrayHasKey('erreur', json_decode((string) $r->getContent(), true));
        }
        $r = $n->post('/dictees/' . self::CLE . '/tranches', ['debut' => '0', 'tailles' => '6'], [], json: true);
        self::assertSame(422, $r->getStatusCode(), 'sans fichier');
        $r = $n->post('/dictees/pas-une-cle/tranches', ['debut' => '0', 'tailles' => '6'], [], json: true);
        self::assertSame(422, $r->getStatusCode(), 'clé mal formée');
    }

    public function testUneDemoFinieNEnvoiePlusDeTranches(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET demo = 1, demo_fin = '2026-11-01 00:00:00' WHERE id = {$this->jeu->a}");
        $n = $this->navigateur();
        // Une démo terminée n'a plus que cet écran : le jeton s'y prend.
        $n->get('/fin-de-demo');
        $r = $this->paquet($n, 0, $this->tranches(2));
        self::assertSame(410, $r->getStatusCode());
        self::assertDirectoryDoesNotExist($this->dossierTranches($this->jeu->a));
        self::assertSame(410, $this->terminer($n, 2)->getStatusCode());
    }

    public function testLeDebitDuTelephoneHorsBornesNEstPasGarde(): void
    {
        $n = $this->navigateur();
        $this->paquet($n, 0, $this->tranches(3));
        $uuid = basename((string) $this->terminer($n, 3, ['debit_ko_s' => '999999'])->headers->get('Location'));
        self::assertNull(BaseDeTest::ligne("SELECT debit_ko_s FROM enregistrement WHERE uuid = '$uuid'")['debit_ko_s']);
    }
}
