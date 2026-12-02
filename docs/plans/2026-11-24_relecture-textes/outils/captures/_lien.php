<?php
// Émet le lien d'entrée (code QR) du compte gratuit dont l'identifiant est passé en argument : le même appel que la page
// du code QR. Base locale de la copie de relecture seulement.
require '/home/xavie/offreGen-relecture/vendor/autoload.php';
$c = OffreGen\Http\Conteneur::depuisEnvironnement('/home/xavie/offreGen-relecture');
if ($c->parametre('DB_NOM') !== 'offregen_relecture') {
    fwrite(STDERR, "REFUS : base " . $c->parametre('DB_NOM') . "\n");
    exit(1);
}
echo $c->liensAcces()->emettreDemo((int) $argv[1], OffreGen\Compte\LiensAcces::DEMO_QR), "\n";
