<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Catalogue\CatalogueFictif;
use OffreGen\Compte\Activite;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Compte\EssaisSite;
use OffreGen\Compte\LimiteEssai;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La page « Créer mon compte gratuit » (/compte-gratuit), sans passer par l'essai (Xavier, 2026-12-05 ; maquettes
 * MAQUETTE-compte-direct.html et MAQUETTE-passer-dictee.html du chantier 2026-11-17_mise-en-production). Deux
 * entrées : la page de connexion, et « Passer la dictée et créer mon compte » dans la fenêtre de l'essai.
 *
 * Publique, sans session : le formulaire porte son jeton CSRF, contrôlé par le noyau. Le compte se prépare et le
 * courriel part après la réponse (CompteDirect::preparer) : l'écran « Votre lien est prêt ! » est le même, que
 * l'adresse ait déjà un compte ou non.
 */
final class CompteDirectControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public function formulaire(Request $requete): Response
    {
        if ($this->c->authentification()->artisanConnecte($requete) !== null) {
            return new RedirectResponse('/', 303);
        }
        return $this->page(['courriel' => '', 'metier' => ''], null, 200);
    }

    /**
     * « Recevoir le lien », ou « Corriger l'adresse » depuis l'écran d'après : le formulaire revient rempli, rien ne part.
     */
    public function envoyer(Request $requete): Response
    {
        if ($this->c->authentification()->artisanConnecte($requete) !== null) {
            return new RedirectResponse('/', 303);
        }
        $saisi = mb_substr(trim($requete->request->getString('courriel')), 0, 254);
        $metier = $requete->request->getString('metier');
        $champs = ['courriel' => $saisi, 'metier' => $metier];
        if ($requete->request->getString('corriger') !== '') {
            return $this->page($champs, null, 200);
        }
        try {
            $demande = $this->c->compteDirect()->demander($this->ip($requete), $saisi, $metier);
        } catch (LimiteEssai $e) {
            return $this->page($champs, $e->getMessage(), 429);
        } catch (\InvalidArgumentException $e) {
            return $this->page($champs, $e->getMessage(), 422);
        }
        $compte = $this->c->compteDirect();
        $this->c->apresReponse()->ajouter(static fn () => $compte->preparer($demande['essai'], $demande['courriel'], $metier));
        $reponse = new Response($this->c->twig()->render('compte_direct.html.twig', [
            'envoye' => $demande['courriel'],
            'metier' => $metier,
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /** @param array{courriel: string, metier: string} $champs */
    private function page(array $champs, ?string $erreur, int $code): Response
    {
        // Un métier inconnu ne présélectionne rien : la liste repart sur « Choisissez votre métier ».
        $champs['metier'] = isset(CatalogueFictif::libelles()[$champs['metier']]) ? $champs['metier'] : '';
        $reponse = new Response($this->c->twig()->render('compte_direct.html.twig', $champs + [
            'envoye' => null,
            'groupes' => self::groupes($this->c->racine()),
            'offres' => CompteGratuit::OFFRES,
            'erreur' => $erreur,
        ]), $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /**
     * Les métiers de l'essai, mêmes clés et mêmes libellés que la page de vente (config/metiers-site.json), rangés par
     * activité comme la liste de la fenêtre (public/js/essai.js).
     *
     * @return array<string, array<string, string>> libellé de l'activité => [clé => libellé du métier]
     */
    private static function groupes(string $racine): array
    {
        $groupes = [];
        foreach (Activite::cases() as $a) {
            $groupes[$a->libelle()] = [];
        }
        foreach (PresentationControleur::metiers($racine) as $m) {
            $groupes[Activite::duMetier($m['cle'])->libelle()][$m['cle']] = $m['libelle'];
        }
        return array_filter($groupes);
    }

    private function ip(Request $requete): string
    {
        return EssaisSite::empreinteIp($requete->getClientIp() ?? '0.0.0.0', $this->c->horloge()->now(), $this->c->cleEmpreintes());
    }
}
