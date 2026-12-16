<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Dates;
use OffreGen\Paiement\AccesPayrexx;

/**
 * Les règles de l'abonnement d'un compte gratuit (docs/plans/2026-12-06_parcours-achat/SPEC.md, section A), sans
 * base : formule et montant, période de date à date, échéance de paiement, état, fenêtre mensuelle du quota.
 *
 * Les jours sont ceux du calendrier de Zurich, à minuit. La fin d'une période compte en entier, comme celle du mois
 * gratuit (MoisGratuit::fin) : commencé le 6 décembre, un mois court jusqu'au 6 janvier inclus. Un jour qui n'existe
 * pas le mois visé (le 31 janvier) devient le dernier jour de ce mois (le 28 février).
 *
 * @phpstan-type Periode array{debut: \DateTimeImmutable, fin: \DateTimeImmutable}
 * @phpstan-type Fenetre array{debut: \DateTimeImmutable, suivante: \DateTimeImmutable}
 */
final class Abonnement
{
    /**
     * Les formules, montants en centimes (SPEC A, prix de lancement ; maquette du parcours, version retm) : au mois, à
     * l'année (le total facturé), le prix plein au mois (« au lieu de »). Solo porte aussi ses offres dictées par mois.
     * Seule source des prix et du quota, écrans et courriels compris (revue du 6 décembre, correction 7).
     * Équipe : 100 offres par mois (registre D-0041). grace_jours : les jours de dictée laissés après un prélèvement
     * refusé par Payrexx, au renouvellement seulement (docs/plans/2026-11-23_paiement-payrexx/SPEC.md B3, D-0045).
     */
    public const FORMULES = [
        // Registre D-0295 (11 décembre 2026). Lancement : Solo 39 par mois, 35 par mois à l'année (420) ; Équipe 79 et 71
        // (852). Plein tarif au mois : 49 et 99. Le plein tarif à l'année (Solo 528) n'a pas encore sa place ici.
        'solo' => ['mois' => 3900, 'an' => 42000, 'plein' => 4900, 'offres' => 25, 'grace_jours' => 0],
        // D-0269 : plus de délai de grâce, Équipe refusée se ferme comme Solo (comptes Équipe, SPEC du 14.12).
        'equipe' => ['mois' => 7900, 'an' => 85200, 'plein' => 9900, 'offres' => 100, 'grace_jours' => 0],
    ];

    /** Les formules qui se prennent dans l'application (Équipe depuis le chantier des comptes Équipe, D-0356). */
    public const EN_LIGNE = ['solo', 'equipe'];
    /** Les personnes que chaque formule réunit, titulaire compris (constante tant que les formules ne sont pas réglables). */
    public const UTILISATEURS = ['solo' => 1, 'equipe' => 3];
    /** Xavier, 2026-12-06 : 5 jours au lieu de 10, la dictée s'ouvrant dès la demande. */
    public const JOURS_POUR_PAYER = 5;

    public const ATTENTE = 'attente';
    public const PAYE = 'paye';
    public const ANNULE = 'annule';

    /** Les mois d'une période, par rythme. */
    public const MOIS = ['mois' => 1, 'an' => 12];

    private const ZONE = 'Europe/Zurich';

    /** @return Periode le premier et le dernier jour de la période, à minuit de Zurich */
    public static function periode(string $rythme, \DateTimeImmutable $debut): array
    {
        $mois = self::MOIS[$rythme] ?? throw new \InvalidArgumentException("Rythme inconnu\u{00A0}: $rythme");
        $jour = self::jour($debut);
        return ['debut' => $jour, 'fin' => self::plusMois($jour, $mois)];
    }

    /**
     * La période qui part de $debut et finit au premier anniversaire de $ancre (le jour du premier paiement) qui le suit :
     * un abonnement pris le 31 janvier repasse le 28 février, puis le 31 mars, le 30 avril (comme Stripe). Sans ancre,
     * le jour de $debut ne glisserait plus jamais en arrière (31 janvier, 28 février, 28 mars...).
     *
     * @return Periode
     */
    public static function periodeAncree(string $rythme, \DateTimeImmutable $ancre, \DateTimeImmutable $debut): array
    {
        $mois = self::MOIS[$rythme] ?? throw new \InvalidArgumentException("Rythme inconnu\u{00A0}: $rythme");
        $jour = self::jour($debut);
        $depart = self::jour($ancre);
        if ($depart > $jour) {
            return self::periode($rythme, $debut);
        }
        // Rang du mois de $jour depuis l'ancre, puis l'anniversaire suivant : au plus deux pas.
        $k = intdiv(((int) $jour->format('Y') - (int) $depart->format('Y')) * 12 + (int) $jour->format('n') - (int) $depart->format('n'), $mois);
        $fin = self::plusMois($depart, $k * $mois);
        while ($fin <= $jour) {
            $fin = self::plusMois($depart, ++$k * $mois);
        }
        return ['debut' => $jour, 'fin' => $fin];
    }

