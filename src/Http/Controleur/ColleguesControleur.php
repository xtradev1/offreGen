<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Collegues;
use OffreGen\Compte\MotDePasse;
use OffreGen\Donnees\DepotPersonnes;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La rubrique « Équipe » des réglages et l'arrivée d'une invitée (chantier 2026-12-07_comptes-equipe ; prototype validé
 * le 14.12, D-0358 à D-0362). Les pages du titulaire sont réservées par Http\ReserveAuTitulaire ; chacune vérifie en plus
 * que l'entreprise est abonnée à Équipe. « Équipe » désigne aussi le personnel de Dicta : d'où « collègues ».
 */
final class ColleguesControleur
{
    public const PLACES = Collegues::PLACES;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** Vrai quand l'entreprise a un abonnement Équipe payé (D-0127 : sinon, pas de rubrique). */
    public static function equipeOuverte(Conteneur $c, Portee $portee): bool
    {
        return ($c->abonnements($portee)->dernierPaye()['formule'] ?? null) === 'equipe';
    }

    public function afficher(Request $requete): Response
    {
        $portee = $this->portee($requete);
        $artisan = $this->c->artisans()->parId($portee->artisanId) ?? throw new PageIntrouvable();
        $personnes = [['id' => null, 'nom' => $this->c->artisans()->nomDuTitulaire($portee->artisanId), 'courriel' => $artisan['courriel'], 'statut' => 'titulaire', 'jusqu_au' => null]];
        foreach ($this->c->personnes()->deLEntreprise($portee) as $p) {
            $personnes[] = ['id' => $p['id'], 'nom' => $p['nom'], 'courriel' => (string) $p['courriel'], 'statut' => $p['statut'],
                'jusqu_au' => $p['statut'] === DepotPersonnes::INVITEE ? (new \DateTimeImmutable($p['invitee_le']))->modify('+7 days') : null];
        }
        return new Response($this->c->twig()->render('reglages_equipe.html.twig', [
            'personnes' => $personnes,
            'prises' => count($personnes),
            'places' => self::PLACES,
            'maintenant' => $this->c->horloge()->now(),
            'sommaire' => ReglagesControleur::sommaire($this->c, $portee),
        ]));
    }

    public function formulaire(Request $requete): Response
    {
        $portee = $this->portee($requete);
        if ($this->c->personnes()->placesPrises($portee) >= self::PLACES) {
            return new RedirectResponse('/reglages/equipe', 303);
        }
        return $this->pageInviter($portee, '', '', []);
    }

    public function inviter(Request $requete): Response
    {
        $portee = $this->portee($requete);
        $nom = $requete->request->getString('nom');
        $courriel = $requete->request->getString('courriel');
        $erreurs = $this->c->collegues()->inviter($portee, $nom, $courriel);
        if ($erreurs !== []) {
            return $this->pageInviter($portee, $nom, $courriel, $erreurs, 422);
        }
        Flash::dire($requete, 'info', 'Invitation envoyée à ' . trim($nom) . '.');
        return new RedirectResponse('/reglages/equipe', 303);
    }

    /** @param array<string, string> $p */
    public function renvoyer(Request $requete, array $p): Response
    {
        $portee = $this->portee($requete);
        if (!$this->c->collegues()->renvoyer($portee, $this->personne($portee, $p)['id'])) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', 'Invitation renvoyée, valable 7 jours.');
        return new RedirectResponse('/reglages/equipe', 303);
    }

    /** @param array<string, string> $p */
    public function annuler(Request $requete, array $p): Response
    {
        $portee = $this->portee($requete);
        $personne = $this->personne($portee, $p);
        if (!$this->c->collegues()->annuler($portee, $personne['id'])) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', "Invitation de {$personne['nom']} annulée. La place est libre.");
        return new RedirectResponse('/reglages/equipe', 303);
    }

    /** @param array<string, string> $p */
    public function confirmerRetrait(Request $requete, array $p): Response
    {
        $portee = $this->portee($requete);
        $personne = $this->personne($portee, $p);
        if ($personne['statut'] !== DepotPersonnes::MEMBRE) {
            throw new PageIntrouvable();
        }
        $artisan = $this->c->artisans()->parId($portee->artisanId);
        return new Response($this->c->twig()->render('equipe_retirer.html.twig', [
            'personne' => $personne,
            'entreprise' => $artisan['entreprise'] ?? '',
            'sommaire' => ReglagesControleur::sommaire($this->c, $portee),
        ]));
    }

