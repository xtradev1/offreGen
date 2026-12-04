<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Le second facteur en base (docs/plans/2026-12-02_second-facteur/PLAN.md, lots 1 et 2) : colonnes second_facteur_* du
 * compte, codes de secours, appareils retenus, interrupteur général. Aucune valeur en clair : la clé TOTP arrive
 * chiffrée (Compte\Coffre), les codes et les témoins par leur empreinte.
 */
final class DepotSecondFacteur
{
    private const INTERRUPTEUR = 'second_facteur';

    public function __construct(private readonly Base $base)
    {
    }

    /**
     * @template T
     * @param callable(): T $f
     * @return T
     */
    public function transaction(callable $f): mixed
    {
        return $this->base->transaction($f);
    }

    /** @return array{cle: string|null, le: string|null, pas: int|null, dispense: int}|null */
    public function etat(int $artisanId): ?array
    {
        $ligne = $this->base->un(
            'SELECT second_facteur_cle AS cle, second_facteur_le AS le, second_facteur_pas AS pas, second_facteur_dispense AS dispense FROM artisan WHERE id = :id',
            ['id' => $artisanId],
        );
        if ($ligne === null) {
            return null;
        }
        return [
            'cle' => is_string($ligne['cle']) ? $ligne['cle'] : null,
            'le' => is_string($ligne['le']) ? $ligne['le'] : null,
            'pas' => $ligne['pas'] === null ? null : (int) $ligne['pas'],
            'dispense' => (int) $ligne['dispense'],
        ];
    }

