<?php
// Base locale de développement (données inventées) : avance la fin d'une démo dans le passé, pour voir son écran de fin.
// Usage : php gratuit-finir.php <id du compte>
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
$n = $pdo->prepare("UPDATE artisan SET demo_fin = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id = ? AND demo = 1");
$n->execute([$id]);
echo "démo $id finie : ", $n->rowCount(), " ligne\n";
