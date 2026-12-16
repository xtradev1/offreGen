<?php

declare(strict_types=1);

namespace OffreGen\Client;

/**
 * Le téléphone d'un client, toujours écrit de la même façon (D-0211, Xavier, 2026-12-10) : un numéro suisse devient
 * « +41 79 555 44 10 », quel que soit ce qui a été tapé (079 555 44 10, 0795554410, 0041…, +41 (0)79…). Un numéro
 * étranger garde son indicatif et ses groupes ; un numéro court (144) reste tel quel.
 */
final class Telephone
{
    public static function formater(string $saisi): string
    {
        $tape = trim((string) preg_replace('/\s+/u', ' ', $saisi));
        if ($tape === '') {
            return '';
        }
        // Le zéro entre parenthèses après l'indicatif (« +41 (0)79 ») ne se compose pas.
        $net = (string) preg_replace('/^(\+|00)(\d{1,3})\s*\(0\)/', '$1$2', $tape);
        $chiffres = (string) preg_replace('/\D/', '', $net);
        $international = str_starts_with($net, '+') || str_starts_with($chiffres, '00');
        if (str_starts_with($chiffres, '00')) {
            $chiffres = substr($chiffres, 2);
        }
        if ($international && str_starts_with($chiffres, '41') && strlen($chiffres) === 11) {
            return self::suisse(substr($chiffres, 2));
        }
        if (!$international && strlen($chiffres) === 10 && $chiffres[0] === '0') {
            return self::suisse(substr($chiffres, 1));
        }
        if ($international) {
            // Étranger : l'indicatif et les groupes tapés, séparés par une espace.
            $groupes = trim((string) preg_replace('/[^0-9]+/', ' ', (string) preg_replace('/^(\+|00)/', '', $net)));
            return '+' . $groupes;
        }
        return $tape;
    }

    /** Pour un lien d'appel (tel:) : le « + » et les chiffres seuls. */
    public static function pourAppeler(string $numero): string
    {
        $f = self::formater($numero);
        return (str_starts_with($f, '+') ? '+' : '') . preg_replace('/\D/', '', $f);
    }

    /** Neuf chiffres suisses, sans le zéro : « 79 555 44 10 ». */
    private static function suisse(string $neuf): string
    {
        return '+41 ' . substr($neuf, 0, 2) . ' ' . substr($neuf, 2, 3) . ' ' . substr($neuf, 5, 2) . ' ' . substr($neuf, 7, 2);
    }
}
