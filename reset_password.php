<?php
// reset_password.php - Choix d'un nouveau mot de passe via le lien reçu par mail
require "db.php";

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$error = null;
$done = false;
$reset = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare("SELECT id, user_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW()");
    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch();
}

if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($new) < 8) {
        $error = "Le mot de passe doit faire au moins 8 caractères.";
    } elseif ($new !== $confirm) {
        $error = "Les deux mots de passe ne correspondent pas.";
    } else {
        $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $update->execute([password_hash($new, PASSWORD_DEFAULT), $reset['user_id']]);

        // Le lien ne sert qu'une fois : on supprime tous les jetons de ce compte
        $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$reset['user_id']]);
        $done = true;
    }
}

require "header.php";
?>

<div class="container page">
    <div class="form-card">
        <h1>Nouveau mot de passe</h1>

        <?php if ($done): ?>
            <div class="alert success"><?= icon('check') ?> Ton mot de passe a été modifié.</div>
            <a href="login.php" class="btn primary big block">Se connecter</a>
        <?php elseif (!$reset): ?>
            <div class="alert error"><?= icon('alert') ?> Ce lien est invalide ou a expiré.</div>
            <a href="forgot_password.php" class="btn block">Demander un nouveau lien</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert error"><?= icon('alert') ?> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <div class="field">
                    <label for="new_password">Nouveau mot de passe</label>
                    <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                    <p class="field-hint">8 caractères minimum.</p>
                </div>
                <div class="field">
                    <label for="confirm_password">Confirmer</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
                </div>
                <button class="btn primary big block">Enregistrer</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require "footer.php"; ?>
