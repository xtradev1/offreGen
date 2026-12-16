<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Controleur\AffichesControleur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le suivi des affiches dans l'administration (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 6 ; D-0259, D-0262) :
 * le tableau par lieu, l'entonnoir d'un lieu, la frise d'un parcours. Un jeu de parcours fabriqué, chiffres comptés à la main.
 */
final class AffichesSuiviTest extends TestCase
{
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    private Jeu $jeu;
    /** @var array{rerat: int, comptoir: int} */
    private array $lieux;
    private int $fleury;

    /**
     * Comptoir du bâtiment : deux affiches ; trois scans : un anonyme arrêté à la page, un courriel, un compte abonné par
     * QR-facture avec une première offre. Matériaux Rérat : une affiche, aucun scan. Une affiche scannée avant sa remise.
     */
    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $horloge = new MockClock('2026-12-09 07:12:00', 'UTC');
        $c = Monde::conteneur($horloge);
        $c->affiches()->preparerLot(4, 'A4', $this->jeu->a);
        $requete = BaseDeTest::pdo()->query('SELECT code FROM affiche ORDER BY id');
        self::assertNotFalse($requete);
        $codes = array_values(array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN)));
        $quand = new \DateTimeImmutable('2026-12-08 08:00:00');
        $this->lieux = ['comptoir' => $c->depotAffiches()->creerLieu('Comptoir du bâtiment', 'Delémont', $this->jeu->a, $quand),
            'rerat' => $c->depotAffiches()->creerLieu('Matériaux Rérat', 'Porrentruy', $this->jeu->a, $quand)];
        $c->affiches()->remettre($codes[0], $this->lieux['comptoir'], null, null, $this->jeu->a);
        $c->affiches()->remettre($codes[1], $this->lieux['comptoir'], null, null, $this->jeu->a);
        $c->affiches()->remettre($codes[2], $this->lieux['rerat'], null, null, $this->jeu->a);
        $suivi = $c->depotParcours();

        // 1. Peinture Fleury : jusqu'à l'abonnement.
        $p1 = (string) $c->parcours()->ouvrir($codes[0], self::IPHONE);
        foreach (['page' => '+0 minutes', 'essai' => '+1 minute', 'micro' => '+0 minutes'] as $etape => $plus) {
            $horloge->modify($plus);
            $c->parcours()->noterEtape($p1, $etape);
        }
        $id1 = (int) BaseDeTest::ligne('SELECT MAX(id) AS id FROM parcours')['id'];
        $horloge->modify('+1 minute');
        $suivi->noterEtape($id1, 'dictee', '38 s', new \DateTimeImmutable($horloge->now()->format('Y-m-d H:i:s'), new \DateTimeZone('UTC')));
        $this->fleury = $this->jeu->b;
        BaseDeTest::pdo()->exec("UPDATE artisan SET entreprise = 'Peinture Fleury Sàrl' WHERE id = {$this->fleury}");
        $suivi->poserCourriel($id1, 'fleury@exemple.ch');
        $suivi->poserCompte($id1, $this->fleury);
        $suivi->noterEtape($id1, 'courriel', null, new \DateTimeImmutable('2026-12-09 07:16:00'));
        $suivi->noterEtape($id1, 'compte', null, new \DateTimeImmutable('2026-12-09 19:40:00'));
        BaseDeTest::pdo()->exec("UPDATE offre SET cree_le = '2026-12-10 08:05:00' WHERE artisan_id = {$this->fleury}");
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ({$this->fleury}, 'solo', 'mois', 4400, 'DICTA-TEST-0001', '2026-12-10 09:00:00', '2026-12-10', '2027-01-09', '2026-12-20', 'paye', '2026-12-11 10:00:00')");

        // 2. Un anonyme arrêté à la page ; 3. un courriel sans compte.
        $horloge->modify('+1 day');
        $p2 = (string) $c->parcours()->ouvrir($codes[0], self::IPHONE);
        $c->parcours()->noterEtape($p2, 'page');
        $p3 = (string) $c->parcours()->ouvrir($codes[1], self::IPHONE);
        $id3 = (int) BaseDeTest::ligne('SELECT MAX(id) AS id FROM parcours')['id'];
        $c->parcours()->noterEtape($p3, 'page');
        $suivi->noterEtape($id3, 'dictee', '52 s', new \DateTimeImmutable('2026-12-10 07:15:00'));
        $suivi->poserCourriel($id3, 'j.meier@exemple.ch');
        $suivi->noterEtape($id3, 'courriel', null, new \DateTimeImmutable('2026-12-10 07:17:00'));

        // 4. Une affiche scannée avant sa remise.
        $c->parcours()->ouvrir($codes[3], self::IPHONE);
    }

    private function administrateur(): Navigateur
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = NULL WHERE id = {$this->jeu->a}");
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        return $n;
    }

    private static function texte(string $html): string
    {
        $sansBalises = (string) preg_replace('/<[^>]+>/', ' ', str_replace(['&nbsp;', "\u{00A0}", '&#039;', '&rsquo;'], [' ', ' ', "'", '’'], $html));
        return (string) preg_replace('/\s+/', ' ', $sansBalises);
    }

    public function testLeTableauCompteChaqueEtapeParLieu(): void
    {
        $page = self::texte((string) $this->administrateur()->get('/admin/affiches')->getContent());
        // Lieu, affiches, scans, essais, courriels, comptes, abonnés (le tableau de l'ordinateur).
        self::assertStringContainsString('Comptoir du bâtiment Delémont 2 3 2 2 1 1', $page);
        self::assertStringContainsString('Matériaux Rérat Porrentruy 1 0 0 0 0 0', $page);
        self::assertStringContainsString('Pas encore remises 1 1 0 0 0 0', $page);
        self::assertStringContainsString('Total 4 4 2 2 1 1', $page);
    }

    public function testUnLieuMontreSonEntonnoirEtSesParcours(): void
    {
        $page = self::texte((string) $this->administrateur()->get('/admin/affiches/lieux/' . $this->lieux['comptoir'])->getContent());
        foreach (['Scan 3', 'Page de vente 3', 'Essai ouvert 1', 'Micro accordé 1', 'Dictée envoyée 2', 'Courriel donné 2', 'Compte créé 1', 'Première offre 1', 'Abonnement payé 1'] as $ligne) {
            self::assertStringContainsString($ligne, $page);
        }
        // Les parcours, les plus récents d'abord, à l'heure de Zurich : qui, jusqu'où, en combien de temps.
        self::assertMatchesRegularExpression('/10\.12 à 08:14 affiche \w{5} j\.meier@exemple\.ch Courriel donné 3 min/', $page);
        self::assertMatchesRegularExpression('/10\.12 à 08:14 affiche \w{5} Anonyme Page de vente /', $page);
        self::assertMatchesRegularExpression('/09\.12 à 08:12 affiche \w{5} Peinture Fleury Sàrl Abonnement payé 2 jours/', $page);
        self::assertSame(404, $this->administrateur()->get('/admin/affiches/lieux/999999')->getStatusCode());
    }

    public function testUnParcoursSeLitEtapeParEtapeAvecSesEcarts(): void
    {
        $id = (int) BaseDeTest::ligne('SELECT MIN(id) AS id FROM parcours')['id'];
        $page = self::texte((string) $this->administrateur()->get('/admin/affiches/parcours/' . $id)->getContent());
        self::assertStringContainsString('Peinture Fleury Sàrl', $page);
        self::assertStringContainsString('fleury@exemple.ch', $page);
        self::assertStringContainsString('Du scan à « Abonnement payé » : 2 jours.', $page);
        foreach (['Scan 09.12 à 08:12', 'Essai ouvert 09.12 à 08:13 + 1 min', 'Micro accordé 09.12 à 08:13 même minute', 'Dictée envoyée (38 s) 09.12 à 08:14 + 1 min',
            'Compte créé 09.12 à 20:40 + 12 h 24 min', 'Première offre 10.12 à 09:05', 'Abonnement payé 11.12 à 11:00 + 1 jour', 'Offre d\'essai affichée Pas encore'] as $ligne) {
            self::assertStringContainsString($ligne, $page);
        }
        self::assertSame(404, $this->administrateur()->get('/admin/affiches/parcours/999999')->getStatusCode());
    }

    public function testLaLigneAffichesNEstQueDansLePlusDeLAdministrateur(): void
    {
        self::assertStringContainsString('href="/admin/affiches"', (string) $this->administrateur()->get('/admin/plus')->getContent());
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = 'commercial' WHERE id = {$this->jeu->a}");
        $commercial = new Navigateur(Monde::conteneur());
        $commercial->connecter('a@exemple.ch');
        self::assertStringNotContainsString('href="/admin/affiches"', (string) $commercial->get('/admin/plus')->getContent());
        self::assertSame(404, $commercial->get('/admin/affiches/lieux/' . $this->lieux['comptoir'])->getStatusCode());
    }

    public function testLesDureesSeDisentCourt(): void
    {
        self::assertSame('même minute', AffichesControleur::duree('2026-12-09 07:12:00', '2026-12-09 07:12:40'));
        self::assertSame('4 min', AffichesControleur::duree('2026-12-09 07:12:00', '2026-12-09 07:16:00'));
        self::assertSame('2 h', AffichesControleur::duree('2026-12-09 07:12:00', '2026-12-09 09:12:00'));
        self::assertSame('12 h 28 min', AffichesControleur::duree('2026-12-09 07:12:00', '2026-12-09 19:40:00'));
        self::assertSame('1 jour', AffichesControleur::duree('2026-12-09 07:12:00', '2026-12-10 08:05:00'));
        self::assertSame('Anonyme', AffichesControleur::qui('Votre entreprise', null));
        self::assertSame('a@b.ch', AffichesControleur::qui('Votre entreprise', 'a@b.ch'));
    }
}
