<?php

declare(strict_types=1);

namespace OffreGen\Http;

use OffreGen\Http\Controleur\ReglagesControleur;

/**
 * Les pages du titulaire d'une entreprise Équipe (docs/plans/2026-12-07_comptes-equipe, D-0046, D-0109) : régler
 * l'entreprise, l'import d'anciennes offres, sa formule et son abonnement, son équipe. Mes prix et Vos prix sont
 * ouverts aux membres (D-0438, 16.12) : un prix changé vaut pour toute l'entreprise. Un membre y reçoit 404, comme pour
 * une page qui n'existe pas (règle d'isolation du dépôt). Les routes restent Route::ARTISAN : elles gardent tous les
 * contrôles d'isolation des pages d'artisan.
 */
final class ReserveAuTitulaire
{
    /** Les routes nommées une à une. */
    public const ROUTES = [
        'reglages_enregistrer', 'reglages_logo_envoyer', 'reglages_logo_retirer', 'reglages_equipe', 'reglages_parrainage',
        'registre_recherche', 'bienvenue_registre',
        'formules', 'essai_passage', 'essai_passer', 'sur_mesure', 'payrexx_simule',
    ];

    /** Les familles de routes : abonnement et factures d'abonnement, import du catalogue, aperçus de modèle, assistant, équipe. */
    public const PREFIXES = ['abonnement', 'import_catalogue', 'reglages_modele_', 'bienvenue_', 'equipe_'];

    public static function route(string $nom): bool
    {
        if (in_array($nom, self::ROUTES, true)) {
            return true;
        }
        foreach (self::PREFIXES as $prefixe) {
            if (str_starts_with($nom, $prefixe)) {
                return true;
            }
        }
        // Les rubriques de l'entreprise (Mon entreprise, Ma marque, Phrases du document, Conditions, TVA et arrondi).
        return str_starts_with($nom, 'reglages_') && array_key_exists(substr($nom, strlen('reglages_')), ReglagesControleur::RUBRIQUES);
    }
}
