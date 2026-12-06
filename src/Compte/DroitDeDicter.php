<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Base;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Textes;
use Psr\Clock\ClockInterface;

/**
 * Ce que consulte tout point d'entrée d'une dictée (docs/plans/2026-12-06_parcours-achat, SPEC A2 à A5) : le compte
 * peut-il dicter maintenant, et sinon, pourquoi.
 *
 * - Un compte gratuit abonné (abonnement actif : payé, ou en attente avant l'échéance) dicte 20 offres par mois
 *   d'abonnement, comptées comme le plafond gratuit (DepotEnregistrements::recus), depuis le début de la fenêtre du mois
 *   et pas avant la demande.
 * - Sans abonnement actif, le plafond gratuit vaut : tant qu'il reste des offres gratuites, le compte dicte (une facture
 *   en retard ou annulée ne reprend pas des offres qui n'ont pas été dictées) ; au plafond, le motif dit pourquoi
 *   (retard de paiement, abonnement terminé, ou offres gratuites faites).
 * - Tout autre compte (démo, essai, mois gratuit, sans plafond, équipe) garde sa règle d'avant : PlafondEssai.
 *
 * Les démos (date de fin, plafond du jour) restent contrôlées par ImportControleur : elles n'ont pas d'abonnement.
 *
 * @phpstan-type Droit array{ouvert: bool, motif: null|'gratuit'|'retard'|'termine'|'quota', refus: ?string, abonnement: ?array<string, mixed>, restantes: ?int}
 */
final class DroitDeDicter
{
    /**
     * @param \Closure(int): ?PlafondEssai $plafond le plafond total d'un compte (Conteneur::plafondEssai)
     */
    public function __construct(
        private readonly Base $base,
        private readonly DepotArtisans $artisans,
        private readonly \Closure $plafond,
        private readonly Textes $textes,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * abonnement : le dernier abonnement non annulé du compte, avec son « etat » (Abonnement::etat), ou null.
     * restantes : les offres que le compte peut encore dicter (ce mois d'abonnement, ou ses offres gratuites) ; null
     * pour un compte sans plafond.
     *
     * @return Droit
     */
    public function pour(int $artisanId): array
    {
        $compte = $this->artisans->parId($artisanId);
        $plafond = ($this->plafond)($artisanId);
        if ($compte === null || !CompteGratuit::est($compte)) {
            return $plafond !== null && $plafond->epuise()
                ? self::droit(false, 'gratuit', $plafond->refus(), null, 0)
                : self::droit(true, null, null, null, $plafond?->restantes);
        }
        $portee = new Portee($artisanId);
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        $abonnement = (new DepotAbonnements($this->base, $portee))->courant();
        $etat = $abonnement === null ? null : Abonnement::etat($abonnement, $maintenant);
        $vu = $abonnement === null ? null : $abonnement + ['etat' => $etat];
        if ($abonnement !== null && $etat === 'actif') {
            $fenetre = Abonnement::fenetreDuMois($abonnement, $maintenant);
            $demande = Dates::depuisBase($abonnement['demande_le']);
            $depuis = $demande > $fenetre['debut'] ? $demande : $fenetre['debut'];
            $faites = (new DepotEnregistrements($this->base, $portee))->recus($depuis, $fenetre['suivante']);
            $restantes = max(0, Abonnement::offres($abonnement['formule']) - $faites);
            if ($restantes > 0) {
                return self::droit(true, null, null, $vu, $restantes);
            }
            $refus = $abonnement['rythme'] === 'mois'
                ? $this->textes->enClair('ab.refus.quota.mois', ['fin' => Abonnement::dateEnClair($abonnement['fin'])])
                : $this->textes->enClair('ab.refus.quota.an', ['date' => Abonnement::dateEnClair($fenetre['suivante'])]);
            return self::droit(false, 'quota', $refus, $vu, 0);
        }
        if ($plafond === null || !$plafond->epuise()) {
            return self::droit(true, null, null, $vu, $plafond?->restantes);
        }
        if ($abonnement !== null && $etat === 'retard') {
            $demandeLe = Abonnement::dateEnClair(Dates::depuisBase($abonnement['demande_le']));
            return self::droit(false, 'retard', $this->textes->enClair('ab.refus.retard', ['demande' => $demandeLe]), $vu, 0);
        }
        // À son terme, le compte retrouve l'état « offres gratuites faites » (SPEC A4) : même phrase.
        return self::droit(false, $etat === 'termine' ? 'termine' : 'gratuit', $plafond->refus(), $vu, 0);
    }

    /**
     * @param null|'gratuit'|'retard'|'termine'|'quota' $motif
     * @param array<string, mixed>|null $abonnement
     * @return Droit
     */
    private static function droit(bool $ouvert, ?string $motif, ?string $refus, ?array $abonnement, ?int $restantes): array
    {
        return ['ouvert' => $ouvert, 'motif' => $motif, 'refus' => $refus, 'abonnement' => $abonnement, 'restantes' => $restantes];
    }
}
