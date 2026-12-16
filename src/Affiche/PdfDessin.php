<?php

declare(strict_types=1);

namespace OffreGen\Affiche;

use setasign\Fpdi\Fpdi;

/**
 * FPDI avec un seul ajout : des carrés pleins tracés en un seul chemin, rempli une fois. Un remplissage par carré laisse
 * de fins filets clairs entre deux modules voisins dans les lecteurs de PDF, même avec un recouvrement de 0,03 mm
 * (essai du 2026-12-11, chantier affiches-qr).
 */
final class PdfDessin extends Fpdi
{
    /**
     * @param list<array{float, float, float}> $carres x, y du coin haut gauche et côté, en mm
     * @param array{int, int, int} $rvb
     */
    public function carres(array $carres, array $rvb): void
    {
        $ops = sprintf('%.3F %.3F %.3F rg', $rvb[0] / 255, $rvb[1] / 255, $rvb[2] / 255);
        foreach ($carres as [$x, $y, $cote]) {
            $ops .= sprintf(' %.3F %.3F %.3F %.3F re', $x * $this->k, ($this->h - $y) * $this->k, $cote * $this->k, -$cote * $this->k);
        }
        $this->_out($ops . ' f');
    }
}
