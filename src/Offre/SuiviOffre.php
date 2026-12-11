<?php

declare(strict_types=1);

namespace OffreGen\Offre;

/**
 * Le calendrier d'une offre (docs/plans/2026-11-28_relance-offres/SPEC.md, points 15 à 18) : les jours se comptent à
 * Zurich, les dates de la base sont en UTC.
 *
 * - Prête et pas envoyée : « À envoyer » (jaune) de 2 à 13 jours après sa dernière modification, puis plus rien (R8).
 * - Modifiée depuis l'envoi : « À renvoyer » (jaune).
 * - Envoyée : « À relancer » (rouge) 7 jours après l'envoi, puis 7 jours après la première relance ; deux rappels et pas
 *   plus (X3, Xavier, 2026-11-30 : « il relance 1x, 2x puis c'est bon »). Aucun rappel ne dépend de la validité.
 * - Sans réponse, elle se range seule 14 jours après la fin de sa validité, celle du PDF (V7 B ; « c'est quand le PDF a
 *   été créé ») ; remise en attente après coup, 14 jours après ce jour-là.
 *
 * @phpstan-type Suivi array{cree_le: string, modifiee_le: string|null, envoyee_le: string|null, acceptee_le: string|null, refusee_le: string|null, refus_motif: string|null, classee_le: string|null, rouverte_le: string|null, rappel_reporte_au: string|null, relances_depuis_envoi: int, derniere_relance_le: string|null, titre: string, numero: int}
 */
final class SuiviOffre
{
    public const PRETE_JOURS = 2;
    public const PRETE_FIN_JOURS = 14;
    public const RELANCE_JOURS = 7;
    public const RELANCES_MAX = 2;
    public const CLASSEMENT_JOURS = 14;

    /**
     * Les motifs d'un refus, dans l'ordre proposé (refonte 2026-12, D-0137 : Prix, Délai, Autre artisan, Projet
     * abandonné) ; « reporte », proposé avant, reste lisible sur les offres refusées avec lui.
     */
    public const MOTIFS = ['prix' => 'Trop cher', 'delai' => 'Délai trop long', 'autre_artisan' => 'Autre artisan', 'abandonne' => 'Projet abandonné', 'reporte' => 'Projet reporté'];

    /** Les motifs proposés à l'écran du refus. */
    public const MOTIFS_PROPOSES = ['prix', 'delai', 'autre_artisan', 'abandonne'];

    private const ZURICH = 'Europe/Zurich';

    /**
     * @param Suivi $offre
     * @param bool|null $differe l'offre diffère de son dernier PDF sorti ; null si Dicta n'a gardé aucun PDF d'elle
     */
    public static function etat(array $offre, int $aRelire, int $validiteJours, \DateTimeImmutable $maintenant, ?bool $differe = null): EtatSuivi
    {
        $aujourdhui = self::jourDe($maintenant);
        if ($offre['acceptee_le'] !== null) {
            return new EtatSuivi('acceptee', 'Acceptée', 'Acceptée le ' . self::date($offre['acceptee_le']) . '.');
        }
        if ($offre['refusee_le'] !== null) {
            $motif = self::MOTIFS[$offre['refus_motif'] ?? ''] ?? null;
            return new EtatSuivi('refusee', 'Refusée', 'Refusée le ' . self::date($offre['refusee_le']) . ($motif === null ? '.' : "\u{00A0}: " . mb_strtolower($motif) . '.'));
        }
        if ($offre['envoyee_le'] === null) {
            $depuis = self::jours(self::jourDe(self::utc($offre['modifiee_le'] ?? $offre['cree_le'])), $aujourdhui);
            if ($aRelire > 0) {
                return new EtatSuivi('a_relire', $aRelire . ' à relire', $aRelire . ' ligne' . ($aRelire > 1 ? 's' : '') . ' à relire.', depuis: $depuis);
            }
            if ($depuis >= self::PRETE_JOURS && $depuis < self::PRETE_FIN_JOURS) {
                return new EtatSuivi('a_envoyer', 'À envoyer', "Prête depuis $depuis jours, pas encore envoyée.", EtatSuivi::JAUNE, depuis: $depuis);
            }
            return new EtatSuivi('prete', 'Prête', 'Prête, pas encore envoyée.', depuis: $depuis);
        }
        $classement = self::classement($offre, $validiteJours);
        if ($offre['classee_le'] !== null) {
            return new EtatSuivi('classee', 'Sans réponse', 'Classée sans réponse le ' . self::date($offre['classee_le']) . '.');
        }
        if ($aujourdhui >= $classement) {
            return new EtatSuivi('classee', 'Sans réponse', 'Classée sans réponse le ' . self::jourEnTexte($classement) . '.', classement: $classement->format('Y-m-d'));
        }
        $range = 'Sans réponse, elle sera classée le ' . self::jourEnTexte($classement) . '.';
        // Changée depuis son dernier PDF sorti (chantier 2026-12-05_audit-ux) : le contenu le dit quand Dicta a gardé ce
        // PDF ($differe) ; pour une offre envoyée avant, la date de modification reste la seule mesure.
        if ($differe ?? ($offre['modifiee_le'] !== null && $offre['modifiee_le'] > $offre['envoyee_le'])) {
            return new EtatSuivi('a_renvoyer', 'Modifications à envoyer', 'Votre client a l\'offre du ' . self::date($offre['envoyee_le']) . "\u{00A0}: vos modifications ne lui sont pas encore parvenues.", EtatSuivi::JAUNE, classement: $classement->format('Y-m-d'));
        }
        $relances = $offre['relances_depuis_envoi'];
        $depart = $relances > 0 && $offre['derniere_relance_le'] !== null ? $offre['derniere_relance_le'] : $offre['envoyee_le'];
        $quand = ($relances > 0 ? 'Relancée le ' : 'Envoyée le ') . self::date($depart);
        if ($relances >= self::RELANCES_MAX) {
            return new EtatSuivi('relancee', 'Relancée', 'Relancée deux fois, la dernière le ' . self::date($depart) . ". $range", classement: $classement->format('Y-m-d'));
        }
        $echeance = self::jourDe(self::utc($depart))->modify('+' . self::RELANCE_JOURS . ' days');
        if ($offre['rappel_reporte_au'] !== null) {
            $reporte = new \DateTimeImmutable($offre['rappel_reporte_au'], new \DateTimeZone('UTC'));
            $echeance = max($echeance, $reporte);
        }
        if ($aujourdhui >= $echeance) {
            $attente = self::jours(self::jourDe(self::utc($depart)), $aujourdhui);
            return new EtatSuivi('a_relancer', 'À relancer', "$quand, sans réponse depuis $attente jours.", EtatSuivi::ROUGE,
                $relances === 0 ? 'premiere' : 'deuxieme', $echeance->format('Y-m-d'), $classement->format('Y-m-d'), $attente);
        }
        return new EtatSuivi($relances === 0 ? 'envoyee' : 'relancee', $relances === 0 ? 'Envoyée' : 'Relancée',
            "$quand. Dicta vous la rappelle le " . self::jourEnTexte($echeance) . '.', null, null, $echeance->format('Y-m-d'), $classement->format('Y-m-d'));
    }

