<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

/**
 * Un webhook de Payrexx : sa signature, son contenu, sa ligne au journal de l'essai.
 *
 * Lu le 2026-12-07 dans docs.payrexx.com/developer/guides/webhook : en-tête X-Webhook-Signature, HMAC SHA-256 en
 * hexadécimal minuscule du corps brut ; corps en JSON ou en formulaire, au choix dans le réglage du webhook. La doc ne
 * dit pas quelle clé signe : l'essai essaie celle du webhook puis celle de l'API, et note laquelle a servi.
 *
 * Pendant l'essai, un webhook n'ouvre ni ne ferme aucun accès : il est seulement écrit au journal.
 */
final class WebhookPayrexx
{
    public const ENTETE_SIGNATURE = 'X-Webhook-Signature';
    /** Un webhook de Payrexx tient en quelques kilo-octets ; au-delà, refusé sans être lu. */
    public const TAILLE_MAX = 65536;
    /** Le journal de l'essai cesse de grossir à cette taille (une adresse publique peut recevoir n'importe quoi). */
    public const JOURNAL_MAX = 5_000_000;
    public const FICHIER = 'webhooks.jsonl';

    /**
     * @param array<string, string> $cles nom => clé ; les vides sont ignorées
     * @return string|null le nom de la clé dont la signature correspond, null si aucune
     */
    public static function cleQuiSigne(string $corps, string $signature, array $cles): ?string
    {
        $signature = strtolower(trim($signature));
        if ($signature === '') {
            return null;
        }
        foreach ($cles as $nom => $cle) {
            if ($cle !== '' && hash_equals(hash_hmac('sha256', $corps, $cle), $signature)) {
                return $nom;
            }
        }
        return null;
    }

    /** @return array<mixed> le corps lu en JSON, sinon en formulaire */
    public static function lire(string $corps): array
    {
        $json = json_decode($corps, true);
        if (is_array($json)) {
            return $json;
        }
        parse_str($corps, $formulaire);
        return $formulaire;
    }

    /**
     * L'objet porté (transaction ou subscription), son identifiant, son statut et la référence de l'application.
     *
     * @param array<mixed> $donnees
     * @return array{objet: string, id: int|string|null, statut: string|null, reference: string|null}
     */
    public static function resume(array $donnees): array
    {
        foreach (['transaction', 'subscription'] as $objet) {
            $o = $donnees[$objet] ?? null;
            if (is_array($o)) {
                $reference = $o['referenceId'] ?? (is_array($o['invoice'] ?? null) ? ($o['invoice']['referenceId'] ?? null) : null);
                return [
                    'objet' => $objet,
                    'id' => is_int($o['id'] ?? null) || is_string($o['id'] ?? null) ? $o['id'] : null,
                    'statut' => is_string($o['status'] ?? null) ? $o['status'] : null,
                    'reference' => is_string($reference) ? $reference : null,
                ];
            }
        }
        return ['objet' => 'inconnu', 'id' => null, 'statut' => null, 'reference' => null];
    }

    /**
     * Ajoute une ligne JSON au journal du dossier. false si le journal est plein ou ne s'écrit pas.
     *
     * @param array<string, mixed> $ligne
     */
    public static function noter(string $dossier, array $ligne): bool
    {
        if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            return false;
        }
        $fichier = $dossier . '/' . self::FICHIER;
        clearstatcache(true, $fichier);
        if (is_file($fichier) && (int) filesize($fichier) >= self::JOURNAL_MAX) {
            return false;
        }
        $texte = json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return $texte !== false && file_put_contents($fichier, $texte . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
}
