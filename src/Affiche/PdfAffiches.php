<?php

declare(strict_types=1);

namespace OffreGen\Affiche;

use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;

/**
 * Le PDF d'un lot d'affiches (docs/plans/2026-12-11_affiches-qr, D-0263, D-0265) : une page par code, l'affiche validée
 * (D-0258) reprise telle quelle en vectoriel, son code QR dessiné à la place de celui de l'épreuve, à la taille exacte du
 * format (impression X : pas de fond perdu).
 *
 * Les fonds (templates/affiche/affiche-A4.pdf, affiche-A3.pdf) sortent du chantier de l'affiche : page « hie r02v » de
 * docs/plans/2026-12-08_flyer/flyer-src/flyer.html (l'affiche validée, code masqué), pdf-hierarchie.js puis
 * pdf-format.py, recoupés au format exact par PyMuPDF et enregistrés sans flux d'objets (le lecteur gratuit de FPDI ne
 * lit pas ceux-là).
 */
final class PdfAffiches
{
    /** Centre et côté du code, en mm depuis le bord coupé, mesurés sur l'épreuve validée (ETAT.md du chantier, phase 4). */
    public const CODE = ['A4' => [26.728, 183.991, 35.5], 'A3' => [37.792, 260.208, 50.2]];
    /** L'encre de l'affiche (#23272D), celle du code de l'épreuve. */
    public const ENCRE = [0x23, 0x27, 0x2D];

    public function __construct(private readonly string $dossierGabarits)
    {
    }

    /**
     * @param list<string> $codes dans l'ordre des pages
     * @return string le PDF
     */
    public function lot(array $codes, string $format, string $site): string
    {
        [$cx, $cy, $cote] = self::CODE[$format] ?? throw new \InvalidArgumentException("Format inconnu : $format");
        $pdf = new PdfDessin('L', 'mm', $format);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCreator('Dicta');
        $pdf->SetTitle('Affiches Dicta, ' . $format);
        $pdf->setSourceFile($this->dossierGabarits . '/affiche-' . $format . '.pdf');
        $fond = $pdf->importPage(1);
        foreach ($codes as $code) {
            $pdf->AddPage('L', $format);
            $pdf->useTemplate($fond, 0, 0, null, null, true);
            $pdf->carres(self::modules(Codes::adresse($code, $site), $cx, $cy, $cote), self::ENCRE);
        }
        return $pdf->Output('S');
    }

    /**
     * Les modules sombres du code QR de l'adresse, en carrés posés sur la page : niveau de correction Q (une affiche se
     * salit), sans marge (le bandeau crème de l'affiche la fait).
     *
     * @return list<array{float, float, float}>
     */
    public static function modules(string $adresse, float $cx, float $cy, float $cote): array
    {
        $matrice = (new MatrixFactory())->create(new QrCode(data: $adresse, errorCorrectionLevel: ErrorCorrectionLevel::Quartile, margin: 0));
        $n = $matrice->getBlockCount();
        $module = $cote / $n;
        $x0 = $cx - $cote / 2;
        $y0 = $cy - $cote / 2;
        $carres = [];
        for ($ligne = 0; $ligne < $n; $ligne++) {
            for ($colonne = 0; $colonne < $n; $colonne++) {
                if ($matrice->getBlockValue($ligne, $colonne) === 1) {
                    $carres[] = [$x0 + $colonne * $module, $y0 + $ligne * $module, $module];
                }
            }
        }
        return $carres;
    }
}
