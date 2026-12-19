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

<div class="container page">
    <div class="form-card">
        <a href="account.php" class="btn-back"><?= icon('arrow-left') ?> Retour au profil</a>
        <h1>Mot de passe</h1>

        <?php if ($success): ?>
            <div class="alert success"><?= icon('check') ?> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert error"><?= icon('alert') ?> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($is_demo): ?>
            <p class="muted">Le compte de démonstration est partagé : son mot de passe ne peut pas être modifié.</p>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="field">
                    <label for="current_password">Mot de passe actuel</label>
                    <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="field">
                    <label for="new_password">Nouveau mot de passe</label>
                    <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                    <p class="field-hint">8 caractères minimum.</p>
                </div>
                <div class="field">
                    <label for="confirm_password">Confirmer le nouveau mot de passe</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
                </div>
                <button class="btn primary big block">Enregistrer</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require_once "footer.php"; ?>
