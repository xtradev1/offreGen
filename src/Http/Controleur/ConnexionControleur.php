<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Authentification;
use OffreGen\Compte\ResultatConnexion;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class ConnexionControleur
{
    /** @param \Closure(int): string $arrivee la première page d'un compte qui vient de se connecter (Http\Arrivee) */
    public function __construct(private readonly Authentification $authentification, private readonly Environment $twig, private readonly \Closure $arrivee)
    {
    }

    public function afficher(Request $requete): Response
    {
        if ($this->authentification->artisanConnecte($requete) !== null) {
            return new RedirectResponse('/', 303);
        }
        // Mot de passe déjà juste, code pas encore tapé : toute page renvoie ici, d'ici au code (second facteur, lot 3).
        if ($this->authentification->attente($requete) !== null) {
            return new RedirectResponse('/connexion/code', 303);
        }
        return $this->page('', null, 200, $this->authentification->accesRetire($requete), $this->authentification->accesFini($requete));
    }

    public function soumettre(Request $requete): Response
    {
        $courriel = trim($requete->request->getString('courriel'));
        $motDePasse = $requete->request->getString('mot_de_passe');
        if ($courriel === '' || $motDePasse === '') {
            return $this->page($courriel, 'Indiquez votre courriel et votre mot de passe.', 200);
        }
        return match ($this->authentification->connecter($requete, $courriel, $motDePasse)) {
            ResultatConnexion::Reussie => new RedirectResponse(($this->arrivee)((int) $this->authentification->artisanConnecte($requete)), 303),
            ResultatConnexion::CodeAttendu => new RedirectResponse('/connexion/code', 303),
            ResultatConnexion::Refusee => $this->page($courriel, 'Courriel ou mot de passe incorrect.', 200),
            ResultatConnexion::TropDEssais => $this->page($courriel, "Trop d'essais. Réessayez dans " . Authentification::FENETRE_MINUTES . ' minutes.', 429),
        };
    }

    public function deconnecter(Request $requete): Response
    {
        $this->authentification->deconnecter($requete);
        // Chantier sans rechargement (lot 4) : les PDF et les pages gardés par le navigateur partent avec la session. Pas
        // « storage » : il effacerait aussi les dictées à l'abri pas encore envoyées (sous-chantier 27) ; les pages du
        // service worker et la file des gestes, fluide.js les efface.
        return new RedirectResponse('/connexion', 303, ['Clear-Site-Data' => '"cache"']);
    }

    private function page(string $courriel, ?string $erreur, int $code, ?string $retire = null, bool $fini = false): Response
    {
        return new Response($this->twig->render('connexion.html.twig', ['courriel' => $courriel, 'erreur' => $erreur, 'retire' => $retire, 'fini' => $fini]), $code);
    }
}
