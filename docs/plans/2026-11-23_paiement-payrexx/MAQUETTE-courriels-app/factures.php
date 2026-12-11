<?php

declare(strict_types=1);

// Maquette des factures d'abonnement payées par Payrexx (10 décembre 2026) : trois PDF rendus par le moteur de Dicta
// (Twig du conteneur, DocumentPdf) à partir du gabarit facture-payee.html.twig de ce dossier. Rien n'est envoyé.
// Usage, depuis la racine du dépôt : php docs/plans/2026-11-23_paiement-payrexx/MAQUETTE-courriels-app/factures.php

require __DIR__ . '/../../../../vendor/autoload.php';

$c = OffreGen\Http\Conteneur::depuisEnvironnement(getcwd());
$gabarit = $c->twig()->createTemplate((string) file_get_contents(__DIR__ . '/facture-payee.html.twig'));
$pdf = $c->documentPdf();
$nb = "\u{00A0}";
$commun = [
    'css' => $pdf->policesCss() . (string) file_get_contents(getcwd() . '/public/css/document.css'),
    'creancier' => 'XtraDev, Xavier Freléchoz',
    'creancier_adresse' => "Rue de la Fenaison 37\n2800 Delémont",
    'debiteur' => 'Peinture Essai Sàrl',
    'debiteur_adresse' => "Rue du Stand 12\n2800 Delémont",
    'date' => '10 décembre 2026',
    'ligne' => 'Dicta Solo, du 10 décembre 2026 au 9 janvier 2027',
    'plein' => 4400,
    'reduction' => null,
    'suite' => null,
];
$cas = [
    'facture-normale' => ['numero' => 'DICTA-2026-0020', 'montant' => 4400, 'paiement' => "Payée le 10 décembre 2026 par Visa, carte finissant par 4242"],
    'facture-reduite' => ['numero' => 'DICTA-2026-0021', 'montant' => 2200, 'paiement' => 'Payée le 10 décembre 2026 par TWINT',
        'reduction' => "Réduction de 50{$nb}%, valable jusqu'au 9 mars 2027"],
    'facture-offerte' => ['numero' => 'DICTA-2026-0022', 'montant' => 0, 'paiement' => 'Rien à payer',
        'reduction' => 'Premier mois offert', 'suite' => "Prochain prélèvement{$nb}: CHF{$nb}44.00 le 10 janvier 2027, par Visa, carte finissant par 4242."],
];
foreach ($cas as $nom => $valeurs) {
    file_put_contents(__DIR__ . "/$nom.pdf", $pdf->rendre($gabarit->render($valeurs + $commun)));
}
echo count($cas), " factures rendues\n";
