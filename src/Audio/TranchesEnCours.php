<?php

declare(strict_types=1);

namespace OffreGen\Audio;

/**
 * Les tranches d'une dictée reçues pendant qu'on parle (docs/plans/2026-12-01_envoi-reseau-faible/PLAN-C.md) :
 * <racine>/<artisan_id>/<cle>/<n>, une tranche d'une seconde de MediaRecorder par fichier, n sur 5 chiffres.
 * Rien n'est transcrit ici : la dictée n'existe qu'à l'assemblage, après « Terminer » (règle C7 de Xavier).
 */
final class TranchesEnCours
{
    /** Le format de la clé que le téléphone donne à sa dictée, le même que celui de /import. */
    public const FORMAT_CLE = '/^\d{10,16}-[a-z0-9]{1,12}$/D';

    public const PAR_PAQUET = 60;
    public const OCTETS_PAQUET = 8 * 1024 * 1024;
    public const OCTETS_TRANCHE = 1024 * 1024;
    public const PAR_DICTEE = 4000;
    public const OCTETS_DICTEE = 60 * 1024 * 1024;
    public const DICTEES_PAR_ARTISAN = 3;
    /** Au-delà, une dictée en cours sans nouvelle peut céder sa place à une nouvelle (evincerInactives). */
    public const INACTIVE_SECONDES = 300;
    /** StockageAudio range au plus neuf parties (<uuid>, <uuid>-2 … <uuid>-9). */
    public const PARTIES_MAX = 9;

    public function __construct(private readonly string $racine)
    {
    }

    /**
     * Range les tranches d'un paquet. Une tranche déjà là n'est pas réécrite : un paquet renvoyé après une réponse
     * perdue ne change rien.
     *
     * @param list<int> $tailles la taille de chaque tranche du paquet, dans l'ordre
     * @return int tranches reçues d'affilée depuis 0
     * @throws TrancheRefusee
     */
    public function recevoir(int $artisanId, string $cle, int $debut, array $tailles, string $cheminPaquet): int
    {
        $dossier = $this->dossier($artisanId, $cle);
        if ($debut < 0 || $tailles === []) {
            throw new TrancheRefusee('Paquet mal formé.', 422);
        }
        if (count($tailles) > self::PAR_PAQUET || $debut + count($tailles) > self::PAR_DICTEE) {
            throw new TrancheRefusee('Trop de morceaux.', 413);
        }
        foreach ($tailles as $taille) {
            if ($taille < 1) {
                throw new TrancheRefusee('Paquet mal formé.', 422);
            }
            if ($taille > self::OCTETS_TRANCHE) {
                throw new TrancheRefusee('Morceau trop gros.', 413);
            }
        }
        $somme = array_sum($tailles);
        if ($somme > self::OCTETS_PAQUET) {
            throw new TrancheRefusee('Paquet trop gros.', 413);
        }
        if (!is_file($cheminPaquet) || filesize($cheminPaquet) !== $somme) {
            throw new TrancheRefusee('Paquet mal formé.', 422);
        }
        // Sous verrou (revue C, I1) : sans lui, des paquets simultanés passaient tous le compte des dictées et le
        // plafond d'octets avant qu'aucun n'ait écrit (15 dictées ouvertes au lieu de 3, constaté).
        return $this->sousVerrou($artisanId, function () use ($artisanId, $cle, $dossier, $debut, $tailles, $somme, $cheminPaquet): int {
            if (!is_dir($dossier)) {
                if (count($this->dictees($artisanId)) >= self::DICTEES_PAR_ARTISAN) {
                    $this->evincerInactives($artisanId);
                }
                if (count($this->dictees($artisanId)) >= self::DICTEES_PAR_ARTISAN) {
                    throw new TrancheRefusee('Trop de dictées en cours.', 413);
                }
            } elseif ($this->octets($dossier) + $somme > self::OCTETS_DICTEE) {
                throw new TrancheRefusee('Dictée trop grosse.', 413);
            }
            if (!is_dir($dossier) && !mkdir($dossier, 0700, true) && !is_dir($dossier)) {
                throw new \RuntimeException("Dossier des tranches impossible à créer : $dossier");
            }
            $this->ecrire($dossier, $debut, $tailles, $cheminPaquet);
            // Le dossier date de la dernière tranche reçue : c'est l'heure que lisent la purge et l'éviction.
            touch($dossier);
            return $this->recues($artisanId, $cle);
        });
    }

