<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * L'ancienne relecture ligne par ligne (D5, 2026-11-15) est retirée (D-0437, Xavier, 16.12 : « le bouton relire, il sert à
 * rien »). Son adresse, restée dans un historique ou une page en cache, mène à l'offre, où les lignes à vérifier sont
 * marquées. Une offre d'un autre compte reste introuvable.
 */
final class RelectureControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /** @param array<string, string> $parametres */
    public function afficher(Request $requete, array $parametres): RedirectResponse
    {
        $offre = $this->c->offres(new Portee($requete->attributes->getInt('_artisan')))->parId(Parametres::id($parametres, 'id'))
            ?? throw new PageIntrouvable();
        return new RedirectResponse('/offres/' . $offre['id'], 303);
    }
}
