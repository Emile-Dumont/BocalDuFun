<?php
require "db.php";
$error = null;

if ($_POST) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$_POST['email']]);
    $user = $stmt->fetch();

    if ($user && password_verify($_POST['password'], $user['password_hash'])) {
        session_regenerate_id(true); // évite la fixation de session
        $_SESSION['user_id'] = $user['id'];
        
        // On revient sur l'invitation si on en suivait une, sinon vers les bocaux
        header("Location: " . (pending_invite_redirect() ?? "lists.php"));
        exit;
    } else {
        $error = "Email ou mot de passe incorrect";
    }
}
require "header.php";
?>

<div class="container page">
    <div class="form-card">
        <h1>Bon retour</h1>
        <p class="lead"><?= !empty($_SESSION['pending_invite']) ? 'Connecte-toi pour rejoindre le bocal de ton ami.' : 'Connecte-toi pour retrouver tes bocaux.' ?></p>

        <?php if ($error): ?>
            <div class="alert error"><?= icon('alert') ?> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required autocomplete="email">
            </div>
            <div class="field">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <a href="forgot_password.php" class="link small" style="align-self: flex-end">Mot de passe oublié ?</a>
            <button class="btn primary big block">Connexion</button>
        </form>
        <p class="form-foot">Pas encore de compte ? <a href="register.php" class="link">Créer un compte</a></p>
    </div>
</div>

<?php require "footer.php"; ?>
