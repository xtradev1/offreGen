<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use OffreGen\Paiement\WebhookPayrexx;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les webhooks de Payrexx, pendant l'essai en mode test (docs/plans/2026-11-23_paiement-payrexx/ESSAI.md).
 *
 * Fermé par défaut : sans PAYREXX_CLE ni PAYREXX_WEBHOOK_CLE dans le .env, la route répond 404 (la production n'en a
 * pas). Ouvert, seul un corps signé par l'une de ces clés est écrit au journal ; il ne change rien dans l'application.
 */
final class PayrexxControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /** @return array<string, string> les clés qui peuvent signer, par nom */
    private function cles(): array
    {
        return array_filter(['webhook' => $this->c->parametre('PAYREXX_WEBHOOK_CLE'), 'api' => $this->c->parametre('PAYREXX_CLE')], static fn (string $c): bool => $c !== '');
    }

    public static function dossier(Conteneur $c): string
    {
        return $c->parametre('PAYREXX_DOSSIER', $c->racine() . '/var/payrexx');
    }

    public function webhook(Request $requete): Response
    {
        $cles = $this->cles();
        if ($cles === []) {
            return new Response('Page introuvable', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $corps = $requete->getContent();
        if (strlen($corps) > WebhookPayrexx::TAILLE_MAX) {
            return new Response('Trop gros', 413, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $signature = (string) $requete->headers->get(WebhookPayrexx::ENTETE_SIGNATURE, '');
        $cle = WebhookPayrexx::cleQuiSigne($corps, $signature, $cles);
        $recu = $this->c->horloge()->now()->format(\DATE_ATOM);
        $dossier = self::dossier($this->c);
        if ($cle === null) {
            // Sans le corps : une adresse publique reçoit n'importe quoi. La trace dit seulement qu'un envoi a échoué.
            WebhookPayrexx::noter($dossier, [
                'recu_le' => $recu,
                'signature' => $signature === '' ? 'absente' : 'fausse',
                'longueur' => strlen($corps),
                'type' => (string) $requete->headers->get('Content-Type', ''),
            ]);
            return new Response('Signature refusée', 401, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $donnees = WebhookPayrexx::lire($corps);
        $ecrit = WebhookPayrexx::noter($dossier, [
            'recu_le' => $recu,
            'signature' => 'cle ' . $cle,
            'type' => (string) $requete->headers->get('Content-Type', ''),
            ...WebhookPayrexx::resume($donnees),
            'corps' => $donnees,
        ]);
        if (!$ecrit) {
            // Payrexx renvoie un webhook qui n'a pas reçu 200 : rien ne se perd pendant que le dossier est réparé.
            $this->c->journal()->error('Webhook Payrexx reçu, journal de l\'essai non écrit (dossier ou taille) : ' . $dossier);
            return new Response('Indisponible', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        return new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
