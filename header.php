<?php 
require_once "db.php"; 

$theme = $_COOKIE['site_theme'] ?? 'dark';
if (!in_array($theme, ['dark', 'light', 'popcorn'], true)) $theme = 'dark';
$notif_count = 0;
$my_avatar_url = "uploads/default_avatar.png"; // Image par défaut

if (isset($_SESSION['user_id']) && $pdo) {
    // 1. Compte les notifications
    $stmt1 = $pdo->prepare("SELECT COUNT(*) FROM friends WHERE friend_id = ? AND status = 'pending'");
    $stmt1->execute([$_SESSION['user_id']]);
    $notif_count += $stmt1->fetchColumn();

    $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM group_invitations WHERE invitee_id = ?");
    $stmt2->execute([$_SESSION['user_id']]);
    $notif_count += $stmt2->fetchColumn();
    
    // 2. Récupère l'avatar et calcule le bon chemin
    $stmtAvatar = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $stmtAvatar->execute([$_SESSION['user_id']]);
    $avatar_db = $stmtAvatar->fetchColumn();

    if ($avatar_db) {
        // Si ça commence par ../assets, on enlève le ../ pour le HTML
        if (strpos($avatar_db, '../assets/') === 0) {
            $my_avatar_url = str_replace('../', '', $avatar_db);
        } else {
            $my_avatar_url = "uploads/" . $avatar_db;
        }
    }
}

// Icône du jeu de symboles défini plus bas, ex : icon('dice')
function icon($name, $class = '') {
    return '<svg class="icon ' . $class . '" aria-hidden="true"><use href="#i-' . $name . '"/></svg>';
}

$current_page = basename($_SERVER['PHP_SELF']);
function nav_active($pages) {
    global $current_page;
    return in_array($current_page, (array) $pages) ? ' active' : '';
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bocal.app</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🍿</text></svg>">
    <link rel="preload" href="assets/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/bodoni-moda-italic.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="style.css?v=nocturne-1">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="<?= ['dark' => '#0f0e0d', 'light' => '#f5f0e6', 'popcorn' => '#ffd23f'][$theme] ?>">
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js" defer></script>
    <script>
        // Petits utilitaires pour le HTML construit en JavaScript
        function esc(s) {
            return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }
        const CSRF_TOKEN = "<?= csrf_token() ?>";
        // Partage d'un lien d'invitation : menu de partage du téléphone, sinon copie
        async function shareInvite(btn, url, name) {
            const label = btn.querySelector('.share-label');
            const done = (text) => {
                if (!label) return;
                const old = label.textContent;
                label.textContent = text;
                setTimeout(() => { label.textContent = old; }, 2000);
            };
            if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
                try { await navigator.share({ title: 'Bocal', text: 'Rejoins mon bocal « ' + name + ' » sur Bocal 🍿', url }); return; } catch (e) { if (e.name === 'AbortError') return; }
            }
            try {
                await navigator.clipboard.writeText(url);
                done('Lien copié !');
            } catch (e) {
                window.prompt('Copie ce lien d\'invitation :', url);
            }
        }
        function icon(name) {
            return '<svg class="icon" aria-hidden="true"><use href="#i-' + name + '"/></svg>';
        }
    </script>
</head>

