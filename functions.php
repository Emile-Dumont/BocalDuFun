<?php
// functions.php - Outils communs : protection CSRF, redirections sûres,
// pages d'erreur et codes d'invitation. Chargé par db.php sur toutes les pages.

// ---------------------------------------------------------------
// 1. Jeton CSRF
// Chaque action qui modifie quelque chose (ajouter un ami, noter un film,
// quitter un bocal...) doit porter ce jeton. Un site extérieur ne peut pas
// le connaître, donc il ne peut pas déclencher ces actions à ta place.
// ---------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Champ caché à mettre dans chaque <form method="post">
function csrf_field() {
    return '<input type="hidden" name="token" value="' . csrf_token() . '">';
}

// Morceau à ajouter aux adresses des liens d action (ex : ...&token=xxxx)
function csrf_query() {
    return 'token=' . csrf_token();
}

function csrf_valid() {
    $sent = $_POST['token'] ?? $_GET['token'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

// Arrête la page avec une erreur 403 si le jeton est absent ou faux
function csrf_require() {
    if (!csrf_valid()) {
        show_error(403, "Action refusée", "Cette action a expiré ou ne vient pas de Bocal. Retourne sur la page et réessaie.");
    }
}

// ---------------------------------------------------------------
// 2. Redirection vers la page précédente, sans jamais quitter le site
// ---------------------------------------------------------------
function redirect_back($fallback) {
    $target = $fallback;
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer !== '') {
        $parts = parse_url($referer);
        $sameHost = isset($parts['host']) && strcasecmp($parts['host'], $_SERVER['HTTP_HOST'] ?? '') === 0;
        if ($sameHost && !empty($parts['path'])) {
            $target = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
    }
    header("Location: " . $target);
    exit;
}

// ---------------------------------------------------------------
// 3. Page d'erreur au style du site (404, 403, 500...)
// ---------------------------------------------------------------
function show_error($code, $title, $message) {
    global $pdo, $theme;
    http_response_code($code);
    $error_code = $code;
    $error_title = $title;
    $error_message = $message;
    require __DIR__ . '/error_page.php';
    exit;
}

// ---------------------------------------------------------------
// 4. Code d'invitation de bocal : 6 caractères sans 0/O ni 1/I
// ---------------------------------------------------------------
function generate_invite_code($pdo) {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $check = $pdo->prepare("SELECT 1 FROM groups_table WHERE invite_code = ?");
        $check->execute([$code]);
    } while ($check->fetch());
    return $code;
}

// Vérifie qu'un film appartient à un bocal dont l'utilisateur est membre
function user_can_access_film($pdo, $film_id, $user_id) {
    $stmt = $pdo->prepare("
        SELECT 1 FROM films f
        JOIN group_users gu ON gu.group_id = f.group_id
        WHERE f.id = ? AND gu.user_id = ?
    ");
    $stmt->execute([$film_id, $user_id]);
    return (bool) $stmt->fetch();
}

// ---------------------------------------------------------------
// 5. Liens d'invitation (join.php?code=XXXXXX)
// ---------------------------------------------------------------
function app_url() {
    global $config;
    if (!empty($config['app_url'])) {
        return rtrim($config['app_url'], '/');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function invite_link($code) {
    return app_url() . '/join.php?code=' . rawurlencode($code);
}

// Après connexion ou inscription : si on venait d'un lien d'invitation, on y retourne
function pending_invite_redirect() {
    if (!empty($_SESSION['pending_invite'])) {
        $code = $_SESSION['pending_invite'];
        unset($_SESSION['pending_invite']);
        return 'join.php?code=' . rawurlencode($code);
    }
    return null;
}
