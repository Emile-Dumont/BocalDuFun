<?php
require_once "db.php";
require_once "auth.php";

$user_id = $_SESSION['user_id'];
$success = null;
$error = null;

// --- LISTE DES AVATARS GÉNÉRIQUES DISPONIBLES ---
$generic_avatars = ['popcorn.svg', 'clap.svg', 'alien.svg', 'ticket.svg', 'lunettes.svg', 'ninja.svg'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
}

// 1. GESTION DU CHOIX D'UN AVATAR GÉNÉRIQUE
if (isset($_POST['choice_generic'])) {
    $chosen = $_POST['choice_generic'];
    if (in_array($chosen, $generic_avatars)) {
        // On enregistre le chemin relatif vers le dossier assets
        $new_avatar_value = "../assets/avatars/" . $chosen;
        $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
        if ($stmt->execute([$new_avatar_value, $user_id])) {
            $success = "Avatar mis à jour !";
        }
    }
}

// 2. GESTION DE L'UPLOAD CLASSIQUE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== 4) {
    $file = $_FILES['avatar'];
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
    $max_size = 2 * 1024 * 1024;
    $upload_dir = 'uploads/';

    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    // On vérifie le vrai contenu du fichier, pas seulement son extension
    $image_info = ($file['error'] === UPLOAD_ERR_OK) ? @getimagesize($file['tmp_name']) : false;
    $allowed_types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "L'envoi du fichier a échoué. Réessaie.";
    } elseif (!in_array($file_ext, $allowed_extensions) || !$image_info || !in_array($image_info[2], $allowed_types, true)) {
        $error = "Format non autorisé (.jpg, .png, .webp).";
    } elseif ($file['size'] > $max_size) {
        $error = "Fichier trop lourd (max 2Mo).";
    }

    if ($error === null) {
        $new_file_name = "avatar_" . $user_id . "_" . bin2hex(random_bytes(6)) . "." . $file_ext;
// Remplace la ligne 41 par celle-ci :
if (move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $upload_dir . $new_file_name)) {            $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $stmt->execute([$new_file_name, $user_id]);
            $success = "Photo mise à jour !";
        }
    }
}

require_once "header.php";
?>

<div class="container slim page">
    <a href="account.php" class="btn-back"><?= icon('arrow-left') ?> Retour au profil</a>
    <div class="page-head">
        <div>
            <p class="eyebrow">Profil</p>
            <h1>Ta photo</h1>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert success"><?= icon('check') ?> <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert error"><?= icon('alert') ?> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2 class="panel-title">Choisir un avatar</h2>
        <form method="POST" class="avatar-choices">
            <?= csrf_field() ?>
            <?php foreach ($generic_avatars as $img): ?>
                <button type="submit" name="choice_generic" value="<?= $img ?>" aria-label="Choisir l'avatar <?= htmlspecialchars(pathinfo($img, PATHINFO_FILENAME)) ?>">
                    <img src="assets/avatars/<?= $img ?>" alt="">
                </button>
            <?php endforeach; ?>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel-title">Ou importer ta propre photo</h2>
        <form action="" method="POST" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <label for="avatar" class="sr-only">Photo</label>
            <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp">
            <p class="field-hint" style="margin-top: -8px">JPG, PNG ou WebP, 2 Mo maximum.</p>
            <button type="submit" class="btn primary"><?= icon('image') ?> Importer</button>
        </form>
    </section>
</div>

<?php require_once "footer.php"; ?>
