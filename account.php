<?php
require "db.php";
require "auth.php";

// Changement de thème
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['theme'])) {
    csrf_require();
    $new_theme = in_array($_POST['theme'], ['dark', 'light', 'popcorn'], true) ? $_POST['theme'] : 'dark';
    setcookie('site_theme', $new_theme, time() + (86400 * 365), "/"); 
    header("Location: account.php"); 
    exit;
}

// 1. DÉTERMINER QUI ON REGARDE
$is_my_profile = !isset($_GET['id']) || $_GET['id'] == $_SESSION['user_id'];
$profile_user_id = $is_my_profile ? $_SESSION['user_id'] : intval($_GET['id']);

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$profile_user_id]);
$user = $stmt->fetch();

if (!$user) { show_error(404, "Profil introuvable", "Cet utilisateur n'existe pas ou a supprimé son compte."); }

// 2. RÉCUPÉRER LE BON CHEMIN D'AVATAR
$avatar_db = $user['avatar'] ?: 'default_avatar.png';
if (strpos($avatar_db, '../assets/') === 0) {
    $avatar_url = str_replace('../', '', $avatar_db);
} else {
    $avatar_url = "uploads/" . $avatar_db;
}

// ==========================================
// NOUVEAU : VÉRIFIER LE STATUT D'AMITIÉ
// ==========================================
$friend_status = null;
$requester_id = null;
if (!$is_my_profile) {
    $stmtFriend = $pdo->prepare("SELECT status, user_id FROM friends WHERE (user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)");
    $stmtFriend->execute([$_SESSION['user_id'], $profile_user_id, $profile_user_id, $_SESSION['user_id']]);
    $friendData = $stmtFriend->fetch();
    if ($friendData) {
        $friend_status = $friendData['status'];
        $requester_id = $friendData['user_id'];
    }
}

// 3. RÉCUPÉRER LES FILMS NOTÉS
$sort = ($_GET['sort'] ?? 'rate_desc') === 'recent' ? 'recent' : 'rate_desc';
$orderBy = $sort === 'recent' ? "r.created_at DESC, r.id DESC" : "r.rating DESC, r.created_at DESC";
$sql = "SELECT f.id as film_id, f.tmdb_id, f.title, f.poster_url, f.genres, f.runtime, r.rating
        FROM ratings r JOIN films f ON r.film_id = f.id
        WHERE r.user_id = ? ORDER BY $orderBy";
$stmt = $pdo->prepare($sql);
$stmt->execute([$profile_user_id]);
$ratedFilms = $stmt->fetchAll();

// Lien de chaque film : fiche TMDB si on la connaît, sinon fiche interne du bocal (si on y a accès)
foreach ($ratedFilms as &$f) {
    if (!empty($f['tmdb_id'])) {
        $f['link'] = 'preview.php?id=' . intval($f['tmdb_id']);
    } elseif (user_can_access_film($pdo, $f['film_id'], $_SESSION['user_id'])) {
        $f['link'] = 'film_details.php?id=' . intval($f['film_id']);
    } else {
        $f['link'] = null;
    }
}
unset($f);

