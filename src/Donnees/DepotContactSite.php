<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Le contact de la page de vente (chantier 2026-11-27_site-vente, lot 4) : questions écrites et démonstrations
 * réservées par des visiteurs sans compte. Hors portée d'artisan : ces lignes n'appartiennent à aucun compte, et
 * aucune page ne les relit pour un visiteur.
 */
final class DepotContactSite
{
    public const QUESTION = 'question';
    public const DEMO = 'demo';

    public function __construct(private readonly Base $base)
    {
    }

    public function question(string $ip, string $courriel, string $texte, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'INSERT INTO contact_site (genre, ip, courriel, texte, cree_le) VALUES (:g, :i, :c, :t, :q)',
            ['g' => self::QUESTION, 'i' => $ip, 'c' => $courriel, 't' => $texte, 'q' => Dates::versBase($quand)],
        );
    }

    /**
     * Réserve le créneau, en une requête : la clé unique tranche entre deux visiteurs qui touchent en même temps.
     *
     * @return bool faux si le créneau est déjà pris
     */
    public function reserver(string $ip, string $nom, string $telephone, \DateTimeImmutable $creneau, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            'INSERT IGNORE INTO contact_site (genre, ip, nom, telephone, creneau, cree_le) VALUES (:g, :i, :n, :t, :c, :q)',
            ['g' => self::DEMO, 'i' => $ip, 'n' => $nom, 't' => $telephone, 'c' => Dates::versBase($creneau), 'q' => Dates::versBase($quand)],
        ) === 1;
    }

    /** @return list<string> les créneaux réservés dans l'intervalle, au format de la base (UTC) */
    public function reserves(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua): array
    {
        /** @var list<string> */
        return array_column($this->base->lire(
            'SELECT creneau FROM contact_site WHERE creneau >= :d AND creneau < :j ORDER BY creneau',
            ['d' => Dates::versBase($depuis), 'j' => Dates::versBase($jusqua)],
        ), 'creneau');
    }

    /**
     * Les envois d'un genre depuis une date : par cette adresse IP, et en tout.
     *
     * @return array{ip: int, tous: int}
     */
    public function compter(string $genre, string $ip, \DateTimeImmutable $depuis): array
    {
        $l = $this->base->un(
            'SELECT COALESCE(SUM(ip = :i), 0) AS ip, COUNT(*) AS tous FROM contact_site WHERE genre = :g AND cree_le > :d',
            ['i' => $ip, 'g' => $genre, 'd' => Dates::versBase($depuis)],
        ) ?? [];
        return ['ip' => (int) ($l['ip'] ?? 0), 'tous' => (int) ($l['tous'] ?? 0)];
    }
}
