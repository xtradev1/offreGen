<?php

declare(strict_types=1);

namespace OffreGen\Facture;

/**
 * La période de la tuile « Payées » (refonte 2026-12, D-0142) : ce mois, ce trimestre, cette année, jours compris.
 */
final class Periode
{
    public const NOMS = ['mois' => 'Ce mois', 'trimestre' => 'Ce trimestre', 'annee' => 'Cette année'];

    /** Un nom inconnu vaut « mois ». */
    public static function nom(string $nom): string
    {
        return array_key_exists($nom, self::NOMS) ? $nom : 'mois';
    }

    /** @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} le premier et le dernier jour de la période */
    public static function depuis(string $nom, \DateTimeImmutable $aujourdhui): array
    {
        $jour = $aujourdhui->setTime(0, 0);
        $an = (int) $jour->format('Y');
        $mois = (int) $jour->format('n');
        return match (self::nom($nom)) {
            'annee' => [$jour->setDate($an, 1, 1), $jour->setDate($an, 12, 31)],
            'trimestre' => (static function () use ($jour, $an, $mois): array {
                $premier = intdiv($mois - 1, 3) * 3 + 1;
                $debut = $jour->setDate($an, $premier, 1);
                return [$debut, $debut->modify('+3 months')->modify('-1 day')];
            })(),
            default => [$jour->setDate($an, $mois, 1), $jour->setDate($an, $mois, 1)->modify('last day of this month')],
        };
    }
}