    /** Changement de téléphone : la nouvelle clé, et le pas du code qui l'a confirmée (rejeu). */
    public function poserCle(int $artisanId, string $cleChiffree, int $pas, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'UPDATE artisan SET second_facteur_cle = :c, second_facteur_le = :q, second_facteur_pas = :p WHERE id = :id',
            ['c' => $cleChiffree, 'q' => Dates::versBase($quand), 'p' => $pas, 'id' => $artisanId],
        );
    }

    /**
     * Installation : la clé ne s'écrit que si le compte n'en a pas. Deux installations en parallèle (PC et téléphone) :
     * la seconde n'écrase pas la première (revue du 2026-12-02).
     *
     * @return bool false si une clé était déjà là
     */
    public function poserPremiereCle(int $artisanId, string $cleChiffree, int $pas, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            'UPDATE artisan SET second_facteur_cle = :c, second_facteur_le = :q, second_facteur_pas = :p WHERE id = :id AND second_facteur_cle IS NULL',
            ['c' => $cleChiffree, 'q' => Dates::versBase($quand), 'p' => $pas, 'id' => $artisanId],
        ) === 1;
    }

    /** Les autres sessions du compte tombent ; rend le nouveau numéro, à poser dans la session qui reste. */
    public function avancerVersion(int $artisanId): int
    {
        return $this->base->transaction(function () use ($artisanId): int {
            $this->base->ecrire('UPDATE artisan SET version_session = version_session + 1 WHERE id = :id', ['id' => $artisanId]);
            return (int) $this->base->valeur('SELECT version_session FROM artisan WHERE id = :id', ['id' => $artisanId]);
        });
    }

    /**
     * Le pas d'un code accepté. Atomique : deux requêtes avec le même code (deux onglets, un rejeu) ne passent pas toutes
     * les deux ; la seconde ne touche aucune ligne.
     */
    public function avancerPas(int $artisanId, int $pas): bool
    {
        return $this->base->ecrire(
            'UPDATE artisan SET second_facteur_pas = :p WHERE id = :id AND second_facteur_cle IS NOT NULL AND (second_facteur_pas IS NULL OR second_facteur_pas < :p2)',
            ['p' => $pas, 'p2' => $pas, 'id' => $artisanId],
        ) === 1;
    }

    /** @param list<string> $empreintes les nouveaux codes ; les anciens, utilisés ou non, disparaissent */
    public function remplacerCodes(int $artisanId, array $empreintes, \DateTimeImmutable $quand): void
    {
        $this->base->transaction(function () use ($artisanId, $empreintes, $quand): void {
            $this->base->ecrire('DELETE FROM code_secours WHERE artisan_id = :id', ['id' => $artisanId]);
            foreach ($empreintes as $empreinte) {
                $this->base->ecrire(
                    'INSERT INTO code_secours (artisan_id, empreinte, cree_le) VALUES (:id, :e, :q)',
                    ['id' => $artisanId, 'e' => $empreinte, 'q' => Dates::versBase($quand)],
                );
            }
        });
    }

    /** Un code de secours encore libre de ce compte, marqué utilisé ; false s'il n'existe pas ou a déjà servi. */
    public function utiliserCode(int $artisanId, string $empreinte, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            'UPDATE code_secours SET utilise_le = :q WHERE artisan_id = :id AND empreinte = :e AND utilise_le IS NULL LIMIT 1',
            ['q' => Dates::versBase($quand), 'id' => $artisanId, 'e' => $empreinte],
        ) === 1;
    }

    public function codesRestants(int $artisanId): int
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM code_secours WHERE artisan_id = :id AND utilise_le IS NULL', ['id' => $artisanId]);
    }

    public function retenir(int $artisanId, string $selecteur, string $empreinte, int $versionSession, string $appareil, \DateTimeImmutable $expire, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'INSERT INTO appareil_retenu (artisan_id, selecteur, empreinte, version_session, appareil, expire_le, cree_le) VALUES (:id, :s, :e, :v, :a, :x, :q)',
            ['id' => $artisanId, 's' => $selecteur, 'e' => $empreinte, 'v' => $versionSession, 'a' => mb_substr($appareil, 0, 60), 'x' => Dates::versBase($expire), 'q' => Dates::versBase($quand)],
        );
    }

    /**
     * Les appareils encore valables du compte : pas expirés, posés avec le mot de passe actuel. Le plus récent d'abord.
     *
     * @return list<array{appareil: string, expire_le: string}>
     */
    public function appareils(int $artisanId, int $versionSession, \DateTimeImmutable $maintenant): array
    {
        /** @var list<array{appareil: string, expire_le: string}> */
        return $this->base->lire(
            'SELECT appareil, expire_le FROM appareil_retenu WHERE artisan_id = :id AND version_session = :v AND expire_le > :m ORDER BY cree_le DESC, id DESC',
            ['id' => $artisanId, 'v' => $versionSession, 'm' => Dates::versBase($maintenant)],
        );
    }

    /** Le dernier code de secours utilisé, s'il y en a un parmi les codes actuels. */
    public function dernierSecours(int $artisanId): ?string
    {
        $quand = $this->base->valeur('SELECT MAX(utilise_le) FROM code_secours WHERE artisan_id = :id', ['id' => $artisanId]);
        return is_string($quand) ? $quand : null;
    }

    /** @return array{artisan_id: int, empreinte: string, version_session: int, expire_le: string}|null */
    public function appareil(string $selecteur): ?array
    {
        $ligne = $this->base->un('SELECT artisan_id, empreinte, version_session, expire_le FROM appareil_retenu WHERE selecteur = :s', ['s' => $selecteur]);
        if ($ligne === null) {
            return null;
        }
        return [
            'artisan_id' => (int) $ligne['artisan_id'],
            'empreinte' => (string) $ligne['empreinte'],
            'version_session' => (int) $ligne['version_session'],
            'expire_le' => (string) $ligne['expire_le'],
        ];
    }

    public function noterEchec(int $artisanId, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('INSERT INTO second_facteur_echec (artisan_id, quand) VALUES (:id, :q)', ['id' => $artisanId, 'q' => Dates::versBase($quand)]);
    }

    /** @return array{nombre: int, dernier: string|null} les codes faux du compte depuis $depuis */
    public function echecs(int $artisanId, \DateTimeImmutable $depuis): array
    {
        $ligne = $this->base->un(
            'SELECT COUNT(*) AS nombre, MAX(quand) AS dernier FROM second_facteur_echec WHERE artisan_id = :id AND quand >= :d',
            ['id' => $artisanId, 'd' => Dates::versBase($depuis)],
        );
        return ['nombre' => (int) ($ligne['nombre'] ?? 0), 'dernier' => is_string($ligne['dernier'] ?? null) ? $ligne['dernier'] : null];
    }

    /** L'heure du code faux de ce rang (1 pour le premier) depuis $depuis ; null s'il n'y en a pas autant. */
    public function echecNumero(int $artisanId, \DateTimeImmutable $depuis, int $rang): ?string
    {
        $quand = $this->base->valeur(
            'SELECT quand FROM second_facteur_echec WHERE artisan_id = :id AND quand >= :d ORDER BY quand, id LIMIT 1 OFFSET ' . max(0, $rang - 1),
            ['id' => $artisanId, 'd' => Dates::versBase($depuis)],
        );
        return is_string($quand) ? $quand : null;
    }

    public function effacerEchecs(int $artisanId): void
    {
        $this->base->ecrire('DELETE FROM second_facteur_echec WHERE artisan_id = :id', ['id' => $artisanId]);
    }

    /** @return int le nombre d'appareils oubliés */
    public function oublierAppareils(int $artisanId): int
    {
        return $this->base->ecrire('DELETE FROM appareil_retenu WHERE artisan_id = :id', ['id' => $artisanId]);
    }

    /** Une demande de remise à zéro plus récente remplace celles encore ouvertes pour ce compte. */
    public function annulerRemises(int $artisanId): int
    {
        return $this->base->ecrire('DELETE FROM second_facteur_remise WHERE artisan_id = :id AND utilise_le IS NULL', ['id' => $artisanId]);
    }

    public function creerRemise(int $artisanId, int $demandeurId, string $empreinte, \DateTimeImmutable $quand, \DateTimeImmutable $expire): void
    {
        $this->base->ecrire(
            'INSERT INTO second_facteur_remise (artisan_id, demandeur_id, empreinte, cree_le, expire_le) VALUES (:a, :d, :e, :q, :x)',
            ['a' => $artisanId, 'd' => $demandeurId, 'e' => $empreinte, 'q' => Dates::versBase($quand), 'x' => Dates::versBase($expire)],
        );
    }

    /** @return array{id: int, artisan_id: int, demandeur_id: int}|null une demande ni servie ni expirée */
    public function remiseValide(string $empreinte, \DateTimeImmutable $maintenant): ?array
    {
        $ligne = $this->base->un(
            'SELECT id, artisan_id, demandeur_id FROM second_facteur_remise WHERE empreinte = :e AND utilise_le IS NULL AND expire_le > :m',
            ['e' => $empreinte, 'm' => Dates::versBase($maintenant)],
        );
        return $ligne === null ? null : ['id' => (int) $ligne['id'], 'artisan_id' => (int) $ligne['artisan_id'], 'demandeur_id' => (int) $ligne['demandeur_id']];
    }

    /** @return int 1 si la demande était encore ouverte : deux clics en même temps n'effacent qu'une fois */
    public function utiliserRemise(int $id, \DateTimeImmutable $quand): int
    {
        return $this->base->ecrire('UPDATE second_facteur_remise SET utilise_le = :q WHERE id = :id AND utilise_le IS NULL', ['q' => Dates::versBase($quand), 'id' => $id]);
    }

    /** L'expiration de la demande encore ouverte pour ce compte (base), ou null. */
    public function remiseEnAttente(int $artisanId, \DateTimeImmutable $maintenant): ?string
    {
        $expire = $this->base->valeur(
            'SELECT MAX(expire_le) FROM second_facteur_remise WHERE artisan_id = :id AND utilise_le IS NULL AND expire_le > :m',
            ['id' => $artisanId, 'm' => Dates::versBase($maintenant)],
        );
        return is_string($expire) ? $expire : null;
    }

    /**
     * Remise à zéro : clé, pas, codes de secours, appareils retenus ; le numéro de session avance, les sessions ouvertes
     * du compte tombent. La dispense reste : elle se règle à part.
     */
    public function effacer(int $artisanId): void
    {
        $this->base->transaction(function () use ($artisanId): void {
            $this->base->ecrire('DELETE FROM code_secours WHERE artisan_id = :id', ['id' => $artisanId]);
            $this->base->ecrire('DELETE FROM appareil_retenu WHERE artisan_id = :id', ['id' => $artisanId]);
            $this->base->ecrire('DELETE FROM second_facteur_echec WHERE artisan_id = :id', ['id' => $artisanId]);
            $this->base->ecrire(
                'UPDATE artisan SET second_facteur_cle = NULL, second_facteur_le = NULL, second_facteur_pas = NULL, version_session = version_session + 1 WHERE id = :id',
                ['id' => $artisanId],
            );
        });
    }

    /** Soumis de nouveau au code : ses sessions entrées au mot de passe seul tombent (revue du 2026-12-02). */
    public function dispenser(int $artisanId, bool $dispense): void
    {
        $this->base->ecrire(
            'UPDATE artisan SET second_facteur_dispense = :d' . ($dispense ? '' : ', version_session = version_session + 1') . ' WHERE id = :id',
            ['d' => $dispense ? 1 : 0, 'id' => $artisanId],
        );
    }

    /** Lu à chaque ouverture de session : un changement fait par SQL vaut à la connexion suivante. Ligne absente : coupé. */
    public function interrupteur(): bool
    {
        return (int) $this->base->valeur('SELECT allume FROM interrupteur WHERE nom = :n', ['n' => self::INTERRUPTEUR]) === 1;
    }

    /**
     * Allumé : les sessions d'équipe non dispensées, ouvertes au mot de passe seul pendant la coupure, tombent ; chacun
     * repasse par le code (revue du 2026-12-02). Les comptes d'artisans ne sont pas touchés.
     *
     * @return bool false si la ligne de l'interrupteur manque (rien n'a changé)
     */
    public function basculer(bool $allume, \DateTimeImmutable $quand): bool
    {
        return $this->base->transaction(function () use ($allume, $quand): bool {
            $existe = (int) $this->base->valeur('SELECT COUNT(*) FROM interrupteur WHERE nom = :n', ['n' => self::INTERRUPTEUR]) === 1;
            if (!$existe) {
                return false;
            }
            $this->base->ecrire(
                'UPDATE interrupteur SET allume = :a, change_le = :q WHERE nom = :n',
                ['a' => $allume ? 1 : 0, 'q' => Dates::versBase($quand), 'n' => self::INTERRUPTEUR],
            );
            if ($allume) {
                $this->base->ecrire(
                    "UPDATE artisan SET version_session = version_session + 1 WHERE second_facteur_dispense = 0 AND (administrateur = 1 OR role IN ('moderateur', 'commercial'))",
                );
            }
            return true;
        });
    }

    /** @return int le nombre de comptes d'équipe dispensés */
    public function dispenses(): int
    {
        return (int) $this->base->valeur(
            "SELECT COUNT(*) FROM artisan WHERE second_facteur_dispense = 1 AND (administrateur = 1 OR role IN ('moderateur', 'commercial'))",
        );
    }
}
