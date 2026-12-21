<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotParrainages;
use OffreGen\Donnees\DepotPayrexx;

/**
 * Ce qui suit un paiement pour les parrainages (docs/plans/2026-12-19_parrainage/PLAN.md, lot 5 ; SPEC P5 à P8) : le
 * deuxième paiement d'un filleul confirme le parrainage, et le mois acquis se pose sur le prochain prélèvement du
 * parrain. Un seul avantage par prélèvement : un mois qui ne peut pas se poser attend, et se pose après le prélèvement
 * suivant du parrain.
 */
final class Parrainages
{
    /**
     * @param int $avanceJours les jours d'avance d'un prélèvement sur l'échéance (DepotPayrexx::avanceJours)
     * @param (\Closure(int): void)|null $acquis ce qui suit un mois acquis par ce parrain (le courriel, lot 10)
     * @param int $delaiJours les jours entre le premier paiement d'un filleul et celui qui compte comme son deuxième mois
     */
    public function __construct(
        private readonly DepotParrainages $depot,
        private readonly int $avanceJours,
        private readonly ?\Closure $acquis = null,
        private readonly int $delaiJours = Parrainage::SECOND_PAIEMENT_JOURS,
    ) {
    }

    /** Un prélèvement de cet abonnement vient d'être confirmé, et son prix normal est revenu s'il était réduit. */
    public function apresPaiement(int $abonnementId, \DateTimeImmutable $quand): void
    {
        $parrain = $this->depot->confirmerApresPaiement($abonnementId, $quand, $this->delaiJours);
        if ($parrain !== null) {
            $this->mois($parrain, $quand);
        }
        // Le compte qui vient de payer a peut-être un mois en attente : il se pose sur son prélèvement suivant.
        $titulaire = $this->depot->titulaireDe($abonnementId);
        if ($titulaire !== null && $titulaire !== $parrain) {
            $this->poser($titulaire, $quand);
        }
    }

    /** Les filleuls à l'année qui ont passé leurs 30 jours : le nombre de parrains qui viennent d'acquérir un mois. */
    public function confirmerAnnuels(\DateTimeImmutable $maintenant): int
    {
        $parrains = $this->depot->confirmerAnnuels($maintenant, DepotPayrexx::GARANTIE_JOURS);
        foreach ($parrains as $parrain) {
            $this->mois($parrain, $maintenant);
        }
        return count($parrains);
    }

    private function mois(int $parrainId, \DateTimeImmutable $quand): void
    {
        $this->poser($parrainId, $quand);
        if ($this->acquis !== null) {
            ($this->acquis)($parrainId);
        }
    }

    /**
     * Pose les mois en attente de ce parrain sur son abonnement, s'il peut les porter : un mois au mois, six au plus à
     * l'année (Parrainage::reductionParrain). Vrai si un prélèvement vient d'être réduit.
     */
    public function poser(int $parrainId, \DateTimeImmutable $maintenant): bool
    {
        $this->depot->liberer($parrainId, $maintenant);
        $attente = $this->depot->moisEnAttente($parrainId);
        if ($attente === 0) {
            return false;
        }
        $abonnement = $this->depot->abonnementAPoser($parrainId, $maintenant, $this->avanceJours);
        if ($abonnement === null) {
            return false;
        }
        // À l'année, les mois déjà posés comptent dans le plafond : le prélèvement en porte MOIS_PAR_AN au plus.
        $reduction = Parrainage::reductionParrain($abonnement['normal'], $abonnement['rythme'], $abonnement['poses'] + $attente);
        $deplus = $reduction['mois'] - $abonnement['poses'];
        if ($deplus < 1) {
            return false;
        }
        return $this->depot->poser($parrainId, $abonnement['id'], $deplus, $reduction['montant'], $reduction['normal'], $abonnement['montant_centimes']);
    }

    /** Rend à leur parrain les mois posés sur cet abonnement (passage à Solo programmé) : le nombre de mois rendus. */
    public function rendre(int $abonnementId): int
    {
        return $this->depot->rendrePoses($abonnementId);
    }

    /**
     * Un paiement de cet abonnement vient d'être remboursé : si c'était celui d'un filleul confirmé dont le mois n'est
     * pas pris, la confirmation est retirée, et les autres mois du parrain se reposent (SPEC cas 3).
     */
    public function apresRemboursement(int $abonnementId, \DateTimeImmutable $quand): void
    {
        $parrain = $this->depot->defaireApresRemboursement($abonnementId, $this->delaiJours);
        if ($parrain !== null) {
            $this->poser($parrain, $quand);
        }
    }

    /**
     * La réduction du premier prélèvement d'un parrain sans abonnement qui s'abonne (SPEC P8) : ses mois acquis, dans la
     * forme que porte un abonnement. Null s'il n'en a pas. Les mois sont marqués pris au paiement confirmé
     * (DepotPayrexx::noterPaiement) : une tentative abandonnée ne les consomme pas.
     *
     * @return array{code_id: null, montant: int, normal: int, periodes: int}|null
     */
    public function reductionEnAttente(int $artisanId, int $normal, string $rythme, ?\DateTimeImmutable $maintenant = null): ?array
    {
        // Les mois restés posés sur un abonnement qui ne sera plus prélevé reviennent d'abord (revue du 21 décembre 2026).
        if ($maintenant !== null) {
            $this->depot->liberer($artisanId, $maintenant);
        }
        $attente = $this->depot->moisEnAttente($artisanId);
        if ($attente === 0) {
            return null;
        }
        $reduction = Parrainage::reductionParrain($normal, $rythme, $attente);
        return ['code_id' => null, 'montant' => $reduction['montant'], 'normal' => $normal, 'periodes' => 1];
    }
}
