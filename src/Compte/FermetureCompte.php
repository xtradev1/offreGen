<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotFermetures;
use OffreGen\Donnees\DepotPayrexx;
use OffreGen\Paiement\AlertesPayrexx;
use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\PayrexxRefus;
use Psr\Clock\ClockInterface;

/**
 * Fermer un compte à la demande de son titulaire (comptes Équipe, lot 10 ; D-0111) : l'accès est coupé tout de suite,
 * pour le titulaire et ses membres ; le renouvellement s'arrête chez Payrexx ; les données partent 30 jours après
 * (Compte\SuppressionDemos), l'adresse se libère alors. Payrexx refuse la résiliation : le compte se ferme quand même
 * et Xavier reçoit l'alerte « api », pour résilier à la main.
 */
final class FermetureCompte
{
    public const JOURS_AVANT_EFFACEMENT = 30;

    /** @param bool $simule mode simulé (PAYREXX_MODE=simule) : rien à résilier chez Payrexx */
    public function __construct(
        private readonly DepotFermetures $depot,
        private readonly DepotPayrexx $payrexxDepot,
        private readonly ?Payrexx $payrexx,
        private readonly AlertesPayrexx $alertes,
        private readonly ClockInterface $horloge,
        private readonly bool $simule = false,
    ) {
    }

    public function fermer(int $artisanId): bool
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        if (!$this->depot->fermer($artisanId, $maintenant)) {
            return false;
        }
        foreach ($this->depot->abonnementsAArreter($artisanId, $maintenant) as $abonnement) {
            try {
                // Prélevé par Dicta (registre D-0399) : noter l'arrêt suffit, plus aucun prélèvement ne part.
                if (!$this->simule && $abonnement['payrexx_abonnement_id'] !== null) {
                    if ($this->payrexx === null) {
                        throw new PayrexxRefus("Payrexx n'est pas réglé ici.");
                    }
                    $this->payrexx->resilier($abonnement['payrexx_abonnement_id']);
                }
                $this->payrexxDepot->noterStatut($abonnement['id'], 'cancelled', $maintenant);
            } catch (\Throwable $e) {
                $this->alertes->signaler('api', "compte $artisanId fermé, abonnement {$abonnement['numero']} à résilier à la main chez Payrexx\u{00A0}: " . $e->getMessage(), $maintenant);
            }
        }
        return true;
    }

    public function rouvrir(int $artisanId): bool
    {
        return $this->depot->rouvrir($artisanId);
    }

    /** La date d'effacement d'un compte fermé à $fermeLe. */
    public static function effacementLe(\DateTimeImmutable $fermeLe): \DateTimeImmutable
    {
        return $fermeLe->modify('+' . self::JOURS_AVANT_EFFACEMENT . ' days');
    }
}