    /** @param array<string, string> $p */
    public function retirer(Request $requete, array $p): Response
    {
        $portee = $this->portee($requete);
        $personne = $this->personne($portee, $p);
        if (!$this->c->collegues()->retirer($portee, $personne['id'])) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', "{$personne['nom']} n’a plus accès.");
        return new RedirectResponse('/reglages/equipe', 303);
    }

    /** Le sélecteur « Mes offres » / « Toutes » (D-0359) : le choix est retenu pour la personne connectée. */
    public function vue(Request $requete): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $vue = $requete->request->getString('vue');
        if ($vue === 'miennes' || $vue === 'toutes') {
            $this->c->personnes()->changerVue($portee, $this->c->garde()->personneCourante(), $vue);
        }
        return new RedirectResponse('/', 303);
    }

    /** @param array<string, string> $p */
    public function arrivee(Request $requete, array $p): Response
    {
        return $this->pageArrivee($p['jeton'], null, null);
    }

    /** @param array<string, string> $p */
    public function rejoindre(Request $requete, array $p): Response
    {
        $nom = trim($requete->request->getString('nom'));
        $motDePasse = $requete->request->getString('mot_de_passe');
        $erreur = $nom === '' ? 'Un nom est nécessaire.' : MotDePasse::erreur($motDePasse, $motDePasse);
        if ($erreur !== null) {
            return $this->pageArrivee($p['jeton'], $erreur, $nom, 422);
        }
        $membre = $this->c->collegues()->rejoindre($p['jeton'], $nom, $motDePasse);
        if ($membre === null) {
            return $this->pageArrivee($p['jeton'], null, null);
        }
        $this->c->authentification()->ouvrirSession($requete, $membre['artisan'], $membre['version'], false, null, $membre['personne']);
        $entreprise = $this->c->artisans()->parId($membre['artisan'])['entreprise'] ?? '';
        Flash::dire($requete, 'info', "Bienvenue dans $entreprise.");
        return new RedirectResponse('/', 303);
    }

    private function pageArrivee(string $jeton, ?string $erreur, ?string $nom, int $code = 200): Response
    {
        $personneId = $this->c->liensAcces()->invitationDuLien($jeton);
        $personne = $personneId === null ? null : $this->c->personnes()->parId($personneId);
        if ($personne === null) {
            // Lien expiré, déjà servi, annulé ou inventé : qui invitait, quand on le sait encore (D-0362, D1).
            $artisanId = $this->c->liensAcces()->entrepriseDUneInvitation($jeton);
            return new Response($this->c->twig()->render('rejoindre.html.twig', [
                'perime' => true,
                'titulaire' => $artisanId === null ? null : $this->c->artisans()->nomDuTitulaire($artisanId),
            ]), 410);
        }
        $artisan = $this->c->artisans()->parId($personne['artisan_id']);
        $reponse = new Response($this->c->twig()->render('rejoindre.html.twig', [
            'perime' => false,
            'entreprise' => $artisan['entreprise'] ?? '',
            'titulaire' => $this->c->artisans()->nomDuTitulaire($personne['artisan_id']),
            'nom' => $nom ?? $personne['nom'],
            'courriel_compte' => (string) $personne['courriel'],
            'action' => '/rejoindre/' . $jeton,
            'erreur' => $erreur,
            'longueur_min' => MotDePasse::LONGUEUR_MIN,
        ]), $code);
        // Le jeton est dans l'adresse : pas de cache (comme MotDePasseControleur).
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /** @param array<string, string> $erreurs */
    private function pageInviter(Portee $portee, string $nom, string $courriel, array $erreurs, int $code = 200): Response
    {
        return new Response($this->c->twig()->render('equipe_inviter.html.twig', [
            'nom' => $nom,
            'courriel' => $courriel,
            'erreurs' => $erreurs,
            'sommaire' => ReglagesControleur::sommaire($this->c, $portee),
        ]), $code);
    }

    /** L'entreprise du titulaire connecté, abonnée à Équipe ; 404 sinon. */
    private function portee(Request $requete): Portee
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        if (!self::equipeOuverte($this->c, $portee)) {
            throw new PageIntrouvable();
        }
        return $portee;
    }

    /**
     * @param array<string, string> $p
     * @return array{id: int, nom: string, statut: string}
     */
    private function personne(Portee $portee, array $p): array
    {
        $personne = $this->c->personnes()->dansLEntreprise($portee, (int) $p['id']);
        if ($personne === null || !in_array($personne['statut'], [DepotPersonnes::INVITEE, DepotPersonnes::MEMBRE], true)) {
            throw new PageIntrouvable();
        }
        return ['id' => $personne['id'], 'nom' => $personne['nom'], 'statut' => $personne['statut']];
    }
}
