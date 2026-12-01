<?php

declare(strict_types=1);

namespace OffreGen\Entreprise;

/**
 * Le registre du commerce, interrogé pendant la frappe à l'étape 1 de la mise en route (lot 15, R19 ; M-5 B de Xavier,
 * 2026-12-01 : la recherche en direct, sans copie du registre chez nous).
 */
interface RegistreEntreprises
{
    /**
     * Les entreprises dont le nom contient chaque mot tapé (en début de mot), la plus probable d'abord.
     *
     * @return list<EntrepriseInscrite>
     * @throws RegistreIndisponible si le registre ne répond pas, ou répond mal
     */
    public function chercher(string $texte, int $nombre): array;
}
