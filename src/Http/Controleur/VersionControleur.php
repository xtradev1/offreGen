<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Etag;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Http\VersionsOffre;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les versions gardées d'une offre, sous « Options avancées » de son suivi (docs/plans/2026-12-05_audit-ux/SPEC.md,
 * points 19 à 21) : le PDF tel qu'il est sorti, son aperçu, ce qui a changé depuis la version d'avant.
 *
 * @phpstan-import-type Offre from DepotOffres
 * @phpstan-import-type Version from DepotVersions
 */
final class VersionControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Le PDF d'une version, tel qu'il est sorti de Dicta. « ?telecharger=1 » le donne en pièce à enregistrer.
     *
     * @param array<string, string> $parametres
     */
    public function pdf(Request $requete, array $parametres): Response
    {
        [$offre, $version] = $this->version($requete, $parametres);
        $pdf = $this->c->versions($this->portee($requete))->pdf($offre['id'], $version['rang']) ?? throw new PageIntrouvable();
        $etag = '"' . substr(hash('xxh3', $pdf), 0, 16) . '"';
        $entetes = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($requete->query->getString('telecharger') === '1' ? 'attachment' : 'inline') . '; filename="' . self::fichier($offre, $version['rang']) . '"',
            'Cache-Control' => 'private, no-store',
            'ETag' => $etag,
        ];
        return Etag::connu($requete, $etag) ? new Response('', 304, $entetes) : new Response($pdf, 200, $entetes);
    }

    /** @param Offre $offre */
    public static function fichier(array $offre, int $rang): string
    {
        return 'Offre-' . VersionsOffre::reference($offre['numero'], $rang) . '.pdf';
    }

    /**
     * L'offre de l'artisan et sa version de ce rang ; introuvable sinon.
     *
     * @param array<string, string> $parametres
     * @return array{Offre, Version}
     */
    private function version(Request $requete, array $parametres): array
    {
        $portee = $this->portee($requete);
        $offre = $this->c->offres($portee)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        $version = $this->c->versions($portee)->parRang($offre['id'], Parametres::id($parametres, 'rang')) ?? throw new PageIntrouvable();
        return [$offre, $version];
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }
}
