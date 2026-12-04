<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\Portee;

/**
 * Les données de base sans lesquelles rien ne part (lot 15, R25 ; Xavier, 2026-12-01 : « elle ne doit pas pouvoir
 * envoyer, si les données de base ne sont pas remplies », « dans tous les cas ») : le nom de l'entreprise (le nom
 * provisoire d'une démo ne compte pas), son adresse (NPA et localité), sa TVA définie (« Non assujetti » compte).
 * Seul contrôle : rempli (B-1 : « si la personne veut mettre n'importe quoi, ça c'est son problème »).
 * Elles commandent la carte de l'offre (R23), l'envoi d'une offre ou d'une facture et l'émission d'une facture.
 */
final class DonneesDeBase
{
    /**
     * @param array{entreprise: string, metier: string|null, metier_saisi: string|null}|null $artisan le compte, pour son métier
     * @return list<'nom'|'adresse'|'tva'> ce qui manque, dans cet ordre ; vide si tout y est
     */
    public static function manquantes(Reglages $r, ?array $artisan): array
    {
        $nom = trim($r->entreprise) !== ''
            && !($artisan !== null && Demos::estNomProvisoire($r->entreprise, $artisan['metier'], $artisan['metier_saisi']));
        $manque = [];
        if (!$nom) {
            $manque[] = 'nom';
        }
        if ($r->adresse->npa === '' || $r->adresse->localite === '') {
            $manque[] = 'adresse';
        }
        if (!$r->tvaDefinie) {
            $manque[] = 'tva';
        }
        return $manque;
    }

    /** @return list<'nom'|'adresse'|'tva'> ce qui manque au compte de la portée */
    public static function duCompte(DepotReglages $reglages, DepotArtisans $artisans, Portee $portee): array
    {
        return self::manquantes($reglages->lire(), $artisans->parId($portee->artisanId));
    }
}
