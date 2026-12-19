<?php
require "db.php";
$error = null;

if ($_POST) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    // Vérifications de base
    if (!$username || !$email || !$password) {
        $error = "Veuillez remplir tous les champs.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Cette adresse email n'est pas valide.";
    } elseif (mb_strlen($username) > 30) {
        $error = "Le pseudo doit faire 30 caractères maximum.";
    } elseif (strlen($password) < 8) {
        $error = "Le mot de passe doit faire au moins 8 caractères.";
    } else {
        
        // --- NOUVEAUTÉ : ON VÉRIFIE SI LE PSEUDO OU L'EMAIL EXISTE DÉJÀ ---
        $check = $pdo->prepare("SELECT username, email FROM users WHERE username = ? OR email = ?");
        $check->execute([$username, $email]);
        $existingUser = $check->fetch();

        if ($existingUser) {
            // On affiche un message d'erreur précis selon le problème
            if (strtolower($existingUser['username']) === strtolower($username)) {
                $error = "Ce pseudo est déjà pris, choisis-en un autre.";
            } else {
                $error = "Cet email est déjà utilisé pour un autre compte.";
            }
        } else {
            // Si tout est bon, on procède à l'inscription
            try {
                $pdo->beginTransaction();

                // 1. Créer User
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)");
                $stmt->execute([$username, $email, $hash]);
                $uid = $pdo->lastInsertId();

                // 2. Créer une liste par défaut "Ma Liste"
                $code = generate_invite_code($pdo);
                $stmt = $pdo->prepare("INSERT INTO groups_table (name, invite_code) VALUES (?, ?)");
                $stmt->execute(["Ma Liste Perso", $code]);
                $gid = $pdo->lastInsertId();

                // 3. Lier User et Liste
                $pdo->prepare("INSERT INTO group_users (user_id, group_id) VALUES (?, ?)")->execute([$uid, $gid]);

                $pdo->commit();

                // Connexion auto
                session_regenerate_id(true);
                $_SESSION['user_id'] = $uid;
                $_SESSION['active_group_id'] = $gid;
                
                header("Location: " . (pending_invite_redirect() ?? "dashboard.php"));
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Erreur technique lors de l'inscription.";
            }
        }
    }
}
require "header.php";
?>

<div class="container page">
    <div class="form-card">
        <h1>Créer un compte</h1>
        <p class="lead"><?= !empty($_SESSION['pending_invite']) ? "Crée ton compte, puis tu rejoindras le bocal de ton ami." : "Un pseudo, un email, et ton premier bocal t'attend." ?></p>

        <?php if ($error): ?>
            <div class="alert error"><?= icon('alert') ?> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="field">
                <label for="username">Pseudo</label>
                <input type="text" id="username" name="username" required maxlength="30" autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required autocomplete="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
                <p class="field-hint">8 caractères minimum.</p>
            </div>
            <button class="btn primary big block">Créer mon compte</button>
        </form>
        <p class="form-foot">Déjà un compte ? <a href="login.php" class="link">Connexion</a></p>
    </div>
</div>

<?php require "footer.php"; ?>