    /**
     * Le dernier jour de validité, celui que porte le PDF (OffreControleur::vueDocument) : la date de l'offre plus la
     * validité de ses conditions, comptée à Zurich. Rendu à minuit, en UTC, comme les autres jours de cette classe.
     *
     * @param array{cree_le: string, modifiee_le: string|null} $offre
     */
    public static function finValidite(array $offre, int $validiteJours): \DateTimeImmutable
    {
        return self::jourDe(self::utc($offre['modifiee_le'] ?? $offre['cree_le']))->modify('+' . max(0, $validiteJours) . ' days');
    }

    /**
     * Le jour où l'offre se range seule : 14 jours après la fin de sa validité, ou après le jour où l'artisan l'a remise
     * en attente, s'il est plus tard.
     *
     * @param array{cree_le: string, modifiee_le: string|null, rouverte_le: string|null} $offre
     */
    public static function classement(array $offre, int $validiteJours): \DateTimeImmutable
    {
        $depart = self::finValidite($offre, $validiteJours);
        if ($offre['rouverte_le'] !== null) {
            $depart = max($depart, self::jourDe(self::utc($offre['rouverte_le'])));
        }
        return $depart->modify('+' . self::CLASSEMENT_JOURS . ' days');
    }

    /**
     * Le message de relance prêt (X2, validé par Xavier le 30.11), que l'artisan retouche dans sa messagerie avant de
     * l'envoyer. La date est celle du dernier envoi.
     *
     * @param array{envoyee_le: string|null, titre: string, numero: int} $offre
     */
    public static function message(string $genre, array $offre, string $signataire): string
    {
        $nb = "\u{00A0}";
        $date = self::jourSansAnnee($offre['envoyee_le'] ?? 'now');
        $objet = "mon offre n°{$nb}{$offre['numero']}, «{$nb}{$offre['titre']}{$nb}»";
        $texte = $genre === 'deuxieme'
            ? "Bonjour, je vous recontacte au sujet de $objet, du $date. Où en est votre projet{$nb}? Meilleures salutations, $signataire"
            : "Bonjour, le $date, je vous ai envoyé $objet. Avez-vous pu la regarder{$nb}? Je réponds volontiers à vos questions. Meilleures salutations, $signataire";
        return rtrim($texte, ', ');
    }

    /** Le jour de Zurich d'un instant, à minuit, exprimé en UTC (pour comparer des jours sans heure d'été). */
    public static function jourDe(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return new \DateTimeImmutable($instant->setTimezone(new \DateTimeZone(self::ZURICH))->format('Y-m-d'), new \DateTimeZone('UTC'));
    }

    /** « 05.12.2026 » : un jour rendu par jourDe. */
    public static function jourEnTexte(\DateTimeImmutable $jour): string
    {
        return $jour->format('d.m.Y');
    }

    /** Une date de la base (UTC), lue à Zurich : « 05.12.2026 ». */
    public static function date(string $utc): string
    {
        return self::jourEnTexte(self::jourDe(self::utc($utc)));
    }

    private static function jourSansAnnee(string $utc): string
    {
        $f = new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, self::ZURICH, null, 'd MMMM');
        $texte = (string) $f->format(self::utc($utc));
        return str_starts_with($texte, '1 ') ? '1er' . substr($texte, 1) : $texte;
    }

    private static function utc(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }

    private static function jours(\DateTimeImmutable $de, \DateTimeImmutable $a): int
    {
        return (int) round(($a->getTimestamp() - $de->getTimestamp()) / 86400);
    }
}
