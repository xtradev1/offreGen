<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Donnees\DepotSecondFacteur;
use Psr\Clock\ClockInterface;

/**
 * Remettre à zéro le second facteur d'un autre compte (Xavier, 2026-12-02) : l'administrateur tape son code et
 * demande ; la personne visée reçoit un lien par courriel et confirme elle-même. Rien ne change sans elle. Vaut pour
 * tout compte de l'équipe, membre ou administrateur : limitée aux administrateurs, la confirmation se contournait en
 * retirant d'abord le droit administrateur (choix de Xavier : « Tout le monde »).
 *
 * Le jeton (256 bits) ne se garde que par son empreinte ; une heure, un seul usage ; une demande nouvelle annule la
 * précédente. Le recours sans courriel reste bin/second-facteur, sur le serveur.
 *
 * @phpstan-import-type Membre from DepotEquipe
 */
final class RemiseSecondFacteur
{
    public const DUREE = '+1 hour';
    private const FORMAT_JETON = '/^[A-Za-z0-9_-]{43}$/';

    public function __construct(
        private readonly DepotSecondFacteur $depot,
        private readonly DepotEquipe $equipe,
        private readonly AlertesSecondFacteur $alertes,
        private readonly ClockInterface $horloge,
        private readonly string $adresseApplication,
    ) {
    }

    /** L'appelant a vérifié le droit et le code de l'administrateur ; la personne visée est un autre membre. */
    public function demander(int $artisanId, int $demandeurId): void
    {
        $demandeur = $this->administrateur($demandeurId);
        if ($demandeur === null || $artisanId === $demandeurId || $this->equipe->membre($artisanId) === null) {
            throw new \InvalidArgumentException("Demande de remise à zéro impossible pour le compte $artisanId.");
        }
        $jeton = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $maintenant = $this->horloge->now();
        $this->depot->transaction(function () use ($artisanId, $demandeurId, $jeton, $maintenant): void {
            $this->depot->annulerRemises($artisanId);
            $this->depot->creerRemise($artisanId, $demandeurId, self::empreinte($jeton), $maintenant, $maintenant->modify(self::DUREE));
        });
        $this->alertes->remiseDemandee($artisanId, $demandeurId, $demandeur['entreprise'], rtrim($this->adresseApplication, '/') . '/second-facteur/remise/' . $jeton);
    }

    /**
     * La demande qu'ouvre ce lien, sans la consommer ; null si le lien a expiré, a servi, a été remplacé, ou si l'un
     * des deux comptes a changé depuis (la personne a quitté l'équipe, le demandeur n'est plus administrateur).
     *
     * @return array{artisan: Membre, demandeur: Membre}|null
     */
    public function demande(string $jeton): ?array
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return null;
        }
        $remise = $this->depot->remiseValide(self::empreinte($jeton), $this->horloge->now());
        return $remise === null ? null : $this->comptes($remise['artisan_id'], $remise['demandeur_id']);
    }

    /** @return int|null le compte remis à zéro ; null si le lien ne vaut rien (voir demande()) */
    public function confirmer(string $jeton): ?int
    {
        if ($this->demande($jeton) === null) {
            return null;
        }
        $maintenant = $this->horloge->now();
        $remise = $this->depot->transaction(function () use ($jeton, $maintenant): ?array {
            $remise = $this->depot->remiseValide(self::empreinte($jeton), $maintenant);
            if ($remise === null || $this->comptes($remise['artisan_id'], $remise['demandeur_id']) === null || $this->depot->utiliserRemise($remise['id'], $maintenant) !== 1) {
                return null;
            }
            $this->depot->effacer($remise['artisan_id']);
            return $remise;
        });
        if ($remise === null) {
            return null;
        }
        $this->alertes->prevenir(AlertesSecondFacteur::REMIS_A_ZERO, $remise['artisan_id'], $remise['demandeur_id'], 'confirmé par la personne');
        return $remise['artisan_id'];
    }

    /** L'heure où expire la demande encore ouverte pour ce compte, montrée sur sa fiche ; null s'il n'y en a pas. */
    public function enAttente(int $artisanId): ?\DateTimeImmutable
    {
        $expire = $this->depot->remiseEnAttente($artisanId, $this->horloge->now());
        return $expire === null ? null : Dates::depuisBase($expire);
    }

    /** @return array{artisan: Membre, demandeur: Membre}|null */
    private function comptes(int $artisanId, int $demandeurId): ?array
    {
        $artisan = $this->equipe->membre($artisanId);
        $demandeur = $this->administrateur($demandeurId);
        return $artisan === null || $demandeur === null || $artisanId === $demandeurId ? null : ['artisan' => $artisan, 'demandeur' => $demandeur];
    }

    /** @return Membre|null */
    private function administrateur(int $id): ?array
    {
        $membre = $this->equipe->membre($id);
        return $membre !== null && $membre['role'] === Role::Administrateur->value ? $membre : null;
    }

    private static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }
}
