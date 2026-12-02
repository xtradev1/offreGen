<?php

declare(strict_types=1);

namespace OffreGen\Compte;

enum ResultatConnexion
{
    case Reussie;
    case Refusee;
    case TropDEssais;
    /** Mot de passe juste d'un compte d'équipe : la session attend le code du second facteur. */
    case CodeAttendu;
}
