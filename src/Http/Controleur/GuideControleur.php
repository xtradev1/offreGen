<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le guide à anneau (chantier 2026-11-21_onboarding, PLAN.md, lots 0 et 3). Depuis le 2026-12-11, seul le commercial
 * le voit, dans sa démo d'entraînement : celui de l'artisan est retiré.
 * POST /guide/fini : fini (« Compris ») ou quitté (« Quitter le guide ») ; il ne se montre plus.
 */
final class GuideControleur
{
    public const ETATS = ['fini', 'quitte'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function fini(Request $requete): Response
    {
        if (!in_array($requete->request->getString('etat'), self::ETATS, true)) {
            return new Response('', 422);
        }
        $this->depot($requete)->guideFini(\DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        // Quitté dans la démo d'entraînement : le guide du commercial s'arrête aussi, sans carte de fin au retour.
        if ($requete->request->getString('etat') === 'quitte') {
            $requete->getSession()->remove(AdminControleur::GUIDE_EQUIPE);
        }
        return new Response('', 204);
    }

    private function depot(Request $requete): DepotReglages
    {
        return $this->c->reglages(new Portee($requete->attributes->getInt('_artisan')));
    }
}
