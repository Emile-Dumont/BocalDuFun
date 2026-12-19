<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
// Génération d'un jeton CSRF unique pour la session (voir functions.php)
csrf_token();