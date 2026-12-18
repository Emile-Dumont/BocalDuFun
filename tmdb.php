<?php
// tmdb.php - Proxy serveur vers l'API TMDB.
// La clé API reste sur le serveur : le navigateur appelle tmdb.php?path=...
// au lieu d'appeler api.themoviedb.org avec la clé en clair.

$config = require __DIR__ . '/config.php';
$apiKey = $config['tmdb_key'] ?? '';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET' || $apiKey === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Requête invalide']);
    exit;
}

// On lit la query string brute : PHP transforme "vote_count.gte" en
// "vote_count_gte" dans $_GET, ce que TMDB ne comprendrait pas.
$params = [];
foreach (explode('&', $_SERVER['QUERY_STRING'] ?? '') as $pair) {
    if ($pair === '') continue;
    [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
    $params[urldecode($k)] = urldecode($v);
}

$path = $params['path'] ?? '';
unset($params['path'], $params['api_key']);

// Seuls les appels utilisés par l'application sont autorisés.
$allowed = '#^(search/movie|discover/movie|trending/movie/week|movie/\d+(/(credits|recommendations|watch/providers))?)$#';
if (!preg_match($allowed, $path)) {
    http_response_code(403);
    echo json_encode(['error' => 'Appel non autorisé']);
    exit;
}

// Seuls les paramètres utilisés par l'application sont transmis.
$allowedParams = ['language', 'query', 'page', 'sort_by', 'vote_count.gte', 'with_genres'];
$params = array_intersect_key($params, array_flip($allowedParams));
$params['api_key'] = $apiKey;

$url = 'https://api.themoviedb.org/3/' . $path . '?' . http_build_query($params);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
]);
$body   = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($body === false) {
    http_response_code(502);
    echo json_encode(['error' => 'TMDB indisponible']);
    exit;
}

http_response_code($status ?: 200);
echo $body;
