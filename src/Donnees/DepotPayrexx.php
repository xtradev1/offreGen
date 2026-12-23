<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement as Regles;

/**
 * Les abonnements payés par Payrexx, vus du webhook et du filet (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 3).
 * Hors portée d'artisan par nature : Payrexx ne connaît pas nos comptes, il donne une référence (le numéro) ou
 * l'identifiant de son abonnement. Chaque écriture vise une ligne au moyen « payrexx » : une QR-facture n'est jamais
 * touchée d'ici.
 *
 * Une ligne par abonnement Payrexx (PLAN, décision fragile 1) : à chaque prélèvement confirmé, debut et fin avancent ;
 * paye_le garde le premier paiement (la garantie de 30 jours le lit, DepotAbonnements::premierPaiement) ; l'historique
 * des prélèvements est dans payrexx_evenement.
 *
 * @phpstan-type LignePayrexx array{id: int, artisan_id: int, formule: string, rythme: string, statut: string, numero: string, montant_centimes: int, debut: string, fin: string, paye_le: string|null, payrexx_page_id: int|null, payrexx_abonnement_id: int|null, payrexx_statut: string|null, prix_normal_centimes: int|null, reduit_restant: int, refuse_le: string|null, payrexx_jeton: int|null, passage_solo_le: string|null}
 */
final class DepotPayrexx
{
    private const COLONNES = 'id, artisan_id, formule, rythme, statut, numero, montant_centimes, debut, fin, paye_le, payrexx_page_id, payrexx_abonnement_id, payrexx_statut, refuse_le, prix_normal_centimes, reduit_restant, payrexx_jeton, passage_solo_le';

    /**
     * @param string|null $intervalleTest la durée d'une période sur le site de test (PAYREXX_INTERVALLE_TEST, mode test,
     *                                    « P1D ») : Dicta prélève lui-même (registre D-0399), c'est donc lui qui raccourcit
     *                                    ses périodes pour qu'un renouvellement s'essaie sans attendre un mois
     */
    public function __construct(private readonly Base $base, private readonly ?string $intervalleTest = null)
    {
    }

    /** Les jours d'avance d'un prélèvement sur l'échéance (D-0429, conditions générales art. 7.4). */
    public const AVANCE_JOURS = 3;

    /**
     * L'avance du prélèvement, en jours. Sur le site de test, toujours plus courte que la période (PAYREXX_INTERVALLE_TEST) :
     * avec des périodes d'un jour, 3 jours d'avance feraient prélever de nouveau dès chaque renouvellement.
     */
    public function avanceJours(): int
    {
        if ($this->intervalleTest === null || preg_match('/^P(\d{1,3})([DWMY])$/', $this->intervalleTest, $m) !== 1) {
            return self::AVANCE_JOURS;
        }
        $jours = (int) $m[1] * ['D' => 1, 'W' => 7, 'M' => 28, 'Y' => 365][$m[2]];
        return max(0, min(self::AVANCE_JOURS, $jours - 1));
    }

    /**
     * Le montant dû à l'échéance (fin) : celui de Solo quand le passage à Solo tombe à cette échéance ou avant (D-0432),
     * sinon celui de l'abonnement.
     *
     * @param array{rythme: string, fin: string, montant_centimes: int|string, passage_solo_le?: string|null} $ligne
     */
    public static function montantDu(array $ligne): int
    {
        return self::passeASolo($ligne) ? Regles::montant('solo', $ligne['rythme']) : (int) $ligne['montant_centimes'];
    }

    /**
     * Vrai si l'échéance (fin) ouvre une période de Solo : le passage tombe à cette échéance ou avant.
     *
     * @param array{fin: string, passage_solo_le?: string|null} $ligne
     */
    public static function passeASolo(array $ligne): bool
    {
        $passage = $ligne['passage_solo_le'] ?? null;
        return $passage !== null && $passage !== '' && $passage <= $ligne['fin'];
    }

    /** Programme le passage à Solo (D-0432) : un abonnement Équipe payé, sans passage déjà programmé. Vrai si écrit. */
    public function programmerSolo(int $id, string $jour): bool
    {
        return $this->base->ecrire(
            "UPDATE abonnement SET passage_solo_le = :j WHERE id = :id AND formule = 'equipe' AND statut = :paye AND moyen = 'payrexx' AND passage_solo_le IS NULL",
            ['j' => $jour, 'id' => $id, 'paye' => Regles::PAYE],
        ) === 1;
    }

    /**
     * « Garder Équipe » (D-0435) : annule le passage tant que la période de Solo n'est pas prélevée, c'est-à-dire tant que
     * le passage tombe à l'échéance ou après. Vrai si annulé.
     */
    public function garderEquipe(int $id): bool
    {
        return $this->base->ecrire(
            "UPDATE abonnement SET passage_solo_le = NULL WHERE id = :id AND moyen = 'payrexx' AND passage_solo_le IS NOT NULL AND passage_solo_le >= fin",
            ['id' => $id],
        ) === 1;
    }

