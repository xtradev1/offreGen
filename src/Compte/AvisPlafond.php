<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotEquipe;
use Psr\Clock\ClockInterface;

/**
 * L'avis à Xavier le jour de la dernière offre gratuite d'un compte (docs/plans/2026-12-06_parcours-achat/SPEC.md, E2).
 * Consulté après chaque dictée reçue : un compte gratuit non abonné qui vient d'atteindre son plafond est noté
 * (artisan.avis_plafond_le), une seule fois, même si une offre lui est rendue puis redictée.
 *
 * @phpstan-import-type Artisan from DepotArtisans
 */
final class AvisPlafond
{
    public function __construct(
        private readonly DepotArtisans $artisans,
        private readonly DepotEquipe $equipe,
        private readonly DroitDeDicter $droit,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * @return Artisan|null le compte à signaler, noté avant l'envoi (deux dictées au même instant n'en signalent qu'une) ;
     *                      null s'il n'y a rien à dire
     */
    public function noter(int $artisanId): ?array
    {
        $compte = $this->artisans->parId($artisanId);
        if ($compte === null || !CompteGratuit::est($compte)) {
            return null;
        }
        $droit = $this->droit->pour($artisanId);
        // Au plafond, sans abonnement qui court : le droit est fermé pour les offres gratuites (motif « gratuit »).
        if ($droit['ouvert'] || $droit['motif'] !== 'gratuit') {
            return null;
        }
        return $this->equipe->noterAvisPlafond($artisanId, \DateTimeImmutable::createFromInterface($this->horloge->now())) ? $compte : null;
    }
}
