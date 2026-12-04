<?php
// Base locale de développement (données inventées) : pose une offre dictée et prête sur un compte, sans appeler l'IA,
// pour voir le courriel de bienvenue et la fenêtre de la dernière offre (lot 13 b). Usage : php lot13b-offre.php <id du compte>
$id = (int) ($argv[1] ?? 0);
$env = [];
foreach (file(getenv('HOME') . '/offreGen-onboarding/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
    if ($ligne[0] !== '#' && str_contains($ligne, '=')) {
        [$k, $v] = explode('=', $ligne, 2);
        $env[trim($k)] = trim($v, " \"'");
    }
}
if (!str_contains($env['DB_NOM'], 'dev')) {
    fwrite(STDERR, "refus : la base n'est pas une base de développement\n");
    exit(1);
}
$dsn = ($env['DB_SOCKET'] ?? '') !== ''
    ? "mysql:unix_socket={$env['DB_SOCKET']};dbname={$env['DB_NOM']};charset=utf8mb4"
    : "mysql:host={$env['DB_HOTE']};port={$env['DB_PORT']};dbname={$env['DB_NOM']};charset=utf8mb4";
$pdo = new PDO($dsn, $env['DB_UTILISATEUR'], $env['DB_MOT_DE_PASSE'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// « revoir » : la fenêtre de la dernière offre se rouvrira, pour la regarder à une autre largeur.
if (($argv[2] ?? '') === 'revoir') {
    $pdo->prepare('UPDATE artisan SET fin_gratuite_vue_le = NULL WHERE id = ?')->execute([$id]);
    echo "fenêtre de la dernière offre remise à voir sur le compte $id\n";
    exit(0);
}
$numero = (int) $pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM offre WHERE artisan_id = $id")->fetchColumn();
$pdo->prepare("INSERT INTO offre (artisan_id, numero, titre, client_dicte, lieu_dicte, cree_le) VALUES (?, ?, 'Chambre et couloir à repeindre', 'Madame Bron', 'Chemin des Vergers 9, 2800 Delémont', UTC_TIMESTAMP())")
    ->execute([$id, $numero]);
$offre = (int) $pdo->lastInsertId();
$ligne = $pdo->prepare('INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier) VALUES (?, ?, ?, ?, ?, ?, ?, 0)');
foreach ([['Protection des sols et des meubles', 1000, 'forfait', 18000], ['Peinture des murs, deux couches', 60000, 'm²', 2800], ['Peinture du plafond', 26000, 'm²', 3200]] as $rang => [$d, $q, $u, $p]) {
    $ligne->execute([$id, $offre, $rang + 1, $d, $q, $u, $p]);
}
echo "offre $offre posée sur le compte $id\n";
