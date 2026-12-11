<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\DepotPayrexx;

/**
 * Le premier paiement dont le webhook s'est perdu (essai B1 du 8 décembre, docs/plans/2026-11-23_paiement-payrexx/ETAT.md).
 *
 * Sans lui, l'artisan qui a payé reste « en attente » ; au bout de 30 minutes, la tentative passe pour abandonnée et
 * l'application lui repropose de payer : deux abonnements actifs chez Payrexx, un remboursement à faire. Ici, Dicta demande
 * à Payrexx la page de paiement de la tentative et passe chaque transaction confirmée au traitement des webhooks, comme si
 * Payrexx l'avait envoyée : mêmes contrôles (montant, devise, page), même empreinte (le vrai webhook, arrivé après, est
 * classé « rejoue »).
 *
 * Deux moments : avant d'ouvrir une nouvelle page de paiement (toujours), et à l'ouverture de « Mes offres » (2 minutes
 * après la demande, le temps du webhook ; une question par 10 minutes ; 3 jours au plus).
 */
final class RattrapagePayrexx
{
    /** L'abonnement s'est ouvert. */
    public const OUVERT = 'ouvert';
    /** Payrexx n'a aucun paiement pour cette page : une nouvelle tentative peut partir. */
    public const NON_PAYE = 'non_paye';
    /** Un paiement est encore en cours chez Payrexx (TWINT, 3-D Secure) : ne pas faire payer une seconde fois. */
    public const EN_COURS = 'en_cours';
    /** Payrexx a reçu un paiement que Dicta n'a pas ouvert (montant faux, tentative annulée) : Xavier est alerté et tranche. */
    public const PAYE_SANS_OUVRIR = 'paye_sans_ouvrir';
    /** Payrexx ne répond pas : dans le doute, pas de second paiement ; Xavier est alerté. */
    public const INJOIGNABLE = 'injoignable';

    public const APRES_MINUTES = 2;
    public const ENTRE_MINUTES = 10;
    public const JOURS_MAX = 3;

    /** Les statuts d'une transaction encore en cours chez Payrexx. */
    private const EN_COURS_STATUTS = ['waiting', 'authorized', 'reserved', 'uncaptured', 'processing'];

    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly ?Payrexx $payrexx,
        private readonly TraitementPayrexx $traitement,
        private readonly AlertesPayrexx $alertes,
    ) {
    }

    /**
     * Faut-il questionner Payrexx à l'ouverture de « Mes offres » : une tentative Payrexx jamais confirmée, avec sa page,
     * demandée depuis 2 minutes à 3 jours, pas questionnée dans les 10 dernières minutes.
     *
     * @param array<string, mixed> $abonnement
     */
    public static function aDemander(array $abonnement, \DateTimeImmutable $maintenant): bool
    {
        if (($abonnement['moyen'] ?? null) !== 'payrexx' || ($abonnement['statut'] ?? null) !== Abonnement::ATTENTE
            || WebhookPayrexx::entier($abonnement['payrexx_page_id'] ?? null) === null || !is_string($abonnement['demande_le'] ?? null)) {
            return false;
        }
        $demande = \OffreGen\Donnees\Dates::depuisBase($abonnement['demande_le']);
        if ($demande > $maintenant->modify('-' . self::APRES_MINUTES . ' minutes') || $demande < $maintenant->modify('-' . self::JOURS_MAX . ' days')) {
            return false;
        }
        $verifie = $abonnement['verifie_le'] ?? null;
        return !is_string($verifie) || \OffreGen\Donnees\Dates::depuisBase($verifie) <= $maintenant->modify('-' . self::ENTRE_MINUTES . ' minutes');
    }

    /**
     * @param array<string, mixed> $abonnement une ligne d'abonnement Payrexx encore en attente (id, numero, payrexx_page_id)
     * @return self::OUVERT|self::NON_PAYE|self::EN_COURS|self::PAYE_SANS_OUVRIR|self::INJOIGNABLE
     */
    public function rattraper(array $abonnement, \DateTimeImmutable $maintenant): string
    {
        $id = (int) $abonnement['id'];
        $page = WebhookPayrexx::entier($abonnement['payrexx_page_id'] ?? null);
        if ($page === null) {
            return self::NON_PAYE;
        }
        $this->depot->noterVerification($id, $maintenant);
        $quoi = 'tentative ' . (string) ($abonnement['numero'] ?? $id) . ', page ' . $page;
        if ($this->payrexx === null) {
            $this->alertes->signaler('api', $quoi . ' : Payrexx non joignable d\'ici', $maintenant);
            return self::INJOIGNABLE;
        }
        try {
            $donnees = $this->payrexx->page($page);
        } catch (PayrexxRefus $e) {
            $this->alertes->signaler('api', 'état de la ' . $quoi . ' : ' . $e->getMessage(), $maintenant);
            return self::INJOIGNABLE;
        }
        $gateway = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
        $enCours = false;
        $confirmees = [];
        foreach (is_array($gateway['invoices'] ?? null) ? $gateway['invoices'] : [] as $facture) {
            if (!is_array($facture)) {
                continue;
            }
            $sansTransactions = $facture;
            unset($sansTransactions['transactions']);
            foreach (is_array($facture['transactions'] ?? null) ? $facture['transactions'] : [] as $t) {
                if (!is_array($t)) {
                    continue;
                }
                $statut = is_string($t['status'] ?? null) ? $t['status'] : '';
                if ($statut === 'confirmed') {
                    // La facture porte la devise et la page (paymentRequestId), comme dans un webhook (relevé du 8 décembre).
                    $confirmees[] = $t + ['invoice' => $sansTransactions];
                } elseif (in_array($statut, self::EN_COURS_STATUTS, true)) {
                    $enCours = true;
                }
            }
        }
        if ($confirmees === []) {
            return $enCours ? self::EN_COURS : self::NON_PAYE;
        }
        foreach ($confirmees as $transaction) {
            if ($this->traitement->traiter(['transaction' => $transaction], $maintenant, false) === 'ouvert') {
                return self::OUVERT;
            }
        }
        // Payé chez Payrexx, pas ouvert ici : le traitement a déjà alerté pour un montant faux ou un abandon ; un autre cas
        // (rejoué sans effet) l'est ici. Pas de second paiement.
        $this->alertes->signaler('abandon', $quoi . ' : payée chez Payrexx, abonnement pas ouvert', $maintenant);
        return self::PAYE_SANS_OUVRIR;
    }
}