    /**
     * Applique les passages à Solo arrivés à leur jour (D-0432, D-0435) : l'abonnement devient Solo, au prix de Solo ;
     * les membres sont retirés (leur connexion dit « Ce compte n'est plus valable ») et les invitations annulées. Une
     * fois par abonnement : passage_solo_le repasse à NULL. Le nombre d'abonnements passés.
     */
    public function appliquerPassagesSolo(\DateTimeImmutable $maintenant): int
    {
        /** @var list<array{id: int|string, artisan_id: int|string, rythme: string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT id, artisan_id, rythme FROM abonnement WHERE moyen = 'payrexx' AND statut = :paye AND passage_solo_le IS NOT NULL AND passage_solo_le <= :jour",
            ['paye' => Regles::PAYE, 'jour' => Regles::jour($maintenant)->format('Y-m-d')],
        );
        $passes = 0;
        foreach ($lignes as $l) {
            $passes += $this->base->transaction(function () use ($l, $maintenant): int {
                $fait = $this->base->ecrire(
                    "UPDATE abonnement SET formule = 'solo', montant_centimes = :m, prix_normal_centimes = NULL, reduit_restant = 0, passage_solo_le = NULL
                     WHERE id = :id AND passage_solo_le IS NOT NULL",
                    ['m' => Regles::montant('solo', $l['rythme']), 'id' => (int) $l['id']],
                ) === 1;
                if (!$fait) {
                    return 0;
                }
                $a = (int) $l['artisan_id'];
                $this->base->ecrire(
                    'UPDATE personne SET statut = :r, courriel = NULL, mot_de_passe = NULL, version_session = version_session + 1, retiree_le = :q, motif_retrait = :motif
                     WHERE artisan_id = :a AND statut = :m',
                    ['r' => DepotPersonnes::RETIREE, 'q' => Dates::versBase($maintenant), 'motif' => 'solo', 'a' => $a, 'm' => DepotPersonnes::MEMBRE],
                );
                $this->base->ecrire(
                    'UPDATE jeton_acces SET utilise_le = :q WHERE artisan_id = :a AND utilise_le IS NULL
                       AND personne_id IN (SELECT id FROM personne WHERE artisan_id = :a2 AND statut = :i)',
                    ['q' => Dates::versBase($maintenant), 'a' => $a, 'a2' => $a, 'i' => DepotPersonnes::INVITEE],
                );
                $this->base->ecrire('UPDATE personne SET statut = :n, courriel = NULL WHERE artisan_id = :a AND statut = :i',
                    ['n' => DepotPersonnes::ANNULEE, 'a' => $a, 'i' => DepotPersonnes::INVITEE]);
                return 1;
            });
        }
        return $passes;
    }

    /** Vrai sur le site de test, où une période dure le temps de PAYREXX_INTERVALLE_TEST ; jamais en production. */
    public function periodesRaccourcies(): bool
    {
        return $this->intervalleTest !== null && preg_match('/^P\d{1,3}[DWMY]$/', $this->intervalleTest) === 1;
    }

    /** Les jours de la garantie de remboursement (conditions générales art. 8.1). */
    public const GARANTIE_JOURS = 30;

    /**
     * Le premier instant où le premier renouvellement peut se prélever (D-0431) : la garantie de 30 jours passée, pour
     * qu'un abonné qui la fait valoir n'ait jamais payé deux fois. null sur le site de test, où les périodes durent un
     * jour (PAYREXX_INTERVALLE_TEST).
     */
    public function finDeLaGarantie(string $payeLe): ?\DateTimeImmutable
    {
        if ($this->periodesRaccourcies()) {
            return null;
        }
        return Dates::depuisBase($payeLe)->modify('+' . self::GARANTIE_JOURS . ' days');
    }

    /**
     * La période qui part de $debut sur le site de test, ou null hors test.
     *
     * @return array{debut: \DateTimeImmutable, fin: \DateTimeImmutable}|null
     */
    private function periodeDeTest(\DateTimeImmutable $debut): ?array
    {
        if ($this->intervalleTest === null || preg_match('/^P\d{1,3}[DWMY]$/', $this->intervalleTest) !== 1) {
            return null;
        }
        $jour = Regles::jour($debut);
        return ['debut' => $jour, 'fin' => $jour->add(new \DateInterval($this->intervalleTest))];
    }

    /**
     * Le traitement d'un webhook en une transaction (revue sécurité du 8 décembre, 4).
     *
     * @template T
     * @param \Closure(): T $f
     * @return T
     */
    public function enTransaction(\Closure $f): mixed
    {
        return $this->base->transaction($f);
    }

    /**
     * Le suivi des paiements d'un abonnement (registre D-0068) : les événements qui ont changé quelque chose, le plus récent
     * d'abord.
     *
     * @return list<array{recu_le: string, resultat: string}>
     */
    public function suivi(int $abonnementId, int $nombre = 12): array
    {
        /** @var list<array{recu_le: string, resultat: string}> */
        return $this->base->lire(
            "SELECT recu_le, resultat FROM payrexx_evenement WHERE abonnement_id = :a
             AND resultat IN ('ouvert', 'renouvele', 'refuse', 'premier_refuse', 'failed', 'montant_faux', 'paye_apres_abandon') ORDER BY id DESC LIMIT " . max(1, min(50, $nombre)),
            ['a' => $abonnementId],
        );
    }

    /** @return LignePayrexx|null */
    public function parNumero(string $numero): ?array
    {
        /** @var LignePayrexx|null */
        return $this->base->un('SELECT ' . self::COLONNES . " FROM abonnement WHERE numero = :n AND moyen = 'payrexx'", ['n' => $numero]);
    }

    /** @return LignePayrexx|null le dernier abonnement de Dicta lié à cet abonnement Payrexx */
    public function parAbonnementPayrexx(int $payrexxId): ?array
    {
        /** @var LignePayrexx|null */
        return $this->base->un('SELECT ' . self::COLONNES . " FROM abonnement WHERE payrexx_abonnement_id = :p AND moyen = 'payrexx' ORDER BY id DESC LIMIT 1",
            ['p' => $payrexxId]);
    }

    /**
     * Note un webhook ; null s'il a déjà été reçu (même clé) : un webhook rejoué ne compte qu'une fois (SPEC A5).
     *
     * @param array{objet: string, id: int|null, statut: string|null, reference: string|null} $resume
     */
    public function enregistrerEvenement(string $cle, array $resume, ?int $abonnementId, \DateTimeImmutable $recu): ?int
    {
        $ecrit = $this->base->ecrire(
            'INSERT IGNORE INTO payrexx_evenement (cle, objet, objet_id, statut, reference, abonnement_id, recu_le, resultat)
             VALUES (:c, :o, :oi, :s, :r, :a, :q, :res)',
            ['c' => $cle, 'o' => substr($resume['objet'], 0, 16), 'oi' => $resume['id'], 's' => $resume['statut'] === null ? null : substr($resume['statut'], 0, 16),
             'r' => $resume['reference'] === null ? null : substr($resume['reference'], 0, 40), 'a' => $abonnementId, 'q' => Dates::versBase($recu), 'res' => 'recu'],
        );
        return $ecrit === 1 ? $this->base->dernierId() : null;
    }

    public function noterResultat(int $evenementId, string $resultat): void
    {
        $this->base->ecrire('UPDATE payrexx_evenement SET resultat = :r WHERE id = :id', ['r' => substr($resultat, 0, 24), 'id' => $evenementId]);
    }

    /**
     * Premier paiement confirmé (SPEC A4) : la période part de ce paiement. Vrai si l'abonnement attendait encore ; un
     * second webhook du même paiement ne change rien.
     *
     * $prochainPayrexx : le jour du prélèvement suivant selon Payrexx (valid_until). La période finit ce jour-là, pour que
     * Dicta et Payrexx tiennent le même calendrier (registre D-0177) ; sans date, ou une date qui ne suit pas le paiement,
     * Dicta compte lui-même (Regles::periode).
     */
    public function confirmerPremier(int $id, ?int $payrexxId, \DateTimeImmutable $quand, ?string $prochainPayrexx = null): bool
    {
        $ligne = $this->ligne($id);
        if ($ligne === null || $ligne['statut'] !== Regles::ATTENTE) {
            return false;
        }
        $periode = $this->periodeDeTest($quand) ?? Regles::periode($ligne['rythme'], $quand);
        if ($prochainPayrexx !== null && $prochainPayrexx > $periode['debut']->format('Y-m-d')) {
            $periode['fin'] = new \DateTimeImmutable($prochainPayrexx, new \DateTimeZone('Europe/Zurich'));
        }
        return $this->base->ecrire(
            "UPDATE abonnement SET statut = :paye, paye_le = :q, debut = :de, fin = :fi, nouvelle_le = :q2,
                    payrexx_abonnement_id = COALESCE(:p, payrexx_abonnement_id), payrexx_statut = COALESCE(payrexx_statut, 'active')
             WHERE id = :id AND statut = :attente AND moyen = 'payrexx'",
            ['paye' => Regles::PAYE, 'q' => Dates::versBase($quand), 'q2' => Dates::versBase($quand), 'de' => $periode['debut']->format('Y-m-d'), 'fi' => $periode['fin']->format('Y-m-d'),
             'p' => $payrexxId, 'id' => $id, 'attente' => Regles::ATTENTE],
        ) === 1;
    }

    /**
     * Prélèvement de renouvellement confirmé (SPEC B2) : la nouvelle période part du jour d'échéance, même payée quelques
     * jours plus tard (registre D-0067) ; payée plus d'une période après, elle part du paiement. Le refus est effacé, le
     * compteur d'offres repart (il compte depuis debut).
     *
     * $echeancePayrexx : le jour de ce prélèvement selon Payrexx (valid_until du webhook de renouvellement, qui porte
     * encore le jour en cours). La nouvelle période en part, à la place de notre fin : chaque prélèvement recale Dicta
     * sur Payrexx (registre D-0177). Ignoré s'il ne tombe pas après le début de la période en cours.
     *
     * La période finit au prochain anniversaire du premier paiement (paye_le), ramené au dernier jour d'un mois court :
     * pris le 31 janvier, l'abonnement repasse le 28 février, puis le 31 mars (Regles::periodeAncree).
     */
    public function renouveler(int $id, \DateTimeImmutable $quand, ?string $echeancePayrexx = null): void
    {
        $ligne = $this->ligne($id) ?? throw new \LogicException("Abonnement Payrexx introuvable\u{00A0}: $id");
        $jourEcheance = $echeancePayrexx !== null && $echeancePayrexx > $ligne['debut'] ? $echeancePayrexx : $ligne['fin'];
        $echeance = new \DateTimeImmutable($jourEcheance, new \DateTimeZone('Europe/Zurich'));
        $ancre = $ligne['paye_le'] === null ? $echeance : Dates::depuisBase($ligne['paye_le']);
        $periode = $this->periodeDeTest($echeance) ?? Regles::periodeAncree($ligne['rythme'], $ancre, $echeance);
        if (Regles::jour($quand) > $periode['fin']) {
            $periode = $this->periodeDeTest($quand) ?? Regles::periodeAncree($ligne['rythme'], $ancre, $quand);
        }
        $this->base->ecrire(
            "UPDATE abonnement SET debut = :de, fin = :fi, refuse_le = NULL, verifie_le = NULL, nouvelle_le = :q, payrexx_statut = 'active'
             WHERE id = :id AND statut = :paye AND moyen = 'payrexx'",
            ['de' => $periode['debut']->format('Y-m-d'), 'fi' => $periode['fin']->format('Y-m-d'), 'q' => Dates::versBase($quand), 'id' => $id, 'paye' => Regles::PAYE],
        );
    }

    /**
     * La facture d'un prélèvement confirmé (registre D-0228) : son montant, son jour, la période qu'il vient d'ouvrir
     * (lue après confirmerPremier ou renouveler) et le moyen de paiement. Le premier paiement porte le numéro de
     * l'abonnement, les suivants ce numéro et leur rang (« DICTA-2026-0010-02 »). Une transaction ne se note qu'une fois.
     * Appelé dans la transaction du webhook : deux prélèvements du même abonnement ne se traitent pas au même instant.
     */
    public function noterPaiement(int $id, int $transaction, int $centimes, \DateTimeImmutable $quand, ?string $marque, ?string $finCarte): void
    {
        $ligne = $this->ligne($id) ?? throw new \LogicException("Abonnement Payrexx introuvable\u{00A0}: $id");
        $rang = (int) $this->base->valeur('SELECT COUNT(*) FROM paiement_abonnement WHERE abonnement_id = :a', ['a' => $id]) + 1;
        // Payé au prix réduit d'un code (D-0470) : la facture garde le prix normal, le code et son pourcentage, que
        // l'abonnement efface à la fin de la réduction. Lu avant compterPeriodeReduite et le retour au prix normal.
        /** @var array{prix_normal_centimes: int|string, code: string, pourcent: int|string}|null $remise */
        $remise = $this->base->un(
            "SELECT a.prix_normal_centimes, c.code, IF(a.rythme = 'an', c.an_pourcent, c.mois_pourcent) AS pourcent
             FROM abonnement a JOIN code_promo c ON c.id = a.code_promo_id WHERE a.id = :id AND a.prix_normal_centimes IS NOT NULL",
            ['id' => $id],
        );
        if ($remise !== null && $centimes >= (int) $remise['prix_normal_centimes']) {
            $remise = null;
        }
        // Le premier paiement d'un filleul (docs/plans/2026-12-19_parrainage, D-0536) : la facture garde le prix normal, le
        // code du parrain et la nature du rabais. Sans code de promotion : un abonnement ne porte qu'une réduction.
        /** @var array{prix_normal_centimes: int|string, code: string|null}|null $filleul */
        $filleul = $remise !== null || $rang !== 1 ? null : $this->base->un(
            'SELECT a.prix_normal_centimes, p.code_parrainage AS code FROM abonnement a JOIN artisan p ON p.id = a.parrain_id
             WHERE a.id = :id AND a.prix_normal_centimes IS NOT NULL AND a.code_promo_id IS NULL AND a.deduction_centimes IS NULL',
            ['id' => $id],
        );
        if ($filleul !== null && $centimes >= (int) $filleul['prix_normal_centimes']) {
            $filleul = null;
        }
        // Les mois d'un parrain posés sur cet abonnement passent avant tout : l'abonnement garde l'identifiant d'un code de
        // promotion fini (code_promo_id), qui ferait prendre ce rabais pour une promotion.
        $parrain = $this->prendreLesMoisDuParrain($id, $rang, $centimes, $quand, $remise !== null || $filleul !== null);
        if ($parrain !== null) {
            $remise = null;
            $filleul = null;
        }
        $this->base->ecrire(
            'INSERT IGNORE INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin, marque, fin_carte, formule,
                    prix_normal_centimes, code_promo, remise_pourcent, parrainage, parrainage_mois)
             VALUES (:a, :t, :n, :m, :q, :de, :fi, :ma, :fc, :fo, :pn, :cp, :rp, :pa, :pm)',
            ['a' => $id, 't' => $transaction, 'n' => $rang === 1 ? $ligne['numero'] : sprintf('%s-%02d', $ligne['numero'], $rang), 'm' => $centimes,
             'q' => Dates::versBase($quand), 'de' => $ligne['debut'], 'fi' => $ligne['fin'], 'ma' => $marque, 'fc' => $finCarte,
             // La période que ce paiement ouvre est déjà de Solo (passage programmé, D-0432) : la facture le dit.
             'fo' => $ligne['passage_solo_le'] !== null && $ligne['passage_solo_le'] <= $ligne['debut'] ? 'solo' : null,
             'pn' => $remise !== null ? (int) $remise['prix_normal_centimes'] : ($filleul !== null ? (int) $filleul['prix_normal_centimes'] : ($parrain['normal'] ?? null)),
             'cp' => $remise['code'] ?? $filleul['code'] ?? null,
             'rp' => $remise === null ? null : (int) $remise['pourcent'],
             'pa' => $filleul !== null ? 'filleul' : ($parrain === null ? null : 'parrain'), 'pm' => $parrain['mois'] ?? null],
        );
    }

