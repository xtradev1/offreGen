<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * La clé SECOND_FACTEUR_CLE du .env, propre à chaque site (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 2) : elle
 * chiffre la clé TOTP de chaque compte avant la base, et signe les codes de secours et les témoins d'appareil. Une copie
 * de la base seule ne donne donc aucun code.
 *
 * Deux sous-clés tirées de la clé du .env, une par usage : chiffrer et signer ne partagent pas la même clé.
 */
final class Coffre
{
    private readonly string $chiffrement;
    private readonly string $signature;

    public function __construct(string $cleBase64)
    {
        $cle = base64_decode(trim($cleBase64), true);
        if ($cle === false || strlen($cle) !== SODIUM_CRYPTO_KDF_KEYBYTES) {
            throw new \InvalidArgumentException("SECOND_FACTEUR_CLE absente ou fausse dans le .env : 32 octets en base64, générés une fois par php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'.");
        }
        $this->chiffrement = sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 1, 'chiffrer', $cle);
        $this->signature = sodium_crypto_kdf_derive_from_key(32, 2, 'signer__', $cle);
        sodium_memzero($cle);
    }

    /** Nonce et texte chiffré, à ranger tels quels (colonne binaire). */
    public function chiffrer(string $clair): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $nonce . sodium_crypto_secretbox($clair, $nonce, $this->chiffrement);
    }

    public function dechiffrer(string $chiffre): string
    {
        $nonce = substr($chiffre, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $corps = substr($chiffre, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $clair = strlen($nonce) === SODIUM_CRYPTO_SECRETBOX_NONCEBYTES && strlen($corps) > SODIUM_CRYPTO_SECRETBOX_MACBYTES
            ? sodium_crypto_secretbox_open($corps, $nonce, $this->chiffrement)
            : false;
        if ($clair === false) {
            // Le seul cas réel : SECOND_FACTEUR_CLE a changé depuis l'installation. Le compte est à remettre à zéro.
            throw new \RuntimeException('Clé du second facteur illisible : SECOND_FACTEUR_CLE a changé depuis son installation. Remettre le compte à zéro (bin/second-facteur <courriel> reinitialiser).');
        }
        return $clair;
    }

    /** Empreinte d'un code de secours ou d'un témoin d'appareil, en hexadécimal (64 caractères). */
    public function empreinte(string $valeur): string
    {
        return hash_hmac('sha256', $valeur, $this->signature);
    }
}
