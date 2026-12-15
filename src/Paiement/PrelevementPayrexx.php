<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\DepotPayrexx;

/**
 * Les prélèvements que Dicta lance lui-même (registre D-0399, recommandation du support de Payrexx du 15 décembre) :
 * Payrexx garde la carte ou le TWINT enregistré, Dicta le prélève à chaque échéance.
 *
 * Jamais deux prélèvements d'une même échéance : la réservation (prelevement, clé unique abonnement et échéance) est
 * écrite AVANT l'appel. Une erreur de l'appel (Payrexx injoignable, réponse illisible) ne relance rien : la réservation
 * reste, Xavier est alerté et vérifie chez Payrexx, car l'argent a peut-être été pris.
 *
 * L'issue arrive par le webhook de la transaction (TraitementPayrexx : confirmée, la période avance ; refusée, le refus
 * de toujours). Sans webhook au bout de 30 minutes, la transaction est relue (rattraper).
 */
final class PrelevementPayrexx
{
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly ?Payrexx $payrexx,
        private readonly TraitementPayrexx $traitement,
        private readonly AlertesPayrexx $alertes,
        private readonly string $prefixe,
        private readonly bool $simule = false,
    ) {
    }

    /**
     * Prélève les abonnements arrivés à échéance ($seul : un seul), puis relit les prélèvements restés sans issue.
     *
     * @return array{demandes: int, erreurs: int, relus: int}
     */
    public function preleverTout(\DateTimeImmutable $maintenant, ?int $seul = null): array
    {
        $bilan = ['demandes' => 0, 'erreurs' => 0, 'relus' => 0];
        foreach ($this->depot->aPrelever($maintenant, $seul) as $abonnement) {
            $issue = $this->prelever($abonnement, $maintenant);
            if ($issue === 'demande') {
                $bilan['demandes']++;
            } elseif ($issue === 'erreur') {
                $bilan['erreurs']++;
            }
        }
        $bilan['relus'] = $this->rattraper($maintenant);
        return $bilan;
    }

    /**
     * @param array{id: int, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, payrexx_jeton: int} $abonnement
     * @return 'demande'|'deja'|'erreur'
     */
    public function prelever(array $abonnement, \DateTimeImmutable $maintenant): string
    {
        $reservation = $this->depot->reserverPrelevement($abonnement['id'], $abonnement['fin'], $abonnement['montant_centimes'], $maintenant);
        if ($reservation === null) {
            return 'deja';
        }
        $reference = $this->prefixe . '-' . $abonnement['numero'];
        if ($this->simule) {
            $id = random_int(1_000_000, 9_999_999);
            $this->depot->noterPrelevement($reservation, $id, 'demande', 'simulé', $maintenant);
            $this->traitement->traiter(['transaction' => ['id' => $id, 'status' => 'confirmed', 'amount' => $abonnement['montant_centimes'], 'currency' => 'CHF',
                'referenceId' => $reference, 'preAuthorizationId' => $abonnement['payrexx_jeton'], 'payment' => ['brand' => 'visa', 'cardLast4' => '4242']]], $maintenant, false);
            return 'demande';
        }
        $libelle = 'Abonnement Dicta ' . Abonnement::nom($abonnement['formule']) . ', ' . ($abonnement['rythme'] === 'an' ? 'annuel' : 'mensuel');
        try {
            if ($this->payrexx === null) {
                throw new PayrexxRefus("Payrexx n'est pas réglé ici.");
            }
            $donnees = $this->payrexx->prelever($abonnement['payrexx_jeton'], $abonnement['montant_centimes'], $reference, $libelle);
        } catch (\Throwable $e) {
            $this->depot->noterPrelevement($reservation, null, 'erreur', $e->getMessage(), $maintenant);
            $this->alertes->signaler('api', "prélèvement de {$abonnement['numero']} (échéance du {$abonnement['fin']}) sans réponse sûre de Payrexx, "
                . "à vérifier chez Payrexx avant tout autre geste\u{00A0}: " . $e->getMessage(), $maintenant);
            return 'erreur';
        }
        $transaction = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
        $id = WebhookPayrexx::entier($transaction['id'] ?? null);
        $statut = is_string($transaction['status'] ?? null) ? $transaction['status'] : 'demande';
        $this->depot->noterPrelevement($reservation, $id, $statut, null, $maintenant);
        if ($id === null) {
            $this->alertes->signaler('api', "prélèvement de {$abonnement['numero']} : Payrexx n'a pas rendu de transaction, à vérifier chez Payrexx", $maintenant);
            return 'erreur';
        }
        return 'demande';
    }

    /**
     * Les prélèvements sans webhook depuis 30 minutes : la transaction est relue et traitée comme un webhook. Un webhook
     * qui arrive ensuite est reconnu comme rejoué.
     */
    public function rattraper(\DateTimeImmutable $maintenant): int
    {
        if ($this->payrexx === null || $this->simule) {
            return 0;
        }
        $relus = 0;
        foreach ($this->depot->prelevementsSansIssue($maintenant) as $p) {
            try {
                $donnees = $this->payrexx->transaction($p['transaction_id']);
            } catch (PayrexxRefus $e) {
                $this->alertes->signaler('api', "prélèvement de {$p['numero']} (transaction {$p['transaction_id']}) illisible : " . $e->getMessage(), $maintenant);
                continue;
            }
            $transaction = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
            $statut = is_string($transaction['status'] ?? null) ? $transaction['status'] : '';
            if (in_array($statut, ['confirmed', ...TraitementPayrexx::REFUS], true)) {
                $this->traitement->traiter(['transaction' => $transaction], $maintenant, false);
                $relus++;
            }
        }
        return $relus;
    }
}
