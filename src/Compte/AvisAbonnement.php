<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotPayrexx;
use Psr\Log\LoggerInterface;

/**
 * Les courriels au client d'un abonnement payé par Payrexx (registre D-0219 et D-0268, maquette validée le 11 décembre
 * 2026) : premier paiement et renouvellement avec la facture jointe, prélèvement refusé, renouvellement arrêté.
 *
 * Appelé après le traitement d'un webhook (Paiement\TraitementPayrexx), par le filet (Paiement\VerificationPayrexx) et
 * par « Arrêter le renouvellement ». Un courriel qui ne part pas se note au journal et ne casse rien : un webhook en
 * échec serait renvoyé par Payrexx, alors que le paiement est déjà appliqué.
 */
final class AvisAbonnement
{
    public const OUVERT = 'ouvert';
    public const RENOUVELE = 'renouvele';
    public const REFUSE = 'refuse';
    public const ARRETE = 'arrete';
    /** Un nouveau moyen de paiement enregistré sur un abonnement payé (D-0405). */
    public const MOYEN = 'moyen';

    /**
     * @param \Closure(array{numero: string, montant_centimes: int, paye_le: string, debut: string, fin: string, marque: string|null, fin_carte: string|null, formule: string, rythme: string}, int): string $pdf
     *        la facture d'un prélèvement, en PDF, pour le compte donné (FactureAbonnement::pdfPayee)
     */
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly CourrielsAbonnement $courriels,
        private readonly \Closure $pdf,
        private readonly LoggerInterface $journal,
    ) {
    }

    /**
     * @param string $sorte une des constantes de la classe ; une autre sorte n'envoie rien
     * @param int|null $transaction la transaction de Payrexx qui porte la facture (ouvert, renouvele)
     */
    public function envoyer(string $sorte, int $abonnementId, ?int $transaction): void
    {
        $abonnement = $this->depot->pourAvis($abonnementId);
        if ($abonnement === null) {
            return;
        }
        try {
            match ($sorte) {
                self::OUVERT, self::RENOUVELE => $this->facture($sorte, $abonnement, $transaction),
                self::REFUSE => $this->courriels->envoyerRefuse($abonnement['montant_centimes'],
                    $abonnement['refuse_le'] === null ? null : Dates::depuisBase($abonnement['refuse_le']), $abonnement['courriel'],
                    $this->fermeture($abonnement)),
                self::ARRETE => $this->courriels->envoyerArrete($abonnement['formule'], $abonnement['fin'], $abonnement['courriel']),
                self::MOYEN => $this->courriels->envoyerMoyen($abonnement['formule'],
                    \OffreGen\Http\Controleur\AbonnementControleur::nomDuMoyen($abonnement['jeton_marque'], $abonnement['jeton_fin_carte']), $abonnement['courriel']),
                default => null,
            };
        } catch (\Throwable $e) {
            $this->journal->error("Abonnement {$abonnement['numero']}\u{00A0}: le courriel « $sorte » n'est pas parti\u{00A0}: " . $e->getMessage());
        }
    }

    /**
     * Le jour où la dictée ferme, pour un refus reçu avant l'échéance (D-0429) ; null quand elle est déjà fermée.
     *
     * @param array{fin: string, refuse_le: string|null} $abonnement
     */
    private function fermeture(array $abonnement): ?string
    {
        return $abonnement['refuse_le'] !== null && Abonnement::jour(Dates::depuisBase($abonnement['refuse_le']))->format('Y-m-d') < $abonnement['fin']
            ? $abonnement['fin'] : null;
    }

    /**
     * Le passage d'Équipe à Solo vient d'être programmé (D-0432, D-0435) : le courriel au titulaire.
     *
     * @param list<string> $noms les personnes qui perdent l'accès
     */
    public function passageSolo(int $abonnementId, array $noms, string $effet, string $limite): void
    {
        $abonnement = $this->depot->pourAvis($abonnementId);
        if ($abonnement === null) {
            return;
        }
        try {
            $this->courriels->envoyerPassageSolo($effet, $noms, Abonnement::montant('solo', $abonnement['rythme']), $abonnement['rythme'], $limite, $abonnement['courriel']);
        } catch (\Throwable $e) {
            $this->journal->error("Abonnement {$abonnement['numero']}\u{00A0}: le courriel du passage à Solo n'est pas parti\u{00A0}: " . $e->getMessage());
        }
    }

    /** Un prélèvement remboursé depuis l'administration (D-0405) : le courriel au titulaire. */
    public function rembourse(int $abonnementId, string $numero, int $centimes): void
    {
        $abonnement = $this->depot->pourAvis($abonnementId);
        if ($abonnement === null) {
            return;
        }
        try {
            $this->courriels->envoyerRembourse($numero, $centimes, $abonnement['courriel']);
        } catch (\Throwable $e) {
            $this->journal->error("Abonnement {$abonnement['numero']}\u{00A0}: le courriel du remboursement n'est pas parti\u{00A0}: " . $e->getMessage());
        }
    }

    /** @param array{id: int, artisan_id: int, courriel: string, formule: string, rythme: string, fin: string, prix_normal_centimes: int|null, reduit_restant: int, deduction_centimes: int|null} $abonnement */
    private function facture(string $sorte, array $abonnement, ?int $transaction): void
    {
        $paiement = $transaction === null ? null : $this->depot->paiementDe($abonnement['id'], $transaction);
        if ($paiement === null) {
            return;
        }
        $pdf = ($this->pdf)($paiement, $abonnement['artisan_id']);
        if ($sorte === self::OUVERT) {
            // Un code de promotion : lu avant que le dernier prélèvement réduit remette le prix normal (TraitementPayrexx).
            $tarif = null;
            // Le passage de Solo à Équipe (D-0357) réduit aussi le premier prélèvement : c'est une déduction, pas un tarif.
            if ($abonnement['prix_normal_centimes'] !== null && $abonnement['deduction_centimes'] === null) {
                $retour = new \DateTimeImmutable($abonnement['fin'], new \DateTimeZone('Europe/Zurich'));
                for ($i = 0; $i < $abonnement['reduit_restant']; $i++) {
                    $retour = Abonnement::periode($abonnement['rythme'], $retour)['fin'];
                }
                $tarif = ['rythme' => $abonnement['rythme'], 'paye' => $paiement['montant_centimes'], 'normal' => $abonnement['prix_normal_centimes'],
                    'periodes' => $abonnement['reduit_restant'] + 1, 'retour' => $retour->format('Y-m-d')];
            }
            $this->courriels->envoyerOuvert($abonnement['formule'], $paiement['numero'], $abonnement['courriel'], $pdf, $tarif);
            return;
        }
        $this->courriels->envoyerRenouvele($abonnement['formule'], $paiement['numero'], $abonnement['courriel'], $pdf);
    }
}
