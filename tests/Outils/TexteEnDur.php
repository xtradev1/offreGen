<?php

declare(strict_types=1);

namespace OffreGen\Tests\Outils;

/**
 * Le texte visible écrit en dur dans un gabarit Twig, au lieu de passer par texte() (D-0321) : nœuds de texte,
 * attributs lus par l'utilisateur (alt, title, placeholder, aria-label), chaînes de phrase dans une expression Twig.
 *
 * Détection par motifs, pas par analyse du HTML : elle signale ce qui contient au moins deux lettres de suite. Un
 * texte posé en JavaScript ou dans un data-* n'est pas vu.
 */
final class TexteEnDur
{
    /** @return list<string> les morceaux de texte en dur, dans l'ordre du gabarit */
    public static function morceaux(string $gabarit): array
    {
        $trouves = [];
        // Un bloc « *classe » ({% block ecran_classe %} gris{% endblock %}) porte une classe CSS, pas du texte.
        $s = (string) preg_replace([
            '/\{#.*?#\}/s', '/<script\b.*?<\/script>/si', '/<style\b.*?<\/style>/si', '/<!--.*?-->/s',
            '/\{%-?\s*block\s+\w*classe\s*-?%\}.*?\{%-?\s*endblock\s*-?%\}/s',
        ], ' ', $gabarit);

        // Une phrase dans une expression Twig : {{ x ? 'Envoyer' : 'Annuler' }}, {% set titre = 'Vos offres' %}.
        // Une chaîne sans espace et sans majuscule en tête (classe CSS, identifiant de texte, chemin) n'en est pas une.
        preg_match_all('/\{\{.*?\}\}|\{%.*?%\}/s', $s, $expressions);
        foreach ($expressions[0] as $e) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'|\"([^\"]*)\"/", $e, $chaines, PREG_SET_ORDER);
            foreach ($chaines as $c) {
                $chaine = $c[2] ?? $c[1] ?? '';
                if (self::phrase($chaine)) {
                    $trouves[] = $chaine;
                }
            }
        }
        $s = (string) preg_replace(['/\{\{.*?\}\}/s', '/\{%.*?%\}/s'], ' ', $s);

        preg_match_all('/\s(?:alt|title|placeholder|aria-label)\s*=\s*"([^"]*)"/i', $s, $attributs);
        foreach ($attributs[1] as $valeur) {
            if (preg_match('/\p{L}{2,}/u', $valeur)) {
                $trouves[] = self::nu($valeur);
            }
        }
        // Un data-* que le JavaScript affiche (data-bouton="Créer la facture · …") : seulement s'il a l'air d'une phrase.
        preg_match_all('/\sdata-[\w-]+\s*=\s*"([^"]*)"/i', $s, $donnees);
        foreach ($donnees[1] as $valeur) {
            if (self::phrase(self::nu($valeur))) {
                $trouves[] = self::nu($valeur);
            }
        }

        foreach (explode("\n", (string) preg_replace('/<[^>]*>/s', "\n", $s)) as $ligne) {
            $ligne = self::nu(html_entity_decode($ligne, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/\p{L}{2,}|\bn°/u', $ligne)) {
                $trouves[] = $ligne;
            }
        }
        // CHF s'écrit ainsi dans les quatre langues.
        return array_values(array_filter($trouves, static fn (string $t): bool => $t !== 'CHF'));
    }

    /** Sans blanc autour, insécable comprise (trim() la laisse). */
    private static function nu(string $texte): string
    {
        return (string) preg_replace('/^[\s\x{a0}]+|[\s\x{a0}]+$/u', '', $texte);
    }

    /** Une majuscule suivie d'une minuscule, ou deux mots ; ni un chemin, ni un nom de gabarit, ni un identifiant. */
    private static function phrase(string $chaine): bool
    {
        return preg_match('/^\p{Lu}\p{Ll}|\p{L}{2,}[\s\x{a0}]+\p{L}/u', $chaine) === 1
            && preg_match('/\.twig$|^[\p{Ll}\d_.\/-]+$/u', $chaine) !== 1;
    }
}
