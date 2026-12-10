<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

/**
 * Avant de passer le compte Payrexx en Live (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, E3 ; PLAN, lot 10) : les
 * abonnements d'essai encore ouverts, à résilier en bloc par `bin/payrexx resilier-essais`. Un abonnement d'essai porte
 * une référence du site de test (« test-… ») ou de l'essai de bin/payrexx (« essai-… ») ; tout autre est laissé.
 */
final class EssaisPayrexx
{
    public const PREFIXES = ['test-', 'essai-'];
    private const FINIS = ['cancelled', 'failed'];

    /**
     * @param array<mixed> $abonnements la réponse de Payrexx::abonnements()
     * @return list<array{id: int, reference: string, statut: string}>
     */
    public static function aResilier(array $abonnements): array
    {
        $liste = [];
        foreach ($abonnements as $a) {
            if (!is_array($a)) {
                continue;
            }
            $id = WebhookPayrexx::entier($a['id'] ?? null);
            $reference = $a['referenceId'] ?? (is_array($a['invoice'] ?? null) ? ($a['invoice']['referenceId'] ?? null) : null);
            $statut = is_string($a['status'] ?? null) ? $a['status'] : '';
            if ($id === null || !is_string($reference) || in_array($statut, self::FINIS, true)) {
                continue;
            }
            foreach (self::PREFIXES as $prefixe) {
                if (str_starts_with($reference, $prefixe)) {
                    $liste[] = ['id' => $id, 'reference' => $reference, 'statut' => $statut];
                    break;
                }
            }
        }
        return $liste;
    }
}
