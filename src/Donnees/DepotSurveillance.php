<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Ce que la surveillance de sécurité lit dans les journaux, tous comptes confondus (registres D-0420 et D-0421).
 * Lecture seule. Chaque méthode regarde une fenêtre [$depuis, $jusqua[ : la tâche tourne chaque heure, sur l'heure
 * écoulée, et chaque événement se compte donc une seule fois.
 */
final class DepotSurveillance
{
    public function __construct(private readonly Base $base)
    {
    }

    /** @return list<array{courriel: string, echecs: int, reseaux: int}> les courriels visés par au moins $seuil échecs */
    public function courrielsVises(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua, int $seuil): array
    {
        /** @var list<array{courriel: string, echecs: int, reseaux: int}> */
        return $this->base->lire(
            'SELECT courriel_essaye AS courriel, COUNT(*) AS echecs, COUNT(DISTINCT COALESCE(ip_bloc, ip)) AS reseaux FROM journal_connexion
             WHERE reussi = 0 AND quand >= :d AND quand < :f GROUP BY courriel_essaye HAVING COUNT(*) >= :s ORDER BY echecs DESC LIMIT 20',
            self::fenetre($depuis, $jusqua) + ['s' => $seuil],
        );
    }

    /** @return list<array{reseau: string, echecs: int, courriels: int}> les réseaux d'où viennent au moins $seuil échecs */
    public function reseauxBruyants(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua, int $seuil): array
    {
        /** @var list<array{reseau: string, echecs: int, courriels: int}> */
        return $this->base->lire(
            'SELECT COALESCE(ip_bloc, ip) AS reseau, COUNT(*) AS echecs, COUNT(DISTINCT courriel_essaye) AS courriels FROM journal_connexion
             WHERE reussi = 0 AND quand >= :d AND quand < :f GROUP BY COALESCE(ip_bloc, ip) HAVING COUNT(*) >= :s ORDER BY echecs DESC LIMIT 20',
            self::fenetre($depuis, $jusqua) + ['s' => $seuil],
        );
    }

    /** @return array{echecs: int, courriels: int, reseaux: int} les échecs de connexion de tout le site */
    public function echecsDuSite(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua): array
    {
        $l = $this->base->un(
            'SELECT COUNT(*) AS echecs, COUNT(DISTINCT courriel_essaye) AS courriels, COUNT(DISTINCT COALESCE(ip_bloc, ip)) AS reseaux
             FROM journal_connexion WHERE reussi = 0 AND quand >= :d AND quand < :f',
            self::fenetre($depuis, $jusqua),
        ) ?? [];
        return ['echecs' => (int) ($l['echecs'] ?? 0), 'courriels' => (int) ($l['courriels'] ?? 0), 'reseaux' => (int) ($l['reseaux'] ?? 0)];
    }

    /**
     * Les comptes connectés à qui le journal de sécurité a noté au moins $seuil lignes de ce genre.
     *
     * @return list<array{artisan_id: int, courriel: string|null, nombre: int, details: string|null}>
     */
    public function comptesAuJournal(string $genre, \DateTimeImmutable $depuis, \DateTimeImmutable $jusqua, int $seuil): array
    {
        /** @var list<array{artisan_id: int, courriel: string|null, nombre: int, details: string|null}> */
        return $this->base->lire(
            "SELECT s.artisan_id, a.courriel, COUNT(*) AS nombre, GROUP_CONCAT(DISTINCT s.detail ORDER BY s.detail SEPARATOR ', ') AS details
             FROM journal_securite s LEFT JOIN artisan a ON a.id = s.artisan_id
             WHERE s.genre = :g AND s.quand >= :d AND s.quand < :f GROUP BY s.artisan_id, a.courriel HAVING COUNT(*) >= :s ORDER BY nombre DESC LIMIT 20",
            self::fenetre($depuis, $jusqua) + ['g' => $genre, 's' => $seuil],
        );
    }

    /** Les offres d'essai de la page de vente dont le métier a été choisi dans la fenêtre : ce que compte le plafond du jour. */
    public function essaisDuSite(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua): int
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM essai_site WHERE metier_le >= :d AND metier_le < :f', self::fenetre($depuis, $jusqua));
    }

    /** @return array{d: string, f: string} */
    private static function fenetre(\DateTimeImmutable $depuis, \DateTimeImmutable $jusqua): array
    {
        return ['d' => Dates::versBase($depuis), 'f' => Dates::versBase($jusqua)];
    }
}
