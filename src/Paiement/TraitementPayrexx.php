<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\DepotPayrexx;

/**
 * Ce qu'un webhook signé de Payrexx change dans Dicta (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, A4, A5, B2, B3,
 * B5, E2 ; PLAN, lot 4).
 *
 * - La référence porte le préfixe du site (« test-DICTA-2026-0007 ») : celle d'un autre site, ou celle de l'essai de
 *   bin/payrexx (« essai-mois-… »), est notée et ignorée ; le test ne touche jamais la production, et l'inverse.
 * - L'abonnement se retrouve par son numéro, sinon par l'identifiant de l'abonnement Payrexx noté au premier paiement.
 * - Chaque webhook se note une fois (empreinte de l'objet, de son identifiant, de son statut) : rejoué, il ne change rien.
 * - Transaction confirmée : premier paiement (la dictée s'ouvre) ou renouvellement (nouvelle période, compteur à zéro).
 * - Transaction refusée : au renouvellement, le refus est daté ; au premier paiement, rien ne change (A4).
 * - Abonnement : son statut est noté ; overdue et failed valent refus.
 * - Calendrier (registre D-0177) : les dates de la période suivent celles de Payrexx. Si elles s'écartent de ce que
 *   Dicta attend (un mois ou un an), rien n'est bloqué : Xavier reçoit l'alerte « date » et enquête.
 */
final class TraitementPayrexx
{
    /** Les statuts d'une transaction qui disent qu'un prélèvement n'a pas passé. */
    public const REFUS = ['declined', 'error', 'failed'];

    /**
     * Les statuts d'un prélèvement de Dicta qui ne sont ni un refus ni une attente : l'argent est passé puis revenu (ou
     * revient). Ils ne ferment pas la dictée ; tout autre statut que « confirmed » et l'attente vaut refus (D-0426).
     */
    private const APRES_PAIEMENT = ['refunded', 'partially-refunded', 'refundpending', 'chargeback'];

    /**
     * L'écart toléré entre la date de Payrexx et la nôtre, en jours : Payrexx ne documente pas ses fins de mois ; s'il
     * compte comme PHP, un abonnement pris le 31 janvier repasse le 3 mars au lieu du 28 février (3 jours). Au-delà, alerte.
     */
    public const ECART_TOLERE_JOURS = 3;

    /** Ce traitement vient de noter le premier refus de la période, ou l'arrêt du renouvellement : le client est averti. */
    private bool $premierRefus = false;
    private bool $vientDArreter = false;

    /**
     * @param \Closure(): void $apres ce qui suit un changement de droit (DroitDeDicter::oublier)
     * @param (\Closure(string, string): void)|null $alerter une alerte à Xavier (AlertesPayrexx::signaler), SPEC F
     * @param string|null $intervalleTest le rythme d'essai demandé à Payrexx (PAYREXX_INTERVALLE_TEST, mode test) : les
     *                                    dates s'écartent alors exprès, aucune alerte « date »
     * @param (\Closure(string, int, int|null): void)|null $avertir un courriel au client (Compte\AvisAbonnement, registre
     *                                    D-0268) : la sorte (ouvert, renouvele, refuse, arrete), l'abonnement, la transaction
     * @param (\Closure(int, \DateTimeImmutable): void)|null $apresOuverture ce qui suit un premier paiement confirmé :
     *                                    les autres abonnements du compte sont remplacés (ReprisePayrexx, registre D-0270)
     * @param (\Closure(int, \DateTimeImmutable): void)|null $apresPaiement ce qui suit tout prélèvement confirmé : la fin
     *                                    d'une réduction remet le prix normal chez Payrexx (PrixNormalPayrexx, registre D-0318)
     * @param (\Closure(int): void)|null $apresNouveauMoyen ce qui suit un nouveau moyen enregistré : l'ancien est supprimé
     *                                    chez Payrexx (D-0426), l'identifiant donné est celui de l'ancien
     */
    public function __construct(
        private readonly DepotPayrexx $depot,
        private readonly string $prefixe,
        private readonly \Closure $apres,
        private readonly ?\Closure $alerter = null,
        private readonly ?string $intervalleTest = null,
        private readonly ?\Closure $avertir = null,
        private readonly ?\Closure $apresOuverture = null,
        private readonly ?\Closure $apresPaiement = null,
        private readonly ?\Closure $apresNouveauMoyen = null,
    ) {
    }

