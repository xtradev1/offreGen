<?php

declare(strict_types=1);

namespace OffreGen\Adresse;

/**
 * La localité d'un lieu dicté, ramenée au nom officiel qui lui ressemble le plus à l'oreille (« Port-Entruy »
 * donne « Porrentruy »), sans appel au modèle. Règle de Xavier (2026-12-02) : un vrai nom de localité, même faux,
 * plutôt qu'un mot bizarre ; le client dicté reste une proposition « à confirmer ».
 *
 * Seul le dernier morceau du lieu est lu (la localité) : la rue n'est jamais touchée, ni le reste de la dictée.
 * La recherche se limite à la région de l'artisan (premier chiffre de son NPA) : sans elle, « Belfort » devenait
 * « Belfaux » et « Lyon » « Glion » (banc du 2026-12-02, ETAT du chantier 2026-12-01_recette-video).
 */
final class CorrecteurLocalite
{
    /**
     * Écart maximal entre les deux clés phonétiques : distance d'édition rapportée à la plus longue. Banc du
     * 2026-12-02 dans la région 2 : 22 noms jurassiens abîmés sur 23 retrouvés, le plus éloigné à 0,375
     * (« courant blanc », Courrendlin). Au-dessous du seuil restent aussi des villes françaises (« Paris » donne
     * Péry à 0,25) : la règle de Xavier l'accepte, le client restant à confirmer.
     */
    public const ECART_MAX = 0.4;

    /** Un morceau qui commence ainsi est une rue. */
    private const RUE = '/^(rue|route|rte|chemin|ch|avenue|av|place|pl|impasse|allee|quai|boulevard|bd|sentier|passage|ruelle|faubourg|grand rue)\b/';

    /** Un lieu qui nomme un pays voisin n'est pas en Suisse. */
    private const ETRANGER = '/\b(france|allemagne|italie|autriche)\b/';

    /**
     * Prononciation française, dans l'ordre. « # » marque un e muet de fin de mot : il empêche « trame » de se
     * lire « tran », puis disparaît.
     */
    private const SONS = [
        '/ph/' => 'f', '/qu/' => 'k', '/q/' => 'k', '/ck/' => 'k', '/c(?=[eiy])/' => 's', '/c/' => 'k',
        '/g(?=[eiy])/' => 'j', '/gu(?=[eiy])/' => 'g', '/x/' => 'ks', '/w/' => 'v', '/y/' => 'i', '/h/' => '',
        '/eau|au/' => 'o', '/ai|ei/' => 'e', '/ou/' => 'u',
        '/(en|an|em|am)(?![aeiou#])/' => 'A', '/(on|om)(?![aeiou#])/' => 'O', '/(in|im)(?![aeiou#])/' => 'I',
        '/z/' => 's',
    ];

    /** @var list<array{nom: string, npa: string, exacte: string, son: string}>|null */
    private static ?array $index = null;

    /**
     * @return array{avant: string, apres: string}|null le nom de localité tel qu'il est dans le lieu, et le nom
     *                                                  officiel qui le remplace ; null : rien à corriger
     */
    public static function corriger(string $lieu, ?string $npaArtisan): ?array
    {
        if (preg_match(self::ETRANGER, Localites::cle($lieu)) === 1) {
            return null;
        }
        $morceau = self::morceauLocalite($lieu);
        if ($morceau === null) {
            return null;
        }
        $nom = $morceau;
        $npa = null;
        if (preg_match('/^(\d{4})\s+(.+)$/u', $morceau, $m) === 1) {
            [$npa, $nom] = [$m[1], $m[2]];
        } elseif (preg_match('/\d/', $morceau) === 1) {
            return null;
        }
        if (preg_match(self::RUE, Localites::cle($nom)) === 1) {
            return null;
        }
        $officiel = self::officiel($nom, $npa, $npaArtisan);
        return $officiel === null || $officiel === $nom ? null : ['avant' => $nom, 'apres' => $officiel];
    }

