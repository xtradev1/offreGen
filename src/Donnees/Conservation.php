<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Durées de conservation des données de personnes qui n'appartiennent à aucun compte (audit du 2026-12-15, registre
 * D-0414 : proposition acceptée par Xavier, « on adaptera »). Appliquées chaque nuit par bin/supprimer-demos. Le
 * journal de l'administration est gardé : il prouve qui a fait quoi.
 */
final class Conservation
{
    public const JOURNAL_CONNEXIONS_MOIS = 12;
    public const CONTACTS_MOIS = 12;
    /** Une fiche de prospect sans action depuis ce temps, et qui n'est pas devenue un compte. */
    public const PROSPECTS_MOIS = 24;

    public function __construct(private readonly Base $base)
    {
    }

    /** @return array{connexions: int, contacts: int, prospects: int} lignes effacées */
    public function purger(\DateTimeImmutable $maintenant): array
    {
        $avant = static fn (int $mois): string => Dates::versBase($maintenant->modify("-$mois months"));
        return [
            'connexions' => $this->base->ecrire('DELETE FROM journal_connexion WHERE quand < :d', ['d' => $avant(self::JOURNAL_CONNEXIONS_MOIS)]),
            // Une réservation à venir se garde, même prise il y a longtemps.
            'contacts' => $this->base->ecrire('DELETE FROM contact_site WHERE cree_le < :d AND (creneau IS NULL OR creneau < :d2)',
                ['d' => $avant(self::CONTACTS_MOIS), 'd2' => $avant(self::CONTACTS_MOIS)]),
            // Ses notes partent avec elle (clé étrangère en cascade).
            'prospects' => $this->base->ecrire('DELETE FROM prospect WHERE derniere_action_le < :d AND compte_id IS NULL', ['d' => $avant(self::PROSPECTS_MOIS)]),
        ];
    }
}
