<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * L'API REST de Payrexx, pour l'essai en mode test (docs/plans/2026-11-23_paiement-payrexx/ESSAI.md). Rien dans
 * l'application ne l'appelle encore : seule la commande bin/payrexx s'en sert.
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
     * @return array<mixed>
     */
    public function creerPage(int $centimes, string $reference, string $libelle, string $retour, ?array $abonnement = null, array $moyens = [], ?string $courriel = null): array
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
        if ($abonnement !== null) {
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
     * @param array<string, mixed> $champs envoyés en application/x-www-form-urlencoded
     * @return array<mixed> le champ « data » de la réponse
     */
    private function appeler(string $verbe, string $objet, ?int $id = null, array $champs = []): array
    {
        $options = [
            'headers' => ['X-API-KEY' => $this->cle, 'Accept' => 'application/json'],
            'query' => ['instance' => $this->instance],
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
            $reponse = $this->http->request($verbe, $this->url . $objet . '/' . ($id !== null ? $id . '/' : ''), $options);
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
