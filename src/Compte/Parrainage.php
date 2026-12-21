<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Les règles du parrainage, sans base (docs/plans/2026-12-19_parrainage/SPEC.md ; registre D-0506, D-0526 à D-0529,
 * D-0536 à D-0539). Chaque compte a un code. Celui qui s'abonne pour la première fois avec le code d'un autre paie son
 * premier mois à moitié prix ; à l'année, un mois lui est offert. Le parrain reçoit le même avantage sur son propre
 * abonnement quand son filleul a payé son deuxième mois : un mois par prélèvement mensuel, six au plus par prélèvement
 * annuel (la moitié de l'année), le reste attend.
 *
 * @phpstan-type Reduction array{code_id: null, montant: int, normal: int, periodes: int}
 */
final class Parrainage
{
    public const LONGUEUR = 6;
    /** Sans les caractères qui se confondent à l'oral ou à l'écrit : O et 0, I, 1 et L. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    /** Les nombres de filleuls confirmés qui écrivent une ligne dans le récapitulatif de Xavier (D-0529, D-0539). */
    public const PALIERS = [10, 25, 50, 100];
    /** Les mois offerts qu'un prélèvement annuel peut porter : la moitié de l'année. */
    public const MOIS_PAR_AN = 6;
    /** Un code inconnu, arrêté, ou le sien : un seul message (D-0537). */
    /**
     * Le « deuxième mois » du filleul (D-0526) : un paiement venu au moins tant de jours après le premier. Le paiement
     * d'un passage à Équipe, quelques jours après, n'en est pas un (revue du 21 décembre 2026). Dicta prélève un
     * renouvellement 30 jours au plus tôt après le premier paiement.
     */
    public const SECOND_PAIEMENT_JOURS = 27;
    public const NON_VALABLE = 'Code non valable.';
    /** Ce que le parrain lit à la place du nom d'un filleul dont le compte a été effacé (revue du 21 décembre 2026). */
    public const COMPTE_SUPPRIME = 'Compte supprimé';

    public const PARRAIN = 'parrain';
    public const COMMERCIAL = 'commercial';

    /**
     * Le frein de la saisie (SPEC P13) : au-delà de tant de codes non valables par heure, pour un compte ou depuis une
     * adresse IP, la saisie se ferme. Deviner un code révélerait le nom d'une entreprise cliente.
     */
    public const ESSAIS_PAR_COMPTE = 10;
    public const ESSAIS_PAR_ADRESSE = 30;
    public const ESSAIS_FENETRE = '1 hour';
    /** Texte de Claude, jamais montré à Xavier. */
    public const TROP_D_ESSAIS = "Trop d'essais. Réessayez dans une heure.";

    /** La phrase de la rubrique « Parrainage » (D-0537, proposition du 21 décembre 2026, à valider : Q9 de la maquette). */
    public const PHRASE_MOIS = "Vous payez chacun un mois à moitié prix\u{00A0}: votre filleul le premier, vous le prochain, dès son deuxième mois. Réservé aux nouveaux abonnés.";
    /** La même pour un parrain abonné à l'année : un mois offert (D-0527). */
    public const PHRASE_AN = 'Votre filleul paie un mois à moitié prix. Vous recevez un mois offert sur votre prochaine année, dès son deuxième mois. Réservé aux nouveaux abonnés.';
    /** Pour un commercial : il reçoit sa prime, pas de mois (D-0528). Texte de Claude, jamais montré à Xavier. */
    public const PHRASE_COMMERCIAL = "Celui qui s'abonne avec votre code paie son premier mois à moitié prix.";

    public static function forme(string $code): bool
    {
        return preg_match('/^[' . self::ALPHABET . ']{' . self::LONGUEUR . '}$/', $code) === 1;
    }

    public static function tirer(): string
    {
        $code = '';
        for ($i = 0; $i < self::LONGUEUR; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return $code;
    }

    /**
     * Le rabais d'un parrainage sur ce prix. Au mois : la moitié. À l'année : un douzième, un mois offert (D-0527). Le
     * prix réduit est arrondi à 5 centimes en faveur du client (D-0338).
     */
    public static function avantage(int $normal, string $rythme): int
    {
        $reduit = $rythme === 'an' ? intdiv($normal * 11, 60) * 5 : CodePromo::reduit($normal, 50);
        return $normal - $reduit;
    }

    /**
     * La réduction du filleul sur son premier prélèvement, dans la forme que porte un abonnement
     * (Donnees\DepotAbonnements::ouvrirPayrexx) : un prélèvement réduit, puis le prix normal.
     *
     * @return Reduction
     */
    public static function reductionFilleul(int $normal, string $rythme): array
    {
        return ['code_id' => null, 'montant' => $normal - self::avantage($normal, $rythme), 'normal' => $normal, 'periodes' => 1];
    }

    /**
     * Ce que le prochain prélèvement du parrain porte, pour $enAttente mois acquis : un seul au mois, MOIS_PAR_AN au
     * plus à l'année, soit la moitié du prix (à l'arrondi de 5 centimes près, en faveur du client).
     *
     * @return array{montant: int, normal: int, mois: int}
     */
    public static function reductionParrain(int $normal, string $rythme, int $enAttente): array
    {
        $mois = max(0, min($enAttente, $rythme === 'an' ? self::MOIS_PAR_AN : 1));
        return ['montant' => $normal - $mois * self::avantage($normal, $rythme), 'normal' => $normal, 'mois' => $mois];
    }

    /**
     * La ligne de rabais de la facture d'un prélèvement (textes validés sur maquette, D-0536). $role : « filleul » pour le
     * premier paiement de celui qui a saisi un code, « parrain » pour le prélèvement qui porte ses mois acquis.
     */
    public static function ligneDeFacture(string $role, string $rythme, ?string $code, int $mois): string
    {
        if ($role === 'filleul') {
            return 'Parrainage, ' . ($code === null || $code === '' ? '' : 'code ' . $code . ', ') . ($rythme === 'an' ? 'un mois offert' : 'premier mois à moitié prix');
        }
        if ($rythme !== 'an') {
            return 'Parrainage, un mois à moitié prix';
        }
        return 'Parrainage, ' . ($mois > 1 ? $mois . ' mois offerts' : 'un mois offert');
    }

    /**
     * Les mois acquis et pas encore pris, en une phrase (textes validés pour un mois, D-0536). $situation : « gratuit »
     * pour un parrain sans abonnement, sinon son rythme. Null sans mois à venir.
     */
    public static function resume(int $mois, string $situation): ?string
    {
        if ($mois < 1) {
            return null;
        }
        return match ($situation) {
            'gratuit' => $mois . ' mois à moitié prix ' . ($mois > 1 ? 'vous attendent.' : 'vous attend.'),
            // Le prochain prélèvement annuel porte MOIS_PAR_AN mois au plus : la phrase n'en promet pas davantage.
            'an' => min($mois, self::MOIS_PAR_AN) . ' mois ' . ($mois > 1 ? 'offerts' : 'offert') . ' sur votre prochaine année.',
            default => $mois . ' mois à moitié prix à venir.',
        };
    }

    /** Le palier le plus haut franchi en passant de $avant à $apres filleuls confirmés, ou null. */
    public static function palierFranchi(int $avant, int $apres): ?int
    {
        $franchi = null;
        foreach (self::PALIERS as $palier) {
            if ($avant < $palier && $palier <= $apres) {
                $franchi = $palier;
            }
        }
        return $franchi;
    }
}
