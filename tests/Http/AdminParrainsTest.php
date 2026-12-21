<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * La liste « Parrains » de l'administration (docs/plans/2026-12-19_parrainage/PLAN.md, lot 9 ; maquette validée le
 * 21 décembre 2026, D-0536 ; D-0529) : chaque parrain avec son code, ses filleuls inscrits et payants, ses mois à venir
 * et pris, ses rabais ; la recherche par paliers ; « Arrêter » un code, avec « Annuler ». Administrateur seulement.
 * A est l'administrateur, B un parrain.
 */
final class AdminParrainsTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private int $numero = 300;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        // Jeu ne vide pas les codes de promotion : un code laissé par un autre test passerait avant un code de parrainage.
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
        $this->horloge = new MockClock('2027-01-15 09:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = 'administrateur' WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'KRCH42' WHERE id = {$this->jeu->b}");
    }

    private function administrateur(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private static function lisible(string $html): string
    {
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
    }

    private function compte(string $nom, ?string $code = null): int
    {
        $id = (new DepotArtisans($this->jeu->base))->creer($nom . '@exemple.ch', 'x', 'Entreprise ' . strtoupper($nom), false, null, $this->jeu->maintenant);
        if ($code !== null) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = '$code' WHERE id = $id");
        }
        return $id;
    }

    /** Un filleul de ce parrain. $etat : attente, confirme (mois à venir) ou pris (mois déjà pris, 19.50). */
    private function filleul(string $nom, int $parrain, string $etat, bool $regarder = false): void
    {
        $id = $this->compte($nom);
        $numero = 'DICTA-TEST-' . ++$this->numero;
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen)
            VALUES ($id, 'solo', 'mois', 3900, '$numero', '2026-12-01 09:00:00', '2027-01-01', '2027-02-01', '2026-12-06', 'paye', '2026-12-01 09:05:00', 'payrexx')");
        $ab = (int) BaseDeTest::pdo()->lastInsertId();
        $confirme = $etat === 'attente' ? 'NULL' : "'2027-01-02 09:00:00'";
        $pris = $etat === 'pris' ? "'2027-01-10 09:00:00', 1950" : 'NULL, NULL';
        BaseDeTest::pdo()->exec("INSERT INTO parrainage (filleul_id, parrain_id, nature, code, abonnement_id, paye_le, confirme_le, pris_le, pris_centimes, regarder)
            VALUES ($id, $parrain, 'parrain', 'KRCH42', $ab, '2026-12-01 09:05:00', $confirme, $pris, " . ($regarder ? 1 : 0) . ')');
    }

    /** Un code de promotion passe avant un code de parrainage à la saisie : il ne peut pas porter le nom d'un code de parrainage. */
    public function testUnCodeDePromotionNePrendPasLeNomDUnCodeDeParrainage(): void
    {
        $n = $this->administrateur();
        $n->get('/admin/codes/nouveau');
        $r = $n->post('/admin/codes', ['code' => 'krch42', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-02-06', 'cible' => 'tous']);
        self::assertSame(422, $r->getStatusCode());
        self::assertStringContainsString('Ce code existe déjà.', self::lisible((string) $r->getContent()));
        self::assertSame(0, BaseDeTest::compter('code_promo', "code = 'KRCH42'"));
        // Témoin : un autre nom se crée.
        self::assertSame(303, $n->post('/admin/codes', ['code' => 'KRCH43', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '2027-02-06', 'cible' => 'tous'])->getStatusCode());
    }

    public function testLaListeVideDitCeQuiViendra(): void
    {
        $n = $this->administrateur();
        $html = (string) $n->get('/admin/parrains')->getContent();
        self::assertStringContainsString("Aucun parrain pour l'instant. Un parrain paraît ici dès qu'un compte s'abonne avec son code.", self::lisible($html));
        self::assertStringNotContainsString('<table', $html);
        self::assertStringNotContainsString('btn primary', $html, 'aucune création ici : aucun bouton principal');
        self::assertStringContainsString('<body class="admin rf">', $html, 'écran sur l\'échelle');
        self::assertStringContainsString('href="/admin/parrains"', (string) $n->get('/admin/plus')->getContent());
    }

    public function testLesColonnesLeFiltreEtLaMarque(): void
    {
        foreach (['c' => 'pris', 'd' => 'pris', 'e' => 'pris', 'f' => 'confirme', 'g' => 'confirme', 'h' => 'attente'] as $nom => $etat) {
            $this->filleul($nom, $this->jeu->b, $etat, $nom === 'g');
        }
        $autre = $this->compte('z', 'PEHN7K');
        $this->filleul('y', $autre, 'confirme');
        $n = $this->administrateur();
        $page = self::lisible((string) $n->get('/admin/parrains')->getContent());
        self::assertStringContainsString('2 parrains · 6 filleuls payants', $page);
        // Parrain, code, inscrits, payants, mois à venir, mois pris, rabais en francs.
        self::assertStringContainsString('Entreprise B À regarder : même moyen de paiement qu\'un filleul KRCH42 6 5 2 3 58.50', $page);
        self::assertStringContainsString('Entreprise Z PEHN7K 1 1 1 0 0.00', $page);
        self::assertLessThan(strpos($page, 'Entreprise Z'), strpos($page, 'Entreprise B'), 'le plus de filleuls payants en tête');

        $cinq = self::lisible((string) $n->get('/admin/parrains?min=5')->getContent());
        self::assertStringContainsString('Entreprise B', $cinq);
        self::assertStringNotContainsString('Entreprise Z', $cinq);
        self::assertStringContainsString('Aucun parrain à ce niveau.', self::lisible((string) $n->get('/admin/parrains?min=10')->getContent()));
        // Un palier inconnu vaut « Tous ».
        self::assertStringContainsString('Entreprise Z', self::lisible((string) $n->get('/admin/parrains?min=7')->getContent()));
    }

    public function testArreterUnCodePuisAnnuler(): void
    {
        $this->filleul('c', $this->jeu->b, 'confirme');
        $n = $this->administrateur();
        $n->get('/admin/parrains');
        self::assertSame(303, $n->post('/admin/parrains/' . $this->jeu->b . '/arreter', [])->getStatusCode());
        self::assertSame('2027-01-15 09:00:00', BaseDeTest::ligne("SELECT code_parrainage_arrete_le FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage_arrete_le']);
        self::assertSame(1, BaseDeTest::compter('journal_admin', "geste = 'code_parrainage_arrete' AND artisan_id = {$this->jeu->b}"));
        $html = (string) $n->get('/admin/parrains')->getContent();
        $liste = self::lisible($html);
        self::assertStringContainsString('Code arrêté', $liste);
        self::assertStringContainsString('Code KRCH42 arrêté. Annuler', $liste);
        self::assertStringContainsString('action="/admin/parrains/' . $this->jeu->b . '/rouvrir"', $html);
        self::assertStringNotContainsString('/arreter', $html, 'un code arrêté ne s\'arrête plus');

        $n->post('/admin/parrains/' . $this->jeu->b . '/rouvrir', []);
        self::assertNull(BaseDeTest::ligne("SELECT code_parrainage_arrete_le FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage_arrete_le']);
        self::assertStringContainsString('/arreter', (string) $n->get('/admin/parrains')->getContent());
    }

    public function testReserveALAdministrateur(): void
    {
        foreach (['commercial', 'moderateur'] as $role) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = '$role' WHERE id = {$this->jeu->a}");
            $n = new Navigateur(Monde::conteneur($this->horloge));
            $n->connecter('a@exemple.ch');
            self::assertStringNotContainsString('href="/admin/parrains"', (string) $n->get('/admin/plus')->getContent(), $role);
            self::assertSame(404, $n->get('/admin/parrains')->getStatusCode(), $role);
            $n->get('/admin/plus');
            self::assertSame(404, $n->post('/admin/parrains/' . $this->jeu->b . '/arreter', [])->getStatusCode(), $role);
        }
        self::assertNull(BaseDeTest::ligne("SELECT code_parrainage_arrete_le FROM artisan WHERE id = {$this->jeu->b}")['code_parrainage_arrete_le']);
    }
}
