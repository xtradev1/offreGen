<?php

declare(strict_types=1);

// Maquette des courriels de l'abonnement (10 décembre 2026) : chaque courriel est rendu par la vraie classe
// OffreGen\Systeme\Courriel, pour que l'aperçu soit celui que recevra le client. Rien n'est envoyé.
// Usage, depuis la racine du dépôt : php docs/plans/2026-11-23_paiement-payrexx/MAQUETTE-courriels-app/generer.php

require __DIR__ . '/../../../../vendor/autoload.php';

use OffreGen\Systeme\Courriel;

$nb = "\u{00A0}";
$signataire = 'Xavier Freléchoz';
$contact = 'info@xtradev.ch';
$lien = 'https://dicta.ch/abonnement';
$question = "Une question{$nb}? Répondez simplement à ce courriel.";

$courriels = [
    'c1' => new Courriel(
        'Votre abonnement Dicta Solo',
        'Votre abonnement Dicta Solo est ouvert.',
        'Votre paiement est bien arrivé, la facture est jointe.',
        'Ouvrir Dicta',
        $lien,
        [],
        null,
        null,
        $contact,
    ),
    'c2' => new Courriel(
        'Votre abonnement Dicta Solo',
        'Votre abonnement Dicta Solo est ouvert.',
        "Votre paiement est bien arrivé, la facture est jointe.\n\nVotre tarif préférentiel de 50{$nb}% est activé. Vous passerez au tarif normal de CHF{$nb}44 par mois le 10{$nb}mars{$nb}2027.",
        'Ouvrir Dicta',
        $lien,
        [],
        null,
        null,
        $contact,
    ),
    'c3' => new Courriel(
        'Votre premier mois Dicta est offert',
        'Votre premier mois est offert.',
        "Votre abonnement Dicta Solo est ouvert. La facture à CHF{$nb}0 est jointe.",
        'Ouvrir Dicta',
        $lien,
        [],
        null,
        null,
        $contact,
    ),
    'c4' => new Courriel(
        'Votre facture Dicta Solo',
        'Paiement reçu, merci',
        'La facture est jointe.',
        '',
        '',
        [],
        null,
        null,
        $contact,
    ),
    'c5' => new Courriel(
        'Merci de continuer avec Dicta',
        'Merci de continuer avec Dicta',
        "Votre paiement de CHF{$nb}44 est bien arrivé, la facture est jointe.",
        '',
        '',
        [$question],
        null,
        null,
        $contact,
    ),
    'c6' => new Courriel(
        "Votre paiement Dicta n'a pas abouti",
        'Paiement refusé',
        "Le prélèvement de CHF{$nb}44 du 10{$nb}janvier{$nb}2027 a été refusé.\n\nLa dictée est fermée. Vos offres restent accessibles.",
        'Changer de carte',
        $lien,
        [$question],
        null,
        null,
        $contact,
    ),
    'c7' => new Courriel(
        'Votre renouvellement Dicta est arrêté',
        'Votre renouvellement est arrêté.',
        "J'ai bien pris en compte votre demande. Votre abonnement Dicta Solo reste ouvert jusqu'au 9{$nb}février{$nb}2027. Vos offres restent accessibles ensuite.\n\nQuelque chose ne vous convenait pas{$nb}? Dites-le-moi en répondant à ce courriel{$nb}: il y a souvent une solution.",
        'Reprendre mon abonnement',
        $lien,
        [],
        null,
        $signataire,
        $contact,
    ),
];

$textes = '';
foreach ($courriels as $cle => $c) {
    // « . » : le symbole du bandeau se lit dans le dossier de la maquette, sans appel au site.
    file_put_contents(__DIR__ . "/$cle.html", $c->enHtml('Dicta', '.'));
    $textes .= "===== $cle =====\nObjet : {$c->sujet}\n\n" . str_replace("\r\n", "\n", $c->enTexte('Dicta')) . "\n\n";
}
file_put_contents(__DIR__ . '/textes.txt', $textes);
echo count($courriels), " courriels rendus\n";
