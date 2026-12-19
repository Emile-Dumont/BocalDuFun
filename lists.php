<?php
require "db.php";
require "auth.php";

// Récupérer les listes de l'utilisateur AVEC le nombre de membres
// On ajoute un COUNT() pour savoir si on est seul ou plusieurs (pour l'affichage UX)
$stmt = $pdo->prepare("
    SELECT g.*, 
           (SELECT COUNT(*) FROM group_users gu2 WHERE gu2.group_id = g.id) as member_count
    FROM groups_table g
    JOIN group_users gu ON g.id = gu.group_id
    WHERE gu.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$my_lists = $stmt->fetchAll();

require "header.php";
?>

<div class="container page">
    <div class="page-head">
        <div>
            <p class="eyebrow">Vos listes communes</p>
            <h1>Mes bocaux</h1>
        </div>
    </div>

    <?php if (($_GET['error'] ?? '') === 'invalid_code'): ?>
        <div class="alert error"><?= icon('alert') ?> Ce code d'invitation ne correspond à aucun bocal.</div>
    <?php endif; ?>

    <div class="bocal-grid">
        <?php foreach ($my_lists as $list): ?>
            <?php
                // Message différent selon si on est seul ou plusieurs
                $isAlone = ($list['member_count'] <= 1);
                $confirmMsg = $isAlone
                    ? "Attention !\\n\\nVous êtes le dernier membre.\\nSi vous quittez, le bocal « " . addslashes($list['name']) . " » sera DÉFINITIVEMENT supprimé."
                    : "Voulez-vous quitter le bocal « " . addslashes($list['name']) . " » ?\\n\\nIl continuera d'exister pour les autres membres.";
            ?>
            <article class="bocal-card">
                <div class="bocal-card-head">
                    <h2><?= htmlspecialchars($list['name']) ?></h2>
                    <a href="leave_list.php?id=<?= $list['id'] ?>&token=<?= $_SESSION['csrf_token'] ?>"
                       class="btn-icon <?= $isAlone ? 'btn-delete' : '' ?>"
                       onclick="return confirm('<?= htmlspecialchars($confirmMsg, ENT_QUOTES) ?>');"
                       title="<?= $isAlone ? 'Supprimer le bocal' : 'Quitter le bocal' ?>"
                       aria-label="<?= $isAlone ? 'Supprimer le bocal' : 'Quitter le bocal' ?>">
                        <?= icon($isAlone ? 'trash' : 'leave') ?>
                    </a>
                </div>

                <div class="bocal-meta">
                    <span><strong><?= $list['member_count'] ?></strong> membre<?= $list['member_count'] > 1 ? 's' : '' ?></span>
                    <span>Code <span class="code"><?= htmlspecialchars($list['invite_code']) ?></span></span>
                </div>

                <div class="bocal-card-actions">
                    <a href="dashboard.php?group_id=<?= $list['id'] ?>" class="btn primary">Ouvrir <?= icon('arrow-right') ?></a>
                    <button type="button" class="btn" onclick="shareInvite(this, <?= htmlspecialchars(json_encode(invite_link($list['invite_code'])), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($list['name']), ENT_QUOTES) ?>)">
                        <?= icon('link') ?> <span class="share-label">Lien d'invitation</span>
                    </button>
                </div>
            </article>
        <?php endforeach; ?>

        <div class="bocal-card new">
            <h2>Nouveau bocal</h2>
            <form action="create_list.php" method="post">
                <?= csrf_field() ?>
                <label for="list_name" class="sr-only">Nom du bocal</label>
                <input type="text" id="list_name" name="list_name" placeholder="Ex : Soirées du vendredi" required>
                <button class="btn block"><?= icon('plus') ?> Créer</button>
            </form>
        </div>

        <div class="bocal-card new">
            <h2>Rejoindre un ami</h2>
            <form action="join_list.php" method="post">
                <?= csrf_field() ?>
                <label for="invite_code" class="sr-only">Code d'invitation</label>
                <input type="text" id="invite_code" name="invite_code" placeholder="Code d'invitation" autocapitalize="characters" required>
                <button class="btn block"><?= icon('users') ?> Rejoindre</button>
            </form>
        </div>
    </div>
</div>

<?php require "footer.php"; ?>
