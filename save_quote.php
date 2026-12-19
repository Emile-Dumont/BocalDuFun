<?php
require "db.php";
require "auth.php";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['film_id'])) {
    csrf_require();
    $film_id = intval($_POST['film_id']);
    $quote = mb_substr(trim($_POST['quote'] ?? ''), 0, 500);

    // Sécurité : le film doit appartenir à un bocal dont on est membre
    if (user_can_access_film($pdo, $film_id, $_SESSION['user_id'])) {
        $stmt = $pdo->prepare("UPDATE films SET quote = ? WHERE id = ?");
        $stmt->execute([$quote === '' ? null : $quote, $film_id]);
    }

    // Redirection intelligente
    if (isset($_POST['from']) && $_POST['from'] === 'details') {
        header("Location: film_details.php?id=" . $film_id);
    } else {
        header("Location: dashboard.php?filter=seen");
    }
} else {
    header("Location: dashboard.php");
}
exit;