<body data-theme="<?= $theme ?>">
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
<symbol id="i-dice" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.1" fill="currentColor"/><circle cx="12" cy="12" r="1.1" fill="currentColor"/><circle cx="15.5" cy="15.5" r="1.1" fill="currentColor"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
<symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21v-1a7 7 0 0 1 14 0v1"/><path d="M16 4.2a4 4 0 0 1 0 7.6M22 21v-1a7 7 0 0 0-4-6.3"/></symbol>
<symbol id="i-user-plus" viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21v-1a7 7 0 0 1 14 0v1"/><path d="M19 8v6M16 11h6"/></symbol>
<symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></symbol>
<symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7"/></symbol>
<symbol id="i-undo" viewBox="0 0 24 24"><path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/></symbol>
<symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
<symbol id="i-trash" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></symbol>
<symbol id="i-leave" viewBox="0 0 24 24"><path d="M9 21H5V3h4"/><path d="M16 17l5-5-5-5M21 12H9"/></symbol>
<symbol id="i-bell" viewBox="0 0 24 24"><path d="M6 9a6 6 0 0 1 12 0c0 6 3 8 3 8H3s3-2 3-8"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></symbol>
<symbol id="i-compass" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/></symbol>
<symbol id="i-star" viewBox="0 0 24 24"><path d="M12 3.5l2.6 5.3 5.9.8-4.3 4.1 1 5.8L12 16.8l-5.2 2.7 1-5.8-4.3-4.1 5.9-.8z"/></symbol>
<symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
<symbol id="i-film" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 3v18M17 3v18M3 8h4M3 16h4M17 8h4M17 16h4M3 12h18"/></symbol>
<symbol id="i-tv" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 3l4 4 4-4"/></symbol>
<symbol id="i-quote" viewBox="0 0 24 24"><path d="M6 7h4v4c0 3-1.5 5-4 6M14 7h4v4c0 3-1.5 5-4 6"/></symbol>
<symbol id="i-edit" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></symbol>
<symbol id="i-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
<symbol id="i-arrow-left" viewBox="0 0 24 24"><path d="M19 12H5M11 18l-6-6 6-6"/></symbol>
<symbol id="i-arrow-right" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
<symbol id="i-lock" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></symbol>
<symbol id="i-image" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></symbol>
<symbol id="i-sparkle" viewBox="0 0 24 24"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 16v4M17 18h4"/></symbol>
<symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 12a8 8 0 1 1-2.4-5.7L20 8.5"/><path d="M20 3.5v5h-5"/></symbol>
<symbol id="i-play" viewBox="0 0 24 24"><path d="M7 4.5v15l12-7.5z"/></symbol>
<symbol id="i-folder" viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></symbol>
<symbol id="i-tag" viewBox="0 0 24 24"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="7.5" r="1.2" fill="currentColor"/></symbol>
<symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></symbol>
<symbol id="i-moon" viewBox="0 0 24 24"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></symbol>
<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.5"/></symbol>
<symbol id="i-link" viewBox="0 0 24 24"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/></symbol>
<symbol id="i-share" viewBox="0 0 24 24"><path d="M12 3v12M7 8l5-5 5 5"/><path d="M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></symbol>
<symbol id="i-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></symbol>
</svg>

<header class="topbar">
    <div class="container topbar-content">
        <div class="logo">
            <a href="index.php">Bocal <small>ciné-club entre amis</small></a>
        </div>

        <nav class="nav-links" aria-label="Navigation principale">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="lists.php" class="<?= nav_active(['lists.php', 'dashboard.php', 'add_film.php', 'film_details.php']) ?>"><?= icon('folder') ?><span class="nav-label">Mes bocaux</span></a>
                <a href="discovery.php" class="<?= nav_active('discovery.php') ?>"><?= icon('compass') ?><span class="nav-label">Découvrir</span></a>
                <a href="notifications.php" class="nav-icon-only<?= nav_active('notifications.php') ?>" aria-label="Notifications<?= $notif_count > 0 ? ' (' . $notif_count . ')' : '' ?>">
                    <?= icon('bell') ?>
                    <?php if ($notif_count > 0): ?><span class="badge"><?= $notif_count ?></span><?php endif; ?>
                </a>
                <a href="account.php" class="nav-avatar" aria-label="Mon profil">
                    <img src="<?= htmlspecialchars($my_avatar_url) ?>" alt="">
                </a>
            <?php else: ?>
                <a href="login.php" class="<?= nav_active('login.php') ?>">Connexion</a>
                <a href="register.php" class="btn primary btn-small">Inscription</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="main-content">
