<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Compte\FactureAbonnementTest;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * L'administration du parcours d'achat (docs/plans/2026-12-06_parcours-achat/SPEC.md, section E) : les filtres
 * « Offres gratuites faites » et « Paiements à vérifier », « Vu », le bloc « Abonnement » de la fiche, « Marquer payé »
 * et son courriel, l'annulation, la facture en PDF, l'avis à Xavier le jour de la 5e offre. Tout geste sur l'argent est
 * réservé à l'administrateur.
 */
final class AdminAbonnementsTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;
    private int $equipe;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-06 10:00:00', 'UTC');
        // Le membre de l'équipe ; A, compte gratuit au bout de ses 5 offres, avec le téléphone de son entreprise.
        $this->equipe = (new DepotArtisans($this->jeu->base))->creer('equipe@exemple.ch', (string) password_hash(Jeu::MOT_DE_PASSE, PASSWORD_ARGON2ID), 'Nina Équipe', false, null, $this->jeu->maintenant);
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5, metier = 'peintre', telephone = '032 422 00 00' WHERE id = {$this->jeu->a}");
        $this->dicter($this->jeu->a, 4, '2026-12-03 09:00:00');
        // B, compte gratuit à qui il reste des offres.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id = {$this->jeu->b}");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function dicter(int $artisan, int $nombre, string $quand): void
    {
        $depot = new DepotEnregistrements($this->jeu->base, new Portee($artisan));
        for ($i = 0; $i < $nombre; $i++) {
            $depot->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable($quand, new \DateTimeZone('UTC')));
        }
    }

    /** « administrateur », « moderateur », « commercial » ; « artisan » : A lui-même. */
    private function navigateur(string $role): Navigateur
    {
        match ($role) {
            'administrateur' => BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 1, role = NULL WHERE id = $this->equipe"),
            'moderateur', 'commercial' => BaseDeTest::pdo()->exec("UPDATE artisan SET administrateur = 0, role = '$role' WHERE id = $this->equipe"),
            default => null,
        };
        // Les clients de la portée du commercial : ceux qu'il suit.
        BaseDeTest::pdo()->exec("UPDATE artisan SET cree_par = $this->equipe WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        $n = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + FactureAbonnementTest::VENTE
            + ['COURRIELS_REPONSE_A' => 'contact@exemple.ch', 'APP_URL' => 'https://dicta.exemple.ch']));
        self::assertSame(303, $n->connecter($role === 'artisan' ? 'a@exemple.ch' : 'equipe@exemple.ch')->getStatusCode());
        return $n;
    }

    /** @return array<string, mixed> */
    private function abonner(int $artisan, string $quand = '2026-12-06 09:00:00'): array
    {
        return (new DepotAbonnements($this->jeu->base, new Portee($artisan)))
            ->ouvrir('solo', 'mois', new \DateTimeImmutable($quand, new \DateTimeZone('UTC')), 'CH9300762011623852957');
    }

    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function testLesDeuxFiltresNeSontQuAuxYeuxDeLAdministrateur(): void
    {
        $admin = self::lisible((string) $this->navigateur('administrateur')->get('/admin/artisans')->getContent());
        self::assertStringContainsString('href="/admin/artisans?type=offres_faites"', $admin);
        self::assertStringContainsString('href="/admin/artisans?type=paiements"', $admin);
        foreach (['moderateur', 'commercial'] as $role) {
            $n = $this->navigateur($role);
            $page = self::lisible((string) $n->get('/admin/artisans?type=offres_faites')->getContent());
            self::assertStringNotContainsString('type=offres_faites', $page, $role);
            self::assertStringNotContainsString('type=paiements', $page, $role);
            self::assertStringNotContainsString('032 422 00 00', $page, "$role : pas de téléphone");
            self::assertStringContainsString('Entreprise B', $page, "$role : le filtre inconnu montre tous les clients");
        }
    }

    public function testOffresGratuitesFaitesPuisVu(): void
    {
        $n = $this->navigateur('administrateur');
        $page = self::lisible((string) $n->get('/admin/artisans?type=offres_faites')->getContent());
        foreach (['Entreprise A', 'Peintre', '5 offres sur 5, la dernière le 03.12.2026', 'Il y a 3 jours · CHF ', ' chiffrés', 'href="tel:0324220000"',
                     "href=\"/admin/artisans/{$this->jeu->a}\"", "action=\"/admin/artisans/{$this->jeu->a}/vu\"", '>Vu<'] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertStringNotContainsString('Entreprise B', $page, 'Il reste des offres à B.');
        $r = $n->post("/admin/artisans/{$this->jeu->a}/vu", []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('/admin/artisans?type=offres_faites', $r->headers->get('Location'));
        self::assertSame('2026-12-06 10:00:00', BaseDeTest::ligne("SELECT plafond_vu_le FROM artisan WHERE id = {$this->jeu->a}")['plafond_vu_le']);
        $apres = self::lisible((string) $n->get('/admin/artisans?type=offres_faites')->getContent());
        self::assertStringContainsString('Entreprise A : vu.', $apres);
        self::assertStringNotContainsString("action=\"/admin/artisans/{$this->jeu->a}/vu\"", $apres);
        self::assertStringContainsString('0 client', $apres);
    }

    public function testSansTelephoneLeCourrielEtUnAbonneSortDuFiltre(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET telephone = NULL WHERE id = {$this->jeu->a}");
        $n = $this->navigateur('administrateur');
        self::assertStringContainsString('href="mailto:a@exemple.ch"', (string) $n->get('/admin/artisans?type=offres_faites')->getContent());
        $this->abonner($this->jeu->a);
        self::assertStringNotContainsString('Entreprise A', (string) $n->get('/admin/artisans?type=offres_faites')->getContent());
    }

    public function testPaiementsAVerifierPuisMarquerPayeEnvoieLeCourriel(): void
    {
        $abonnement = $this->abonner($this->jeu->a);
        $n = $this->navigateur('administrateur');
        $page = self::lisible((string) $n->get('/admin/artisans?type=paiements')->getContent());
        foreach (['Entreprise A', 'DICTA-2026-0001', 'CHF 39', "à payer d'ici le 11 décembre", "href=\"/admin/artisans/{$this->jeu->a}\""] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        $fiche = self::lisible((string) $n->get("/admin/artisans/{$this->jeu->a}")->getContent());
        foreach (['Abonnement', 'Dicta Solo, au mois', 'du 6 décembre 2026 au 6 janvier 2027', 'DICTA-2026-0001', 'En attente',
                     "action=\"/admin/abonnements/{$abonnement['id']}/paye\"", 'Marquer payé', "action=\"/admin/abonnements/{$abonnement['id']}/annuler\"",
                     "href=\"/admin/abonnements/{$abonnement['id']}/facture.pdf\""] as $attendu) {
            self::assertStringContainsString($attendu, $fiche, $attendu);
        }
        $this->horloge->modify('2026-12-08 07:00:00');
        $r = $n->post("/admin/abonnements/{$abonnement['id']}/paye", []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame("/admin/artisans/{$this->jeu->a}", $r->headers->get('Location'));
        $ligne = BaseDeTest::ligne("SELECT statut, paye_le, marque_par FROM abonnement WHERE id = {$abonnement['id']}");
        self::assertSame(['paye', '2026-12-08 07:00:00', $this->equipe], [$ligne['statut'], $ligne['paye_le'], $ligne['marque_par']]);
        self::assertSame(1, BaseDeTest::compter('journal_admin', "geste = 'abonnement_paye' AND artisan_id = {$this->jeu->a} AND acteur_id = $this->equipe"));
        $paiements = self::lisible((string) $n->get('/admin/artisans?type=paiements')->getContent());
        self::assertStringContainsString('0 paiement à vérifier', $paiements);
        self::assertStringNotContainsString('Facture DICTA-2026-0001 ·', $paiements);
        self::assertStringContainsString('Payée le 08.12.2026', self::lisible((string) $n->get("/admin/artisans/{$this->jeu->a}")->getContent()));

        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $courriel = str_replace("\u{00A0}", ' ', (string) file_get_contents($courriels[0]));
        self::assertStringContainsString('To: a@exemple.ch', $courriel);
        self::assertStringContainsString('Subject: =?UTF-8?B?' . base64_encode('Paiement reçu, merci') . '?=', $courriel);
        self::assertStringContainsString("Votre paiement de CHF 39 est arrivé. Votre abonnement Dicta Solo court jusqu'au 6 janvier 2027.", $courriel);
        // Une seconde fois : déjà payé, rien ne change, aucun courriel.
        $n->get("/admin/artisans/{$this->jeu->a}");
        self::assertSame(409, $n->post("/admin/abonnements/{$abonnement['id']}/paye", [])->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertCount(1, $this->dossiers->courriels());
    }

    public function testLAdministrateurAnnuleUnAbonnement(): void
    {
        $abonnement = $this->abonner($this->jeu->a);
        $n = $this->navigateur('administrateur');
        $n->get("/admin/artisans/{$this->jeu->a}");
        self::assertSame(303, $n->post("/admin/abonnements/{$abonnement['id']}/annuler", [])->getStatusCode());
        $ligne = BaseDeTest::ligne("SELECT statut, annule_le, marque_par FROM abonnement WHERE id = {$abonnement['id']}");
        self::assertSame(['annule', '2026-12-06 10:00:00', $this->equipe], [$ligne['statut'], $ligne['annule_le'], $ligne['marque_par']]);
        self::assertFalse($n->c->droitDeDicter()->pour($this->jeu->a)['ouvert']);
        self::assertStringContainsString('Annulée le 06.12.2026', self::lisible((string) $n->get("/admin/artisans/{$this->jeu->a}")->getContent()));
    }

    public function testLaFactureEnPdfPourLAdministrateur(): void
    {
        $abonnement = $this->abonner($this->jeu->a);
        $r = $this->navigateur('administrateur')->get("/admin/abonnements/{$abonnement['id']}/facture.pdf");
        self::assertSame(200, $r->getStatusCode());
        self::assertSame('application/pdf', $r->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $r->getContent());
        self::assertSame(404, $this->navigateur('administrateur')->get('/admin/abonnements/999999/facture.pdf')->getStatusCode());
    }

    /** Le modérateur voit le bloc de la fiche, sans gestes ni facture : « sans l'argent » (Role). */
    public function testLeModerateurVoitLeBlocSansLesGestes(): void
    {
        $abonnement = $this->abonner($this->jeu->a);
        $fiche = self::lisible((string) $this->navigateur('moderateur')->get("/admin/artisans/{$this->jeu->a}")->getContent());
        self::assertStringContainsString('DICTA-2026-0001', $fiche);
        self::assertStringNotContainsString('Marquer payé', $fiche);
        self::assertStringNotContainsString("/admin/abonnements/{$abonnement['id']}", $fiche);
    }

    /** Droits refusés par défaut : chaque route neuve répond 404 à qui n'est pas administrateur, 403 sans jeton. */
    public function testLesGestesSontReservesALAdministrateurEtAuJeton(): void
    {
        $abonnement = $this->abonner($this->jeu->a);
        $ecritures = ["/admin/abonnements/{$abonnement['id']}/paye", "/admin/abonnements/{$abonnement['id']}/annuler", "/admin/artisans/{$this->jeu->a}/vu"];
        foreach (['moderateur', 'commercial', 'artisan'] as $role) {
            $n = $this->navigateur($role);
            // Le droit se contrôle avant le jeton : 404, même sans jeton valable.
            foreach ($ecritures as $chemin) {
                self::assertSame(404, $n->post($chemin, ['_csrf' => 'faux'])->getStatusCode(), "$role : $chemin");
            }
            self::assertSame(404, $n->get("/admin/abonnements/{$abonnement['id']}/facture.pdf")->getStatusCode(), $role);
        }
        $admin = $this->navigateur('administrateur');
        foreach ($ecritures as $chemin) {
            self::assertSame(403, $admin->post($chemin, ['_csrf' => 'faux'])->getStatusCode(), "sans jeton : $chemin");
        }
        $ligne = BaseDeTest::ligne("SELECT a.plafond_vu_le, b.statut FROM artisan a JOIN abonnement b ON b.artisan_id = a.id WHERE a.id = {$this->jeu->a}");
        self::assertSame([null, 'attente'], [$ligne['plafond_vu_le'], $ligne['statut']]);
    }

    /** SPEC E2 : le jour de la 5e offre d'un compte gratuit, un courriel à Xavier, une seule fois, sans le téléphone. */
    public function testLaCinquiemeOffreAvertitXavierUneFois(): void
    {
        BaseDeTest::pdo()->exec("DELETE FROM enregistrement WHERE artisan_id = {$this->jeu->a} AND recu_le = '2026-12-03 09:00:00' LIMIT 1");
        $n = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0', 'DUREE_MIN_SECONDES' => '0',
            'COURRIELS_REPONSE_A' => 'contact@exemple.ch', 'APP_URL' => 'https://dicta.exemple.ch']));
        $n->connecter('a@exemple.ch');
        $n->get('/import');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')])->getStatusCode());
        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $courriel = str_replace("\u{00A0}", ' ', (string) file_get_contents($courriels[0]));
        self::assertStringContainsString('To: contact@exemple.ch', $courriel);
        self::assertStringContainsString('Entreprise A (a@exemple.ch, Peintre) a dicté sa 5e offre gratuite, la dernière.', $courriel);
        self::assertStringContainsString("https://dicta.exemple.ch/admin/artisans/{$this->jeu->a}", $courriel);
        self::assertStringNotContainsString('032 422 00 00', $courriel);
        self::assertSame('2026-12-06 10:00:00', BaseDeTest::ligne("SELECT avis_plafond_le FROM artisan WHERE id = {$this->jeu->a}")['avis_plafond_le']);
        // Une offre rendue (échec) puis redictée ne renvoie pas l'avis.
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'echec' WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
        $n->get('/import');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')])->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertCount(1, $this->dossiers->courriels());
    }

    /** Revue du 6 décembre, correction 11 : relancer une dictée en échec qui atteint le plafond avertit Xavier aussi. */
    public function testLaRelanceDUnEchecQuiAtteintLePlafondAvertitXavier(): void
    {
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = 'echec' WHERE uuid = '{$this->jeu->uuid['a']}'");
        $n = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0',
            'COURRIELS_REPONSE_A' => 'contact@exemple.ch', 'APP_URL' => 'https://dicta.exemple.ch']));
        $n->connecter('a@exemple.ch');
        $n->get('/');
        $r = $n->post('/enregistrements/' . $this->jeu->uuid['a'] . '/reessayer', []);
        self::assertSame('/enregistrements/' . $this->jeu->uuid['a'], $r->headers->get('Location'));
        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $courriel = str_replace("\u{00A0}", ' ', (string) file_get_contents($courriels[0]));
        self::assertStringContainsString('To: contact@exemple.ch', $courriel);
        self::assertStringContainsString('Entreprise A (a@exemple.ch, Peintre) a dicté sa 5e offre gratuite, la dernière.', $courriel);
        self::assertSame('2026-12-06 10:00:00', BaseDeTest::ligne("SELECT avis_plafond_le FROM artisan WHERE id = {$this->jeu->a}")['avis_plafond_le']);
    }

    /**
     * Revue du 6 décembre, correction 12 : le montant « chiffrés » du filtre suit la règle de la carte et des rappels
     * (BilanGratuit) : les offres archivées ou supprimées ne comptent pas.
     */
    public function testLeMontantChiffreDuFiltreExclutLesOffresArchivees(): void
    {
        $n = $this->navigateur('administrateur');
        // L'offre du jeu : 231.25 HT, TTC arrondi aux 5 centimes.
        self::assertStringContainsString('CHF 250.00 chiffrés', self::lisible((string) $n->get('/admin/artisans?type=offres_faites')->getContent()));
        BaseDeTest::pdo()->exec("UPDATE offre SET archivee_le = '2026-12-05 08:00:00' WHERE id = {$this->jeu->offre['a']}");
        self::assertStringContainsString('CHF 0.00 chiffrés', self::lisible((string) $n->get('/admin/artisans?type=offres_faites')->getContent()));
    }

    /** Une dictée qui n'atteint pas le plafond, ou celle d'un compte qui n'est pas gratuit, n'avertit personne. */
    public function testAvantLePlafondAucunAvis(): void
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['TRAITEMENT_IMMEDIAT' => '0', 'DUREE_MIN_SECONDES' => '0']));
        $n->connecter('b@exemple.ch');
        $n->get('/import');
        self::assertSame(303, $n->post('/import', [], ['audio' => $this->dossiers->envoi('visite.m4a')])->getStatusCode());
        self::assertSame(0, $n->c->apresReponse()->nombre());
        self::assertNull(BaseDeTest::ligne("SELECT avis_plafond_le FROM artisan WHERE id = {$this->jeu->b}")['avis_plafond_le']);
    }
}
