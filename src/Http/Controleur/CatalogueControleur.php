<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Catalogue\Recherche;
use OffreGen\Catalogue\SaisieProduit;
use OffreGen\Offre\Tva;
use OffreGen\Donnees\DepotProduits;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\Formats;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Offre\Saisie;
use OffreGen\Offre\SaisieRefusee;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Onglet Catalogue : consulter, chercher, ajouter, modifier et supprimer les produits de l'artisan.
 *
 * @phpstan-import-type Produit from DepotProduits
 */
final class CatalogueControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Tous les produits sont rendus ; ceux qu'écarte la recherche portent « hidden ». Ainsi app.js
     * peut filtrer à la frappe sans recharger, et la page marche aussi sans JavaScript.
     */
    public function liste(Request $requete): Response
    {
        $produits = $this->depot($requete)->tous();
        $q = mb_substr($requete->query->getString('q'), 0, 100);
        $cat = mb_substr($requete->query->getString('cat'), 0, 100);
        // « Sans prix » (refonte 2026-12) n'est pas une catégorie : le gabarit cache les produits chiffrés.
        $gardes = array_column(Recherche::filtrer($produits, $q, $cat === '__sans' ? '' : $cat), 'id', 'id');
        $groupes = [];
        foreach ($produits as $p) {
            $groupes[$p['categorie']][] = $p + ['texte' => Recherche::texte($p), 'visible' => isset($gardes[$p['id']])];
        }
        return new Response($this->c->twig()->render('catalogue.html.twig', [
            'groupes' => $groupes,
            'nombre' => count($produits),
            'trouves' => count($gardes),
            // Rappel vers l'écran « Vos prix » tant qu'un produit est sans prix.
            'sans_prix' => count(array_filter($produits, static fn (array $p): bool => $p['prix_centimes'] === 0)),
            'q' => $q,
            'cat' => $cat,
            // Décision D1 du 2026-11-20 : une invitation sobre à importer d'anciennes offres, tant que l'import n'a pas servi.
            'import_propose' => !$this->c->imports(new Portee($requete->attributes->getInt('_artisan')))->aDejaIntegre(),
            'unites' => Saisie::UNITES,
        ]));
    }

    /**
     * Refonte 2026-12 (prototype, Mes prix) : nom, catégorie, prix et unité corrigés sur place dans la liste. Le reste de
     * la fiche (mots reconnus, TVA) ne change pas. En JSON pour l'envoi au changement (app.js, prixSurPlace).
     *
     * @param array<string, string> $parametres
     */
    public function surPlace(Request $requete, array $parametres): Response
    {
        $p = $this->produit($requete, $parametres);
        $json = str_contains((string) $requete->headers->get('Accept'), 'application/json');
        $designation = trim(mb_substr($requete->request->getString('designation'), 0, 255));
        $categorie = trim(mb_substr($requete->request->getString('categorie'), 0, 100));
        $saisie = trim($requete->request->getString('prix'));
        $prix = $saisie === '' ? 0 : Saisie::centimes($saisie);
        $unite = Saisie::unite($requete->request->getString('unite'), $p['unite']);
        $erreurs = [];
        if ($designation === '') {
            $erreurs['designation'] = 'Le nom du produit ne peut pas être vide.';
        }
        if ($prix === null) {
            $erreurs['prix'] = "Prix en francs, par exemple 28 ou 28.50.";
        }
        if ($unite === null) {
            $erreurs['unite'] = 'Choisissez une unité.';
        }
        if ($erreurs !== [] || $prix === null || $unite === null) {
            return $json ? new JsonResponse(['ok' => false, 'erreurs' => $erreurs], 422) : new Response(implode(' ', $erreurs), 422);
        }
        $this->depot($requete)->modifier($p['id'], ['designation' => $designation, 'categorie' => $categorie !== '' ? $categorie : $p['categorie'],
            'prix_centimes' => $prix, 'unite' => $unite] + $p);
        if ($json) {
            // « affiche » : le prix au format de la liste (« 65.00 »), remis dans le champ après l'enregistrement.
            return new JsonResponse(['ok' => true, 'prix' => $prix, 'affiche' => $prix > 0 ? Formats::montant($prix) : '']);
        }
        Flash::dire($requete, 'info', Flash::cite($designation) . ' enregistré');
        return new RedirectResponse('/catalogue#p' . $p['id'], 303);
    }

    public function nouveau(Request $requete): Response
    {
        $champs = self::vide();
        $champs['designation'] = mb_substr($requete->query->getString('q'), 0, 255);
        $champs['categorie'] = mb_substr($requete->query->getString('cat'), 0, 100);
        return $this->formulaire($requete, null, $champs, [], 200);
    }

    public function creer(Request $requete): Response
    {
        $champs = self::champs($requete);
        try {
            $produit = SaisieProduit::lire($champs);
        } catch (SaisieRefusee $e) {
            return $this->formulaire($requete, null, $champs, $e->erreurs, 422);
        }
        $id = $this->depot($requete)->creer($produit);
        Flash::dire($requete, 'info', Flash::cite($produit['designation']) . ' ajouté au catalogue');
        return new RedirectResponse('/catalogue#p' . $id, 303);
    }

    /** @param array<string, string> $parametres */
    public function fiche(Request $requete, array $parametres): Response
    {
        $p = $this->produit($requete, $parametres);
        $champs = ['designation' => $p['designation'], 'unite' => $p['unite'], 'prix' => Formats::saisiePrix($p['prix_centimes']),
                   'categorie' => $p['categorie'], 'nouvelle_categorie' => '', 'synonymes' => $p['synonymes'] ?? '',
                   'tva' => $p['tva_pour_dix_mille'] === null ? '' : (string) $p['tva_pour_dix_mille']];
        return $this->formulaire($requete, $p, $champs, [], 200);
    }

    /** @param array<string, string> $parametres */
    public function modifier(Request $requete, array $parametres): Response
    {
        $p = $this->produit($requete, $parametres);
        $champs = self::champs($requete);
        try {
            $produit = SaisieProduit::lire($champs, $p['unite']);
        } catch (SaisieRefusee $e) {
            return $this->formulaire($requete, $p, $champs, $e->erreurs, 422);
        }
        $this->depot($requete)->modifier($p['id'], $produit);
        Flash::dire($requete, 'info', Flash::cite($produit['designation']) . ' enregistré');
        return new RedirectResponse('/catalogue#p' . $p['id'], 303);
    }

    /** @param array<string, string> $parametres */
    public function confirmerSuppression(Request $requete, array $parametres): Response
    {
        return new Response($this->c->twig()->render('produit_supprimer.html.twig', ['p' => $this->produit($requete, $parametres)]));
    }

    /** @param array<string, string> $parametres */
    public function supprimer(Request $requete, array $parametres): Response
    {
        $p = $this->produit($requete, $parametres);
        $this->depot($requete)->supprimer($p['id']);
        Flash::dire($requete, 'info', Flash::cite($p['designation']) . ' supprimé de mes prix');
        return new RedirectResponse('/catalogue', 303);
    }

    private function depot(Request $requete): DepotProduits
    {
        return $this->c->produits(new Portee($requete->attributes->getInt('_artisan')));
    }

    /**
     * @param array<string, string> $parametres
     * @return Produit
     */
    private function produit(Request $requete, array $parametres): array
    {
        return $this->depot($requete)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
    }

    /** @return array{designation: string, unite: string, prix: string, categorie: string, nouvelle_categorie: string, synonymes: string, tva: string} */
    private static function champs(Request $requete): array
    {
        $r = $requete->request;
        return ['designation' => $r->getString('designation'), 'unite' => $r->getString('unite'), 'prix' => $r->getString('prix'),
                'categorie' => $r->getString('categorie'), 'nouvelle_categorie' => $r->getString('nouvelle_categorie'),
                'synonymes' => $r->getString('synonymes'), 'tva' => $r->getString('tva')];
    }

    /** @return array{designation: string, unite: string, prix: string, categorie: string, nouvelle_categorie: string, synonymes: string, tva: string} */
    private static function vide(): array
    {
        return ['designation' => '', 'unite' => 'pce', 'prix' => '', 'categorie' => '', 'nouvelle_categorie' => '', 'synonymes' => '', 'tva' => ''];
    }

    /**
     * @param Produit|null $p le produit modifié, null pour un nouveau
     * @param array<string, string> $champs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $p, array $champs, array $erreurs, int $code): Response
    {
        $categories = $this->depot($requete)->categories();
        $unites = Saisie::UNITES;
        if ($p !== null && !in_array($p['unite'], $unites, true)) {
            $unites[] = $p['unite'];
        }
        return new Response($this->c->twig()->render('produit.html.twig', [
            'p' => $p,
            'champs' => $champs,
            'erreurs' => $erreurs,
            'categories' => $categories,
            'unites' => $unites,
            'taux_tva' => Tva::TAUX,
            'tva_entreprise' => $this->c->reglages(new Portee($requete->attributes->getInt('_artisan')))->lire()->tvaPourDixMille,
        ]), $code);
    }
}
