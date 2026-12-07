<?php
// Base locale du prototype (offregen_lot14_vue, données inventées) : pose une offre prête sur un compte, avec sa dictée
// comptée, sans appeler l'IA ; ou efface les dictées restées en traitement. Refuse toute autre base.
// Usage : php vrai-offre.php <courriel> offre "<titre>" "<client>" [verifier]
//         php vrai-offre.php <courriel> nettoyer
$courriel = $argv[1] ?? '';
$quoi = $argv[2] ?? '';
$env = [];
foreach (file(getenv('HOME') . '/offreGen-lot14/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
    if ($ligne[0] !== '#' && str_contains($ligne, '=')) {
        [$k, $v] = explode('=', $ligne, 2);
        $env[trim($k)] = trim($v, " \"'");
    }
}
if ($env['DB_NOM'] !== 'offregen_lot14_vue') {
    fwrite(STDERR, "refus : ce n'est pas la base du prototype\n");
    exit(1);
}
$pdo = new PDO("mysql:unix_socket={$env['DB_SOCKET']};dbname={$env['DB_NOM']};charset=utf8mb4", $env['DB_UTILISATEUR'], $env['DB_MOT_DE_PASSE'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// « entrainement » : la dernière démo d'entraînement créée.
$q = $courriel === 'entrainement'
    ? $pdo->prepare('SELECT id FROM artisan WHERE entrainement = 1 AND ? = ? ORDER BY id DESC LIMIT 1')
    : $pdo->prepare('SELECT id FROM artisan WHERE courriel = ?');
$q->execute($courriel === 'entrainement' ? [1, 1] : [$courriel]);
$id = (int) $q->fetchColumn();
if ($id === 0) {
    fwrite(STDERR, "compte introuvable : $courriel\n");
    exit(1);
}
if ($quoi === 'nettoyer') {
    $n = $pdo->exec("DELETE FROM enregistrement WHERE artisan_id = $id AND statut <> 'pret'");
    echo "compte $id : $n dictée(s) en traitement effacée(s)\n";
    exit(0);
}
$titre = $argv[3] ?? 'Offre';
$client = $argv[4] ?? 'Madame Rochat';
$verifier = ($argv[5] ?? '') === 'verifier' ? 1 : 0;
$pdo->prepare("INSERT INTO enregistrement (artisan_id, uuid, nom_origine, type_mime, taille, fichier, statut, recu_le)
    VALUES (?, ?, 'x.webm', 'audio/webm', 10, NULL, 'pret', UTC_TIMESTAMP())")
    ->execute([$id, sprintf('77777777-7777-4777-8777-%012d', random_int(0, 999999999999))]);
$numero = (int) $pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM offre WHERE artisan_id = $id")->fetchColumn();
$pdo->prepare("INSERT INTO offre (artisan_id, numero, titre, client_dicte, lieu_dicte, cree_le) VALUES (?, ?, ?, ?, 'Rue des Granges 4, 2800 Delémont', UTC_TIMESTAMP())")
    ->execute([$id, $numero, $titre, $client]);
$offre = (int) $pdo->lastInsertId();
$ligne = $pdo->prepare('INSERT INTO ligne (artisan_id, offre_id, rang, designation, quantite_milliemes, unite, prix_centimes, a_verifier) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
foreach ([['Protection des sols et des meubles', 1000, 'forfait', 18000, 0], ['Peinture des murs, deux couches', 54000, 'm²', 2800, 0], ['Peinture du plafond', 18000, 'm²', 2600, $verifier]] as $rang => [$d, $qte, $u, $p, $v]) {
    $ligne->execute([$id, $offre, $rang + 1, $d, $qte, $u, $p, $v]);
}
echo "$offre\n";
