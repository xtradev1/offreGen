<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement;

/**
 * Ce que lit le cron des rappels de fin d'offres gratuites (bin/rappeler-gratuits), tous comptes confondus : les
 * comptes qui peuvent encore en recevoir un, les dictées qui comptent dans le plafond de chacun, et la date de chaque
 * rappel. Le bilan d'un compte (offres, total, minutes) se lit ensuite par ses dépôts à lui, avec sa portée.
 *
 * @phpstan-type CompteARappeler array{id: int, courriel: string, demo: int, offres_max: int, essai_fin: string|null, role: string|null, administrateur: int, rappel_gratuit_4_le: string|null, rappel_gratuit_5_le: string|null, rappel_gratuit_j2_le: string|null, rappel_gratuit_j7_le: string|null}
 */
final class DepotRappelsGratuits
{
    /** Les quatre rappels, dans l'ordre où ils tombent, et leur colonne : 4e offre, 5e offre, 2 jours, 7 jours. */
    public const COLONNES = [
        'r4' => 'rappel_gratuit_4_le',
        'r5' => 'rappel_gratuit_5_le',
        'j2' => 'rappel_gratuit_j2_le',
        'j7' => 'rappel_gratuit_j7_le',
    ];

    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Les comptes gratuits (mêmes conditions que Compte\CompteGratuit::est) à qui un rappel peut encore partir : mot de
     * passe créé, case des réglages cochée, dernier rappel pas encore noté, aucun abonnement en attente ou payé (ni payé
     * puis annulé : un compte remboursé a déjà pris sa garantie, que le rappel des deux jours promet), et au plus une
     * offre gratuite restante. Un plafond d'une seule offre n'a pas de rappel : les textes parlent de plusieurs.
     *
     * @return list<CompteARappeler>
     */
    public function comptes(): array
    {
        /** @var list<CompteARappeler> */
        return $this->base->lire(
            'SELECT a.id, a.courriel, a.demo, a.offres_max, a.essai_fin, a.role, a.administrateur,
                    a.rappel_gratuit_4_le, a.rappel_gratuit_5_le, a.rappel_gratuit_j2_le, a.rappel_gratuit_j7_le
             FROM artisan a
             WHERE a.demo = 0 AND a.offres_max >= 2 AND a.essai_fin IS NULL AND a.role IS NULL AND a.administrateur = 0
               AND a.acces_en_attente = 0 AND a.courriel_rappels_gratuits = 1 AND a.rappel_gratuit_j7_le IS NULL
               AND NOT EXISTS (SELECT 1 FROM abonnement b WHERE b.artisan_id = a.id AND (b.statut IN (:attente, :paye) OR b.paye_le IS NOT NULL))
               AND (SELECT COUNT(*) FROM enregistrement e WHERE e.artisan_id = a.id AND e.statut <> :echec) + 1 >= a.offres_max
             ORDER BY a.id',
            ['attente' => Abonnement::ATTENTE, 'paye' => Abonnement::PAYE, 'echec' => Statut::ECHEC],
        );
    }

    /**
     * Les dictées du compte qui comptent dans son plafond (toutes sauf les échecs, comme DepotEnregistrements::recus),
     * dans l'ordre de réception, avec l'heure de création de leur offre (null : pas encore prête).
     *
     * @return list<array{recu_le: string, offre_le: string|null}>
     */
    public function dictees(int $artisanId): array
    {
        /** @var list<array{recu_le: string, offre_le: string|null}> */
        return $this->base->lire(
            'SELECT e.recu_le, o.cree_le AS offre_le
             FROM enregistrement e LEFT JOIN offre o ON o.enregistrement_id = e.id AND o.artisan_id = e.artisan_id
             WHERE e.artisan_id = :a AND e.statut <> :echec
             ORDER BY e.recu_le, e.id',
            ['a' => $artisanId, 'echec' => Statut::ECHEC],
        );
    }

    /**
     * Note un rappel avant de l'envoyer, en une requête : deux passages du cron en même temps n'en envoient qu'un. Les
     * rappels précédents encore vides sont notés du même coup, sans envoi : un compte en retard sur plusieurs rappels
     * ne reçoit que le dernier dû. Les conditions d'envoi sont relues dans la requête : un abonnement demandé ou la
     * case décochée entre la lecture et l'envoi arrêtent le rappel.
     *
     * @param key-of<self::COLONNES> $rappel
     * @return bool vrai si ce passage a gagné le droit d'envoyer
     */
    public function noter(int $artisanId, string $rappel, \DateTimeImmutable $quand): bool
    {
        $colonnes = array_values(self::COLONNES);
        $rang = (int) array_search(self::COLONNES[$rappel], $colonnes, true);
        $q = Dates::versBase($quand);
        $poses = [self::COLONNES[$rappel] . ' = :q'];
        $parametres = ['q' => $q];
        foreach (array_slice($colonnes, 0, $rang) as $i => $precedente) {
            $poses[] = "$precedente = COALESCE($precedente, :q$i)";
            $parametres["q$i"] = $q;
        }
        return $this->base->ecrire(
            'UPDATE artisan SET ' . implode(', ', $poses) . '
             WHERE id = :a AND ' . self::COLONNES[$rappel] . ' IS NULL AND courriel_rappels_gratuits = 1 AND acces_en_attente = 0
               AND NOT EXISTS (SELECT 1 FROM abonnement b WHERE b.artisan_id = artisan.id AND (b.statut IN (:attente, :paye) OR b.paye_le IS NOT NULL))',
            $parametres + ['a' => $artisanId, 'attente' => Abonnement::ATTENTE, 'paye' => Abonnement::PAYE],
        ) === 1;
    }
}
