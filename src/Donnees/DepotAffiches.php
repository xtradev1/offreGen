<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Lots, affiches, lieux et remises du suivi des affiches (docs/plans/2026-12-11_affiches-qr). Ces données appartiennent
 * à l'équipe, pas à un artisan : les droits se vérifient à la route (ADMIN pour les lots, EQUIPE pour la remise).
 */
final class DepotAffiches
{
    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Les codes de la liste qui existent déjà.
     *
     * @param list<string> $codes
     * @return list<string>
     */
    public function codesPris(array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $marques = implode(', ', array_map(static fn (int $i): string => ':c' . $i, array_keys($codes)));
        $parametres = [];
        foreach ($codes as $i => $code) {
            $parametres['c' . $i] = $code;
        }
        return array_map(static fn (array $l): string => (string) $l['code'], $this->base->lire("SELECT code FROM affiche WHERE code IN ($marques)", $parametres));
    }

    /**
     * Un lot et ses affiches, ensemble ou pas du tout.
     *
     * @param list<string> $codes
     */
    public function creerLot(string $format, array $codes, int $acteurId, \DateTimeImmutable $quand): int
    {
        return (int) $this->base->transaction(function () use ($format, $codes, $acteurId, $quand): int {
            $this->base->ecrire('INSERT INTO affiche_lot (format, nombre, cree_par, cree_le) VALUES (:f, :n, :a, :q)',
                ['f' => $format, 'n' => count($codes), 'a' => $acteurId, 'q' => Dates::versBase($quand)]);
            $lot = $this->base->dernierId();
            foreach ($codes as $code) {
                $this->base->ecrire('INSERT INTO affiche (code, lot_id, cree_le) VALUES (:c, :l, :q)', ['c' => $code, 'l' => $lot, 'q' => Dates::versBase($quand)]);
            }
            return $lot;
        });
    }

    /** @return array{id: int, format: string, nombre: int, cree_le: string}|null */
    public function lot(int $id): ?array
    {
        $l = $this->base->un('SELECT id, format, nombre, cree_le FROM affiche_lot WHERE id = :id', ['id' => $id]);
        return $l === null ? null : ['id' => (int) $l['id'], 'format' => (string) $l['format'], 'nombre' => (int) $l['nombre'], 'cree_le' => (string) $l['cree_le']];
    }

    /** @return list<array{id: int, format: string, nombre: int, cree_le: string}> les plus récents d'abord */
    public function lots(): array
    {
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'format' => (string) $l['format'], 'nombre' => (int) $l['nombre'], 'cree_le' => (string) $l['cree_le']],
            $this->base->lire('SELECT id, format, nombre, cree_le FROM affiche_lot ORDER BY id DESC'));
    }

    /** @return list<string> dans l'ordre de leur création, qui est celui des pages du PDF */
    public function codesDuLot(int $lotId): array
    {
        return array_map(static fn (array $l): string => (string) $l['code'], $this->base->lire('SELECT code FROM affiche WHERE lot_id = :l ORDER BY id', ['l' => $lotId]));
    }

    /** @return array{id: int, code: string}|null */
    public function affiche(string $code): ?array
    {
        $a = $this->base->un('SELECT id, code FROM affiche WHERE code = :c', ['c' => $code]);
        return $a === null ? null : ['id' => (int) $a['id'], 'code' => (string) $a['code']];
    }

    /**
     * Où l'affiche est posée : sa dernière remise non annulée.
     *
     * @return array{remise: int, lieu: int, nom: string, localite: string, remise_le: string}|null
     */
    public function lieuActuel(int $afficheId): ?array
    {
        $r = $this->base->un(
            'SELECT r.id, r.lieu_id, l.nom, l.localite, r.remise_le FROM affiche_remise r JOIN affiche_lieu l ON l.id = r.lieu_id
             WHERE r.affiche_id = :a AND r.annulee_le IS NULL ORDER BY r.id DESC LIMIT 1',
            ['a' => $afficheId]
        );
        return $r === null ? null : ['remise' => (int) $r['id'], 'lieu' => (int) $r['lieu_id'], 'nom' => (string) $r['nom'], 'localite' => (string) $r['localite'], 'remise_le' => (string) $r['remise_le']];
    }

    /** @return list<array{id: int, nom: string, localite: string}> par nom */
    public function lieux(): array
    {
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'localite' => (string) $l['localite']],
            $this->base->lire('SELECT id, nom, localite FROM affiche_lieu ORDER BY nom, localite, id'));
    }

    /** @return array{id: int, nom: string, localite: string}|null */
    public function lieu(int $id): ?array
    {
        $l = $this->base->un('SELECT id, nom, localite FROM affiche_lieu WHERE id = :id', ['id' => $id]);
        return $l === null ? null : ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'localite' => (string) $l['localite']];
    }

    public function creerLieu(string $nom, string $localite, int $acteurId, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO affiche_lieu (nom, localite, cree_par, cree_le) VALUES (:n, :l, :a, :q)',
            ['n' => $nom, 'l' => $localite, 'a' => $acteurId, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    public function creerRemise(int $afficheId, int $lieuId, int $acteurId, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO affiche_remise (affiche_id, lieu_id, remise_par, remise_le) VALUES (:af, :l, :a, :q)',
            ['af' => $afficheId, 'l' => $lieuId, 'a' => $acteurId, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /** L'annulation ne vise que la dernière remise encore valable de l'affiche, faite après $depuis. */
    public function annulerRemise(int $afficheId, int $remiseId, \DateTimeImmutable $depuis, \DateTimeImmutable $quand): bool
    {
        $derniere = $this->lieuActuel($afficheId);
        if ($derniere === null || $derniere['remise'] !== $remiseId) {
            return false;
        }
        return $this->base->ecrire('UPDATE affiche_remise SET annulee_le = :q WHERE id = :id AND annulee_le IS NULL AND remise_le >= :d',
            ['q' => Dates::versBase($quand), 'id' => $remiseId, 'd' => Dates::versBase($depuis)]) === 1;
    }
}
