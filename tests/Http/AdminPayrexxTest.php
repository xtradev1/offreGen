<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * L'administration du paiement par Payrexx (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 9 ; SPEC D1, D2 ; registre
 * D-0043) : ce que dit Payrexx sur la fiche, ouvrir ou fermer la dictée d'un compte, « Payrexx en panne », chaque geste au
 * journal, à l'administrateur seul ; « Marquer payé » reste à la QR-facture.
 */
final class AdminPayrexxTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private int $equipe;
    private int $abonnement;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2027-01-08 10:00:00', 'UTC');
        $this->equipe = (new DepotArtisans($this->jeu->base))->creer('equipe@exemple.ch', (string) password_hash(Jeu::MOT_DE_PASSE, PASSWORD_ARGON2ID), 'Nina Équipe', false, null, $this->jeu->maintenant);
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5, cree_par = {$this->equipe} WHERE id = {$this->jeu->a}");
        // Ses offres gratuites faites : le compte vit de son abonnement.
        $enregistrements = new \OffreGen\Donnees\DepotEnregistrements($this->jeu->base, new Portee($this->jeu->a));
        for ($i = 0; $i < 4; $i++) {
            $enregistrements->creer(\OffreGen\Audio\Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', new \DateTimeImmutable('2026-12-01 09:00:00', new \DateTimeZone('UTC')));
        }
        $ligne = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', new \DateTimeImmutable('2026-12-07 09:00:00', new \DateTimeZone('UTC')));
        $this->abonnement = (int) $ligne['id'];
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-07 09:00:00', debut = '2026-12-07', fin = '2027-01-07', payrexx_statut = 'overdue',
            refuse_le = '2027-01-07 03:00:00', nouvelle_le = '2027-01-07 03:00:00' WHERE id = {$this->abonnement}");
    }

    private function navigateur(string $role = 'administrateur'): Navigateur
    {
        BaseDeTest::pdo()->exec($role === 'administrateur'
            ? "UPDATE artisan SET administrateur = 1, role = NULL WHERE id = $this->equipe"
            : "UPDATE artisan SET administrateur = 0, role = '$role' WHERE id = $this->equipe");
        $n = new Navigateur(Monde::conteneur($this->horloge));
        self::assertSame(303, $n->connecter('equipe@exemple.ch')->getStatusCode());
        return $n;
    }

    private static function lisible(string $html): string
    {
        return str_replace("\u{00A0}", ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array{0: bool, 1: string|null} ouvert, motif du droit de dicter de A */
    private function droitDeA(Navigateur $n): array
    {
        $n->c->droitDeDicter()->oublier();
        $d = $n->c->droitDeDicter()->pour($this->jeu->a);
        return [$d['ouvert'], $d['motif']];
    }

    public function testLaFicheDitCeQueDitPayrexxSansMarquerPaye(): void
    {
        $page = self::lisible((string) $this->navigateur()->get('/admin/artisans/' . $this->jeu->a)->getContent());
        // Bloc refait (D-0405) : l'état en pastille, la date du refus dans les informations.
        self::assertStringContainsString('<span class="etat refuse">Refusé</span>', $page);
        self::assertStringContainsString('<dt>Refusé le</dt>', $page);
        self::assertStringContainsString("Ouvrir jusqu'au", $page);
        self::assertStringContainsString('Fermer la dictée', $page);
        self::assertStringNotContainsString('Marquer payé', $page, 'SPEC D1 : réservé à la QR-facture');
        // « Paiements à vérifier » : les QR-factures seulement.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'attente', paye_le = NULL WHERE id = {$this->abonnement}");
        self::assertStringNotContainsString('DICTA-2026-', self::lisible((string) $this->navigateur()->get('/admin/artisans?type=paiements')->getContent()));
    }

    /** Essais du 8 décembre : un abonné n'est pas « Compte gratuit » dans la liste ; un premier paiement refusé se dit. */
    public function testLaListeDitAbonneEtLaFicheDitLePremierRefus(): void
    {
        // L'étiquette lit le jour de la base (CURDATE) : la fin se pose par rapport à aujourd'hui, pas à l'horloge simulée.
        $fin = (new \DateTimeImmutable('+1 month'))->format('Y-m-d');
        BaseDeTest::pdo()->exec("UPDATE abonnement SET fin = '$fin', refuse_le = NULL WHERE id = {$this->abonnement}");
        $n = $this->navigateur();
        $liste = self::lisible((string) $n->get('/admin/artisans')->getContent());
        self::assertMatchesRegularExpression('/badge role">Abonné</', $liste);
        // Un premier paiement refusé : l'abonnement est annulé sans rien prélever.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', paye_le = NULL, annule_le = '2027-01-08 09:00:00' WHERE id = {$this->abonnement}");
        BaseDeTest::pdo()->exec("INSERT INTO payrexx_evenement (cle, objet, objet_id, statut, reference, abonnement_id, recu_le, resultat)
            VALUES ('essai-premier-refus', 'transaction', 1, 'declined', 'x', {$this->abonnement}, '2027-01-08 09:00:00', 'premier_refuse')");
        $fiche = self::lisible((string) $n->get('/admin/artisans/' . $this->jeu->a)->getContent());
        // Bloc refait (D-0405) : un abonnement jamais payé passe dans « Abonnements précédents ».
        self::assertStringContainsString('Abonnements précédents (1)', $fiche);
        self::assertStringContainsString('premier paiement refusé, rien de prélevé', $fiche);
        self::assertStringNotContainsString('u00a0', $fiche);
        self::assertStringNotContainsString('badge role">Abonné<', self::lisible((string) $n->get('/admin/artisans')->getContent()));
    }

    /** « Marquer payé » envoyé quand même à un abonnement Payrexx : refusé (409), rien ne change. */
    public function testMarquerPayeRefusePourPayrexx(): void
    {
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'attente', paye_le = NULL WHERE id = {$this->abonnement}");
        $n = $this->navigateur();
        $n->get('/admin/artisans/' . $this->jeu->a);
        self::assertSame(409, $n->post('/admin/abonnements/' . $this->abonnement . '/paye', [])->getStatusCode());
        self::assertSame('attente', BaseDeTest::ligne("SELECT statut FROM abonnement WHERE id = {$this->abonnement}")['statut']);
    }

    public function testOuvrirPuisFermerLaDicteeDUnCompte(): void
    {
        $n = $this->navigateur();
        self::assertSame([false, 'refuse'], $this->droitDeA($n));
        $n->get('/admin/artisans/' . $this->jeu->a);
        $n->post('/admin/artisans/' . $this->jeu->a . '/dictee-ouverte', ['jusqu_au' => '2027-01-15']);
        self::assertSame([true, null], $this->droitDeA($n));
        $n->get('/admin/artisans/' . $this->jeu->a);
        $n->post('/admin/artisans/' . $this->jeu->a . '/dictee-fermee', ['fermer' => '1']);
        self::assertSame([false, 'ferme'], $this->droitDeA($n));
        $gestes = BaseDeTest::pdo()->query("SELECT geste FROM journal_admin WHERE artisan_id = {$this->jeu->a} ORDER BY id");
        self::assertNotFalse($gestes);
        self::assertSame(['dictee_ouverte', 'dictee_fermee'], $gestes->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testUnJourHorsDesQuatreVingtDixJoursEstRefuse(): void
    {
        $n = $this->navigateur();
        $n->get('/admin/artisans/' . $this->jeu->a);
        $n->post('/admin/artisans/' . $this->jeu->a . '/dictee-ouverte', ['jusqu_au' => '2027-06-30']);
        self::assertNull(BaseDeTest::ligne("SELECT dictee_ouverte_jusqu_au FROM artisan WHERE id = {$this->jeu->a}")['dictee_ouverte_jusqu_au']);
    }

    /** SPEC D2 : Payrexx en panne, un prélèvement refusé ne bloque personne. */
    public function testPayrexxEnPanne(): void
    {
        $n = $this->navigateur();
        $n->get('/admin/artisans?type=paiements');
        self::assertSame('/admin/artisans?type=paiements', $n->post('/admin/payrexx/panne', ['allume' => '1'])->headers->get('Location'));
        self::assertSame([true, null], $this->droitDeA($n));
        self::assertStringContainsString("Payrexx en panne : personne n'est bloqué pour paiement.", self::lisible((string) $n->get('/admin/artisans?type=paiements')->getContent()));
        $n->post('/admin/payrexx/panne', ['allume' => '0']);
        self::assertSame([false, 'refuse'], $this->droitDeA($n));
    }

    /** Les gestes d'argent : à l'administrateur seul ; jeton CSRF exigé. */
    public function testReserveALAdministrateurEtAuJeton(): void
    {
        $n = $this->navigateur('commercial');
        $n->get('/reglages');
        // Une route d'administration n'existe pas pour un commercial (404, comme les autres gestes d'argent).
        self::assertSame(404, $n->post('/admin/payrexx/panne', ['allume' => '1'])->getStatusCode());
        $n->get('/reglages');
        self::assertSame(404, $n->post('/admin/artisans/' . $this->jeu->a . '/dictee-fermee', ['fermer' => '1'])->getStatusCode());
        self::assertNull(BaseDeTest::ligne("SELECT dictee_fermee_le FROM artisan WHERE id = {$this->jeu->a}")['dictee_fermee_le']);
        $admin = $this->navigateur();
        $admin->get('/admin/artisans/' . $this->jeu->a);
        self::assertSame(403, $admin->post('/admin/payrexx/panne', ['allume' => '1'], avecJeton: false)->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('interrupteur', "nom = 'payrexx_panne' AND allume = 1"));
    }
}
