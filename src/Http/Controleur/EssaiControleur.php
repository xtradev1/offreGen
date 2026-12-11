<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Audio\AudioRefuse;
use OffreGen\Compte\EssaisSite;
use OffreGen\Compte\LimiteEssai;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Systeme\Courriel;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'essai sans compte de la page de vente (chantier 2026-11-27_site-vente) : la fenêtre « Votre première offre » parle
 * à ces routes, en JSON. Publiques : le visiteur n'a pas de session. Son navigateur porte un témoin tiré au sort, dont
 * la base ne garde que l'empreinte ; l'essai lu ou modifié est toujours le dernier de ce témoin (EssaisSite). Aucune
 * route ne reçoit un numéro d'essai, de compte, d'offre ou d'enregistrement.
 *
 * Tout POST passe par le contrôle CSRF du noyau ; le jeton vient de la balise meta de la page.
 */
final class EssaiControleur
{
    public const TEMOIN = 'dicta_essai';
    private const FORMAT_TEMOIN = '/^[A-Za-z0-9_-]{43}$/';
    private const TEMOIN_JOURS = 30;
    /** Une dictée plus courte ne dit rien : l'application demande 5 secondes aussi (Xavier, 2026-11-12). */
    public const DUREE_MIN_MS = 5000;
    private const LIGNES_MAX = 300;
    public const ENTETE_COUPE = 'X-Dicta-Coupe';
    /** L'état rendu à un navigateur sans essai. */
    public const AUCUN = 'aucun';
    /** Une page A4, en points : l'unité des positions que rend DocumentPdf::blocs. */
    private const HAUTEUR_PAGE_POINTS = 841.89;

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function dictee(Request $requete): Response
    {
        $fichier = $requete->files->get('audio');
        if (!$fichier instanceof UploadedFile) {
            return self::json(['erreur' => "L'enregistrement n'est pas arrivé. Refaites la dictée."], 422);
        }
        $duree = ImportControleur::entier($requete->request->getString('duree_ms'), 1, 3600 * 1000);
        if ($duree !== null && $duree < self::DUREE_MIN_MS) {
            return self::json(['erreur' => "Dictée trop courte\u{00A0}: parlez 5 secondes au moins."], 422);
        }
        $temoin = $this->temoin($requete) ?? rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $metier = $requete->request->getString('metier');
        try {
            $uuid = $this->c->essaisSite()->recevoir(EssaisSite::empreinte($temoin), $this->ip($requete), $fichier, $metier === '' ? null : $metier,
                $duree, $requete->headers->get('User-Agent'), $requete->request->getString('parcours') ?: null);
        } catch (LimiteEssai $e) {
            return self::json(['erreur' => $e->getMessage(), 'limite' => $e->genre], 429);
        } catch (AudioRefuse $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        }
        $this->c->programmerTraitement($uuid);
        $reponse = self::json($this->etatDe(EssaisSite::empreinte($temoin), $requete) ?? ['etat' => 'transcription'], 201);
        // « Secure » d'après l'adresse du site, comme le témoin de session (Conteneur::optionsSession) : derrière le proxy
        // de l'hébergeur, la requête elle-même ne se sait pas toujours en HTTPS.
        $reponse->headers->setCookie(Cookie::create(self::TEMOIN, $temoin, $this->c->horloge()->now()->modify('+' . self::TEMOIN_JOURS . ' days'), '/', null,
            $requete->isSecure() || str_starts_with($this->c->parametre('APP_URL'), 'https://'), true, false, Cookie::SAMESITE_LAX));
        return $reponse;
    }

    public function etat(Request $requete): Response
    {
        $navigateur = $this->navigateur($requete);
        $etat = $navigateur === null ? null : $this->etatDe($navigateur, $requete);
        // La page le demande à chaque chargement : sans essai, une réponse 200 et non 404, qui salirait la console
        // du navigateur de chaque visiteur.
        return self::json($etat ?? ['etat' => self::AUCUN]);
    }

    public function metier(Request $requete): Response
    {
        $navigateur = $this->navigateur($requete);
        if ($navigateur === null) {
            return self::json(['erreur' => "Dictez d'abord votre offre."], 404);
        }
        try {
            $uuid = $this->c->essaisSite()->choisirMetier($navigateur, $this->ip($requete), $requete->request->getString('metier'), $requete->request->getString('entreprise'));
        } catch (LimiteEssai $e) {
            return self::json(['erreur' => $e->getMessage(), 'limite' => $e->genre], 429);
        } catch (\InvalidArgumentException $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            return self::json(['erreur' => $e->getMessage()], 409);
        }
        $this->c->programmerTraitement($uuid);
        return self::json($this->etatDe($navigateur, $requete) ?? ['etat' => 'redaction']);
    }

