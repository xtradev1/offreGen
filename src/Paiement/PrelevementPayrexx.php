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
 * Une erreur de l'appel (Payrexx injoignable, délai dépassé, réponse illisible) alerte Xavier : l'argent a peut-être été
 * pris. L'essai bloque l'échéance jusqu'à ce que Dicta l'ait cherché chez Payrexx (verifier, au début de chaque passage :
 * les transactions de la référence créées autour de l'appel). Retrouvé, il prend le statut de sa transaction (confirmé :
 * la période avance, rien ne repart) ; introuvable, la série continue à son heure. Payrexx toujours injoignable : aucun
 * nouvel essai.
 *
 * L'issue arrive par le webhook de la transaction (TraitementPayrexx : confirmée, la période avance ; refusée, le refus
 * de toujours). Sans webhook, la transaction est relue 1, 5, 15 et 60 minutes après l'essai, puis chaque heure (rattraper,
 * D-0418) ; un essai sans réponse est cherché au même rythme (verifier). La tâche tourne chaque minute.
 */
final class PrelevementPayrexx
{
    /** Le nombre d'essais d'une échéance sur un même moyen (D-0410 ; Visa admet 15 nouveaux essais en 30 jours au plus). */
    public const ESSAIS = 8;
    /** Le délai entre le premier essai et le deuxième, puis entre les suivants (D-0410, mots de Xavier). */
    public const PREMIER_DELAI = '12 hours';
    public const DELAI = '24 hours';
    /**
     * Les lectures d'un essai sans issue chez Payrexx, en minutes après l'essai (registre D-0418) ; ensuite, chaque
     * heure. Un paiement passé dont l'avis s'est perdu rouvre la dictée au plus tard une minute après.
     */
    public const LECTURES = [1, 5, 15, 60];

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
     * @return array{demandes: int, erreurs: int, relus: int, verifies: int}
     */
    public function preleverTout(\DateTimeImmutable $maintenant, ?int $seul = null): array
    {
        // Passage à Solo (D-0432) : appliqué le jour venu, avant tout prélèvement ($seul : pour un abonnement, rien).
        if ($seul === null) {
            $this->depot->appliquerPassagesSolo($maintenant);
        }
        $bilan = ['demandes' => 0, 'erreurs' => 0, 'relus' => 0, 'verifies' => $this->verifier($maintenant, $seul)];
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
                . ") sans réponse sûre de Payrexx ; Dicta le cherche chez Payrexx avant tout nouvel essai\u{00A0}: " . $e->getMessage(), $maintenant);
            return 'erreur';
        }
        $transaction = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
        $id = WebhookPayrexx::entier($transaction['id'] ?? null);
        $statut = is_string($transaction['status'] ?? null) ? $transaction['status'] : 'demande';
        if ($id === null) {
            // Sans transaction, rien à relire : l'essai compte comme en erreur, cherché chez Payrexx avant le suivant.
            $this->depot->noterPrelevement($reservation, null, 'erreur', "réponse sans transaction ($statut)", $maintenant);
            $this->alertes->signaler('api', "prélèvement de {$abonnement['numero']} : Payrexx n'a pas rendu de transaction, à vérifier chez Payrexx", $maintenant);
            return 'erreur';
        }
        // La réponse dit déjà l'issue (D-0426) : traitée tout de suite comme le webhook, qui sera reconnu rejoué. Une
        // réponse sans la référence ou le montant attend la relecture d'une minute, qui lit la transaction entière.
        $finale = !in_array($statut, DepotPayrexx::EN_ATTENTE, true);
        $complete = ($transaction['referenceId'] ?? null) === $reference && WebhookPayrexx::paiement(['transaction' => $transaction])['montant'] !== null;
        if ($finale && !$complete) {
            $this->depot->noterPrelevement($reservation, $id, 'demande', "réponse incomplète ($statut), relue", $maintenant);
            return 'demande';
        }
        $this->depot->noterPrelevement($reservation, $id, $statut, null, $maintenant);
        if ($finale) {
            $this->traitement->traiter(['transaction' => $transaction], $maintenant, false);
        }
        return 'demande';
    }

    /**
     * Les essais restés sans réponse sûre : leur transaction est cherchée chez Payrexx par la référence, créée entre une
     * minute avant l'essai et une heure après. Retrouvée, l'essai prend son statut et une issue connue est traitée comme
     * un webhook (confirmée : la période avance) ; introuvable, l'essai ne bloque plus. Payrexx injoignable : l'essai reste
     * à vérifier, Xavier est alerté, aucun nouvel essai ne part. Le nombre d'essais tranchés.
     */
    public function verifier(\DateTimeImmutable $maintenant, ?int $seul = null): int
    {
        if ($this->payrexx === null || $this->simule) {
            return 0;
        }
        $tranches = 0;
        foreach ($this->depot->essaisAVerifier($seul) as $essai) {
            if (!self::lectureDue($essai['demande_le'], $essai['relu_le'], $maintenant)) {
                continue;
            }
            $this->depot->noterLecture($essai['id'], $maintenant);
            $reference = $this->prefixe . '-' . $essai['numero'];
            $demande = \OffreGen\Donnees\Dates::depuisBase($essai['demande_le']);
            try {
                $donnees = $this->payrexx->transactions($reference, $demande->modify('-1 minute'), $demande->modify('+1 hour'));
            } catch (PayrexxRefus $e) {
                $this->alertes->signaler('api', "prélèvement de {$essai['numero']} sans réponse sûre, introuvable faute de réponse de Payrexx ; aucun nouvel essai avant\u{00A0}: " . $e->getMessage(), $maintenant);
                continue;
            }
            $retrouvee = null;
            foreach (array_is_list($donnees) ? $donnees : [$donnees] as $t) {
                $id = is_array($t) ? WebhookPayrexx::entier($t['id'] ?? null) : null;
                if ($id !== null && ($t['referenceId'] ?? null) === $reference && WebhookPayrexx::entier($t['amount'] ?? null) === $essai['montant_centimes']
                    && !$this->depot->transactionDUnEssai($id)) {
                    $retrouvee = ['id' => $id, 'statut' => is_string($t['status'] ?? null) ? $t['status'] : 'demande', 'transaction' => $t];
                    break;
                }
            }
            if ($retrouvee === null) {
                $this->depot->noterRecherche($essai['id'], null, 'introuvable', 'aucune transaction chez Payrexx', $maintenant);
                $tranches++;
                continue;
            }
            if (!$this->depot->noterRecherche($essai['id'], $retrouvee['id'], $retrouvee['statut'], 'transaction retrouvée chez Payrexx', $maintenant)) {
                continue;
            }
            $tranches++;
            if (!in_array($retrouvee['statut'], DepotPayrexx::EN_ATTENTE, true)) {
                $this->traitement->traiter(['transaction' => $retrouvee['transaction']], $maintenant, false);
            }
        }
        return $tranches;
    }

    /**
     * Vrai si l'essai parti à $demandeLe doit être relu maintenant : une étape de LECTURES (puis chaque heure) est passée
     * depuis la dernière lecture. Une tâche manquée ne rattrape pas les étapes sautées : une lecture suffit.
     */
    public static function lectureDue(string $demandeLe, ?string $reluLe, \DateTimeImmutable $maintenant): bool
    {
        $demande = \OffreGen\Donnees\Dates::depuisBase($demandeLe);
        $minutes = intdiv($maintenant->getTimestamp() - $demande->getTimestamp(), 60);
        $etape = null;
        foreach (self::LECTURES as $m) {
            if ($minutes >= $m) {
                $etape = $m;
            }
        }
        if ($etape === null) {
            return false;
        }
        $derniere = (int) self::LECTURES[count(self::LECTURES) - 1];
        if ($minutes >= $derniere) {
            $etape = $derniere + intdiv($minutes - $derniere, 60) * 60;
        }
        return $reluLe === null || \OffreGen\Donnees\Dates::depuisBase($reluLe) < $demande->modify("+$etape minutes");
    }

    /**
     * La ligne « Essais » de la fiche (D-0415) : où en est la série d'essais de l'échéance en cours, en clair, ou null
     * quand aucun essai n'est parti pour elle.
     *
     * @param array{jeton_le: string|null, essais: list<array{tentative: int, statut: string, demande_le: string}>} $echeance
     */
    public static function essaisEnClair(array $echeance, \DateTimeImmutable $maintenant): ?string
    {
        $essais = $echeance['essais'];
        if ($essais === []) {
            return null;
        }
        $jetonLe = $echeance['jeton_le'];
        $serie = array_values(array_filter($essais, static fn (array $e): bool => $e['statut'] !== DepotPayrexx::ESSAIS_CLOS
            && ($jetonLe === null || $e['demande_le'] >= $jetonLe)));
        $n = count($serie);
        $sur = $n . ' sur ' . self::ESSAIS;
        foreach ($essais as $e) {
            if ($e['statut'] === DepotPayrexx::ESSAIS_CLOS && ($jetonLe === null || $e['demande_le'] >= $jetonLe)) {
                return $sur . ", arrêtés jusqu'à un nouveau moyen de paiement";
            }
        }
        foreach ($essais as $e) {
            if ($e['statut'] === DepotPayrexx::ESSAI_A_VERIFIER) {
                return $sur . ', recherche chez Payrexx en cours';
            }
        }
        foreach ($essais as $e) {
            if (in_array($e['statut'], DepotPayrexx::EN_ATTENTE, true)) {
                return $sur . ', réponse de Payrexx attendue';
            }
            if (in_array($e['statut'], DepotPayrexx::ESSAIS_BLOQUANTS, true)) {
                return $sur . ', arrêtés, paiement à vérifier chez Payrexx';
            }
        }
        if ($n >= self::ESSAIS) {
            return $sur . ", arrêtés jusqu'à un nouveau moyen de paiement";
        }
        if ($n === 0) {
            return $sur . ", prochain dans l'heure";
        }
        $prochain = \OffreGen\Donnees\Dates::depuisBase(max(array_column($serie, 'demande_le')))->modify($n === 1 ? self::PREMIER_DELAI : self::DELAI);
        return $prochain <= $maintenant ? $sur . ", prochain dans l'heure" : $sur . ', prochain le ' . \OffreGen\Http\Formats::date(\OffreGen\Donnees\Dates::versBase($prochain));
    }

    /**
     * Les prélèvements sans webhook : la transaction est relue 1, 5, 15 et 60 minutes après l'essai, puis chaque heure
     * pendant trois jours (D-0418), et traitée comme un webhook. Un webhook
     * qui arrive ensuite est reconnu comme rejoué.
     */
    public function rattraper(\DateTimeImmutable $maintenant): int
    {
        if ($this->payrexx === null || $this->simule) {
            return 0;
        }
        $relus = 0;
        foreach ($this->depot->prelevementsSansIssue($maintenant) as $p) {
            if (!self::lectureDue($p['demande_le'], $p['relu_le'], $maintenant)) {
                continue;
            }
            $this->depot->noterLecture($p['id'], $maintenant);
            try {
                $donnees = $this->payrexx->transaction($p['transaction_id']);
            } catch (PayrexxRefus $e) {
                $this->alertes->signaler('api', "prélèvement de {$p['numero']} (transaction {$p['transaction_id']}) illisible : " . $e->getMessage(), $maintenant);
                continue;
            }
            $transaction = is_array($donnees[0] ?? null) ? $donnees[0] : $donnees;
            $statut = is_string($transaction['status'] ?? null) ? $transaction['status'] : '';
            if ($statut !== '' && !in_array($statut, DepotPayrexx::EN_ATTENTE, true)) {
                $this->traitement->traiter(['transaction' => $transaction], $maintenant, false);
                $relus++;
            } elseif (\OffreGen\Donnees\Dates::depuisBase($p['demande_le']) <= $maintenant->modify('-1 hour')) {
                // Toujours en attente au bout d'une heure : refus pour le client, essai suivant bloqué (D-0426).
                $this->traitement->refuserEnAttente($p['numero'], $p['transaction_id'], $maintenant);
            }
        }
        foreach ($this->depot->attentesLongues($maintenant) as $a) {
            $this->alertes->signaler('attente', "prélèvement de {$a['numero']} (échéance du {$a['echeance']}, transaction "
                . ($a['transaction_id'] ?? 'inconnue') . ')', $maintenant);
        }
        return $relus;
    }
}
