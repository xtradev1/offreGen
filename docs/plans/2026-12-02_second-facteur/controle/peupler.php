<?php

declare(strict_types=1);

// Comptes inventés pour le contrôle visuel du second facteur, sur la base offregen_2fa_vue SEULEMENT.
// Usage : DB_NOM=offregen_2fa_vue SECOND_FACTEUR_CLE=... php peupler.php <fichier des clés à écrire>

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Http\Conteneur;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$c = Conteneur::depuisEnvironnement(dirname(__DIR__, 4));
if ($c->parametre('DB_NOM') !== 'offregen_2fa_vue') {
    fwrite(STDERR, "Refusé : ce script ne touche que offregen_2fa_vue.\n");
    exit(1);
}
$pdo = $c->base();
$pdo->ecrire('DELETE FROM journal_connexion');
$pdo->ecrire('DELETE FROM journal_admin');
$pdo->ecrire("DELETE FROM artisan WHERE courriel LIKE '%@exemple.ch'");
$hache = password_hash('motdepasse-vue-2fa', PASSWORD_ARGON2ID);
$maintenant = $c->horloge()->now();
$artisans = new DepotArtisans($pdo);
$comptes = [
    'lucie@exemple.ch' => ['Lucie Morel', 'administrateur'],
    'nina@exemple.ch' => ['Nina Rey', 'commercial'],
    'leo@exemple.ch' => ['Léo Berset', 'commercial'],
    'sarah@exemple.ch' => ['Sarah Chappuis', 'moderateur'],
    'neuf1@exemple.ch' => ['Paul Neuf', 'administrateur'],
    'neuf2@exemple.ch' => ['Anne Neuve', 'administrateur'],
];
$ids = [];
foreach ($comptes as $courriel => [$nom, $role]) {
    $id = $artisans->creer($courriel, $hache, $nom, false, null, $maintenant);
    $ids[$courriel] = $id;
    $pdo->ecrire(
        "UPDATE artisan SET reglages_faits_le = '2026-11-01 08:00:00', guide_equipe_le = '2026-11-01 08:00:00', administrateur = :a, role = :r WHERE id = :id",
        ['a' => $role === 'administrateur' ? 1 : 0, 'r' => $role === 'administrateur' ? null : $role, 'id' => $id],
    );
}
$sf = $c->secondFacteur();
$cles = [];
foreach (['lucie@exemple.ch', 'nina@exemple.ch'] as $courriel) {
    $cle = $sf->nouvelleCle();
    $codes = $sf->confirmerInstallation($ids[$courriel], $cle, \OTPHP\TOTP::createFromSecret($cle, $c->horloge())->at($maintenant->getTimestamp()));
    $sf->utiliserCodeSecours($ids[$courriel], $codes[0] ?? '');
    $cles[$courriel] = ['cle' => $cle, 'id' => $ids[$courriel]];
}
$sf->retenirAppareil($ids['nina@exemple.ch'], 0, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) Version/18.1 Mobile/15E148 Safari/604.1');
$sf->dispenser($ids['leo@exemple.ch'], true);
$sf->basculer(true);
file_put_contents($argv[1], json_encode($cles + ['ids' => $ids], JSON_PRETTY_PRINT));
echo "ok\n";
