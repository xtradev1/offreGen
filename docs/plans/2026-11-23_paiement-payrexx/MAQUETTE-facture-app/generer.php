<?php

declare(strict_types=1);

// Maquette de la facture d'abonnement payée (registre D-0235, 10 décembre 2026) : la facture en ligne (« avant ») et
// deux propositions, rendues en PDF par le moteur de Dicta (Twig du conteneur, DocumentPdf). Rien n'est envoyé.
// Usage, depuis la racine du dépôt : php docs/plans/2026-11-23_paiement-payrexx/MAQUETTE-facture-app/generer.php

require __DIR__ . '/../../../../vendor/autoload.php';

$racine = (string) getcwd();
$c = OffreGen\Http\Conteneur::depuisEnvironnement($racine);
$pdf = $c->documentPdf();
$nb = "\u{00A0}";
$commun = [
    'css' => $pdf->policesCss() . (string) file_get_contents($racine . '/public/css/document.css'),
    'logo_clair' => 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($racine . '/public/img/dicta-logo-clair.svg')),
    'logo_sombre' => 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($racine . '/public/img/dicta-logo-sombre.svg')),
    'creancier' => 'XtraDev, Xavier Freléchoz',
    'creancier_adresse' => "Rue de la Fenaison 37\n2800 Delémont",
    'creancier_ligne' => 'Rue de la Fenaison 37, 2800 Delémont',
    'debiteur' => 'Peinture Essai Sàrl',
    'debiteur_adresse' => "Rue du Stand 12\n2800 Delémont",
    'numero' => 'DICTA-2026-0020',
    'date' => '10 décembre 2026',
    'produit' => 'Dicta Solo',
    'rythme' => 'Abonnement mensuel',
    'periode' => 'du 10 décembre 2026 au 9 janvier 2027',
    'periode_1' => 'du 10 décembre 2026',
    'periode_2' => 'au 9 janvier 2027',
    'ligne' => 'Dicta Solo, du 10 décembre 2026 au 9 janvier 2027',
    'montant' => 4400,
];
$moyens = [
    'visa' => ['long' => 'Payée le 10 décembre 2026 par Visa, carte finissant par 4242', 'court' => 'le 10 décembre 2026 par Visa, carte finissant par 4242'],
    'twint' => ['long' => 'Payée le 10 décembre 2026 par TWINT', 'court' => 'le 10 décembre 2026 par TWINT'],
];
$gabarits = [
    'avant' => [$racine . '/templates/document/abonnement_paye.html.twig', 'long'],
    'a' => [__DIR__ . '/facture-a.html.twig', 'court'],
    'b' => [__DIR__ . '/facture-b.html.twig', 'court'],
    'c' => [__DIR__ . '/facture-c.html.twig', 'long'],
];
$n = 0;
foreach ($gabarits as $nom => [$fichier, $forme]) {
    $gabarit = $c->twig()->createTemplate((string) file_get_contents($fichier));
    foreach ($moyens as $moyen => $textes) {
        file_put_contents(__DIR__ . "/facture-$nom-$moyen.pdf", $pdf->rendre($gabarit->render(['paiement' => $textes[$forme]] + $commun)));
        $n++;
    }
}
echo $n, " factures rendues\n";
