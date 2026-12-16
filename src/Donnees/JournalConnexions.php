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
     * Échecs depuis $depuis venus du réseau de cette adresse IP, quel que soit le courriel essayé. Une adresse IPv6
     * compte pour son préfixe /64 (ip_bloc, audit du 2026-12-15) ; la colonne ip garde l'adresse exacte.
     */
    public function echecsDuReseau(string $ip, \DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM journal_connexion WHERE reussi = 0 AND quand >= :d AND ip_bloc = :b',
            ['d' => Dates::versBase($depuis), 'b' => BlocIp::de($ip)],
        );
    }

    /** Échecs depuis $depuis sur ce courriel, venus du réseau de cette adresse IP. */
    public function echecsDuCouple(string $courriel, string $ip, \DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM journal_connexion WHERE reussi = 0 AND quand >= :d AND courriel_essaye = :c AND ip_bloc = :b',
            ['d' => Dates::versBase($depuis), 'c' => DepotArtisans::normaliser($courriel), 'b' => BlocIp::de($ip)],
        );
    }

    /** Échecs depuis $depuis sur ce courriel, tous réseaux confondus. */
    public function echecsDuCourriel(string $courriel, \DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM journal_connexion WHERE reussi = 0 AND quand >= :d AND courriel_essaye = :c',
            ['d' => Dates::versBase($depuis), 'c' => DepotArtisans::normaliser($courriel)],
        );
    }
}
