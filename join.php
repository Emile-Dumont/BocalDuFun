<?php
// join.php - Page ouverte par un lien d'invitation : aperçu du bocal + bouton pour le rejoindre
require "db.php";

$code = strtoupper(trim($_GET['code'] ?? $_POST['code'] ?? ''));
$group = null;

if (preg_match('/^[A-Z0-9]{4,10}$/', $code)) {
    $stmt = $pdo->prepare("SELECT id, name FROM groups_table WHERE invite_code = ?");
    $stmt->execute([$code]);
    $group = $stmt->fetch();
}

if (!$group) {
    show_error(404, "Invitation introuvable", "Ce lien d'invitation n'est pas valable. Demande à ton ami de te renvoyer le lien de son bocal.");
}

$user_id = $_SESSION['user_id'] ?? null;

// Déjà membre ? On ouvre directement le bocal
if ($user_id) {
    $check = $pdo->prepare("SELECT 1 FROM group_users WHERE user_id = ? AND group_id = ?");
    $check->execute([$user_id, $group['id']]);
    if ($check->fetch()) {
        header("Location: dashboard.php?group_id=" . $group['id']);
        exit;
    }
}

// Rejoindre (formulaire protégé par le jeton CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user_id) {
        header("Location: join.php?code=" . rawurlencode($code));
        exit;
    }
    csrf_require();

    $pdo->prepare("INSERT IGNORE INTO group_users (user_id, group_id) VALUES (?, ?)")->execute([$user_id, $group['id']]);
    // Une éventuelle invitation en attente pour ce bocal n'a plus lieu d'être
    $pdo->prepare("DELETE FROM group_invitations WHERE group_id = ? AND invitee_id = ?")->execute([$group['id'], $user_id]);

    $_SESSION['active_group_id'] = $group['id'];
    header("Location: dashboard.php?group_id=" . $group['id']);
    exit;
}

// Pas connecté : on garde le code pour revenir ici après connexion ou inscription
if (!$user_id) {
    $_SESSION['pending_invite'] = $code;
}

// Aperçu du bocal
$stmt = $pdo->prepare("SELECT u.username FROM group_users gu JOIN users u ON u.id = gu.user_id WHERE gu.group_id = ? ORDER BY u.username");
$stmt->execute([$group['id']]);
$members = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM films WHERE group_id = ? AND seen = 0");
$stmt->execute([$group['id']]);
$toWatch = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT title, poster_url FROM films WHERE group_id = ? AND seen = 0 ORDER BY id DESC LIMIT 5");
$stmt->execute([$group['id']]);
$posters = $stmt->fetchAll();

// « Léa, Tom et 2 autres »
$shown = array_slice($members, 0, 3);
$membersText = implode(', ', $shown);
if (count($members) > 3) {
    $membersText .= ' et ' . (count($members) - 3) . ' autre' . (count($members) - 3 > 1 ? 's' : '');
}

require "header.php";
?>

<div class="container slim page">
    <div class="invite-card">
        <?php if (!empty($posters)): ?>
            <div class="invite-posters" aria-hidden="true">
                <?php foreach ($posters as $p): ?>
                    <img src="<?= htmlspecialchars($p['poster_url']) ?>" alt="">
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <p class="eyebrow">Tu es invité dans le bocal</p>
        <h1><?= htmlspecialchars($group['name']) ?></h1>
        <p class="lead">
            <?= count($members) ?> membre<?= count($members) > 1 ? 's' : '' ?><?= $membersText ? ' : ' . htmlspecialchars($membersText) : '' ?>
            · <?= $toWatch ?> film<?= $toWatch > 1 ? 's' : '' ?> à voir
        </p>

        <?php if ($user_id): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="code" value="<?= htmlspecialchars($code) ?>">
                <button type="submit" class="btn primary big"><?= icon('users') ?> Rejoindre le bocal</button>
            </form>
        <?php else: ?>
            <div class="actions">
                <a href="register.php" class="btn primary big">Créer un compte et rejoindre</a>
                <a href="login.php" class="btn big">J'ai déjà un compte</a>
            </div>
            <p class="field-hint">Après ta connexion, tu reviendras automatiquement sur cette invitation.</p>
        <?php endif; ?>
    </div>
</div>

<?php require "footer.php"; ?>
