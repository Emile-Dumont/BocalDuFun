<?php
// 403.php - Page affichée quand l'accès à un fichier est interdit (voir .htaccess)
require_once __DIR__ . "/db.php";
http_response_code(403);
$error_code = 403;
$error_title = "Cabine de projection";
$error_message = "Cette porte est réservée au projectionniste. Il n'y a rien à voir ici, retourne dans la salle.";
require __DIR__ . "/error_page.php";