    /**
     * Ce prélèvement vient d'être payé au prix réduit par les mois d'un parrain (docs/plans/2026-12-19_parrainage, SPEC P6,
     * P8) : ils sont marqués pris ici, dans la transaction du webhook, avant que le prix normal revienne. Deux cas : des
     * mois posés sur cet abonnement (Donnees\DepotParrainages::poser), ou le premier paiement d'un parrain qui s'abonne
     * avec des mois en attente (Compte\Parrainages::reductionEnAttente). Rend le prix normal et le nombre de mois pour
     * la facture, ou null si ce paiement ne doit rien à un parrainage.
     *
     * @return array{normal: int, mois: int}|null
     */
    private function prendreLesMoisDuParrain(int $id, int $rang, int $centimes, \DateTimeImmutable $quand, bool $autreRabais): ?array
    {
        /** @var array{artisan_id: int|string, rythme: string, montant_centimes: int|string, prix_normal_centimes: int|string, parrain_id: int|string|null, code_promo_id: int|string|null, deduction_centimes: int|string|null}|null $ab */
        $ab = $this->base->un(
            'SELECT artisan_id, rythme, montant_centimes, prix_normal_centimes, parrain_id, code_promo_id, deduction_centimes FROM abonnement WHERE id = :id AND prix_normal_centimes IS NOT NULL',
            ['id' => $id],
        );
        if ($ab === null || $centimes >= (int) $ab['prix_normal_centimes']) {
            return null;
        }
        $normal = (int) $ab['prix_normal_centimes'];
        $mois = (int) $this->base->valeur('SELECT COUNT(*) FROM parrainage WHERE pose_abonnement_id = :id AND pris_le IS NULL', ['id' => $id]);
        // Des mois posés ne sont pris que par le prélèvement qu'ils ont réduit : un autre montant (le prix de Solo d'un
        // passage programmé) ne les consomme pas, ils restent dus (revue du 21 décembre 2026).
        if ($mois > 0 && $centimes !== (int) $ab['montant_centimes']) {
            return null;
        }
        if ($mois === 0 && !$autreRabais && $rang === 1 && $ab['parrain_id'] === null && $ab['code_promo_id'] === null && $ab['deduction_centimes'] === null) {
            // Un parrain sans abonnement qui s'abonne : ses mois en attente, les plus anciens d'abord, autant que le rabais en compte.
            $voulus = max(1, intdiv($normal - $centimes, max(1, \OffreGen\Compte\Parrainage::avantage($normal, $ab['rythme']))));
            $mois = $this->base->ecrire(
                "UPDATE parrainage SET pose_abonnement_id = :id
                 WHERE parrain_id = :p AND nature = 'parrain' AND confirme_le IS NOT NULL AND pose_abonnement_id IS NULL AND pris_le IS NULL
                 ORDER BY confirme_le, id LIMIT " . $voulus,
                ['id' => $id, 'p' => (int) $ab['artisan_id']],
            );
        }
        if ($mois === 0) {
            return null;
        }
        $this->base->ecrire('UPDATE parrainage SET pris_le = :q, pris_centimes = :c WHERE pose_abonnement_id = :id AND pris_le IS NULL',
            ['q' => Dates::versBase($quand), 'c' => intdiv($normal - $centimes, $mois), 'id' => $id]);
        return ['normal' => $normal, 'mois' => $mois];
    }

