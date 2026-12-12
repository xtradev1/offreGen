<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les codes de promotion dans l'administration (registre D-0223, D-0318, D-0338) : la liste, « Nouveau code », la
 * modification, l'arrêt et son « Annuler ». Administrateur seulement.
 */
final class CodesPromoAdminTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-12 09:00:00', 'UTC');
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = 'administrateur' WHERE id = {$this->jeu->a}");
    }

    private function administrateur(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private static function lisible(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return array<string, mixed> */
    private static function code(string $nom): array
    {
        return BaseDeTest::ligne("SELECT * FROM code_promo WHERE code = '$nom'");
    }

    public function testLaListeVideDitCeQuiViendraEtPorteUnSeulBoutonPrincipal(): void
    {
        $n = $this->administrateur();
        $page = self::lisible((string) $n->get('/admin/codes')->getContent());
        self::assertStringContainsString('Aucun code pour l\'instant. Un code donne une réduction au client qui le tape avant de payer.', $page);
        self::assertStringNotContainsString('<table', $page);
        // Un bouton principal par largeur : dans l'en-tête sur PC, dans la barre du bas au téléphone.
        self::assertSame(2, substr_count($page, 'btn primary'));
        self::assertStringContainsString('<a class="btn primary pc-seul" href="/admin/codes/nouveau">Nouveau code</a>', $page);
        self::assertStringContainsString('<body class="admin rf">', $page, 'écran refait : sur l\'échelle');
        self::assertStringContainsString('/css/echelle-admin.css', $page);
        self::assertStringContainsString('href="/admin/codes"', (string) $n->get('/admin/plus')->getContent());
        self::assertStringNotContainsString('admin rf', (string) $n->get('/admin/plus')->getContent(), 'les autres écrans ne changent pas');
    }

    public function testCreerUnCodePuisLeLireDansLaListe(): void
    {
        $n = $this->administrateur();
        $formulaire = self::lisible((string) $n->get('/admin/codes/nouveau')->getContent());
        self::assertStringContainsString('<b>CHF 31.20</b> par mois pendant 3 mois, puis CHF 39.', $formulaire);
        self::assertStringContainsString('<b>CHF 378</b> la première année, puis CHF 420.', $formulaire);
        self::assertStringContainsString('value="2027-01-12"', $formulaire, 'un mois de validité proposé');

        $r = $n->post('/admin/codes', ['code' => ' noel ', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-01-06', 'cible' => 'tous']);
        self::assertSame(['303', '/admin/codes'], [(string) $r->getStatusCode(), $r->headers->get('Location')]);
        $c = self::code('NOEL');
        self::assertSame([20, 3, 10, 'tous', '2027-01-06', null], [(int) $c['mois_pourcent'], (int) $c['duree_mois'], (int) $c['an_pourcent'], $c['cible'], $c['fin'], $c['arrete_le']]);

        $liste = self::lisible((string) $n->get('/admin/codes')->getContent());
        self::assertStringContainsString('Code NOEL créé.', $liste);
        self::assertStringContainsString('1 code en cours', $liste);
        self::assertStringContainsString('<a href="/admin/codes/' . $c['id'] . '">NOEL</a></th> <td>20 % pendant 3 mois</td> <td>10 %</td> <td>Tous</td> <td>6 janvier 2027</td> <td class="n">0</td>', $liste);
        self::assertStringContainsString('<small>20 % pendant 3 mois · 10 % à l\'année</small> <small>Tous · jusqu\'au 6 janvier 2027 · 0 abonné</small>', $liste);
    }

    public function testLesErreursSeDisentSousLeurChampEtLaSaisieReste(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/codes/nouveau');
        $n->post('/admin/codes', ['code' => 'NOEL', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-01-06', 'cible' => 'tous']);
        $n->get('/admin/codes/nouveau');
        $r = $n->post('/admin/codes', ['code' => 'noel', 'mois' => '120', 'duree' => '3', 'an' => '10', 'fin' => '2027-01-06', 'cible' => 'tous']);
        self::assertSame(422, $r->getStatusCode());
        $page = self::lisible((string) $r->getContent());
        self::assertStringContainsString('value="NOEL" maxlength="20"', $page);
        self::assertStringContainsString('aria-invalid="true" aria-describedby="e-code"> <p class="champ-etat bad" id="e-code" role="alert">Ce code existe déjà.</p>', $page);
        self::assertStringContainsString('<p class="champ-etat bad" id="e-mois" role="alert">De 0 à 100.</p>', $page);
        self::assertStringContainsString("Le prix réduit s'affiche ici.", $page);
        self::assertStringNotContainsString('alerte bad', $page, "pas de message en tête : l'erreur est à son endroit");
        self::assertSame(1, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM code_promo')['n']);
    }

    public function testModifierUnCodeGardeSonNom(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/codes/nouveau');
        $n->post('/admin/codes', ['code' => 'NOEL', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-01-06', 'cible' => 'tous']);
        $id = (int) self::code('NOEL')['id'];
        $page = self::lisible((string) $n->get('/admin/codes/' . $id)->getContent());
        self::assertStringContainsString('<span class="libelle">Code</span><b>NOEL</b>', $page);
        self::assertStringNotContainsString('name="code"', $page);
        self::assertStringContainsString('>Enregistrer</button>', $page);

        $r = $n->post('/admin/codes/' . $id, ['code' => 'AUTRE', 'mois' => '25', 'duree' => '6', 'an' => '0', 'fin' => '2027-03-31', 'cible' => 'abonnes']);
        self::assertSame(303, $r->getStatusCode());
        $c = self::code('NOEL');
        self::assertSame([25, 6, 0, 'abonnes', '2027-03-31'], [(int) $c['mois_pourcent'], (int) $c['duree_mois'], (int) $c['an_pourcent'], $c['cible'], $c['fin']]);
        self::assertStringContainsString('Code NOEL modifié.', self::lisible((string) $n->get('/admin/codes')->getContent()));
        self::assertSame(404, $n->get('/admin/codes/999999')->getStatusCode());
    }

    public function testArreterUnCodePuisAnnuler(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/codes/nouveau');
        $n->post('/admin/codes', ['code' => 'NOEL', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-01-06', 'cible' => 'tous']);
        $id = (int) self::code('NOEL')['id'];
        $n->get('/admin/codes');
        self::assertSame(303, $n->post('/admin/codes/' . $id . '/arreter', [])->getStatusCode());
        self::assertSame('2026-12-12 09:00:00', self::code('NOEL')['arrete_le']);
        $liste = self::lisible((string) $n->get('/admin/codes')->getContent());
        self::assertStringContainsString('Aucun code en cours', $liste);
        self::assertStringContainsString('Terminé le 12 décembre', $liste);
        self::assertStringContainsString('action="/admin/codes/' . $id . '/rouvrir"', $liste);
        self::assertStringContainsString('<span>Code NOEL arrêté.</span><button type="submit">Annuler</button>', $liste);
        self::assertStringNotContainsString('/arreter', $liste, 'un code terminé ne s\'arrête plus');

        $n->post('/admin/codes/' . $id . '/rouvrir', []);
        self::assertNull(self::code('NOEL')['arrete_le']);
        self::assertStringContainsString('1 code en cours', self::lisible((string) $n->get('/admin/codes')->getContent()));
    }

    public function testLesCodesSontReservesALAdministrateur(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = 'commercial' WHERE id = {$this->jeu->a}");
        $commercial = new Navigateur(Monde::conteneur($this->horloge));
        $commercial->connecter('a@exemple.ch');
        self::assertStringNotContainsString('href="/admin/codes"', (string) $commercial->get('/admin/plus')->getContent());
        self::assertSame(404, $commercial->get('/admin/codes')->getStatusCode());
        self::assertSame(404, $commercial->get('/admin/codes/nouveau')->getStatusCode());
        $commercial->get('/admin/plus');
        self::assertSame(404, $commercial->post('/admin/codes', ['code' => 'PIRATE', 'mois' => '100', 'duree' => '24', 'an' => '100', 'fin' => '2027-12-31', 'cible' => 'tous'])->getStatusCode());
        self::assertSame(0, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM code_promo')['n']);
    }
}
