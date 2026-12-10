<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\CompteGratuit;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rubrique « Courriels » des réglages : recevoir ou non le courriel « offre prête » (M2 de Xavier, 2026-11-23), le
 * courriel « dictée en échec » (Xavier, 2026-11-24), le suivi des offres, et les rappels de fin d'offres gratuites
 * (parcours d'achat, SPEC D3), ces derniers pour un compte gratuit sans abonnement seulement.
 */
final class ReglagesCourrielsControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public function afficher(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $reglages = $this->c->reglages(new Portee($id));
        return new Response($this->c->twig()->render('reglages_courriels.html.twig', [
            'offre_prete' => $reglages->courrielOffrePrete(),
            'dictee_echec' => $reglages->courrielDicteeEchec(),
            'suivi' => $reglages->courrielSuivi(),
            'rappels_gratuits' => $this->rappelsGratuits($id) ? $reglages->courrielRappelsGratuits() : null,
            'sommaire' => ReglagesControleur::sommaire($this->c, new Portee($id)),
        ]));
    }

    public function enregistrer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $reglages = $this->c->reglages(new Portee($id));
        $reglages->changerCourrielOffrePrete($requete->request->getString('offre_prete') === '1');
        $reglages->changerCourrielDicteeEchec($requete->request->getString('dictee_echec') === '1');
        $reglages->changerCourrielSuivi($requete->request->getString('suivi') === '1');
        // Sans la case à l'écran, le formulaire ne la porte pas : son absence ne vaut pas « décochée ».
        if ($this->rappelsGratuits($id)) {
            $reglages->changerCourrielRappelsGratuits($requete->request->getString('rappels_gratuits') === '1');
        }
        Flash::dire($requete, 'info', 'Enregistré.');
        return new RedirectResponse('/reglages/courriels', 303);
    }

    /**
     * La case des rappels se montre à qui peut les recevoir (Donnees\DepotRappelsGratuits::comptes) : un compte gratuit
     * sans abonnement en attente ou payé, qui n'a jamais payé.
     */
    private function rappelsGratuits(int $id): bool
    {
        $compte = $this->c->artisans()->parId($id);
        $abonnements = $this->c->abonnements(new Portee($id));
        return $compte !== null && CompteGratuit::est($compte) && $abonnements->courant() === null && $abonnements->premierPaiement() === null;
    }
}
