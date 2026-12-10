<?php

declare(strict_types=1);

// Contrôle à l'œil de la facture codée (registre D-0240) : FactureAbonnement::pdfPayee, le vrai code, avec un paiement
// inventé. Usage, depuis la racine du dépôt : php docs/plans/2026-11-23_paiement-payrexx/MAQUETTE-facture-app/reel.php

require __DIR__ . '/../../../../vendor/autoload.php';

use OffreGen\Adresse\Adresse;
use OffreGen\Compte\FactureAbonnement;

$racine = (string) getcwd();
$c = OffreGen\Http\Conteneur::depuisEnvironnement($racine);
$debiteur = (new ReflectionClass(OffreGen\Compte\Reglages::class))->newInstanceWithoutConstructor();
foreach (['entreprise' => 'Peinture Essai Sàrl', 'adresse' => new Adresse('Rue du Stand 12', '', '2800', 'Delémont')] as $champ => $valeur) {
    (new ReflectionProperty($debiteur, $champ))->setValue($debiteur, $valeur);
}
$cas = [
    'reel-visa' => ['ide' => 'CHE-209.005.252', 'rythme' => 'mois', 'marque' => 'visa', 'fin_carte' => '4242', 'montant_centimes' => 4400, 'fin' => '2027-01-09'],
    'reel-twint-an-sans-ide' => ['ide' => '', 'rythme' => 'an', 'marque' => 'twint', 'fin_carte' => null, 'montant_centimes' => 44000, 'fin' => '2027-12-09'],
    'reel-repris' => ['ide' => 'CHE-209.005.252', 'rythme' => 'mois', 'marque' => null, 'fin_carte' => null, 'montant_centimes' => 4400, 'fin' => '2027-01-09'],
];
foreach ($cas as $nom => $v) {
    $facture = new FactureAbonnement(
        ['iban' => '', 'creancier' => 'XtraDev, Xavier Freléchoz', 'rue' => 'Rue de la Fenaison 37', 'npa' => '2800', 'localite' => 'Delémont', 'ide' => $v['ide']],
        $c->documentPdf(), $c->twig(), $racine . '/public/css/document.css');
    file_put_contents(__DIR__ . "/facture-$nom.pdf", $facture->pdfPayee(['id' => 1, 'numero' => 'DICTA-2026-0020', 'montant_centimes' => $v['montant_centimes'],
        'paye_le' => '2026-12-10 21:04:00', 'debut' => '2026-12-10', 'fin' => $v['fin'], 'marque' => $v['marque'], 'fin_carte' => $v['fin_carte'],
        'formule' => 'solo', 'rythme' => $v['rythme']], $debiteur));
}
echo count($cas), " factures rendues\n";