    /**
     * Le premier paiement d'un abonnement pris avec un code est confirmé : le compte a utilisé ce code (une seule fois par
     * compte, registre D-0340). Sans code, rien.
     */
    public function noterCodeUtilise(int $id, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            "INSERT IGNORE INTO code_promo_utilisation (code_promo_id, artisan_id, abonnement_id, utilise_le)
             SELECT code_promo_id, artisan_id, id, :q FROM abonnement WHERE id = :id AND moyen = 'payrexx' AND code_promo_id IS NOT NULL",
            ['q' => Dates::versBase($quand), 'id' => $id],
        );
    }

    /**
     * Le premier paiement d'un abonnement pris avec le code d'un parrain est confirmé (docs/plans/2026-12-19_parrainage,
     * SPEC P2) : le parrainage est écrit, une seule fois par filleul, pour toujours. Sans parrain, rien.
     */
    public function noterParrainage(int $id, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            "INSERT IGNORE INTO parrainage (filleul_id, parrain_id, nature, code, abonnement_id, paye_le)
             SELECT ab.artisan_id, ab.parrain_id, ab.parrain_nature, p.code_parrainage, ab.id, :q
             FROM abonnement ab JOIN artisan p ON p.id = ab.parrain_id
             WHERE ab.id = :id AND ab.moyen = 'payrexx' AND ab.parrain_id IS NOT NULL AND ab.parrain_nature IS NOT NULL",
            ['q' => Dates::versBase($quand), 'id' => $id],
        );
    }

    /**
     * Un prélèvement au prix réduit vient d'être confirmé (codes de promotion, registre D-0318) : il en reste un de moins.
     * Appelé dans la transaction du webhook, une fois par transaction de Payrexx.
     */
    public function compterPeriodeReduite(int $id): void
    {
        $this->base->ecrire("UPDATE abonnement SET reduit_restant = reduit_restant - 1 WHERE id = :id AND moyen = 'payrexx' AND prix_normal_centimes IS NOT NULL AND reduit_restant > 0",
            ['id' => $id]);
    }

    /**
     * L'abonnement dont la réduction est finie et qui attend son prix normal (Paiement\PrixNormalPayrexx), ou null.
     *
     * @return array{id: int, numero: string, payrexx_abonnement_id: int|null, prix_normal_centimes: int}|null
     */
    public function aRamener(int $id): ?array
    {
        /** @var array{id: int, numero: string, payrexx_abonnement_id: int|null, prix_normal_centimes: int}|null */
        return $this->base->un(
            "SELECT id, numero, payrexx_abonnement_id, prix_normal_centimes FROM abonnement
             WHERE id = :id AND moyen = 'payrexx' AND statut = :paye AND prix_normal_centimes IS NOT NULL AND reduit_restant = 0",
            ['id' => $id, 'paye' => Regles::PAYE],
        );
    }

    /** Le prix normal est posé chez Payrexx : la ligne le porte à son tour, la réduction est finie. */
    public function ramenerAuPrixNormal(int $id): void
    {
        $this->base->ecrire("UPDATE abonnement SET montant_centimes = prix_normal_centimes, prix_normal_centimes = NULL WHERE id = :id AND moyen = 'payrexx' AND prix_normal_centimes IS NOT NULL AND reduit_restant = 0",
            ['id' => $id]);
    }

    /**
     * Prélèvement refusé (SPEC B3) : la date du premier refus reste ; les tentatives suivantes de Payrexx ne rallongent
     * pas le délai d'Équipe.
     *
     * @return bool vrai au premier refus de la période : c'est lui, et lui seul, qui avertit le client (registre D-0268)
     */
    public function refuser(int $id, \DateTimeImmutable $quand): bool
    {
        $premier = $this->base->ecrire(
            "UPDATE abonnement SET refuse_le = :q, nouvelle_le = :q2 WHERE id = :id AND statut = :paye AND moyen = 'payrexx' AND refuse_le IS NULL",
            ['q' => Dates::versBase($quand), 'q2' => Dates::versBase($quand), 'id' => $id, 'paye' => Regles::PAYE],
        ) === 1;
        if (!$premier) {
            $this->base->ecrire("UPDATE abonnement SET nouvelle_le = :q WHERE id = :id AND statut = :paye AND moyen = 'payrexx'",
                ['q' => Dates::versBase($quand), 'id' => $id, 'paye' => Regles::PAYE]);
        }
        return $premier;
    }

    /**
     * Le statut de l'abonnement chez Payrexx (active, overdue, failed, cancelled, in_notice).
     *
     * @return bool vrai si le statut change : entre « Arrêter le renouvellement » et le webhook de Payrexx qui le suit, un
     *              seul des deux note l'arrêt, et lui seul écrit au client (registre D-0268)
     */
    public function noterStatut(int $id, string $statut, \DateTimeImmutable $quand): bool
    {
        $court = substr($statut, 0, 12);
        $change = $this->base->ecrire(
            "UPDATE abonnement SET payrexx_statut = :s, nouvelle_le = :q WHERE id = :id AND moyen = 'payrexx' AND (payrexx_statut IS NULL OR payrexx_statut <> :s2)",
            ['s' => $court, 's2' => $court, 'q' => Dates::versBase($quand), 'id' => $id],
        ) === 1;
        if (!$change) {
            $this->base->ecrire("UPDATE abonnement SET nouvelle_le = :q WHERE id = :id AND moyen = 'payrexx'", ['q' => Dates::versBase($quand), 'id' => $id]);
        }
        return $change;
    }

    /**
     * Les autres abonnements Payrexx payés du même compte, que celui-ci remplace (Paiement\ReprisePayrexx, registre
     * D-0270) : encore prélevables chez Payrexx, ou restés sur un refus.
     *
     * @return list<array{id: int, numero: string, payrexx_abonnement_id: int|null, payrexx_statut: string|null}>
     */
    public function aRemplacer(int $id): array
    {
        /** @var list<array{id: int, numero: string, payrexx_abonnement_id: int|null, payrexx_statut: string|null}> */
        return $this->base->lire(
            "SELECT autre.id, autre.numero, autre.payrexx_abonnement_id, autre.payrexx_statut
             FROM abonnement nouveau JOIN abonnement autre ON autre.artisan_id = nouveau.artisan_id AND autre.id <> nouveau.id
             WHERE nouveau.id = :id AND nouveau.moyen = 'payrexx' AND autre.moyen = 'payrexx' AND autre.statut = :paye
               AND (autre.refuse_le IS NOT NULL OR autre.payrexx_statut IS NULL OR autre.payrexx_statut NOT IN ('in_notice', 'cancelled', 'failed'))
             ORDER BY autre.id",
            ['id' => $id, 'paye' => Regles::PAYE],
        );
    }

    /** Cet abonnement est remplacé par un autre du même compte : plus de prélèvement, plus de refus en cours. */
    public function remplacer(int $id, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire("UPDATE abonnement SET payrexx_statut = 'cancelled', refuse_le = NULL, nouvelle_le = :q WHERE id = :id AND moyen = 'payrexx'",
            ['q' => Dates::versBase($quand), 'id' => $id]);
    }

    /**
     * Ce qu'il faut pour écrire au titulaire d'un abonnement (Compte\AvisAbonnement, registre D-0268).
     *
     * @return array{id: int, artisan_id: int, courriel: string, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, refuse_le: string|null, prix_normal_centimes: int|null, reduit_restant: int, deduction_centimes: int|null, jeton_marque: string|null, jeton_fin_carte: string|null}|null
     */
    public function pourAvis(int $id): ?array
    {
        /** @var array{id: int, artisan_id: int, courriel: string, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, refuse_le: string|null, prix_normal_centimes: int|null, reduit_restant: int, deduction_centimes: int|null, jeton_marque: string|null, jeton_fin_carte: string|null}|null */
        return $this->base->un(
            "SELECT ab.id, ab.artisan_id, a.courriel, ab.numero, ab.formule, ab.rythme, ab.montant_centimes, ab.fin, ab.refuse_le,
                    ab.prix_normal_centimes, ab.reduit_restant, ab.deduction_centimes, ab.jeton_marque, ab.jeton_fin_carte
             FROM abonnement ab JOIN artisan a ON a.id = ab.artisan_id WHERE ab.id = :id AND ab.moyen = 'payrexx'",
            ['id' => $id],
        );
    }

    /**
     * La facture du prélèvement que porte cette transaction (paiement_abonnement), avec la formule et le rythme de
     * l'abonnement : de quoi rendre son PDF (FactureAbonnement::pdfPayee).
     *
     * @return array{id: int, numero: string, montant_centimes: int, paye_le: string, debut: string, fin: string, marque: string|null, fin_carte: string|null, formule: string, rythme: string}|null
     */
    public function paiementDe(int $abonnementId, int $transaction): ?array
    {
        /** @var array{id: int, numero: string, montant_centimes: int, paye_le: string, debut: string, fin: string, marque: string|null, fin_carte: string|null, formule: string, rythme: string, deduction_centimes: int|null, deduction_jours: int|null, premier: int, prix_normal_centimes: int|null, code_promo: string|null, remise_pourcent: int|null}|null */
        return $this->base->un(
            'SELECT p.id, p.numero, p.montant_centimes, p.paye_le, p.debut, p.fin, p.marque, p.fin_carte, COALESCE(p.formule, a.formule) AS formule, a.rythme, a.deduction_centimes, a.deduction_jours,
                    p.prix_normal_centimes, p.code_promo, p.remise_pourcent, p.parrainage, p.parrainage_mois,
                    p.id = (SELECT MIN(p2.id) FROM paiement_abonnement p2 WHERE p2.abonnement_id = p.abonnement_id) AS premier
             FROM paiement_abonnement p JOIN abonnement a ON a.id = p.abonnement_id WHERE p.abonnement_id = :a AND p.transaction_id = :t',
            ['a' => $abonnementId, 't' => $transaction],
        );
    }

    /**
     * Le moyen de paiement enregistré chez Payrexx (registre D-0399) : la transaction « authorized » que Dicta prélève
     * ensuite. Un nouvel enregistrement (changement de moyen) remplace l'ancien.
     */
    public function noterJeton(int $id, int $jeton, ?string $marque, ?string $finCarte, \DateTimeImmutable $quand): void
    {
        // jeton_le (D-0410) : un nouveau moyen ouvre une nouvelle série d'essais ; le même moyen renvoyé ne la rouvre pas.
        // jeton_le d'abord : MariaDB lit les colonnes déjà modifiées par les affectations de gauche.
        $this->base->ecrire("UPDATE abonnement SET jeton_le = IF(payrexx_jeton <=> :j2, jeton_le, :q), payrexx_jeton = :j, jeton_marque = :m,
                jeton_fin_carte = :f WHERE id = :id AND moyen = 'payrexx'",
            ['j' => $jeton, 'j2' => $jeton, 'm' => $marque, 'f' => $finCarte, 'q' => Dates::versBase($quand), 'id' => $id]);
    }

    /** Un essai parti dont Payrexx n'a pas encore donné l'issue : Dicta le relit (D-0418). */
    public const EN_ATTENTE = ['demande', 'waiting', 'processing', 'initiated', 'authorized', 'reserved', 'uncaptured'];

    /** Un essai en attente depuis plus de 3 jours : Xavier est alerté une fois, l'essai bloque jusqu'à ce qu'il tranche. */
    public const ATTENTE_LONGUE = 'attente_longue';

    /**
     * Les statuts d'un essai qui empêchent le suivant (D-0426) : payé (confirmé, remboursé, contesté), en attente chez
     * Payrexx, ou appel sans réponse pas encore cherché (« erreur ») : l'argent a peut-être été pris. Tout autre statut
     * est un échec sans argent (support de Payrexx, 16 décembre : tout ce qui n'est pas « confirmed » a échoué), y compris
     * « introuvable » (appel sans réponse, rien trouvé chez Payrexx).
     */
    public const ESSAIS_BLOQUANTS = ['confirmed', 'refunded', 'partially-refunded', 'refundpending', 'chargeback', 'erreur', self::ATTENTE_LONGUE,
        'demande', 'waiting', 'processing', 'initiated', 'authorized', 'reserved', 'uncaptured'];

    /** L'essai dont l'appel est resté sans réponse sûre : à chercher chez Payrexx avant tout autre essai. */
    public const ESSAI_A_VERIFIER = 'erreur';

    /** La ligne qui clôt une série d'essais : plus rien ne part sur ce moyen pour cette échéance. */
    public const ESSAIS_CLOS = 'abandonne';

    /**
     * Les abonnements à prélever (registres D-0399, D-0410) : payés, avec un moyen enregistré, sans arrêt, arrivés à leur
     * échéance (fin, jour de Zurich), dont l'échéance n'est ni payée ni en cours chez Payrexx. Un essai refusé ou en
     * erreur laisse partir le suivant : $premierDelai après le premier essai, $delai après chacun des autres. Un nouveau
     * moyen de paiement ouvre une nouvelle série, tout de suite. $seul : un abonnement.
     *
     * Une échéance dont un essai a été confirmé (ou remboursé, contesté) ne se redemande jamais : ce statut bloque, et le
     * webhook confirmé fait avancer la période.
     *
     * rang : le dernier rang d'essai de l'échéance ; essais : les essais de la série en cours (moyen actuel).
     *
     * @return list<array{id: int, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, payrexx_jeton: int, rang: int, essais: int}>
     */
    public function aPrelever(\DateTimeImmutable $maintenant, ?int $seul = null, string $premierDelai = '12 hours', string $delai = '24 hours'): array
    {
        $bloquants = "'" . implode("', '", self::ESSAIS_BLOQUANTS) . "'";
        // D-0431 : rien avant la fin de la garantie, comptée depuis le premier paiement (paye_le), sauf sur le site de test.
        $garantie = $this->finDeLaGarantie(Dates::versBase($maintenant)) === null ? null
            : Dates::versBase($maintenant->modify('-' . self::GARANTIE_JOURS . ' days'));
        $serie = "FROM prelevement p WHERE p.abonnement_id = ab.id AND p.echeance = ab.fin AND p.statut <> '" . self::ESSAIS_CLOS . "'
                  AND (ab.jeton_le IS NULL OR p.demande_le >= ab.jeton_le)";
        /** @var list<array{id: int, numero: string, formule: string, rythme: string, montant_centimes: int, fin: string, payrexx_jeton: int, passage_solo_le: string|null, rang: int|string, essais: int|string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT x.id, x.numero, x.formule, x.rythme, x.montant_centimes, x.fin, x.payrexx_jeton, x.passage_solo_le, x.rang, x.essais FROM (
               SELECT ab.id, ab.numero, ab.formule, ab.rythme, ab.montant_centimes, ab.fin, ab.payrexx_jeton, ab.passage_solo_le,
                 (SELECT COALESCE(MAX(p.tentative), 0) FROM prelevement p WHERE p.abonnement_id = ab.id AND p.echeance = ab.fin) AS rang,
                 (SELECT COUNT(*) $serie) AS essais,
                 (SELECT MAX(p.demande_le) $serie) AS dernier
               FROM abonnement ab
               WHERE ab.moyen = 'payrexx' AND ab.statut = :paye AND ab.payrexx_jeton IS NOT NULL
                 AND (ab.payrexx_statut IS NULL OR ab.payrexx_statut NOT IN ('in_notice', 'cancelled', 'failed'))
                 AND ab.fin <= :jour AND (:seul IS NULL OR ab.id = :seul2)
                 AND (:garantie IS NULL OR ab.paye_le IS NULL OR ab.paye_le <= :garantie2)
                 AND NOT EXISTS (SELECT 1 FROM prelevement p WHERE p.abonnement_id = ab.id AND p.echeance = ab.fin
                   AND (p.statut IN ($bloquants)
                     OR (p.statut = '" . self::ESSAIS_CLOS . "' AND (ab.jeton_le IS NULL OR p.demande_le >= ab.jeton_le))))
             ) x
             WHERE x.essais = 0 OR (x.essais = 1 AND x.dernier <= :apres1) OR (x.essais >= 2 AND x.dernier <= :apres2)
             ORDER BY x.id",
            ['paye' => Regles::PAYE, 'jour' => Regles::jour($maintenant)->modify('+' . $this->avanceJours() . ' days')->format('Y-m-d'), 'seul' => $seul, 'seul2' => $seul,
                'garantie' => $garantie, 'garantie2' => $garantie,
                'apres1' => Dates::versBase($maintenant->modify("-$premierDelai")), 'apres2' => Dates::versBase($maintenant->modify("-$delai"))],
        );
        // Passage à Solo à cette échéance (D-0432) : prélevé au prix de Solo, sous le nom de Solo.
        return array_map(static fn (array $l): array => ['rang' => (int) $l['rang'], 'essais' => (int) $l['essais'],
            'montant_centimes' => self::montantDu($l), 'formule' => self::passeASolo($l) ? 'solo' : $l['formule']] + $l, $lignes);
    }

    /**
     * Clôt la série d'essais d'une échéance (D-0410) : une ligne « abandonne » au rang suivant, écrite une fois. Vrai si
     * elle vient d'être écrite (Xavier est alerté une fois).
     */
    public function cloreEssais(int $abonnementId, string $echeance, int $centimes, int $rang, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            "INSERT IGNORE INTO prelevement (abonnement_id, echeance, tentative, montant_centimes, statut, demande_le) VALUES (:a, :e, :r, :m, :s, :q)",
            ['a' => $abonnementId, 'e' => $echeance, 'r' => $rang, 'm' => $centimes, 's' => self::ESSAIS_CLOS, 'q' => Dates::versBase($quand)],
        ) === 1;
    }

    /**
     * Réserve un essai de prélèvement AVANT l'appel à Payrexx : la clé unique (abonnement, échéance, rang) refuse un
     * second essai du même rang. L'identifiant de la réservation, ou null si cet essai a déjà la sienne.
     */
    public function reserverPrelevement(int $abonnementId, string $echeance, int $centimes, \DateTimeImmutable $quand, int $tentative = 1): ?int
    {
        $ecrit = $this->base->ecrire(
            "INSERT IGNORE INTO prelevement (abonnement_id, echeance, tentative, montant_centimes, statut, demande_le) VALUES (:a, :e, :r, :m, 'demande', :q)",
            ['a' => $abonnementId, 'e' => $echeance, 'r' => $tentative, 'm' => $centimes, 'q' => Dates::versBase($quand)],
        );
        if ($ecrit !== 1) {
            return null;
        }
        $id = $this->base->valeur('SELECT id FROM prelevement WHERE abonnement_id = :a AND echeance = :e AND tentative = :r',
            ['a' => $abonnementId, 'e' => $echeance, 'r' => $tentative]);
        return $id === null ? null : (int) $id;
    }

    /**
     * Les essais restés sans réponse sûre de Payrexx et pas encore cherchés chez lui ($seul : un abonnement).
     *
     * @return list<array{id: int, abonnement_id: int, numero: string, montant_centimes: int, demande_le: string, relu_le: string|null}>
     */
    public function essaisAVerifier(?int $seul = null): array
    {
        /** @var list<array{id: int|string, abonnement_id: int|string, numero: string, montant_centimes: int|string, demande_le: string, relu_le: string|null}> $lignes */
        $lignes = $this->base->lire(
            'SELECT p.id, p.abonnement_id, ab.numero, p.montant_centimes, p.demande_le, p.relu_le FROM prelevement p JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.statut = :s AND p.transaction_id IS NULL AND (:seul IS NULL OR p.abonnement_id = :seul2) ORDER BY p.id',
            ['s' => self::ESSAI_A_VERIFIER, 'seul' => $seul, 'seul2' => $seul],
        );
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'abonnement_id' => (int) $l['abonnement_id'], 'numero' => $l['numero'],
            'montant_centimes' => (int) $l['montant_centimes'], 'demande_le' => $l['demande_le'], 'relu_le' => $l['relu_le']], $lignes);
    }

    /** Vrai si cette transaction de Payrexx est déjà rattachée à un essai. */
    public function transactionDUnEssai(int $transaction): bool
    {
        return $this->base->valeur('SELECT 1 FROM prelevement WHERE transaction_id = :t', ['t' => $transaction]) !== false;
    }

    /** L'échéance (Y-m-d) de l'essai de Dicta qui porte cette transaction, ou null : elle ne vient pas d'un essai. */
    public function echeanceDUnEssai(int $transaction): ?string
    {
        $echeance = $this->base->valeur('SELECT echeance FROM prelevement WHERE transaction_id = :t ORDER BY id DESC LIMIT 1', ['t' => $transaction]);
        return $echeance === false || $echeance === null ? null : (string) $echeance;
    }

    /**
     * Ce que la recherche chez Payrexx a donné pour un essai sans réponse : la transaction retrouvée et son statut, ou
     * « introuvable ». Écrit une fois : seul un essai encore « erreur » change.
     */
    public function noterRecherche(int $prelevementId, ?int $transaction, string $statut, string $detail, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            "UPDATE prelevement SET transaction_id = :t, statut = :s, detail = LEFT(CONCAT_WS(' ; ', detail, :d), 255), repondu_le = :q
             WHERE id = :id AND statut = :avant AND transaction_id IS NULL",
            ['t' => $transaction, 's' => substr($statut, 0, 16), 'd' => $detail, 'q' => Dates::versBase($quand), 'id' => $prelevementId,
                'avant' => self::ESSAI_A_VERIFIER],
        ) === 1;
    }

    /**
     * Les essais de l'échéance en cours d'un abonnement, pour la fiche (D-0415), et la date du moyen enregistré.
     *
     * @return array{jeton_le: string|null, essais: list<array{tentative: int, statut: string, demande_le: string}>}
     */
    public function essaisDeLEcheance(int $abonnementId): array
    {
        $jetonLe = $this->base->valeur('SELECT jeton_le FROM abonnement WHERE id = :id', ['id' => $abonnementId]);
        /** @var list<array{tentative: int|string, statut: string, demande_le: string}> $lignes */
        $lignes = $this->base->lire(
            'SELECT p.tentative, p.statut, p.demande_le FROM prelevement p JOIN abonnement ab ON ab.id = p.abonnement_id AND p.echeance = ab.fin
             WHERE p.abonnement_id = :id ORDER BY p.tentative',
            ['id' => $abonnementId],
        );
        return ['jeton_le' => is_string($jetonLe) ? $jetonLe : null,
            'essais' => array_map(static fn (array $l): array => ['tentative' => (int) $l['tentative'], 'statut' => $l['statut'], 'demande_le' => $l['demande_le']], $lignes)];
    }

    /** La réponse de Payrexx à un prélèvement : la transaction créée et son statut, ou l'erreur. */
    public function noterPrelevement(int $prelevementId, ?int $transaction, string $statut, ?string $detail, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('UPDATE prelevement SET transaction_id = :t, statut = :s, detail = :d, repondu_le = :q WHERE id = :id',
            ['t' => $transaction, 's' => substr($statut, 0, 16), 'd' => $detail === null ? null : mb_substr($detail, 0, 255), 'q' => Dates::versBase($quand), 'id' => $prelevementId]);
    }

    /** Le webhook (ou la relecture) d'une transaction de prélèvement : son statut final. */
    public function issuePrelevement(int $transaction, string $statut, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('UPDATE prelevement SET statut = :s, repondu_le = :q WHERE transaction_id = :t',
            ['s' => substr($statut, 0, 16), 'q' => Dates::versBase($quand), 't' => $transaction]);
    }

    /**
     * Les prélèvements partis depuis une minute au moins, sans issue connue, des trois derniers jours : le webhook
     * tarde ou s'est perdu, Dicta relit la transaction quand sa lecture est due (PrelevementPayrexx::lectureDue).
     *
     * @return list<array{id: int, transaction_id: int, numero: string, demande_le: string, relu_le: string|null}>
     */
    public function prelevementsSansIssue(\DateTimeImmutable $maintenant): array
    {
        /** @var list<array{id: int, transaction_id: int, numero: string, demande_le: string, relu_le: string|null}> */
        return $this->base->lire(
            "SELECT p.id, p.transaction_id, ab.numero, p.demande_le, p.relu_le FROM prelevement p JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.transaction_id IS NOT NULL AND p.statut IN ('" . implode("', '", self::EN_ATTENTE) . "')
               AND p.demande_le <= :avant AND p.demande_le >= :depuis ORDER BY p.id",
            ['avant' => Dates::versBase($maintenant->modify('-1 minute')), 'depuis' => Dates::versBase($maintenant->modify('-3 days'))],
        );
    }

    /**
     * Les essais encore en attente au bout de 3 jours (D-0426), transaction connue ou non : chacun passe à
     * « attente_longue », une seule fois. Ceux qui viennent d'y passer, pour l'alerte.
     *
     * @return list<array{id: int, numero: string, echeance: string, transaction_id: int|null}>
     */
    public function attentesLongues(\DateTimeImmutable $maintenant): array
    {
        /** @var list<array{id: int|string, numero: string, echeance: string, transaction_id: int|string|null}> $lignes */
        $lignes = $this->base->lire(
            "SELECT p.id, ab.numero, p.echeance, p.transaction_id FROM prelevement p JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.statut IN ('" . implode("', '", self::EN_ATTENTE) . "') AND p.demande_le < :avant ORDER BY p.id",
            ['avant' => Dates::versBase($maintenant->modify('-3 days'))],
        );
        $passes = [];
        foreach ($lignes as $l) {
            $ecrit = $this->base->ecrire("UPDATE prelevement SET statut = :s WHERE id = :id AND statut IN ('" . implode("', '", self::EN_ATTENTE) . "')",
                ['s' => self::ATTENTE_LONGUE, 'id' => (int) $l['id']]);
            if ($ecrit === 1) {
                $passes[] = ['id' => (int) $l['id'], 'numero' => $l['numero'], 'echeance' => $l['echeance'],
                    'transaction_id' => $l['transaction_id'] === null ? null : (int) $l['transaction_id']];
            }
        }
        return $passes;
    }

    /** Vrai si un essai de cet abonnement attend encore l'issue de Payrexx. */
    public function essaiEnAttente(int $abonnementId): bool
    {
        return $this->base->valeur("SELECT 1 FROM prelevement WHERE abonnement_id = :a AND statut IN ('" . implode("', '", self::EN_ATTENTE) . "')",
            ['a' => $abonnementId]) !== false;
    }

    /** La lecture d'un essai chez Payrexx, notée avant l'appel : la suivante attend son heure, même si celle-ci échoue. */
    public function noterLecture(int $prelevementId, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('UPDATE prelevement SET relu_le = :q WHERE id = :id', ['q' => Dates::versBase($quand), 'id' => $prelevementId]);
    }

    /**
     * Site de test seulement (« Prélever maintenant ») : l'échéance de l'abonnement passe à aujourd'hui, pour que le
     * prélèvement suivant parte sans attendre. Faux si l'abonnement n'est pas prélevable.
     */
    public function echeanceAujourdhui(int $id, \DateTimeImmutable $maintenant): bool
    {
        $jour = Regles::jour($maintenant)->format('Y-m-d');
        return $this->base->ecrire(
            "UPDATE abonnement SET fin = :j WHERE id = :id AND moyen = 'payrexx' AND statut = :paye AND payrexx_jeton IS NOT NULL AND fin > :j2
               AND debut <= :j3",
            ['j' => $jour, 'j2' => $jour, 'j3' => $jour, 'id' => $id, 'paye' => Regles::PAYE],
        ) === 1 || (bool) $this->base->valeur("SELECT 1 FROM abonnement WHERE id = :id AND fin = :j AND payrexx_jeton IS NOT NULL", ['id' => $id, 'j' => $jour]);
    }

    /**
     * Les prélèvements confirmés d'un abonnement, pour l'administration (remboursement, registre D-0401).
     *
     * @return list<array{id: int, numero: string, montant_centimes: int, paye_le: string, transaction_id: int, marque: string|null, fin_carte: string|null, rembourse_centimes: int|null, rembourse_le: string|null, rembourse_demande_le: string|null}>
     */
    public function paiements(int $abonnementId): array
    {
        /** @var list<array{id: int, numero: string, montant_centimes: int, paye_le: string, transaction_id: int, marque: string|null, fin_carte: string|null, rembourse_centimes: int|null, rembourse_le: string|null, rembourse_demande_le: string|null}> */
        return $this->base->lire(
            'SELECT id, numero, montant_centimes, paye_le, transaction_id, marque, fin_carte, rembourse_centimes, rembourse_le, rembourse_demande_le FROM paiement_abonnement WHERE abonnement_id = :a ORDER BY id DESC',
            ['a' => $abonnementId],
        );
    }

    /**
     * Un prélèvement à rembourser : sa transaction, son montant, le compte.
     *
     * @return array{id: int, numero: string, montant_centimes: int, transaction_id: int, rembourse_le: string|null, rembourse_demande_le: string|null, abonnement_id: int, artisan_id: int}|null
     */
    public function paiementARembourser(int $paiementId): ?array
    {
        /** @var array{id: int, numero: string, montant_centimes: int, transaction_id: int, rembourse_le: string|null, rembourse_demande_le: string|null, abonnement_id: int, artisan_id: int}|null */
        return $this->base->un(
            "SELECT p.id, p.numero, p.montant_centimes, p.transaction_id, p.rembourse_le, p.rembourse_demande_le, p.abonnement_id, ab.artisan_id
             FROM paiement_abonnement p JOIN abonnement ab ON ab.id = p.abonnement_id WHERE p.id = :id AND ab.moyen = 'payrexx'",
            ['id' => $paiementId],
        );
    }

    /**
     * Réserve le remboursement AVANT l'appel à Payrexx (D-0407) : une seule écriture passe, même avec deux clics ou deux
     * onglets. Faux si le paiement est déjà remboursé ou si une demande est en cours.
     */
    public function reserverRemboursement(int $paiementId, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire('UPDATE paiement_abonnement SET rembourse_demande_le = :q WHERE id = :id AND rembourse_le IS NULL AND rembourse_demande_le IS NULL',
            ['q' => Dates::versBase($quand), 'id' => $paiementId]) === 1;
    }

    /** Payrexx a refusé le remboursement : rien n'est parti, la réservation tombe. */
    public function libererRemboursement(int $paiementId): void
    {
        $this->base->ecrire('UPDATE paiement_abonnement SET rembourse_demande_le = NULL WHERE id = :id AND rembourse_le IS NULL', ['id' => $paiementId]);
    }

    /** Le remboursement est accepté par Payrexx : noté une fois. Faux s'il l'était déjà. */
    public function noterRemboursement(int $paiementId, int $centimes, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire('UPDATE paiement_abonnement SET rembourse_centimes = :c, rembourse_le = :q WHERE id = :id AND rembourse_le IS NULL',
            ['c' => $centimes, 'q' => Dates::versBase($quand), 'id' => $paiementId]) === 1;
    }

    /** La page de paiement créée pour cet abonnement (Payrexx::creerPage). */
    public function noterPage(int $id, int $pageId): void
    {
        $this->base->ecrire("UPDATE abonnement SET payrexx_page_id = :p WHERE id = :id AND moyen = 'payrexx'", ['p' => $pageId, 'id' => $id]);
    }

    /** Dicta a questionné l'API de Payrexx (SPEC B4) : pas d'autre question dans l'heure. */
    public function noterVerification(int $id, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire("UPDATE abonnement SET verifie_le = :q WHERE id = :id AND moyen = 'payrexx'", ['q' => Dates::versBase($quand), 'id' => $id]);
    }

    /**
     * « Ouvrir la dictée jusqu'au » (SPEC D2) : passe avant tout blocage pour paiement, jusqu'à ce jour compris ; null
     * retire la dérogation. Ouvrir efface « Fermer la dictée ». Faux si le compte n'existe pas.
     */
    public function ouvrirDictee(int $artisanId, ?string $jusquAu): bool
    {
        return $this->base->ecrire('UPDATE artisan SET dictee_ouverte_jusqu_au = :j, dictee_fermee_le = NULL WHERE id = :a',
            ['j' => $jusquAu, 'a' => $artisanId]) === 1 || $this->base->valeur('SELECT 1 FROM artisan WHERE id = :a', ['a' => $artisanId]) !== null;
    }

    /** « Fermer la dictée » (SPEC D2), ou la rouvrir ($quand null). Fermer efface une ouverture en cours. */
    public function fermerDictee(int $artisanId, ?\DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire('UPDATE artisan SET dictee_fermee_le = :q, dictee_ouverte_jusqu_au = NULL WHERE id = :a',
            ['q' => $quand === null ? null : Dates::versBase($quand), 'a' => $artisanId]) === 1 || $this->base->valeur('SELECT 1 FROM artisan WHERE id = :a', ['a' => $artisanId]) !== null;
    }

    /** L'interrupteur « Payrexx en panne » (SPEC D2) : allumé, aucun refus de prélèvement ne bloque. */
    public function panne(): bool
    {
        return (bool) $this->base->valeur("SELECT allume FROM interrupteur WHERE nom = 'payrexx_panne'");
    }

    public function allumerPanne(bool $allume, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire("UPDATE interrupteur SET allume = :a, change_le = :q WHERE nom = 'payrexx_panne'", ['a' => $allume ? 1 : 0, 'q' => Dates::versBase($quand)]);
    }

    /**
     * Une alerte de plus pour cette sorte (SPEC F) : le nombre de cas à dire si un courriel part maintenant (le dernier
     * date d'une heure ou plus), null sinon (le cas est compté pour le courriel suivant).
     */
    public function compterAlerte(string $sorte, \DateTimeImmutable $maintenant): ?int
    {
        return $this->base->transaction(function () use ($sorte, $maintenant): ?int {
            $this->base->ecrire('INSERT IGNORE INTO alerte_payrexx (sorte, envoyee_le, cas) VALUES (:s, NULL, 0)', ['s' => $sorte]);
            /** @var array{envoyee_le: string|null, cas: int|string}|null $ligne */
            $ligne = $this->base->un('SELECT envoyee_le, cas FROM alerte_payrexx WHERE sorte = :s FOR UPDATE', ['s' => $sorte]);
            $cas = (int) ($ligne['cas'] ?? 0) + 1;
            $derniere = $ligne['envoyee_le'] ?? null;
            if ($derniere !== null && Dates::depuisBase($derniere) > $maintenant->modify('-1 hour')) {
                $this->base->ecrire('UPDATE alerte_payrexx SET cas = :c WHERE sorte = :s', ['c' => $cas, 's' => $sorte]);
                return null;
            }
            $this->base->ecrire('UPDATE alerte_payrexx SET cas = 0, envoyee_le = :q WHERE sorte = :s', ['q' => Dates::versBase($maintenant), 's' => $sorte]);
            return $cas;
        });
    }

    /** @return LignePayrexx|null */
    private function ligne(int $id): ?array
    {
        /** @var LignePayrexx|null */
        return $this->base->un('SELECT ' . self::COLONNES . " FROM abonnement WHERE id = :id AND moyen = 'payrexx'", ['id' => $id]);
    }
}
