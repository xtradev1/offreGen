<?php

declare(strict_types=1);

namespace OffreGen\Entreprise;

use OffreGen\Adresse\Adresse;

/**
 * Une entreprise du registre du commerce : sa raison de commerce telle qu'inscrite (CO art. 954a : complète et
 * inchangée sur ses documents), l'adresse de son siège, son IDE (« CHE-123.456.789 », vide s'il manque).
 */
final readonly class EntrepriseInscrite
{
    public function __construct(
        public string $nom,
        public Adresse $adresse,
        public string $ide,
    ) {
    }

    /** @return array{nom: string, rue: string, numero: string, npa: string, localite: string, ide: string, lieu: string} pour l'écran */
    public function versJson(): array
    {
        $a = $this->adresse;
        $lieu = implode(', ', array_filter([trim($a->rue . ' ' . $a->numero), trim($a->npa . ' ' . $a->localite)], static fn (string $s): bool => $s !== ''));
        return ['nom' => $this->nom, 'rue' => $a->rue, 'numero' => $a->numero, 'npa' => $a->npa, 'localite' => $a->localite, 'ide' => $this->ide, 'lieu' => $lieu];
    }
}
