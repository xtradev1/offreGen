<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Règle d'un mot de passe choisi par l'artisan : 10 caractères au moins, sans autre contrainte de composition
 * (une longue phrase vaut mieux qu'un mot court mêlé de chiffres). 128 au plus : le hachage reste rapide. Les mots
 * de passe les plus courants sont refusés (config/mots-de-passe-courants.txt).
 */
final class MotDePasse
{
    public const LONGUEUR_MIN = 10;
    public const LONGUEUR_MAX = 128;
    public const COURANT = 'Ce mot de passe est trop courant. Choisissez-en un autre.';
    private const FICHIER = __DIR__ . '/../../config/mots-de-passe-courants.txt';

    /** @var array<string, array<string, true>> les mots de chaque fichier lu, gardés le temps de la requête */
    private static array $listes = [];

    /** @return string|null le message à montrer, ou null si le mot de passe convient */
    public static function erreur(string $motDePasse, string $confirmation): ?string
    {
        $longueur = mb_strlen($motDePasse);
        if ($longueur < self::LONGUEUR_MIN) {
            return 'Le mot de passe doit compter ' . self::LONGUEUR_MIN . ' caractères au moins.';
        }
        if ($longueur > self::LONGUEUR_MAX) {
            return 'Le mot de passe doit compter ' . self::LONGUEUR_MAX . ' caractères au plus.';
        }
        if ($motDePasse !== $confirmation) {
            return 'Les deux mots de passe ne sont pas les mêmes.';
        }
        if (self::courant($motDePasse)) {
            return self::COURANT;
        }
        return null;
    }

    /**
     * Vrai si le mot de passe figure dans la liste des mots de passe courants, sans égard à la casse (audit du
     * 2026-12-15, registre D-0417 : « 1234567890 » passait). La liste est locale : rien ne part vers un service en ligne.
     */
    public static function courant(string $motDePasse, string $fichier = self::FICHIER): bool
    {
        if (!isset(self::$listes[$fichier])) {
            // Fichier absent : aucun mot de passe n'est refusé pour cette raison, le site continue de servir.
            $lignes = is_file($fichier) ? (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
            $mots = [];
            foreach ($lignes as $ligne) {
                if ($ligne[0] !== '#') {
                    $mots[$ligne] = true;
                }
            }
            self::$listes[$fichier] = $mots;
        }
        return isset(self::$listes[$fichier][mb_strtolower($motDePasse)]);
    }
}