    /** Le dernier jour pour payer : le jour de la demande plus JOURS_POUR_PAYER jours, à minuit de Zurich. */
    public static function echeance(\DateTimeImmutable $demande): \DateTimeImmutable
    {
        return self::jour($demande)->modify('+' . self::JOURS_POUR_PAYER . ' days');
    }

    /** Le montant facturé d'une formule qui se prend dans l'application (EN_LIGNE), pour ce rythme. */
    /** « Solo », « Équipe » : le nom affiché d'une formule. */
    public static function nom(string $formule): string
    {
        return $formule === 'equipe' ? 'Équipe' : 'Solo';
    }

    public static function montant(string $formule, string $rythme): int
    {
        if (!in_array($formule, self::EN_LIGNE, true) || !isset(self::MOIS[$rythme])) {
            throw new \InvalidArgumentException("Formule inconnue\u{00A0}: $formule, $rythme");
        }
        return self::FORMULES[$formule][$rythme];
    }

    /** Le prix par mois, en centimes : au mois, le prix du mois ; à l'année, le total réparti sur douze mois. */
    public static function parMois(string $formule, string $rythme): int
    {
        $f = self::FORMULES[$formule] ?? throw new \InvalidArgumentException("Formule inconnue\u{00A0}: $formule");
        return match ($rythme) {
            'mois' => $f['mois'],
            'an' => intdiv($f['an'], 12),
            default => throw new \InvalidArgumentException("Rythme inconnu\u{00A0}: $rythme"),
        };
    }

    /**
     * Un abonnement « court » tant qu'il n'est ni terminé ni annulé : un autre ne peut pas s'ouvrir à côté. QR-facture :
     * actif ou retard ; Payrexx : aussi attente, sursis, refusé, fermé (on change de carte, on ne repart pas de zéro).
     */
    public static function court(string $etat): bool
    {
        return !in_array($etat, ['termine', 'annule'], true);
    }

    /** Les jours pendant lesquels un abonné au prélèvement refusé garde son prix en payant de nouveau (registre D-0270). */
    public const JOURS_PRIX_GARDE = 30;

    /**
     * Le montant de « Payer » après un prélèvement refusé (registre D-0270) : pendant 30 jours à compter du refus, le prix
     * que l'abonné payait, son prix de lancement lui restant acquis, ou le prix du jour s'il est plus bas ; ensuite, le
     * prix du jour.
     *
     * @param array{formule: string, rythme: string, montant_centimes: int, refuse_le: string|null} $refuse
     */
    public static function montantDeReprise(array $refuse, \DateTimeImmutable $maintenant): int
    {
        $duJour = self::montant($refuse['formule'], $refuse['rythme']);
        $garde = $refuse['refuse_le'] !== null && Dates::depuisBase($refuse['refuse_le']) >= $maintenant->modify('-' . self::JOURS_PRIX_GARDE . ' days');
        return $garde ? min($refuse['montant_centimes'], $duJour) : $duJour;
    }

    /** Les jours de dictée laissés après un prélèvement refusé (SPEC Payrexx B3 ; D-0269) : 0 pour toutes les formules. */
    public static function graceJours(string $formule): int
    {
        return self::FORMULES[$formule]['grace_jours'] ?? throw new \InvalidArgumentException("Formule inconnue\u{00A0}: $formule");
    }

    /** Les offres d'un mois d'abonnement de cette formule. */
    public static function offres(string $formule): int
    {
        return self::FORMULES[$formule]['offres'] ?? throw new \InvalidArgumentException("Formule inconnue\u{00A0}: $formule");
    }