    /**
     * @param array<mixed> $donnees le corps du webhook, lu (WebhookPayrexx::lire)
     * @param bool $webhook faux pour une transaction relue par l'API (RattrapagePayrexx) : elle ne porte pas forcément le
     *                      calendrier de l'abonnement, son absence n'alerte pas
     * @return 'ouvert'|'renouvele'|'refuse'|'premier_refuse'|'paye_apres_abandon'|'montant_faux'|'statut'|'failed'|'note'|'rejoue'|'autre_site'|'inconnu'|'enregistre'
     */
    public function traiter(array $donnees, \DateTimeImmutable $recu, bool $webhook = true): string
    {
        $this->premierRefus = false;
        $this->vientDArreter = false;
        $resume = WebhookPayrexx::resume($donnees);
        $id = WebhookPayrexx::entier($resume['id']);
        $abonnementPayrexx = WebhookPayrexx::abonnementPayrexx($donnees);
        $paiement = WebhookPayrexx::paiement($donnees);
        $calendrier = WebhookPayrexx::calendrier($donnees);
        $moyen = WebhookPayrexx::moyen($donnees);
        $note =['objet' => $resume['objet'], 'id' => $id, 'statut' => $resume['statut'], 'reference' => $resume['reference']];
        // L'empreinte d'un envoi (revue sécurité du 8 décembre, 3) : une transaction par son identifiant ; un statut
        // d'abonnement par jour (un second « overdue » d'un autre cycle n'est pas un rejeu) ; sans identifiant, le corps.
        $cle = hash('sha256', implode('|', [$resume['objet'], (string) $id, (string) $resume['statut'], (string) $abonnementPayrexx,
            $resume['objet'] === 'subscription' ? $recu->format('Y-m-d') : '',
            $id === null && $resume['objet'] !== 'subscription' ? (string) json_encode($donnees) : '']));

        $numero = null;
        if ($resume['reference'] !== null) {
            if (!str_starts_with($resume['reference'], $this->prefixe . '-')) {
                $this->noter($cle, $note, null, $recu, 'autre_site');
                return 'autre_site';
            }
            $numero = substr($resume['reference'], strlen($this->prefixe) + 1);
        }
        $ligne = $numero === null ? null : $this->depot->parNumero($numero);
        // Un prélèvement lancé par Dicta (D-0426) : tout statut autre que « confirmed » ou l'attente y vaut refus. Son
        // échéance dit si le refus vise encore la période en cours (D-0429).
        $prelevement = $resume['objet'] === 'transaction' && $id !== null ? $this->depot->echeanceDUnEssai($id) : null;
        if ($ligne === null && $abonnementPayrexx !== null) {
            $ligne = $this->depot->parAbonnementPayrexx($abonnementPayrexx);
        }
        // Noter l'envoi, l'appliquer et noter le résultat ensemble (revue sécurité, 4) : un échec annule tout, et le renvoi
        // de Payrexx est traité, pas classé « rejoue ».
        $resultat = $this->depot->enTransaction(function () use ($cle, $note, $ligne, $resume, $id, $abonnementPayrexx, $paiement, $moyen, $calendrier, $recu, $donnees, $prelevement): string {
            $evenement = $this->depot->enregistrerEvenement($cle, $note, $ligne['id'] ?? null, $recu);
            if ($evenement === null) {
                return 'rejoue';
            }
            // Le moyen de paiement enregistré (registre D-0399) : la transaction « authorized » est celle que Dicta prélève
            // ensuite ; au premier paiement comme au changement de moyen, elle remplace la précédente.
            $enregistrement = $resume['objet'] === 'transaction' && $resume['statut'] === 'authorized' && $id !== null;
            $resultat = match (true) {
                $ligne === null => 'inconnu',
                $enregistrement => $this->enregistrer($ligne, $id, $moyen, $recu),
                default => $this->appliquer($ligne, $resume['objet'], (string) $resume['statut'], $abonnementPayrexx, $paiement, $calendrier['jusqu_au'], $recu, $prelevement),
            };
            // Un premier paiement prélevé sur l'enregistrement (chargeOnAuthorization) porte celui-ci : il est noté s'il
            // n'est pas arrivé par son propre webhook.
            $preAutorisation = WebhookPayrexx::preAutorisation($donnees);
            if ($ligne !== null && $resultat === 'ouvert' && $preAutorisation !== null && $ligne['payrexx_jeton'] === null) {
                $this->depot->noterJeton($ligne['id'], $preAutorisation, $moyen['marque'], $moyen['fin_carte'], $recu);
            }
            if ($resume['objet'] === 'transaction' && $id !== null && $resume['statut'] !== null) {
                $this->depot->issuePrelevement($id, $resume['statut'], $recu);
            }
            // La facture de ce prélèvement (registre D-0228) : notée avec la période que le paiement vient d'ouvrir.
            if ($ligne !== null && $id !== null && $paiement['montant'] !== null && ($resultat === 'ouvert' || $resultat === 'renouvele')) {
                $this->depot->noterPaiement($ligne['id'], $id, $paiement['montant'], $recu, $moyen['marque'], $moyen['fin_carte']);
                $this->depot->compterPeriodeReduite($ligne['id']);
                if ($resultat === 'ouvert') {
                    $this->depot->noterCodeUtilise($ligne['id'], $recu);
                    $this->depot->noterParrainage($ligne['id'], $recu);
                }
            }
            $this->depot->noterResultat($evenement, $resultat);
            return $resultat;
        });
        // Un abonnement qui s'ouvre remplace les autres du même compte (« Payer » après un refus, registre D-0270) : ils
        // sont résiliés chez Payrexx avant que le droit de dicter soit relu.
        // Un nouveau moyen remplace l'ancien (D-0426) : l'ancien est supprimé chez Payrexx, sauf si un prélèvement fait
        // dessus attend encore son issue (il est laissé : la suppression pourrait l'interrompre, non vérifié).
        $ancien = $ligne['payrexx_jeton'] ?? null;
        if ($resultat === 'enregistre' && $ligne !== null && $ancien !== null && (int) $ancien !== $id && $this->apresNouveauMoyen !== null
            && !$this->depot->essaiEnAttente($ligne['id'])) {
            ($this->apresNouveauMoyen)((int) $ancien);
        }
        if ($resultat === 'ouvert' && $ligne !== null && $this->apresOuverture !== null) {
            ($this->apresOuverture)($ligne['id'], $recu);
        }
        if (in_array($resultat, ['ouvert', 'renouvele', 'refuse', 'statut', 'failed'], true)) {
            ($this->apres)();
        }
        // Un courriel au client par événement (registre D-0268) : premier paiement, renouvellement, premier refus de la
        // période, renouvellement arrêté chez Payrexx. Après la transaction : un webhook rejoué n'écrit pas deux fois.
        $avis = match (true) {
            $ligne === null => null,
            $resultat === 'ouvert', $resultat === 'renouvele' => $resultat,
            ($resultat === 'refuse' || $resultat === 'failed') && $this->premierRefus => 'refuse',
            $resultat === 'statut' && $this->vientDArreter => 'arrete',
            $resultat === 'enregistre' && $ligne['statut'] === Abonnement::PAYE => 'moyen',
            default => null,
        };
        if ($avis !== null && $ligne !== null && $this->avertir !== null) {
            ($this->avertir)($avis, $ligne['id'], $resume['objet'] === 'transaction' ? $id : null);
        }
        // Après le courriel, qui lit encore la réduction : le dernier prélèvement réduit remet le prix normal chez Payrexx.
        if ($ligne !== null && ($resultat === 'ouvert' || $resultat === 'renouvele') && $this->apresPaiement !== null) {
            ($this->apresPaiement)($ligne['id'], $recu);
        }
        $sorte = ['failed' => 'failed', 'inconnu' => 'inconnu', 'paye_apres_abandon' => 'abandon', 'montant_faux' => 'montant'][$resultat] ?? null;
        if ($sorte !== null && $this->alerter !== null) {
            ($this->alerter)($sorte, $resume['objet'] . ' ' . (string) $id . ', référence ' . (string) $resume['reference'] . ($ligne === null ? '' : ', abonnement ' . $ligne['numero']));
        }
        // Le calendrier n'existe que pour un abonnement tenu par Payrexx : un prélèvement de Dicta n'en porte aucun.
        if ($ligne !== null && $abonnementPayrexx !== null && ($resultat === 'ouvert' || $resultat === 'renouvele') && $this->alerter !== null) {
            $ecart = $this->ecartDeCalendrier($ligne, $resultat, $calendrier, $recu, $webhook);
            if ($ecart !== null) {
                ($this->alerter)('date', 'abonnement ' . $ligne['numero'] . ' (transaction ' . (string) $id . ') : ' . $ecart);
            }
        }
        return $resultat;
    }

