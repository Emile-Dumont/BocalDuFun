<?php
require "db.php";
require "auth.php";
$user_id = $_SESSION['user_id'];

// 1. Recherche d'utilisateurs
$search = $_GET['q'] ?? '';
$searchResults = [];
if ($search) {
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE username LIKE ? AND id != ? LIMIT 10");
    $stmt->execute(["%$search%", $user_id]);
    $searchResults = $stmt->fetchAll();
}

// 2. Récupération des relations (Uniquement Amis acceptés)
$stmt = $pdo->prepare("
    SELECT f.id as friendship_id, f.status, f.user_id as requester_id, u.id as friend_id, u.username 
    FROM friends f
    JOIN users u ON (u.id = f.user_id OR u.id = f.friend_id)
    WHERE (f.user_id = ? OR f.friend_id = ?) AND u.id != ? AND f.status = 'accepted'
");
$stmt->execute([$user_id, $user_id, $user_id]);
$friends = $stmt->fetchAll();

// Fonction pour vérifier le statut pendant la recherche
function getStatus($searched_id, $pdo, $my_id) {
    $stmt = $pdo->prepare("SELECT status, user_id as requester FROM friends WHERE (user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)");
    $stmt->execute([$my_id, $searched_id, $searched_id, $my_id]);
    return $stmt->fetch();
}

require "header.php";
?>

<div class="container slim page">
    <a href="account.php" class="btn-back"><?= icon('arrow-left') ?> Retour au profil</a>
    <div class="page-head">
        <div>
            <p class="eyebrow">Ton cercle</p>
            <h1>Mes amis</h1>
        </div>
    </div>

    <section class="panel">
        <h2 class="panel-title"><?= icon('search') ?> Trouver un ami</h2>
        <form method="get" class="search-xl">
            <label for="q" class="sr-only">Pseudo</label>
            <input type="text" id="q" name="q" placeholder="Entre un pseudo…" value="<?= htmlspecialchars($search) ?>">
            <button type="submit" class="btn primary">Chercher</button>
        </form>

        <?php if ($search): ?>
            <div class="list" style="margin-top: 16px">
                <?php if (empty($searchResults)): ?>
                    <p class="muted">Aucun utilisateur trouvé pour « <?= htmlspecialchars($search) ?> ».</p>
                <?php else: ?>
                    <?php foreach ($searchResults as $user):
                        $rel = getStatus($user['id'], $pdo, $user_id);
                    ?>
                        <div class="list-item">
                            <span class="who"><?= icon('user') ?> <a href="account.php?id=<?= $user['id'] ?>"><?= htmlspecialchars($user['username']) ?></a></span>
                            <div class="item-actions">
                                <?php if (!$rel): ?>
                                    <a href="friend_action.php?action=add&id=<?= $user['id'] ?>&<?= csrf_query() ?>" class="btn btn-small primary"><?= icon('user-plus') ?> Ajouter</a>
                                <?php elseif ($rel['status'] === 'accepted'): ?>
                                    <span class="status ok"><?= icon('check') ?> Ami</span>
                                <?php elseif ($rel['status'] === 'pending' && $rel['requester'] == $user_id): ?>
                                    <span class="status"><?= icon('clock') ?> Demande envoyée</span>
                                <?php elseif ($rel['status'] === 'pending' && $rel['requester'] != $user_id): ?>
                                    <a href="friend_action.php?action=accept&id=<?= $user['id'] ?>&<?= csrf_query() ?>" class="btn btn-small success"><?= icon('check') ?> Accepter</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2 class="panel-title"><?= icon('users') ?> Ma liste <span class="chip"><?= count($friends) ?></span></h2>
        <?php if (empty($friends)): ?>
            <p class="muted">Tu n'as pas encore d'amis sur Bocal. Cherche leur pseudo juste au-dessus.</p>
        <?php else: ?>
            <div class="list">
                <?php foreach ($friends as $friend): ?>
                    <div class="list-item">
                        <span class="who"><?= icon('user') ?> <a href="account.php?id=<?= $friend['friend_id'] ?>"><?= htmlspecialchars($friend['username']) ?></a></span>
                        <a href="friend_action.php?action=remove&id=<?= $friend['friend_id'] ?>&<?= csrf_query() ?>"
                           onclick="return confirm('<?= htmlspecialchars('Retirer ' . addslashes($friend['username']) . ' de tes amis ?', ENT_QUOTES) ?>');"
                           class="link-danger">Retirer</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require "footer.php"; ?>