    /** @param list<int> $tailles */
    private function ecrire(string $dossier, int $debut, array $tailles, string $cheminPaquet): void
    {
        $flux = fopen($cheminPaquet, 'rb');
        if ($flux === false) {
            throw new \RuntimeException('Paquet illisible.');
        }
        try {
            foreach ($tailles as $i => $taille) {
                $octets = $taille > 0 ? fread($flux, $taille) : false;
                if ($octets === false || strlen($octets) !== $taille) {
                    throw new \RuntimeException('Paquet illisible.');
                }
                $chemin = $dossier . '/' . self::nom($debut + $i);
                if (is_file($chemin)) {
                    continue;
                }
                // Écrite à côté puis renommée : une tranche à moitié écrite n'existe jamais sous son nom.
                $provisoire = $chemin . '.' . bin2hex(random_bytes(4));
                if (file_put_contents($provisoire, $octets) !== $taille || !chmod($provisoire, 0600) || !rename($provisoire, $chemin)) {
                    @unlink($provisoire);
                    throw new \RuntimeException("Tranche impossible à ranger : $chemin");
                }
            }
        } finally {
            fclose($flux);
        }
    }

    /** @return int tranches reçues d'affilée depuis 0 (un trou arrête le compte) */
    public function recues(int $artisanId, string $cle): int
    {
        $dossier = $this->dossier($artisanId, $cle);
        $n = 0;
        while ($n < self::PAR_DICTEE && is_file($dossier . '/' . self::nom($n))) {
            $n++;
        }
        return $n;
    }

    /**
     * Met bout à bout les tranches de chaque partie (une partie : un enregistrement continué après une pause).
     *
     * @param list<int> $parties le numéro de la première tranche de chaque partie : [0], ou [0, 412]…
     * @return list<string> un fichier par partie, dans le dossier de la dictée (effacé par oublier())
     * @throws TrancheRefusee 409 si une tranche manque ou dépasse le total, 422 si les parties sont fausses
     */
    public function assembler(int $artisanId, string $cle, int $total, array $parties): array
    {
        $dossier = $this->dossier($artisanId, $cle);
        if ($total < 1 || $total > self::PAR_DICTEE || $parties === [] || $parties[0] !== 0 || count($parties) > self::PARTIES_MAX) {
            throw new TrancheRefusee('Dictée mal décrite.', 422);
        }
        foreach ($parties as $k => $debut) {
            if ($debut >= $total || ($k > 0 && $debut <= $parties[$k - 1])) {
                throw new TrancheRefusee('Dictée mal décrite.', 422);
            }
        }
        // Sous verrou, et sous un nom propre à chaque assemblage (revue C, I2) : deux « Terminer » simultanés (réponse
        // perdue, puis « Réessayer ») n'écrivent plus dans le même fichier. La clé unique (artisan_id, cle_client) de la
        // base empêche de toute façon une seconde dictée.
        return $this->sousVerrou($artisanId, function () use ($artisanId, $cle, $dossier, $total, $parties): array {
            if ($this->recues($artisanId, $cle) !== $total || is_file($dossier . '/' . self::nom($total))) {
                throw new TrancheRefusee('Il manque des morceaux de la dictée.', 409);
            }
            $marque = bin2hex(random_bytes(4));
            $fichiers = [];
            foreach ($parties as $k => $debut) {
                $fichiers[] = $this->assemblerPartie($dossier, $debut, $parties[$k + 1] ?? $total, $dossier . '/partie-' . ($k + 1) . '-' . $marque);
            }
            return $fichiers;
        });
    }

