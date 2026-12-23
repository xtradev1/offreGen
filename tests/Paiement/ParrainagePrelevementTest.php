<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Parrainage;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Le mois du parrain (docs/plans/2026-12-19_parrainage/PLAN.md, lot 5 ; SPEC P5 à P8, tableau 4.2 ; registre D-0526,
 * D-0527, D-0538). Le parrain reçoit son avantage quand son filleul a payé son deuxième mois (30 jours après son
 * paiement à l'année), et le prend à son prélèvement suivant : un mois par prélèvement mensuel, six au plus par
 * prélèvement annuel. B est le parrain, A le filleul. Prélèvements en mode simulé, à l'horloge : rien ne sort.
 */
final class ParrainagePrelevementTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Conteneur $c;
    private int $transaction = 100;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-12-01 09:00:00', 'UTC');
        $this->c = Monde::conteneur($this->horloge, ['PAYREXX_MODE' => 'simule']);
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        BaseDeTest::pdo()->exec("UPDATE artisan SET code_parrainage = 'KRCH42' WHERE id = {$this->jeu->b}");
        BaseDeTest::pdo()->exec('DELETE FROM code_promo');
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    /** Un compte de plus, pour les parrains à plusieurs filleuls. */
    private function compte(string $nom): int
    {
        return (new DepotArtisans($this->jeu->base))->creer($nom . '@exemple.ch', 'x', 'Entreprise ' . strtoupper($nom), false, null, $this->jeu->maintenant);
    }

    /**
     * Un abonnement payé par ce compte : moyen enregistré puis premier paiement confirmé, par le traitement des webhooks.
     * $parrain : le compte dont le code a été saisi. $reduction : une réduction déjà calculée (code de promotion).
     *
     * @param array{code_id: int|null, montant: int, normal: int, periodes: int}|null $reduction
     */
    private function abonner(int $artisan, string $quand, string $rythme = 'mois', ?int $parrain = null, string $formule = 'solo', ?array $reduction = null, string $carte = '4242'): int
    {
        $t = self::a($quand);
        $reduction ??= $parrain === null ? null : Parrainage::reductionFilleul(Abonnement::montant($formule, $rythme), $rythme);
        $ab = $this->c->abonnements(new Portee($artisan))->ouvrirPayrexx($formule, $rythme, $t, false, $reduction, null,
            $parrain === null ? null : ['id' => $parrain, 'nature' => Parrainage::PARRAIN]);
        $reference = $this->c->prefixePayrexx() . '-' . $ab['numero'];
        $envoi = fn (int $id, string $statut, array $plus = []): string => $this->c->traitementPayrexx()->traiter(['transaction' => ['id' => $id, 'status' => $statut,
            'amount' => $ab['montant_centimes'], 'referenceId' => $reference, 'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'],
            'payment' => ['brand' => 'visa', 'cardLast4' => $carte]] + $plus], $t);
        $jeton = ++$this->transaction;
        self::assertSame('enregistre', $envoi($jeton, 'authorized'));
        self::assertSame('ouvert', $envoi(++$this->transaction, 'confirmed', ['preAuthorizationId' => $jeton]));
        return (int) $ab['id'];
    }

    /** La tâche de chaque minute, à cet instant : confirmations à l'année, puis prélèvements. */
    private function prelever(string $quand): void
    {
        $this->c->parrainages()->confirmerAnnuels(self::a($quand));
        $this->c->prelevementPayrexx()->preleverTout(self::a($quand));
    }

    /** @return list<int> les montants payés par le compte, du premier au dernier */
    private function paiements(int $artisan): array
    {
        $requete = BaseDeTest::pdo()->query("SELECT p.montant_centimes FROM paiement_abonnement p JOIN abonnement a ON a.id = p.abonnement_id WHERE a.artisan_id = $artisan ORDER BY p.id");
        self::assertNotFalse($requete);
        return array_values(array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN)));
    }

    /** @return array<string, mixed> */
    private function abonnement(int $id): array
    {
        return BaseDeTest::ligne("SELECT * FROM abonnement WHERE id = $id");
    }

    /** @return array<string, mixed> */
    private function parrainage(int $filleul): array
    {
        return BaseDeTest::ligne("SELECT * FROM parrainage WHERE filleul_id = $filleul");
    }

    /** SPEC, cas 1 : 19.50 puis 39.00 pour le filleul ; le parrain paie 19.50 au prélèvement qui suit, une seule fois. */
    public function testLeParrainPrendSonMoisApresLeDeuxiemePaiementDuFilleul(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        self::assertSame([1950], $this->paiements($this->jeu->a));
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le']);

        // Le parrain renouvelle après ses 30 jours de garantie : rien n'est encore acquis.
        $this->prelever('2026-12-31 10:00:00');
        self::assertSame([3900, 3900], $this->paiements($this->jeu->b));

        // Le deuxième paiement du filleul : le mois est acquis et posé sur l'abonnement du parrain.
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame([1950, 3900], $this->paiements($this->jeu->a));
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(['2027-01-09 10:00:00', $p, null, 0], [$lien['confirme_le'], (int) $lien['pose_abonnement_id'], $lien['pris_le'], (int) $lien['regarder']]);
        $ab = $this->abonnement($p);
        self::assertSame([1950, 3900, 1], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);

        // Le prélèvement suivant du parrain : 19.50, la facture le dit, le prix normal revient.
        $this->prelever('2027-01-29 10:00:00');
        self::assertSame([3900, 3900, 1950], $this->paiements($this->jeu->b));
        $facture = BaseDeTest::ligne("SELECT * FROM paiement_abonnement WHERE abonnement_id = $p ORDER BY id DESC LIMIT 1");
        self::assertSame(['parrain', 3900, 1, null], [$facture['parrainage'], (int) $facture['prix_normal_centimes'], (int) $facture['parrainage_mois'], $facture['code_promo']]);
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(['2027-01-29 10:00:00', 1950], [$lien['pris_le'], (int) $lien['pris_centimes']]);
        $ab = $this->abonnement($p);
        self::assertSame([3900, null, 0], [(int) $ab['montant_centimes'], $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);

        $this->prelever('2027-02-26 10:00:00');
        self::assertSame([3900, 3900, 1950, 3900], $this->paiements($this->jeu->b));
    }

    /** SPEC, cas 2 et 3 : un filleul qui arrête ou qui est remboursé avant son deuxième paiement ne donne rien. */
    public function testUnFilleulPartiOuRembourseNeDonneRien(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $f = $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET payrexx_statut = 'cancelled' WHERE id = $f");
        foreach (['2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-29 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        self::assertSame([1950], $this->paiements($this->jeu->a));
        self::assertSame([3900, 3900, 3900], $this->paiements($this->jeu->b));
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le']);
        self::assertNull($this->abonnement($p)['prix_normal_centimes']);

        // Un filleul à l'année remboursé pendant la garantie : jamais confirmé, même 30 jours plus tard.
        $c = $this->compte('c');
        $fc = $this->abonner($c, '2027-02-01 09:00:00', 'an', $this->jeu->b);
        BaseDeTest::pdo()->exec("UPDATE paiement_abonnement SET rembourse_le = '2027-02-10 09:00:00', rembourse_centimes = 38500 WHERE abonnement_id = $fc");
        $this->prelever('2027-03-05 10:00:00');
        self::assertNull($this->parrainage($c)['confirme_le']);
    }

    /** SPEC, cas 4 et 5 : un filleul à l'année compte 30 jours après son paiement ; un parrain à l'année a un mois offert. */
    public function testALAnneeTrenteJoursPuisUnMoisOffert(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', 'an');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', 'an', $this->jeu->b);
        self::assertSame([38500], $this->paiements($this->jeu->a));

        $this->prelever('2027-01-08 10:00:00');
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le'], '29 jours : pas encore');
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame('2027-01-09 10:00:00', $this->parrainage($this->jeu->a)['confirme_le']);
        $ab = $this->abonnement($p);
        self::assertSame([38500, 42000, 1], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);

        // Le prélèvement annuel du parrain, 3 jours avant le 1er décembre 2027.
        $this->prelever('2027-11-28 10:00:00');
        self::assertSame([42000, 38500], $this->paiements($this->jeu->b));
        $facture = BaseDeTest::ligne("SELECT parrainage, parrainage_mois FROM paiement_abonnement WHERE abonnement_id = $p ORDER BY id DESC LIMIT 1");
        self::assertSame(['parrainage' => 'parrain', 'parrainage_mois' => 1], ['parrainage' => $facture['parrainage'], 'parrainage_mois' => (int) $facture['parrainage_mois']]);
        self::assertSame(3500, (int) $this->parrainage($this->jeu->a)['pris_centimes']);
    }

    /** SPEC, cas 8 : trois filleuls confirmés le même mois, un seul avantage par prélèvement, trois mois de suite. */
    public function testPlusieursFilleulsUnMoisParPrelevement(): void
    {
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $filleuls = [$this->jeu->a, $this->compte('c'), $this->compte('d')];
        foreach ($filleuls as $f) {
            $this->abonner($f, '2026-12-10 09:00:00', parrain: $this->jeu->b);
        }
        foreach (['2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-29 10:00:00', '2027-02-26 10:00:00', '2027-03-29 10:00:00', '2027-04-28 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        self::assertSame([3900, 3900, 1950, 1950, 1950, 3900], $this->paiements($this->jeu->b));
        self::assertSame(3, BaseDeTest::compter('parrainage', "parrain_id = {$this->jeu->b} AND pris_le IS NOT NULL AND pris_centimes = 1950"));
    }

    /** SPEC, cas 10 : un parrain à l'année avec 8 filleuls prend six mois (la moitié de l'année), deux attendent. */
    public function testUnParrainALAnneePrendSixMoisAuPlus(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', 'an');
        foreach (['a' => $this->jeu->a, 'c' => 0, 'd' => 0, 'e' => 0, 'f' => 0, 'g' => 0, 'h' => 0, 'i' => 0] as $nom => $id) {
            $this->abonner($id === 0 ? $this->compte($nom) : $id, '2026-12-10 09:00:00', 'an', $this->jeu->b);
        }
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame(8, BaseDeTest::compter('parrainage', "parrain_id = {$this->jeu->b} AND confirme_le IS NOT NULL"));
        self::assertSame(6, BaseDeTest::compter('parrainage', "pose_abonnement_id = $p"));
        self::assertSame(21000, (int) $this->abonnement($p)['montant_centimes']);

        $this->prelever('2027-11-28 10:00:00');
        self::assertSame([42000, 21000], $this->paiements($this->jeu->b));
        self::assertSame(6, (int) BaseDeTest::ligne("SELECT parrainage_mois FROM paiement_abonnement WHERE abonnement_id = $p ORDER BY id DESC LIMIT 1")['parrainage_mois']);
        // Les deux mois restants se posent sur l'année suivante.
        self::assertSame(2, BaseDeTest::compter('parrainage', "pose_abonnement_id = $p AND pris_le IS NULL"));
        self::assertSame(35000, (int) $this->abonnement($p)['montant_centimes']);
    }

    /** SPEC, cas 11 : un parrain sans abonnement garde son mois ; il le prend en s'abonnant, par la fenêtre. */
    public function testUnParrainSansAbonnementPrendSonMoisEnSAbonnant(): void
    {
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b);
        $this->prelever('2027-01-09 10:00:00');
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(['2027-01-09 10:00:00', null], [$lien['confirme_le'], $lien['pose_abonnement_id']]);

        $this->horloge->modify('2027-01-15 09:00:00');
        $n = new Navigateur($this->c);
        self::assertSame(303, $n->connecter('b@exemple.ch')->getStatusCode());
        $fenetre = (string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', str_replace("\u{00A0}", ' ', (string) $n->get('/abonnement/nouveau')->getContent()))));
        self::assertStringContainsString('CHF 19.50 le premier mois Puis CHF 39', $fenetre);
        self::assertStringContainsString("S'abonner · CHF 19.50", $fenetre);
        $page = (string) $n->post('/abonnement', ['rythme' => 'mois'])->headers->get('Location');
        $n->get($page);
        $n->post($page, ['issue' => 'accepte']);
        self::assertSame([1950], $this->paiements($this->jeu->b));
        $facture = BaseDeTest::ligne('SELECT p.parrainage, p.parrainage_mois, p.prix_normal_centimes FROM paiement_abonnement p JOIN abonnement a ON a.id = p.abonnement_id WHERE a.artisan_id = ' . $this->jeu->b);
        self::assertSame(['parrain', 1, 3900], [$facture['parrainage'], (int) $facture['parrainage_mois'], (int) $facture['prix_normal_centimes']]);
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(1950, (int) $lien['pris_centimes']);
        self::assertNotNull($lien['pris_le']);
        $ab = BaseDeTest::ligne("SELECT * FROM abonnement WHERE artisan_id = {$this->jeu->b}");
        self::assertSame([3900, null], [(int) $ab['montant_centimes'], $ab['prix_normal_centimes']]);
    }

    /** SPEC, cas 13 : un seul avantage par prélèvement, le mois attend la fin d'un code de promotion. */
    public function testLeMoisAttendLaFinDUnCodeDePromotion(): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO code_promo (id, code, mois_pourcent, duree_mois, an_pourcent, cible, fin, cree_le) VALUES (7, 'NOEL', 20, 3, 10, 'tous', '2027-06-30', '2026-12-01 08:00:00')");
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', reduction: ['code_id' => 7, 'montant' => 3120, 'normal' => 3900, 'periodes' => 3]);
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b);
        foreach (['2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-29 10:00:00', '2027-02-26 10:00:00', '2027-03-29 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        self::assertSame([3120, 3120, 3120, 1950, 3900], $this->paiements($this->jeu->b));
        self::assertSame(1950, (int) $this->parrainage($this->jeu->a)['pris_centimes']);
        self::assertNull($this->abonnement($p)['prix_normal_centimes']);
    }

    /** PLAN, décision fragile 1 : à moins de 4 jours de l'échéance du parrain, le mois attend le prélèvement d'après. */
    public function testPresDeLEcheanceLeMoisAttendLePrelevementSuivant(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b);
        $this->prelever('2026-12-31 10:00:00');
        // L'échéance du parrain tombe le 11 janvier : le 9, son prélèvement peut déjà partir.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET fin = '2027-01-11' WHERE id = $p");
        self::assertFalse($this->c->parrainages()->poser($this->jeu->b, self::a('2027-01-09 09:00:00')));
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame([3900, 3900, 3900], $this->paiements($this->jeu->b), "l'échéance en cours part au prix normal");
        self::assertSame([1950, 3900], [(int) $this->abonnement($p)['montant_centimes'], (int) $this->abonnement($p)['prix_normal_centimes']], 'le mois est posé sur la suivante');
    }

    /**
     * PLAN, lot 6 : le prélèvement réduit du parrain est refusé, il paie de nouveau par « Payer ». Le mois lui est rendu,
     * il paie le prix normal, puis prend son mois une seule fois au prélèvement suivant. Sans cette règle, le nouvel
     * abonnement gardait le prix réduit pour toujours (Abonnement::montantDeReprise, 30 jours au prix payé).
     */
    public function testApresUnRefusLeParrainGardeSonMoisUneSeuleFois(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame(1950, (int) $this->abonnement($p)['montant_centimes']);
        // Le prélèvement du 1er février est refusé ; le 2 février, l'abonnement est refusé et le parrain clique « Payer ».
        BaseDeTest::pdo()->exec("UPDATE abonnement SET refuse_le = '2027-02-01 09:00:00' WHERE id = $p");
        $t = self::a('2027-02-02 09:00:00');
        $neuf = $this->c->abonnements(new Portee($this->jeu->b))->ouvrirPayrexx('solo', 'mois', $t, true);
        self::assertSame([3900, null, 0], [(int) $neuf['montant_centimes'], $neuf['prix_normal_centimes'], (int) $neuf['reduit_restant']]);
        // Revue du 21 décembre : l'abonnement refusé n'est pas touché, un essai réduit peut encore être confirmé par Payrexx.
        self::assertSame($p, (int) $this->parrainage($this->jeu->a)['pose_abonnement_id']);
        self::assertSame([1950, 3900], [(int) $this->abonnement($p)['montant_centimes'], (int) $this->abonnement($p)['prix_normal_centimes']]);

        $reference = $this->c->prefixePayrexx() . '-' . $neuf['numero'];
        foreach ([[951, 'authorized', []], [952, 'confirmed', ['preAuthorizationId' => 951]]] as [$id, $statut, $plus]) {
            $this->c->traitementPayrexx()->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => 3900, 'referenceId' => $reference,
                'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => '4242']] + $plus], $t);
        }
        $ab = $this->abonnement((int) $neuf['id']);
        self::assertSame(['paye', 1950, 3900, 1], [$ab['statut'], (int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant']], 'le mois se pose sur le nouvel abonnement');
        self::assertSame((int) $neuf['id'], (int) $this->parrainage($this->jeu->a)['pose_abonnement_id']);

        // Les deux prélèvements suivants du nouvel abonnement : 19.50 une fois, puis 39.00.
        $this->prelever('2027-03-04 10:00:00');
        $this->prelever('2027-03-30 10:00:00');
        $payes = BaseDeTest::pdo()->query('SELECT montant_centimes FROM paiement_abonnement WHERE abonnement_id = ' . (int) $neuf['id'] . ' ORDER BY id');
        self::assertNotFalse($payes);
        self::assertSame([3900, 1950, 3900], array_map('intval', $payes->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(1, BaseDeTest::compter('parrainage', 'pris_le IS NOT NULL AND pris_centimes = 1950'));
    }

    /**
     * SPEC, cas 16 : le prélèvement réduit du parrain est refusé, puis repasse sur la même échéance. Le mois reste posé
     * après le refus et n'est pris qu'une fois, au paiement. Les webhooks ont la forme de la page de paiement imitée.
     */
    public function testUnPrelevementRefusePuisPayePrendLeMoisUneSeuleFois(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        $ab = $this->abonnement($p);
        self::assertSame([1950, 3900, 1, '2027-02-01'], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant'], $ab['fin']]);
        $envoi = fn (int $id, string $statut, string $quand): string => $this->c->traitementPayrexx()->traiter(['transaction' => [
            'id' => $id, 'status' => $statut, 'amount' => 1950, 'currency' => 'CHF', 'payment' => ['brand' => 'visa', 'cardLast4' => '4242'],
            'invoice' => ['referenceId' => $this->c->prefixePayrexx() . '-' . $ab['numero']],
            'subscription' => ['id' => 900_000 + $p, 'valid_until' => '2027-02-01', 'paymentInterval' => 'P1M'],
        ]], self::a($quand));

        // Refusé : rien n'est payé, le mois reste posé sur cette échéance, à 19.50.
        $refus = $envoi(971, 'declined', '2027-01-29 10:00:00');
        self::assertSame([3900, 3900], $this->paiements($this->jeu->b), $refus);
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame([$p, null], [(int) $lien['pose_abonnement_id'], $lien['pris_le']]);
        $ab = $this->abonnement($p);
        self::assertSame([1950, 3900, 1], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);

        // Le lendemain, le paiement passe : 19.50, le mois est pris, le prix normal revient.
        $paye = $envoi(972, 'confirmed', '2027-01-30 10:00:00');
        self::assertSame([3900, 3900, 1950], $this->paiements($this->jeu->b), $paye);
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(['2027-01-30 10:00:00', 1950], [$lien['pris_le'], (int) $lien['pris_centimes']]);
        $ab = $this->abonnement($p);
        self::assertSame([3900, null, 0], [(int) $ab['montant_centimes'], $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);

        // Le prélèvement d'après : 39.00, une seule ligne de parrainage prise.
        $this->prelever('2027-02-26 10:00:00');
        self::assertSame([3900, 3900, 1950, 3900], $this->paiements($this->jeu->b));
        self::assertSame(1, BaseDeTest::compter('parrainage', 'pris_le IS NOT NULL'));
    }

    /**
     * Revue du 21 décembre (H1), SPEC P6 et cas 5 : un parrain à l'année cumule les mois acquis au fil de l'année sur
     * son prochain prélèvement annuel. Deux filleuls confirmés à dix jours d'écart : 420.00 moins deux fois 35.00.
     */
    public function testUnParrainALAnneeCumuleSesMoisAuFilDeLAnnee(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', 'an');
        $c = $this->compte('c');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->abonner($c, '2026-12-20 09:00:00', parrain: $this->jeu->b, carte: '2222');
        $this->prelever('2027-01-09 10:00:00');
        $ab = $this->abonnement($p);
        self::assertSame([38500, 42000], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes']], 'un premier mois offert');
        $this->prelever('2027-01-19 10:00:00');
        $ab = $this->abonnement($p);
        self::assertSame([35000, 42000, 1], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], (int) $ab['reduit_restant']], 'le deuxième mois rejoint le premier');
        self::assertSame(2, BaseDeTest::compter('parrainage', "pose_abonnement_id = $p AND pris_le IS NULL"));

        // Le prélèvement annuel, trois jours avant le 1er décembre 2027 : 350.00, deux mois pris à 35.00, puis le prix normal.
        $this->prelever('2027-11-28 10:00:00');
        self::assertSame([42000, 35000], $this->paiements($this->jeu->b));
        self::assertSame(2, BaseDeTest::compter('parrainage', "pose_abonnement_id = $p AND pris_centimes = 3500"));
        $ab = $this->abonnement($p);
        self::assertSame([42000, null], [(int) $ab['montant_centimes'], $ab['prix_normal_centimes']]);
    }

    /**
     * Revue du 21 décembre (H2) : un parrain en Équipe programme son passage à Solo avec un mois posé. Le mois lui est
     * rendu ; le prélèvement au prix de Solo ne le consomme pas, même si le mois était resté posé.
     */
    public function testUnPassageASoloProgrammeNeConsommePasLeMois(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', formule: 'equipe');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        $ab = $this->abonnement($p);
        self::assertSame([3950, 7900, '2027-02-01'], [(int) $ab['montant_centimes'], (int) $ab['prix_normal_centimes'], $ab['fin']]);

        // Sans le geste qui rend le mois (prélèvement déjà parti) : payé au prix de Solo, le mois n'est pas marqué pris.
        self::assertTrue($this->c->depotPayrexx()->programmerSolo($p, '2027-02-01'));
        $this->prelever('2027-01-29 10:00:00');
        self::assertSame([7900, 7900, 3900], $this->paiements($this->jeu->b));
        self::assertNull($this->parrainage($this->jeu->a)['pris_le'], 'aucun rabais reçu : le mois reste dû');
        $facture = BaseDeTest::ligne("SELECT * FROM paiement_abonnement WHERE abonnement_id = $p ORDER BY id DESC LIMIT 1");
        self::assertNull($facture['parrainage'], 'la facture ne dit aucun rabais de parrainage');
    }

    /** Le geste « Passer à Solo » rend le mois posé : l'abonnement retrouve son prix, le mois attend le prochain tour. */
    public function testProgrammerSoloRendLeMoisPose(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00', formule: 'equipe');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame(3950, (int) $this->abonnement($p)['montant_centimes']);
        self::assertSame(1, $this->c->parrainages()->rendre($p));
        $ab = $this->abonnement($p);
        self::assertSame([7900, null, 0], [(int) $ab['montant_centimes'], $ab['prix_normal_centimes'], (int) $ab['reduit_restant']]);
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame([null, null], [$lien['pose_abonnement_id'], $lien['pris_le']]);
        self::assertNotNull($lien['confirme_le'], 'le mois reste acquis');
        // « Garder Équipe » : le mois se repose tout de suite.
        self::assertTrue($this->c->parrainages()->poser($this->jeu->b, self::a('2027-01-10 09:00:00')));
        self::assertSame(3950, (int) $this->abonnement($p)['montant_centimes']);
    }

    /**
     * Revue du 21 décembre (M3) : le paiement d'un passage à Équipe, cinq jours après le premier, n'est pas un deuxième
     * mois. Le parrainage attend un paiement venu au moins 27 jours après le premier (D-0526 : « deuxième mois »).
     */
    public function testLePaiementDUnPassageAEquipeNEstPasUnDeuxiemeMois(): void
    {
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $solo = $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $t = self::a('2026-12-15 09:00:00');
        $equipe = $this->c->abonnements(new Portee($this->jeu->a))->ouvrirPayrexx('equipe', 'mois', $t, false, null, ['centimes' => 1600, 'jours' => 25]);
        $reference = $this->c->prefixePayrexx() . '-' . $equipe['numero'];
        foreach ([[961, 'authorized', []], [962, 'confirmed', ['preAuthorizationId' => 961]]] as [$id, $statut, $plus]) {
            $this->c->traitementPayrexx()->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => $equipe['montant_centimes'], 'referenceId' => $reference,
                'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => '1111']] + $plus], $t);
        }
        self::assertSame([1950, 6300], $this->paiements($this->jeu->a), 'témoin : le passage est payé');
        self::assertNotSame($solo, (int) $equipe['id']);
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le'], 'deux paiements en cinq jours ne font pas un deuxième mois');

        // Le premier renouvellement d'Équipe, après la garantie : le parrainage est confirmé.
        $this->prelever('2027-01-14 10:00:00');
        self::assertSame([1950, 6300, 7900], $this->paiements($this->jeu->a));
        self::assertSame('2027-01-14 10:00:00', $this->parrainage($this->jeu->a)['confirme_le']);
    }

    /**
     * Revue du 21 décembre (M4, P8) : un parrain qui a arrêté son renouvellement avec un mois posé le retrouve quand il
     * s'abonne de nouveau.
     */
    public function testUnParrainQuiRevientRetrouveSonMois(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        self::assertSame($p, (int) $this->parrainage($this->jeu->a)['pose_abonnement_id']);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET payrexx_statut = 'in_notice' WHERE id = $p");
        $credit = $this->c->parrainages()->reductionEnAttente($this->jeu->b, 3900, 'mois', self::a('2027-02-05 09:00:00'));
        self::assertNotNull($credit);
        self::assertSame([1950, 3900], [$credit['montant'], $credit['normal']]);
        self::assertNull($this->parrainage($this->jeu->a)['pose_abonnement_id']);
        self::assertSame([3900, null], [(int) $this->abonnement($p)['montant_centimes'], $this->abonnement($p)['prix_normal_centimes']]);
    }

    /**
     * Revue du 21 décembre (M2), SPEC cas 3 et P5 : un filleul à l'année dont le remboursement est demandé n'est pas
     * confirmé ; remboursé après sa confirmation, le mois pas encore pris est retiré au parrain.
     */
    public function testUnFilleulRembourseApresCoupNeDonneRien(): void
    {
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $f = $this->abonner($this->jeu->a, '2026-12-10 09:00:00', 'an', parrain: $this->jeu->b, carte: '1111');
        $this->prelever('2026-12-31 10:00:00');
        BaseDeTest::pdo()->exec("UPDATE paiement_abonnement SET rembourse_demande_le = '2027-01-08 09:00:00' WHERE abonnement_id = $f");
        $this->prelever('2027-01-10 10:00:00');
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le'], 'un remboursement demandé retient la confirmation');
        BaseDeTest::pdo()->exec("UPDATE paiement_abonnement SET rembourse_demande_le = NULL WHERE abonnement_id = $f");
        $this->prelever('2027-01-10 10:05:00');
        self::assertSame($p, (int) $this->parrainage($this->jeu->a)['pose_abonnement_id'], 'témoin : confirmé et posé');
        self::assertSame(1950, (int) $this->abonnement($p)['montant_centimes']);

        BaseDeTest::pdo()->exec("UPDATE paiement_abonnement SET rembourse_le = '2027-01-12 09:00:00', rembourse_centimes = montant_centimes WHERE abonnement_id = $f");
        $this->c->parrainages()->apresRemboursement($f, self::a('2027-01-12 09:00:00'));
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame([null, null, null], [$lien['confirme_le'], $lien['pose_abonnement_id'], $lien['pris_le']]);
        self::assertSame([3900, null], [(int) $this->abonnement($p)['montant_centimes'], $this->abonnement($p)['prix_normal_centimes']]);
    }

    /** SPEC, cas 6 et 7, P7 : chacun reçoit l'avantage de son propre abonnement. Équipe : 39.50 ; Solo : 19.50. */
    public function testChacunRecoitLAvantageDeSonAbonnement(): void
    {
        $d = $this->compte('d');
        $e = $this->compte('e');
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00', formule: 'equipe');
        $this->abonner($d, '2026-12-01 09:00:00', carte: '3333');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $this->abonner($e, '2026-12-10 09:00:00', parrain: $d, formule: 'equipe', carte: '4444');
        self::assertSame([[1950], [3950]], [$this->paiements($this->jeu->a), $this->paiements($e)]);
        foreach (['2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-29 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        self::assertSame([7900, 7900, 3950], $this->paiements($this->jeu->b), 'parrain en Équipe, filleul en Solo');
        self::assertSame([3900, 3900, 1950], $this->paiements($d), 'parrain en Solo, filleul en Équipe');
        self::assertSame([3950, 7900], $this->paiements($e));
    }

    /** SPEC, cas 12 : un parrain qui est lui-même filleul prend son premier mois comme filleul, puis son mois de parrain. */
    public function testUnParrainQuiEstAussiFilleul(): void
    {
        $d = $this->compte('d');
        $this->abonner($d, '2026-11-20 09:00:00', carte: '3333');
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00', parrain: $d);
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        foreach (['2026-12-20 10:00:00', '2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-19 10:00:00', '2027-01-29 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        self::assertSame([1950, 3900, 1950], $this->paiements($this->jeu->b), 'filleul, puis prix normal, puis son mois de parrain');
        self::assertNotNull($this->parrainage($this->jeu->b)['confirme_le'], 'son propre parrain a acquis un mois');
        self::assertSame(1, BaseDeTest::compter('parrainage', "parrain_id = {$this->jeu->b} AND pris_centimes = 1950"));
    }

    /**
     * Le site de test tourne avec APP_ENV=prod et des périodes d'un jour (PAYREXX_INTERVALLE_TEST) : le deuxième paiement,
     * le lendemain, y compte comme le deuxième mois. En production (live), le même réglage oublié ne raccourcit rien.
     */
    public function testLeDelaiDuDeuxiemeMoisSuitLesPeriodesDuSiteDeTest(): void
    {
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '1111');
        $ab = (int) $this->parrainage($this->jeu->a)['abonnement_id'];
        BaseDeTest::pdo()->exec("INSERT INTO paiement_abonnement (abonnement_id, numero, transaction_id, montant_centimes, debut, fin, paye_le)
            SELECT abonnement_id, CONCAT(numero, 'B'), transaction_id + 5000, 3900, debut, fin, '2026-12-11 09:00:00' FROM paiement_abonnement WHERE abonnement_id = $ab");
        $env = ['APP_ENV' => 'prod', 'PAYREXX_INTERVALLE_TEST' => 'P1D'];
        Monde::conteneur($this->horloge, $env + ['PAYREXX_MODE' => 'live'])->parrainages()->apresPaiement($ab, self::a('2026-12-11 09:00:00'));
        self::assertNull($this->parrainage($this->jeu->a)['confirme_le'], 'production : 27 jours');
        Monde::conteneur($this->horloge, $env + ['PAYREXX_MODE' => 'test'])->parrainages()->apresPaiement($ab, self::a('2026-12-11 09:00:00'));
        self::assertSame('2026-12-11 09:00:00', $this->parrainage($this->jeu->a)['confirme_le'], 'site de test : le lendemain');
    }

    /** SPEC P14 : le même moyen de paiement des deux côtés se marque « à regarder », sans rien bloquer. */
    public function testLeMemeMoyenDePaiementSeMarque(): void
    {
        $this->abonner($this->jeu->b, '2026-12-01 09:00:00', carte: '4242');
        $this->abonner($this->jeu->a, '2026-12-10 09:00:00', parrain: $this->jeu->b, carte: '4242');
        $this->prelever('2026-12-31 10:00:00');
        $this->prelever('2027-01-09 10:00:00');
        $lien = $this->parrainage($this->jeu->a);
        self::assertNotNull($lien['confirme_le']);
        self::assertSame(1, (int) $lien['regarder']);
    }

    /** D-0528 : le code d'un commercial ne lui donne aucun mois ; le parrainage est confirmé, jamais posé. */
    public function testUnCommercialNeRecoitAucunMois(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->b}");
        $p = $this->abonner($this->jeu->b, '2026-12-01 09:00:00');
        $ab = $this->c->abonnements(new Portee($this->jeu->a))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-10 09:00:00'), false,
            Parrainage::reductionFilleul(3900, 'mois'), null, ['id' => $this->jeu->b, 'nature' => Parrainage::COMMERCIAL]);
        $reference = $this->c->prefixePayrexx() . '-' . $ab['numero'];
        foreach ([[901, 'authorized', []], [902, 'confirmed', ['preAuthorizationId' => 901]]] as [$id, $statut, $plus]) {
            $this->c->traitementPayrexx()->traiter(['transaction' => ['id' => $id, 'status' => $statut, 'amount' => 1950, 'referenceId' => $reference,
                'invoice' => ['referenceId' => $reference, 'currency' => 'CHF'], 'payment' => ['brand' => 'visa', 'cardLast4' => '1111']] + $plus], self::a('2026-12-10 09:00:00'));
        }
        foreach (['2026-12-31 10:00:00', '2027-01-09 10:00:00', '2027-01-29 10:00:00'] as $jour) {
            $this->prelever($jour);
        }
        $lien = $this->parrainage($this->jeu->a);
        self::assertSame(['commercial', null], [$lien['nature'], $lien['pose_abonnement_id']]);
        self::assertNotNull($lien['confirme_le']);
        self::assertSame([3900, 3900, 3900], $this->paiements($this->jeu->b));
        self::assertNull($this->abonnement($p)['prix_normal_centimes']);
    }
}
