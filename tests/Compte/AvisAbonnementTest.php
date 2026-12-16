<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\AvisAbonnement;
use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Donnees\Portee;
use OffreGen\Paiement\TraitementPayrexx;
use OffreGen\Systeme\Messagerie;
use OffreGen\Systeme\MessageriePieces;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Les quatre courriels de l'abonnement payé par Payrexx (registre D-0268, maquette validée le 11 décembre 2026) : premier
 * paiement et renouvellement avec la facture jointe, prélèvement refusé, renouvellement arrêté. Tous signés « Dicta ».
 */
final class AvisAbonnementTest extends TestCase
{
    private const NB = "\u{00A0}";

    private Jeu $jeu;
    private MessagerieAvecPieces $messagerie;
    private JournalNote $journal;
    private AvisAbonnement $avis;
    private TraitementPayrexx $traitement;
    /** @var array<string, mixed> */
    private array $abonnement;
    private string $courriel;
    /** @var list<array{numero: string, artisan: int}> les factures demandées au moteur de PDF */
    private array $factures = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->messagerie = new MessagerieAvecPieces();
        $this->journal = new JournalNote();
        $this->avis = $this->avis($this->messagerie);
        $this->traitement = new TraitementPayrexx(new DepotPayrexx($this->jeu->base), 'test', static function (): void {
        });
        $this->abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:00:00'));
        $this->courriel = (string) BaseDeTest::ligne('SELECT courriel FROM artisan WHERE id = ' . $this->jeu->a)['courriel'];
    }

    private function avis(Messagerie $messagerie): AvisAbonnement
    {
        $courriels = new CourrielsAbonnement($messagerie, new MockClock('2026-12-07 10:00:00'), 'Xavier Freléchoz', 'contact@exemple.ch', 'Dicta', 'https://dicta.exemple');
        return new AvisAbonnement(new DepotPayrexx($this->jeu->base), $courriels, function (array $paiement, int $artisanId): string {
            $this->factures[] = ['numero' => $paiement['numero'], 'artisan' => $artisanId];
            return '%PDF-essai ' . $paiement['numero'];
        }, $this->journal);
    }

    private static function a(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    private function id(): int
    {
        return (int) $this->abonnement['id'];
    }

    private function payer(int $transaction, string $quand, bool $premier): void
    {
        $corps = ['transaction' => ['id' => $transaction, 'status' => 'confirmed', 'amount' => 3900, 'subscription' => ['id' => 77]]];
        if ($premier) {
            $corps['transaction']['invoice'] = ['referenceId' => 'test-' . $this->abonnement['numero'], 'currency' => 'CHF'];
        }
        $this->traitement->traiter($corps, self::a($quand));
    }

    public function testLePremierPaiementEnvoieLAbonnementOuvertEtSaFacture(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $this->avis->envoyer('ouvert', $this->id(), 1001);

        self::assertCount(1, $this->messagerie->recus);
        $c = $this->messagerie->recus[0];
        self::assertSame($this->courriel, $c['a']);
        self::assertSame('Votre abonnement Dicta Solo', $c['sujet']);
        self::assertStringContainsString('Votre abonnement Dicta Solo est ouvert.', $c['texte']);
        self::assertStringContainsString('Votre paiement est bien arrivé, la facture est jointe.', $c['texte']);
        self::assertStringContainsString('https://dicta.exemple/abonnement', $c['texte']);
        self::assertSame('Facture-' . $this->abonnement['numero'] . '.pdf', $c['piece']);
        self::assertSame('%PDF-essai ' . $this->abonnement['numero'], $c['contenu']);
        self::assertSame('contact@exemple.ch', $c['repondre']);
        self::assertSame([['numero' => $this->abonnement['numero'], 'artisan' => $this->jeu->a]], $this->factures);
        self::assertStringNotContainsString('Xavier', $c['texte'], 'registre D-0268 : tous signés « Dicta »');
        self::assertStringEndsWith('Dicta', rtrim($c['texte']));
    }

    /** Un code de promotion (registre D-0225, D-0339) : le tarif préférentiel et le jour du retour au prix normal. */
    public function testLePremierPaiementAvecUnCodeDitLeTarifEtLeRetourAuPrixNormal(): void
    {
        $depot = new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a));
        $this->abonnement = $depot->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:01:00'), false, ['code_id' => 1, 'montant' => 3120, 'normal' => 3900, 'periodes' => 3]);
        $this->traitement->traiter(['transaction' => ['id' => 1001, 'status' => 'confirmed', 'amount' => 3120, 'subscription' => ['id' => 77],
            'invoice' => ['referenceId' => 'test-' . $this->abonnement['numero'], 'currency' => 'CHF']]], self::a('2026-12-07 09:02:00'));
        $this->avis->envoyer('ouvert', $this->id(), 1001);

        self::assertCount(1, $this->messagerie->recus);
        $texte = str_replace("\u{00A0}", ' ', $this->messagerie->recus[0]['texte']);
        self::assertStringContainsString('Votre paiement est bien arrivé, la facture est jointe.', $texte);
        self::assertStringContainsString('Votre tarif préférentiel est activé : CHF 31.20 par mois pendant 3 mois. Vous passerez au tarif normal de CHF 39 par mois le 7 mars 2027.', $texte);
        self::assertStringContainsString("activé\u{00A0}: CHF\u{00A0}31.20", $this->messagerie->recus[0]['texte'], 'espaces insécables');
    }

    /** Un seul mois réduit (D-0351) : « le premier mois », et le prix normal au prélèvement suivant. */
    public function testUnSeulMoisReduitDitLePremierMois(): void
    {
        $depot = new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a));
        $this->abonnement = $depot->ouvrirPayrexx('solo', 'mois', self::a('2026-12-07 09:01:00'), false, ['code_id' => 1, 'montant' => 3120, 'normal' => 3900, 'periodes' => 1]);
        $this->traitement->traiter(['transaction' => ['id' => 1001, 'status' => 'confirmed', 'amount' => 3120, 'subscription' => ['id' => 77],
            'invoice' => ['referenceId' => 'test-' . $this->abonnement['numero'], 'currency' => 'CHF']]], self::a('2026-12-07 09:02:00'));
        $this->avis->envoyer('ouvert', $this->id(), 1001);

        $texte = $this->messagerie->recus[0]['texte'];
        self::assertStringContainsString("Votre tarif préférentiel est activé\u{00A0}: CHF\u{00A0}31.20 le premier mois. Vous passerez au tarif normal de CHF\u{00A0}39 par mois le 7\u{00A0}janvier\u{00A0}2027.", $texte);
        self::assertStringNotContainsString('pendant 1', str_replace("\u{00A0}", ' ', $texte));
    }

    public function testLaPremiereAnneeReduiteDitLePrixDeLAnSuivant(): void
    {
        $depot = new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a));
        $this->abonnement = $depot->ouvrirPayrexx('solo', 'an', self::a('2026-12-07 09:01:00'), false, ['code_id' => 1, 'montant' => 37800, 'normal' => 42000, 'periodes' => 1]);
        $this->traitement->traiter(['transaction' => ['id' => 1001, 'status' => 'confirmed', 'amount' => 37800, 'subscription' => ['id' => 77],
            'invoice' => ['referenceId' => 'test-' . $this->abonnement['numero'], 'currency' => 'CHF']]], self::a('2026-12-07 09:02:00'));
        $this->avis->envoyer('ouvert', $this->id(), 1001);

        self::assertStringContainsString('Votre tarif préférentiel est activé : CHF 378 la première année. Vous passerez au tarif normal de CHF 420 par an le 7 décembre 2027.',
            str_replace("\u{00A0}", ' ', $this->messagerie->recus[0]['texte']));
    }

    public function testChaqueRenouvellementEnvoieSaFacture(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $this->payer(1002, '2027-01-07 03:10:00', false);
        $this->avis->envoyer('renouvele', $this->id(), 1002);

        self::assertCount(1, $this->messagerie->recus);
        $c = $this->messagerie->recus[0];
        self::assertSame('Votre facture Dicta Solo', $c['sujet']);
        self::assertStringContainsString('Paiement reçu, merci', $c['texte']);
        self::assertStringContainsString('La facture est jointe.', $c['texte']);
        self::assertStringNotContainsString('https://', $c['texte'], 'pas de bouton dans ce courriel');
        self::assertSame('Facture-' . $this->abonnement['numero'] . '-02.pdf', $c['piece']);
    }

    public function testLePrelevementRefuseDitLeMontantEtLeJour(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $this->traitement->traiter(['transaction' => ['id' => 1003, 'status' => 'declined', 'amount' => 3900, 'subscription' => ['id' => 77]]], self::a('2027-01-07 03:10:00'));
        $this->avis->envoyer('refuse', $this->id(), 1003);

        self::assertCount(1, $this->messagerie->recus);
        $c = $this->messagerie->recus[0];
        self::assertSame("Votre paiement Dicta n'a pas abouti", $c['sujet']);
        self::assertStringContainsString('Paiement refusé', $c['texte']);
        self::assertStringContainsString('Le prélèvement de CHF' . self::NB . '39 du 7 janvier 2027 a été refusé.', $c['texte']);
        self::assertStringContainsString('La dictée est fermée. Vos offres restent accessibles.', $c['texte']);
        self::assertStringContainsString('https://dicta.exemple/abonnement', $c['texte']);
        self::assertStringContainsString('Une question' . self::NB . '? Répondez simplement à ce courriel.', $c['texte']);
        self::assertNull($c['piece']);
    }

    /** D-0429 : refusé avant l'échéance, le courriel dit le jour où la dictée fermera et mène au changement de moyen. */
    public function testUnRefusAvantLEcheanceDitQuandLaDicteeFerme(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        BaseDeTest::pdo()->exec("UPDATE abonnement SET refuse_le = '2027-01-03 23:30:00' WHERE id = " . $this->id());
        $this->avis->envoyer('refuse', $this->id(), 1003);

        $c = $this->messagerie->recus[0];
        self::assertStringContainsString('Le prélèvement de CHF' . self::NB . '39 du 4 janvier 2027 a été refusé.', $c['texte']);
        self::assertStringContainsString('Sans paiement, la dictée ferme le 7 janvier 2027. Changez de moyen de paiement' . self::NB . ': Dicta réessaie aussitôt.', $c['texte']);
        self::assertStringNotContainsString('La dictée est fermée', $c['texte']);
    }

    /** Passage d'Équipe à Solo programmé (D-0435) : le courriel au titulaire. */
    public function testLePassageASoloDitQuiPerdLAccesEtQuand(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $this->avis->passageSolo($this->id(), ['Noé Essai', 'Léa Essai'], '2027-01-07', '2027-01-04');

        $c = $this->messagerie->recus[0];
        self::assertSame('Passage à Solo le 7 janvier 2027', $c['sujet']);
        self::assertStringContainsString('Votre abonnement passe à Solo le 7 janvier 2027. Jusque-là, rien ne change.', $c['texte']);
        self::assertStringContainsString("Ce jour-là, Noé Essai et Léa Essai perdent l'accès à Dicta. Leurs offres restent dans votre compte. Ensuite, CHF" . self::NB . '39 par mois.', $c['texte']);
        self::assertStringContainsString("Vous changez d'avis" . self::NB . '? «' . self::NB . 'Garder Équipe' . self::NB . '» dans Abonnement, avant le 4 janvier 2027.', $c['texte']);
    }

    public function testLeRenouvellementArreteDitJusquAQuand(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $this->avis->envoyer('arrete', $this->id(), null);

        self::assertCount(1, $this->messagerie->recus);
        $c = $this->messagerie->recus[0];
        self::assertSame('Votre renouvellement Dicta est arrêté', $c['sujet']);
        self::assertStringContainsString('Votre renouvellement est arrêté.', $c['texte']);
        self::assertStringContainsString("Votre demande est bien prise en compte. Votre abonnement Dicta Solo reste ouvert jusqu'au 7 janvier 2027. Vos offres restent accessibles ensuite.", $c['texte']);
        self::assertStringContainsString('Quelque chose ne vous convenait pas' . self::NB . '? Dites-le en répondant à ce courriel' . self::NB . ': il y a souvent une solution.', $c['texte']);
        self::assertStringNotContainsString('Xavier', $c['texte'], 'registre D-0268 : tous signés « Dicta »');
        self::assertNull($c['piece']);
    }

    /** Un courriel qui ne part pas ne doit jamais faire échouer le webhook : Payrexx renverrait, et rien ne s'ouvrirait. */
    public function testUnePanneDeMessagerieSeNoteSansRienCasser(): void
    {
        $this->payer(1001, '2026-12-07 09:02:00', true);
        $panne = new class implements Messagerie {
            public function envoyer(string $destinataire, string $sujet, string $texte): void
            {
                throw new \RuntimeException('serveur de courriel injoignable');
            }
        };
        $this->avis($panne)->envoyer('ouvert', $this->id(), 1001);
        $this->avis($panne)->envoyer('refuse', $this->id(), null);

        self::assertCount(2, $this->journal->erreurs);
        self::assertStringContainsString($this->abonnement['numero'], $this->journal->erreurs[0]);
    }

    /** Sans paiement noté ou sans abonnement, rien ne part et rien ne casse. */
    public function testSansPaiementNoteRienNePart(): void
    {
        $this->avis->envoyer('ouvert', $this->id(), 4242);
        $this->avis->envoyer('renouvele', 999999, 1);
        $this->avis->envoyer('sorte inconnue', $this->id(), null);

        self::assertSame([], $this->messagerie->recus);
    }
}

