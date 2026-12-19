<?php
require "db.php";
require "auth.php";
$user_id = $_SESSION['user_id'];

// 1. Récupérer les demandes d'amis reçues
$stmtF = $pdo->prepare("
    SELECT f.user_id as requester_id, u.username 
    FROM friends f 
    JOIN users u ON f.user_id = u.id 
    WHERE f.friend_id = ? AND f.status = 'pending'
");
$stmtF->execute([$user_id]);
$friend_requests = $stmtF->fetchAll();

// 2. Récupérer les invitations aux bocaux
$stmtG = $pdo->prepare("
    SELECT gi.id as invite_id, gi.group_id, g.name as group_name, u.username as inviter_name 
    FROM group_invitations gi 
    JOIN groups_table g ON gi.group_id = g.id 
    JOIN users u ON gi.inviter_id = u.id 
    WHERE gi.invitee_id = ?
");
$stmtG->execute([$user_id]);
$group_invitations = $stmtG->fetchAll();

require "header.php";
?>

<div class="container slim page">
    <div class="page-head">
        <div>
            <p class="eyebrow">Boîte de réception</p>
            <h1>Notifications</h1>
        </div>
    </div>

    <?php if (empty($friend_requests) && empty($group_invitations)): ?>
        <div class="empty">
            <h2>Tout est calme</h2>
            <p>Aucune demande d'ami ni invitation en attente.</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($friend_requests)): ?>
        <section class="panel">
            <h2 class="panel-title"><?= icon('user-plus') ?> Demandes d'amis</h2>
            <div class="list">
                <?php foreach ($friend_requests as $req): ?>
                    <div class="list-item">
                        <span><strong><?= htmlspecialchars($req['username']) ?></strong> veut devenir ton ami.</span>
                        <div class="item-actions">
                            <a href="friend_action.php?action=accept&id=<?= $req['requester_id'] ?>&<?= csrf_query() ?>" class="btn btn-small success"><?= icon('check') ?> Accepter</a>
                            <a href="friend_action.php?action=reject&id=<?= $req['requester_id'] ?>&<?= csrf_query() ?>" class="btn-icon btn-delete" title="Refuser" aria-label="Refuser"><?= icon('x') ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($group_invitations)): ?>
        <section class="panel">
            <h2 class="panel-title"><?= icon('folder') ?> Invitations à des bocaux</h2>
            <div class="list">
                <?php foreach ($group_invitations as $inv): ?>
                    <div class="list-item">
                        <span><strong><?= htmlspecialchars($inv['inviter_name']) ?></strong> t'invite dans « <?= htmlspecialchars($inv['group_name']) ?> ».</span>
                        <div class="item-actions">
                            <a href="invitation_action.php?action=accept&id=<?= $inv['invite_id'] ?>&<?= csrf_query() ?>" class="btn btn-small success"><?= icon('check') ?> Rejoindre</a>
                            <a href="invitation_action.php?action=reject&id=<?= $inv['invite_id'] ?>&<?= csrf_query() ?>" class="btn-icon btn-delete" title="Ignorer" aria-label="Ignorer"><?= icon('x') ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php require "footer.php"; ?>
