<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les parcours des visites venues d'une affiche, et l'heure de chacune de leurs étapes (docs/plans/2026-12-11_affiches-qr,
 * D-0259). Un parcours appartient à l'équipe : il se lit dans l'administration (ADMIN), il s'écrit par les routes
 * publiques du scan et de l'essai, désigné par l'empreinte de son jeton.
 */
final class DepotParcours
{
    public function __construct(private readonly Base $base)
    {
    }

    public function ouvrir(string $empreinte, int $afficheId, ?int $lieuId, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO parcours (jeton, affiche_id, lieu_id, commence_le) VALUES (:j, :a, :l, :q)',
            ['j' => $empreinte, 'a' => $afficheId, 'l' => $lieuId, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /** @return array{id: int, commence_le: string}|null */
    public function parJeton(string $empreinte): ?array
    {
        $p = $this->base->un('SELECT id, commence_le FROM parcours WHERE jeton = :j', ['j' => $empreinte]);
        return $p === null ? null : ['id' => (int) $p['id'], 'commence_le' => (string) $p['commence_le']];
    }

    /** La première fois compte : une étape déjà notée ne bouge plus. */
    public function noterEtape(int $parcoursId, string $etape, ?string $detail, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('INSERT IGNORE INTO parcours_etape (parcours_id, etape, detail, le) VALUES (:p, :e, :d, :q)',
            ['p' => $parcoursId, 'e' => $etape, 'd' => $detail, 'q' => Dates::versBase($quand)]);
    }

    public function rattacherEssai(int $essaiId, int $parcoursId): void
    {
        $this->base->ecrire('UPDATE essai_site SET parcours_id = :p WHERE id = :e AND parcours_id IS NULL', ['p' => $parcoursId, 'e' => $essaiId]);
    }

    /** Le parcours du dernier essai de ce navigateur qui en a un : une dictée refaite après un rechargement de la page. */
    public function parcoursDuNavigateur(string $navigateur): ?int
    {
        $p = $this->base->valeur('SELECT parcours_id FROM essai_site WHERE navigateur = :n AND parcours_id IS NOT NULL ORDER BY id DESC LIMIT 1', ['n' => $navigateur]);
        return $p === null || $p === false ? null : (int) $p;
    }

    public function parcoursDeLEssai(int $essaiId): ?int
    {
        $p = $this->base->valeur('SELECT parcours_id FROM essai_site WHERE id = :e', ['e' => $essaiId]);
        return $p === null || $p === false ? null : (int) $p;
    }

    /** @return list<int> les parcours des essais devenus ce compte */
    public function parcoursDuCompte(int $artisanId): array
    {
        return array_map(static fn (array $l): int => (int) $l['parcours_id'],
            $this->base->lire('SELECT DISTINCT parcours_id FROM essai_site WHERE artisan_id = :a AND parcours_id IS NOT NULL', ['a' => $artisanId]));
    }

    public function poserCourriel(int $parcoursId, string $courriel): void
    {
        $this->base->ecrire('UPDATE parcours SET courriel = :c WHERE id = :p', ['c' => $courriel, 'p' => $parcoursId]);
    }

    public function poserCompte(int $parcoursId, int $artisanId): void
    {
        $this->base->ecrire('UPDATE parcours SET artisan_id = :a WHERE id = :p AND artisan_id IS NULL', ['a' => $artisanId, 'p' => $parcoursId]);
    }

    /** Les parcours sans compte commencés avant $avant ; ceux d'un compte partent avec lui (ON DELETE CASCADE). */
    public function purger(\DateTimeImmutable $avant): int
    {
        return $this->base->ecrire('DELETE FROM parcours WHERE artisan_id IS NULL AND commence_le < :d', ['d' => Dates::versBase($avant)]);
    }

    // ---------------------------------------------------------------- lectures du suivi (administration, ADMIN)

    /** Le parcours a-t-il atteint cette étape notée ? */
    private const A_ATTEINT = 'EXISTS (SELECT 1 FROM parcours_etape e WHERE e.parcours_id = p.id AND e.etape = %s)';
    /**
     * Le compte du parcours a-t-il payé au moins une fois ? Un abonnement payé par QR-facture porte sa date (`paye_le`,
     * marqué par Xavier) ; un paiement par Payrexx a sa ligne dans `paiement_abonnement`.
     */
    private const ABONNE = 'EXISTS (SELECT 1 FROM abonnement ab WHERE ab.artisan_id = p.artisan_id
        AND (ab.paye_le IS NOT NULL OR EXISTS (SELECT 1 FROM paiement_abonnement pa WHERE pa.abonnement_id = ab.id)))';

    /**
     * Par lieu (null : affiches pas encore remises au moment du scan) : scans, essais, courriels, comptes, abonnés.
     *
     * @return array<int|string, array{scans: int, essais: int, courriels: int, comptes: int, abonnes: int}> clé : identifiant du lieu, ou « sans »
     */
    public function chiffresParLieu(): array
    {
        $lignes = $this->base->lire(sprintf(
            'SELECT p.lieu_id, COUNT(*) AS scans, SUM(%s) AS essais, SUM(%s) AS courriels, SUM(%s) AS comptes, SUM(%s) AS abonnes FROM parcours p GROUP BY p.lieu_id',
            sprintf(self::A_ATTEINT, "'dictee'"), sprintf(self::A_ATTEINT, "'courriel'"), sprintf(self::A_ATTEINT, "'compte'"), self::ABONNE
        ));
        $chiffres = [];
        foreach ($lignes as $l) {
            $chiffres[$l['lieu_id'] === null ? 'sans' : (int) $l['lieu_id']] = ['scans' => (int) $l['scans'], 'essais' => (int) $l['essais'],
                'courriels' => (int) $l['courriels'], 'comptes' => (int) $l['comptes'], 'abonnes' => (int) $l['abonnes']];
        }
        return $chiffres;
    }

    /** @return array<int, int> lieu => nombre d'affiches qui y sont posées (dernière remise non annulée) */
    public function affichesParLieu(): array
    {
        $n = [];
        foreach ($this->base->lire(
            'SELECT r.lieu_id, COUNT(*) AS n FROM affiche_remise r WHERE r.annulee_le IS NULL
             AND r.id = (SELECT MAX(r2.id) FROM affiche_remise r2 WHERE r2.affiche_id = r.affiche_id AND r2.annulee_le IS NULL) GROUP BY r.lieu_id'
        ) as $l) {
            $n[(int) $l['lieu_id']] = (int) $l['n'];
        }
        return $n;
    }

    public function nombreAffiches(): int
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM affiche');
    }

