<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Remettre une affiche (docs/plans/2026-12-11_affiches-qr/PLAN.md, lot 4 ; variante B, D-0262) : l'appareil photo d'un
 * membre de l'équipe ouvre l'écran de remise ; un toucher sur un lieu, « Annuler » dans les dix minutes.
 */
final class AffichesRemiseTest extends TestCase
{
    private Jeu $jeu;
    private string $code;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        Monde::conteneur()->affiches()->preparerLot(1, 'A4', $this->jeu->a);
        $this->code = (string) BaseDeTest::ligne('SELECT code FROM affiche')['code'];
    }

    private function membre(string $role): Navigateur
    {
        match ($role) {
            'administrateur' => BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = NULL WHERE id = {$this->jeu->a}"),
            'moderateur', 'commercial' => BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = '$role' WHERE id = {$this->jeu->a}"),
            default => BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = NULL WHERE id = {$this->jeu->a}"),
        };
        $n = new Navigateur(Monde::conteneur());
        if ($role !== 'personne') {
            $n->connecter('a@exemple.ch');
        }
        return $n;
    }

    public function testToutLEquipeVoitLEcranDeRemiseEnScannant(): void
    {
        foreach (['administrateur', 'moderateur', 'commercial'] as $role) {
            $n = $this->membre($role);
            foreach (['/A/' . $this->code, '/a/' . strtolower($this->code)] as $adresse) {
                $page = $n->get($adresse);
                self::assertSame(200, $page->getStatusCode(), "$role $adresse");
                $html = str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $page->getContent());
                self::assertStringContainsString('<h1>Affiche ' . $this->code . '</h1>', $html, $role);
                self::assertStringContainsString('Où la remettez-vous ?', $html, $role);
                self::assertStringContainsString('href="/a/' . $this->code . '?nouveau=1"', $html, $role);
            }
        }
        self::assertSame(0, BaseDeTest::compter('parcours'), 'le scan de l\'équipe ne compte pas');
    }

    public function testUnArtisanOuUnVisiteurPartentVersLaPageDeVente(): void
    {
        foreach (['artisan', 'personne'] as $role) {
            $reponse = $this->membre($role)->get('/A/' . $this->code);
            self::assertSame(302, $reponse->getStatusCode(), $role);
            self::assertStringStartsWith('/?p=', (string) $reponse->headers->get('Location'), $role);
        }
        // Sans jeton : le noyau refuse une route réservée (404) avant de regarder le jeton.
        self::assertSame(404, $this->membre('artisan')->post('/a/' . $this->code . '/remise', ['lieu' => '1'], avecJeton: false)->getStatusCode(), 'remettre : équipe seulement');
    }

    public function testUnCodeInconnuNExistePasPourLEquipe(): void
    {
        $n = $this->membre('commercial');
        $inconnu = $this->code === 'ZZZZZ' ? 'YYYYY' : 'ZZZZZ';
        self::assertSame(404, $n->get('/A/' . $inconnu)->getStatusCode());
        self::assertSame(404, $n->get('/A/K7F3O')->getStatusCode(), 'O n\'est pas un signe de code');
    }

    public function testUnNouveauLieuPuisUnToucherSurUnLieuConnu(): void
    {
        $n = $this->membre('commercial');
        $n->get('/a/' . $this->code . '?nouveau=1');
        $reponse = $n->post('/a/' . $this->code . '/remise', ['nom' => ' Comptoir du bâtiment ', 'localite' => 'Delémont']);
        self::assertSame(303, $reponse->getStatusCode());
        self::assertSame('/a/' . $this->code, $reponse->headers->get('Location'));
        $lieu = BaseDeTest::ligne('SELECT id, nom, localite, cree_par FROM affiche_lieu');
        self::assertSame(['Comptoir du bâtiment', 'Delémont', (string) $this->jeu->a], [$lieu['nom'], $lieu['localite'], (string) $lieu['cree_par']]);
        $page = str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $n->get('/a/' . $this->code)->getContent());
        self::assertStringContainsString('Remise à Comptoir du bâtiment.', $page);
        self::assertMatchesRegularExpression('#action="/a/' . $this->code . '/remise/\d+/annuler"#', $page);
        self::assertStringContainsString('Chez Comptoir du bâtiment, Delémont, depuis le', $page);

        // Un second lieu, connu : un toucher.
        $autre = Monde::conteneur()->depotAffiches()->creerLieu('Matériaux Rérat', 'Porrentruy', $this->jeu->a, new \DateTimeImmutable('2026-12-11 08:00:00'));
        $n->get('/a/' . $this->code);
        $n->post('/a/' . $this->code . '/remise', ['lieu' => (string) $autre]);
        self::assertSame(2, BaseDeTest::compter('affiche_remise'));
        self::assertStringContainsString('Chez Matériaux Rérat, Porrentruy', str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $n->get('/a/' . $this->code)->getContent()));

        // Le même lieu une seconde fois : rien de neuf, rien à annuler.
        $n->get('/a/' . $this->code);
        $n->post('/a/' . $this->code . '/remise', ['lieu' => (string) $autre]);
        self::assertSame(2, BaseDeTest::compter('affiche_remise'));
        $page = (string) $n->get('/a/' . $this->code)->getContent();
        self::assertStringContainsString('Déjà remise à Matériaux Rérat.', $page);
        self::assertStringNotContainsString('/annuler"', $page);
    }

    public function testUnLieuSansNomOuSansLocaliteEstRefuse(): void
    {
        $n = $this->membre('administrateur');
        foreach ([['', 'Delémont'], ['Comptoir', '  '], [str_repeat('x', 121), 'Delémont']] as [$nom, $localite]) {
            $n->get('/a/' . $this->code . '?nouveau=1');
            self::assertSame(422, $n->post('/a/' . $this->code . '/remise', ['nom' => $nom, 'localite' => $localite])->getStatusCode());
        }
        self::assertSame(0, BaseDeTest::compter('affiche_lieu'));
        self::assertSame(0, BaseDeTest::compter('affiche_remise'));
    }

    public function testAnnulerDefaitLaDerniereRemiseDansLesDixMinutes(): void
    {
        $n = $this->membre('commercial');
        $depot = Monde::conteneur()->depotAffiches();
        $quand = new \DateTimeImmutable('2026-12-11 08:00:00');
        $premier = $depot->creerLieu('Comptoir du bâtiment', 'Delémont', $this->jeu->a, $quand);
        $second = $depot->creerLieu('Brico Sorne', 'Bassecourt', $this->jeu->a, $quand);
        $n->get('/a/' . $this->code);
        $n->post('/a/' . $this->code . '/remise', ['lieu' => (string) $premier]);
        $n->get('/a/' . $this->code);
        $n->post('/a/' . $this->code . '/remise', ['lieu' => (string) $second]);
        $r1 = (int) BaseDeTest::ligne('SELECT MIN(id) AS id FROM affiche_remise')['id'];
        $r2 = (int) BaseDeTest::ligne('SELECT MAX(id) AS id FROM affiche_remise')['id'];

        // Une remise qui n'est plus la dernière ne s'annule pas.
        $n->get('/a/' . $this->code);
        $n->post("/a/{$this->code}/remise/$r1/annuler", []);
        self::assertSame(0, BaseDeTest::compter('affiche_remise', 'annulee_le IS NOT NULL'));
        // La dernière, oui : l'affiche revient au lieu d'avant.
        $n->get('/a/' . $this->code);
        $n->post("/a/{$this->code}/remise/$r2/annuler", []);
        self::assertSame(1, BaseDeTest::compter('affiche_remise', "annulee_le IS NOT NULL AND id = $r2"));
        self::assertStringContainsString('Chez Comptoir du bâtiment, Delémont', str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $n->get('/a/' . $this->code)->getContent()));
        // Après dix minutes, plus d'annulation.
        BaseDeTest::pdo()->exec("UPDATE affiche_remise SET remise_le = remise_le - INTERVAL 11 MINUTE WHERE id = $r1");
        $n->get('/a/' . $this->code);
        $n->post("/a/{$this->code}/remise/$r1/annuler", []);
        self::assertSame(0, BaseDeTest::compter('affiche_remise', "annulee_le IS NOT NULL AND id = $r1"));
        self::assertStringContainsString('Cette remise ne peut plus être annulée.', (string) $n->get('/a/' . $this->code)->getContent());
    }
}
