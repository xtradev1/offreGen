<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Offre\SuiviOffre;

/**
 * Le suivi des offres d'un artisan (docs/plans/2026-11-28_relance-offres/PLAN.md, lot 3) : l'envoi, les relances, le
 * rappel reporté, la réponse du client, le classement. Chaque geste écrit les colonnes de l'offre et une ligne
 * d'historique (offre_evenement) qui garde l'état d'avant : « Annuler » et « Pas envoyée » le remettent, tant qu'aucun
 * geste n'a suivi.
 */
final class DepotSuiviOffres
{
    /** Les colonnes que garde chaque ligne d'historique, et que son annulation remet. */
    private const ETAT = ['envoyee_le', 'premier_envoi_le', 'modifiee_le', 'acceptee_le', 'acceptee_apres_relance', 'refusee_le', 'refus_motif',
        'classee_le', 'rouverte_le', 'rappel_reporte_au', 'relances_depuis_envoi', 'derniere_relance_le'];

    public const ENVOI = 'envoi';
    public const RELANCE_MESSAGE = 'relance_message';
    public const RELANCE_TELEPHONE = 'relance_telephone';
    public const APPEL_SANS_REPONSE = 'appel_sans_reponse';
    public const RAPPEL_REPORTE = 'rappel_reporte';
    public const ACCEPTEE = 'acceptee';
    public const REFUSEE = 'refusee';
    public const CLASSEE = 'classee';
    public const CLASSEE_SEULE = 'classee_seule';
    public const ATTENTE = 'attente';
    /** « Réactualiser l'offre », retiré le 2026-12-01 (modifier l'offre la date du jour) : reste lu dans l'historique. */
    public const REACTUALISEE = 'reactualisee';

    public function __construct(private readonly Base $base, private readonly Portee $portee)
    {
    }

    /**
     * L'offre est partie (partage du téléphone abouti) : elle repart en attente, ses relances et son rappel s'effacent.
     * Refusée ou classée, elle se rouvre ; acceptée, elle le reste (SPEC, point 18). L'historique garde la version
     * envoyée et la date d'envoi qu'elle avait avant (chantier 2026-12-05_audit-ux) : « Pas envoyée » la lui rend.
     *
     * @param array{rang: int, avant: string|null}|null $version
     */
    public function noterEnvoi(int $offreId, \DateTimeImmutable $quand, ?array $version = null): bool
    {
        return $this->geste($offreId, self::ENVOI, $quand, $version === null ? null : ['version' => $version],
            'envoyee_le = :q, premier_envoi_le = COALESCE(premier_envoi_le, :q2), relances_depuis_envoi = 0, derniere_relance_le = NULL,
             rappel_reporte_au = NULL, refusee_le = NULL, refus_motif = NULL, classee_le = NULL, rouverte_le = NULL',
            ['q' => Dates::versBase($quand), 'q2' => Dates::versBase($quand)]);
    }

    /** Une relance faite par message ou par téléphone : le rappel suivant part de ce jour. */
    public function noterRelance(int $offreId, string $canal, \DateTimeImmutable $quand): bool
    {
        return $this->geste($offreId, $canal === 'telephone' ? self::RELANCE_TELEPHONE : self::RELANCE_MESSAGE, $quand, null,
            'relances_depuis_envoi = LEAST(relances_depuis_envoi + 1, 255), derniere_relance_le = :q, rappel_reporte_au = NULL',
            ['q' => Dates::versBase($quand)], envoyee: true);
    }

    /** « Pas maintenant » (3 jours) ou « Pas eu au téléphone » (le lendemain) : le rappel attend, aucune relance comptée. */
    public function reporter(int $offreId, int $jours, bool $appelSansReponse, \DateTimeImmutable $quand): bool
    {
        $jour = SuiviOffre::jourDe($quand)->modify('+' . max(1, min(7, $jours)) . ' days')->format('Y-m-d');
        return $this->geste($offreId, $appelSansReponse ? self::APPEL_SANS_REPONSE : self::RAPPEL_REPORTE, $quand, ['au' => $jour],
            'rappel_reporte_au = :j', ['j' => $jour], envoyee: true);
    }

    /**
     * Acceptée : le gain « après une relance » se lit au moment de l'acceptation (W8). L'historique garde la version
     * acceptée (chantier 2026-12-05_audit-ux) : sa référence et son montant.
     *
     * @param array{reference: string, total: int}|null $version
     */
    public function accepter(int $offreId, \DateTimeImmutable $quand, ?array $version = null): bool
    {
        return $this->geste($offreId, self::ACCEPTEE, $quand, $version === null ? null : ['version' => $version],
            'acceptee_le = :q, acceptee_apres_relance = IF(envoyee_le IS NOT NULL AND relances_depuis_envoi > 0, 1, 0), refusee_le = NULL, refus_motif = NULL, classee_le = NULL',
            ['q' => Dates::versBase($quand)]);
    }

