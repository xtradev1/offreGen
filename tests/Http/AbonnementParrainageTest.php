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
 * Le code de parrainage vu du filleul (docs/plans/2026-12-19_parrainage/PLAN.md, lot 3 ; SPEC P2 à P4, P10, P11 ;
 * registre D-0506, D-0527, D-0528, D-0536, D-0537) : le champ toujours visible, le code d'un confrère ou d'un
 * commercial, les codes refusés, le prix réduit payé une fois puis le prix normal. A est le filleul, B le parrain.
 * Paiement en mode simulé : rien ne sort.
 */
final class AbonnementParrainageTest extends TestCase
{
    private const CODE_B = 'KRCH42';

    private Jeu $jeu;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-21 09:00:00', 'UTC');
        $pdo = BaseDeTest::pdo();
        $pdo->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        $pdo->exec("UPDATE artisan SET code_parrainage = '" . self::CODE_B . "' WHERE id = {$this->jeu->b}");
        $pdo->exec('DELETE FROM code_promo');
        $pdo->exec("INSERT INTO code_promo (code, mois_pourcent, duree_mois, an_pourcent, cible, fin, cree_le) VALUES ('NOEL', 20, 2, 10, 'tous', '2027-01-06', '2026-12-01 08:00:00')");
    }

    private static function lisible(string $html): string
    {
        // Le texte seul, comme il se lit : sans balises, espaces ramenés à un.
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
    }

    private function connecte(string $courriel = 'a@exemple.ch'): Navigateur
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule']));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    private function fenetre(Navigateur $n, string $suite = ''): string
    {
        $r = $n->get('/abonnement/nouveau' . $suite);
        self::assertSame(200, $r->getStatusCode());
        return self::lisible((string) $r->getContent());
    }

    /** @return array<string, mixed> */
    private function abonnement(int $artisan): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = $artisan ORDER BY id DESC LIMIT 1");
    }

    /** S'abonne avec ce code et paie : la page simulée de l'abonnement. */
    private function payer(Navigateur $n, string $rythme, string $code): void
    {
        $n->get('/abonnement/nouveau');
        $r = $n->post('/abonnement', ['rythme' => $rythme, 'code' => $code]);
        self::assertSame(303, $r->getStatusCode());
        $page = (string) $r->headers->get('Location');
        self::assertMatchesRegularExpression('#^/payrexx/simule/DICTA-2026-\d{4}$#', $page);
        $n->get($page);
        self::assertSame('/abonnement/retour?payrexx=paye', $n->post($page, ['issue' => 'accepte'])->headers->get('Location'));
    }

    public function testLeChampDuCodeEstToujoursVisible(): void
    {
        $page = $this->fenetre($this->connecte());
        self::assertStringContainsString('Code de parrainage ou de réduction', $page);
        self::assertStringNotContainsString("J'ai un code", $page);
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $page);
    }

    public function testLeCodeDUnConfrereDonneLaMoitieDuPremierMoisPuisLePrixNormal(): void
    {
        $n = $this->connecte();
        $page = $this->fenetre($n, '?rythme=mois&code=krch42');
        self::assertStringContainsString('CHF 19.50 le premier mois Puis CHF 39', $page);
        self::assertStringContainsString('Entreprise B verra que vous avez utilisé son code.', $page);
        self::assertStringContainsString("S'abonner · CHF 19.50 Carte ou TWINT", $page);

        $r = $n->post('/abonnement', ['rythme' => 'mois', 'code' => self::CODE_B]);
        self::assertSame(303, $r->getStatusCode());
        $ab = $this->abonnement($this->jeu->a);
        self::assertSame([1950, 3900, 1, null, $this->jeu->b, 'parrain'],
            [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant'], $ab['code_promo_id'], (int) $ab['parrain_id'], $ab['parrain_nature']]);
        self::assertSame(0, BaseDeTest::compter('parrainage', '1'));

        $page = (string) $r->headers->get('Location');
        $n->get($page);
        $n->post($page, ['issue' => 'accepte']);
        $ab = $this->abonnement($this->jeu->a);
        self::assertSame(['paye', 3900, null, 0], [$ab['statut'], (int) $ab['montant_centimes'], $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);
        // La facture garde le prix normal, le code du parrain et la nature du rabais (lot 4).
        $facture = BaseDeTest::ligne("SELECT * FROM paiement_abonnement WHERE abonnement_id = {$ab['id']}");
        self::assertSame([1950, 3900, self::CODE_B, 'filleul', null],
            [(int) $facture['montant_centimes'], (int) $facture['prix_normal_centimes'], $facture['code_promo'], $facture['parrainage'], $facture['remise_pourcent']]);
        $pdf = $n->get('/abonnement/paiements/' . $facture['id'] . '/facture.pdf');
        self::assertSame([200, 'application/pdf'], [$pdf->getStatusCode(), $pdf->headers->get('Content-Type')]);
        self::assertStringContainsString('Parrainage, code ' . self::CODE_B . ', premier mois à moitié prix',
            str_replace("\u{00A0}", ' ', \OffreGen\Tests\Outils\TextePdf::pages((string) $pdf->getContent())[0]));
        $p = BaseDeTest::ligne('SELECT * FROM parrainage');
        self::assertSame([$this->jeu->a, $this->jeu->b, 'parrain', self::CODE_B, (int) $ab['id'], null, null],
            [(int) $p['filleul_id'], (int) $p['parrain_id'], $p['nature'], $p['code'], (int) $p['abonnement_id'], $p['confirme_le'], $p['pose_abonnement_id']]);
    }

    public function testALAnneeUnMoisEstOffert(): void
    {
        $n = $this->connecte();
        $page = $this->fenetre($n, '?rythme=an&code=' . self::CODE_B);
        self::assertStringContainsString('CHF 385 la première année Puis CHF 420 par an', $page);
        $this->payer($n, 'an', self::CODE_B);
        $ab = $this->abonnement($this->jeu->a);
        self::assertSame(['an', 42000, null], [$ab['rythme'], (int) $ab['montant_centimes'], $ab['prix_normal_centimes']]);
        self::assertSame(38500, (int) BaseDeTest::ligne("SELECT montant_centimes FROM paiement_abonnement WHERE abonnement_id = {$ab['id']}")['montant_centimes']);
        self::assertSame(1, BaseDeTest::compter('parrainage', "filleul_id = {$this->jeu->a}"));
    }

    public function testSonPropreCodeUnCodeInconnuEtUnCodeArreteSontNonValables(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'PEHN7K' WHERE id = {$this->jeu->a}");
        $n = $this->connecte();
        foreach (['PEHN7K', 'ZZZZZZ', 'INCONNU-2026'] as $code) {
            $page = $this->fenetre($n, '?code=' . $code);
            self::assertStringContainsString('Code non valable.', $page, $code);
            self::assertStringContainsString("S'abonner · CHF 39 / mois", $page, $code);
            self::assertSame(422, $n->post('/abonnement', ['rythme' => 'mois', 'code' => $code])->getStatusCode(), $code);
        }
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage_arrete_le = '2026-12-20 08:00:00' WHERE id = {$this->jeu->b}");
        self::assertStringContainsString('Code non valable.', $this->fenetre($n, '?code=' . self::CODE_B));
        self::assertSame(422, $n->post('/abonnement', ['rythme' => 'mois', 'code' => self::CODE_B])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
    }

    /** SPEC P2 : le filleul est un compte qui n'a jamais payé d'abonnement. */
    public function testUnCompteQuiADejaPayeNEstPasFilleul(): void
    {
        // Un abonnement payé par QR-facture, fini depuis octobre : le compte est de nouveau gratuit, il a déjà payé.
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen)
            VALUES ({$this->jeu->a}, 'solo', 'mois', 3900, 'DICTA-2026-0900', '2026-09-01 08:00:00', '2026-09-01', '2026-10-01', '2026-09-06', 'paye', '2026-09-01 08:05:00', 'qr')");
        $n = $this->connecte();
        self::assertStringContainsString('Code non valable.', $this->fenetre($n, '?code=' . self::CODE_B));
        self::assertSame(422, $n->post('/abonnement', ['rythme' => 'mois', 'code' => self::CODE_B])->getStatusCode());
    }

    /** D-0528 : le code d'un commercial donne l'avantage au filleul ; la nature du parrainage le dit. */
    public function testLeCodeDUnCommercialDonneLAvantageAuFilleul(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->b}");
        $n = $this->connecte();
        $page = $this->fenetre($n, '?code=' . self::CODE_B);
        self::assertStringContainsString('Code de Entreprise B appliqué.', $page);
        self::assertStringContainsString('CHF 19.50 le premier mois', $page);
        $this->payer($n, 'mois', self::CODE_B);
        self::assertSame('commercial', BaseDeTest::ligne('SELECT nature FROM parrainage')['nature']);
    }

    /** D-0538 : un compte amené par un commercial a le même avantage, son code est déjà rempli ; aucun autre parrain. */
    public function testUnCompteAmeneParUnCommercialALeCodeDejaRempli(): void
    {
        $c = (new DepotArtisans($this->jeu->base))->creer('c@exemple.ch', (string) password_hash('x', PASSWORD_BCRYPT), 'Entreprise C', false, null, $this->jeu->maintenant);
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'PEHN7K' WHERE id = $c");
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->b}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET apporte_par = {$this->jeu->b} WHERE id = {$this->jeu->a}");
        $n = $this->connecte();
        $page = $this->fenetre($n);
        self::assertStringContainsString('value="' . self::CODE_B . '"', (string) $n->get('/abonnement/nouveau')->getContent());
        self::assertStringContainsString('CHF 19.50 le premier mois', $page);
        self::assertStringContainsString('Code de Entreprise B appliqué.', $page);
        // « Retirer » : le champ revient vide, au prix normal.
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $this->fenetre($n, '?rythme=mois&saisir=1'));
        // Une seule origine par compte (SPEC P10) : le code d'un autre parrain est refusé.
        self::assertStringContainsString('Code non valable.', $this->fenetre($n, '?code=PEHN7K'));
    }

    public function testUnCodeDePromotionResteUnCodeDePromotion(): void
    {
        $n = $this->connecte();
        $page = $this->fenetre($n, '?rythme=mois&code=NOEL');
        self::assertStringContainsString('CHF 31.20', $page);
        self::assertStringContainsString('Code appliqué.', $page);
        $this->payer($n, 'mois', 'NOEL');
        $ab = $this->abonnement($this->jeu->a);
        self::assertSame([null, null], [$ab['parrain_id'], $ab['parrain_nature']]);
        self::assertSame(0, BaseDeTest::compter('parrainage', '1'));
    }

    /**
     * SPEC P13, PLAN lot 11 : dix codes non valables en une heure ferment la saisie du compte, même pour un code juste ;
     * une heure plus tard, elle rouvre. Deviner un code révélerait le nom d'une entreprise cliente.
     */
    public function testDixCodesFauxFermentLaSaisiePourUneHeure(): void
    {
        $n = $this->connecte();
        for ($i = 0; $i < 10; $i++) {
            self::assertStringContainsString('Code non valable.', $this->fenetre($n, '?code=ZZZZZ' . chr(65 + $i)), "essai $i");
        }
        self::assertSame(10, BaseDeTest::compter('parrainage_essai', "artisan_id = {$this->jeu->a}"));
        $ferme = $this->fenetre($n, '?code=' . self::CODE_B);
        self::assertStringContainsString("Trop d'essais. Réessayez dans une heure.", $ferme);
        self::assertStringNotContainsString('Entreprise B', $ferme, 'un code juste ne se révèle plus');
        self::assertStringContainsString("S'abonner · CHF 39 / mois", $ferme);
        self::assertSame(429, $n->post('/abonnement', ['rythme' => 'mois', 'code' => self::CODE_B])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
        self::assertSame(10, BaseDeTest::compter('parrainage_essai', "artisan_id = {$this->jeu->a}"), 'une saisie fermée ne compte plus');

        // Une heure plus tard, la saisie rouvre.
        $this->horloge->modify('2026-12-21 10:01:00');
        self::assertStringContainsString('Entreprise B verra que vous avez utilisé son code.', $this->fenetre($n, '?code=' . self::CODE_B));
    }

    /** Trente codes non valables en une heure depuis la même adresse ferment la saisie pour cette adresse, quel que soit le compte. */
    public function testTrenteCodesFauxFermentLaSaisiePourLAdresse(): void
    {
        $depot = new DepotArtisans($this->jeu->base);
        $comptes = ['a@exemple.ch', 'b@exemple.ch'];
        foreach (['c', 'd'] as $nom) {
            $id = $depot->creer($nom . '@exemple.ch', (string) password_hash(Jeu::MOT_DE_PASSE, PASSWORD_ARGON2ID), 'Entreprise ' . strtoupper($nom), false, null, $this->jeu->maintenant);
            BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5, reglages_faits_le = '2026-11-01 08:00:00' WHERE id = $id");
            $comptes[] = $nom . '@exemple.ch';
        }
        foreach (array_slice($comptes, 0, 3) as $courriel) {
            $n = $this->connecte($courriel);
            for ($i = 0; $i < 10; $i++) {
                $this->fenetre($n, '?code=ZZZZZ' . chr(65 + $i));
            }
        }
        self::assertStringContainsString("Trop d'essais. Réessayez dans une heure.", $this->fenetre($this->connecte('d@exemple.ch'), '?code=ZZZZZZ'));
        // Depuis une autre adresse, le même compte saisit encore.
        $ailleurs = new Navigateur(Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule']), '203.0.113.9');
        self::assertSame(303, $ailleurs->connecter('d@exemple.ch')->getStatusCode());
        self::assertStringContainsString('Code non valable.', $this->fenetre($ailleurs, '?code=ZZZZZZ'));
    }

    /** Les essais de plus de deux jours s'effacent par la tâche de chaque minute (bin/prelever) : rien ne reste sans nouvel essai. */
    public function testLesVieuxEssaisSEffacent(): void
    {
        $empreinte = str_repeat('a', 64);
        BaseDeTest::pdo()->exec("INSERT INTO parrainage_essai (artisan_id, ip, quand) VALUES ({$this->jeu->b}, '$empreinte', '2026-12-18 08:00:00'), ({$this->jeu->b}, '$empreinte', '2026-12-20 08:00:00')");
        $c = Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule']);
        self::assertSame(1, $c->depotParrainages()->purgerEssais(new \DateTimeImmutable('2026-12-21 09:00:00', new \DateTimeZone('UTC'))));
        self::assertSame(1, BaseDeTest::compter('parrainage_essai', '1'), 'celui de la veille reste');
        self::assertStringContainsString('purgerEssais', (string) file_get_contents(dirname(__DIR__, 2) . '/bin/prelever'));
    }

    /** Un abonné en cours prend un code de promotion (D-0338), jamais un code de parrainage. */
    public function testUnAbonneEnCoursNePrendPasDeCodeDeParrainage(): void
    {
        $n = $this->connecte();
        $this->payer($n, 'mois', '');
        $n->get('/abonnement?saisir=1');
        $r = $n->post('/abonnement/code', ['code' => self::CODE_B]);
        self::assertSame(303, $r->getStatusCode());
        self::assertStringContainsString('Code non valable.', self::lisible((string) $n->get((string) $r->headers->get('Location'))->getContent()));
        self::assertSame(0, BaseDeTest::compter('parrainage', '1'));
    }
}
