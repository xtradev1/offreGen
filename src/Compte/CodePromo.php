<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Les règles d'un code de promotion (registre D-0223, D-0318, D-0338, D-0340) : un code donne une réduction en pour-cent
 * sur les premiers prélèvements au mois, ou sur la première année ; il vise les nouveaux abonnés, les abonnés en cours,
 * ou tous ; il s'utilise jusqu'à une date, une seule fois par compte.
 *
 * @phpstan-type LigneCode array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null}
 * @phpstan-type Reduction array{code_id: int, montant: int, normal: int, periodes: int}
 */
final class CodePromo
{
    public const NOUVEAUX = 'nouveaux';
    public const ABONNES = 'abonnes';
    public const TOUS = 'tous';

    /** À qui s'adresse un code, avec le libellé de l'administration. */
    public const CIBLES = [self::NOUVEAUX => 'Nouveaux abonnés', self::ABONNES => 'Abonnés en cours', self::TOUS => 'Tous'];

    public const LONGUEUR_MIN = 3;
    public const LONGUEUR_MAX = 20;
    public const DUREE_MAX = 24;

    /** Ce que tape le client ou l'administrateur, ramené à la forme d'un code : majuscules, chiffres et tirets. */
    public static function propre(string $saisie): string
    {
        return mb_substr((string) preg_replace('/[^A-Z0-9-]/', '', strtoupper(trim($saisie))), 0, self::LONGUEUR_MAX);
    }

    /** Le prix réduit, arrondi à 5 centimes en faveur du client : 31.21 font 31.20 (registre D-0338). */
    public static function reduit(int $centimes, int $pourcent): int
    {
        return intdiv($centimes * (100 - $pourcent), 500) * 5;
    }

    /**
     * @param array{fin: string, arrete_le: string|null} $code
     */
    public static function ouvert(array $code, \DateTimeImmutable $maintenant): bool
    {
        return $code['arrete_le'] === null && $code['fin'] >= Abonnement::jour($maintenant)->format('Y-m-d');
    }

    /**
     * La réduction que ce code donne sur ce prix, ou null s'il n'en donne aucune à ce rythme (an_pourcent à 0).
     *
     * @param array{id: int, mois_pourcent: int, duree_mois: int, an_pourcent: int} $code
     * @param int $normal le prix normal du rythme, en centimes
     * @return Reduction|null
     */
    public static function reduction(array $code, string $rythme, int $normal): ?array
    {
        $pourcent = $rythme === 'an' ? $code['an_pourcent'] : $code['mois_pourcent'];
        if ($pourcent <= 0) {
            return null;
        }
        return ['code_id' => $code['id'], 'montant' => self::reduit($normal, $pourcent), 'normal' => $normal, 'periodes' => $rythme === 'an' ? 1 : $code['duree_mois']];
    }

    /**
     * Pourquoi ce code ne s'applique pas, en mots pour le client, ou null s'il s'applique.
     *
     * @param LigneCode|null $code le code tapé, null s'il n'existe pas
     * @param bool $abonne le compte a un abonnement payé qui court
     * @param string|null $rythme le rythme déjà fixé (un abonné en cours) ; null quand le client choisit encore : le code
     *        est accepté, et la carte du rythme sans réduction garde son prix
     * @param bool $dejaUtilise le compte a déjà payé un abonnement avec ce code
     */
    public static function refus(?array $code, ?string $rythme, bool $abonne, bool $dejaUtilise, \DateTimeImmutable $maintenant): ?string
    {
        return match (true) {
            $code === null => "Ce code n'existe pas.",
            !self::ouvert($code, $maintenant) => "Ce code n'est plus valable.",
            $dejaUtilise => 'Vous avez déjà utilisé ce code.',
            $abonne && $code['cible'] === self::NOUVEAUX => 'Ce code vaut pour un nouvel abonnement.',
            !$abonne && $code['cible'] === self::ABONNES => 'Ce code vaut pour les abonnés.',
            $rythme === 'an' && $code['an_pourcent'] === 0 => 'Ce code vaut pour le paiement au mois.',
            $rythme !== 'an' && $code['mois_pourcent'] === 0 => "Ce code vaut pour le paiement à l'année.",
            default => null,
        };
    }

    /**
     * Les erreurs du formulaire de l'administration, par champ : trois messages au plus à l'écran (skill design-dicta,
     * règle 4).
     *
     * @param array{code: string, mois: string, duree: string, an: string, fin: string, cible: string} $saisie
     * @param bool $pris un autre code porte déjà ce nom
     * @return array<string, string>
     */
    public static function erreurs(array $saisie, bool $pris, \DateTimeImmutable $maintenant): array
    {
        $erreurs = [];
        $entier = static fn (string $v, int $min, int $max): bool => preg_match('/^\d{1,3}$/', $v) === 1 && (int) $v >= $min && (int) $v <= $max;
        if ($saisie['code'] === '') {
            $erreurs['code'] = 'Donnez un nom au code.';
        } elseif (mb_strlen($saisie['code']) < self::LONGUEUR_MIN) {
            $erreurs['code'] = 'Trois caractères au moins.';
        } elseif ($pris) {
            $erreurs['code'] = 'Ce code existe déjà.';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie['fin']) !== 1 || $saisie['fin'] < Abonnement::jour($maintenant)->format('Y-m-d')) {
            $erreurs['fin'] = 'Choisissez une date à venir.';
        }
        if (!isset(self::CIBLES[$saisie['cible']])) {
            $erreurs['cible'] = 'Choisissez à qui le code s\'adresse.';
        }
        if (!$entier($saisie['mois'], 0, 100)) {
            $erreurs['mois'] = 'De 0 à 100.';
        }
        if (!$entier($saisie['duree'], 1, self::DUREE_MAX)) {
            $erreurs['duree'] = 'De 1 à ' . self::DUREE_MAX . '.';
        }
        if (!$entier($saisie['an'], 0, 100)) {
            $erreurs['an'] = 'De 0 à 100.';
        }
        if (!isset($erreurs['mois']) && !isset($erreurs['an']) && (int) $saisie['mois'] === 0 && (int) $saisie['an'] === 0) {
            $erreurs['mois'] = 'Une réduction au mois ou à l\'année.';
        }
        return array_slice($erreurs, 0, 3, true);
    }
}