    /** @param string|null $motif une clé de SuiviOffre::MOTIFS, ou rien */
    public function refuser(int $offreId, ?string $motif, \DateTimeImmutable $quand): bool
    {
        $motif = $motif !== null && array_key_exists($motif, SuiviOffre::MOTIFS) ? $motif : null;
        return $this->geste($offreId, self::REFUSEE, $quand, $motif === null ? null : ['motif' => $motif],
            'refusee_le = :q, refus_motif = :m, acceptee_le = NULL, acceptee_apres_relance = 0, classee_le = NULL',
            ['q' => Dates::versBase($quand), 'm' => $motif], envoyee: true);
    }

    /** « Classer sans réponse » : l'artisan range l'offre lui-même (X3, « il peut ensuite sans autre la classer »). */
    public function classer(int $offreId, \DateTimeImmutable $quand): bool
    {
        return $this->geste($offreId, self::CLASSEE, $quand, null, 'classee_le = :q', ['q' => Dates::versBase($quand)], envoyee: true);
    }

    /**
     * « Remettre en attente » : la réponse s'efface, le classement repart de ce jour (au plus tôt 14 jours après). Vaut
     * aussi pour une offre facturée sans avoir été notée envoyée : facturer l'a acceptée et verrouillée.
     */
    public function remettreEnAttente(int $offreId, \DateTimeImmutable $quand): bool
    {
        return $this->geste($offreId, self::ATTENTE, $quand, null,
            'acceptee_le = NULL, acceptee_apres_relance = 0, refusee_le = NULL, refus_motif = NULL, classee_le = NULL, rouverte_le = :q',
            ['q' => Dates::versBase($quand)]);
    }

    /** Le classement par le temps (cron) : une seule fois, et seulement sur une offre toujours sans réponse. */
    public function classerSeule(int $offreId, \DateTimeImmutable $quand): bool
    {
        $offre = $this->offre($offreId);
        if ($offre === null || $offre['envoyee_le'] === null || $offre['acceptee_le'] !== null || $offre['refusee_le'] !== null || $offre['classee_le'] !== null) {
            return false;
        }
        return $this->geste($offreId, self::CLASSEE_SEULE, $quand, null, 'classee_le = :q', ['q' => Dates::versBase($quand)]);
    }

    /**
     * Annule le dernier geste de l'offre s'il est de ce genre et que rien ne l'a suivi : l'offre retrouve l'état qu'il
     * avait remplacé (« Pas envoyée », « Annuler »). La date de modification ne revient jamais en arrière : une correction
     * des lignes faite entre-temps la garde.
     */
    public function annuler(int $offreId, string $genre, \DateTimeImmutable $quand): bool
    {
        return $this->base->transaction(function () use ($offreId, $genre, $quand): bool {
            if ($this->offre($offreId, true) === null) {
                return false;
            }
            $dernier = $this->base->un(
                'SELECT id, genre, detail FROM offre_evenement WHERE artisan_id = :a AND offre_id = :o AND annule_le IS NULL ORDER BY id DESC LIMIT 1',
                ['a' => $this->portee->artisanId, 'o' => $offreId],
            );
            if ($dernier === null || $dernier['genre'] !== $genre) {
                return false;
            }
            $detail = json_decode((string) $dernier['detail'], true);
            $avant = is_array($detail) && is_array($detail['avant'] ?? null) ? $detail['avant'] : [];
            $colonnes = array_values(array_filter(self::ETAT, static fn (string $c): bool => array_key_exists($c, $avant) && $c !== 'modifiee_le'));
            if ($colonnes !== []) {
                $parametres = ['id' => $offreId, 'a' => $this->portee->artisanId];
                $affectations = [];
                foreach ($colonnes as $i => $c) {
                    $affectations[] = "$c = :v$i";
                    $parametres["v$i"] = $avant[$c];
                }
                $this->base->ecrire('UPDATE offre SET ' . implode(', ', $affectations) . ' WHERE id = :id AND artisan_id = :a', $parametres);
            }
            $this->base->ecrire('UPDATE offre_evenement SET annule_le = :q WHERE id = :e AND artisan_id = :a',
                ['q' => Dates::versBase($quand), 'e' => (int) $dernier['id'], 'a' => $this->portee->artisanId]);
            return true;
        });
    }

    /**
     * Les offres classées par le temps depuis cette date (le dernier courriel groupé), pour les nommer une fois ; null :
     * toutes. Une offre rouverte depuis n'y est pas.
     *
     * @return list<int>
     */
    public function classeesSeulesDepuis(?string $depuis): array
    {
        return array_map('intval', array_column($this->base->lire(
            'SELECT e.offre_id FROM offre_evenement e JOIN offre o ON o.id = e.offre_id AND o.artisan_id = e.artisan_id
             WHERE e.artisan_id = :a AND e.genre = :g AND e.annule_le IS NULL AND o.classee_le IS NOT NULL'
             . ($depuis === null ? '' : ' AND e.quand > :d'),
            ['a' => $this->portee->artisanId, 'g' => self::CLASSEE_SEULE] + ($depuis === null ? [] : ['d' => $depuis]),
        ), 'offre_id'));
    }