    /**
     * Combien de parcours du lieu ont atteint chaque étape. « premiere » : une offre du compte faite après sa création ;
     * « abonnement » : un paiement reçu.
     *
     * @return array<string, int>
     */
    public function entonnoir(int $lieuId): array
    {
        $n = [];
        foreach ($this->base->lire('SELECT e.etape, COUNT(DISTINCT e.parcours_id) AS n FROM parcours_etape e JOIN parcours p ON p.id = e.parcours_id WHERE p.lieu_id = :l GROUP BY e.etape', ['l' => $lieuId]) as $l) {
            $n[(string) $l['etape']] = (int) $l['n'];
        }
        $n['premiere'] = (int) $this->base->valeur(
            "SELECT COUNT(*) FROM parcours p JOIN parcours_etape c ON c.parcours_id = p.id AND c.etape = 'compte'
             WHERE p.lieu_id = :l AND EXISTS (SELECT 1 FROM offre o WHERE o.artisan_id = p.artisan_id AND o.cree_le > c.le)", ['l' => $lieuId]);
        $n['abonnement'] = (int) $this->base->valeur('SELECT COUNT(*) FROM parcours p WHERE p.lieu_id = :l AND ' . self::ABONNE, ['l' => $lieuId]);
        return $n;
    }

    /**
     * Les parcours d'un lieu (null : pas encore remises), les plus récents d'abord.
     *
     * La dernière étape tient compte de la première offre et du premier paiement, lus dans leurs tables.
     *
     * @return list<array{id: int, code: string|null, commence_le: string, courriel: string|null, entreprise: string|null, derniere: string, derniere_le: string}>
     */
    public function parcoursDuLieu(?int $lieuId): array
    {
        $lignes = $this->base->lire(
            "SELECT p.id, a.code, p.commence_le, p.courriel, ar.entreprise,
                    (SELECT e.etape FROM parcours_etape e WHERE e.parcours_id = p.id ORDER BY e.le DESC, e.id DESC LIMIT 1) AS derniere,
                    (SELECT MAX(e.le) FROM parcours_etape e WHERE e.parcours_id = p.id) AS derniere_le,
                    (SELECT MIN(o.cree_le) FROM offre o JOIN parcours_etape c ON c.parcours_id = p.id AND c.etape = 'compte'
                      WHERE o.artisan_id = p.artisan_id AND o.cree_le > c.le) AS premiere_le,
                    (SELECT MIN(q.le) FROM (SELECT ab.artisan_id, ab.paye_le AS le FROM abonnement ab WHERE ab.paye_le IS NOT NULL
                      UNION ALL SELECT ab2.artisan_id, pa.paye_le FROM abonnement ab2 JOIN paiement_abonnement pa ON pa.abonnement_id = ab2.id) q
                      WHERE q.artisan_id = p.artisan_id) AS abonnement_le
             FROM parcours p LEFT JOIN affiche a ON a.id = p.affiche_id LEFT JOIN artisan ar ON ar.id = p.artisan_id
             WHERE " . ($lieuId === null ? 'p.lieu_id IS NULL' : 'p.lieu_id = :l') . ' ORDER BY p.commence_le DESC, p.id DESC',
            $lieuId === null ? [] : ['l' => $lieuId]
        );
        return array_map(static function (array $l): array {
            [$derniere, $le] = [(string) $l['derniere'], (string) $l['derniere_le']];
            foreach (['premiere' => $l['premiere_le'], 'abonnement' => $l['abonnement_le']] as $etape => $quand) {
                if (is_string($quand) && $quand >= $le) {
                    [$derniere, $le] = [$etape, $quand];
                }
            }
            return ['id' => (int) $l['id'], 'code' => $l['code'] === null ? null : (string) $l['code'], 'commence_le' => (string) $l['commence_le'],
                'courriel' => $l['courriel'] === null ? null : (string) $l['courriel'], 'entreprise' => $l['entreprise'] === null ? null : (string) $l['entreprise'],
                'derniere' => $derniere, 'derniere_le' => $le];
        }, $lignes);
    }

    /**
     * Un parcours et ses étapes datées, dans l'ordre ; la première offre et le premier paiement lus dans leurs tables.
     *
     * @return array{id: int, lieu_id: int|null, code: string|null, courriel: string|null, entreprise: string|null, etapes: list<array{etape: string, detail: string|null, le: string}>}|null
     */
    public function frise(int $id): ?array
    {
        $p = $this->base->un('SELECT p.id, p.lieu_id, p.artisan_id, a.code, p.courriel, ar.entreprise FROM parcours p
            LEFT JOIN affiche a ON a.id = p.affiche_id LEFT JOIN artisan ar ON ar.id = p.artisan_id WHERE p.id = :id', ['id' => $id]);
        if ($p === null) {
            return null;
        }
        $etapes = array_map(static fn (array $e): array => ['etape' => (string) $e['etape'], 'detail' => $e['detail'] === null ? null : (string) $e['detail'], 'le' => (string) $e['le']],
            $this->base->lire('SELECT etape, detail, le FROM parcours_etape WHERE parcours_id = :p ORDER BY le, id', ['p' => $id]));
        if ($p['artisan_id'] !== null) {
            $compte = array_values(array_filter($etapes, static fn (array $e): bool => $e['etape'] === 'compte'))[0]['le'] ?? null;
            $premiere = $compte === null ? null : $this->base->valeur('SELECT MIN(cree_le) FROM offre WHERE artisan_id = :a AND cree_le > :c', ['a' => $p['artisan_id'], 'c' => $compte]);
            if (is_string($premiere)) {
                $etapes[] = ['etape' => 'premiere', 'detail' => null, 'le' => $premiere];
            }
            $paye = $this->base->valeur('SELECT MIN(q.le) FROM (SELECT ab.paye_le AS le FROM abonnement ab WHERE ab.artisan_id = :a AND ab.paye_le IS NOT NULL
                UNION ALL SELECT pa.paye_le FROM abonnement ab2 JOIN paiement_abonnement pa ON pa.abonnement_id = ab2.id WHERE ab2.artisan_id = :a2) q',
                ['a' => $p['artisan_id'], 'a2' => $p['artisan_id']]);
            if (is_string($paye)) {
                $etapes[] = ['etape' => 'abonnement', 'detail' => null, 'le' => $paye];
            }
            usort($etapes, static fn (array $x, array $y): int => strcmp($x['le'], $y['le']));
        }
        return ['id' => (int) $p['id'], 'lieu_id' => $p['lieu_id'] === null ? null : (int) $p['lieu_id'], 'code' => $p['code'] === null ? null : (string) $p['code'],
            'courriel' => $p['courriel'] === null ? null : (string) $p['courriel'], 'entreprise' => $p['entreprise'] === null ? null : (string) $p['entreprise'], 'etapes' => $etapes];
    }

    /** @return list<array{code: string, remise_le: string, scans: int}> les affiches posées à ce lieu */
    public function affichesDuLieu(int $lieuId): array
    {
        return array_map(static fn (array $l): array => ['code' => (string) $l['code'], 'remise_le' => (string) $l['remise_le'], 'scans' => (int) $l['scans']], $this->base->lire(
            'SELECT a.code, r.remise_le, (SELECT COUNT(*) FROM parcours p WHERE p.affiche_id = a.id AND p.lieu_id = :l) AS scans
             FROM affiche_remise r JOIN affiche a ON a.id = r.affiche_id
             WHERE r.lieu_id = :l2 AND r.annulee_le IS NULL AND r.id = (SELECT MAX(r2.id) FROM affiche_remise r2 WHERE r2.affiche_id = r.affiche_id AND r2.annulee_le IS NULL)
             ORDER BY r.remise_le, a.code',
            ['l' => $lieuId, 'l2' => $lieuId]
        ));
    }
}
