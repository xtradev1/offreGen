<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Donnees\DepotPayrexx;

/**
 * La fin d'une réduction (codes de promotion, registre D-0318) : quand le dernier prélèvement au prix réduit est
 * confirmé, Dicta remet le prix normal sur l'abonnement chez Payrexx (PUT Subscription, fonction dite expérimentale,
 * essayée le 11 décembre 2026), puis sur sa ligne. Le prélèvement suivant part au prix normal, sans annuler ni recréer
 * l'abonnement.
 *
 * Payrexx refuse ou ne répond pas : rien ne change chez nous, Xavier reçoit l'alerte « api », et le retour est retenté
 * au prélèvement suivant. D'ici là, le client paie encore le prix réduit, que Dicta accepte.
 */
final class PrixNormalPayrexx
{
    /** @param bool $simule mode simulé (PAYREXX_MODE=simule) : rien à changer chez Payrexx */
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly ?Payrexx $payrexx,
        private readonly AlertesPayrexx $alertes,
        private readonly bool $simule = false,
    ) {
    }

    /** Un prélèvement de l'abonnement $abonnementId vient d'être confirmé. */
    public function apresPaiement(int $abonnementId, \DateTimeImmutable $maintenant): void
    {
        $ligne = $this->depot->aRamener($abonnementId);
        if ($ligne === null) {
            return;
        }
        // Prélevé par Dicta (registre D-0399, pas de numéro d'abonnement chez Payrexx) : la ligne seule porte le prix.
        if (!$this->simule && $ligne['payrexx_abonnement_id'] !== null) {
            try {
                if ($this->payrexx === null) {
                    throw new PayrexxRefus("Payrexx n'est pas réglé ici.");
                }
                $this->payrexx->modifierMontant($ligne['payrexx_abonnement_id'], $ligne['prix_normal_centimes']);
            } catch (\Throwable $e) {
                $this->alertes->signaler('api', "abonnement {$ligne['numero']}\u{00A0}: fin de la réduction, prix normal de "
                    . number_format($ligne['prix_normal_centimes'] / 100, 2, '.', '') . " francs à poser à la main chez Payrexx\u{00A0}: " . $e->getMessage(), $maintenant);
                return;
            }
        }
        $this->depot->ramenerAuPrixNormal($abonnementId);
    }
}
