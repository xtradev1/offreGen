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
        // Comptes Équipe : un membre règle ses propres courriels de dictée (D-0110) ; le suivi et les rappels vont au titulaire.
        $membre = $this->membre($id);
        if ($membre !== null) {
            return new Response($this->c->twig()->render('reglages_courriels.html.twig', [
                'offre_prete' => $membre['courriel_offre_prete'] === 1,
                'dictee_echec' => $membre['courriel_dictee_echec'] === 1,
                'suivi' => null,
                'rappels_gratuits' => null,
                'sommaire' => ReglagesControleur::sommaire($this->c, new Portee($id)),
            ]));
        }
        $reglages = $this->c->reglages(new Portee($id));
        return new Response($this->c->twig()->render('reglages_courriels.html.twig', [
            'offre_prete' => $reglages->courrielOffrePrete(),
            'dictee_echec' => $reglages->courrielDicteeEchec(),
            'suivi' => $reglages->courrielSuivi(),
            // Les jours du courriel des relances (D-0481) : sept cases, lundi et mercredi par défaut.
            'jours' => $reglages->joursSuivi(),
            'jours_phrase' => \OffreGen\Compte\RappelsOffres::phrase($reglages->joursSuivi()),
            'rappels_gratuits' => $this->rappelsGratuits($id) ? $reglages->courrielRappelsGratuits() : null,
            'sommaire' => ReglagesControleur::sommaire($this->c, new Portee($id)),
        ]));
    }

    public function enregistrer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $membre = $this->membre($id);
        if ($membre !== null) {
            $this->c->personnes()->changerCourriels(new Portee($id), $membre['id'], $requete->request->getString('offre_prete') === '1', $requete->request->getString('dictee_echec') === '1');
            Flash::dire($requete, 'info', 'Enregistré.');
            return new RedirectResponse('/reglages/courriels', 303);
        }
        $reglages = $this->c->reglages(new Portee($id));
        $reglages->changerCourrielOffrePrete($requete->request->getString('offre_prete') === '1');
        $reglages->changerCourrielDicteeEchec($requete->request->getString('dictee_echec') === '1');
        // Les jours (D-0481) : la barre part avec le formulaire (jours_envoyes). Sans aucun jour, le courriel se coupe et
        // les jours reprennent le lundi et le mercredi, pour qu'un interrupteur rallumé retrouve ce rythme.
        $suivi = $requete->request->getString('suivi') === '1';
        if ($requete->request->getString('jours_envoyes') === '1') {
            $jours = array_map('intval', array_filter($requete->request->all('jours'), 'is_string'));
            if ($jours === [] || array_filter($jours, static fn (int $j): bool => $j >= 1 && $j <= 7) === []) {
                $suivi = false;
                $jours = [];
            }
            $reglages->changerJoursSuivi(array_values($jours));
        }
        $reglages->changerCourrielSuivi($suivi);
        // Sans la case à l'écran, le formulaire ne la porte pas : son absence ne vaut pas « décochée ».
        if ($this->rappelsGratuits($id)) {
            $reglages->changerCourrielRappelsGratuits($requete->request->getString('rappels_gratuits') === '1');
        }
        Flash::dire($requete, 'info', 'Enregistré.');
        return new RedirectResponse('/reglages/courriels', 303);
    }

    /** @return array{id: int, courriel_offre_prete: int, courriel_dictee_echec: int}|null le membre connecté, ou null pour le titulaire */
    private function membre(int $artisanId): ?array
    {
        $personne = $this->c->garde()->personneCourante();
        $p = $personne === null ? null : $this->c->personnes()->dansLEntreprise(new Portee($artisanId), $personne);
        return $p === null ? null : ['id' => $p['id'], 'courriel_offre_prete' => $p['courriel_offre_prete'], 'courriel_dictee_echec' => $p['courriel_dictee_echec']];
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
