<?php
require "db.php";
require "auth.php";

// Vérification du jeton CSRF
csrf_require();

if (isset($_GET['id']) && isset($_SESSION['active_group_id'])) {
    $film_id = intval($_GET['id']);
    $group_id = $_SESSION['active_group_id'];

    // Les notes du film partent avec lui
    $stmt = $pdo->prepare("DELETE r FROM ratings r JOIN films f ON f.id = r.film_id WHERE f.id = ? AND f.group_id = ?");
    $stmt->execute([$film_id, $group_id]);

    $stmt = $pdo->prepare("DELETE FROM films WHERE id = ? AND group_id = ?");
    $stmt->execute([$film_id, $group_id]);
}

header("Location: dashboard.php");
exit;
?>