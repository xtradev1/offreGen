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
     * paiement. Éteint, chaque formule montre son prix plein, sans « au lieu de » ni la phrase des 50 premiers.
     */
    public const PRIX_DE_LANCEMENT = true;

    /**
     * Les formules, prix en francs par mois : celui du lancement, puis le prix plein ; à l'année, le prix par mois et le
     * total facturé (maquette du parcours d'achat, version retm ; Solo : Compte\Abonnement::FORMULES).
     */
    public const FORMULES = [
        ['cle' => 'solo', 'lancement' => 44, 'plein' => 55, 'an' => 39, 'total' => 468],
        ['cle' => 'equipe', 'lancement' => 88, 'plein' => 110, 'an' => 79, 'total' => 948],
    ];

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Un compte gratuit pas abonné y choisit Solo (parcours d'achat, SPEC C7) : la bascule au mois ou à l'année
     * (?rythme=), « Choisir Solo » qui ouvre la fenêtre d'abonnement, la garantie. Tout autre compte lit les prix.
     */
    public function afficher(Request $requete): Response
    {
        $gratuit = $this->c->etatCompteGratuit($requete->attributes->getInt('_artisan'));
        $rythme = $requete->query->getString('rythme') === 'an' ? 'an' : 'mois';
        $reponse = new Response($this->c->twig()->render('formules.html.twig', [
            'epuise' => $gratuit !== null && $gratuit['epuise'],
            'offres' => $gratuit['offres'] ?? 0,
            'formules' => self::FORMULES,
            'lancement' => self::PRIX_DE_LANCEMENT,
            'achat' => $gratuit !== null,
            'rythme' => $gratuit !== null ? $rythme : 'mois',
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