    private function assemblerPartie(string $dossier, int $debut, int $fin, string $chemin): string
    {
        $sortie = fopen($chemin, 'wb');
        if ($sortie === false) {
            throw new \RuntimeException("Partie impossible à écrire : $chemin");
        }
        try {
            for ($n = $debut; $n < $fin; $n++) {
                $entree = fopen($dossier . '/' . self::nom($n), 'rb');
                if ($entree === false || stream_copy_to_stream($entree, $sortie) === false) {
                    throw new \RuntimeException("Tranche illisible : $n");
                }
                fclose($entree);
            }
        } finally {
            fclose($sortie);
        }
        chmod($chemin, 0600);
        return $chemin;
    }

    public function oublier(int $artisanId, string $cle): void
    {
        $dossier = $this->dossier($artisanId, $cle);
        $this->sousVerrou($artisanId, static fn () => self::effacer($dossier));
    }

    /**
     * Une seule requête à la fois par artisan dans ses dictées en cours : le compte, le plafond et l'écriture ne se
     * croisent plus. Le verrou est un fichier à côté des dossiers des artisans (la purge ne lit que les dossiers).
     *
     * @template T
     * @param callable(): T $travail
     * @return T
     */
    private function sousVerrou(int $artisanId, callable $travail): mixed
    {
        if (!is_dir($this->racine) && !mkdir($this->racine, 0700, true) && !is_dir($this->racine)) {
            throw new \RuntimeException("Dossier des tranches impossible à créer : {$this->racine}");
        }
        $verrou = fopen($this->racine . '/' . $artisanId . '.verrou', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new \RuntimeException('Verrou des tranches impossible à prendre.');
        }
        try {
            return $travail();
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    /**
     * Libère la place des dictées sans nouvelle depuis INACTIVE_SECONDES (revue C, I4) : abandonnée, trop courte, ou
     * envoyée entière après un repli. Une dictée vivante envoie un paquet toutes les 5 s, et réessaie au plus toutes
     * les 30 s quand le réseau coupe ; si elle revient après l'éviction, « Terminer » reçoit 409 et le téléphone envoie
     * le fichier entier.
     */
    private function evincerInactives(int $artisanId): void
    {
        foreach ($this->dictees($artisanId) as $dictee) {
            clearstatcache(true, $dictee);
            if (filemtime($dictee) < time() - self::INACTIVE_SECONDES) {
                self::effacer($dictee);
            }
        }
    }

    /** @return int dictées effacées, celles dont la dernière tranche est arrivée avant $avant */
    public function purger(\DateTimeImmutable $avant): int
    {
        $effacees = 0;
        foreach (glob($this->racine . '/*', GLOB_ONLYDIR) ?: [] as $artisan) {
            foreach (glob($artisan . '/*', GLOB_ONLYDIR) ?: [] as $dictee) {
                clearstatcache(true, $dictee);
                if (filemtime($dictee) < $avant->getTimestamp()) {
                    self::effacer($dictee);
                    $effacees++;
                }
            }
            @rmdir($artisan);
        }
        return $effacees;
    }

    private function dossier(int $artisanId, string $cle): string
    {
        if ($artisanId < 1 || preg_match(self::FORMAT_CLE, $cle) !== 1) {
            throw new TrancheRefusee('Dictée inconnue.', 422);
        }
        return $this->racine . '/' . $artisanId . '/' . $cle;
    }

    /** @return list<string> */
    private function dictees(int $artisanId): array
    {
        return glob($this->racine . '/' . $artisanId . '/*', GLOB_ONLYDIR) ?: [];
    }

    private function octets(string $dossier): int
    {
        $total = 0;
        foreach (glob($dossier . '/[0-9][0-9][0-9][0-9][0-9]') ?: [] as $tranche) {
            $total += (int) filesize($tranche);
        }
        return $total;
    }

    private static function nom(int $n): string
    {
        return sprintf('%05d', $n);
    }

    private static function effacer(string $dossier): void
    {
        foreach (glob($dossier . '/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        if (is_dir($dossier)) {
            rmdir($dossier);
        }
    }
}