/** Les courriels envoyés, pièce jointe comprise, gardés pour le test. */
final class MessagerieAvecPieces implements MessageriePieces
{
    /** @var list<array{a: string, sujet: string, texte: string, piece: string|null, contenu: string|null, repondre: string|null}> */
    public array $recus = [];

    public function envoyer(string $destinataire, string $sujet, string $texte): void
    {
        $this->recus[] = ['a' => $destinataire, 'sujet' => $sujet, 'texte' => $texte, 'piece' => null, 'contenu' => null, 'repondre' => null];
    }

    public function envoyerMisEnForme(string $destinataire, string $sujet, string $texte, string $html, ?string $repondreA = null): void
    {
        $this->recus[] = ['a' => $destinataire, 'sujet' => $sujet, 'texte' => $texte, 'piece' => null, 'contenu' => null, 'repondre' => $repondreA];
    }

    public function envoyerAvecPiece(string $destinataire, string $sujet, string $texte, string $html, string $nomPiece, string $contenu, ?string $repondreA = null): void
    {
        $this->recus[] = ['a' => $destinataire, 'sujet' => $sujet, 'texte' => $texte, 'piece' => $nomPiece, 'contenu' => $contenu, 'repondre' => $repondreA];
    }
}

/** Les erreurs écrites au journal, gardées pour le test. */
final class JournalNote extends AbstractLogger
{
    /** @var list<string> */
    public array $erreurs = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if ($level === 'error') {
            $this->erreurs[] = (string) $message;
        }
    }
}
