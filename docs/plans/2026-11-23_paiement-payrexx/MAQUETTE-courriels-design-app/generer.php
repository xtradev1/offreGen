<?php

declare(strict_types=1);

// Maquette des courriels de l'abonnement au gabarit validé (D-0316, version A ; D-0329). Chaque courriel est rendu par
// la vraie classe OffreGen\Compte\CourrielsAbonnement du code donné : l'aperçu est celui que recevra le client. Rien
// n'est envoyé.
// Usage : php generer.php <dossier src/ du code à rendre> <vendor/autoload.php> <dossier de sortie>
// « Avant » : src/ de payrexx-essai. « Après » : src/ de refonte-pc, où Courriel::enHtml porte le nouveau gabarit.

[$src, $autoload, $sortie] = [rtrim($argv[1], '/'), $argv[2], rtrim($argv[3], '/')];

// Les classes de l'application viennent du dossier donné, avant celles que connaît vendor/ : ce chargeur s'inscrit
// après celui de Composer, en tête de file (Composer s'inscrit lui aussi en tête).
require $autoload;
spl_autoload_register(static function (string $classe) use ($src): void {
    if (str_starts_with($classe, 'OffreGen\\')) {
        $fichier = $src . '/' . str_replace('\\', '/', substr($classe, 9)) . '.php';
        if (is_file($fichier)) {
            require $fichier;
        }
    }
}, true, true);

use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\MessageriePieces;

final class Capture implements MessageriePieces
{
    /** @var list<array{sujet: string, html: string, piece: ?string}> */
    public array $recus = [];

    public function envoyer(string $destinataire, string $sujet, string $texte): void
    {
        $this->recus[] = ['sujet' => $sujet, 'html' => '<pre>' . htmlspecialchars($texte) . '</pre>', 'piece' => null];
    }

    public function envoyerMisEnForme(string $destinataire, string $sujet, string $texte, string $html, ?string $repondreA = null): void
    {
        $this->recus[] = ['sujet' => $sujet, 'html' => $html, 'piece' => null];
    }

    public function envoyerAvecPiece(string $destinataire, string $sujet, string $texte, string $html, string $nomPiece, string $contenu, ?string $repondreA = null): void
    {
        $this->recus[] = ['sujet' => $sujet, 'html' => $html, 'piece' => $nomPiece];
    }
}

$horloge = static fn (string $jour): Psr\Clock\ClockInterface => new class ($jour) implements Psr\Clock\ClockInterface {
    public function __construct(private readonly string $jour)
    {
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->jour . ' 10:00:00', new DateTimeZone('Europe/Zurich'));
    }
};

$adresse = 'https://dicta.ch';
$capture = new Capture();
$courriels = static fn (string $jour): CourrielsAbonnement => new CourrielsAbonnement($capture, $horloge($jour), 'Xavier Freléchoz', 'info@xtradev.ch', 'Dicta', $adresse);
$client = 'client@exemple.ch';
$nb = "\u{00A0}";

// Les quatre courriels validés le 11 décembre 2026 (M1, M4, M6, M7), tels que le code les envoie.
$courriels('2026-12-11')->envoyerOuvert('solo', 'DICTA-2026-0021', $client, 'PDF');
$courriels('2027-01-11')->envoyerRenouvele('solo', 'DICTA-2027-0034', $client, 'PDF');
$courriels('2027-01-11')->envoyerRefuse(3900, null, $client);
$courriels('2027-01-20')->envoyerArrete('solo', '2027-02-10', $client);
// Proposé avec les codes de promotion (D-0225 : dire que le tarif préférentiel est activé et quand il passe au prix
// normal). Pas encore dans le code : construit ici avec la même classe Courriel.
(new Courriel(
    'Votre abonnement Dicta Solo',
    'Votre abonnement Dicta Solo est ouvert.',
    "Votre paiement est bien arrivé, la facture est jointe.\n\nVotre tarif préférentiel est activé{$nb}: CHF{$nb}31 par mois pendant 3{$nb}mois. Vous passerez au tarif normal de CHF{$nb}39 par mois le 11{$nb}mars{$nb}2027.",
    'Ouvrir Dicta',
    $adresse . '/abonnement',
    [],
    null,
    null,
    'info@xtradev.ch',
))->envoyerAvecPiece($capture, $client, 'Dicta', $adresse, 'Facture-DICTA-2026-0022.pdf', 'PDF');

if (!is_dir($sortie)) {
    mkdir($sortie, 0o775, true);
}
$noms = ['ouvert', 'renouvele', 'refuse', 'arrete', 'ouvert-code'];
$liste = [];
foreach ($capture->recus as $i => $recu) {
    // Dans la maquette, l'icône est lue à côté (le site n'est pas appelé).
    $html = str_replace($adresse . '/img/dicta-icone-180.png', '../../MAQUETTE-courriels-app/img/dicta-icone-180.png', $recu['html']);
    file_put_contents($sortie . '/' . $noms[$i] . '.html', $html);
    $liste[$noms[$i]] = ['sujet' => $recu['sujet'], 'piece' => $recu['piece']];
}
file_put_contents($sortie . '/sujets.json', json_encode($liste, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo count($capture->recus), " courriels rendus dans $sortie\n";
