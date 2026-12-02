<?php

declare(strict_types=1);

namespace OffreGen\Tests\Audio;

use OffreGen\Audio\TrancheRefusee;
use OffreGen\Audio\TranchesEnCours;
use OffreGen\Tests\Outils\Dossiers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Envoi pendant la dictée (docs/plans/2026-12-01_envoi-reseau-faible/PLAN-C.md, lot 2). */
final class TranchesEnCoursTest extends TestCase
{
    private const CLE = '1764680000000-abc123';

    private Dossiers $dossiers;
    private MockClock $horloge;
    private TranchesEnCours $tranches;

    protected function setUp(): void
    {
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-02 10:00:00', 'UTC');
        $this->tranches = new TranchesEnCours($this->dossiers->racine . '/audio/en-cours');
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    /**
     * Un paquet fait de tranches dont le contenu dit son numéro : « [007:xxxx] ».
     *
     * @return array{list<int>, string, string} tailles, chemin du paquet, octets
     */
    private function paquet(int $debut, int $nombre, int $taille = 10): array
    {
        $tailles = [];
        $octets = '';
        for ($n = $debut; $n < $debut + $nombre; $n++) {
            $tranche = str_pad(sprintf('[%03d:', $n), $taille - 1, 'x') . ']';
            $tailles[] = strlen($tranche);
            $octets .= $tranche;
        }
        $chemin = $this->dossiers->racine . '/paquet-' . bin2hex(random_bytes(4));
        file_put_contents($chemin, $octets);
        return [$tailles, $chemin, $octets];
    }

    private function recevoir(int $debut, int $nombre, int $artisan = 7, string $cle = self::CLE, int $taille = 10): int
    {
        [$tailles, $chemin] = $this->paquet($debut, $nombre, $taille);
        return $this->tranches->recevoir($artisan, $cle, $debut, $tailles, $chemin);
    }

    public function testUnPaquetEstDecoupeSelonSesTaillesEtLesTranchesAssembleesRedonnentLOriginal(): void
    {
        [$t1, $c1, $o1] = $this->paquet(0, 5);
        [$t2, $c2, $o2] = $this->paquet(5, 3, 17);
        self::assertSame(5, $this->tranches->recevoir(7, self::CLE, 0, $t1, $c1));
        self::assertSame(8, $this->tranches->recevoir(7, self::CLE, 5, $t2, $c2));

        $parties = $this->tranches->assembler(7, self::CLE, 8, [0]);
        self::assertCount(1, $parties);
        self::assertSame($o1 . $o2, file_get_contents($parties[0]));
    }

    public function testLesPartiesSontAssembleesChacuneDeSonDebutAuDebutSuivant(): void
    {
        [$t, $c, $octets] = $this->paquet(0, 6);
        $this->tranches->recevoir(7, self::CLE, 0, $t, $c);

        $parties = $this->tranches->assembler(7, self::CLE, 6, [0, 4]);
        self::assertSame([substr($octets, 0, 40), substr($octets, 40)], array_map('file_get_contents', $parties));
    }

    public function testUneTrancheDejaRecueNEstPasReecrite(): void
    {
        $this->recevoir(0, 3);
        // Le même début renvoyé (réponse perdue en route), avec d'autres octets : la première version reste.
        [$t, $c] = $this->paquet(0, 3, 12);
        self::assertSame(3, $this->tranches->recevoir(7, self::CLE, 0, $t, $c));
        self::assertSame('[000:xxxx]', substr((string) file_get_contents($this->tranches->assembler(7, self::CLE, 3, [0])[0]), 0, 10));
    }

    public function testLesTranchesRecuesSeComptentDAffileeJusquAuPremierTrou(): void
    {
        self::assertSame(0, $this->tranches->recues(7, self::CLE));
        $this->recevoir(0, 2);
        self::assertSame(2, $this->recevoir(4, 2), 'les tranches 2 et 3 manquent : 4 et 5 sont gardées, mais pas comptées');
        self::assertSame(6, $this->recevoir(2, 2));
    }

    public function testUneTrancheManquanteEmpecheLAssemblage(): void
    {
        $this->recevoir(0, 2);
        $this->recevoir(3, 2);
        $this->expectExceptionObject(new TrancheRefusee('Il manque des morceaux de la dictée.', 409));
        $this->tranches->assembler(7, self::CLE, 5, [0]);
    }

    public function testUneTrancheAuDelaDuTotalAnnonceEmpecheLAssemblage(): void
    {
        $this->recevoir(0, 5);
        $this->expectExceptionCode(409);
        $this->tranches->assembler(7, self::CLE, 4, [0]);
    }

    public function testUneDicteeInconnueNePeutPasEtreAssemblee(): void
    {
        $this->expectExceptionCode(409);
        $this->tranches->assembler(7, self::CLE, 1, [0]);
    }

    /** @return iterable<string, array{int, list<int>}> */
    public static function partiesFausses(): iterable
    {
        yield 'sans partie' => [4, []];
        yield 'ne commence pas à 0' => [4, [1]];
        yield 'pas croissantes' => [4, [0, 2, 2]];
        yield 'au-delà du total' => [4, [0, 4]];
        yield 'plus de neuf parties' => [12, [0, 1, 2, 3, 4, 5, 6, 7, 8, 9]];
        yield 'total nul' => [0, [0]];
    }

    /** @param list<int> $parties */
    #[DataProvider('partiesFausses')]
    public function testDesPartiesFaussesSontRefusees(int $total, array $parties): void
    {
        $this->recevoir(0, 12);
        $this->expectExceptionCode(422);
        $this->tranches->assembler(7, self::CLE, $total, $parties);
    }

    /** @return iterable<string, array{string, int, list<int>, int}> */
    public static function paquetsFaux(): iterable
    {
        yield 'clé mal formée' => ['../../etc', 0, [10], 422];
        yield 'début négatif' => [self::CLE, -1, [10], 422];
        yield 'aucune taille' => [self::CLE, 0, [], 422];
        yield 'taille nulle' => [self::CLE, 0, [0, 10], 422];
        yield 'somme différente du fichier' => [self::CLE, 0, [10, 10], 422];
        yield 'trop de tranches dans le paquet' => [self::CLE, 0, array_fill(0, 61, 1), 413];
        yield 'tranche de plus de 1 Mo' => [self::CLE, 0, [1024 * 1024 + 1], 413];
        yield 'au-delà de 4000 tranches' => [self::CLE, 3999, [5, 5], 413];
    }

    /** @param list<int> $tailles */
    #[DataProvider('paquetsFaux')]
    public function testUnPaquetFauxEstRefuseSansRienRanger(string $cle, int $debut, array $tailles, int $code): void
    {
        $chemin = $this->dossiers->racine . '/paquet';
        file_put_contents($chemin, str_repeat('a', 10));
        try {
            $this->tranches->recevoir(7, $cle, $debut, $tailles, $chemin);
            self::fail('Paquet accepté.');
        } catch (TrancheRefusee $e) {
            self::assertSame($code, $e->getCode());
        }
        self::assertDirectoryDoesNotExist($this->dossiers->racine . '/audio/en-cours/7');
    }

    public function testUnPaquetDePlusDe8MoEstRefuse(): void
    {
        $this->expectExceptionCode(413);
        $this->recevoir(0, 9, taille: 1024 * 1024);
    }

    public function testUneDicteeDePlusDe60MoEstRefusee(): void
    {
        for ($debut = 0; $debut < 56; $debut += 7) {
            $this->recevoir($debut, 7, taille: 1024 * 1024);
        }
        $this->expectExceptionCode(413);
        $this->recevoir(56, 5, taille: 1024 * 1024);
    }

    public function testUnArtisanNAPasPlusDeTroisDicteesEnCours(): void
    {
        foreach (['1764680000001-a', '1764680000002-b', '1764680000003-c'] as $cle) {
            $this->recevoir(0, 1, cle: $cle);
        }
        // Une dictée déjà commencée continue ; une quatrième est refusée ; un autre artisan n'est pas compté.
        self::assertSame(2, $this->recevoir(1, 1, cle: '1764680000002-b'));
        self::assertSame(1, $this->recevoir(0, 1, artisan: 8, cle: '1764680000004-d'));
        $this->expectExceptionCode(413);
        $this->recevoir(0, 1, cle: '1764680000004-d');
    }

    public function testLesTranchesDUnArtisanSontInvisiblesPourUnAutre(): void
    {
        $this->recevoir(0, 3);
        self::assertSame(0, $this->tranches->recues(8, self::CLE));
        $this->expectExceptionCode(409);
        $this->tranches->assembler(8, self::CLE, 3, [0]);
    }

    public function testOublierEffaceLaDictee(): void
    {
        $this->recevoir(0, 3);
        $this->tranches->oublier(7, self::CLE);
        self::assertSame(0, $this->tranches->recues(7, self::CLE));
        self::assertDirectoryDoesNotExist($this->dossiers->racine . '/audio/en-cours/7/' . self::CLE);
    }

    public function testLaPurgeEffaceLesDicteesSansNouvelleDepuis24Heures(): void
    {
        $this->recevoir(0, 2, cle: '1764680000001-vieille');
        $this->recevoir(0, 2, cle: '1764680000002-recente');
        $vieille = $this->dossiers->racine . '/audio/en-cours/7/1764680000001-vieille';
        touch($vieille, $this->horloge->now()->modify('-25 hours')->getTimestamp());

        self::assertSame(1, $this->tranches->purger($this->horloge->now()->modify('-24 hours')));
        self::assertDirectoryDoesNotExist($vieille);
        self::assertSame(2, $this->tranches->recues(7, '1764680000002-recente'));
        self::assertSame(0, $this->tranches->purger($this->horloge->now()->modify('-24 hours')));
    }

    /** Revue C, I4 : une dictée abandonnée ne bloque pas la quatrième pendant 24 h ; une dictée vivante garde sa place. */
    public function testUneDicteeSansNouvelleDepuis5MinutesCedeSaPlace(): void
    {
        foreach (['1764680000001-a', '1764680000002-b', '1764680000003-c'] as $cle) {
            $this->recevoir(0, 1, cle: $cle);
        }
        $abandonnee = $this->dossiers->racine . '/audio/en-cours/7/1764680000001-a';
        touch($abandonnee, time() - TranchesEnCours::INACTIVE_SECONDES - 5);
        touch($this->dossiers->racine . '/audio/en-cours/7/1764680000002-b', time() - TranchesEnCours::INACTIVE_SECONDES + 60);

        self::assertSame(1, $this->recevoir(0, 1, cle: '1764680000004-d'));
        self::assertDirectoryDoesNotExist($abandonnee);
        self::assertSame(1, $this->tranches->recues(7, '1764680000002-b'));
        $this->expectExceptionCode(413);
        $this->recevoir(0, 1, cle: '1764680000005-e');
    }

    /** Revue C, mineur : « $ » acceptait une clé suivie d'un saut de ligne. */
    public function testUneCleSuivieDUnSautDeLigneEstRefusee(): void
    {
        $this->expectExceptionCode(422);
        $this->recevoir(0, 1, cle: self::CLE . "\n");
    }

    public function testLaPurgeSansDossierNeFaitRien(): void
    {
        self::assertSame(0, $this->tranches->purger($this->horloge->now()));
    }
}
