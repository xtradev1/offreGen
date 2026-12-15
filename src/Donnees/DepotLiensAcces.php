<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les liens d'accès envoyés par courriel. Hors portée par nature, comme les comptes : celui qui ouvre le lien
 * n'est pas encore connecté. On n'y cherche que par l'empreinte du jeton, jamais par une donnée reçue en clair.
 */
final class DepotLiensAcces
{
    public function __construct(private readonly Base $base)
    {
    }

    /** $personneId : le lien d'un membre ou d'une invitée d'une entreprise Équipe ; null, celui du titulaire. */
    public function creer(int $artisanId, string $empreinte, string $motif, \DateTimeImmutable $quand, \DateTimeImmutable $expire, ?int $personneId = null): void
    {
        $this->base->ecrire(
            'INSERT INTO jeton_acces (artisan_id, personne_id, empreinte, motif, cree_le, expire_le) VALUES (:a, :p, :e, :m, :q, :x)',
            ['a' => $artisanId, 'p' => $personneId, 'e' => $empreinte, 'm' => $motif, 'q' => Dates::versBase($quand), 'x' => Dates::versBase($expire)],
        );
    }

    /** @return array{id: int, artisan_id: int, personne_id: int|null, motif: string}|null le lien ni utilisé ni expiré */
    public function valide(string $empreinte, \DateTimeImmutable $maintenant): ?array
    {
        /** @var array{id: int, artisan_id: int, personne_id: int|null, motif: string}|null */
        return $this->base->un(
            'SELECT id, artisan_id, personne_id, motif FROM jeton_acces WHERE empreinte = :e AND utilise_le IS NULL AND expire_le > :m',
            ['e' => $empreinte, 'm' => Dates::versBase($maintenant)],
        );
    }

    /** $personneId : compter les liens d'un membre ; null, ceux du titulaire. */
    /** L'entreprise d'un lien d'invitation, servi, expiré ou non : la page du lien périmé dit qui invitait. */
    public function entrepriseDUneInvitation(string $empreinte): ?int
    {
        $id = $this->base->valeur("SELECT artisan_id FROM jeton_acces WHERE empreinte = :e AND motif = 'invitation'", ['e' => $empreinte]);
        return $id === null || $id === false ? null : (int) $id;
    }

    public function compterDepuis(int $artisanId, string $motif, \DateTimeImmutable $depuis, ?int $personneId = null): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM jeton_acces WHERE artisan_id = :a AND personne_id <=> :p AND motif = :m AND cree_le > :d',
            ['a' => $artisanId, 'p' => $personneId, 'm' => $motif, 'd' => Dates::versBase($depuis)],
        );
    }

    /** @return int 1 si ce lien était encore libre ; 0 s'il venait d'être pris (deux clics en même temps) */
    public function marquerUtilise(int $id, \DateTimeImmutable $quand): int
    {
        return $this->base->ecrire('UPDATE jeton_acces SET utilise_le = :q WHERE id = :id AND utilise_le IS NULL', ['q' => Dates::versBase($quand), 'id' => $id]);
    }

    /** Ferme les liens encore ouverts d'un compte pour un motif (un lien de retour remplacé par un autre). */
    public function annulerMotif(int $artisanId, string $motif, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'UPDATE jeton_acces SET utilise_le = :q WHERE artisan_id = :a AND motif = :m AND utilise_le IS NULL',
            ['q' => Dates::versBase($quand), 'a' => $artisanId, 'm' => $motif],
        );
    }

    /**
     * Ferme tous les liens encore ouverts d'une personne : le titulaire ($personneId null) ou un membre. Les liens des
     * autres personnes de l'entreprise (une invitation en cours) restent ouverts.
     */
    public function annulerTout(int $artisanId, \DateTimeImmutable $quand, ?int $personneId = null): void
    {
        $this->base->ecrire('UPDATE jeton_acces SET utilise_le = :q WHERE artisan_id = :a AND personne_id <=> :p AND utilise_le IS NULL',
            ['q' => Dates::versBase($quand), 'a' => $artisanId, 'p' => $personneId]);
    }
}
