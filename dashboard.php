<?php
require "db.php";
require "auth.php";

// 1. Gestion Liste Active
if (isset($_GET['group_id'])) {
    $requested_id = intval($_GET['group_id']);
    $check = $pdo->prepare("SELECT 1 FROM group_users WHERE user_id = ? AND group_id = ?");
    $check->execute([$_SESSION['user_id'], $requested_id]);
    if ($check->fetch()) $_SESSION['active_group_id'] = $requested_id;
}
$group_id = $_SESSION['active_group_id'] ?? null;
if (!$group_id) { header("Location: lists.php"); exit; }

// Nom de la liste
$stmtName = $pdo->prepare("SELECT name, invite_code FROM groups_table WHERE id = ?");
$stmtName->execute([$group_id]);
$current_group = $stmtName->fetch();
$current_list_name = $current_group['name'] ?? 'Mon Bocal';
$current_invite_code = $current_group['invite_code'] ?? '';

// --- NOUVEAU : Récupérer les amis qui ne sont PAS encore dans ce bocal ---
$stmtFriends = $pdo->prepare("
    SELECT u.id, u.username
    FROM friends f
    JOIN users u ON (u.id = f.friend_id OR u.id = f.user_id)
    WHERE (f.user_id = ? OR f.friend_id = ?) 
      AND f.status = 'accepted'
      AND u.id != ?
      AND u.id NOT IN (SELECT user_id FROM group_users WHERE group_id = ?)
");
$stmtFriends->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $group_id]);
$invitableFriends = $stmtFriends->fetchAll();
// --------------------------------------------------------------------------

// 2. Filtres & Tri
$filter = $_GET['filter'] ?? 'not_seen'; 
$search = $_GET['q'] ?? '';
$sort   = $_GET['sort'] ?? 'date_desc';

// 3. Stats
$countAll = $pdo->prepare("SELECT COUNT(*) FROM films WHERE group_id = ?");
$countAll->execute([$group_id]);
$totalFilms = $countAll->fetchColumn();
$countSeen = $pdo->prepare("SELECT COUNT(*) FROM films WHERE group_id = ? AND seen = 1");
$countSeen->execute([$group_id]);
$totalSeen = $countSeen->fetchColumn();
$totalToWatch = $totalFilms - $totalSeen;

// 4. Construction de la requête SQL
$orderBy = "f.id DESC";
switch ($sort) {
    case 'date_asc':   $orderBy = "f.id ASC"; break;
    case 'alpha_asc':  $orderBy = "f.title ASC"; break;
    case 'alpha_desc': $orderBy = "f.title DESC"; break;
    case 'rate_desc':  $orderBy = "average_rating DESC"; break;
    case 'rate_asc':   $orderBy = "average_rating ASC"; break;
    default:           $orderBy = "f.id DESC"; break;
}

$sql = "
    SELECT f.*, u.username, AVG(r.rating) as average_rating
    FROM films f 
    JOIN users u ON f.added_by = u.id 
    LEFT JOIN ratings r ON f.id = r.film_id
    WHERE f.group_id = ?
";
$params = [$group_id];

if (!empty($search)) { $sql .= " AND f.title LIKE ?"; $params[] = "%$search%"; }
if ($filter === 'not_seen') $sql .= " AND f.seen = 0";
elseif ($filter === 'seen') $sql .= " AND f.seen = 1";

$sql .= " GROUP BY f.id ORDER BY $orderBy";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$films = $stmt->fetchAll();

require "header.php";
$sortOptions = [
    'date_desc'  => 'Ajout récent',
    'date_asc'   => 'Ajout ancien',
    'alpha_asc'  => 'A → Z',
    'alpha_desc' => 'Z → A',
    'rate_desc'  => 'Meilleure note',
    'rate_asc'   => 'Moins bonne note',
];
?>

