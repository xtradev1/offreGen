<?php

declare(strict_types=1);

namespace OffreGen\Http;

use OffreGen\Compte\Role;

/**
 * La première page après une connexion ou le choix d'un mot de passe (chantier onboarding, lot 12). Un commercial que
 * l'administrateur vient d'ajouter arrive sur la bienvenue de l'équipe, avant l'assistant de son propre espace. Une
 * fois la bienvenue vue, il arrive dans son espace, comme tout autre compte.
 */
final class Arrivee
{
    public static function page(Conteneur $c, int $artisanId): string
    {
        return $c->authentification()->role($artisanId) === Role::Commercial && $c->depotEquipe()->bienvenueAMontrer($artisanId)
            ? '/admin/bienvenue'
            : '/';
    }
}
