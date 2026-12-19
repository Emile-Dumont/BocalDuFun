<?php
require "db.php";

// La déconnexion se fait par un formulaire protégé (voir account.php)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    header("Location: account.php");
    exit;
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
}
session_destroy();
header("Location: index.php");
exit;
