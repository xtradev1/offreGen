<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\DepotPayrexx;

/**
 * Les prélèvements que Dicta lance lui-même (registre D-0399, recommandation du support de Payrexx du 15 décembre) :
 * Payrexx garde la carte ou le TWINT enregistré, Dicta le prélève à chaque échéance.
 *
 * Chaque essai est réservé AVANT l'appel (prelevement, clé unique abonnement, échéance et rang) : deux tâches ne lancent
 * jamais le même essai. Tant que Payrexx n'a pas confirmé, Dicta redemande (registre D-0410) : 12 heures après le premier
 * essai, puis toutes les 24 heures, ESSAIS essais au plus par moyen de paiement ; puis Xavier est alerté une fois. Un
 * nouveau moyen enregistré par le client ouvre une nouvelle série, tout de suite. Un essai en cours chez Payrexx (sans
 * issue) ne laisse partir aucun autre ; un essai confirmé fait avancer la période, l'échéance n'est plus jamais demandée.
 *
 * Une erreur de l'appel (Payrexx injoignable, réponse illisible) alerte Xavier : l'argent a peut-être été pris. Le webhook
 * d'un paiement passé quand même fait avancer la période avant l'essai suivant ; s'il se perd, l'essai suivant peut
 * prélever une seconde fois (à rembourser depuis la fiche).
 *
 * L'issue arrive par le webhook de la transaction (TraitementPayrexx : confirmée, la période avance ; refusée, le refus
 * de toujours). Sans webhook au bout de 30 minutes, la transaction est relue (rattraper).
 */
final class PrelevementPayrexx
{
    /** Le nombre d'essais d'une échéance sur un même moyen (D-0410 ; Visa admet 15 nouveaux essais en 30 jours au plus). */
    public const ESSAIS = 8;
    /** Le délai entre le premier essai et le deuxième, puis entre les suivants (D-0410, mots de Xavier). */
    public const PREMIER_DELAI = '12 hours';
    public const DELAI = '24 hours';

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
        foreach ($this->depot->aPrelever($maintenant, $seul, self::PREMIER_DELAI, self::DELAI) as $abonnement) {
            if ($abonnement['essais'] >= self::ESSAIS) {
                if ($this->depot->cloreEssais($abonnement['id'], $abonnement['fin'], $abonnement['montant_centimes'], $abonnement['rang'] + 1, $maintenant)) {
                    $this->alertes->signaler('essais', "abonnement {$abonnement['numero']}, échéance du {$abonnement['fin']} : {$abonnement['essais']} essais refusés", $maintenant);
                }
                continue;
            }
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
     * @param array{id: int, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, payrexx_jeton: int, rang: int, essais: int} $abonnement
     * @return 'demande'|'deja'|'erreur'
     */
    public function prelever(array $abonnement, \DateTimeImmutable $maintenant): string
    {
        $reservation = $this->depot->reserverPrelevement($abonnement['id'], $abonnement['fin'], $abonnement['montant_centimes'], $maintenant, $abonnement['rang'] + 1);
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
            $this->alertes->signaler('api', "prélèvement de {$abonnement['numero']} (échéance du {$abonnement['fin']}, essai " . ($abonnement['rang'] + 1)
                . ") sans réponse sûre de Payrexx, à vérifier chez Payrexx ; nouvel essai automatique si rien n'est confirmé d'ici là\u{00A0}: " . $e->getMessage(), $maintenant);
            return 'erreur';
        }
        $transaction = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
        $id = WebhookPayrexx::entier($transaction['id'] ?? null);
        $statut = is_string($transaction['status'] ?? null) ? $transaction['status'] : 'demande';
        if ($id === null) {
            // Sans transaction, rien à relire : l'essai compte comme en erreur, le suivant partira à son heure.
            $this->depot->noterPrelevement($reservation, null, 'erreur', "réponse sans transaction ($statut)", $maintenant);
            $this->alertes->signaler('api', "prélèvement de {$abonnement['numero']} : Payrexx n'a pas rendu de transaction, à vérifier chez Payrexx", $maintenant);
            return 'erreur';
        }
        $this->depot->noterPrelevement($reservation, $id, $statut, null, $maintenant);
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