    /**
     * actif : payé, ou en attente avec l'échéance pas dépassée et la dictée avant paiement accordée, la période pas
     * finie ; retard : en attente, échéance dépassée ou dictée avant paiement refusée ; termine : la période est finie
     * (payé ou non) ; annule.
     *
     * La dictée avant paiement (SPEC A3) ne s'accorde qu'une fois par compte (revue du 6 décembre, correction 1) :
     * dictee_avant_paiement vaut 0 quand le compte a un abonnement antérieur resté sans paiement
     * (DepotAbonnements::dicteeAvantPaiement). Sans quoi annuler et redemander rouvrait le délai de paiement et le quota du mois, sans fin.
     *
     * @param array<string, mixed> $abonnement statut, fin et echeance (jours en AAAA-MM-JJ), dictee_avant_paiement ; moyen
     * @return 'actif'|'retard'|'termine'|'annule'|'attente'|'sursis'|'refuse'|'ferme'
     */
    public static function etat(array $abonnement, \DateTimeImmutable $maintenant): string
    {
        // Payé par Payrexx : ses propres règles (docs/plans/2026-11-23_paiement-payrexx, SPEC B), états en plus :
        // attente, sursis, refuse, ferme.
        if (($abonnement['moyen'] ?? 'qr') === 'payrexx') {
            return AccesPayrexx::etat($abonnement, $maintenant);
        }
        $aujourdhui = self::jour($maintenant)->format('Y-m-d');
        return match (true) {
            $abonnement['statut'] === self::ANNULE => 'annule',
            $aujourdhui > $abonnement['fin'] => 'termine',
            $abonnement['statut'] === self::PAYE => 'actif',
            (bool) $abonnement['dictee_avant_paiement'] && $aujourdhui <= $abonnement['echeance'] => 'actif',
            default => 'retard',
        };
    }

    /**
     * Début de la fenêtre mensuelle qui contient $maintenant, et début de la suivante. Les fenêtres partent du jour du
     * début, mois après mois ; la dernière va jusqu'à la fin de la période incluse : au mois, la fenêtre est la période
     * entière, et son dernier jour ne rouvre pas un quota.
     *
     * @param array{rythme: string, debut: string, fin: string} $abonnement
     * @return Fenetre
     */
    public static function fenetreDuMois(array $abonnement, \DateTimeImmutable $maintenant): array
    {
        $zone = new \DateTimeZone(self::ZONE);
        $debut = new \DateTimeImmutable($abonnement['debut'], $zone);
        $mois = self::MOIS[$abonnement['rythme']] ?? throw new \InvalidArgumentException("Rythme inconnu\u{00A0}: {$abonnement['rythme']}");
        $aujourdhui = self::jour($maintenant);
        $k = 0;
        while ($k + 1 < $mois && self::plusMois($debut, $k + 1) <= $aujourdhui) {
            $k++;
        }
        $suivante = $k + 1 < $mois ? self::plusMois($debut, $k + 1) : (new \DateTimeImmutable($abonnement['fin'], $zone))->modify('+1 day');
        return ['debut' => self::plusMois($debut, $k), 'suivante' => $suivante];
    }

    /**
     * « 16 décembre », « 1er janvier » : le jour en clair, au calendrier de Zurich ; avec l'année quand elle n'est pas
     * celle de $maintenant (« 6 décembre 2027 » : revue du 6 décembre, correction 8).
     */
    public static function dateEnClair(string|\DateTimeInterface $jour, \DateTimeInterface $maintenant): string
    {
        $zone = new \DateTimeZone(self::ZONE);
        $date = is_string($jour) ? new \DateTimeImmutable($jour, $zone) : \DateTimeImmutable::createFromInterface($jour)->setTimezone($zone);
        $motif = $date->format('Y') === self::jour($maintenant)->format('Y') ? 'd MMMM' : 'd MMMM y';
        $texte = (string) (new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, self::ZONE, null, $motif))->format($date);
        return str_starts_with($texte, '1 ') ? '1er' . substr($texte, 1) : $texte;
    }

    /** « CHF 39 », « CHF 420 » : un prix d'abonnement ; « CHF 31.20 » quand une réduction laisse des centimes. */
    public static function prix(int $centimes): string
    {
        return "CHF\u{00A0}" . number_format($centimes / 100, $centimes % 100 === 0 ? 0 : 2, '.', '’');
    }

    /** Minuit de Zurich, le jour où tombe cet instant. */
    public static function jour(\DateTimeInterface $instant): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($instant)->setTimezone(new \DateTimeZone(self::ZONE))->setTime(0, 0);
    }

    /** Le même jour $n mois plus tard, ramené au dernier jour du mois s'il n'y existe pas. */
    private static function plusMois(\DateTimeImmutable $jour, int $n): \DateTimeImmutable
    {
        $rang = (int) $jour->format('Y') * 12 + (int) $jour->format('n') - 1 + $n;
        $annee = intdiv($rang, 12);
        $mois = $rang % 12 + 1;
        $dernier = (int) $jour->setDate($annee, $mois, 1)->format('t');
        return $jour->setDate($annee, $mois, min((int) $jour->format('j'), $dernier));
    }
}
