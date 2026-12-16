<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Le passage de Solo à Équipe (comptes Équipe, D-0357) : la part non utilisée de la période Solo payée est déduite du
 * premier paiement d'Équipe, au jour près, arrondie aux 5 centimes en faveur du client (D-0112), donc vers le haut.
 * Exemple du prototype : Solo au mois, 39 francs payés du 1er au 31 décembre (31 jours), passage le 14 : 18 jours non
 * utilisés, 3900 × 18 / 31 = 2264,5 centimes, arrondi à 2265.
 */
final class Prorata
{
    /**
     * @param int $paye ce que le client a payé pour la période, en centimes
     * @param \DateTimeImmutable $debut le premier jour de la période payée
     * @param \DateTimeImmutable $fin le jour où la période suivante commence
     * @param \DateTimeImmutable $jour le jour du passage
     * @return array{centimes: int, jours: int} la déduction et les jours non utilisés, le jour du passage compris
     */
    public static function deduction(int $paye, \DateTimeImmutable $debut, \DateTimeImmutable $fin, \DateTimeImmutable $jour): array
    {
        $total = self::jours($debut, $fin);
        if ($total <= 0 || $paye <= 0 || $jour >= $fin) {
            return ['centimes' => 0, 'jours' => 0];
        }
        $restants = min($total, self::jours(max($jour, $debut), $fin));
        // Arrondi aux 5 centimes vers le haut, en entiers : aucun flottant entre le client et sa facture.
        $centimes = intdiv($paye * $restants + 5 * $total - 1, 5 * $total) * 5;
        return ['centimes' => min($paye, $centimes), 'jours' => $restants];
    }

    /** Les jours entiers entre deux dates (minuit à minuit), quelle que soit l'heure portée. */
    private static function jours(\DateTimeImmutable $de, \DateTimeImmutable $a): int
    {
        $d = new \DateTimeImmutable($de->format('Y-m-d'), new \DateTimeZone('UTC'));
        $f = new \DateTimeImmutable($a->format('Y-m-d'), new \DateTimeZone('UTC'));
        return (int) round(($f->getTimestamp() - $d->getTimestamp()) / 86400);
    }
}