    /**
     * Ce qui ne colle pas entre le calendrier de Payrexx et celui que Dicta attend, en clair, ou null. Au premier
     * paiement, Payrexx donne le jour du prélèvement suivant : attendu un mois (un an) après le paiement. Au
     * renouvellement, il donne le jour du prélèvement en cours : attendu notre fin de période d'avant.
     *
     * @param array{rythme: string, fin: string} $ligne la ligne lue avant le paiement
     * @param array{jusqu_au: string|null, intervalle: string|null} $calendrier
     */
    private function ecartDeCalendrier(array $ligne, string $resultat, array $calendrier, \DateTimeImmutable $recu, bool $webhook): ?string
    {
        if ($this->intervalleTest !== null && $this->intervalleTest !== '') {
            return null;
        }
        $premier = $resultat === 'ouvert';
        $attendu = $premier ? Abonnement::periode($ligne['rythme'], $recu)['fin'] : new \DateTimeImmutable($ligne['fin'], new \DateTimeZone('Europe/Zurich'));
        $quoi = $premier ? 'prochain prélèvement' : 'prélèvement de ce jour';
        $ecarts = [];
        $rythme = $ligne['rythme'] === 'an' ? 'P1Y' : 'P1M';
        if ($calendrier['intervalle'] !== null && $calendrier['intervalle'] !== $rythme) {
            $ecarts[] = "rythme {$calendrier['intervalle']} chez Payrexx au lieu de $rythme";
        }
        if ($calendrier['jusqu_au'] === null && !$webhook) {
            // Relu par l'API : pas de calendrier, Dicta compte seul jusqu'au prochain prélèvement, qui le recale.
        } elseif ($calendrier['jusqu_au'] === null) {
            $ecarts[] ="Payrexx ne donne pas la date du $quoi (Dicta l'attendait le {$attendu->format('d.m.Y')}, il compte seul)";
        } else {
            $annonce = new \DateTimeImmutable($calendrier['jusqu_au'], new \DateTimeZone('Europe/Zurich'));
            $jours = (int) $attendu->diff($annonce)->days;
            if ($jours > self::ECART_TOLERE_JOURS) {
                $ecarts[] = "date du $quoi le {$annonce->format('d.m.Y')} chez Payrexx, Dicta l'attendait le {$attendu->format('d.m.Y')} ($jours jours d'écart ; Dicta suit Payrexx)";
            }
        }
        return $ecarts === [] ? null : implode(' ; ', $ecarts);
    }

