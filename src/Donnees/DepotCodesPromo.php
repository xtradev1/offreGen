<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement as Regles;

/**
 * Les codes de promotion (registre D-0223, D-0318). Ils appartiennent à l'équipe, pas à un artisan : les droits se
 * vérifient à la route (ADMIN pour les créer et les modifier) ; un compte ne lit qu'un code qu'il tape, par son nom.
 *
 * @phpstan-import-type LigneCode from \OffreGen\Compte\CodePromo
 */
final class DepotCodesPromo
{
    private const COLONNES = 'id, code, mois_pourcent, duree_mois, an_pourcent, cible, fin, arrete_le';

    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Tous les codes, avec le nombre d'abonnements payés qui les portent.
     *
     * @return list<array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null, abonnes: int}>
     */
    public function tous(): array
    {
        /** @var list<array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null, abonnes: int}> */
        return $this->base->lire(
            'SELECT c.id, c.code, c.mois_pourcent, c.duree_mois, c.an_pourcent, c.cible, c.fin, c.arrete_le,
                    (SELECT COUNT(DISTINCT a.artisan_id) FROM abonnement a WHERE a.code_promo_id = c.id AND a.paye_le IS NOT NULL) AS abonnes
             FROM code_promo c ORDER BY c.code',
        );
    }

    /** @return LigneCode|null */
    public function parCode(string $code): ?array
    {
        /** @var LigneCode|null */
        return $code === '' ? null : $this->base->un('SELECT ' . self::COLONNES . ' FROM code_promo WHERE code = :c', ['c' => $code]);
    }

    /** @return LigneCode|null */
    public function parId(int $id): ?array
    {
        /** @var LigneCode|null */
        return $this->base->un('SELECT ' . self::COLONNES . ' FROM code_promo WHERE id = :id', ['id' => $id]);
    }

    /** @param array{code: string, mois: int, duree: int, an: int, cible: string, fin: string} $c */
    public function creer(array $c, \DateTimeImmutable $maintenant): int
    {
        $this->base->ecrire(
            'INSERT INTO code_promo (code, mois_pourcent, duree_mois, an_pourcent, cible, fin, cree_le) VALUES (:c, :m, :d, :a, :ci, :f, :q)',
            ['c' => $c['code'], 'm' => $c['mois'], 'd' => $c['duree'], 'a' => $c['an'], 'ci' => $c['cible'], 'f' => $c['fin'], 'q' => Dates::versBase($maintenant)],
        );
        return $this->base->dernierId();
    }

    /**
     * Change un code, sauf son nom. Les abonnements qui le portent gardent les conditions du jour de leur paiement :
     * leur prix et leur durée sont écrits sur leur ligne.
     *
     * @param array{mois: int, duree: int, an: int, cible: string, fin: string} $c
     */
    public function modifier(int $id, array $c): void
    {
        $this->base->ecrire('UPDATE code_promo SET mois_pourcent = :m, duree_mois = :d, an_pourcent = :a, cible = :ci, fin = :f WHERE id = :id',
            ['m' => $c['mois'], 'd' => $c['duree'], 'a' => $c['an'], 'ci' => $c['cible'], 'f' => $c['fin'], 'id' => $id]);
    }

    /** Ferme un code avant sa date. Faux s'il l'était déjà. */
    public function arreter(int $id, \DateTimeImmutable $maintenant): bool
    {
        return $this->base->ecrire('UPDATE code_promo SET arrete_le = :q WHERE id = :id AND arrete_le IS NULL', ['q' => Dates::versBase($maintenant), 'id' => $id]) === 1;
    }

    /** « Annuler » après « Arrêter » : le code reprend jusqu'à sa date. */
    public function rouvrir(int $id): void
    {
        $this->base->ecrire('UPDATE code_promo SET arrete_le = NULL WHERE id = :id', ['id' => $id]);
    }

    /** Ce compte a déjà payé un abonnement avec ce code (une seule utilisation par compte, registre D-0340). */
    public function dejaUtilise(int $codeId, int $artisanId): bool
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM abonnement WHERE code_promo_id = :c AND artisan_id = :a AND (paye_le IS NOT NULL OR statut = :paye)',
            ['c' => $codeId, 'a' => $artisanId, 'paye' => Regles::PAYE],
        ) > 0;
    }
}