    public function offre(Request $requete): Response
    {
        $navigateur = $this->navigateur($requete);
        $lignes = self::lignesSaisies($requete->request->getString('lignes'));
        if ($navigateur === null || $lignes === null) {
            return self::json(['erreur' => "Vos changements n'ont pas été enregistrés. Rechargez la page."], $navigateur === null ? 404 : 422);
        }
        try {
            $this->c->essaisSite()->corriger($navigateur, $requete->request->getString('entreprise'), $lignes);
        } catch (\InvalidArgumentException $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            return self::json(['erreur' => $e->getMessage()], 409);
        }
        return self::json($this->etatDe($navigateur, $requete) ?? ['etat' => 'echec']);
    }

    /** Le PDF de l'offre du visiteur, que le lecteur de la page dessine : même code que le PDF d'un artisan. */
    public function apercu(Request $requete): Response
    {
        $navigateur = $this->navigateur($requete);
        // Chaque aperçu coûte deux rendus du PDF : un essai en a un nombre fini (EssaisSite::APERCUS_PAR_ESSAI).
        if ($navigateur !== null && $this->c->essaisSite()->visiteur($navigateur) !== null && !$this->c->essaisSite()->compterApercu($navigateur)) {
            return self::json(['erreur' => "L'aperçu a été demandé trop souvent."], 429);
        }
        $pdf = $navigateur === null ? null : $this->pdf($navigateur, true);
        if ($pdf === null) {
            return self::json(['erreur' => "Aucune offre d'essai en cours."], 404);
        }
        return new Response($pdf['contenu'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $pdf['nom'] . '"',
            'Cache-Control' => 'private, no-store',
            // Où la fenêtre arrête son dessin : juste au-dessus des totaux, en part de la hauteur de la page.
            self::ENTETE_COUPE => sprintf('%.3F', $pdf['coupe']),
        ]);
    }

    public function courriel(Request $requete): Response
    {
        $navigateur = $this->navigateur($requete);
        if ($navigateur === null) {
            return self::json(['erreur' => "Dictez d'abord votre offre."], 404);
        }
        try {
            $courriel = $this->c->essaisSite()->noterCourriel($navigateur, $this->ip($requete), $requete->request->getString('courriel'));
        } catch (LimiteEssai $e) {
            return self::json(['erreur' => $e->getMessage(), 'limite' => $e->genre], 429);
        } catch (\InvalidArgumentException $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            return self::json(['erreur' => $e->getMessage()], 409);
        }
        // Le PDF se rend et part après la réponse : la fenêtre n'attend pas la messagerie.
        $this->c->apresReponse()->ajouter(fn () => $this->envoyerOffre($navigateur, $courriel));
        return self::json($this->etatDe($navigateur, $requete) ?? ['etat' => 'pret']);
    }

    /**
     * L'offre part en PDF à l'adresse donnée, avec le lien « Créer mon compte gratuit ». Aucune route ne crée le compte
     * depuis la fenêtre : ce lien est le seul chemin, il prouve que le visiteur tient cette adresse (Xavier, 2026-12-03).
     */
    private function envoyerOffre(string $navigateur, string $courriel): void
    {
        $pdf = $this->pdf($navigateur);
        $visiteur = $this->c->essaisSite()->visiteur($navigateur);
        if ($pdf === null || $visiteur === null) {
            return;
        }
        // Null : l'adresse a été corrigée entre-temps. Cet envoi est dépassé, celui de la nouvelle adresse suit.
        $lien = $this->c->essaisSite()->lienDuCompte($visiteur['artisan'], $courriel);
        if ($lien === null) {
            return;
        }
        $adresse = rtrim($this->c->parametre('APP_URL', 'http://localhost:8000'), '/');
        Courriel::offreDuSite($pdf['client'], $lien, $pdf['prix_gardes'],
            $this->c->textes()->enClair('cg.b.signature'), $this->c->adresseDeContact())
            ->envoyerAvecPiece($this->c->messagerie(), $courriel, $this->c->nomApplication(), $adresse, $pdf['nom'], $pdf['contenu']);
    }

