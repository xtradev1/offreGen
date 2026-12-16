<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * L'API REST de Payrexx : pages de paiement, prélèvement d'un moyen enregistré, remboursement.
 *
 * Lu le 2026-12-07 dans developers.payrexx.com/reference/rest-api : clé dans l'en-tête X-API-KEY (méthode recommandée),
 * instance en paramètre de la requête, version 1.19. Les pages d'abonnement sont marquées « Experimental documentation
 * state » : ce que l'essai constate fait foi, pas la doc.
 */
final class Payrexx
{
    public const URL = 'https://api.payrexx.com/v1.19/';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $instance,
        private readonly string $cle,
        private readonly string $url = self::URL,
    ) {
    }

    /** @return array<mixed> Payrexx dit si la clé et l'instance vont ensemble. */
    public function verifierCle(): array
    {
        return $this->appeler('GET', 'SignatureCheck');
    }

    /**
     * Une page de paiement (Gateway). Avec $abonnement, Payrexx crée un abonnement au premier paiement.
     *
     * @param array{intervalle: string, periode: string, preavis: string}|null $abonnement durées ISO 8601 (P1M, P1Y, P1D)
     * @param list<string> $moyens noms des moyens de paiement à montrer (vide : ceux du compte)
     * @param string|null $courriel l'adresse du client, préremplie sur la page et reprise pour les courriels de Payrexx
     * @param bool $enregistrer le moyen de paiement reste enregistré chez Payrexx et Dicta le prélève lui-même ensuite
     *                          (registre D-0399) : preAuthorization ; avec un montant, chargeOnAuthorization le prélève
     *                          aussitôt ; à 0, la carte ou le TWINT est seulement enregistré (changement de moyen)
     * @return array<mixed>
     */
    public function creerPage(int $centimes, string $reference, string $libelle, string $retour, ?array $abonnement = null, array $moyens = [], ?string $courriel = null, bool $enregistrer = false): array
    {
        $champs = [
            'amount' => $centimes,
            'currency' => 'CHF',
            'purpose' => $libelle,
            'referenceId' => $reference,
            // La page et le courriel de confirmation suivent la langue de la page : sans ce champ, le premier courriel
            // reçu à l'essai du 9 décembre était en anglais (transaction « lang: en »).
            'language' => 'fr',
            'successRedirectUrl' => $retour . (str_contains($retour, '?') ? '&' : '?') . 'payrexx=paye',
            'failedRedirectUrl' => $retour . (str_contains($retour, '?') ? '&' : '?') . 'payrexx=echec',
            'cancelRedirectUrl' => $retour . (str_contains($retour, '?') ? '&' : '?') . 'payrexx=abandon',
        ];
        if ($moyens !== []) {
            $champs['pm'] = $moyens;
        }
        // L'adresse du compte part avec la page : payé par TWINT, le client ne la saisit nulle part et Payrexx ne lui
        // envoie aucun courriel (essai du 10 décembre, contact vide dans le webhook).
        if ($courriel !== null && $courriel !== '') {
            $champs['fields'] = ['email' => ['value' => $courriel]];
        }
        if ($enregistrer) {
            $champs['preAuthorization'] = 1;
            if ($centimes > 0) {
                $champs['chargeOnAuthorization'] = 1;
            }
        } elseif ($abonnement !== null) {
            $champs += [
                'subscriptionState' => 1,
                'subscriptionInterval' => $abonnement['intervalle'],
                'subscriptionPeriod' => $abonnement['periode'],
                'subscriptionCancellationInterval' => $abonnement['preavis'],
            ];
        }
        return $this->appeler('POST', 'Gateway', null, $champs);
    }

    /** @return array<mixed> */
    public function page(int $id): array
    {
        return $this->appeler('GET', 'Gateway', $id);
    }

    /**
     * Retire une page de paiement : une tentative remplacée ne peut plus être payée depuis un onglet resté ouvert.
     * Appel documenté (DELETE Gateway), pas encore vu passer à l'essai.
     *
     * @return array<mixed>
     */
    public function supprimerPage(int $id): array
    {
        return $this->appeler('DELETE', 'Gateway', $id);
    }

    /** @return array<mixed> */
    public function abonnement(int $id): array
    {
        return $this->appeler('GET', 'Subscription', $id);
    }

    /** @return array<mixed> */
    public function abonnements(): array
    {
        return $this->appeler('GET', 'Subscription');
    }

    /** @return array<mixed> Le montant vaut, selon la doc, dès le prochain prélèvement. */
    public function modifierMontant(int $id, int $centimes): array
    {
        return $this->appeler('PUT', 'Subscription', $id, ['amount' => $centimes, 'currency' => 'CHF']);
    }

    /** @return array<mixed> */
    public function resilier(int $id): array
    {
        return $this->appeler('DELETE', 'Subscription', $id);
    }

    /**
     * Prélève un moyen de paiement enregistré (registre D-0399) : POST Transaction/{id} sur la transaction
     * d'enregistrement, essayé le 10 décembre (carte et TWINT, deux prélèvements chacun). Payrexx crée une transaction
     * neuve, qui porte $reference ; son webhook suit.
     *
     * @return array<mixed> la transaction créée (id, status…)
     */
    public function prelever(int $jeton, int $centimes, string $reference, string $libelle): array
    {
        return $this->appeler('POST', 'Transaction', $jeton, ['amount' => $centimes, 'currency' => 'CHF', 'purpose' => $libelle, 'referenceId' => $reference]);
    }

    /**
     * Les transactions d'une référence créées dans une fenêtre de temps (GET Transaction/, référence v1.19 lue le 15
     * décembre : filterReference, sans correspondance partielle ; filterDatetimeUtc*, en UTC, bornes exclues ; 100 au
     * plus). Sert à retrouver un prélèvement dont l'appel est resté sans réponse.
     *
     * @return array<mixed>
     */
    public function transactions(string $reference, \DateTimeImmutable $apres, \DateTimeImmutable $avant): array
    {
        $utc = new \DateTimeZone('UTC');
        return $this->appeler('GET', 'Transaction', null, [], '', ['filterReference' => $reference, 'limit' => 100, 'orderByTime' => 'ASC',
            'filterDatetimeUtcGreaterThan' => $apres->setTimezone($utc)->format('Y-m-d H:i:s'),
            'filterDatetimeUtcLessThan' => $avant->setTimezone($utc)->format('Y-m-d H:i:s')]);
    }

    /**
     * Supprime un moyen enregistré (DELETE Transaction/{id}/, « Delete a Reserved Transaction/Tokenization », donné par
     * le support de Payrexx le 16 décembre) : quand le client en a enregistré un nouveau, l'ancien ne sert plus (D-0426).
     *
     * @return array<mixed>
     */
    public function supprimerMoyen(int $jeton): array
    {
        return $this->appeler('DELETE', 'Transaction', $jeton);
    }

    /** @return array<mixed> une transaction (GET Transaction/{id}) */
    public function transaction(int $id): array
    {
        return $this->appeler('GET', 'Transaction', $id);
    }

    /**
     * Rembourse une transaction (POST Transaction/{id}/refund, lu le 15 décembre dans la référence v1.19) : tout, ou
     * $centimes. Un moyen qui ne se rembourse pas répond 403 « not_refundable ».
     *
     * @return array<mixed> la transaction de remboursement (status refunded, partially-refunded ou refund_pending)
     */
    public function rembourser(int $transaction, ?int $centimes = null): array
    {
        return $this->appeler('POST', 'Transaction', $transaction, $centimes === null ? [] : ['amount' => $centimes], 'refund');
    }

    /**
     * @param array<string, mixed> $champs envoyés en application/x-www-form-urlencoded
     * @param array<string, string|int> $requete ajoutés à l'adresse, après l'instance
     * @return array<mixed> le champ « data » de la réponse
     */
    private function appeler(string $verbe, string $objet, ?int $id = null, array $champs = [], string $action = '', array $requete = []): array
    {
        $options = [
            'headers' => ['X-API-KEY' => $this->cle, 'Accept' => 'application/json'],
            'query' => ['instance' => $this->instance] + $requete,
            'timeout' => 15,
            'max_duration' => 30,
        ];
        if ($champs !== []) {
            // Les espaces partent en %20 : Payrexx ne décode pas le « + », et le client lisait « Dicta+Solo,+au+mois » sur
            // sa page de paiement et dans son courriel (essai du 9 décembre). Un tableau laissé au client HTTP part en « + ».
            $options['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $options['body'] = http_build_query($champs, '', '&', \PHP_QUERY_RFC3986);
        }
        try {
            $reponse = $this->http->request($verbe, $this->url . $objet . '/' . ($id !== null ? $id . '/' : '') . ($action !== '' ? $action . '/' : ''), $options);
            $code = $reponse->getStatusCode();
            $texte = $reponse->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new PayrexxRefus('Payrexx injoignable : ' . $e->getMessage(), 0, $e);
        }
        $json = json_decode($texte, true);
        if ($code >= 400 || !is_array($json) || ($json['status'] ?? null) !== 'success') {
            $message = is_array($json) && is_string($json['message'] ?? null) ? $json['message'] : mb_substr($texte, 0, 300);
            throw new PayrexxRefus("Payrexx refuse ({$verbe} {$objet}, HTTP {$code}) : {$message}", $code);
        }
        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }
}
