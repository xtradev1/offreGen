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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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
    /** @var list<string> les appels faits à Payrexx : verbe et adresse */
    private array $appels = [];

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

    /**
     * Un administrateur (ou un autre rôle) sur un site où Payrexx est réglé en test ; ses réponses sont données dans
     * l'ordre, rien ne sort.
     *
     * @param list<MockResponse> $reponses
     */
    private function avecPayrexx(array $reponses, string $role = 'administrateur'): Navigateur
    {
        BaseDeTest::pdo()->exec($role === 'administrateur'
            ? "UPDATE artisan SET administrateur = 1, role = NULL WHERE id = $this->equipe"
            : "UPDATE artisan SET administrateur = 0, role = '$role' WHERE id = $this->equipe");
        $c = Monde::conteneur($this->horloge, ['PAYREXX_INSTANCE' => 'dicta-test', 'PAYREXX_CLE' => 'cle-api', 'PAYREXX_MODE' => 'test',
            'PAYREXX_PREFIXE' => 'test', 'PAYREXX_RETOUR_URL' => 'https://easy-offres.xtradev.ch/']);
        $client = new MockHttpClient(function (string $verbe, string $url) use (&$reponses): MockResponse {
            $this->appels[] = "$verbe $url";
            return array_shift($reponses) ?? throw new \LogicException("Appel à Payrexx de trop\u{00A0}: $verbe $url");
        });
        $services = new \ReflectionProperty(\OffreGen\Http\Conteneur::class, 'services');
        $services->setValue($c, [HttpClientInterface::class => $client] + $services->getValue($c));
        $n = new Navigateur($c);
        self::assertSame(303, $n->connecter('equipe@exemple.ch')->getStatusCode());
        return $n;
    }

    /** Un prélèvement de CHF 39 payé par carte, transaction 801. */
    private function paiement(): int
    {
        BaseDeTest::pdo()->exec("INSERT INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin, marque, fin_carte)
            VALUES ({$this->abonnement}, 801, 'DICTA-2026-9001', 3900, '2026-12-07 09:00:00', '2026-12-07', '2027-01-07', 'mastercard', '4444')");
        return (int) BaseDeTest::pdo()->lastInsertId();
    }

    /** @return array{rembourse_le: string|null, rembourse_demande_le: string|null, rembourse_centimes: int|string|null} */
    private function remboursement(int $paiement): array
    {
        /** @var array{rembourse_le: string|null, rembourse_demande_le: string|null, rembourse_centimes: int|string|null} */
        return BaseDeTest::ligne("SELECT rembourse_le, rembourse_demande_le, rembourse_centimes FROM paiement_abonnement WHERE id = $paiement");
    }

    private const REMBOURSE = '{"status":"success","data":[{"id":990,"status":"refunded"}]}';

    /** D-0407 : un paiement se rembourse une fois, de son montant ; le second clic est refusé sans appeler Payrexx. */
    public function testUnPaiementSeRembourseUneSeuleFois(): void
    {
        $paiement = $this->paiement();
        $n = $this->avecPayrexx([new MockResponse(self::REMBOURSE)]);
        $n->get('/admin/artisans/' . $this->jeu->a);
        self::assertSame(303, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        self::assertSame(['POST https://api.payrexx.com/v1.19/Transaction/801/refund/?instance=dicta-test'], $this->appels);
        $r = $this->remboursement($paiement);
        self::assertNotNull($r['rembourse_le']);
        self::assertSame(3900, (int) $r['rembourse_centimes']);
        self::assertSame(1, BaseDeTest::compter('journal_admin', "geste = 'paiement_rembourse'"));
        $fiche = self::lisible((string) $n->get('/admin/artisans/' . $this->jeu->a)->getContent());
        self::assertStringContainsString('Remboursé le', $fiche);
        self::assertStringNotContainsString("/admin/paiements/$paiement/rembourser", $fiche);
        self::assertSame(409, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        self::assertCount(1, $this->appels, 'le second clic ne rappelle pas Payrexx');
    }

    /** Deux clics ou deux onglets : la demande en cours bloque la seconde, sans appel. */
    public function testUneDemandeEnCoursBloqueLaSuivante(): void
    {
        $paiement = $this->paiement();
        $n = $this->avecPayrexx([]);
        $n->get('/admin/artisans/' . $this->jeu->a);
        BaseDeTest::pdo()->exec("UPDATE paiement_abonnement SET rembourse_demande_le = '2027-01-08 09:59:00' WHERE id = $paiement");
        self::assertSame(409, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        self::assertSame([], $this->appels);
        self::assertNull($this->remboursement($paiement)['rembourse_le']);
    }

    /** Payrexx refuse : rien n'est parti, la réservation tombe et le bouton revient. */
    public function testUnRefusDePayrexxLaisseLePaiementARembourser(): void
    {
        $paiement = $this->paiement();
        $n = $this->avecPayrexx([new MockResponse('{"status":"error","message":"not_refundable"}', ['http_code' => 403])]);
        $n->get('/admin/artisans/' . $this->jeu->a);
        self::assertSame(303, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        self::assertSame(['rembourse_le' => null, 'rembourse_demande_le' => null, 'rembourse_centimes' => null], $this->remboursement($paiement));
        self::assertStringContainsString("/admin/paiements/$paiement/rembourser", (string) $n->get('/admin/artisans/' . $this->jeu->a)->getContent());
    }

    /** Payrexx ne répond pas : le remboursement est peut-être parti. Pas de second essai, la fiche demande de vérifier. */
    public function testSansReponseDePayrexxAucunSecondEssai(): void
    {
        $paiement = $this->paiement();
        $n = $this->avecPayrexx([new MockResponse('', ['error' => 'délai dépassé'])]);
        $n->get('/admin/artisans/' . $this->jeu->a);
        self::assertSame(303, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        $r = $this->remboursement($paiement);
        self::assertNull($r['rembourse_le']);
        self::assertNotNull($r['rembourse_demande_le']);
        self::assertSame(1, BaseDeTest::compter('journal_admin', "geste = 'paiement_rembourse_incertain'"));
        $fiche = self::lisible((string) $n->get('/admin/artisans/' . $this->jeu->a)->getContent());
        self::assertStringContainsString('Remboursement à vérifier dans Payrexx', $fiche);
        self::assertStringNotContainsString("/admin/paiements/$paiement/rembourser", $fiche);
        self::assertSame(409, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode());
        self::assertCount(1, $this->appels);
    }

    /** D-0407 : rembourser n'existe que pour l'administrateur ; ni le modérateur ni le commercial ne voient le bouton ou la route. */
    public function testRembourserEstALAdministrateurSeul(): void
    {
        $paiement = $this->paiement();
        foreach (['moderateur', 'commercial'] as $role) {
            $n = $this->avecPayrexx([], $role);
            $n->get('/reglages');
            self::assertSame(404, $n->post("/admin/paiements/$paiement/rembourser", [])->getStatusCode(), $role);
            self::assertStringNotContainsString('/rembourser', (string) $n->get('/admin/artisans/' . $this->jeu->a)->getContent(), $role);
        }
        self::assertSame([], $this->appels);
        self::assertSame(['rembourse_le' => null, 'rembourse_demande_le' => null, 'rembourse_centimes' => null], $this->remboursement($paiement));
    }

    /** D-0415 : la fiche dit où en sont les essais de prélèvement de l'échéance, à l'administrateur seul. */
    public function testLaFicheDitOuEnSontLesEssais(): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO prelevement (abonnement_id, echeance, tentative, montant_centimes, transaction_id, statut, demande_le) VALUES
            ({$this->abonnement}, '2027-01-07', 1, 3900, 900, 'declined', '2027-01-06 23:35:00'),
            ({$this->abonnement}, '2027-01-07', 2, 3900, 901, 'declined', '2027-01-07 11:35:00')");
        $fiche = self::lisible((string) $this->navigateur()->get('/admin/artisans/' . $this->jeu->a)->getContent());
        self::assertStringContainsString('<dt>Essais</dt><dd>2 sur 8, prochain le 08.01.2027 12:35</dd>', $fiche);
        foreach (['moderateur', 'commercial'] as $role) {
            self::assertStringNotContainsString('2 sur 8', (string) $this->navigateur($role)->get('/admin/artisans/' . $this->jeu->a)->getContent(), $role);
        }
    }
}