    /**
     * @param array{id: int, statut: string, numero: string, rythme: string, fin: string, montant_centimes: int, payrexx_page_id: int|null, refuse_le: string|null, passage_solo_le: string|null} $ligne
     * @param array{montant: int|null, devise: string|null, page: int|null} $paiement
     * @param string|null $jusquAu valid_until de Payrexx (WebhookPayrexx::calendrier)
     * @return 'ouvert'|'renouvele'|'refuse'|'premier_refuse'|'paye_apres_abandon'|'montant_faux'|'statut'|'failed'|'note'
     */
    private function appliquer(array $ligne, string $objet, string $statut, ?int $abonnementPayrexx, array $paiement, ?string $jusquAu, \DateTimeImmutable $recu, ?string $echeanceEssai = null): string
    {
        $prelevement = $echeanceEssai !== null;
        $paye = $ligne['statut'] === Abonnement::PAYE;
        if ($objet === 'transaction' && $statut === 'confirmed') {
            // Revue sécurité du 8 décembre, 2 : un paiement ouvre ou renouvelle seulement s'il porte le montant de
            // l'abonnement, en CHF, et, au premier paiement, la page créée pour lui. Sinon Xavier est alerté et tranche.
            $pageFausse = $ligne['statut'] === Abonnement::ATTENTE && $paiement['page'] !== null && $ligne['payrexx_page_id'] !== null
                && $paiement['page'] !== $ligne['payrexx_page_id'];
            if ($paiement['montant'] !== DepotPayrexx::montantDu($ligne) || ($paiement['devise'] !== null && $paiement['devise'] !== 'CHF') || $pageFausse) {
                return 'montant_faux';
            }
            if ($ligne['statut'] === Abonnement::ATTENTE) {
                return $this->depot->confirmerPremier($ligne['id'], $abonnementPayrexx, $recu, $jusquAu) ? 'ouvert' : 'note';
            }
            if ($paye) {
                $this->depot->renouveler($ligne['id'], $recu, $jusquAu);
                return 'renouvele';
            }
            // Payé sur une tentative que l'artisan a quittée (retour « abandon ») : rien ne s'ouvre seul, Xavier tranche (F).
            return $ligne['statut'] === Abonnement::ANNULE ? 'paye_apres_abandon' : 'note';
        }
        // Revue justesse du 8 décembre, 1 : un refus reçu avant le jour de l'échéance vient d'une tentative déjà dépassée
        // (seconde carte acceptée, renvoi en retard) ; il ne bloque pas un abonnement qui vient d'être payé.
        $avantEcheance = Abonnement::jour($recu)->format('Y-m-d') < $ligne['fin'];
        $refus = in_array($statut, self::REFUS, true) || ($prelevement && $statut !== 'confirmed'
            && !in_array($statut, DepotPayrexx::EN_ATTENTE, true) && !in_array($statut, self::APRES_PAIEMENT, true));
        if ($objet === 'transaction' && $refus) {
            if (!$paye) {
                return 'premier_refuse';
            }
            // Un essai de Dicta part dès 3 jours avant l'échéance (D-0429) : son refus se note s'il vise la période en
            // cours, la dictée ne fermant qu'au jour de l'échéance (AccesPayrexx). Celui d'une échéance déjà renouvelée ne
            // compte plus.
            if ($prelevement ? $echeanceEssai !== $ligne['fin'] : $avantEcheance) {
                return 'note';
            }
            $this->premierRefus = $this->depot->refuser($ligne['id'], $recu);
            return 'refuse';
        }
        if ($objet === 'subscription' && $statut !== '') {
            $change = $this->depot->noterStatut($ligne['id'], $statut, $recu);
            if ($paye && !$avantEcheance && ($statut === 'overdue' || $statut === 'failed')) {
                $this->premierRefus = $this->depot->refuser($ligne['id'], $recu);
                return $statut === 'failed' ? 'failed' : 'refuse';
            }
            // Résilié chez Payrexx, sur un abonnement payé et sans refus en cours : le client apprend que son renouvellement
            // est arrêté. Quand Dicta a résilié lui-même, il a déjà noté ce statut : rien ne change ici, rien ne part.
            $this->vientDArreter = $change && $statut === 'cancelled' && $paye && $ligne['refuse_le'] === null;
            return 'statut';
        }
        return 'note';
    }

