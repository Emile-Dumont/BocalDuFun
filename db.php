<?php
// Session : dure 1 semaine, cookie invisible pour JavaScript et non envoyé par les autres sites
ini_set('session.gc_maxlifetime', 604800);
ini_set('session.use_strict_mode', 1);
session_set_cookie_params([
    'lifetime' => 604800,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';

// 1. On charge la configuration sécurisée
$config = require __DIR__ . '/config.php';

// 2. On utilise les variables du fichier de configuration
$host = $config['db_host'];
$db   = $config['db_name'];
$user = $config['db_user'];
$pass = $config['db_pass'];

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    $pdo = null;
    show_error(503, "Service indisponible", "Le site n'arrive pas à joindre sa base de données. Réessaie dans quelques minutes.");
}
