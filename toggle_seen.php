<?php
require "db.php";
require "auth.php";

csrf_require();

if (isset($_GET['id']) && isset($_SESSION['active_group_id'])) {
    $film_id = intval($_GET['id']);
    $group_id = $_SESSION['active_group_id'];

    $stmt = $pdo->prepare("UPDATE films SET seen = NOT seen WHERE id = ? AND group_id = ?");
    $stmt->execute([$film_id, $group_id]);
}

redirect_back("dashboard.php");