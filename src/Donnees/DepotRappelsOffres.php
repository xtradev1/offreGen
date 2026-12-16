<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Ce que lit le cron du suivi des offres (bin/rappeler-offres), tous comptes confondus : les artisans qui ont des
 * offres envoyées sans réponse, et la date de leur dernier courriel groupé. Le contenu de chaque compte se lit ensuite
 * par ses dépôts à lui (DepotOffres, DepotSuiviOffres), avec sa portée.
 */
final class DepotRappelsOffres
{
    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Les comptes qui ont au moins une offre envoyée, ni acceptée ni refusée, ni archivée ni supprimée ; classée
     * comprise, pour la nommer une fois dans le courriel. Les démonstrations n'envoient rien : elles n'y sont pas.
     *
     * @return list<array{id: int, courriel: string, courriel_suivi: int, courriel_suivi_envoye_le: string|null, courriel_suivi_jours: string}>
     */
    public function comptes(): array
    {
        /** @var list<array{id: int, courriel: string, courriel_suivi: int, courriel_suivi_envoye_le: string|null, courriel_suivi_jours: string}> */
        return $this->base->lire(
            'SELECT a.id, a.courriel, a.courriel_suivi, a.courriel_suivi_envoye_le, a.courriel_suivi_jours FROM artisan a
             WHERE a.demo = 0 AND EXISTS (SELECT 1 FROM offre o WHERE o.artisan_id = a.id AND o.envoyee_le IS NOT NULL
               AND o.acceptee_le IS NULL AND o.refusee_le IS NULL AND o.archivee_le IS NULL AND o.supprimee_le IS NULL)
             ORDER BY a.id',
        );
    }

    /**
     * Note le courriel avant de l'envoyer, en une requête : deux passages du cron le même jour n'en envoient qu'un.
     *
     * @param \DateTimeImmutable $debutDuJour minuit à Zurich, en UTC
     * @return bool vrai si ce passage a gagné le droit d'envoyer
     */
    public function noterCourriel(int $artisanId, \DateTimeImmutable $quand, \DateTimeImmutable $debutDuJour): bool
    {
        return $this->base->ecrire(
            'UPDATE artisan SET courriel_suivi_envoye_le = :q WHERE id = :a AND courriel_suivi = 1
               AND (courriel_suivi_envoye_le IS NULL OR courriel_suivi_envoye_le < :j)',
            ['q' => Dates::versBase($quand), 'a' => $artisanId, 'j' => Dates::versBase($debutDuJour)],
        ) === 1;
    }
}
