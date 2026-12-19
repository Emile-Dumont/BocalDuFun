<?php
// error_page.php - Affichée par show_error() (functions.php) et par 404.php
$error_code = $error_code ?? 404;
$error_title = $error_title ?? "Page introuvable";
$error_message = $error_message ?? "Cette page n'existe pas, ou plus.";

require_once __DIR__ . "/header.php";
?>

<div class="container slim page">
    <div class="error-page">
        <p class="error-code"><?= intval($error_code) ?></p>
        <h1><?= htmlspecialchars($error_title) ?></h1>
        <p class="lead"><?= htmlspecialchars($error_message) ?></p>
        <div class="actions">
            <a href="javascript:history.back()" class="btn"><?= icon('arrow-left') ?> Retour</a>
            <a href="<?= isset($_SESSION['user_id']) ? 'lists.php' : 'index.php' ?>" class="btn primary"><?= isset($_SESSION['user_id']) ? 'Mes bocaux' : "Page d'accueil" ?></a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/footer.php"; ?>
