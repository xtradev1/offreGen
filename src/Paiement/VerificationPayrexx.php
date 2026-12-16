<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Donnees\DepotPayrexx;

/**
 * Le filet (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, B4 ; registre D-0043) : 24 heures après l'échéance sans
 * nouvelle, Dicta demande l'état de l'abonnement à Payrexx, au plus une fois par heure (AccesPayrexx::aVerifier).
 *
 * - Payrexx dit l'abonnement en retard ou abandonné : le refus s'applique, comme par webhook.
 * - Payrexx dit l'abonnement payé plus loin que notre fin (champ de date non documenté, PLAN décision fragile 2) : la
 *   période s'ouvre, le webhook s'était perdu.
 * - Sinon, ou sans réponse : personne n'est bloqué, Xavier reçoit l'alerte « silence » et tranche (D2).
 */
final class VerificationPayrexx
{
    /** Les champs de date où Payrexx pourrait dire jusqu'où l'abonnement est payé (non vérifiés). */
    private const FINS = ['valid_until', 'validUntil', 'paidUntil', 'end'];

    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly ?Payrexx $payrexx,
        private readonly AlertesPayrexx $alertes,
        /** @var (\Closure(string, int, int|null): void)|null un courriel au client (Compte\AvisAbonnement, registre D-0268) */
        private readonly ?\Closure $avertir = null,
    ) {
    }

    /** @param array<string, mixed> $abonnement une ligne d'abonnement (id, numero, fin, payrexx_abonnement_id) */
    public function verifier(array $abonnement, \DateTimeImmutable $maintenant): void
    {
        $id = (int) $abonnement['id'];
        $payrexxId = $abonnement['payrexx_abonnement_id'] === null ? null : (int) $abonnement['payrexx_abonnement_id'];
        $fin = (string) $abonnement['fin'];
        $this->depot->noterVerification($id, $maintenant);
        $quoi = (string) $abonnement['numero'] . ', échéance du ' . $fin;
        if ($payrexxId === null && ($abonnement['payrexx_jeton'] ?? null) !== null) {
            // Prélevé par Dicta (registre D-0399) : 24 heures après l'échéance, ni prélèvement confirmé ni refus.
            $this->alertes->signaler('silence', $quoi . ' : prélèvement de Dicta sans issue (bin/prelever tourne-t-il ?)', $maintenant);
            return;
        }
        if ($this->payrexx === null || $payrexxId === null) {
            $this->alertes->signaler('silence', $quoi . ' (Payrexx non joignable d\'ici)', $maintenant);
            return;
        }
        try {
            $donnees = $this->payrexx->abonnement($payrexxId);
        } catch (PayrexxRefus $e) {
            $this->alertes->signaler('api', 'état de ' . $quoi . ' : ' . $e->getMessage(), $maintenant);
            return;
        }
        $ligne = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
        $statut = is_string($ligne['status'] ?? null) ? $ligne['status'] : '';
        if (in_array($statut, ['overdue', 'failed'], true)) {
            $this->depot->noterStatut($id, $statut, $maintenant);
            if ($this->depot->refuser($id, $maintenant) && $this->avertir !== null) {
                ($this->avertir)('refuse', $id, null);
            }
            return;
        }
        // Arrêté ou résilié chez Payrexx, webhook perdu : l'abonnement finit à sa date (D-0044), sans alerte (revue du 8 décembre, 5).
        if (in_array($statut, AccesPayrexx::FINIS, true)) {
            $this->depot->noterStatut($id, $statut, $maintenant);
            return;
        }
        foreach (self::FINS as $cle) {
            $paye = is_string($ligne[$cle] ?? null) ? substr($ligne[$cle], 0, 10) : '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $paye) === 1 && $paye > $fin) {
                $this->depot->renouveler($id, $maintenant);
                return;
            }
        }
        $this->alertes->signaler('silence', $quoi . ($statut === '' ? '' : ", statut chez Payrexx : $statut"), $maintenant);
    }
}
