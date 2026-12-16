<?php

declare(strict_types=1);

namespace OffreGen\Systeme;

/**
 * Ce qui compte pour « une adresse » dans les limites par adresse IP. Un abonné IPv6 reçoit un préfixe /64 entier,
 * soit des milliards d'adresses : compter par adresse exacte ne freine rien (audit du 2026-12-15, H4).
 */
final class BlocIp
{
    /** L'adresse IPv4 telle quelle ; « v6: » et les 64 premiers bits d'une adresse IPv6. */
    public static function de(string $ip): string
    {
        $binaire = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($ip);
        return is_string($binaire) && strlen($binaire) === 16 ? 'v6:' . bin2hex(substr($binaire, 0, 8)) : $ip;
    }
}
