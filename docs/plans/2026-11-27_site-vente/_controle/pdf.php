<?php

declare(strict_types=1);

// Les PDF de la maquette « site de vente » : les offres d'exemple de sources/metiers.json, rendues par le code de
// l'application (gabarits du dépôt, dompdf), dans le modèle proposé à chaque métier. Deux PDF par métier : au prix
// du catalogue, et au prix dicté.
// Chaque ligne est d'abord comparée au catalogue de départ (src/Catalogue/CatalogueFictif.php) : désignation, unité,
// catégorie et prix doivent s'y trouver, sinon le script refuse.
// Usage, depuis la racine de la copie : DB_NOM=offregen_sitevente_vue php docs/plans/2026-11-27_site-vente/_controle/pdf.php
// Refuse toute autre base : il réécrit les coordonnées du compte fictif.

use OffreGen\Catalogue\CatalogueFictif;
use OffreGen\Compte\Activite;
use OffreGen\Compte\Marque;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Controleur\OffreControleur;
use OffreGen\Tests\Outils\OffreDEssai;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$racine = dirname(__DIR__, 4);
require $racine . '/vendor/autoload.php';

const BASE = 'offregen_sitevente_vue';
const COMPTE = 'luc@morel.example';

$c = Conteneur::depuisEnvironnement($racine);
if ($c->parametre('DB_NOM') !== BASE) {
    fwrite(STDERR, 'REFUS : base ' . $c->parametre('DB_NOM') . ', attendue ' . BASE . ".\n");
    exit(1);
}
$artisan = $c->base()->valeur('SELECT id FROM artisan WHERE courriel = :c', ['c' => COMPTE]);
if (!is_numeric($artisan)) {
    fwrite(STDERR, 'REFUS : compte ' . COMPTE . " absent de la base.\n");
    exit(1);
}
$artisan = (int) $artisan;

$metiers = json_decode((string) file_get_contents(dirname(__DIR__) . '/sources/metiers.json'), true, 16, JSON_THROW_ON_ERROR);
$sortie = __DIR__ . '/pdf';
if (!is_dir($sortie)) {
    mkdir($sortie, 0755, true);
}

$erreurs = [];
foreach ($metiers as $cle => $m) {
    $catalogue = [];
    foreach (CatalogueFictif::produits($cle) as $p) {
        $catalogue[$p['designation']] = $p;
    }
    if ($m['libelle'] !== CatalogueFictif::libelle($cle)) {
        $erreurs[] = "$cle : libellé « {$m['libelle']} », catalogue « " . CatalogueFictif::libelle($cle) . ' »';
    }
    foreach ($m['lignes'] as $l) {
        $p = $catalogue[$l['nom']] ?? null;
        if ($p === null) {
            $erreurs[] = "$cle : « {$l['nom']} » absent du catalogue";
        } elseif ($p['unite'] !== $l['u'] || $p['categorie'] !== $l['cat'] || $p['prix_centimes'] !== $l['p'] * 100) {
            $erreurs[] = "$cle : « {$l['nom']} » diffère du catalogue ({$p['categorie']}, {$p['unite']}, " . $p['prix_centimes'] / 100 . ')';
        }
    }
}
if ($erreurs !== []) {
    fwrite(STDERR, "REFUS :\n" . implode("\n", $erreurs) . "\n");
    exit(1);
}

$positions = [];
foreach ($metiers as $cle => $m) {
    $c->base()->ecrire(
        "UPDATE artisan SET entreprise = :e, adresse_rue = 'Rue de l''Exemple', adresse_numero = '12', adresse_npa = '2800', adresse_localite = 'Delémont',
            adresse_pays = 'CH', telephone = '032 000 00 01', courriel_contact = :m, ide = 'CHE-123.456.789', iban = 'CH9300762011623852957', contact_nom = 'Luc Morel',
            activite = :a
         WHERE id = :id",
        // L'activité suit le métier, comme à l'inscription (Compte\Comptes) : les mots du PDF en dépendent (2026-12-02).
        ['e' => $m['entreprise'], 'm' => 'info@' . $m['domaine'] . '.example', 'a' => Activite::duMetier($cle)->value, 'id' => $artisan],
    );
    // Un conteneur neuf par métier : les réglages du compte viennent d'être réécrits.
    $c2 = Conteneur::depuisEnvironnement($racine);
    $offre = OffreDEssai::offre(['numero' => 1, 'titre' => $m['objet'], 'client_nom' => $m['client'], 'client_adresse' => $m['rue'] . "\n" . $m['npa'] . ' ' . $m['lieu'],
        'cree_le' => '2026-11-27 09:00:00']);
    // Teinte anthracite, l'une des six que l'application propose (Marque::TEINTES) : elle s'accorde à la page de Dicta.
    $marque = new Marque(Marque::pourMetier($cle), '#3B3F46');
    foreach (['' => false, '-dicte' => true] as $suffixe => $dicte) {
        $lignes = [];
        foreach ($m['lignes'] as $i => $l) {
            $prix = $dicte && isset($l['dicte']) ? $l['dicte'] : $l['p'];
            $lignes[] = ['id' => $i + 1, 'offre_id' => 0, 'rang' => $i + 1, 'designation' => $l['nom'], 'quantite_milliemes' => $l['q'] * 1000, 'unite' => $l['u'],
                'prix_centimes' => $prix * 100, 'offerte' => 0, 'a_verifier' => 0, 'entendu' => null, 'produit_id' => null, 'categorie' => $l['cat'],
                'tva_pour_dix_mille' => null, 'tva_ligne' => null, 'prix_dicte_centimes' => null, 'prix_catalogue' => null, 'piece' => $m['piece'],
                // Option ou variante (Offre\Options), non retenue : le client choisit (exemples à 3 ou 4 lignes, Xavier, 2026-12-02).
                'nature' => $l['nature'] ?? 'ligne', 'remplace_id' => isset($l['remplace']) ? $l['remplace'] + 1 : null, 'retenue' => 0];
        }
        $d = (new OffreControleur($c2))->vueDocument(new Portee($artisan), $offre, $lignes, $marque);
        $html = OffreControleur::htmlPdf($c2, $d);
        [$pdf, $pages] = $c2->documentPdf()->rendreEtCompter($html);
        file_put_contents("$sortie/$cle$suffixe.pdf", $pdf);
        // Où commence le bloc des totaux, en points depuis le haut de la page : l'aperçu de la maquette s'arrête juste avant.
        $totaux = $c2->documentPdf()->blocs($html, ['doc-totaux'])['doc-totaux'];
        if ($totaux === []) {
            fwrite(STDERR, "REFUS : bloc des totaux introuvable dans $cle$suffixe.\n");
            exit(1);
        }
        $positions["$cle$suffixe"] = ['modele' => $marque->modele, 'totaux_haut' => round(min(array_column($totaux, 'haut')), 1), 'ht' => $d['totaux']['ht'] / 100, 'ttc' => $d['totaux']['ttc'] / 100];
        printf("%s%s : modèle %s, %d page(s), %d octets, HT %.2f, TTC %.2f, totaux à %.1f pt\n", $cle, $suffixe, $marque->modele, $pages, strlen($pdf),
            $d['totaux']['ht'] / 100, $d['totaux']['ttc'] / 100, $positions["$cle$suffixe"]['totaux_haut']);
    }
}
file_put_contents("$sortie/positions.json", json_encode($positions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
