<?php

declare(strict_types=1);

namespace OffreGen\Client;

use OffreGen\Adresse\Adresse;
use OffreGen\Adresse\SaisieAdresse;
use OffreGen\Offre\Saisie;
use OffreGen\Offre\SaisieRefusee;

/** La fiche d'un client telle que l'artisan la tape : seul le nom est obligatoire ; l'adresse est en champs séparés. */
final class SaisieClient
{
    /**
     * @param array<string, string> $champs nom, adresse_rue, adresse_numero, adresse_npa, adresse_localite, adresse_pays, telephone, courriel
     * @return array{nom: string, civilite: string|null, adresse: Adresse, telephone: string|null, courriel: string|null}
     * @throws SaisieRefusee
     */
    public static function lire(array $champs): array
    {
        $c = static fn (string $cle): string => $champs[$cle] ?? '';
        $erreurs = [];
        $nom = Saisie::texte($c('nom'), 190);
        if ($nom === null) {
            $erreurs['nom'] = 'Un nom est nécessaire pour le client.';
        }
        [$adresse, $erreursAdresse] = SaisieAdresse::lire($champs, 'adresse_');
        $erreurs += $erreursAdresse;
        $telephone = trim((string) preg_replace('/\s+/u', ' ', $c('telephone')));
        if ($telephone !== '' && preg_match('/^\+?[0-9 ().\/-]{6,40}$/', $telephone) !== 1) {
            $erreurs['telephone'] = 'Un numéro de téléphone, par exemple 079 555 00 00.';
        }
        // Un seul format, quel que soit ce qui a été tapé (D-0211) : « +41 79 555 00 00 ».
        $telephone = Telephone::formater($telephone);
        $courriel = trim($c('courriel'));
        if ($courriel !== '' && (mb_strlen($courriel) > 190 || filter_var($courriel, FILTER_VALIDATE_EMAIL) === false)) {
            $erreurs['courriel'] = 'Une adresse de courriel, par exemple nom@exemple.ch.';
        }
        if ($nom === null || $adresse === null || $erreurs !== []) {
            throw new SaisieRefusee($erreurs);
        }
        return ['nom' => $nom, 'civilite' => self::civilite($c('civilite')), 'adresse' => $adresse,
                'telephone' => $telephone === '' ? null : $telephone, 'courriel' => $courriel === '' ? null : $courriel];
    }

    /** « madame », « monsieur », sinon null : « Autre », une famille, une entreprise (D-0390). */
    public static function civilite(string $saisie): ?string
    {
        return in_array($saisie, ['madame', 'monsieur'], true) ? $saisie : null;
    }

    /**
     * La civilité que le nom laisse deviner, pour cocher la puce d'avance (D-0390 : « Madame Rochat » dicté, ou tapé) ;
     * null sinon. « Monsieur et Madame » est un couple : rien.
     */
    public static function deviner(string $nom): ?string
    {
        $n = trim($nom);
        if (preg_match('/\b(et|&)\b/iu', $n) === 1) {
            return null;
        }
        return match (true) {
            preg_match('/^(Madame|Mme)(\s|$)/iu', $n) === 1 => 'madame',
            preg_match('/^(Monsieur|M\.)(\s|$)/iu', $n) === 1 => 'monsieur',
            default => null,
        };
    }
}
