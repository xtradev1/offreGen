<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Response;

/**
 * La page de vente de Dicta (chantier 2026-11-27_site-vente) : « / » pour un visiteur sans session, « /decouvrir »
 * pour tous, et une adresse par métier (« /metiers/peintre », « /metiers/jardinier »), que le serveur rend avec le titre et les deux
 * phrases du métier (Xavier, 2026-12-02, E6). Aucune donnée lue ni écrite : l'essai sans compte passe par
 * EssaiControleur.
 *
 * @phpstan-type MetierSite array{cle: string, libelle: string, titre: string, h1: string, intro: string}
 */
final class PresentationControleur
{
    public const TITRE = 'Dicta, vos offres dictées';
    public const DESCRIPTION = "Une application pour les artisans du bâtiment. Vous parlez pièce par pièce, l'offre arrive chiffrée avec vos prix.";
    public const H1 = "Dictez votre visite de chantier. Dicta rédige l'offre pour vous.";
    /** Sans métier choisi, la page se règle sur le peintre (Xavier, 2026-12-03 : « garde le peintre »). */
    public const METIER_PAR_DEFAUT = 'peintre';
    /** « Autre métier » et « Autre prestation » n'ont rien de propre à dire : hors index (Xavier, 2026-12-03). */
    private const HORS_INDEX = ['autre', 'prestation'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Les adresses par métier, écrites par l'intégration de la page (config/metiers-site.json).
     *
     * @return array<string, MetierSite>
     */
    public static function metiers(string $racine): array
    {
        // Lu une fois par requête : la déclaration des routes et la page le demandent toutes deux.
        static $lus = [];
        return $lus[$racine] ??= self::lire($racine . '/config/metiers-site.json');
    }

    /**
     * Les adresses des métiers que les moteurs de recherche peuvent indexer, dans l'ordre du fichier.
     *
     * @return list<string>
     */
    public static function adressesIndexees(string $racine): array
    {
        return array_keys(array_filter(self::metiers($racine), static fn (array $m): bool => !in_array($m['cle'], self::HORS_INDEX, true)));
    }

    /**
     * Un fichier absent ne coupe pas le site : les routes sont déclarées à chaque requête, « /sante » comprise. Sans
     * lui, la page de vente reste servie sans adresses par métier (revue du 2026-12-03). Un fichier présent mais faux,
     * lui, arrête tout : il vient d'une intégration ratée, que les tests doivent voir.
     *
     * @return array<string, MetierSite>
     */
    private static function lire(string $fichier): array
    {
        if (!is_file($fichier)) {
            return [];
        }
        $liste = json_decode((string) file_get_contents($fichier), true);
        if (!is_array($liste)) {
            throw new \RuntimeException('config/metiers-site.json illisible.');
        }
        $metiers = [];
        foreach ($liste as $adresse => $m) {
            if (!is_string($adresse) || preg_match('/^[a-z]+(-[a-z]+)*$/', $adresse) !== 1 || !is_array($m)) {
                throw new \RuntimeException('config/metiers-site.json : adresse de métier invalide.');
            }
            $metiers[$adresse] = [];
            foreach (['cle', 'libelle', 'titre', 'h1', 'intro'] as $champ) {
                if (!is_string($m[$champ] ?? null) || $m[$champ] === '') {
                    throw new \RuntimeException("config/metiers-site.json : $adresse sans $champ.");
                }
                $metiers[$adresse][$champ] = $m[$champ];
            }
        }
        return $metiers;
    }

    /** @param string|null $adresse l'adresse d'un métier (« jardinier ») ; null : la page sans métier choisi */
    public function page(bool $connecte, ?string $adresse = null): Response
    {
        $metiers = self::metiers($this->c->racine());
        $defaut = $metiers[self::METIER_PAR_DEFAUT] ?? ['h1' => self::H1];
        $m = $adresse === null ? null : ($metiers[$adresse] ?? null);
        return new Response($this->c->twig()->render('presentation.html.twig', [
            'connecte' => $connecte,
            'demos_reservables' => $this->c->demosReservables(),
            // L'adresse du métier : le script de la page y lit son réglage de départ.
            'metier' => $m === null ? '' : $adresse,
            'titre' => $m['titre'] ?? self::TITRE,
            // La phrase par métier ne s'affiche plus dans la page (description de la maquette validée le 2026-12-04) :
            // elle reste la description de la page pour les moteurs de recherche.
            'description' => $m['intro'] ?? self::DESCRIPTION,
            'h1' => ($m ?? $defaut)['h1'],
            // Indexation (Xavier, 2026-12-04) : ouverte par INDEXABLE=1 dans le .env, que seule la production porte.
            // « /decouvrir » rend la même page que « / » : son adresse canonique est l'accueil.
            'indexable' => ReferencementControleur::ouvert($this->c) && ($m === null || !in_array($m['cle'], self::HORS_INDEX, true)),
            'canonique' => ReferencementControleur::adresse($this->c, $m === null ? '/' : '/metiers/' . $adresse),
            // L'image d'un lien partagé : l'icône, en attendant une image de 1200 sur 630 pixels.
            'image_partage' => ReferencementControleur::adresse($this->c, '/img/dicta-icone-512.png'),
        ]));
    }
}
