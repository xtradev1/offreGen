<?php
// Base locale de développement (données inventées) : pose N dictées reçues sur un compte, sans appeler l'IA, pour voir
// le plafond d'un compte gratuit. Usage : php lot13-dictees.php <id du compte> <nombre>
$id = (int) ($argv[1] ?? 0);
$n = (int) ($argv[2] ?? 0);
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
$pose = $pdo->prepare("INSERT INTO enregistrement (artisan_id, uuid, nom_origine, type_mime, taille, fichier, statut, recu_le)
    VALUES (?, ?, 'x.webm', 'audio/webm', 10, NULL, 'pret', UTC_TIMESTAMP())");
for ($i = 0; $i < $n; $i++) {
    $pose->execute([$id, sprintf('77777777-7777-4777-8777-%012d', random_int(0, 999999999999))]);
}
$compte = $pdo->query("SELECT demo, offres_max, acces_en_attente, compte_gratuit_le IS NOT NULL AS gratuit FROM artisan WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
echo "compte <id> : $n dictées posées ; ", json_encode($compte), "\n";