    /**
     * @param array{id: int, statut: string} $ligne
     * @param array{marque: string|null, fin_carte: string|null} $moyen
     * @return 'enregistre'|'note'
     */
    private function enregistrer(array $ligne, int $transaction, array $moyen, \DateTimeImmutable $recu): string
    {
        if ($ligne['statut'] !== Abonnement::ATTENTE && $ligne['statut'] !== Abonnement::PAYE) {
            return 'note';
        }
        $this->depot->noterJeton($ligne['id'], $transaction, $moyen['marque'], $moyen['fin_carte'], $recu);
        return 'enregistre';
    }

    /**
     * Un prélèvement de Dicta encore en attente au bout d'une heure (D-0426) : pour le client, c'est un refus (dictée
     * fermée selon la formule, un seul courriel) ; l'essai suivant reste bloqué tant que Payrexx n'a pas tranché. Un
     * paiement confirmé ensuite rouvre la dictée. Vrai si le refus vient d'être noté.
     */
    public function refuserEnAttente(string $numero, int $transaction, \DateTimeImmutable $recu): bool
    {
        $ligne = $this->depot->parNumero($numero);
        if ($ligne === null || $ligne['statut'] !== Abonnement::PAYE || $this->depot->echeanceDUnEssai($transaction) !== $ligne['fin']) {
            return false;
        }
        if (!$this->depot->refuser($ligne['id'], $recu)) {
            return false;
        }
        ($this->apres)();
        if ($this->avertir !== null) {
            ($this->avertir)('refuse', $ligne['id'], $transaction);
        }
        return true;
    }

    /** @param array{objet: string, id: int|null, statut: string|null, reference: string|null} $note */
    private function noter(string $cle, array $note, ?int $abonnementId, \DateTimeImmutable $recu, string $resultat): void
    {
        $evenement = $this->depot->enregistrerEvenement($cle, $note, $abonnementId, $recu);
        if ($evenement !== null) {
            $this->depot->noterResultat($evenement, $resultat);
        }
    }
}
