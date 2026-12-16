<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Donnees\DepotPayrexx;

/**
 * Un compte, un seul abonnement prélevé chez Payrexx (registre D-0270). Quand un abonnement s'ouvre, les autres
 * abonnements Payrexx payés du même compte sont remplacés : résiliés chez Payrexx, puis notés comme tels.
 *
 * Le cas visé : « Payer » après un prélèvement refusé. L'artisan paie sur une nouvelle page, avec le moyen de paiement
 * de son choix ; Payrexx retenterait sinon l'ancien prélèvement sept nuits de suite (documentation marchand, lue le 11
 * décembre 2026) et pourrait le réussir, soit deux paiements pour le même mois.
 *
 * Une résiliation que Payrexx refuse n'arrête rien : le client a payé, il dicte. Xavier reçoit l'alerte « api » et
 * résilie à la main ; l'ancien abonnement reste noté tel qu'il est chez Payrexx.
 */
final class ReprisePayrexx
{
    /** @param bool $simule mode simulé (PAYREXX_MODE=simule) : rien à résilier chez Payrexx */
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly ?Payrexx $payrexx,
        private readonly AlertesPayrexx $alertes,
        private readonly bool $simule = false,
    ) {
    }

    /** L'abonnement $abonnementId vient de s'ouvrir par un premier paiement confirmé. */
    public function apresOuverture(int $abonnementId, \DateTimeImmutable $maintenant): void
    {
        foreach ($this->depot->aRemplacer($abonnementId) as $ancien) {
            $prelevable = $ancien['payrexx_abonnement_id'] !== null && !in_array($ancien['payrexx_statut'], AccesPayrexx::FINIS, true);
            if ($prelevable && !$this->simule) {
                try {
                    if ($this->payrexx === null) {
                        throw new PayrexxRefus("Payrexx n'est pas réglé ici.");
                    }
                    $this->payrexx->resilier((int) $ancien['payrexx_abonnement_id']);
                } catch (\Throwable $e) {
                    $this->alertes->signaler('api', "abonnement {$ancien['numero']} remplacé, à résilier à la main chez Payrexx (n°\u{00A0}"
                        . (int) $ancien['payrexx_abonnement_id'] . ")\u{00A0}: " . $e->getMessage(), $maintenant);
                    continue;
                }
            }
            $this->depot->remplacer($ancien['id'], $maintenant);
        }
    }
}
