<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les enregistrements d'un artisan, vus depuis ses pages. Le traitement de fond passe par FileTraitement.
 *
 * @phpstan-type Enregistrement array{id: int, uuid: string, nom_origine: string, type_mime: string, taille: int, fichier: string|null, statut: string, tentatives: int, erreur: string|null, recu_le: string, pret_le: string|null, verrou_jusqu_a: string|null, offre_id: int|null, personne_id: int|null}
 */
final class DepotEnregistrements
{
    private const COLONNES = 'e.id, e.uuid, e.nom_origine, e.type_mime, e.taille, e.fichier, e.statut, e.tentatives, e.erreur, e.recu_le, e.pret_le, e.verrou_jusqu_a, o.id AS offre_id, e.personne_id';

    public function __construct(private readonly Base $base, private readonly Portee $portee)
    {
    }

    /**
     * @param string|null $cleClient la clé que le téléphone donne à sa dictée (sous-chantier 27)
     * @param list<string> $suites les fichiers de la suite d'une dictée continuée, dans l'ordre
     * @param int|null $debitKoS débit mesuré par le téléphone, pour une dictée envoyée par paquets pendant qu'on parle
     */
    public function creer(string $uuid, string $nomOrigine, string $mime, int $taille, string $fichier, \DateTimeImmutable $recuLe, ?string $cleClient = null, array $suites = [],
        ?string $navigateur = null, ?string $origine = null, ?int $dureeMs = null, ?int $debitKoS = null, ?int $personneId = null): int
    {
        // $personneId : le membre d'une entreprise Équipe qui dicte ; null, le titulaire (comptes Équipe, lot 7).
        $this->base->ecrire(
            'INSERT INTO enregistrement (artisan_id, personne_id, uuid, nom_origine, type_mime, taille, fichier, fichiers_suite, statut, recu_le, cle_client, navigateur, origine, duree_ms, debit_ko_s)
             VALUES (:a, (SELECT p.id FROM personne p WHERE p.id = :p AND p.artisan_id = :a2), :u, :n, :m, :t, :f, :fs, :s, :r, :c, :nav, :o, :d, :db)',
            ['a' => $this->portee->artisanId, 'u' => $uuid, 'n' => mb_substr($nomOrigine, 0, 255), 'm' => $mime,
             'p' => $personneId, 'a2' => $this->portee->artisanId, 't' => $taille, 'f' => $fichier, 'fs' => $suites === [] ? null : json_encode($suites, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
             's' => Statut::RECU, 'r' => Dates::versBase($recuLe), 'c' => $cleClient,
             'nav' => $navigateur === null ? null : mb_substr($navigateur, 0, 255), 'o' => $origine, 'd' => $dureeMs, 'db' => $debitKoS],
        );
        return $this->base->dernierId();
    }

    /**
     * Les suites d'une dictée continuée, lues de la colonne JSON. Une valeur abîmée ne donne aucune suite : le chemin
     * de chaque partie est de toute façon revérifié par StockageAudio::chemin avant tout accès au disque.
     *
     * @return list<string>
     */
    public static function suites(?string $json): array
    {
        $liste = $json === null ? null : json_decode($json, true);
        return is_array($liste) && array_is_list($liste) ? array_values(array_filter($liste, 'is_string')) : [];
    }

    /** L'enregistrement déjà reçu sous cette clé, pour ce compte seulement. */
    public function uuidParCle(string $cleClient): ?string
    {
        $uuid = $this->base->valeur(
            'SELECT uuid FROM enregistrement WHERE artisan_id = :a AND cle_client = :c',
            ['a' => $this->portee->artisanId, 'c' => $cleClient],
        );
        return is_string($uuid) ? $uuid : null;
    }

    /** @return Enregistrement|null */
    public function parUuid(string $uuid): ?array
    {
        /** @var Enregistrement|null */
        return $this->base->un(
            'SELECT ' . self::COLONNES . ' FROM enregistrement e LEFT JOIN offre o ON o.enregistrement_id = e.id AND o.artisan_id = e.artisan_id
             WHERE e.uuid = :u AND e.artisan_id = :a',
            ['u' => $uuid, 'a' => $this->portee->artisanId],
        );
    }

    /** @return list<Enregistrement> les enregistrements pas encore prêts et pas retirés, du plus récent au plus ancien */
    public function enCours(): array
    {
        /** @var list<Enregistrement> */
        return $this->base->lire(
            'SELECT ' . self::COLONNES . ' FROM enregistrement e LEFT JOIN offre o ON o.enregistrement_id = e.id AND o.artisan_id = e.artisan_id
             WHERE e.artisan_id = :a AND e.statut <> :pret AND e.retire_le IS NULL ORDER BY e.recu_le DESC, e.id DESC LIMIT 50',
            ['a' => $this->portee->artisanId, 'pret' => Statut::PRET],
        );
    }

    /** Un échec retiré de la liste. Il n'a pas donné d'offre : il ne comptait déjà pas. */
    public function retirer(string $uuid, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'UPDATE enregistrement SET retire_le = :q WHERE uuid = :u AND artisan_id = :a AND statut = :echec',
            ['q' => Dates::versBase($quand), 'u' => $uuid, 'a' => $this->portee->artisanId, 'echec' => Statut::ECHEC],
        );
    }

