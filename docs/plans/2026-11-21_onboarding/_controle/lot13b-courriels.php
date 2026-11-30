<?php
// Base locale de développement : « passe » lance la seule passe des courriels de bienvenue (lot 13 b, R12), sans
// reprendre la file des dictées, qui appellerait l'IA ; « vide » imprime le HTML du courriel sans offre, lien inventé.
// Usage : php lot13b-courriels.php passe|vide
require getenv('HOME') . '/offreGen-onboarding/vendor/autoload.php';

use OffreGen\Compte\BienvenueGratuite;
use OffreGen\Http\Conteneur;

$c = Conteneur::depuisEnvironnement(getenv('HOME') . '/offreGen-onboarding');
if (!str_contains($c->parametre('DB_NOM'), 'dev')) {
    fwrite(STDERR, "refus : la base n'est pas une base de développement\n");
    exit(1);
}
if (($argv[1] ?? '') === 'passe') {
    echo $c->bienvenueGratuite()->envoyer() . " courriel(s) de bienvenue\n";
    exit(0);
}
echo BienvenueGratuite::courrielSansOffre($c->textes(), 'http://localhost:8012/mot-de-passe/exemple', 5, 'Nina', $c->adresseDeContact())
    ->enHtml($c->nomApplication(), 'http://localhost:8012');
