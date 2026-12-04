<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Les adresses de courriel jetables (Yopmail, Mailinator et semblables), refusées là où un visiteur tape la sienne
 * (Xavier, 2026-12-03 : « refusé par défaut »). La liste est celle du projet public disposable-email-domains (domaine
 * public, CC0), copiée dans config/courriels-jetables.txt : un domaine par ligne. Sa mise à jour est décrite dans
 * docs/DEPLOIEMENT.md.
 *
 * Une liste ne ferme pas la porte : un service né hier n'y est pas. Elle écarte les services connus, rien de plus.
 */
final class AdressesJetables
{
    public const REFUS = "Dicta n'accepte pas les adresses jetables. Indiquez votre adresse habituelle.";
    private const FICHIER = __DIR__ . '/../../config/courriels-jetables.txt';

    /** @var array<string, array<string, true>> les domaines de chaque fichier lu, gardés le temps de la requête */
    private static array $listes = [];

    /**
     * Vrai si le domaine de l'adresse, ou un domaine dont il dépend, est sur la liste (« a.yopmail.com » comme
     * « yopmail.com »). Une adresse sans domaine n'est pas jetable : sa forme se juge ailleurs.
     */
    public static function est(string $courriel, string $fichier = self::FICHIER): bool
    {
        $arobase = strrpos($courriel, '@');
        if ($arobase === false) {
            return false;
        }
        $domaines = self::domaines($fichier);
        $parties = explode('.', strtolower(trim(substr($courriel, $arobase + 1), " \t.")));
        // Jusqu'au domaine de deux étiquettes : « com » seul n'est jamais sur la liste.
        while (count($parties) >= 2) {
            if (isset($domaines[implode('.', $parties)])) {
                return true;
            }
            array_shift($parties);
        }
        return false;
    }

    /**
     * @throws \InvalidArgumentException avec la phrase à montrer
     */
    public static function refuser(string $courriel): void
    {
        if (self::est($courriel)) {
            throw new \InvalidArgumentException(self::REFUS);
        }
    }

    /** @return array<string, true> */
    private static function domaines(string $fichier): array
    {
        if (!isset(self::$listes[$fichier])) {
            // Fichier absent : aucune adresse n'est refusée, le site continue de servir.
            $lignes = is_file($fichier) ? (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
            $domaines = [];
            foreach ($lignes as $ligne) {
                $domaine = strtolower(trim($ligne));
                if ($domaine !== '' && $domaine[0] !== '#') {
                    $domaines[$domaine] = true;
                }
            }
            self::$listes[$fichier] = $domaines;
        }
        return self::$listes[$fichier];
    }
}
