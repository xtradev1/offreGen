<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Ce que rend Authentification::ouvrirSession (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 3) : la session est
 * ouverte, ou elle attend le code du second facteur et ne donne encore accès à aucune page.
 */
enum Ouverture
{
    case Ouverte;
    case CodeAttendu;
}
