<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\Totaux;

/**
 * Ce qu'un compte a produit (parcours d'achat, SPEC C2 et D1) : ses offres, leur total tel que la liste le montre, et
 * les minutes dictées. Un seul calcul pour la carte en haut de « Mes offres » et pour le rappel envoyé deux jours après
 * la dernière offre gratuite.
 */
final class BilanGratuit
{
    /**
     * Les offres de la liste (ni archivées ni supprimées), leur total TTC en centimes, et la durée des dictées reçues,
     * arrondie à la minute : 1 au moins dès qu'une dictée a une durée.
     *
     * @return array{offres: int, centimes: int, minutes: int}
     */
    public static function calculer(DepotOffres $offres, DepotReglages $reglages, DepotEnregistrements $enregistrements): array
    {
        $liste = $offres->liste();
        $lignes = $offres->lignesDe(array_column($liste, 'id'));
        $r = $reglages->lire();
        $centimes = 0;
        foreach ($liste as $o) {
            $centimes += Totaux::calculer($lignes[$o['id']] ?? [], $r->tvaPourDixMille, $r->arrondiCinqCentimes, Rabais::liste($o['rabais']))['ttc'];
        }
        $ms = $enregistrements->dureeTotaleMs();
        return ['offres' => count($liste), 'centimes' => $centimes, 'minutes' => $ms === 0 ? 0 : max(1, (int) round($ms / 60000))];
    }
}
