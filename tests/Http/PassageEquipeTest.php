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
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 6 ; D-0357, D-0364) : un abonné Solo passe à
 * Équipe ; la part non utilisée de Solo est déduite du premier paiement, puis le prix normal revient ; Solo s'arrête au
 * paiement confirmé et rien ne change avant. Mode Payrexx simulé : le même traitement que les webhooks.
 */
final class PassageEquipeTest extends TestCase
{
    private const NB = "\u{00A0}";

    private Jeu $jeu;
    private int $solo;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    /** A est abonné à Solo par Payrexx, payé pour la période du $debut au $fin. */
    private function solo(string $rythme = 'mois', int $montant = 3900, string $debut = '2026-12-01', string $fin = '2027-01-01'): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le, moyen, payrexx_abonnement_id, payrexx_statut)
            VALUES ({$this->jeu->a}, 'solo', '$rythme', $montant, 'DICTA-2026-0001', '$debut 09:00:00', '$debut', '$fin', '$debut', 'paye', '$debut 09:05:00', 'payrexx', 555, 'active')");
        $this->solo = (int) BaseDeTest::pdo()->lastInsertId();
        BaseDeTest::pdo()->exec("INSERT INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin, marque, fin_carte)
            VALUES ($this->solo, 9001, 'DICTA-2026-0001', $montant, '$debut 09:05:00', '$debut', '$fin', 'visa', '4242')");
    }

    private function connecte(): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC'), ['PAYREXX_MODE' => 'simule']));
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    /** @return array<string, mixed> */
    private function dernier(): array
    {
        return BaseDeTest::ligne("SELECT id, formule, rythme, montant_centimes, prix_normal_centimes, reduit_restant, deduction_centimes, deduction_jours, statut
            FROM abonnement WHERE artisan_id = {$this->jeu->a} ORDER BY id DESC LIMIT 1");
    }

    public function testLaFenetreMontreLesTroisLignesDuCalcul(): void
    {
        $this->solo();
        $n = $this->connecte();
        self::assertStringContainsString('href="/abonnement/passage"', (string) $n->get('/abonnement')->getContent());
        $page = (string) $n->get('/abonnement/passage')->getContent();
        self::assertStringContainsString('Équipe, au mois</dt><dd>CHF' . self::NB . '79</dd>', $page);
        self::assertStringContainsString('Solo non utilisé, 18' . self::NB . 'jours</dt><dd>−' . "\u{202F}" . 'CHF' . self::NB . '22.65</dd>', $page);
        self::assertStringContainsString('À payer aujourd\'hui</dt><dd class="total">CHF' . self::NB . '56.35</dd>', $page);
        self::assertStringContainsString('Puis CHF' . self::NB . '79 par mois dès le 14.01.2027.', $page);
        $an = (string) $n->get('/abonnement/passage?rythme=an')->getContent();
        self::assertStringContainsString('CHF' . self::NB . '829.35', $an);
    }

    public function testRienNeChangeAvantLePaiementPuisSoloSArrete(): void
    {
        $this->solo();
        $n = $this->connecte();
        $n->get('/abonnement/passage');
        $page = (string) $n->post('/abonnement/passage', ['rythme' => 'mois'])->headers->get('Location');
        self::assertMatchesRegularExpression('#^/payrexx/simule/DICTA-2026-\d{4}$#', $page);
        $tentative = $this->dernier();
        self::assertSame(['formule' => 'equipe', 'rythme' => 'mois', 'montant_centimes' => 5635, 'prix_normal_centimes' => 7900, 'reduit_restant' => 1,
            'deduction_centimes' => 2265, 'deduction_jours' => 18, 'statut' => 'attente'], array_diff_key($tentative, ['id' => 0]));
        // Q1 A : avant le paiement, Solo court toujours et l'équipe n'existe pas.
        self::assertSame(404, $n->get('/reglages/equipe')->getStatusCode());
        self::assertStringContainsString('Dicta Solo', (string) $n->get('/abonnement')->getContent());
        $n->get($page);
        $n->post($page, ['issue' => 'accepte']);
        self::assertSame('paye', $this->dernier()['statut']);
        // Le dernier prélèvement réduit passé, le prix normal revient (PrixNormalPayrexx, mode simulé).
        self::assertSame([7900, null, 0], array_values(array_intersect_key($this->dernier(), ['montant_centimes' => 0, 'prix_normal_centimes' => 0, 'reduit_restant' => 0])));
        self::assertSame('cancelled', BaseDeTest::ligne("SELECT payrexx_statut FROM abonnement WHERE id = $this->solo")['payrexx_statut'], 'Solo arrêté');
        self::assertSame(200, $n->get('/reglages/equipe')->getStatusCode());
        $paiement = BaseDeTest::ligne("SELECT id, montant_centimes FROM paiement_abonnement WHERE abonnement_id = {$tentative['id']}");
        self::assertSame(5635, (int) $paiement['montant_centimes']);
        // D-0357 : la facture du premier prélèvement porte les trois lignes, et le nom de la formule avec son accent.
        $texte = str_replace(["\u{00A0}", "\u{202F}"], ' ', implode('', \OffreGen\Tests\Outils\TextePdf::pages((string) $n->get('/abonnement/paiements/' . $paiement['id'] . '/facture.pdf')->getContent())));
        self::assertStringContainsString('Dicta Équipe', $texte);
        self::assertStringContainsString('79.00', $texte);
        self::assertStringContainsString('Solo non utilisé, 18 jours', $texte);
        self::assertStringContainsString('− 22.65', $texte);
        self::assertStringContainsString('56.35', $texte);
    }

    public function testDepuisSoloALAnneeEquipeALAnneeSeulement(): void
    {
        $this->solo('an', 42000, '2026-03-01', '2027-03-01');
        $n = $this->connecte();
        $page = (string) $n->get('/abonnement/passage?rythme=mois')->getContent();
        self::assertStringNotContainsString('href="/abonnement/passage?rythme=mois"', $page);
        self::assertStringContainsString('Équipe, à l\'année', $page);
        // 852 moins 88.65 (77 jours de 365) : 763.35.
        self::assertStringContainsString('CHF' . self::NB . '763.35', $page);
        $n->post('/abonnement/passage', ['rythme' => 'mois']);
        self::assertSame(['an', 76335, 85200], [$this->dernier()['rythme'], $this->dernier()['montant_centimes'], $this->dernier()['prix_normal_centimes']]);
    }

    public function testSansSoloPayeParPayrexxPasDePassage(): void
    {
        $n = $this->connecte();
        self::assertSame('/abonnement', $n->get('/abonnement/passage')->headers->get('Location'));
        $n->get('/reglages');
        self::assertSame('/abonnement', $n->post('/abonnement/passage', ['rythme' => 'mois'])->headers->get('Location'));
        self::assertSame(0, BaseDeTest::compter('abonnement', "artisan_id = {$this->jeu->a}"));
    }
}
