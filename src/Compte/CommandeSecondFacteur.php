<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Http\Conteneur;

/**
 * bin/second-facteur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 8 ; SPEC 9, 12, 13) : la porte de secours par
 * SSH quand le seul administrateur est bloqué, l'interrupteur général et les dispenses, sans écran (Xavier, 02.12).
 *
 *   bin/second-facteur <courriel> reinitialiser|dispenser|soumettre|etat
 *   bin/second-facteur --tous couper|allumer|etat
 */
final class CommandeSecondFacteur
{
    public const USAGE = "Usage : bin/second-facteur <courriel> reinitialiser|dispenser|soumettre|etat\n        bin/second-facteur --tous couper|allumer|etat\n";
    private const DETAIL = 'bin/second-facteur';

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * @param list<string> $arguments ceux qui suivent le nom de la commande
     * @return array{code: int, sortie: string}
     */
    public function executer(array $arguments): array
    {
        [$cible, $geste] = [$arguments[0] ?? '', $arguments[1] ?? ''];
        if (count($arguments) !== 2) {
            return ['code' => 2, 'sortie' => self::USAGE];
        }
        if ($cible === '--tous') {
            return $this->tous($geste);
        }
        $compte = $this->c->artisans()->parCourriel($cible);
        if ($compte === null) {
            return ['code' => 1, 'sortie' => "Aucun compte avec le courriel $cible.\n"];
        }
        if (!SecondFacteur::equipe($compte)) {
            return ['code' => 1, 'sortie' => "$cible n'est pas un compte d'équipe : il n'a pas de second facteur.\n"];
        }
        $id = $compte['id'];
        $sf = $this->c->secondFacteur();
        $alertes = $this->c->alertesSecondFacteur();
        return match ($geste) {
            'reinitialiser' => $this->fait(static function () use ($sf, $alertes, $id): void {
                $sf->reinitialiser($id);
                $alertes->prevenir(AlertesSecondFacteur::REMIS_A_ZERO, $id, $id, self::DETAIL);
            }, "$cible : second facteur remis à zéro, sessions fermées. L'application se réinstalle à sa prochaine connexion.\n"),
            'dispenser' => $this->fait(static function () use ($sf, $alertes, $id): void {
                $sf->dispenser($id, true);
                $alertes->prevenir(AlertesSecondFacteur::DISPENSE, $id, $id, self::DETAIL);
            }, "$cible : dispensé du code, le mot de passe seul suffit. La fiche de l'équipe le montre.\n"),
            'soumettre' => $this->fait(static function () use ($sf, $alertes, $id): void {
                $sf->dispenser($id, false);
                $alertes->prevenir(AlertesSecondFacteur::SOUMIS, $id, $id, self::DETAIL);
            }, "$cible : le code est de nouveau demandé.\n"),
            'etat' => ['code' => 0, 'sortie' => $this->etatCompte($cible, $id)],
            default => ['code' => 2, 'sortie' => self::USAGE],
        };
    }

    /** @return array{code: int, sortie: string} */
    private function tous(string $geste): array
    {
        $sf = $this->c->secondFacteur();
        return match ($geste) {
            'couper' => $sf->basculer(false)
                ? ['code' => 0, 'sortie' => "Second facteur coupé pour tous les comptes : le mot de passe seul suffit. Le bandeau rouge le rappelle aux administrateurs.\n"]
                : self::sansInterrupteur(),
            'allumer' => $sf->basculer(true)
                ? ['code' => 0, 'sortie' => "Second facteur allumé : les sessions d'équipe non dispensées sont fermées, chacun tape son code à la prochaine connexion.\n"]
                : self::sansInterrupteur(),
            'etat' => ['code' => 0, 'sortie' => 'Interrupteur : ' . ($sf->interrupteurAllume() ? 'allumé' : 'coupé') . ' ; comptes dispensés : ' . $sf->dispenses() . ".\n"],
            default => ['code' => 2, 'sortie' => self::USAGE],
        };
    }

    /** @return array{code: int, sortie: string} */
    private static function sansInterrupteur(): array
    {
        return ['code' => 1, 'sortie' => "La ligne second_facteur manque dans la table interrupteur : la migration Version20261202120001 est-elle jouée ?\n"];
    }

    /**
     * @param \Closure(): void $geste
     * @return array{code: int, sortie: string}
     */
    private function fait(\Closure $geste, string $message): array
    {
        $geste();
        return ['code' => 0, 'sortie' => $message];
    }

    private function etatCompte(string $courriel, int $id): string
    {
        $sf = $this->c->secondFacteur();
        $r = $sf->resume($id);
        $installe = $r['installe_le'] === null ? 'pas installé' : 'installé le ' . $r['installe_le']->format('Y-m-d');
        return "$courriel : $installe ; codes de secours : {$r['codes']} ; appareils retenus : " . count($sf->appareils($id))
            . ' ; dispensé : ' . ($r['dispense'] ? 'oui' : 'non') . ' ; interrupteur : ' . ($sf->interrupteurAllume() ? 'allumé' : 'coupé') . ".\n";
    }
}
