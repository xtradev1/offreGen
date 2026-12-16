<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Ce qu'un compte connecté s'est vu refuser, et les changements de son secret (audit du 2026-12-15, A09). Écrit par
 * le noyau et par l'écran du mot de passe ; jamais modifié. Un inconnu sans session n'y écrit rien : il la remplirait.
 */
final class JournalSecurite
{
    public const ACCES_REFUSE = 'acces_refuse';
    public const JETON_REFUSE = 'jeton_refuse';
    public const MOT_DE_PASSE_CHANGE = 'mot_de_passe_change';
    public const IMPORT_EPUISE = 'import_epuise';

    public function __construct(private readonly Base $base)
    {
    }

    public function noter(int $artisanId, ?int $personneId, string $genre, ?string $detail, string $ip, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'INSERT INTO journal_securite (artisan_id, personne_id, genre, detail, ip, quand) VALUES (:a, :p, :g, :d, :ip, :q)',
            ['a' => $artisanId, 'p' => $personneId, 'g' => $genre, 'd' => $detail === null ? null : mb_substr($detail, 0, 190), 'ip' => mb_substr($ip, 0, 45), 'q' => Dates::versBase($quand)],
        );
    }
}
