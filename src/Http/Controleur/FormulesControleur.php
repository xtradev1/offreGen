<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La page des formules (chantier onboarding, lot 13, R7 ; textes D de TEXTES-compte-gratuit.md). Ouverte à tout compte
 * connecté ; un compte gratuit au bout de ses offres y lit ce qui s'est passé. Corriger et envoyer ses offres restent
 * possibles : seule la dictée est refusée au plafond (ImportControleur).
 */
final class FormulesControleur
{
    /**
     * Le prix de lancement, réservé aux 50 premiers abonnés (V-5 et W-1 de Xavier) : à éteindre au 50e abonné, avec le
     * paiement. Éteint, chaque formule montre son prix plein, sans la phrase des 50 premiers. Tant qu'il court, aucun
     * écran ne montre le prix plein (Xavier, 2026-12-04) : les montants 55 et 110 sont à confirmer avant d'éteindre.
     */
    public const PRIX_DE_LANCEMENT = true;

    /** Les formules, prix en francs par mois : celui du lancement, puis le prix plein. */
    public const FORMULES = [
        ['cle' => 'solo', 'lancement' => 44, 'plein' => 55],
        ['cle' => 'equipe', 'lancement' => 88, 'plein' => 110],
    ];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function afficher(Request $requete): Response
    {
        $gratuit = $this->c->etatCompteGratuit($requete->attributes->getInt('_artisan'));
        $reponse = new Response($this->c->twig()->render('formules.html.twig', [
            'epuise' => $gratuit !== null && $gratuit['epuise'],
            'offres' => $gratuit['offres'] ?? 0,
            'formules' => self::FORMULES,
            'lancement' => self::PRIX_DE_LANCEMENT,
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