    /**
     * @param bool $avecCoupe mesurer où commencent les totaux (un rendu de plus) : pour l'aperçu seulement
     * @return array{contenu: string, nom: string, client: string|null, prix_gardes: bool, coupe: float}|null null sans offre rédigée
     */
    private function pdf(string $navigateur, bool $avecCoupe = false): ?array
    {
        $visiteur = $this->c->essaisSite()->visiteur($navigateur);
        if ($visiteur === null) {
            return null;
        }
        $portee = new Portee($visiteur['artisan']);
        $offres = $this->c->offres($portee);
        $offre = $offres->parId($visiteur['offre']);
        if ($offre === null) {
            return null;
        }
        $lignes = $offres->lignes($offre['id']);
        $d = (new OffreControleur($this->c))->vueDocument($portee, $offre, $lignes, $this->c->reglages($portee)->lireMarque());
        // L'aperçu s'arrête avant les totaux de la première page (« Total, conditions et signature : dans le PDF complet »).
        $coupe = 1.0;
        if ($avecCoupe) {
            $totaux = array_filter($this->c->documentPdf()->blocs(OffreControleur::htmlPdf($this->c, $d), ['doc-totaux'])['doc-totaux'],
                static fn (array $b): bool => $b['page'] === 1);
            if ($totaux !== []) {
                $coupe = max(0.2, min(1.0, (min(array_column($totaux, 'haut')) - 5) / self::HAUTEUR_PAGE_POINTS));
            }
        }
        return [
            'coupe' => $coupe,
            'contenu' => OffreControleur::rendrePdf($this->c, $d),
            'nom' => 'Offre-' . $offre['numero'] . '.pdf',
            'client' => $offre['client_nom'],
            // Un produit sans prix d'exemple à côté : le visiteur y a mis son prix (DepotProduits::fixerPrix).
            'prix_gardes' => array_filter($this->c->produits($portee)->tous(), static fn (array $p): bool => $p['prix_exemple_centimes'] === null) !== [],
        ];
    }

    /** @return array<string, mixed>|null */
    private function etatDe(string $navigateur, Request $requete): ?array
    {
        return $this->c->essaisSite()->etat($navigateur, $this->ip($requete));
    }

    /** Le témoin du navigateur, s'il a la forme de ceux que nous posons. */
    private function temoin(Request $requete): ?string
    {
        $temoin = $requete->cookies->get(self::TEMOIN);
        return is_string($temoin) && preg_match(self::FORMAT_TEMOIN, $temoin) === 1 ? $temoin : null;
    }

    private function navigateur(Request $requete): ?string
    {
        $temoin = $this->temoin($requete);
        return $temoin === null ? null : EssaisSite::empreinte($temoin);
    }

    private function ip(Request $requete): string
    {
        return EssaisSite::empreinteIp($requete->getClientIp() ?? '0.0.0.0', $this->c->horloge()->now(), $this->c->cleEmpreintes());
    }

    /**
     * Les lignes corrigées, telles que la fenêtre les envoie (structure « LigneSaisie » de PLAN.md).
     *
     * @return list<array{id: int, quantite: int, prix: int|null, choix: string|null, retiree: bool}>|null null si illisible
     */
    private static function lignesSaisies(string $json): ?array
    {
        if ($json === '' || strlen($json) > 60_000) {
            return null;
        }
        $liste = json_decode($json, true);
        if (!is_array($liste) || !array_is_list($liste) || count($liste) > self::LIGNES_MAX) {
            return null;
        }
        $lignes = [];
        foreach ($liste as $l) {
            if (!is_array($l) || !is_int($l['id'] ?? null) || !is_int($l['quantite'] ?? null) || !is_bool($l['retiree'] ?? null)
                || !(($l['prix'] ?? null) === null || is_int($l['prix'])) || !(($l['choix'] ?? null) === null || is_string($l['choix']))) {
                return null;
            }
            $lignes[] = ['id' => $l['id'], 'quantite' => $l['quantite'], 'prix' => $l['prix'] ?? null, 'choix' => $l['choix'] ?? null, 'retiree' => $l['retiree']];
        }
        return $lignes;
    }

    /** @param array<string, mixed> $donnees */
    private static function json(array $donnees, int $code = 200): JsonResponse
    {
        $reponse = new JsonResponse($donnees, $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
