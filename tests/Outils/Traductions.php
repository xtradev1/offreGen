<?php

declare(strict_types=1);

namespace OffreGen\Tests\Outils;

use OffreGen\Http\Textes;

/**
 * Les écarts d'un fichier de langue (config/traductions/<langue>.json) avec le français de base (D-0321). Une langue
 * ouverte est complète : chaque texte français a sa traduction, faite sur le texte français d'aujourd'hui (source), avec
 * les mêmes variables et les mêmes balises.
 */
final class Traductions
{
    /** @return list<string> un écart par ligne, vide si le fichier est juste */
    public static function ecarts(string $fichierBase, string $fichierLangue): array
    {
        $langue = basename($fichierLangue, '.json');
        if ($langue === Textes::BASE || !in_array($langue, Textes::LANGUES, true)) {
            return ["$langue : langue non prévue (" . implode(', ', Textes::LANGUES) . ')'];
        }
        $base = [];
        foreach (Textes::lire($fichierBase) as $t) {
            $base[$t['id']] = $t['texte'];
        }
        $ecarts = [];
        $vus = [];
        foreach (Textes::lire($fichierLangue) as $t) {
            $id = $t['id'];
            if (isset($vus[$id])) {
                $ecarts[] = "$langue $id : en double";
                continue;
            }
            $vus[$id] = true;
            if (!isset($base[$id])) {
                $ecarts[] = "$langue $id : n'existe plus en français";
                continue;
            }
            if (($t['source'] ?? null) !== $base[$id]) {
                $ecarts[] = "$langue $id : périmé, le français a changé depuis la traduction";
            }
            if (trim($t['texte']) === '') {
                $ecarts[] = "$langue $id : vide";
            }
            if (self::variables($t['texte']) !== self::variables($base[$id])) {
                $ecarts[] = "$langue $id : variables différentes du français";
            }
            if (self::balises($t['texte']) !== self::balises($base[$id])) {
                $ecarts[] = "$langue $id : balises différentes du français";
            }
            if (preg_match('/[\x{2014}\x{2013}]|&mdash;/u', $t['texte'])) {
                $ecarts[] = "$langue $id : tiret long";
            }
        }
        foreach (array_keys(array_diff_key($base, $vus)) as $id) {
            $ecarts[] = "$langue $id : manquant";
        }
        return $ecarts;
    }

    /** @return list<string> */
    private static function variables(string $texte): array
    {
        preg_match_all('/\{(\w+)\}/', $texte, $m);
        $v = array_values(array_unique($m[1]));
        sort($v);
        return $v;
    }

    /** @return list<string> les balises, attributs compris (un lien garde son adresse) ; une autre langue peut les déplacer */
    private static function balises(string $texte): array
    {
        preg_match_all('/<[^>]+>/', $texte, $m);
        $b = $m[0];
        sort($b);
        return $b;
    }
}
