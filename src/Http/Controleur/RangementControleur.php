<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Demos;
use OffreGen\Audio\Uuid;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ranger la liste des offres (sous-chantier 21, réponses de Xavier du 2026-11-12) : archiver, supprimer,
 * restaurer une offre ; relancer ou retirer un échec. Une offre archivée ou supprimée compte toujours
 * dans les offres du mois ; un échec, qui n'a pas donné d'offre, ne compte pas.
 */
final class RangementControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /** @param array<string, string> $parametres */
    public function archiver(Request $requete, array $parametres): RedirectResponse
    {
        $offres = $this->c->offres($this->portee($requete));
        $offre = $offres->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        $offres->archiver($offre['id'], $this->c->horloge()->now());
        Flash::dire($requete, 'annuler', ['action' => "/offres/{$offre['id']}/restaurer", 'texte' => Flash::cite($offre['titre']) . ' archivée']);
        return new RedirectResponse('/', 303);
    }

    /** @param array<string, string> $parametres */
    public function supprimer(Request $requete, array $parametres): RedirectResponse
    {
        $offres = $this->c->offres($this->portee($requete));
        $offre = $offres->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        $offres->supprimer($offre['id'], $this->c->horloge()->now());
        Flash::dire($requete, 'annuler', ['action' => "/offres/{$offre['id']}/restaurer", 'texte' => Flash::cite($offre['titre']) . ' supprimée']);
        return new RedirectResponse('/', 303);
    }

    /** @param array<string, string> $parametres */
    public function restaurer(Request $requete, array $parametres): RedirectResponse
    {
        $id = Parametres::id($parametres, 'id');
        $portee = $this->portee($requete);
        $offres = $this->c->offres($portee);
        if (!$offres->restaurer($id)) {
            throw new PageIntrouvable();
        }
        // Campagne du 10.12 (D-0237) : sortie des archives, l'offre retrouve son état ; refusée ou sans réponse, elle n'est
        // pas dans la liste qu'on a sous les yeux. Le message dit où elle est, « Voir » y mène.
        // D-0282 : restaurée depuis son propre écran, on y reste.
        if ($requete->request->getString('depuis') === 'offre') {
            Flash::dire($requete, 'info', 'Offre restaurée.');
            return new RedirectResponse('/offres/' . $id, 303);
        }
        $offre = $requete->request->getString('depuis') === 'archives' ? $offres->parId($id) : null;
        if ($offre !== null) {
            [, $aRelire] = AccueilControleur::totauxEtARelire($this->c, $portee, [$offre]);
            [$ou, $vers] = match (SuiviOffreControleur::etats($this->c, $portee, [$offre], $aRelire)[$id]->cle) {
                'refusee' => ["\u{00A0}: elle est sous «\u{00A0}Refusées\u{00A0}»", '/?filtre=refusees'],
                'classee' => ["\u{00A0}: elle est sous «\u{00A0}Sans réponse\u{00A0}»", '/?filtre=sans_reponse'],
                default => ['', '/'],
            };
            Flash::dire($requete, 'lien', ['texte' => Flash::cite($offre['titre']) . ' restaurée' . $ou . '.', 'href' => $vers . '#o' . $id, 'libelle' => 'Voir']);
        }
        return new RedirectResponse('/', 303);
    }

    /** @param array<string, string> $parametres */
    public function reessayer(Request $requete, array $parametres): RedirectResponse
    {
        $uuid = $this->uuid($requete, $parametres);
        // Une démo finie ne relance plus l'IA (revue du 2026-11-22, chantier onboarding).
        $a = $this->c->artisans()->parId($requete->attributes->getInt('_artisan'));
        if ($a !== null && $a['demo'] === 1 && Demos::terminee($a['demo_fin'], $this->c->horloge()->now())) {
            Flash::dire($requete, 'erreur', ImportControleur::DEMO_TERMINEE);
            return new RedirectResponse('/fin-de-demo', 303);
        }
        // Un échec relancé redevient une dictée qui compte (DepotEnregistrements::recus) : même droit que pour dicter
        // (parcours d'achat, décision fragile 3 du plan).
        $droit = $this->c->droitDeDicter()->pour($requete->attributes->getInt('_artisan'));
        if (!$droit['ouvert']) {
            Flash::dire($requete, 'erreur', (string) $droit['refus']);
            return new RedirectResponse('/', 303);
        }
        if (!$this->c->enregistrements($this->portee($requete))->reessayer($uuid)) {
            Flash::dire($requete, 'erreur', "Plus de quoi relancer : l'audio a été effacé. Enregistrez à nouveau.");
            return new RedirectResponse('/', 303);
        }
        $this->c->programmerTraitement($uuid);
        ImportControleur::avertirAuPlafond($this->c, $requete->attributes->getInt('_artisan'));
        return new RedirectResponse('/enregistrements/' . $uuid, 303);
    }

    /** @param array<string, string> $parametres */
    public function retirer(Request $requete, array $parametres): RedirectResponse
    {
        $uuid = $this->uuid($requete, $parametres);
        $this->c->enregistrements($this->portee($requete))->retirer($uuid, $this->c->horloge()->now());
        Flash::dire($requete, 'info', 'Échec retiré');
        return new RedirectResponse('/', 303);
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }

    /** @param array<string, string> $parametres */
    private function uuid(Request $requete, array $parametres): string
    {
        $uuid = $parametres['uuid'] ?? '';
        if (!Uuid::valide($uuid) || $this->c->enregistrements($this->portee($requete))->parUuid($uuid) === null) {
            throw new PageIntrouvable();
        }
        return $uuid;
    }
}
