<?php
// Les courriels qu'un artisan reçoit, rendus par la classe Courriel de la branche, avec des données d'exemple.
// Rien n'est envoyé : enHtml() seulement. Les trois courriels de LiensAcces sont recopiés de src/Compte/LiensAcces.php
// (lignes 65, 84 et 224 ; textes corrigés par Xavier le 2026-12-02), car leur construction lit la base.
require '/home/xavie/offreGen-relecture/vendor/autoload.php';

use OffreGen\Systeme\Courriel;

$tz = new DateTimeZone('Europe/Zurich');
$quand = new DateTimeImmutable('2026-11-24 14:35', $tz);
$fin = new DateTimeImmutable('2026-11-28 18:00', $tz);
// Le serveur local : le symbole du courriel se charge de là, jamais de la production.
$site = 'http://localhost:8010';
$app = 'Dicta';
$lien = 'http://localhost:8010/lien-d-exemple';

$textes = OffreGen\Http\Conteneur::depuisEnvironnement('/home/xavie/offreGen-relecture')->textes();
$liste = [
    ['acces', 'Compte ouvert : choisir son mot de passe', new Courriel(
        "Votre accès à $app",
        "Votre compte $app est ouvert",
        "Un compte est ouvert pour Peinture Morand avec votre adresse. Choisissez votre mot de passe dans les 7\u{00A0}jours\u{00A0}:",
        'Choisir mon mot de passe',
        $lien,
        ["Le lien sert une seule fois. Passé ce délai, demandez un nouveau lien en cliquant sur «\u{00A0}Mot de passe oublié\u{00A0}» sur la page de connexion."],
    )],
    ['oubli', 'Mot de passe oublié', new Courriel(
        "Choisir un nouveau mot de passe pour $app",
        'Nouveau mot de passe',
        '',
        'Choisir mon mot de passe',
        $lien,
        ['Le lien sert une seule fois et est valable une heure.'],
        "Vous n'avez rien demandé\u{00A0}? Ignorez ce courriel, votre mot de passe ne change pas.",
    )],
    ['mot-de-passe-change', 'Mot de passe changé', Courriel::motDePasseChange($quand)],
    ['demo-retour', 'Après l’entrée dans la démo : le lien pour y revenir', new Courriel(
        "Votre démo $app",
        "Votre démo reste ouverte jusqu'au " . Courriel::moment($fin),
        "Pour y revenir, sur votre téléphone ou sur un ordinateur\u{00A0}:",
        'Revenir dans ma démo',
        $lien,
        ["Ce lien ouvre votre démo sans mot de passe\u{00A0}: gardez-le pour vous."],
        "Vous n'avez pas essayé $app\u{00A0}? Ignorez ce courriel.",
        'Julie Rossel',
    )],
    ['rappel-2-jours', 'Rappel : la démo se termine dans 2 jours', Courriel::rappelDemo(false, $fin, $lien, 'Julie Rossel')],
    ['rappel-dernier', 'Dernier rappel : 12 heures avant la fin', Courriel::rappelDemo(true, $fin, $lien, 'Julie Rossel')],
    ['offre-prete', 'L’offre dictée est prête', Courriel::offrePrete($lien)],
    ['dictee-longue', 'Dictée trop longue', Courriel::dicteeEchouee($quand, $lien, 15)],
    ['dictee-echec', 'Dictée en échec : l’offre reste à générer',Courriel::dicteeEchouee($quand, $lien)],
    ['bienvenue', 'Bienvenue : le compte gratuit est ouvert', OffreGen\Compte\BienvenueGratuite::courrielCreation($textes, $lien, 5, 'Julie Rossel', 'julie.rossel@exemple.ch')],
    ['premiere-offre', 'La première offre, et le mot de passe à choisir', OffreGen\Compte\BienvenueGratuite::courrielPremiereOffre($textes, $lien, true, 'Rafraîchissement du séjour', "CHF\u{00A0}3’106.80", 4, 'Julie Rossel', 'julie.rossel@exemple.ch')],
    ['premiere-offre-vue', 'La première offre, compte déjà ouvert', OffreGen\Compte\BienvenueGratuite::courrielPremiereOffre($textes, $lien, false, 'Rafraîchissement du séjour', "CHF\u{00A0}3’106.80", 4, null, 'xavier@exemple.ch')],
    ['offres-a-suivre', 'Les offres à relancer (lundi et mercredi)', Courriel::offresASuivre(
        [['titre' => 'Rafraîchissement du séjour', 'montant' => 310680, 'qui' => 'Famille Exemple', 'etat' => 'Envoyée il y a 9 jours, sans réponse.'],
         ['titre' => 'Façade de la maison', 'montant' => 849665, 'qui' => 'Monsieur Modèle', 'etat' => 'Relancée il y a 7 jours, sans réponse.']],
        [['titre' => 'Cuisine', 'montant' => 128000, 'qui' => 'Madame Exemple', 'etat' => 'Classée sans réponse.']],
        $lien,
    )],
];

$sortie = [];
foreach ($liste as [$id, $titre, $c]) {
    $champs = array_values(array_filter([
        // Un texte de plusieurs paragraphes (ligne vide) donne un texte à relire par paragraphe.
        ['Objet', $c->sujet], ['Titre', $c->titre], ...array_map(static fn (string $t): array => ['Texte', $t], explode("\n\n", $c->texte)), ['Bouton', $c->bouton],
        ...array_map(static fn (string $t): array => [$c->bouton === '' ? 'Texte suivant' : 'Texte sous le bouton', $t], $c->apres),
        ['Pied', $c->pied], ['Signature', $c->signataire],
    ], static fn (array $x): bool => $x[1] !== null && $x[1] !== ''));
    $sortie[] = ['id' => $id, 'titre' => $titre, 'champs' => $champs, 'html' => $c->enHtml($app, $site)];
}
echo json_encode($sortie, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
