<?php

declare(strict_types=1);

namespace OffreGen\Affiche;

use OffreGen\Donnees\DepotAffiches;
use Psr\Clock\ClockInterface;

/**
 * Les affiches de l'équipe (docs/plans/2026-12-11_affiches-qr) : un lot préparé dans l'administration, un code par
 * affiche imprimée (D-0263) ; la remise d'une affiche à un lieu (D-0262, lot 4).
 */
final class Affiches
{
    public const FORMATS = ['A4', 'A3'];
    public const LOT_MAX = 200;
    /** « Annuler » une remise : seulement la dernière de l'affiche, et dans ce délai (une erreur de toucher se voit tout de suite). */
    public const ANNULER_MINUTES = 10;
    public const NOM_MAX = 120;
    public const LOCALITE_MAX = 80;

    public function __construct(private readonly DepotAffiches $depot, private readonly ClockInterface $horloge)
    {
    }

    /** Un lot de $nombre codes neufs ; le contrôleur a déjà vérifié le nombre et le format. */
    public function preparerLot(int $nombre, string $format, int $acteurId): int
    {
        if ($nombre < 1 || $nombre > self::LOT_MAX || !in_array($format, self::FORMATS, true)) {
            throw new \InvalidArgumentException("Lot refusé : $nombre affiches, format $format.");
        }
        // Des listes de chaînes, pas des clés de tableau : un code tout en chiffres (« 23456 ») y deviendrait un entier.
        $codes = [];
        while (count($codes) < $nombre) {
            $tires = [];
            while (count($codes) + count($tires) < $nombre) {
                $code = Codes::tirer();
                if (!in_array($code, $codes, true) && !in_array($code, $tires, true)) {
                    $tires[] = $code;
                }
            }
            $pris = $this->depot->codesPris($tires);
            foreach ($tires as $code) {
                if (!in_array($code, $pris, true)) {
                    $codes[] = $code;
                }
            }
        }
        return $this->depot->creerLot($format, $codes, $acteurId, \DateTimeImmutable::createFromInterface($this->horloge->now()));
    }

    /**
     * Remet l'affiche à un lieu connu ($lieuId) ou à un lieu nouveau ($nom, $localite), au nom de $acteurId. Une affiche
     * déjà posée à ce lieu n'y est pas remise une seconde fois.
     *
     * @return array{remise: int, nom: string, deja: bool}|null null si l'affiche ou le lieu n'existent pas
     * @throws \InvalidArgumentException nom ou localité vides ou trop longs
     */
    public function remettre(string $code, ?int $lieuId, ?string $nom, ?string $localite, int $acteurId): ?array
    {
        $affiche = $this->depot->affiche($code);
        if ($affiche === null) {
            return null;
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        if ($lieuId !== null) {
            $lieu = $this->depot->lieu($lieuId);
            if ($lieu === null) {
                return null;
            }
        } else {
            $nom = trim((string) $nom);
            $localite = trim((string) $localite);
            if ($nom === '' || mb_strlen($nom) > self::NOM_MAX || $localite === '' || mb_strlen($localite) > self::LOCALITE_MAX) {
                throw new \InvalidArgumentException('Le nom du lieu et sa localité sont nécessaires.');
            }
            $lieu = ['id' => $this->depot->creerLieu($nom, $localite, $acteurId, $maintenant), 'nom' => $nom, 'localite' => $localite];
        }
        $actuel = $this->depot->lieuActuel($affiche['id']);
        if ($actuel !== null && $actuel['lieu'] === $lieu['id']) {
            return ['remise' => $actuel['remise'], 'nom' => $lieu['nom'], 'deja' => true];
        }
        return ['remise' => $this->depot->creerRemise($affiche['id'], $lieu['id'], $acteurId, $maintenant), 'nom' => $lieu['nom'], 'deja' => false];
    }

    /** Défait la dernière remise de l'affiche, si elle a moins de dix minutes ; l'affiche revient au lieu d'avant. */
    public function annulerRemise(string $code, int $remiseId): bool
    {
        $affiche = $this->depot->affiche($code);
        if ($affiche === null) {
            return false;
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        return $this->depot->annulerRemise($affiche['id'], $remiseId, $maintenant->modify('-' . self::ANNULER_MINUTES . ' minutes'), $maintenant);
    }
}
