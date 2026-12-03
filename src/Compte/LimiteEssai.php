<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Une limite de l'essai sans compte est atteinte (EssaisSite). $genre dit laquelle, pour l'écran : « essais » (les
 * offres d'essai du jour), « envois » (les envois d'audio du jour), « courriels » (les offres vers une même adresse).
 */
final class LimiteEssai extends \RuntimeException
{
    public const ESSAIS = 'essais';
    public const ENVOIS = 'envois';
    public const COURRIELS = 'courriels';

    public function __construct(public readonly string $genre, string $message)
    {
        parent::__construct($message);
    }
}
