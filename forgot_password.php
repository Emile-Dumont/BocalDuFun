<?php
// forgot_password.php - Demande d'un lien de réinitialisation par email
require "db.php";

$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Pas de réinitialisation pour le compte de démonstration partagé
    if ($user && $user['email'] !== 'demo@bocal.app') {
        // Limite : 3 demandes par heure et par compte
        $count = $pdo->prepare("SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR");
        $count->execute([$user['id']]);

        if ($count->fetchColumn() < 3) {
            // Le jeton est envoyé par mail ; seul son hash est stocké en base
            $token = bin2hex(random_bytes(32));
            $insert = $pdo->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)");
            $insert->execute([$user['id'], hash('sha256', $token)]);

            // Adresse fixe : on ne se fie pas à l'en-tête Host envoyé par le navigateur
            $base = rtrim($config['app_url'] ?? 'https://bocaldufun.alwaysdata.net', '/');
            $link = $base . '/reset_password.php?token=' . $token;

            $subject = '=?UTF-8?B?' . base64_encode('Réinitialisation de ton mot de passe Bocal.app') . '?=';
            $body = "Salut " . $user['username'] . ",\n\n"
                  . "Tu as demandé à réinitialiser ton mot de passe sur Bocal.app.\n"
                  . "Clique sur ce lien pour en choisir un nouveau (valable 1 heure) :\n\n"
                  . $link . "\n\n"
                  . "Si ce n'est pas toi, ignore ce mail : ton mot de passe ne changera pas.\n\n"
                  . "L'équipe Bocal.app 🍿";
            $from = $config['mail_from'] ?? 'noreply@bocaldufun.alwaysdata.net';
            $headers = "From: Bocal.app <$from>\r\n"
                     . "Content-Type: text/plain; charset=UTF-8\r\n";

            mail($user['email'], $subject, $body, $headers);
        }
    }

    // Même message dans tous les cas, pour ne pas révéler quels emails sont inscrits
    $sent = true;
}

require "header.php";
?>

<div class="container page">
    <div class="form-card">
        <h1>Mot de passe oublié</h1>

        <?php if ($sent): ?>
            <div class="alert success"><?= icon('mail') ?> <span>Si un compte existe avec cette adresse, un email avec un lien vient d'être envoyé. Pense à regarder dans tes spams.</span></div>
            <a href="login.php" class="btn block"><?= icon('arrow-left') ?> Retour à la connexion</a>
        <?php else: ?>
            <p class="lead">Entre ton adresse email : on t'envoie un lien pour choisir un nouveau mot de passe.</p>
            <form method="post">
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required autocomplete="email">
                </div>
                <button class="btn primary big block">Envoyer le lien</button>
            </form>
            <p class="form-foot"><a href="login.php" class="link">Retour à la connexion</a></p>
        <?php endif; ?>
    </div>
</div>

<?php require "footer.php"; ?>