    /**
     * Relance un échec là où il s'était arrêté : une transcription déjà faite n'est ni refaite ni payée
     * deux fois. Faux s'il n'y a plus de quoi relancer (audio purgé et pas de transcription).
     */
    public function reessayer(string $uuid): bool
    {
        return $this->base->ecrire(
            "UPDATE enregistrement SET statut = IF(transcription IS NOT NULL, :transcrit, :recu), tentatives = 0, erreur = NULL,
                    verrou_jeton = NULL, verrou_jusqu_a = NULL, transcription_ref = IF(transcription IS NOT NULL, transcription_ref, NULL)
             WHERE uuid = :u AND artisan_id = :a AND statut = :echec AND (transcription IS NOT NULL OR fichier IS NOT NULL)",
            ['transcrit' => Statut::TRANSCRIT, 'recu' => Statut::RECU, 'u' => $uuid, 'a' => $this->portee->artisanId, 'echec' => Statut::ECHEC],
        ) > 0;
    }

    /** L'écran d'attente vient d'interroger le serveur : l'artisan suit son offre, le courriel « offre prête » est inutile. */
    public function noterSuivi(string $uuid, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'UPDATE enregistrement SET suivi_le = :q WHERE uuid = :u AND artisan_id = :a',
            ['q' => Dates::versBase($quand), 'u' => $uuid, 'a' => $this->portee->artisanId],
        );
    }

    /**
     * Les imports du compte qui comptent dans son plafond : tous, sauf ceux en échec (Xavier, 2026-11-30 : « Toute offre
     * qui n'est pas allée jusqu'au bout de la démarche, on la rend »). Un échec relancé redevient reçu et compte à nouveau.
     * Bornés par $depuis et $avant quand ils sont donnés : le quota d'un mois d'abonnement (parcours d'achat, SPEC A5)
     * se compte ainsi, sur la fenêtre du mois.
     */
    public function recus(?\DateTimeImmutable $depuis = null, ?\DateTimeImmutable $avant = null): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM enregistrement WHERE artisan_id = :a AND statut <> :echec AND recu_le >= :d AND recu_le < :f',
            ['a' => $this->portee->artisanId, 'echec' => Statut::ECHEC,
             'd' => $depuis === null ? '1000-01-01 00:00:00' : Dates::versBase($depuis),
             'f' => $avant === null ? '9999-12-31 23:59:59' : Dates::versBase($avant)],
        );
    }

    /**
     * Le rang d'une dictée parmi celles qui comptent dans le plafond (recus() : 3 pour la troisième), sa durée et le temps
     * de sa préparation. Null pour un échec ou une dictée d'un autre compte.
     *
     * @return array{rang: int, duree_ms: int|null, recu_le: string, pret_le: string|null}|null
     */
    public function rangDe(int $id): ?array
    {
        $e = $this->base->un(
            'SELECT id, duree_ms, recu_le, pret_le FROM enregistrement WHERE id = :id AND artisan_id = :a AND statut <> :echec',
            ['id' => $id, 'a' => $this->portee->artisanId, 'echec' => Statut::ECHEC],
        );
        if ($e === null) {
            return null;
        }
        $rang = (int) $this->base->valeur(
            'SELECT COUNT(*) FROM enregistrement WHERE artisan_id = :a AND statut <> :echec AND (recu_le < :r1 OR (recu_le = :r2 AND id <= :id))',
            ['a' => $this->portee->artisanId, 'echec' => Statut::ECHEC, 'r1' => $e['recu_le'], 'r2' => $e['recu_le'], 'id' => $id],
        );
        /** @var array{duree_ms: int|null, recu_le: string, pret_le: string|null} $e */
        return ['rang' => $rang, 'duree_ms' => $e['duree_ms'], 'recu_le' => $e['recu_le'], 'pret_le' => $e['pret_le']];
    }

    /** La durée des dictées reçues du compte, en millisecondes. Un échec ne compte pas, comme dans recus(). */
    public function dureeTotaleMs(): int
    {
        return (int) $this->base->valeur(
            'SELECT COALESCE(SUM(duree_ms), 0) FROM enregistrement WHERE artisan_id = :a AND statut <> :echec',
            ['a' => $this->portee->artisanId, 'echec' => Statut::ECHEC],
        );
    }

    /** Imports reçus depuis $depuis : c'est ce qui coûte (transcription, modèle), donc ce que le plafond démo compte. */
    public function recusDepuis(\DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM enregistrement WHERE artisan_id = :a AND recu_le >= :d',
            ['a' => $this->portee->artisanId, 'd' => Dates::versBase($depuis)],
        );
    }

    /** @return list<string> chemins relatifs des fichiers audio encore présents, suites comprises */
    public function fichiers(): array
    {
        $fichiers = [];
        foreach ($this->base->lire(
            'SELECT fichier, fichiers_suite FROM enregistrement WHERE artisan_id = :a AND (fichier IS NOT NULL OR fichiers_suite IS NOT NULL)',
            ['a' => $this->portee->artisanId],
        ) as $e) {
            if (is_string($e['fichier'])) {
                $fichiers[] = $e['fichier'];
            }
            array_push($fichiers, ...self::suites($e['fichiers_suite']));
        }
        return $fichiers;
    }

    /** Efface tous les enregistrements de l'artisan (réinitialisation d'un compte démo). */
    public function toutEffacer(): void
    {
        $this->base->ecrire('DELETE FROM enregistrement WHERE artisan_id = :a', ['a' => $this->portee->artisanId]);
    }
}
