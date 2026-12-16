<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Donnees\DepotPayrexx;
use Psr\Log\LoggerInterface;

/**
 * Les alertes du paiement à Xavier (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, F ; registre D-0043) : « dès qu'il y
 * a un système qui ne passe pas, il faut le notifier ». Un courriel par sorte et par heure au plus, qui compte les cas
 * restés sans courriel depuis le précédent : une panne ne remplit pas la boîte. Chaque cas va aussi au journal.
 */
final class AlertesPayrexx
{
    /** Ce que dit le courriel, par sorte. */
    public const SORTES = [
        'silence' => 'Payrexx ne donne pas de nouvelle d\'un abonnement 24 heures après son échéance. Personne n\'est bloqué : à vérifier chez Payrexx, puis ouvrir ou fermer la dictée du compte.',
        'failed' => 'Payrexx a abandonné un abonnement après des prélèvements refusés.',
        'api' => 'Un appel à l\'API de Payrexx a échoué.',
        // Registre D-0410 : la série d'essais est finie, Dicta ne redemande plus rien sur ce moyen.
        'essais' => 'Dicta a cessé de prélever un abonnement : tous ses essais ont été refusés. La dictée du compte reste fermée jusqu\'à un nouveau moyen de paiement ou un paiement du client.',
        'webhook' => 'Un webhook de Payrexx a été refusé ou n\'a pas pu être traité.',
        // Registre D-0426 : un prélèvement sans issue au bout de 3 jours bloque les essais suivants.
        'attente' => 'Un prélèvement attend la réponse de Payrexx depuis 3 jours. Aucun nouvel essai ne part pour cette échéance : à vérifier dans la console de Payrexx.',
        'inconnu' => 'Un webhook de Payrexx désigne un abonnement que Dicta ne connaît pas.',
        'montant' => 'Un paiement confirmé ne porte pas le montant, la devise ou la page attendus : rien ne s\'est ouvert, à vérifier chez Payrexx.',
        'abandon' => 'Un paiement est arrivé sur une tentative que l\'artisan avait quittée : rien ne s\'est ouvert, à rembourser ou à ouvrir à la main.',
        // Registre D-0177 : ne rien bloquer, prévenir Xavier pour qu'il enquête.
        'date' => 'Le calendrier d\'un abonnement chez Payrexx ne correspond pas à celui de Dicta. Personne n\'est bloqué : Dicta suit la date de Payrexx. À vérifier chez Payrexx.',
    ];

    /**
     * @param \Closure(string $sorte, string $texte, int $cas): void $envoyer le courriel à Xavier (CourrielsAbonnement::alerterPaiement)
     */
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly \Closure $envoyer,
        private readonly LoggerInterface $journal,
    ) {
    }

    /** @param string $sorte une clé de SORTES ; une autre vaut « webhook » */
    public function signaler(string $sorte, string $detail, \DateTimeImmutable $maintenant): void
    {
        $sorte = isset(self::SORTES[$sorte]) ? $sorte : 'webhook';
        $this->journal->warning("Paiement, $sorte : $detail");
        $cas = $this->depot->compterAlerte($sorte, $maintenant);
        if ($cas !== null) {
            ($this->envoyer)($sorte, self::SORTES[$sorte] . ' Dernier cas : ' . $detail, $cas);
        }
    }
}
