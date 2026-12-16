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
    /** Les envois non signés cessent d'être notés plus tôt : une rafale ne remplit pas le journal (revue du 8 décembre, 1). */
    public const JOURNAL_REFUS_MAX = 1_000_000;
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

    /**
     * Relevé d'un envoi refusé, en mode test seulement : les envois de Payrexx au format « Normal » (formulaire) sont
     * refusés alors que la même clé accepte le JSON (8 décembre). On cherche sur quelle forme du corps Payrexx calcule
     * sa signature : le corps brut, décodé, réencodé, ou repassé en JSON.
     *
     * @param array<string, string> $cles nom => clé ; les vides sont ignorées
     * @return array<string, list<string>> nom de la clé => formes du corps dont la signature correspond
     */
    public static function formesQuiSignent(string $corps, string $signature, array $cles): array
    {
        $signature = strtolower(trim($signature));
        parse_str($corps, $formulaire);
        $formes = [
            'brut' => $corps,
            'decode' => urldecode($corps),
            'requete_1738' => http_build_query($formulaire),
            'requete_3986' => http_build_query($formulaire, '', '&', \PHP_QUERY_RFC3986),
            'json' => (string) json_encode($formulaire),
            'json_lisible' => (string) json_encode($formulaire, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        ];
        $trouve = [];
        foreach ($cles as $nom => $cle) {
            foreach ($formes as $forme => $texte) {
                if ($cle !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $texte, $cle), $signature)) {
                    $trouve[$nom][] = $forme;
                }
            }
        }
        return $trouve;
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
     * L'identifiant de l'abonnement chez Payrexx : celui de l'objet subscription, ou celui que porte une transaction
     * (subscription.id ou subscriptionId). Forme non vérifiée pour un prélèvement de renouvellement : PLAN, décision
     * fragile 2, essais C1 et C3. null si rien ne le donne.
     *
     * @param array<mixed> $donnees
     */
    public static function abonnementPayrexx(array $donnees): ?int
    {
        $s = $donnees['subscription'] ?? null;
        if (is_array($s)) {
            return self::entier($s['id'] ?? null);
        }
        $t = $donnees['transaction'] ?? null;
        if (!is_array($t)) {
            return null;
        }
        $porte = is_array($t['subscription'] ?? null) ? ($t['subscription']['id'] ?? null) : ($t['subscriptionId'] ?? null);
        return self::entier($porte);
    }

    /**
     * Ce qu'une transaction dit du paiement : montant en centimes, devise, page de paiement (Gateway). Champs lus là où la
     * doc de Payrexx les place (amount, invoice.currency, invoice.paymentRequestId), à confirmer par l'essai C1 ; un champ
     * absent vaut null (revue sécurité du 8 décembre, 2).
     *
     * @param array<mixed> $donnees
     * @return array{montant: int|null, devise: string|null, page: int|null}
     */
    public static function paiement(array $donnees): array
    {
        $t = $donnees['transaction'] ?? null;
        if (!is_array($t)) {
            return ['montant' => null, 'devise' => null, 'page' => null];
        }
        $facture = is_array($t['invoice'] ?? null) ? $t['invoice'] : [];
        $montant = $t['amount'] ?? ($facture['amount'] ?? null);
        $devise = $t['currency'] ?? ($facture['currency'] ?? null);
        return [
            'montant' => is_int($montant) ? $montant : (is_string($montant) && ctype_digit($montant) ? (int) $montant : null),
            'devise' => is_string($devise) ? strtoupper($devise) : null,
            'page' => self::entier($facture['paymentRequestId'] ?? ($t['paymentRequestId'] ?? null)),
        ];
    }

    /**
     * Le moyen de paiement d'une transaction, pour sa facture (registre D-0228) : la marque telle que Payrexx la donne
     * (payment.brand : visa, mastercard, twint…) et, pour une carte, ses quatre derniers chiffres (payment.cardLast4).
     * Champs relevés dans les webhooks du test le 10 décembre ; un champ absent ou d'une autre forme vaut null.
     *
     * @param array<mixed> $donnees
     * @return array{marque: string|null, fin_carte: string|null}
     */
    public static function moyen(array $donnees): array
    {
        $t = $donnees['transaction'] ?? null;
        $p = is_array($t) && is_array($t['payment'] ?? null) ? $t['payment'] : [];
        $marque = is_string($p['brand'] ?? null) && preg_match('/^[a-z0-9 _-]{2,24}$/i', $p['brand']) === 1 ? strtolower($p['brand']) : null;
        $fin = is_string($p['cardLast4'] ?? null) && preg_match('/^\d{4}$/', $p['cardLast4']) === 1 ? $p['cardLast4'] : null;
        return ['marque' => $marque, 'fin_carte' => $marque === 'twint' ? null : $fin];
    }

    /**
     * Le calendrier de l'abonnement chez Payrexx, lu dans l'objet subscription (seul, ou porté par une transaction) :
     * valid_until (AAAA-MM-JJ) et paymentInterval (P1M, P1Y). Relevé dans les webhooks reçus du 8 au 9 décembre : au
     * premier paiement, valid_until est le jour du prélèvement suivant (payé le 9 décembre au mois : 2027-01-09) ; au
     * renouvellement, il porte encore le jour du prélèvement en cours (renouvelé le 9 décembre au jour : 2026-12-09).
     * Une date mal formée vaut null.
     *
     * @param array<mixed> $donnees
     * @return array{jusqu_au: string|null, intervalle: string|null}
     */
    public static function calendrier(array $donnees): array
    {
        $s = $donnees['subscription'] ?? null;
        if (!is_array($s) && is_array($donnees['transaction'] ?? null)) {
            $s = $donnees['transaction']['subscription'] ?? null;
        }
        if (!is_array($s)) {
            return ['jusqu_au' => null, 'intervalle' => null];
        }
        $jour = is_string($s['valid_until'] ?? null) ? $s['valid_until'] : '';
        $lu = \DateTimeImmutable::createFromFormat('!Y-m-d', $jour);
        $intervalle = is_string($s['paymentInterval'] ?? null) && preg_match('/^P\d{1,3}[DWMY]$/', $s['paymentInterval']) === 1 ? $s['paymentInterval'] : null;
        return ['jusqu_au' => $lu !== false && $lu->format('Y-m-d') === $jour ? $jour : null, 'intervalle' => $intervalle];
    }

    /**
     * L'enregistrement dont une transaction est prélevée (transaction.preAuthorizationId, relevé dans les webhooks du 10
     * décembre), ou null.
     *
     * @param array<mixed> $donnees
     */
    public static function preAutorisation(array $donnees): ?int
    {
        $t = $donnees['transaction'] ?? null;
        return is_array($t) ? self::entier($t['preAuthorizationId'] ?? null) : null;
    }

    /** Un identifiant de Payrexx en entier positif, ou null. */
    public static function entier(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        return is_string($v) && ctype_digit($v) && $v !== '0' && strlen($v) < 10 ? (int) $v : null;
    }

    /**
     * Ajoute une ligne JSON au journal du dossier. false si le journal est plein ou ne s'écrit pas.
     *
     * @param array<string, mixed> $ligne
     */
    public static function noter(string $dossier, array $ligne, int $plafond = self::JOURNAL_MAX): bool
    {
        if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            return false;
        }
        $fichier = $dossier . '/' . self::FICHIER;
        clearstatcache(true, $fichier);
        if (is_file($fichier) && (int) filesize($fichier) >= $plafond) {
            return false;
        }
        $texte = json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return $texte !== false && file_put_contents($fichier, $texte . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
}
