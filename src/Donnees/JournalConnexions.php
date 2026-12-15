<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Systeme\BlocIp;

/**
 * Chaque tentative de connexion, réussie ou non. Sert à freiner les essais en série
 * et à répondre à la question « qui s'est connecté, quand, d'où ».
 */
final class JournalConnexions
{
    public function __construct(private readonly Base $base)
    {
    }

    public function noter(?int $artisanId, string $courriel, string $ip, bool $reussi, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'INSERT INTO journal_connexion (artisan_id, courriel_essaye, ip, ip_bloc, reussi, quand) VALUES (:a, :c, :ip, :b, :r, :q)',
            ['a' => $artisanId, 'c' => mb_substr(DepotArtisans::normaliser($courriel), 0, 190), 'ip' => $ip, 'b' => BlocIp::de($ip), 'r' => $reussi ? 1 : 0, 'q' => Dates::versBase($quand)],
        );
    }

    /**
     * Échecs depuis $depuis pour ce courriel ou depuis cette adresse IP. Une adresse IPv6 compte pour son préfixe /64
     * (ip_bloc, audit du 2026-12-15) ; la colonne ip garde l'adresse exacte, pour savoir d'où l'on s'est connecté.
     */
    public function echecsRecents(string $courriel, string $ip, \DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM journal_connexion
             WHERE reussi = 0 AND quand >= :d AND (courriel_essaye = :c OR ip_bloc = :b)',
            ['d' => Dates::versBase($depuis), 'c' => DepotArtisans::normaliser($courriel), 'b' => BlocIp::de($ip)],
        );
    }
}