    /**
     * La version que désigne le dernier geste de l'offre, si c'est un envoi : celle dont « Pas envoyée » retire l'envoi.
     *
     * @return array{rang: int, avant: string|null}|null
     */
    public function versionDuDernierEnvoi(int $offreId): ?array
    {
        $dernier = $this->base->un(
            'SELECT genre, detail FROM offre_evenement WHERE artisan_id = :a AND offre_id = :o AND annule_le IS NULL ORDER BY id DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        );
        if ($dernier === null || $dernier['genre'] !== self::ENVOI) {
            return null;
        }
        $detail = json_decode((string) $dernier['detail'], true);
        $version = is_array($detail) && is_array($detail['version'] ?? null) ? $detail['version'] : null;
        return $version === null || !isset($version['rang']) ? null
            : ['rang' => (int) $version['rang'], 'avant' => isset($version['avant']) ? (string) $version['avant'] : null];
    }

    /** Vrai si le dernier geste de l'offre est de ce genre : « Pas envoyée » n'a de sens que juste après l'envoi. */
    public function dernierGesteEst(int $offreId, string $genre): bool
    {
        return $this->base->valeur(
            'SELECT genre FROM offre_evenement WHERE artisan_id = :a AND offre_id = :o AND annule_le IS NULL ORDER BY id DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        ) === $genre;
    }

    /** Vrai si l'offre est à l'artisan et acceptée : ses lignes et ses prix ne s'écrivent plus (SPEC, point 22). */
    public function acceptee(int $offreId): bool
    {
        return $this->base->valeur(
            'SELECT acceptee_le IS NOT NULL FROM offre WHERE id = :o AND artisan_id = :a AND supprimee_le IS NULL',
            ['o' => $offreId, 'a' => $this->portee->artisanId],
        ) == 1;
    }

    /**
     * Les derniers gestes, le plus récent en haut ; les gestes annulés n'y sont pas.
     *
     * @return list<array{quand: string, genre: string, detail: array<string, mixed>}>
     */
    public function historique(int $offreId, int $limite = 5): array
    {
        $lignes = $this->base->lire(
            'SELECT quand, genre, detail FROM offre_evenement WHERE artisan_id = :a AND offre_id = :o AND annule_le IS NULL ORDER BY id DESC LIMIT ' . max(1, $limite),
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        );
        $historique = [];
        foreach ($lignes as $l) {
            $detail = json_decode((string) $l['detail'], true);
            $historique[] = ['quand' => (string) $l['quand'], 'genre' => (string) $l['genre'], 'detail' => is_array($detail) ? $detail : []];
        }
        return $historique;
    }

    /**
     * Un geste : l'état d'avant dans l'historique, puis les colonnes, dans une transaction. Faux si l'offre n'est pas à
     * l'artisan, ou ($envoyee) si elle n'a jamais été envoyée.
     *
     * @param array<string, mixed>|null $plus ce que l'historique garde en plus de l'état d'avant
     * @param array<string, mixed> $parametres
     */
    private function geste(int $offreId, string $genre, \DateTimeImmutable $quand, ?array $plus, string $affectations, array $parametres, bool $envoyee = false): bool
    {
        return $this->base->transaction(function () use ($offreId, $genre, $quand, $plus, $affectations, $parametres, $envoyee): bool {
            $offre = $this->offre($offreId, true);
            if ($offre === null || ($envoyee && $offre['envoyee_le'] === null)) {
                return false;
            }
            $avant = array_intersect_key($offre, array_flip(self::ETAT));
            $this->base->ecrire(
                'INSERT INTO offre_evenement (artisan_id, offre_id, quand, genre, detail) VALUES (:a, :o, :q, :g, :d)',
                ['a' => $this->portee->artisanId, 'o' => $offreId, 'q' => Dates::versBase($quand), 'g' => $genre,
                 'd' => json_encode(($plus ?? []) + ['avant' => $avant], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            );
            $this->base->ecrire("UPDATE offre SET $affectations WHERE id = :id AND artisan_id = :a", $parametres + ['id' => $offreId, 'a' => $this->portee->artisanId]);
            return true;
        });
    }

    /** @return array<string, mixed>|null les colonnes du suivi de l'offre, si elle est à l'artisan et pas supprimée */
    private function offre(int $offreId, bool $verrouiller = false): ?array
    {
        return $this->base->un(
            'SELECT ' . implode(', ', self::ETAT) . ' FROM offre WHERE id = :o AND artisan_id = :a AND supprimee_le IS NULL' . ($verrouiller ? ' FOR UPDATE' : ''),
            ['o' => $offreId, 'a' => $this->portee->artisanId],
        );
    }
}