// 4. STATISTIQUES DU PROFIL
$stats = [
    'count'   => count($ratedFilms),
    'average' => null,
    'minutes' => 0,
    'genre'   => null,
    'best'    => null,
];
if ($ratedFilms) {
    $stats['average'] = array_sum(array_column($ratedFilms, 'rating')) / count($ratedFilms);
    $stats['minutes'] = array_sum(array_map('intval', array_column($ratedFilms, 'runtime')));

    // Genre préféré : le plus fréquent parmi les films notés 3,5 ou plus
    // (3 genres max par film, sinon un film à 5 genres pèse plus lourd que les autres)
    $genreCount = [];
    foreach ($ratedFilms as $f) {
        if ($f['rating'] < 3.5 || empty($f['genres'])) continue;
        // Seulement les 3 genres principaux de chaque film
        foreach (array_slice(array_map('trim', explode(',', $f['genres'])), 0, 3) as $g) {
            if ($g !== '') $genreCount[$g] = ($genreCount[$g] ?? 0) + 1;
        }
    }
    if ($genreCount) {
        arsort($genreCount);
        $stats['genre'] = array_key_first($genreCount);
    }

    // Coup de cœur : la meilleure note (la plus récente en cas d'égalité)
    $best = $ratedFilms[0];
    foreach ($ratedFilms as $f) {
        if ($f['rating'] > $best['rating']) $best = $f;
    }
    $stats['best'] = $best;
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM group_users WHERE user_id = ?");
$stmt->execute([$profile_user_id]);
$stats['bocaux'] = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM friends WHERE (user_id = ? OR friend_id = ?) AND status = 'accepted'");
$stmt->execute([$profile_user_id, $profile_user_id]);
$stats['friends'] = $stmt->fetchColumn();

// Durée lisible : « 31 h » ou « 2 j 7 h »
function format_watch_time($minutes) {
    $hours = intdiv($minutes, 60);
    if ($hours < 1) return $minutes . ' min';
    if ($hours < 48) return $hours . ' h';
    return intdiv($hours, 24) . ' j ' . ($hours % 24) . ' h';
}

// Nombre de films affichés avant le bouton « Voir tout »
$visibleCount = 6;

require "header.php";
$current_theme = $theme;
?>

<div class="container page">
    <section class="panel">
        <div class="profile-head">
            <div class="profile-id">
                <button type="button" class="avatar-wrapper" onclick="openAvatarModal('<?= htmlspecialchars($avatar_url, ENT_QUOTES) ?>', <?= $is_my_profile ? 'true' : 'false' ?>)" aria-label="Agrandir la photo de profil">
                    <img src="<?= htmlspecialchars($avatar_url) ?>" alt="">
                </button>
                <div>
                    <h1><?= htmlspecialchars($user['username']) ?></h1>
                    <?php if ($is_my_profile): ?>
                        <p class="muted"><?= htmlspecialchars($user['email']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$is_my_profile): ?>
                <?php if (!$friend_status): ?>
                    <a href="friend_action.php?action=add&id=<?= $profile_user_id ?>&<?= csrf_query() ?>" class="btn primary"><?= icon('user-plus') ?> Ajouter en ami</a>
                <?php elseif ($friend_status === 'accepted'): ?>
                    <span class="status ok"><?= icon('check') ?> Ami</span>
                <?php elseif ($friend_status === 'pending' && $requester_id == $_SESSION['user_id']): ?>
                    <span class="status"><?= icon('clock') ?> Demande envoyée</span>
                <?php elseif ($friend_status === 'pending' && $requester_id != $_SESSION['user_id']): ?>
                    <a href="friend_action.php?action=accept&id=<?= $profile_user_id ?>&<?= csrf_query() ?>" class="btn success"><?= icon('check') ?> Accepter la demande</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($is_my_profile): ?>
            <div class="settings-row">
                <form method="post" class="theme-switch" aria-label="Thème">
                    <?= csrf_field() ?>
                    <button type="submit" name="theme" value="dark" class="<?= $current_theme === 'dark' ? 'active' : '' ?>"><?= icon('moon') ?> Sombre</button>
                    <button type="submit" name="theme" value="light" class="<?= $current_theme === 'light' ? 'active' : '' ?>"><?= icon('sun') ?> Clair</button>
                    <button type="submit" name="theme" value="popcorn" class="<?= $current_theme === 'popcorn' ? 'active' : '' ?>">🍿 Pop-corn</button>
                </form>
                <div class="actions">
                    <a href="friends.php" class="btn btn-small"><?= icon('users') ?> Mes amis</a>
                    <a href="update_avatar.php" class="btn btn-small"><?= icon('image') ?> Photo</a>
                    <a href="change_password.php" class="btn btn-small"><?= icon('lock') ?> Mot de passe</a>
                    <form action="logout.php" method="post">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-small danger"><?= icon('leave') ?> Déconnexion</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <div class="profile-stats">
        <div class="pstat">
            <span class="pstat-value"><?= $stats['count'] ?></span>
            <span class="pstat-label">film<?= $stats['count'] > 1 ? 's' : '' ?> noté<?= $stats['count'] > 1 ? 's' : '' ?></span>
        </div>
        <div class="pstat">
            <span class="pstat-value"><?= $stats['average'] !== null ? number_format($stats['average'], 1, ',', '') : '–' ?><small>/5</small></span>
            <span class="pstat-label">note moyenne</span>
        </div>
        <div class="pstat">
            <span class="pstat-value"><?= $stats['minutes'] ? format_watch_time($stats['minutes']) : '–' ?></span>
            <span class="pstat-label">devant l'écran</span>
        </div>
        <div class="pstat">
            <span class="pstat-value pstat-text"><?= $stats['genre'] ? htmlspecialchars($stats['genre']) : '–' ?></span>
            <span class="pstat-label">genre préféré</span>
        </div>
        <div class="pstat">
            <span class="pstat-value"><?= $stats['bocaux'] ?></span>
            <span class="pstat-label">bocau<?= $stats['bocaux'] > 1 ? 'x' : '' ?></span>
        </div>
        <div class="pstat">
            <span class="pstat-value"><?= $stats['friends'] ?></span>
            <span class="pstat-label">ami<?= $stats['friends'] > 1 ? 's' : '' ?></span>
        </div>
    </div>

    <?php if ($stats['best']): ?>
        <div class="favorite">
            <?php if (!empty($stats['best']['poster_url'])): ?>
                <img src="<?= htmlspecialchars($stats['best']['poster_url']) ?>" alt="">
            <?php endif; ?>
            <div>
                <p class="eyebrow">Coup de cœur</p>
                <p class="favorite-title">
                    <?php if (!empty($stats['best']['link'])): ?>
                        <a href="<?= $stats['best']['link'] ?>"><?= htmlspecialchars($stats['best']['title']) ?></a>
                    <?php else: ?>
                        <?= htmlspecialchars($stats['best']['title']) ?>
                    <?php endif; ?>
                </p>
                <p class="muted">★ <?= floatval($stats['best']['rating']) ?> / 5</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="section-title">
        <h2>Films notés</h2>
        <?php if (count($ratedFilms) > 1): ?>
            <nav class="filters" aria-label="Trier les films notés">
                <a href="?<?= $is_my_profile ? '' : 'id=' . $profile_user_id . '&' ?>sort=rate_desc" class="<?= $sort === 'rate_desc' ? 'active' : '' ?>">Mieux notés</a>
                <a href="?<?= $is_my_profile ? '' : 'id=' . $profile_user_id . '&' ?>sort=recent" class="<?= $sort === 'recent' ? 'active' : '' ?>">Récents</a>
            </nav>
        <?php endif; ?>
    </div>

    <?php if (empty($ratedFilms)): ?>
        <div class="empty">
            <p><?= $is_my_profile ? "Tu n'as encore noté aucun film. Marque un film comme vu dans un bocal pour le noter." : "Aucun film noté pour l'instant." ?></p>
        </div>
    <?php else: ?>
        <div class="film-grid" id="ratedGrid">
            <?php foreach ($ratedFilms as $index => $film): ?>
                <article class="film-card<?= $index >= $visibleCount ? ' is-extra hidden' : '' ?>">
                    <div class="card-poster-wrapper">
                        <?php if ($film['link']): ?>
                            <a href="<?= $film['link'] ?>" class="details-link">
                                <img src="<?= htmlspecialchars($film['poster_url']) ?>" alt="<?= htmlspecialchars($film['title']) ?>" loading="lazy">
                                <span class="rating-badge">★ <?= floatval($film['rating']) ?></span>
                            </a>
                        <?php else: ?>
                            <img src="<?= htmlspecialchars($film['poster_url']) ?>" alt="<?= htmlspecialchars($film['title']) ?>" loading="lazy">
                            <span class="rating-badge">★ <?= floatval($film['rating']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="film-info">
                        <h3>
                            <?php if ($film['link']): ?>
                                <a href="<?= $film['link'] ?>"><?= htmlspecialchars($film['title']) ?></a>
                            <?php else: ?>
                                <?= htmlspecialchars($film['title']) ?>
                            <?php endif; ?>
                        </h3>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (count($ratedFilms) > $visibleCount): ?>
            <div class="center" style="margin-top: 28px">
                <button type="button" class="btn" id="toggleRated" aria-expanded="false" aria-controls="ratedGrid"
                        data-more="Voir les <?= count($ratedFilms) ?> films" data-less="Réduire">
                    Voir les <?= count($ratedFilms) ?> films
                </button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div id="avatarModal" class="avatar-modal hidden" onclick="closeAvatarModal()">
    <button type="button" class="btn-close modal-close" aria-label="Fermer"><?= icon('x', 'lg') ?></button>
    <img id="modalImg" class="modal-avatar-img" src="" alt="Photo de profil" onclick="event.stopPropagation()">
    <div id="modalActions">
        <a href="update_avatar.php" class="btn primary" onclick="event.stopPropagation()"><?= icon('image') ?> Changer ma photo</a>
    </div>
</div>

<script>
function openAvatarModal(url, isMyProfile) {
    document.getElementById('modalImg').src = url;
    document.getElementById('modalActions').classList.toggle('hidden', !isMyProfile);
    document.getElementById('avatarModal').classList.remove('hidden');
}

function closeAvatarModal() {
    document.getElementById('avatarModal').classList.add('hidden');
}

// Afficher / masquer les films notés au-delà de la première rangée
const toggleRated = document.getElementById('toggleRated');
if (toggleRated) {
    toggleRated.addEventListener('click', () => {
        const open = toggleRated.getAttribute('aria-expanded') !== 'true';
        document.querySelectorAll('#ratedGrid .is-extra').forEach(el => el.classList.toggle('hidden', !open));
        toggleRated.setAttribute('aria-expanded', open);
        toggleRated.textContent = open ? toggleRated.dataset.less : toggleRated.dataset.more;
    });
}
</script>

<?php require "footer.php"; ?>
