<?php
require "db.php";
require "auth.php";
csrf_require();

$film_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];

// Sécurité : on ne note que les films de ses propres bocaux
if ($film_id && user_can_access_film($pdo, $film_id, $user_id)) {

    // CAS 1 : SUPPRESSION DE LA NOTE
    if (isset($_GET['action']) && $_GET['action'] === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM ratings WHERE film_id = ? AND user_id = ?");
        $stmt->execute([$film_id, $user_id]);
    }
    // CAS 2 : AJOUT OU MODIFICATION DE LA NOTE
    elseif (isset($_GET['rating'])) {
        $rating = round(floatval($_GET['rating']) * 2) / 2; // par demi-étoile

        // Sécurité : note entre 0.5 et 5
        if ($rating >= 0.5 && $rating <= 5) {
            $stmt = $pdo->prepare("
                INSERT INTO ratings (film_id, user_id, rating)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE rating = ?
            ");
            $stmt->execute([$film_id, $user_id, $rating, $rating]);
        }
    }
}

// GESTION REDIRECTION
if (isset($_GET['from']) && $_GET['from'] === 'details') {
    header("Location: film_details.php?id=" . $film_id);
    exit;
}
redirect_back("dashboard.php?filter=seen");
