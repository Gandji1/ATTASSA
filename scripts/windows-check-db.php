<?php
// Vérifie que MySQL (XAMPP) répond et crée la base si besoin. Utilisé par les .bat Windows.
$env = [];
foreach (@file(__DIR__.'/../.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    if (preg_match('/^\s*([A-Z_]+)\s*=\s*"?([^"]*)"?\s*$/', $line, $m)) $env[$m[1]] = $m[2];
}
$host = $env['DB_HOST'] ?? '127.0.0.1';
$port = $env['DB_PORT'] ?? '3306';
$db   = $env['DB_DATABASE'] ?? 'attasabook';
$user = $env['DB_USERNAME'] ?? 'root';
$pass = $env['DB_PASSWORD'] ?? '';
try {
    $pdo = new PDO("mysql:host=$host;port=$port", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERREUR] MySQL ne répond pas sur $host:$port.\n");
    fwrite(STDERR, "         Ouvrez le panneau XAMPP et cliquez sur Start à côté de MySQL.\n");
    fwrite(STDERR, "         Détail : ".$e->getMessage()."\n");
    exit(1);
}
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "MySQL OK, base `$db` prête.\n";
