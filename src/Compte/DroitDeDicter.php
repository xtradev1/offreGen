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
use OffreGen\Paiement\AccesPayrexx;
use Psr\Clock\ClockInterface;

/**
 * Ce que consulte tout point d'entrée d'une dictée (docs/plans/2026-12-06_parcours-achat, SPEC A2 à A5) : le compte
 * peut-il dicter maintenant, et sinon, pourquoi.
 *
 * - Un compte gratuit abonné (abonnement actif : payé, ou en attente avant l'échéance) dicte les offres de sa formule chaque mois (Solo : 25, registre D-0311)
 *   d'abonnement, comptées comme le plafond gratuit (DepotEnregistrements::recus), depuis le début de la fenêtre du mois
 *   et pas avant la demande.
 * - Sans abonnement actif, le plafond gratuit vaut : tant qu'il reste des offres gratuites, le compte dicte (une facture
 *   en retard ou annulée ne reprend pas des offres qui n'ont pas été dictées) ; au plafond, le motif dit pourquoi
 *   (retard de paiement, abonnement terminé, ou offres gratuites faites).
 * - Tout autre compte (démo, essai, mois gratuit, sans plafond, équipe) garde sa règle d'avant : PlafondEssai.
 *
 * Les démos (date de fin, plafond du jour) restent contrôlées par ImportControleur : elles n'ont pas d'abonnement.
 *
 * Payé par Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC B) : le sursis d'Équipe dicte comme un abonnement actif ;
 * en attente du premier paiement ou refusé, la dictée se ferme une fois les offres gratuites faites ; fermée par Xavier,
 * tout de suite (registre D-0100).
 *
 * @phpstan-type Droit array{ouvert: bool, motif: null|'gratuit'|'retard'|'termine'|'quota'|'attente'|'refuse'|'ferme', refus: ?string, abonnement: ?array<string, mixed>, restantes: ?int}
 */
final class DroitDeDicter
{
    /**
     * Le droit déjà calculé, par requête puis par compte (revue du 6 décembre, correction 6 : « Mes offres » le calculait
     * neuf fois). La requête finie, sa mémoire part avec elle.
     *
     * @var \WeakMap<object, array<int, Droit>>
     */
    private \WeakMap $memoire;

    /**
     * @param \Closure(int): ?PlafondEssai $plafond le plafond total d'un compte (Conteneur::plafondEssai)
     * @param (\Closure(): ?object)|null $requete la requête en cours (Garde::requeteCourante) ; sans requête (ligne de
     *                                           commande, entre deux requêtes), rien n'est gardé
     */
    public function __construct(
        private readonly Base $base,
        private readonly DepotArtisans $artisans,
        private readonly \Closure $plafond,
        private readonly Textes $textes,
        private readonly ClockInterface $horloge,
        private readonly ?\Closure $requete = null,
    ) {
        $this->memoire = new \WeakMap();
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
        $requete = $this->requete === null ? null : ($this->requete)();
        if ($requete === null) {
            return $this->calculer($artisanId);
        }
        $gardes = $this->memoire[$requete] ?? [];
        if (!isset($gardes[$artisanId])) {
            $gardes[$artisanId] = $this->calculer($artisanId);
            $this->memoire[$requete] = $gardes;
        }
        return $gardes[$artisanId];
    }

    /**
     * Après une écriture qui change le droit (demande, annulation, paiement, dictée reçue ou relancée) : la suite de la
     * requête le recalcule.
     */
    public function oublier(): void
    {
        $this->memoire = new \WeakMap();
    }

