<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Audio\StockageAudio;
use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotDemosFinies;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotFermetures;
use OffreGen\Donnees\Portee;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Une démo finie est supprimée 30 jours après sa fin (Xavier, maquette v2 de l'administration, 2026-11-19 : « gardée
 * jusqu'au 30e jour puis supprimée » ; écran de fin K1 : « Vos offres restent consultables jusqu'au …, puis elles
 * sont supprimées » ; chantier onboarding, E1 du 2026-11-23). Démos d'entraînement comprises. Le compte part avec
 * tout ce qui lui appartient, fichiers audio et logo compris. Le journal de l'équipe reste : une démo supprimée compte
 * encore dans les limites d'un commercial (dix démos par 24 heures, démos d'entraînement).
 *
 * Seules les démos de l'équipe ont une date de fin : les démonstrations partagées (sans demo_fin) et les essais ne
 * sont jamais touchés.
 *
 * Un compte gratuit dont aucun mot de passe n'a été choisi part de la même façon, 30 jours après sa création
 * (chantier onboarding, lot 13, R9 ; G-6 A de Xavier, 2026-11-28).
 */
final class SuppressionDemos
{
    private readonly DepotDemosFinies $demos;

    public function __construct(
        private readonly Base $base,
        private readonly StockageAudio $stockage,
        private readonly string $dossierLogos,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $journal,
    ) {
        $this->demos = new DepotDemosFinies($base);
    }

    /** @return array{supprimees: int, gratuits: int, erreurs: int} */
    public function supprimer(): array
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        $limite = $maintenant->modify('-' . Demos::JOURS_GARDEE . ' days');
        $limiteGratuits = $maintenant->modify('-' . CompteGratuit::JOURS_SANS_MOT_DE_PASSE . ' days');
        $bilan = ['supprimees' => 0, 'gratuits' => 0, 'erreurs' => 0];
        foreach ([[$this->demos->finiesAvant($limite), $limite, false], [$this->demos->gratuitsSansMotDePasseAvant($limiteGratuits), $limiteGratuits, true]] as [$comptes, $date, $gratuit]) {
            foreach ($comptes as $d) {
                try {
                    $this->effacer($d, $date, $gratuit);
                    $bilan[$gratuit ? 'gratuits' : 'supprimees']++;
                } catch (\Throwable $e) {
                    // Un compte récalcitrant ne bloque pas les autres ; il sera retenté la nuit suivante.
                    $bilan['erreurs']++;
                    $this->journal->error("offreGen, suppression du compte {$d['id']} : " . $e->getMessage());
                }
            }
        }
        return $bilan;
    }

    /**
     * Les comptes fermés par l'administration depuis 30 jours (comptes Équipe, D-0111) : effacés comme une démo finie,
     * fichiers compris ; leurs adresses se libèrent.
     *
     * @return array{effaces: int, erreurs: int}
     */
    public function supprimerFermes(): array
    {
        $limite = \DateTimeImmutable::createFromInterface($this->horloge->now())->modify('-' . FermetureCompte::JOURS_AVANT_EFFACEMENT . ' days');
        $bilan = ['effaces' => 0, 'erreurs' => 0];
        foreach ((new DepotFermetures($this->base))->fermesAvant($limite) as $d) {
            try {
                $this->effacer($d, $limite, false, true);
                $bilan['effaces']++;
            } catch (\Throwable $e) {
                $bilan['erreurs']++;
                $this->journal->error("offreGen, suppression du compte fermé {$d['id']} : " . $e->getMessage());
            }
        }
        return $bilan;
    }

    /** @param array{id: int, logo_fichier: string|null} $d */
    private function effacer(array $d, \DateTimeImmutable $limite, bool $gratuit, bool $ferme = false): void
    {
        $fichiers = (new DepotEnregistrements($this->base, new Portee($d['id'])))->fichiers();
        if ($ferme) {
            $this->demos->effacerFerme($d['id'], $limite);
        } else {
            $this->demos->effacer($d['id'], $limite, $gratuit);
        }
        // Les fichiers après la validation : une erreur en base ne laisse pas des lignes sans leurs fichiers.
        foreach ($fichiers as $fichier) {
            $this->stockage->supprimer($fichier);
        }
        $logo = $d['logo_fichier'] === null ? null : $this->dossierLogos . '/' . basename($d['logo_fichier']);
        if ($logo !== null && is_file($logo)) {
            unlink($logo);
        }
    }
}
