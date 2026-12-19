<?php
require "db.php";
require "auth.php";

$error = null;
$user_id = $_SESSION['user_id'];
$active_group_id = $_SESSION['active_group_id'] ?? null;

if (!$active_group_id) {
    header("Location: lists.php");
    exit;
}

// 1. D'OÙ VIENT L'UTILISATEUR ?
$is_from_discovery = isset($_GET['title']) || isset($_GET['poster']);

// 2. PRÉPARATION DES DONNÉES
$myGroups = [];
if ($is_from_discovery) {
    $stmtGroups = $pdo->prepare("
        SELECT g.id, g.name 
        FROM groups_table g
        JOIN group_users gu ON g.id = gu.group_id
        WHERE gu.user_id = ?
    ");
    $stmtGroups->execute([$user_id]);
    $myGroups = $stmtGroups->fetchAll();
} else {
    $stmtName = $pdo->prepare("SELECT name FROM groups_table WHERE id = ?");
    $stmtName->execute([$active_group_id]);
    $current_group_name = $stmtName->fetchColumn();
}

// 3. TRAITEMENT DU FORMULAIRE
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_require();
    $title = trim($_POST["title"]);
    $poster = trim($_POST["poster"]);
    $tmdb_id = !empty($_POST["tmdb_id"]) ? intval($_POST["tmdb_id"]) : null;
    $genres = null;
    if (!empty($_POST["genres"])) {
        // 3 genres maximum, les principaux en premier
        $genreList = array_slice(array_filter(array_map('trim', explode(',', $_POST["genres"]))), 0, 3);
        $genres = $genreList ? mb_substr(implode(', ', $genreList), 0, 255) : null;
    }
    $runtime = !empty($_POST["runtime"]) ? intval($_POST["runtime"]) : null;
    $providers = !empty($_POST["providers"]) ? trim($_POST["providers"]) : null;
    
    if ($is_from_discovery) {
        $target_groups = $_POST['target_groups'] ?? [];
    } else {
        $target_groups = [$active_group_id];
    }

    if (empty($target_groups)) {
        $error = "Veuillez choisir au moins un bocal !";
    } elseif ($title && $poster) {
        try {
            $already_exists = false;
            $existing_in = [];

            // --- NOUVELLE VÉRIFICATION DES DOUBLONS ---
            foreach ($target_groups as $gid) {
                $check = $pdo->prepare("SELECT g.name FROM films f JOIN groups_table g ON f.group_id = g.id WHERE f.title = ? AND f.group_id = ?");
                $check->execute([$title, $gid]);
                $found = $check->fetch();
                if ($found) {
                    $already_exists = true;
                    $existing_in[] = $found['name'];
                }
            }

            if ($already_exists) {
                if (!$is_from_discovery) {
                    $error = "Ce film est déjà présent dans ce bocal ! 🍿";
                } else {
                    $error = "Ce film existe déjà dans : " . implode(', ', $existing_in);
                }
            } else {
                // Si aucun doublon n'est trouvé, on insère
                $pdo->beginTransaction();
                foreach ($target_groups as $gid) {
                    $stmt = $pdo->prepare("
                    INSERT INTO films (group_id, title, description, poster_url, added_by, tmdb_id, genres, runtime, providers)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([intval($gid), $title, '', $poster, $user_id, $tmdb_id, $genres, $runtime, $providers]);
                }
                $pdo->commit();
                header("Location: dashboard.php");
                exit;
            }
        } catch (Exception $e) {
            if($pdo->inTransaction()) $pdo->rollBack();
            $error = "Erreur lors de l'ajout.";
        }
    }
}

require "header.php";
?>

<div class="container page">
    <div class="form-card wide">
        <p class="eyebrow"><?= $is_from_discovery ? 'Ajouter à un ou plusieurs bocaux' : 'Destination : ' . htmlspecialchars($current_group_name) ?></p>
        <h1>Ajouter un film</h1>

        <?php if ($error): ?>
            <div class="alert error"><?= icon('alert') ?> <span><?= htmlspecialchars($error) ?></span></div>
        <?php endif; ?>

        <?php if (!$is_from_discovery): ?>
            <div class="field">
                <label for="search">Rechercher un film</label>
                <div class="input-icon">
                    <?= icon('search') ?>
                    <input id="search" type="text" placeholder="Tape au moins 3 lettres…" autocomplete="off">
                </div>
                <div id="results" class="search-results"></div>
            </div>
            <hr class="divider">
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" id="tmdb_id" name="tmdb_id" value="<?= htmlspecialchars($_GET['tmdb_id'] ?? '') ?>">
            <input type="hidden" id="genres" name="genres" value="">
            <input type="hidden" id="runtime" name="runtime" value="">
            <input type="hidden" id="providers" name="providers" value="">

            <div class="picked <?= $is_from_discovery ? 'is-locked' : '' ?>">
                <?php if (isset($_GET['poster'])): ?>
                    <img id="poster-preview" src="<?= htmlspecialchars($_GET['poster']) ?>" alt="">
                <?php else: ?>
                    <img id="poster-preview" src="" alt="" class="hidden">
                <?php endif; ?>
                <div class="picked-fields">
                    <div class="field">
                        <label for="title">Titre</label>
                        <input type="text" id="title" name="title" value="<?= htmlspecialchars($_GET['title'] ?? '') ?>" required <?= $is_from_discovery ? 'readonly' : '' ?>>
                    </div>
                    <div class="field">
                        <label for="poster">Affiche (adresse de l'image)</label>
                        <input type="text" id="poster" name="poster" value="<?= htmlspecialchars($_GET['poster'] ?? '') ?>" required <?= $is_from_discovery ? 'readonly' : '' ?>>
                        <?php if (!$is_from_discovery): ?><p class="field-hint">Remplie automatiquement quand tu choisis un film dans la recherche.</p><?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($is_from_discovery): ?>
                <div class="field">
                    <span class="label">Dans quel(s) bocal(aux) ?</span>
                    <div class="check-list">
                        <?php foreach ($myGroups as $group): ?>
                            <label>
                                <input type="checkbox" name="target_groups[]" value="<?= $group['id'] ?>" <?= ($active_group_id == $group['id']) ? 'checked' : '' ?>>
                                <span><?= htmlspecialchars($group['name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <button type="submit" class="btn primary big block"><?= icon('plus') ?> Ajouter au bocal</button>
            <a href="javascript:history.back()" class="btn ghost block">Annuler</a>
        </form>
    </div>
</div>

<script>
const MAX_GENRES = 3; // on garde les 3 genres principaux (TMDB les classe par importance)

// Récupère durée, genres et plateformes d'un film TMDB et remplit les champs cachés
async function fillMovieDetails(movieId) {
    try {
        const detailRes = await fetch(`tmdb.php?path=movie/${movieId}&language=fr-FR`);
        const detailData = await detailRes.json();

        document.getElementById("runtime").value = detailData.runtime || 0;
        document.getElementById("genres").value = detailData.genres
            ? detailData.genres.slice(0, MAX_GENRES).map(g => g.name).join(', ')
            : '';

        const provRes = await fetch(`tmdb.php?path=movie/${movieId}/watch/providers`);
        const provData = await provRes.json();

        if (provData.results && provData.results.FR && provData.results.FR.flatrate) {
            document.getElementById("providers").value = provData.results.FR.flatrate.map(p => p.provider_name).join(', ');
        } else {
            document.getElementById("providers").value = '';
        }
    } catch (err) {
        console.error("Erreur lors de la récupération des détails", err);
    }
}

<?php if ($is_from_discovery): ?>
// Film venant de Découvrir ou d'une fiche : on récupère ses détails dès l'ouverture
const presetId = document.getElementById("tmdb_id").value;
if (presetId) {
    const submitBtn = document.querySelector('form button[type="submit"]');
    submitBtn.disabled = true;
    fillMovieDetails(presetId).finally(() => { submitBtn.disabled = false; });
}
<?php else: ?>
const searchInput = document.getElementById("search");
const resultsDiv = document.getElementById("results");

searchInput.addEventListener("input", async () => {
    const query = searchInput.value.trim();
    if (query.length < 3) {
        resultsDiv.innerHTML = "";
        return;
    }

    try {
        const response = await fetch(`tmdb.php?path=search/movie&language=fr-FR&query=${encodeURIComponent(query)}`);
        const data = await response.json();
        resultsDiv.innerHTML = "";

        data.results.slice(0, 5).forEach(movie => {
            const item = document.createElement("button");
            item.type = "button";
            item.className = "search-result";
            const thumb = movie.poster_path ? `<img src="https://image.tmdb.org/t/p/w92${esc(movie.poster_path)}" alt="">` : `<span class="thumb-empty"></span>`;
            item.innerHTML = `${thumb}<span><strong>${esc(movie.title)}</strong><small>${movie.release_date ? esc(movie.release_date.substring(0, 4)) : 'Date inconnue'}</small></span>`;

            item.onclick = async () => {
                document.getElementById("title").value = movie.title;
                const posterUrl = movie.poster_path ? "https://image.tmdb.org/t/p/w500" + movie.poster_path : "";
                document.getElementById("poster").value = posterUrl;
                const preview = document.getElementById("poster-preview");
                preview.src = posterUrl;
                preview.classList.toggle("hidden", !posterUrl);
                document.getElementById("tmdb_id").value = movie.id;

                resultsDiv.innerHTML = '<p class="muted small" style="padding: 10px 2px">Récupération des détails…</p>';
                await fillMovieDetails(movie.id);
                resultsDiv.innerHTML = "";
                searchInput.value = movie.title;
            };
            resultsDiv.appendChild(item);
        });
    } catch (e) { console.error(e); }
});
<?php endif; ?>
</script>

<?php require "footer.php"; ?>