<div class="container page">
    <div class="page-head">
        <div>
            <p class="eyebrow">Bocal</p>
            <h1><?= htmlspecialchars($current_list_name) ?></h1>
        </div>
        <div class="actions">
            <button type="button" onclick="document.getElementById('inviteModal').classList.remove('hidden')" class="btn"><?= icon('user-plus') ?> Inviter</button>
            <a href="add_film.php" class="btn"><?= icon('plus') ?> Ajouter un film</a>
            <?php if ($totalToWatch > 0): ?>
                <button type="button" onclick="document.getElementById('filterModal').classList.remove('hidden')" class="btn primary"><?= icon('dice') ?> Tirer au sort</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="toolbar">
        <div class="stats-bar">
            <div class="stat-item"><span class="stat-number"><?= $totalFilms ?></span><span class="stat-label">films</span></div>
            <div class="stat-item"><span class="stat-number"><?= $totalSeen ?></span><span class="stat-label">vus</span></div>
            <div class="stat-item"><span class="stat-number accent"><?= $totalToWatch ?></span><span class="stat-label">à voir</span></div>
        </div>

        <nav class="filters" aria-label="Filtrer les films">
            <a href="?filter=not_seen&q=<?= urlencode($search) ?>&sort=<?= urlencode($sort) ?>" class="<?= $filter === 'not_seen' ? 'active' : '' ?>">À voir</a>
            <a href="?filter=seen&q=<?= urlencode($search) ?>&sort=<?= urlencode($sort) ?>" class="<?= $filter === 'seen' ? 'active' : '' ?>">Vus</a>
            <a href="?filter=all&q=<?= urlencode($search) ?>&sort=<?= urlencode($sort) ?>" class="<?= $filter === 'all' ? 'active' : '' ?>">Tous</a>
        </nav>
    </div>

    <form method="get" class="toolbar search-row">
        <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
        <div class="input-icon search-field">
            <?= icon('search') ?>
            <label for="q" class="sr-only">Rechercher un film</label>
            <input type="search" id="q" name="q" placeholder="Rechercher dans le bocal…" value="<?= htmlspecialchars($search) ?>">
        </div>
        <label for="sort" class="sr-only">Trier</label>
        <select id="sort" name="sort" class="sort-select" onchange="this.form.submit()">
            <?php foreach ($sortOptions as $value => $label): ?>
                <option value="<?= $value ?>" <?= $sort == $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if (empty($films)): ?>
        <div class="empty">
            <h2><?= $search ? 'Aucun film trouvé' : 'Le bocal est vide' ?></h2>
            <p><?= $search ? 'Essaie un autre titre.' : 'Ajoute un premier film pour lancer la soirée.' ?></p>
            <?php if (!$search): ?>
                <p style="margin-top: 18px"><a href="add_film.php" class="btn primary"><?= icon('plus') ?> Ajouter un film</a></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="film-grid">
            <?php foreach ($films as $film): ?>
                <?php $link = ($film['seen'] || empty($film['tmdb_id'])) ? "film_details.php?id=" . $film['id'] : "preview.php?id=" . intval($film['tmdb_id']); ?>
                <article class="film-card <?= ($film['seen'] && $filter === 'all') ? 'seen-card' : '' ?>">
                    <div class="card-poster-wrapper">
                        <a href="<?= $link ?>" class="details-link">
                            <img src="<?= htmlspecialchars($film["poster_url"]) ?>" alt="<?= htmlspecialchars($film["title"]) ?>" loading="lazy">
                            <?php if ($film['seen'] && $film['average_rating'] > 0): ?>
                                <span class="rating-badge">★ <?= number_format($film['average_rating'], 1) ?></span>
                            <?php endif; ?>
                            <span class="overlay-info"><?= icon('eye') ?> Voir la fiche</span>
                        </a>
                    </div>
                    <div class="film-info">
                        <h3><a href="<?= $link ?>"><?= htmlspecialchars($film["title"]) ?></a></h3>
                        <span class="meta">Ajouté par <?= htmlspecialchars($film["username"]) ?></span>
                        <div class="card-actions">
                            <a href="toggle_seen.php?id=<?= $film['id'] ?>&token=<?= $_SESSION['csrf_token'] ?>"
                               class="btn-icon <?= $film['seen'] ? 'btn-uncheck' : 'btn-check' ?>"
                               title="<?= $film['seen'] ? 'Remettre dans le bocal' : 'Marquer comme vu' ?>"
                               aria-label="<?= $film['seen'] ? 'Remettre dans le bocal' : 'Marquer comme vu' ?>">
                                <?= icon($film['seen'] ? 'undo' : 'check') ?>
                            </a>
                            <?php if ($film['seen']): ?>
                                <a href="film_details.php?id=<?= $film['id'] ?>" class="btn-icon" title="Notes et citation" aria-label="Notes et citation"><?= icon('star') ?></a>
                            <?php endif; ?>
                            <a href="delete_film.php?id=<?= $film['id'] ?>&token=<?= $_SESSION['csrf_token'] ?>" class="btn-icon btn-delete" onclick="return confirm('Supprimer ce film du bocal ?');" title="Supprimer" aria-label="Supprimer"><?= icon('trash') ?></a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div id="roulette" class="roulette hidden" role="dialog" aria-modal="true" aria-label="Tirage au sort"></div>

    <div id="inviteModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="inviteTitle">
        <div class="modal-head">
            <h2 id="inviteTitle">Inviter un ami</h2>
            <button type="button" class="btn-close" onclick="document.getElementById('inviteModal').classList.add('hidden')" aria-label="Fermer"><?= icon('x') ?></button>
        </div>

        <?php if ($current_invite_code): ?>
            <div class="share-box">
                <span class="label">Par lien</span>
                <div class="share-row">
                    <input type="text" value="<?= htmlspecialchars(invite_link($current_invite_code)) ?>" readonly onclick="this.select()" aria-label="Lien d'invitation">
                    <button type="button" class="btn primary" onclick="shareInvite(this, <?= htmlspecialchars(json_encode(invite_link($current_invite_code)), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($current_list_name), ENT_QUOTES) ?>)">
                        <?= icon('link') ?> <span class="share-label">Copier</span>
                    </button>
                </div>
                <p class="field-hint">Envoie-le par message : la personne verra le bocal et pourra le rejoindre, même sans compte.</p>
            </div>
        <?php endif; ?>

        <span class="label">Parmi tes amis</span>
        <?php if (empty($invitableFriends)): ?>
            <p class="muted small">Tous tes amis sont déjà dans ce bocal, ou tu n'as pas encore d'amis sur Bocal.</p>
        <?php else: ?>
            <div class="friend-pick">
                <?php foreach ($invitableFriends as $ami): ?>
                    <div class="list-item">
                        <span class="who"><?= htmlspecialchars($ami['username']) ?></span>
                        <a href="invite_friend.php?friend_id=<?= $ami['id'] ?>&group_id=<?= $group_id ?>&<?= csrf_query() ?>" class="btn btn-small primary">Inviter</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div id="filterModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="filterTitle">
        <div class="modal-head">
            <h2 id="filterTitle">Les règles de ce soir</h2>
            <button type="button" class="btn-close" onclick="document.getElementById('filterModal').classList.add('hidden')" aria-label="Fermer"><?= icon('x') ?></button>
        </div>

        <div class="modal-body">
            <div class="field">
                <label for="filterGenre">Genre <span class="muted">(facultatif)</span></label>
                <input type="text" id="filterGenre" placeholder="Action, Comédie, Horreur…">
            </div>
            <div class="field">
                <label for="filterRuntime">Durée maximum <span class="muted">(facultatif)</span></label>
                <select id="filterRuntime">
                    <option value="">Peu importe</option>
                    <option value="90">Moins de 1 h 30</option>
                    <option value="120">Moins de 2 h</option>
                    <option value="150">Moins de 2 h 30</option>
                </select>
            </div>
            <div class="field">
                <label for="filterProvider">Plateforme <span class="muted">(facultatif)</span></label>
                <input type="text" id="filterProvider" placeholder="Netflix, Prime Video, Canal+…">
            </div>
            <button type="button" id="drawBtn" class="btn primary big block"><?= icon('dice') ?> Lancer la roulette</button>
        </div>
    </div>
</div>

<?php require "footer.php"; ?>
