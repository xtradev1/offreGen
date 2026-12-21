<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Parrainage;

/**
 * Les codes de parrainage et les parrainages (docs/plans/2026-12-19_parrainage, registre D-0506, D-0526 à D-0528).
 * Un parrainage relie deux comptes : ce dépôt est transverse, comme DepotPayrexx et DepotCodesPromo. Chaque méthode
 * prend le compte qui demande ; ce qu'elle rend d'un autre compte se limite au nom de son entreprise (SPEC P12).
 *
 * Le mois d'un parrain passe par trois états : acquis (confirme_le), posé sur un de ses abonnements
 * (pose_abonnement_id : le prochain prélèvement de cet abonnement est réduit), pris (pris_le, écrit par
 * DepotPayrexx::noterPaiement dans la transaction du webhook qui confirme ce prélèvement).
 *
 * @phpstan-type Titulaire array{artisan_id: int, entreprise: string, nature: 'parrain'|'commercial', arrete: bool}
 */
final class DepotParrainages
{
    /** Les jours après l'échéance au bout desquels un abonnement non renouvelé ne se prélèvera plus (huit essais au plus). */
    private const MORT_APRES_JOURS = 30;

    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Le code du compte, créé à sa première lecture : six caractères tirés au sort, jamais le nom d'un code de
     * promotion, jamais celui d'un autre compte (index unique : le perdant d'un tirage en double retire).
     */
    public function codeDe(int $artisanId): string
    {
        for ($essai = 1; ; $essai++) {
            $code = $this->base->valeur('SELECT code_parrainage FROM artisan WHERE id = :id', ['id' => $artisanId]);
            if (is_string($code) && $code !== '') {
                return $code;
            }
            if ($essai > 6) {
                throw new \LogicException("Code de parrainage impossible à créer pour le compte $artisanId.");
            }
            $tire = Parrainage::tirer();
            if ((int) $this->base->valeur('SELECT COUNT(*) FROM code_promo WHERE code = :c', ['c' => $tire]) > 0) {
                continue;
            }
            try {
                $this->base->ecrire('UPDATE artisan SET code_parrainage = :c WHERE id = :id AND code_parrainage IS NULL', ['c' => $tire, 'id' => $artisanId]);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) !== 1062 || $essai >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Le compte qui porte ce code. Sa nature se lit au moment de la saisie : un commercial de l'équipe, ou un parrain.
     * Un compte de démonstration n'a pas de code ; celui d'un compte fermé ne vaut plus (revue du 21 décembre 2026).
     *
     * @return Titulaire|null
     */
    public function parCode(string $code): ?array
    {
        if (!Parrainage::forme($code)) {
            return null;
        }
        /** @var array{id: int, entreprise: string, role: string|null, code_parrainage_arrete_le: string|null}|null $ligne */
        $ligne = $this->base->un('SELECT id, entreprise, role, code_parrainage_arrete_le FROM artisan WHERE code_parrainage = :c AND demo = 0 AND ferme_le IS NULL', ['c' => $code]);
        if ($ligne === null) {
            return null;
        }
        return ['artisan_id' => (int) $ligne['id'], 'entreprise' => $ligne['entreprise'],
            'nature' => $ligne['role'] === 'commercial' ? Parrainage::COMMERCIAL : Parrainage::PARRAIN, 'arrete' => $ligne['code_parrainage_arrete_le'] !== null];
    }

    /** Un code vient d'être refusé comme non valable à ce compte, depuis cette empreinte d'adresse IP (SPEC P13). */
    public function noterEssaiRefuse(int $artisanId, string $empreinteIp, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('INSERT INTO parrainage_essai (artisan_id, ip, quand) VALUES (:a, :ip, :q)',
            ['a' => $artisanId, 'ip' => $empreinteIp, 'q' => Dates::versBase($quand)]);
    }

    /**
     * Efface les essais de plus de deux jours : la fenêtre du frein est d'une heure et l'empreinte change chaque jour,
     * une ligne plus vieille ne sert plus. Appelé par la tâche de chaque minute (bin/prelever). Le nombre de lignes effacées.
     */
    public function purgerEssais(\DateTimeImmutable $maintenant): int
    {
        return $this->base->ecrire('DELETE FROM parrainage_essai WHERE quand < :vieux', ['vieux' => Dates::versBase($maintenant->modify('-2 days'))]);
    }

    /** Vrai si un compte porte déjà ce code, démonstration et code arrêté compris : un code de promotion ne prend pas ce nom. */
    public function codePris(string $code): bool
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM artisan WHERE code_parrainage = :c', ['c' => $code]) > 0;
    }

    /** Les mois de parrainage posés sur cet abonnement et pas encore pris : sa réduction en cours vient d'eux. */
    public function moisPosesSur(int $abonnementId): int
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM parrainage WHERE pose_abonnement_id = :id AND pris_le IS NULL', ['id' => $abonnementId]);
    }

    /**
     * Les codes refusés depuis $depuis : par ce compte, et depuis cette empreinte d'adresse IP tous comptes confondus.
     *
     * @return array{compte: int, adresse: int}
     */
    public function essaisRefuses(int $artisanId, string $empreinteIp, \DateTimeImmutable $depuis): array
    {
        $q = Dates::versBase($depuis);
        return [
            'compte' => (int) $this->base->valeur('SELECT COUNT(*) FROM parrainage_essai WHERE artisan_id = :a AND quand >= :q', ['a' => $artisanId, 'q' => $q]),
            'adresse' => (int) $this->base->valeur('SELECT COUNT(*) FROM parrainage_essai WHERE ip = :ip AND quand >= :q', ['ip' => $empreinteIp, 'q' => $q]),
        ];
    }

    /** Vrai si le compte n'a jamais payé d'abonnement : lui seul peut être filleul (SPEC P2). */
    public function jamaisPaye(int $artisanId): bool
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM abonnement WHERE artisan_id = :a AND paye_le IS NOT NULL', ['a' => $artisanId]) === 0;
    }

    /** Le commercial qui a amené ce compte (artisan.apporte_par), ou null : son code est le seul que ce compte prend. */
    public function commercialDe(int $artisanId): ?int
    {
        $id = $this->base->valeur(
            "SELECT c.id FROM artisan a JOIN artisan c ON c.id = a.apporte_par WHERE a.id = :a AND c.role = 'commercial'",
            ['a' => $artisanId],
        );
        // Base::valeur rend false quand aucune ligne ne répond.
        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Les parrains, pour l'administration (D-0529, maquette validée le 21 décembre 2026) : chaque compte dont le code a
     * servi à un abonnement payé, avec ses filleuls inscrits, payants (confirmés), ses mois à venir et pris, ses rabais,
     * et la marque « à regarder ». Les codes des commerciaux n'y sont pas : ils ne donnent aucun mois. Le plus de
     * filleuls payants en tête. $minimum : les parrains d'au moins tant de filleuls payants.
     *
     * @return list<array{id: int, entreprise: string, code: string, arrete: bool, inscrits: int, payants: int, a_venir: int, pris: int, rabais_centimes: int, regarder: bool}>
     */
    public function parrains(int $minimum): array
    {
        /** @var list<array{id: int|string, entreprise: string, code: string|null, arrete_le: string|null, inscrits: int|string, payants: int|string, a_venir: int|string, pris: int|string, rabais: int|string, regarder: int|string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT a.id, a.entreprise, a.code_parrainage AS code, a.code_parrainage_arrete_le AS arrete_le,
                    COUNT(p.id) AS inscrits, COALESCE(SUM(p.confirme_le IS NOT NULL), 0) AS payants,
                    COALESCE(SUM(p.confirme_le IS NOT NULL AND p.pris_le IS NULL), 0) AS a_venir, COALESCE(SUM(p.pris_le IS NOT NULL), 0) AS pris,
                    COALESCE(SUM(p.pris_centimes), 0) AS rabais, MAX(p.regarder) AS regarder
             FROM parrainage p JOIN artisan a ON a.id = p.parrain_id
             WHERE p.nature = 'parrain'
             GROUP BY a.id, a.entreprise, a.code_parrainage, a.code_parrainage_arrete_le
             HAVING payants >= :m
             ORDER BY payants DESC, inscrits DESC, a.entreprise, a.id",
            ['m' => $minimum],
        );
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'entreprise' => $l['entreprise'], 'code' => (string) $l['code'],
            'arrete' => $l['arrete_le'] !== null, 'inscrits' => (int) $l['inscrits'], 'payants' => (int) $l['payants'], 'a_venir' => (int) $l['a_venir'],
            'pris' => (int) $l['pris'], 'rabais_centimes' => (int) $l['rabais'], 'regarder' => (int) $l['regarder'] === 1], $lignes);
    }

    /**
     * Le compte et son code, pour l'administration : null si le compte n'existe pas ou n'a pas encore de code.
     *
     * @return array{id: int, code: string}|null
     */
    public function titulaireDuCode(int $artisanId): ?array
    {
        $code = $this->base->valeur('SELECT code_parrainage FROM artisan WHERE id = :id', ['id' => $artisanId]);
        return is_string($code) && $code !== '' ? ['id' => $artisanId, 'code' => $code] : null;
    }

    /**
     * Arrête le code d'un compte ($quand), ou le rouvre (null) : un code arrêté se refuse comme un code inconnu, les
     * parrainages déjà nés continuent. Vrai si l'état a changé.
     */
    public function arreter(int $artisanId, ?\DateTimeImmutable $quand): bool
    {
        if ($quand === null) {
            return $this->base->ecrire('UPDATE artisan SET code_parrainage_arrete_le = NULL WHERE id = :id AND code_parrainage_arrete_le IS NOT NULL', ['id' => $artisanId]) === 1;
        }
        return $this->base->ecrire('UPDATE artisan SET code_parrainage_arrete_le = :q WHERE id = :id AND code_parrainage_arrete_le IS NULL',
            ['q' => Dates::versBase($quand), 'id' => $artisanId]) === 1;
    }

    /** Le code arrivé par un lien et gardé sur le compte (SPEC P3), ou null. */
    public function codeRecu(int $artisanId): ?string
    {
        $code = $this->base->valeur('SELECT code_recu FROM artisan WHERE id = :id', ['id' => $artisanId]);
        return is_string($code) && $code !== '' ? $code : null;
    }

    /** Garde sur le compte le code arrivé par un lien : le premier seulement, il suit le compte sur ses autres appareils. */
    public function garderCodeRecu(int $artisanId, string $code): void
    {
        $this->base->ecrire('UPDATE artisan SET code_recu = :c WHERE id = :id AND code_recu IS NULL', ['c' => $code, 'id' => $artisanId]);
    }

    /** Le compte de cet abonnement, ou null. */
    public function titulaireDe(int $abonnementId): ?int
    {
        $id = $this->base->valeur('SELECT artisan_id FROM abonnement WHERE id = :id', ['id' => $abonnementId]);
        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Un prélèvement de cet abonnement vient d'être confirmé. Si son compte est un filleul pas encore confirmé et qu'il a
     * maintenant payé deux fois, sans remboursement, tous abonnements confondus (SPEC P5, D-0526), le parrainage est
     * confirmé. Rend le parrain qui vient d'acquérir un mois ; null si rien ne change, ou si le code était celui d'un
     * commercial (D-0528 : confirmé, sans mois pour lui).
     */
    public function confirmerApresPaiement(int $abonnementId, \DateTimeImmutable $quand, int $delaiJours = Parrainage::SECOND_PAIEMENT_JOURS): ?int
    {
        $filleul = $this->titulaireDe($abonnementId);
        if ($filleul === null) {
            return null;
        }
        /** @var array{id: int, parrain_id: int, nature: string, paye_le: string}|null $ligne */
        $ligne = $this->base->un('SELECT id, parrain_id, nature, paye_le FROM parrainage WHERE filleul_id = :f AND confirme_le IS NULL', ['f' => $filleul]);
        if ($ligne === null) {
            return null;
        }
        if (!$this->aPayeUnDeuxiemeMois($filleul, $ligne['paye_le'], $delaiJours) || !$this->confirmer((int) $ligne['id'], $quand)) {
            return null;
        }
        return $ligne['nature'] === Parrainage::PARRAIN ? (int) $ligne['parrain_id'] : null;
    }

    /**
     * Vrai si ce filleul a un paiement ni remboursé ni en cours de remboursement, venu au moins $delaiJours jours après
     * son premier paiement de filleul ($premier, heure de la base) : son deuxième mois (D-0526).
     */
    private function aPayeUnDeuxiemeMois(int $filleul, string $premier, int $delaiJours): bool
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM paiement_abonnement pa JOIN abonnement ab ON ab.id = pa.abonnement_id
             WHERE ab.artisan_id = :f AND pa.rembourse_le IS NULL AND pa.rembourse_demande_le IS NULL AND pa.paye_le > :premier AND pa.paye_le >= :seuil',
            ['f' => $filleul, 'premier' => $premier, 'seuil' => Dates::versBase(Dates::depuisBase($premier)->modify("+$delaiJours days"))],
        ) > 0;
    }

    /**
     * Un paiement de ce filleul vient d'être remboursé (revue du 21 décembre 2026, SPEC cas 3) : si son parrainage était
     * confirmé, que le mois n'est pas encore pris et que la règle ne tient plus (à l'année : le paiement remboursé ; au
     * mois : plus de deuxième mois payé), la confirmation est retirée et le mois posé rendu. Rend le parrain dont les
     * autres mois sont à reposer, ou null si rien ne change. Un mois déjà pris reste pris (SPEC P9).
     */
    public function defaireApresRemboursement(int $abonnementId, int $delaiJours): ?int
    {
        $filleul = $this->titulaireDe($abonnementId);
        if ($filleul === null) {
            return null;
        }
        /** @var array{id: int, parrain_id: int, paye_le: string, pose_abonnement_id: int|null, abonnement_id: int, rythme: string}|null $l */
        $l = $this->base->un(
            'SELECT p.id, p.parrain_id, p.paye_le, p.pose_abonnement_id, p.abonnement_id, ab.rythme FROM parrainage p JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.filleul_id = :f AND p.confirme_le IS NOT NULL AND p.pris_le IS NULL',
            ['f' => $filleul],
        );
        if ($l === null) {
            return null;
        }
        $tient = $l['rythme'] === 'an'
            ? (int) $this->base->valeur('SELECT COUNT(*) FROM paiement_abonnement WHERE abonnement_id = :id AND rembourse_le IS NOT NULL', ['id' => (int) $l['abonnement_id']]) === 0
            : $this->aPayeUnDeuxiemeMois($filleul, $l['paye_le'], $delaiJours);
        if ($tient) {
            return null;
        }
        // Un prélèvement réduit déjà parti garde son montant : la confirmation reste, le mois sera pris.
        if ($l['pose_abonnement_id'] !== null && $this->rendrePoses((int) $l['pose_abonnement_id']) === 0) {
            return null;
        }
        $this->base->ecrire('UPDATE parrainage SET confirme_le = NULL, pose_abonnement_id = NULL, regarder = 0 WHERE id = :id AND pris_le IS NULL', ['id' => (int) $l['id']]);
        return (int) $l['parrain_id'];
    }

    /**
     * Rend à leur parrain les mois posés sur cet abonnement et pas encore pris, et remet son prix normal : passage à Solo
     * programmé, remboursement d'un filleul. Rien n'est touché si le prélèvement de l'échéance est déjà parti (son
     * montant ne doit plus changer). Le nombre de mois rendus.
     */
    public function rendrePoses(int $abonnementId): int
    {
        return $this->base->transaction(function () use ($abonnementId): int {
            $poses = (int) $this->base->valeur('SELECT COUNT(*) FROM parrainage WHERE pose_abonnement_id = :id AND pris_le IS NULL', ['id' => $abonnementId]);
            if ($poses === 0) {
                return 0;
            }
            $remis = $this->base->ecrire(
                'UPDATE abonnement SET montant_centimes = prix_normal_centimes, prix_normal_centimes = NULL, reduit_restant = 0
                 WHERE id = :id AND prix_normal_centimes IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM prelevement pr WHERE pr.abonnement_id = :id2 AND pr.echeance = abonnement.fin)',
                ['id' => $abonnementId, 'id2' => $abonnementId],
            );
            if ($remis !== 1) {
                return 0;
            }
            return $this->base->ecrire('UPDATE parrainage SET pose_abonnement_id = NULL WHERE pose_abonnement_id = :id AND pris_le IS NULL', ['id' => $abonnementId]);
        });
    }

    /**
     * Les filleuls à l'année : confirmés $jours jours après leur paiement, s'il n'a pas été remboursé (SPEC P5, D-0538).
     * Aucun webhook ne marque ce jour : la tâche de chaque minute appelle cette lecture.
     *
     * @return list<int> les parrains qui viennent d'acquérir un mois
     */
    public function confirmerAnnuels(\DateTimeImmutable $maintenant, int $jours): array
    {
        /** @var list<array{id: int, parrain_id: int, nature: string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT p.id, p.parrain_id, p.nature FROM parrainage p JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.confirme_le IS NULL AND ab.rythme = 'an' AND ab.statut = :paye AND p.paye_le <= :limite
               AND NOT EXISTS (SELECT 1 FROM paiement_abonnement pa WHERE pa.abonnement_id = ab.id AND (pa.rembourse_le IS NOT NULL OR pa.rembourse_demande_le IS NOT NULL))
             ORDER BY p.id",
            ['paye' => Abonnement::PAYE, 'limite' => Dates::versBase($maintenant->modify("-$jours days"))],
        );
        $parrains = [];
        foreach ($lignes as $ligne) {
            if ($this->confirmer((int) $ligne['id'], $maintenant) && $ligne['nature'] === Parrainage::PARRAIN) {
                $parrains[(int) $ligne['parrain_id']] = (int) $ligne['parrain_id'];
            }
        }
        return array_values($parrains);
    }

    /**
     * Confirme un parrainage, une seule fois. « regarder » : le filleul et le parrain paient avec la même carte, même
     * marque et mêmes quatre derniers chiffres (SPEC P14) ; un moyen sans chiffres (TWINT) ne se compare pas.
     */
    private function confirmer(int $id, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            'UPDATE parrainage p SET p.confirme_le = :q, p.regarder = (
                 SELECT COUNT(*) > 0 FROM abonnement f JOIN abonnement pa ON pa.artisan_id = p.parrain_id
                 WHERE f.id = p.abonnement_id AND f.jeton_fin_carte IS NOT NULL AND f.jeton_marque = pa.jeton_marque AND f.jeton_fin_carte = pa.jeton_fin_carte)
             WHERE p.id = :id AND p.confirme_le IS NULL',
            ['q' => Dates::versBase($quand), 'id' => $id],
        ) === 1;
    }

    /** Les mois acquis par ce parrain et pas encore pris, posés ou non : ce que la rubrique « Parrainage » annonce. */
    public function moisAVenir(int $parrainId): int
    {
        return (int) $this->base->valeur(
            "SELECT COUNT(*) FROM parrainage WHERE parrain_id = :p AND nature = 'parrain' AND confirme_le IS NOT NULL AND pris_le IS NULL",
            ['p' => $parrainId],
        );
    }

    /**
     * Les filleuls de ce compte, le plus récent d'abord : le nom de l'entreprise et un état, rien d'autre (SPEC P12).
     * « acquis » : le filleul a payé son deuxième mois (ou passé 30 jours à l'année) ; « sans » : il est parti ou a été
     * remboursé avant ; « attente » sinon. L'état se calcule à la lecture.
     *
     * @return list<array{entreprise: string, etat: 'attente'|'acquis'|'sans'}>
     */
    public function filleulsDe(int $parrainId, \DateTimeImmutable $maintenant): array
    {
        /** @var list<array{entreprise: string, confirme_le: string|null, parti: int|string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT IF(a.courriel LIKE 'efface-%@efface.invalid', :efface, a.entreprise) AS entreprise, p.confirme_le,
                    (ab.statut <> :paye OR ab.fin < :mort OR ab.payrexx_statut IN ('in_notice', 'cancelled', 'failed')
                     OR EXISTS (SELECT 1 FROM paiement_abonnement pa WHERE pa.abonnement_id = ab.id AND pa.rembourse_le IS NOT NULL)) AS parti
             FROM parrainage p JOIN artisan a ON a.id = p.filleul_id JOIN abonnement ab ON ab.id = p.abonnement_id
             WHERE p.parrain_id = :p ORDER BY p.paye_le DESC, p.id DESC",
            ['p' => $parrainId, 'paye' => Abonnement::PAYE, 'efface' => Parrainage::COMPTE_SUPPRIME,
                'mort' => Abonnement::jour($maintenant)->modify('-' . self::MORT_APRES_JOURS . ' days')->format('Y-m-d')],
        );
        return array_map(static fn (array $l): array => ['entreprise' => $l['entreprise'],
            'etat' => $l['confirme_le'] !== null ? 'acquis' : ((int) $l['parti'] === 1 ? 'sans' : 'attente')], $lignes);
    }

    /**
     * De quoi écrire au parrain qui vient d'acquérir un mois : son adresse, son code, le nom de l'entreprise du dernier
     * filleul confirmé, et sa situation (le rythme de son abonnement qui court, ou « gratuit »). Null si rien à dire.
     *
     * @return array{courriel: string, code: string, filleul: string, situation: string}|null
     */
    public function avisDuMoisAcquis(int $parrainId, \DateTimeImmutable $maintenant): ?array
    {
        /** @var array{courriel: string, code: string|null, filleul: string|null, rythme: string|null}|null $l */
        $l = $this->base->un(
            "SELECT a.courriel, a.code_parrainage AS code,
                    (SELECT f.entreprise FROM parrainage p JOIN artisan f ON f.id = p.filleul_id
                      WHERE p.parrain_id = a.id AND p.nature = 'parrain' AND p.confirme_le IS NOT NULL ORDER BY p.confirme_le DESC, p.id DESC LIMIT 1) AS filleul,
                    (SELECT ab.rythme FROM abonnement ab
                      WHERE ab.artisan_id = a.id AND ab.moyen = 'payrexx' AND ab.statut = :paye AND ab.fin >= :jour
                        AND (ab.payrexx_statut IS NULL OR ab.payrexx_statut NOT IN ('cancelled', 'failed')) ORDER BY ab.id DESC LIMIT 1) AS rythme
             FROM artisan a WHERE a.id = :p",
            ['p' => $parrainId, 'paye' => Abonnement::PAYE, 'jour' => Abonnement::jour($maintenant)->format('Y-m-d')],
        );
        if ($l === null || $l['code'] === null || $l['filleul'] === null) {
            return null;
        }
        return ['courriel' => $l['courriel'], 'code' => $l['code'], 'filleul' => $l['filleul'], 'situation' => $l['rythme'] ?? 'gratuit'];
    }

    /** Le filleul du plus ancien mois acquis et pas encore pris de ce parrain : « grâce à … » dans la fenêtre d'abonnement. */
    public function filleulDuProchainMois(int $parrainId): ?string
    {
        $nom = $this->base->valeur(
            "SELECT IF(f.courriel LIKE 'efface-%@efface.invalid', NULL, f.entreprise) FROM parrainage p JOIN artisan f ON f.id = p.filleul_id
             WHERE p.parrain_id = :p AND p.nature = 'parrain' AND p.confirme_le IS NOT NULL AND p.pris_le IS NULL ORDER BY p.confirme_le, p.id LIMIT 1",
            ['p' => $parrainId],
        );
        return is_string($nom) && $nom !== '' ? $nom : null;
    }

    /** Les mois acquis par ce parrain qui ne sont posés sur aucun abonnement. */
    public function moisEnAttente(int $parrainId): int
    {
        return (int) $this->base->valeur(
            "SELECT COUNT(*) FROM parrainage WHERE parrain_id = :p AND nature = 'parrain' AND confirme_le IS NOT NULL AND pose_abonnement_id IS NULL AND pris_le IS NULL",
            ['p' => $parrainId],
        );
    }

    /**
     * L'abonnement du parrain qui peut porter un mois : payé par Payrexx, qui se renouvelle, sans réduction en cours ni
     * passage à Solo programmé, et dont le prochain prélèvement ne peut pas encore partir. Dicta prélève $avanceJours
     * jours avant l'échéance : changer le montant d'une échéance déjà dans cette fenêtre le ferait différer du montant
     * demandé à Payrexx, et le paiement serait refusé comme « montant faux » (PLAN, décision fragile 1).
     *
     * Un abonnement à l'année qui porte déjà des mois de parrain, et rien d'autre, en reçoit encore : ils se cumulent
     * jusqu'au plafond sur le même prélèvement annuel (SPEC P6 ; revue du 21 décembre 2026). Un abonnement tenu par
     * Payrexx (anciens abonnements du site de test) n'en porte pas : Payrexx prélèverait le prix normal.
     *
     * @return array{id: int, rythme: string, montant_centimes: int, normal: int, poses: int}|null
     */
    public function abonnementAPoser(int $parrainId, \DateTimeImmutable $maintenant, int $avanceJours): ?array
    {
        $marge = $avanceJours + ($avanceJours > 0 ? 1 : 0);
        /** @var array{id: int, rythme: string, montant_centimes: int, normal: int, poses: int}|null $ligne */
        $ligne = $this->base->un(
            "SELECT ab.id, ab.rythme, ab.montant_centimes, COALESCE(ab.prix_normal_centimes, ab.montant_centimes) AS normal,
                    (SELECT COUNT(*) FROM parrainage pp WHERE pp.pose_abonnement_id = ab.id AND pp.pris_le IS NULL) AS poses
             FROM abonnement ab
             WHERE ab.artisan_id = :p AND ab.moyen = 'payrexx' AND ab.statut = :paye AND ab.passage_solo_le IS NULL AND ab.payrexx_abonnement_id IS NULL
               AND (ab.prix_normal_centimes IS NULL
                    OR (ab.rythme = 'an' AND EXISTS (SELECT 1 FROM parrainage pp WHERE pp.pose_abonnement_id = ab.id AND pp.pris_le IS NULL)))
               AND ab.refuse_le IS NULL AND (ab.payrexx_statut IS NULL OR ab.payrexx_statut NOT IN ('in_notice', 'cancelled', 'failed'))
               AND ab.fin > :limite
               AND NOT EXISTS (SELECT 1 FROM prelevement pr WHERE pr.abonnement_id = ab.id AND pr.echeance = ab.fin)
             ORDER BY ab.id DESC LIMIT 1",
            ['p' => $parrainId, 'paye' => Abonnement::PAYE, 'limite' => Abonnement::jour($maintenant)->modify("+$marge days")->format('Y-m-d')],
        );
        return $ligne === null ? null : ['id' => (int) $ligne['id'], 'rythme' => $ligne['rythme'], 'montant_centimes' => (int) $ligne['montant_centimes'],
            'normal' => (int) $ligne['normal'], 'poses' => (int) $ligne['poses']];
    }

    /**
     * Pose $mois mois acquis de plus sur cet abonnement : son prochain prélèvement part à $montant, puis le prix normal
     * revient (PrixNormalPayrexx). $actuel : le montant lu avant de poser (le prix normal, ou le prix déjà réduit par des
     * mois posés, à l'année). Faux si l'abonnement a changé entre-temps (réduction prise, prix différent, essai parti) :
     * rien n'est écrit, les mois attendent.
     */
    public function poser(int $parrainId, int $abonnementId, int $mois, int $montant, int $normal, ?int $actuel = null): bool
    {
        $actuel ??= $normal;
        if ($mois < 1) {
            return false;
        }
        return $this->base->transaction(function () use ($parrainId, $abonnementId, $mois, $montant, $normal, $actuel): bool {
            $pris = $this->base->ecrire(
                'UPDATE abonnement SET prix_normal_centimes = :n, montant_centimes = :m, reduit_restant = 1
                 WHERE id = :id AND artisan_id = :p AND statut = :paye AND montant_centimes = :actuel AND COALESCE(prix_normal_centimes, montant_centimes) = :n2
                   AND passage_solo_le IS NULL
                   AND NOT EXISTS (SELECT 1 FROM prelevement pr WHERE pr.abonnement_id = :id2 AND pr.echeance = abonnement.fin)',
                ['n' => $normal, 'm' => $montant, 'id' => $abonnementId, 'p' => $parrainId, 'paye' => Abonnement::PAYE, 'actuel' => $actuel, 'n2' => $normal, 'id2' => $abonnementId],
            ) === 1;
            if (!$pris) {
                return false;
            }
            $poses = $this->base->ecrire(
                "UPDATE parrainage SET pose_abonnement_id = :id
                 WHERE parrain_id = :p AND nature = 'parrain' AND confirme_le IS NOT NULL AND pose_abonnement_id IS NULL AND pris_le IS NULL
                 ORDER BY confirme_le, id LIMIT " . $mois,
                ['id' => $abonnementId, 'p' => $parrainId],
            );
            if ($poses !== $mois) {
                throw new \LogicException("Parrainage : $mois mois à poser sur l'abonnement $abonnementId, $poses trouvés.");
            }
            return true;
        });
    }

    /**
     * Rend au parrain les mois posés sur un abonnement qui ne les prendra plus : annulé, renouvellement arrêté ou
     * résilié, remplacé par un abonnement payé plus récent (reprise, passage à Équipe), ou resté sans renouvellement
     * bien après son échéance (revue du 21 décembre 2026 : sans cela, le mois restait bloqué jusqu'à 30 jours). L'abonnement retrouve son prix normal. Les mois posés sur un abonnement qui n'a plus de
     * réduction sont libérés aussi. Le nombre de mois rendus.
     */
    public function liberer(int $parrainId, \DateTimeImmutable $maintenant): int
    {
        /** @var list<array{id: int}> $morts */
        $morts = $this->base->lire(
            'SELECT DISTINCT ab.id FROM parrainage p JOIN abonnement ab ON ab.id = p.pose_abonnement_id
             WHERE p.parrain_id = :p AND p.pris_le IS NULL AND (ab.statut <> :paye OR ab.fin < :mort
                   OR ab.payrexx_statut IN (\'in_notice\', \'cancelled\', \'failed\')
                   OR EXISTS (SELECT 1 FROM abonnement n WHERE n.artisan_id = ab.artisan_id AND n.id > ab.id AND n.statut = :paye2))',
            ['p' => $parrainId, 'paye' => Abonnement::PAYE, 'paye2' => Abonnement::PAYE,
             'mort' => Abonnement::jour($maintenant)->modify('-' . self::MORT_APRES_JOURS . ' days')->format('Y-m-d')],
        );
        foreach ($morts as $mort) {
            $this->base->ecrire(
                'UPDATE abonnement SET montant_centimes = prix_normal_centimes, prix_normal_centimes = NULL, reduit_restant = 0
                 WHERE id = :id AND prix_normal_centimes IS NOT NULL',
                ['id' => (int) $mort['id']],
            );
        }
        return $this->base->ecrire(
            'UPDATE parrainage p JOIN abonnement ab ON ab.id = p.pose_abonnement_id SET p.pose_abonnement_id = NULL
             WHERE p.parrain_id = :p AND p.pris_le IS NULL AND ab.prix_normal_centimes IS NULL',
            ['p' => $parrainId],
        );
    }
}
