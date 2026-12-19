<?php
// fill_tmdb.php - Complète les films auxquels il manque des infos TMDB :
// identifiant (pour la fiche), genres (3 max), durée et plateformes.
//
// Ce script ne se lance QUE depuis le terminal (SSH), jamais depuis le navigateur :
//   cd www
//   php fill_tmdb.php                        -> montre ce qui serait complété, sans rien changer
//   php fill_tmdb.php --appliquer            -> enregistre les compléments
//   php fill_tmdb.php --verifier             -> repère les films reliés au mauvais film TMDB
//   php fill_tmdb.php --verifier --appliquer -> corrige ceux dont le bon film est trouvé sans doute possible

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require __DIR__ . '/config.php';
$apiKey = $config['tmdb_key'] ?? '';
$apply = in_array('--appliquer', $argv, true);
$verify = in_array('--verifier', $argv, true);

$pdo = new PDO(
    "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
    $config['db_user'],
    $config['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function tmdb($path, $params, $apiKey) {
    $params['api_key'] = $apiKey;
    $base = getenv('TMDB_BASE') ?: 'https://api.themoviedb.org/3/';
    $ch = curl_init($base . $path . '?' . http_build_query($params));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $body = curl_exec($ch);
    curl_close($ch);
    usleep(250000); // on ménage l'API de TMDB
    return $body ? json_decode($body, true) : null;
}

// Titre simplifié pour comparer : minuscules, sans accents ni ponctuation (« WALL·E » = « Wall-E »)
function simplify($title) {
    $t = mb_strtolower($title, 'UTF-8');
    $t = strtr($t, ['à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ã'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'î'=>'i','ï'=>'i','í'=>'i','ô'=>'o','ö'=>'o','ó'=>'o','õ'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u',
        'ÿ'=>'y','ñ'=>'n','œ'=>'oe','æ'=>'ae']);
    return preg_replace('/[^a-z0-9]/', '', $t);
}

function titles_match($a, $b) {
    $a = simplify($a); $b = simplify($b);
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    if (strlen($a) >= 4 && strlen($b) >= 4 && (strpos($a, $b) !== false || strpos($b, $a) !== false)) return true;
    similar_text($a, $b, $percent);
    return $percent >= 85;
}

function movie_info($tmdbId, $apiKey) {
    $details = tmdb("movie/$tmdbId", ['language' => 'fr-FR'], $apiKey);
    if (empty($details['id'])) return null;
    $prov = tmdb("movie/$tmdbId/watch/providers", [], $apiKey);
    return [
        'title'     => $details['title'] ?? '',
        'original'  => $details['original_title'] ?? '',
        'year'      => substr($details['release_date'] ?? '', 0, 4),
        'votes'     => (int) ($details['vote_count'] ?? 0),
        'genres'    => implode(', ', array_slice(array_column($details['genres'] ?? [], 'name'), 0, 3)) ?: null,
        'runtime'   => (int) ($details['runtime'] ?? 0) ?: null,
        'providers' => isset($prov['results']['FR']['flatrate']) ? implode(', ', array_column($prov['results']['FR']['flatrate'], 'provider_name')) : null,
    ];
}

// ---------------------------------------------------------------
// MODE VÉRIFICATION : chaque film est-il relié au bon film TMDB ?
// ---------------------------------------------------------------
if ($verify) {
    $films = $pdo->query("SELECT id, title, tmdb_id FROM films WHERE tmdb_id IS NOT NULL AND tmdb_id <> 0 ORDER BY title")->fetchAll();
    echo "Vérification de " . count($films) . " film(s)" . ($apply ? "" : " (simulation : ajoute --appliquer pour corriger)") . "\n\n";

    $update = $pdo->prepare("UPDATE films SET tmdb_id = ?, genres = ?, runtime = ?, providers = ? WHERE id = ?");
    $cache = [];
    $suspects = 0; $fixed = 0;

    $searchCache = [];
    foreach ($films as $film) {
        $id = (int) $film['tmdb_id'];
        $info = $cache[$id] ??= movie_info($id, $apiKey);
        $titleOk = $info && (titles_match($film['title'], $info['title']) || titles_match($film['title'], $info['original']));

        // Le film le plus connu (le plus de votes) parmi ceux qui portent ce titre
        $key = simplify($film['title']);
        if (!array_key_exists($key, $searchCache)) {
            $search = tmdb('search/movie', ['query' => $film['title'], 'language' => 'fr-FR'], $apiKey);
            $best = null;
            foreach (array_slice($search['results'] ?? [], 0, 10) as $r) {
                if (!titles_match($film['title'], $r['title'] ?? '') && !titles_match($film['title'], $r['original_title'] ?? '')) continue;
                if (!$best || ($r['vote_count'] ?? 0) > ($best['vote_count'] ?? 0)) $best = $r;
            }
            $searchCache[$key] = $best;
        }
        $best = $searchCache[$key];

        if ($titleOk) {
            // Bon titre, mais un homonyme beaucoup plus connu existe ? (ex : un clip « Wall-E » au lieu du film Pixar)
            $isHomonym = $best && (int) $best['id'] !== $id
                && ($best['vote_count'] ?? 0) >= 50
                && ($best['vote_count'] ?? 0) >= 10 * max(1, $info['votes']);
            if (!$isHomonym) continue; // tout va bien
            $reason = "homonyme moins connu";
        } else {
            $reason = "titre différent";
        }

        $suspects++;
        $current = $info ? "« {$info['title']} » ({$info['year']}, {$info['votes']} votes)" : "un film introuvable";
        echo "  ! {$film['title']} est relié à TMDB $id = $current [$reason]\n";

        if (!$best || (int) $best['id'] === $id) {
            echo "      -> aucun autre film correspondant trouvé, à corriger à la main\n";
            continue;
        }

        $newId = (int) $best['id'];
        $year = substr($best['release_date'] ?? '', 0, 4);
        echo "      -> proposition : TMDB $newId = « {$best['title']} » ($year, " . ($best['vote_count'] ?? 0) . " votes)\n";

        if ($apply) {
            $new = $cache[$newId] ??= movie_info($newId, $apiKey);
            if ($new) {
                $update->execute([$newId, $new['genres'], $new['runtime'], $new['providers'], $film['id']]);
                $fixed++;
            }
        }
    }

    if (!$suspects) {
        echo "Tous les films sont reliés au bon film TMDB.\n";
    } else {
        echo "\n$suspects film(s) suspect(s)" . ($apply ? ", $fixed corrigé(s)." : ". Vérifie les propositions, puis relance avec --verifier --appliquer.") . "\n";
        if (!$apply) echo "Une proposition fausse ? Corrige ce film à la main dans phpMyAdmin au lieu d'appliquer.\n";
    }
    exit;
}

$films = $pdo->query("
    SELECT id, title, tmdb_id, genres, runtime, providers
    FROM films
    WHERE tmdb_id IS NULL OR tmdb_id = 0
       OR genres IS NULL OR genres = ''
       OR runtime IS NULL OR runtime = 0
    ORDER BY id
")->fetchAll();

if (!$films) {
    echo "Tous les films sont complets, rien à faire.\n";
    exit;
}

echo count($films) . " film(s) à compléter" . ($apply ? "" : " (simulation : ajoute --appliquer pour enregistrer)") . "\n\n";

$update = $pdo->prepare("UPDATE films SET tmdb_id = ?, genres = ?, runtime = ?, providers = ? WHERE id = ?");
$done = 0;

foreach ($films as $film) {
    $tmdbId = (int) $film['tmdb_id'];

    // 1. Pas d'identifiant : on cherche le film par son titre
    if (!$tmdbId) {
        $search = tmdb('search/movie', ['query' => $film['title'], 'language' => 'fr-FR'], $apiKey);
        if (empty($search['results'][0]['id'])) {
            echo "  ✗ {$film['title']} : introuvable sur TMDB, à corriger à la main\n";
            continue;
        }
        $tmdbId = (int) $search['results'][0]['id'];
        $found = $search['results'][0]['title'] ?? '?';
        $year = substr($search['results'][0]['release_date'] ?? '', 0, 4);
        echo "  ? {$film['title']} -> trouvé : « $found » ($year). Vérifie que c'est le bon film.\n";
    }

    // 2. Détails : durée et 3 genres principaux
    $details = tmdb("movie/$tmdbId", ['language' => 'fr-FR'], $apiKey);
    if (empty($details['id'])) {
        echo "  ✗ {$film['title']} : détails indisponibles\n";
        continue;
    }
    $genres = implode(', ', array_slice(array_column($details['genres'] ?? [], 'name'), 0, 3)) ?: null;
    $runtime = (int) ($details['runtime'] ?? 0) ?: null;

    // 3. Plateformes de streaming en France
    $prov = tmdb("movie/$tmdbId/watch/providers", [], $apiKey);
    $providers = isset($prov['results']['FR']['flatrate'])
        ? implode(', ', array_column($prov['results']['FR']['flatrate'], 'provider_name'))
        : ($film['providers'] ?: null);

    echo "  ✓ {$film['title']} : TMDB $tmdbId · " . ($genres ?? 'sans genre') . " · " . ($runtime ? "$runtime min" : 'durée inconnue') . "\n";

    if ($apply) {
        $update->execute([$tmdbId, $genres ?? $film['genres'], $runtime ?? $film['runtime'], $providers, $film['id']]);
    }
    $done++;
}

echo "\n$done film(s) " . ($apply ? "mis à jour." : "seraient mis à jour. Relance avec --appliquer pour enregistrer.") . "\n";
