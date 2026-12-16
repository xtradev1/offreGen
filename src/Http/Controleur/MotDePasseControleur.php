<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Authentification;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Compte\LiensAcces;
use OffreGen\Compte\MotDePasse;
use OffreGen\Compte\Ouverture;
use OffreGen\Compte\ResultatConnexion;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Arrivee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * « Mot de passe oublié », lien d'accès reçu par courriel, et rubrique « Mot de passe » des réglages
 * (décisions P1, P3 B, P4 et A3 A de Xavier, 2026-11-18 ; l'aspect suivra la marque).
 */
final class MotDePasseControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public function oubli(Request $requete): Response
    {
        return $this->page('mot_de_passe_oubli.html.twig', ['courriel' => '', 'erreur' => null]);
    }

    /** Même page, que le compte existe ou non ; le courriel part après la réponse (son délai ne trahit rien). */
    public function demander(Request $requete): Response
    {
        $courriel = trim($requete->request->getString('courriel'));
        if ($courriel === '' || mb_strlen($courriel) > 190) {
            return $this->page('mot_de_passe_oubli.html.twig', ['courriel' => $courriel, 'erreur' => 'Indiquez le courriel de votre compte.'], 422);
        }
        $this->c->apresReponse()->ajouter(fn () => $this->c->liensAcces()->demanderOubli($courriel));
        return $this->page('mot_de_passe_envoye.html.twig', ['courriel' => $courriel]);
    }

    /** @param array<string, string> $p */
    public function lien(Request $requete, array $p): Response
    {
        $artisan = $this->c->liensAcces()->artisanDuLien($p['jeton']);
        if ($artisan === null) {
            return $this->page('mot_de_passe_perime.html.twig', [], 410);
        }
        return $this->page('mot_de_passe_nouveau.html.twig', ['action' => '/mot-de-passe/' . $p['jeton'], 'erreur' => null, 'courriel_compte' => $this->courrielDuLien($p['jeton'], $artisan)] + $this->creation($artisan, $p['jeton']));
    }

    /** @param array<string, string> $p */
    public function choisir(Request $requete, array $p): Response
    {
        $action = '/mot-de-passe/' . $p['jeton'];
        $artisan = $this->c->liensAcces()->artisanDuLien($p['jeton']);
        if ($artisan === null) {
            return $this->page('mot_de_passe_perime.html.twig', [], 410);
        }
        $creation = $this->creation($artisan, $p['jeton']);
        $motDePasse = $requete->request->getString('mot_de_passe');
        // Un seul champ quand le client crée son premier mot de passe : il n'y a rien à confirmer.
        $erreur = MotDePasse::erreur($motDePasse, $creation['creation'] ? $motDePasse : $requete->request->getString('confirmation'));
        if ($erreur !== null) {
            return $this->page('mot_de_passe_nouveau.html.twig', ['action' => $action, 'erreur' => $erreur, 'courriel_compte' => $this->courrielDuLien($p['jeton'], $artisan)] + $creation, 422);
        }
        $resultat = $this->c->liensAcces()->utiliser($p['jeton'], $motDePasse);
        if ($resultat === null) {
            return $this->page('mot_de_passe_perime.html.twig', [], 410);
        }
        // Un compte d'équipe tape ensuite son code : un lien d'oubli ne contourne pas le second facteur (SPEC 3).
        $apres = $creation['offre'] !== null ? '/offres/' . $creation['offre'] : null;
        $ouverture = $this->c->authentification()->ouvrirSession($requete, $resultat['artisan'], $resultat['version'], false, $apres, $resultat['personne']);
        if ($resultat['motif'] === LiensAcces::OUBLI) {
            $this->c->noterSecurite($requete, $resultat['artisan'], $resultat['personne'], \OffreGen\Donnees\JournalSecurite::MOT_DE_PASSE_CHANGE, 'lien');
            $this->c->apresReponse()->ajouter(fn () => $this->c->liensAcces()->prevenirMotDePasseChange($resultat['artisan'], $resultat['personne']));
        }
        Flash::dire($requete, 'info', 'Mot de passe enregistré.');
        if ($ouverture === Ouverture::CodeAttendu) {
            return new RedirectResponse('/connexion/code', 303);
        }
        return new RedirectResponse($apres ?? Arrivee::page($this->c, $resultat['artisan']), 303);
    }

    /**
     * Le client d'un compte gratuit crée son premier mot de passe (onboarding, lot 13 b, R15 ; prototype du parcours,
     * écrans m2 et m2b) : un seul champ, et le bouton ouvre sa première offre s'il en a une. Tout autre lien, « Mot de
     * passe oublié » d'un compte qui avait déjà le sien compris, garde la page habituelle.
     *
     * @return array{creation: bool, offre: int|null}
     */
    private function creation(int $artisanId, string $jeton): array
    {
        // Le lien d'un membre (comptes Équipe) : l'état « premier mot de passe » est celui du titulaire, pas le sien.
        if ($this->c->liensAcces()->personneDuLien($jeton) !== null) {
            return ['creation' => false, 'offre' => null];
        }
        $compte = $this->c->artisans()->parId($artisanId);
        if ($compte === null || $compte['acces_en_attente'] !== 1 || !CompteGratuit::est($compte)) {
            return ['creation' => false, 'offre' => null];
        }
        return ['creation' => true, 'offre' => $this->c->offres(new Portee($artisanId))->premiere()['id'] ?? null];
    }

    public function reglages(Request $requete): Response
    {
        return $this->demonstration() ?? $this->page('reglages_mot_de_passe.html.twig', ['erreur' => null, 'courriel_compte' => $this->courrielConnecte($requete)]);
    }

    public function changer(Request $requete): Response
    {
        $refus = $this->demonstration();
        if ($refus !== null) {
            return $refus;
        }
        $artisan = $this->c->garde()->artisanCourant() ?? throw new \LogicException('Route artisan sans artisan.');
        $nouveau = $requete->request->getString('mot_de_passe');
        $actuel = $this->c->authentification()->verifierMotDePasseActuel($requete, $artisan, $requete->request->getString('ancien'));
        if ($actuel === ResultatConnexion::TropDEssais) {
            return $this->page('reglages_mot_de_passe.html.twig', ['erreur' => "Trop d'essais. Réessayez dans " . Authentification::FENETRE_MINUTES . ' minutes.', 'courriel_compte' => $this->courrielConnecte($requete)], 429);
        }
        $erreur = $actuel === ResultatConnexion::Reussie
            ? MotDePasse::erreur($nouveau, $requete->request->getString('confirmation'))
            : 'Le mot de passe actuel est faux.';
        if ($erreur !== null) {
            return $this->page('reglages_mot_de_passe.html.twig', ['erreur' => $erreur, 'courriel_compte' => $this->courrielConnecte($requete)], 422);
        }
        if (!$this->c->authentification()->remplacerMotDePasse($requete, $artisan, $nouveau)) {
            // Un lien d'oubli a servi pendant ce temps : celui-là l'emporte, cette session n'est plus la bonne.
            return new RedirectResponse('/connexion', 303);
        }
        $personne = $this->c->authentification()->personneConnectee($requete);
        $this->c->liensAcces()->annulerTout($artisan, $personne);
        $this->c->noterSecurite($requete, $artisan, $personne, \OffreGen\Donnees\JournalSecurite::MOT_DE_PASSE_CHANGE, 'reglages');
        $this->c->apresReponse()->ajouter(fn () => $this->c->liensAcces()->prevenirMotDePasseChange($artisan, $personne));
        Flash::dire($requete, 'info', 'Mot de passe changé. Les autres appareils sont déconnectés.');
        return new RedirectResponse('/reglages', 303);
    }

    /** Un compte de démonstration est partagé : son mot de passe ne change pas (revue du 2026-11-18). */
    private function demonstration(): ?Response
    {
        $artisan = $this->c->artisans()->parId($this->c->garde()->artisanCourant() ?? 0);
        if ($artisan === null || $artisan['demo'] !== 1) {
            return null;
        }
        return new Response($this->c->twig()->render('erreur.html.twig', ['code' => 403, 'titre' => 'Mot de passe fixe pour un compte de démonstration']), 403);
    }

    /** L'adresse de qui est connecté, titulaire ou membre (comptes Équipe). */
    private function courrielConnecte(Request $requete): string
    {
        $artisan = $this->c->garde()->artisanCourant();
        return $artisan === null ? '' : $this->c->authentification()->courrielDeLaSession($requete, $artisan);
    }

    /** L'adresse du lien : celle du membre qu'il désigne, sinon celle du titulaire. */
    private function courrielDuLien(string $jeton, int $artisanId): string
    {
        $personne = $this->c->liensAcces()->personneDuLien($jeton);
        return $personne === null ? $this->courriel($artisanId) : ($this->c->personnes()->parId($personne)['courriel'] ?? '');
    }

    /** L'adresse affichée en lecture seule au-dessus des champs, pour les gestionnaires de mots de passe. */
    private function courriel(?int $artisanId): string
    {
        return $this->c->artisans()->parId($artisanId ?? 0)['courriel'] ?? '';
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        // Les réglages (refonte 2026-12) : la liste des rubriques à côté de « Mot de passe ».
        if ($gabarit === 'reglages_mot_de_passe.html.twig') {
            $artisan = $this->c->garde()->artisanCourant();
            $vars['sommaire'] = $artisan === null ? null : ReglagesControleur::sommaire($this->c, new Portee($artisan));
        }
        $reponse = new Response($this->c->twig()->render($gabarit, $vars + ['longueur_min' => MotDePasse::LONGUEUR_MIN]), $code);
        // Le jeton est dans l'adresse de la page : pas de cache. Vers un autre site, la règle du noyau
        // (strict-origin-when-cross-origin) ne transmet que le domaine, et la page ne charge rien d'ailleurs.
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
