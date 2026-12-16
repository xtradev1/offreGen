<?php

declare(strict_types=1);

namespace OffreGen\Tests\Affiche;

use OffreGen\Affiche\Parcours;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Le parcours d'une visite venue d'une affiche (docs/plans/2026-12-11_affiches-qr/PLAN.md, lots 5 et 7). */
final class ParcoursTest extends TestCase
{
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private Jeu $jeu;
    private MockClock $horloge;
    private Conteneur $c;
    private string $code;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-11 07:00:00', 'UTC');
        $this->c = Monde::conteneur($this->horloge);
        $this->c->affiches()->preparerLot(1, 'A4', $this->jeu->a);
        $this->code = (string) BaseDeTest::ligne('SELECT code FROM affiche')['code'];
    }

    public function testLesApercusDeLiensEtLesRobotsNOuvrentRien(): void
    {
        foreach (['WhatsApp/2.24.1 A', 'facebookexternalhit/1.1 Facebot Twitterbot/1.0', 'Slackbot-LinkExpanding 1.0', 'Googlebot/2.1', 'curl/8.5.0', 'TelegramBot (like TwitterBot)'] as $robot) {
            self::assertTrue(Parcours::estRobot($robot), $robot);
            self::assertNull($this->c->parcours()->ouvrir($this->code, $robot), $robot);
        }
        foreach ([self::IPHONE, 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36', 'Mozilla/5.0 HeadlessChrome/131.0'] as $personne) {
            self::assertFalse(Parcours::estRobot($personne), $personne);
        }
        self::assertSame(0, BaseDeTest::compter('parcours'));
    }

    public function testUnScanOuvreUnParcoursAuLieuDuMoment(): void
    {
        $lieu = $this->c->depotAffiches()->creerLieu('Matériaux Rérat', 'Porrentruy', $this->jeu->a, new \DateTimeImmutable('2026-12-11 06:00:00'));
        $this->c->affiches()->remettre($this->code, $lieu, null, null, $this->jeu->a);
        $jeton = $this->c->parcours()->ouvrir($this->code, self::IPHONE);
        self::assertNotNull($jeton);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $jeton);
        $p = BaseDeTest::ligne('SELECT jeton, lieu_id, commence_le FROM parcours');
        self::assertSame(hash('sha256', $jeton), $p['jeton'], 'seule l\'empreinte est en base');
        self::assertSame((string) $lieu, (string) $p['lieu_id']);
        self::assertSame(1, BaseDeTest::compter('parcours_etape'));
        self::assertSame('scan', BaseDeTest::ligne('SELECT etape FROM parcours_etape')['etape']);
        self::assertNull($this->c->parcours()->ouvrir('ZZZZZ' === $this->code ? 'YYYYY' : 'ZZZZZ', self::IPHONE), 'code inconnu');
    }

    public function testUneEtapeNeSeNoteQuUneFoisEtSeulementLeJourDuScan(): void
    {
        $jeton = (string) $this->c->parcours()->ouvrir($this->code, self::IPHONE);
        $this->horloge->modify('+1 minute');
        $this->c->parcours()->noterEtape($jeton, 'essai');
        $this->horloge->modify('+5 minutes');
        $this->c->parcours()->noterEtape($jeton, 'essai');
        self::assertSame(1, BaseDeTest::compter('parcours_etape', "etape = 'essai'"));
        self::assertSame('2026-12-11 07:01:00', BaseDeTest::ligne("SELECT le FROM parcours_etape WHERE etape = 'essai'")['le'], 'la première fois compte');
        // Hors liste, mal formé, inconnu : rien.
        $this->c->parcours()->noterEtape($jeton, 'compte');
        $this->c->parcours()->noterEtape('pas-un-jeton', 'page');
        $this->c->parcours()->noterEtape(str_repeat('A', 43), 'page');
        self::assertSame(2, BaseDeTest::compter('parcours_etape'));
        // Le lendemain, le jeton ne vaut plus rien.
        $this->horloge->modify('+25 hours');
        $this->c->parcours()->noterEtape($jeton, 'offre');
        self::assertSame(0, BaseDeTest::compter('parcours_etape', "etape = 'offre'"));
    }

    public function testUnParcoursSansComptePartDouzeMoisApresSonScan(): void
    {
        $ancien = (string) $this->c->parcours()->ouvrir($this->code, self::IPHONE);
        BaseDeTest::pdo()->exec("UPDATE parcours SET artisan_id = {$this->jeu->b} WHERE jeton = '" . hash('sha256', $ancien) . "'");
        $this->c->parcours()->ouvrir($this->code, self::IPHONE);
        $this->horloge->modify('+12 months +1 day');
        $recent = (string) $this->c->parcours()->ouvrir($this->code, self::IPHONE);
        self::assertSame(1, $this->c->parcours()->purger());
        self::assertSame(2, BaseDeTest::compter('parcours'), 'le parcours d\'un compte reste, le récent aussi');
        self::assertSame(1, BaseDeTest::compter('parcours', "jeton = '" . hash('sha256', $recent) . "'"));
        self::assertSame(1, BaseDeTest::compter('parcours', "artisan_id = {$this->jeu->b}"));
    }
}