    /** @return Droit */
    private function calculer(int $artisanId): array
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
        $abonnement = (new DepotAbonnements($this->base, $portee))->enVigueur($maintenant);
        $etat = $abonnement === null ? null : Abonnement::etat($abonnement, $maintenant);
        $vu = $abonnement === null ? null : $abonnement + ['etat' => $etat];
        // Fermée par Xavier : tout de suite, offres gratuites restantes comprises (registre D-0100).
        if ($etat === 'ferme') {
            return self::droit(false, 'ferme', $this->textes->enClair('ab.refus.ferme'), $vu, 0);
        }
        if ($abonnement !== null && ($etat === 'actif' || $etat === 'sursis')) {
            $fenetre = Abonnement::fenetreDuMois($abonnement, $maintenant);
            // Payrexx, échéance passée sans renouvellement (silence, sursis, ouverture par Xavier) : les offres comptent
            // depuis le jour de l'échéance, jusqu'au renouvellement (revue justesse du 8 décembre, 2).
            if ($abonnement['moyen'] === 'payrexx' && Abonnement::jour($maintenant)->format('Y-m-d') > $abonnement['fin']) {
                $echeance = new \DateTimeImmutable($abonnement['fin'], new \DateTimeZone('Europe/Zurich'));
                // Un mois de calendrier, ramené au dernier jour d'un mois court : « +1 month » de PHP menait du 31 janvier au 3 mars.
                $fenetre = ['debut' => $echeance, 'suivante' => Abonnement::periode('mois', $echeance)['fin']];
            }
            $demande = Dates::depuisBase($abonnement['demande_le']);
            $depuis = $demande > $fenetre['debut'] ? $demande : $fenetre['debut'];
            $faites = (new DepotEnregistrements($this->base, $portee))->recus($depuis, $fenetre['suivante']);
            $restantes = max(0, Abonnement::offres($abonnement['formule']) - $faites);
            // Délai de grâce après un prélèvement refusé (registre D-0066) : 10 % des offres du mois au plus, comptées
            // depuis le jour de l'échéance ; ensuite, la dictée attend le paiement.
            if ($etat === 'sursis') {
                $echeance = new \DateTimeImmutable($abonnement['fin'], new \DateTimeZone('Europe/Zurich'));
                $graceFaites = (new DepotEnregistrements($this->base, $portee))->recus($echeance, $maintenant->modify('+1 day'));
                $restantes = min($restantes, max(0, self::offresDeGrace($abonnement['formule']) - $graceFaites));
                if ($restantes === 0) {
                    return self::droit(false, 'refuse', $this->textes->enClair('ab.refus.refuse'), $vu, 0);
                }
            }
            if ($restantes > 0) {
                return self::droit(true, null, null, $vu, $restantes);
            }
            // Au mois, et à l'année dans la dernière fenêtre (elle va jusqu'à la fin de la période) : rien ne repart, la
            // phrase dit la fin de l'abonnement (revue du 6 décembre, correction 8).
            // Payrexx renouvelle seul : au bout du mois, le compteur repart au prochain prélèvement, rien ne se termine.
            $derniere = $abonnement['rythme'] === 'mois' || $fenetre['suivante']->format('Y-m-d') > $abonnement['fin'];
            $renouvele = $abonnement['moyen'] === 'payrexx' && !in_array($abonnement['payrexx_statut'], AccesPayrexx::FINIS, true);
            // Le nombre de la formule (Solo 25, Équipe 100) : écrit en dur, le texte disait 25 à un abonné Équipe (16.12).
            $offres = (string) Abonnement::offres($abonnement['formule']);
            $refus = match (true) {
                !$derniere => $this->textes->enClair('ab.refus.quota.an', ['offres' => $offres, 'date' => Abonnement::dateEnClair($fenetre['suivante'], $maintenant)]),
                $renouvele => $this->textes->enClair('ab.refus.quota.an', ['offres' => $offres, 'date' => Abonnement::dateEnClair($abonnement['fin'], $maintenant)]),
                default => $this->textes->enClair('ab.refus.quota.mois', ['offres' => $offres, 'fin' => Abonnement::dateEnClair($abonnement['fin'], $maintenant)]),
            };
            return self::droit(false, 'quota', $refus, $vu, 0);
        }
        // Prélèvement refusé : la dictée se ferme tout de suite, offres gratuites non utilisées comprises (registre D-0307 ;
        // Xavier, 10 décembre : « si tu n'as pas payé, t'es bloqué »). De même tant qu'une tentative de paiement posée sur
        // ce refus attend sa confirmation.
        if ($abonnement !== null && ($etat === 'refuse' || ($etat === 'attente' && $this->surUnRefus($portee, $maintenant)))) {
            return self::droit(false, $etat, $this->textes->enClair('ab.refus.' . $etat), $vu, 0);
        }
        if ($plafond === null || !$plafond->epuise()) {
            return self::droit(true, null, null, $vu, $plafond?->restantes);
        }
        if ($abonnement !== null && $etat === 'attente') {
            return self::droit(false, $etat, $this->textes->enClair('ab.refus.' . $etat), $vu, 0);
        }
        if ($abonnement !== null && $etat === 'retard') {
            $demandeLe = Abonnement::dateEnClair(Dates::depuisBase($abonnement['demande_le']), $maintenant);
            return self::droit(false, 'retard', $this->textes->enClair('ab.refus.retard', ['demande' => $demandeLe]), $vu, 0);
        }
        // À son terme, le compte retrouve l'état « offres gratuites faites » (SPEC A4) : même phrase.
        return self::droit(false, $etat === 'termine' ? 'termine' : 'gratuit', $plafond->refus(), $vu, 0);
    }

    /** Une tentative de paiement posée sur un abonnement au prélèvement refusé (« Payer », registre D-0270). */
    private function surUnRefus(Portee $portee, \DateTimeImmutable $maintenant): bool
    {
        $ancien = (new DepotAbonnements($this->base, $portee))->dernierPaye();
        return $ancien !== null && $ancien['moyen'] === 'payrexx' && Abonnement::etat($ancien, $maintenant) === 'refuse';
    }

    /** Les offres du délai de grâce : 10 % du mois, au moins une (registre D-0066). */
    public static function offresDeGrace(string $formule): int
    {
        return max(1, intdiv(Abonnement::offres($formule) + 9, 10));
    }

    /**
     * @param null|'gratuit'|'retard'|'termine'|'quota'|'attente'|'refuse'|'ferme' $motif
     * @param array<string, mixed>|null $abonnement
     * @return Droit
     */
    private static function droit(bool $ouvert, ?string $motif, ?string $refus, ?array $abonnement, ?int $restantes): array
    {
        return ['ouvert' => $ouvert, 'motif' => $motif, 'refus' => $refus, 'abonnement' => $abonnement, 'restantes' => $restantes];
    }
}
