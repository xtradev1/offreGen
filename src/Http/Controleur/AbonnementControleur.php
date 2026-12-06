<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'abonnement d'un compte gratuit (chantier 2026-12-06_parcours-achat) : la fenêtre d'abonnement, la demande, l'écran
 * de la facture.
 */
final class AbonnementControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public function nouveau(Request $requete): Response
    {
        return $this->page('abonnement_nouveau.html.twig', []);
    }

    public function creer(Request $requete): Response
    {
        return new RedirectResponse('/abonnement', 303);
    }

    public function afficher(Request $requete): Response
    {
        return $this->page('abonnement.html.twig', []);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars): Response
    {
        $reponse = new Response($this->c->twig()->render($gabarit, $vars));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
