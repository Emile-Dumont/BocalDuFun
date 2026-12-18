<?php
// change_password.php - Permet à l'utilisateur connecté de changer son mot de passe
require_once "db.php";
require_once "auth.php";

$user_id = $_SESSION['user_id'];
$error = null;
$success = null;

$stmt = $pdo->prepare("SELECT email, password_hash FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Le compte de démo est partagé : personne ne doit pouvoir changer son mot de passe
$is_demo = ($user['email'] === 'demo@bocal.app');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!isset($_POST['token']) || !hash_equals($_SESSION['csrf_token'], $_POST['token'])) {
        $error = "Session expirée, recharge la page et réessaie.";
    } elseif ($is_demo) {
        $error = "Le mot de passe du compte de démonstration ne peut pas être modifié.";
    } elseif (!password_verify($current, $user['password_hash'])) {
        $error = "Mot de passe actuel incorrect.";
    } elseif (strlen($new) < 8) {
        $error = "Le nouveau mot de passe doit faire au moins 8 caractères.";
    } elseif ($new !== $confirm) {
        $error = "Les deux nouveaux mots de passe ne correspondent pas.";
    } elseif (password_verify($new, $user['password_hash'])) {
        $error = "Le nouveau mot de passe doit être différent de l'actuel.";
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $update->execute([$hash, $user_id]);
        session_regenerate_id(true);
        $success = "Mot de passe modifié !";
    }
}

require_once "header.php";
?>

<div class="container" style="max-width: 500px;">
    <div class="dashboard-header">
        <h1>🔒 Changer mon mot de passe</h1>
        <a href="account.php" class="btn btn-small" style="background: var(--input-bg);">← Retour</a>
    </div>

    <?php if ($success): ?>
        <div style="background: rgba(46, 204, 113, 0.2); color: #2ecc71; padding: 15px; border-radius: 10px; margin-bottom: 20px; text-align: center;">✅ <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="form-card">
        <?php if ($is_demo): ?>
            <p style="opacity: 0.8;">Le compte de démonstration est partagé : son mot de passe ne peut pas être modifié.</p>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="password" name="current_password" placeholder="Mot de passe actuel" required autocomplete="current-password">
                <input type="password" name="new_password" placeholder="Nouveau mot de passe (8 caractères min.)" required minlength="8" autocomplete="new-password">
                <input type="password" name="confirm_password" placeholder="Confirmer le nouveau mot de passe" required minlength="8" autocomplete="new-password">
                <button class="btn primary" style="width: 100%;">Enregistrer</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require_once "footer.php"; ?>
