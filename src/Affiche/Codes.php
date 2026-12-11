<?php

declare(strict_types=1);

namespace OffreGen\Affiche;

/**
 * Le code d'une affiche (docs/plans/2026-12-11_affiches-qr, D-0251) : cinq signes tirés au sort, sans 0, O, 1 ni I
 * (rien à confondre si on le lit à voix haute). Le code QR porte l'adresse en capitales : un code QR écrit en
 * capitales, chiffres et « :/.- » tient en 25 modules au niveau de correction Q (29 en minuscules, au niveau M).
 */
final class Codes
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public const LONGUEUR = 5;

    public static function tirer(): string
    {
        $code = '';
        for ($i = 0; $i < self::LONGUEUR; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return $code;
    }

    /** Le code tel qu'il est rangé, depuis l'adresse lue (casse ignorée) ; null s'il ne peut pas être un code. */
    public static function normaliser(string $saisi): ?string
    {
        $code = strtoupper(trim($saisi));
        return preg_match('/^[' . self::ALPHABET . ']{' . self::LONGUEUR . '}$/', $code) === 1 ? $code : null;
    }

    /** L'adresse que porte le code QR : « HTTPS://DICTA.CH/A/K7F3Q » pour le site https://dicta.ch. */
    public static function adresse(string $code, string $site): string
    {
        $morceaux = parse_url($site);
        $schema = strtoupper((string) ($morceaux['scheme'] ?? 'https'));
        $hote = strtoupper((string) ($morceaux['host'] ?? ''));
        $port = isset($morceaux['port']) ? ':' . $morceaux['port'] : '';
        return $schema . '://' . $hote . $port . '/A/' . $code;
    }
}