    /** Le nom remplacé partout où il paraît en mot entier, sans tenir compte de la casse. */
    public static function remplacer(string $texte, string $avant, string $apres): string
    {
        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{N}])' . preg_quote($avant, '/') . '(?![\p{L}\p{N}])/iu',
            static fn (): string => $apres,
            $texte,
        );
    }

    /** La clé de prononciation d'un nom : « Port-Entruy » et « Porrentruy » donnent toutes deux « porAtrui ». */
    public static function son(string $nom): string
    {
        $cle = '';
        foreach (explode(' ', (string) preg_replace('/[^a-z]+/', ' ', Localites::cle(self::sansCanton($nom)))) as $mot) {
            if ($mot === '') {
                continue;
            }
            // Lettres muettes de fin de mot, lues avant toute autre règle.
            if (strlen($mot) > 2) {
                $mot = (string) preg_replace(['/[tdxsz]+$/', '/e$/'], ['', '#'], $mot);
            }
            $mot = (string) preg_replace(array_keys(self::SONS), array_values(self::SONS), $mot);
            $cle .= str_replace('#', '', $mot);
        }
        return (string) preg_replace('/(.)\1+/', '$1', $cle);
    }

    /** Le dernier morceau du lieu, sans « à » devant : « rue de la Gare 3, à Port-Entruy » donne « Port-Entruy ». */
    private static function morceauLocalite(string $lieu): ?string
    {
        $morceaux = array_values(array_filter(
            array_map(static fn (string $m): string => trim((string) preg_replace('/\s+/u', ' ', $m)), preg_split('/\R|,/u', $lieu) ?: []),
            static fn (string $m): bool => $m !== '',
        ));
        if ($morceaux === []) {
            return null;
        }
        $dernier = $morceaux[count($morceaux) - 1];
        if (preg_match('/^(?:.*\s)?[àÀ]\s+(.+)$/u', $dernier, $m) === 1) {
            $dernier = trim($m[1]);
        }
        return $dernier === '' ? null : $dernier;
    }

    private static function officiel(string $nom, ?string $npa, ?string $npaArtisan): ?string
    {
        if ($npa !== null && Localites::de($npa) !== []) {
            $exact = Localites::officielle($npa, $nom);
            if ($exact !== null) {
                return $exact;
            }
            $candidats = array_values(array_filter(self::index(), static fn (array $l): bool => $l['npa'] === $npa));
        } else {
            $region = $npaArtisan !== null && preg_match('/^[1-9]\d{3}$/', $npaArtisan) === 1 ? $npaArtisan[0] : null;
            $candidats = $region === null
                ? self::index()
                : array_values(array_filter(self::index(), static fn (array $l): bool => $l['npa'][0] === $region));
            // Un nom juste, à la casse ou aux accents près, se garde où qu'il soit en Suisse : la région d'abord.
            $exacte = Localites::cle(self::sansCanton($nom));
            foreach ([$candidats, self::index()] as $liste) {
                foreach ($liste as $l) {
                    if ($l['exacte'] === $exacte) {
                        return $l['nom'];
                    }
                }
            }
        }
        $son = self::son($nom);
        if ($son === '') {
            return null;
        }
        $meilleur = null;
        $ecartMin = INF;
        foreach ($candidats as $l) {
            $ecart = levenshtein($son, $l['son']) / max(strlen($son), strlen($l['son']));
            if ($ecart < $ecartMin) {
                [$meilleur, $ecartMin] = [$l['nom'], $ecart];
            }
        }
        return $ecartMin <= self::ECART_MAX ? $meilleur : null;
    }

    /** « Fontaines NE » donne « Fontaines », « Lausanne 25 » donne « Lausanne ». */
    private static function sansCanton(string $nom): string
    {
        return (string) preg_replace('/\s+(?:[A-Z]{2}|\d+)$/u', '', trim($nom));
    }

    /** @return list<array{nom: string, npa: string, exacte: string, son: string}> */
    private static function index(): array
    {
        if (self::$index === null) {
            self::$index = [];
            foreach (Localites::parNpa() as $npa => $noms) {
                foreach ($noms as $n) {
                    $nom = Localites::base($n);
                    self::$index[] = ['nom' => $nom, 'npa' => (string) $npa, 'exacte' => Localites::cle(self::sansCanton($nom)), 'son' => self::son($nom)];
                }
            }
        }
        return self::$index;
    }
}
