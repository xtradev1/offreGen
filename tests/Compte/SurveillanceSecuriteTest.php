<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\SurveillanceSecurite;
use OffreGen\Donnees\DepotSurveillance;
use OffreGen\Systeme\Messagerie;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Surveillance de sécurité (D-0420, D-0421) : un courriel quand un seuil est franchi dans l'heure, rien sinon. */
final class SurveillanceSecuriteTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    /** @var list<array{string, string, string}> */
    public array $partis = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-15 12:00:00', 'UTC');
        $this->partis = [];
    }

    private function surveillance(string $destinataire = 'xavier@exemple.ch'): SurveillanceSecurite
    {
        $test = $this;
        $messagerie = new class ($test) implements Messagerie {
            public function __construct(private readonly SurveillanceSecuriteTest $test)
            {
            }

            public function envoyer(string $destinataire, string $sujet, string $texte): void
            {
                $this->test->partis[] = [$destinataire, $sujet, $texte];
            }
        };
        return new SurveillanceSecurite(new DepotSurveillance($this->jeu->base), $messagerie, $this->horloge, $destinataire, 'https://exemple.test');
    }

    private function echecs(int $nombre, string $courriel, string $reseau, string $quand = '2026-12-15 11:30:00'): void
    {
        for ($i = 0; $i < $nombre; $i++) {
            $ip = str_contains($reseau, '%d') ? sprintf($reseau, $i) : $reseau;
            $adresse = str_contains($courriel, '%d') ? sprintf($courriel, $i) : $courriel;
            BaseDeTest::pdo()->exec("INSERT INTO journal_connexion (artisan_id, courriel_essaye, ip, ip_bloc, reussi, quand) VALUES (NULL, '$adresse', '$ip', '$ip', 0, '$quand')");
        }
    }

    public function testSousLesSeuilsRienNePart(): void
    {
        $this->echecs(19, 'a@exemple.ch', '198.51.100.%d');
        BaseDeTest::pdo()->exec("INSERT INTO journal_securite (artisan_id, genre, detail, ip, quand) VALUES ({$this->jeu->a}, 'acces_refuse', 'GET admin', '203.0.113.7', '2026-12-15 11:10:00')");
        self::assertSame(0, $this->surveillance()->surveiller());
        self::assertSame([], $this->partis);
    }

    public function testUnCompteViseParVingtEchecsPrevient(): void
    {
        $this->echecs(20, 'a@exemple.ch', '198.51.100.%d');
        self::assertSame(1, $this->surveillance()->surveiller());
        self::assertCount(1, $this->partis);
        [$a, $objet, $texte] = $this->partis[0];
        self::assertSame(['xavier@exemple.ch', 'Alerte de sécurité Dicta'], [$a, $objet]);
        self::assertStringContainsString('Compte fermé une heure : 20 échecs de connexion sur a@exemple.ch, depuis 20 réseau(x).', $texte);
    }

    public function testUnReseauBruyantEtLeSiteEntierPreviennentDansLeMemeCourriel(): void
    {
        $this->echecs(50, 'inconnu%d@exemple.ch', '203.0.113.7');
        $constats = $this->surveillance()->constats();
        self::assertCount(2, $constats);
        self::assertStringContainsString('Réseau fermé : 50 échecs de connexion depuis 203.0.113.7, sur 50 compte(s).', $constats[0]);
        self::assertStringContainsString('Échecs de connexion sur tout le site : 50 en une heure', $constats[1]);
        self::assertSame(2, $this->surveillance()->surveiller());
        self::assertCount(1, $this->partis, 'Un seul courriel pour tous les seuils de l\'heure.');
    }

    public function testCeQuiDateDePlusDUneHeureNeComptePlus(): void
    {
        $this->echecs(30, 'a@exemple.ch', '198.51.100.%d', '2026-12-15 10:59:59');
        self::assertSame([], $this->surveillance()->constats());
    }

    public function testCinqAccesRefusesEtUnImportEpuisePreviennentAvecLeCompte(): void
    {
        for ($i = 0; $i < 5; $i++) {
            BaseDeTest::pdo()->exec("INSERT INTO journal_securite (artisan_id, genre, detail, ip, quand) VALUES ({$this->jeu->a}, 'acces_refuse', 'GET admin', '203.0.113.7', '2026-12-15 11:10:00')");
        }
        BaseDeTest::pdo()->exec("INSERT INTO journal_securite (artisan_id, genre, detail, ip, quand) VALUES ({$this->jeu->b}, 'import_epuise', '12', '203.0.113.7', '2026-12-15 11:20:00')");
        $constats = $this->surveillance()->constats();
        self::assertSame([
            'Accès refusés : a@exemple.ch a demandé 5 fois une page qui lui est fermée (GET admin).',
            'Import du catalogue : b@exemple.ch a épuisé les lectures d\'un import.',
        ], $constats);
    }

    public function testLePalierDeLEssaiPrevientDansLHeureOuIlEstFranchiPuisSeTait(): void
    {
        $valeurs = [];
        for ($i = 0; $i < 150; $i++) {
            $quand = $i < 149 ? '2026-12-15 08:00:00' : '2026-12-15 11:45:00';
            $valeurs[] = "(REPEAT('a', 64), REPEAT('b', 64), '$quand', '$quand')";
        }
        BaseDeTest::pdo()->exec('INSERT INTO essai_site (navigateur, ip, cree_le, metier_le) VALUES ' . implode(', ', $valeurs));
        self::assertSame(["Essai sans compte : 150 offres d'essai en 24 heures, soit 50 % du plafond (300). Le plafond se règle par ESSAIS_PAR_JOUR dans le .env du site, sans déploiement."],
            $this->surveillance()->constats());
        $this->horloge->modify('+1 hour');
        self::assertSame([], $this->surveillance()->constats());
    }

    public function testSansDestinataireRienNePart(): void
    {
        $this->echecs(20, 'a@exemple.ch', '198.51.100.%d');
        self::assertSame(1, $this->surveillance('')->surveiller());
        self::assertSame([], $this->partis);
    }
}
