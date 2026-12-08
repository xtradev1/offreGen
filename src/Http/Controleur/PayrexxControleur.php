<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use OffreGen\Paiement\WebhookPayrexx;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les webhooks de Payrexx (docs/plans/2026-11-23_paiement-payrexx, ESSAI.md et PLAN.md lot 4).
 *
 * Fermé par défaut : sans PAYREXX_CLE ni PAYREXX_WEBHOOK_CLE dans le .env, la route répond 404 (la production n'en a
 * pas). Ouvert, seul un corps signé par l'une de ces clés est écrit au journal, puis traité (TraitementPayrexx) : il
 * ouvre, renouvelle ou refuse un abonnement de ce site. Une panne du traitement répond 503 : Payrexx renvoie.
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
            // Sans le corps hors mode test : une adresse publique reçoit n'importe quoi. Une ligne courte, tant que le journal reste sous
            // JOURNAL_REFUS_MAX ; ni base ni alerte : une rafale d'envois faux ne coûte rien (revue sécurité du 8 décembre, 1).
            WebhookPayrexx::noter($dossier, [
                'recu_le' => $recu,
                'signature' => $signature === '' ? 'absente' : 'fausse',
                'longueur' => strlen($corps),
                'type' => mb_substr((string) $requete->headers->get('Content-Type', ''), 0, 60),
            ] + ($this->c->parametre('PAYREXX_MODE') === 'test' && $signature !== '' ? [
                // Mode test seulement : de quoi trouver pourquoi Payrexx est refusé au format formulaire (8 décembre).
                'formes' => WebhookPayrexx::formesQuiSignent($corps, $signature, $cles),
                'entetes' => array_keys($requete->headers->all()),
                'longueur_signature' => strlen($signature),
                'corps_brut' => $corps,
            ] : []), WebhookPayrexx::JOURNAL_REFUS_MAX);
            return new Response('Signature refusée', 401, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $donnees = WebhookPayrexx::lire($corps);
        // Le corps entier (coordonnées du payeur) seulement pendant l'essai en mode test ; en Live, le résumé (revue, 8).
        $ecrit = WebhookPayrexx::noter($dossier, [
            'recu_le' => $recu,
            'signature' => 'cle ' . $cle,
            'type' => mb_substr((string) $requete->headers->get('Content-Type', ''), 0, 60),
            ...WebhookPayrexx::resume($donnees),
        ] + ($this->c->parametre('PAYREXX_MODE') === 'test' ? ['corps' => $donnees] : []));
        if (!$ecrit) {
            // Le journal est une trace de l'essai : plein ou illisible, il n'arrête jamais un paiement (revue sécurité, 1).
            $this->c->journal()->error('Webhook Payrexx reçu, journal de l\'essai non écrit (dossier ou taille) : ' . $dossier);
            $this->alerter('journal des webhooks non écrit (dossier ou taille)');
        }
        try {
            $this->c->traitementPayrexx()->traiter($donnees, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        } catch (\Throwable $e) {
            // Base indisponible, par exemple : Payrexx renvoie, le webhook rejoué n'a pas encore été noté.
            $this->c->journal()->error('Webhook Payrexx non traité : ' . $e->getMessage());
            $this->alerter('non traité : ' . $e->getMessage());
            return new Response('Indisponible', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        return new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** SPEC F : un webhook refusé ou non traité alerte Xavier ; l'alerte elle-même ne fait jamais échouer la réponse. */
    private function alerter(string $detail): void
    {
        try {
            $this->c->alertesPayrexx()->signaler('webhook', $detail, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        } catch (\Throwable $e) {
            $this->c->journal()->error('Alerte Payrexx non envoyée : ' . $e->getMessage());
        }
    }
}
