<?php
// 404.php - Page affichée quand une adresse n'existe pas (voir .htaccess)
require_once __DIR__ . "/db.php";
http_response_code(404);
$error_code = 404;
$error_title = "Ce film n'est pas à l'affiche";
$error_message = "La page que tu cherches n'existe pas, ou elle a été déplacée.";
require __DIR__ . "/error_page.php";
