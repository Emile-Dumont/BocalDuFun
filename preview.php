<?php
require "db.php";
if (session_status() === PHP_SESSION_NONE) session_start();
$isLoggedIn = isset($_SESSION['user_id']);
$user_id = $isLoggedIn ? $_SESSION['user_id'] : null;

// On récupère l'ID qui vient de TMDB (ex: Inception = 27205)
$tmdb_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$tmdb_id) {
    header("Location: discovery.php");
    exit;
}

// =========================================================
// NOUVEAUTÉ : GESTION DES NOTES ET DES AMIS (Le pont BDD/TMDB)
// =========================================================
$myRating = false;
$friendsRatings = [];

if ($isLoggedIn) {
    // 1. On cherche si ce film existe dans TA base de données (en utilisant le tmdb_id)
    $stmtFindFilm = $pdo->prepare("SELECT id FROM films WHERE tmdb_id = ?");
    $stmtFindFilm->execute([$tmdb_id]);
    $internal_film_id = $stmtFindFilm->fetchColumn();

    // S'il existe dans ta base, ça veut dire que quelqu'un l'a ajouté ou noté !
    if ($internal_film_id) {
        
        // 2. Récupérer MA note pour ce film
        $stmtMyRating = $pdo->prepare("SELECT rating FROM ratings WHERE user_id = ? AND film_id = ?");
        $stmtMyRating->execute([$user_id, $internal_film_id]);
        $myRating = $stmtMyRating->fetchColumn();

        // 3. Récupérer les notes de mes amis
        $sqlFriendsRatings = "
            SELECT r.rating, u.username, u.avatar, u.id as friend_id
            FROM ratings r
            JOIN users u ON r.user_id = u.id
            JOIN friends f ON (
                (f.user_id = ? AND f.friend_id = u.id) OR 
                (f.friend_id = ? AND f.user_id = u.id)
            )
            WHERE r.film_id = ? AND f.status = 'accepted'
            ORDER BY r.rating DESC
        ";
        $stmtFriends = $pdo->prepare($sqlFriendsRatings);
        $stmtFriends->execute([$user_id, $user_id, $internal_film_id]);
        $friendsRatings = $stmtFriends->fetchAll();
    }
}

// Fonction pour gérer l'affichage propre des avatars
function getAvatarUrl($avatar_db) {
    $avatar_db = $avatar_db ?: 'default_avatar.png';
    return (strpos($avatar_db, '../assets/') === 0) ? str_replace('../', '', $avatar_db) : "uploads/" . $avatar_db;
}

require "header.php";
?>

<div class="container narrow page">
    <a href="javascript:history.back()" class="btn-back"><?= icon('arrow-left') ?> Retour</a>

    <div id="movie-preview-content" class="film-details-container">
        <p class="muted">Chargement de la fiche…</p>
    </div>
</div>

<script>
// Chargement des infos depuis TMDB
const movieId = <?= $tmdb_id ?>;
const isLoggedIn = <?= $isLoggedIn ? 'true' : 'false' ?>;

// Notes venant de la base Bocal (préparées en PHP)
<?php ob_start(); ?>
    <section class="details-block">
        <h2>Ma note</h2>
        <?php if ($myRating !== false): ?>
            <div class="score"><span class="score-number"><?= floatval($myRating) ?></span><span class="score-max">/ 5</span></div>
        <?php else: ?>
            <p class="muted">Tu n'as pas encore noté ce film.</p>
        <?php endif; ?>
    </section>
<?php $myRatingHtml = ob_get_clean(); ob_start(); ?>
    <section class="details-block">
        <h2>Notes de mes amis</h2>
        <?php if (!$isLoggedIn): ?>
            <p class="muted">Connecte-toi pour voir les notes de tes amis.</p>
        <?php elseif (empty($friendsRatings)): ?>
            <p class="muted">Aucun ami n'a encore noté ce film.</p>
        <?php else: ?>
            <div class="ratings-list">
                <?php foreach ($friendsRatings as $fr): ?>
                    <a href="account.php?id=<?= $fr['friend_id'] ?>" class="member-rating-row">
                        <img src="<?= htmlspecialchars(getAvatarUrl($fr['avatar'])) ?>" alt="">
                        <span class="member-name"><?= htmlspecialchars($fr['username']) ?></span>
                        <span class="member-score">★ <?= floatval($fr['rating']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php $friendsRatingsHtml = ob_get_clean(); ?>
const myRatingHtml = <?= json_encode($myRatingHtml) ?>;
const friendsRatingsHtml = <?= json_encode($friendsRatingsHtml) ?>;

async function loadMovieDetails() {
    const box = document.getElementById('movie-preview-content');
    try {
        const res = await fetch(`tmdb.php?path=movie/${movieId}&language=fr-FR`);
        const movie = await res.json();

        const credRes = await fetch(`tmdb.php?path=movie/${movieId}/credits&language=fr-FR`);
        const credits = await credRes.json();

        // Plateformes de streaming (France)
        const provRes = await fetch(`tmdb.php?path=movie/${movieId}/watch/providers`);
        const provData = await provRes.json();
        let streamingHtml = '';

        if (provData.results && provData.results.FR && provData.results.FR.flatrate) {
            const logos = provData.results.FR.flatrate.map(p => `
                <img src="https://image.tmdb.org/t/p/w92${esc(p.logo_path)}" alt="${esc(p.provider_name)}" title="${esc(p.provider_name)}">
            `).join('');
            streamingHtml = `<section class="details-block"><h2>Disponible en streaming</h2><div class="providers">${logos}</div></section>`;
        } else {
            streamingHtml = `<section class="details-block"><h2>Streaming</h2><p class="note-box">Ce film n'est disponible sur aucune plateforme d'abonnement en France pour le moment.</p></section>`;
        }

        const poster = movie.poster_path ? `https://image.tmdb.org/t/p/w500${movie.poster_path}` : '';
        const year = movie.release_date ? movie.release_date.substring(0, 4) : '';
        const runtime = movie.runtime ? `${Math.floor(movie.runtime / 60)} h ${String(movie.runtime % 60).padStart(2, '0')}` : '';
        const genres = (movie.genres || []).slice(0, 3).map(g => g.name).join(', '); // 3 genres principaux

        const director = credits.crew.find(c => c.job === 'Director');
        const directorName = director ? director.name : 'Inconnu';
        const cast = credits.cast.slice(0, 5).map(a => a.name).join(', ');

        const addUrl = `add_film.php?title=${encodeURIComponent(movie.title)}&poster=${encodeURIComponent(poster)}&tmdb_id=${movieId}`;
        const actionButton = isLoggedIn
            ? `<a href="${addUrl}" class="btn primary big block">${icon('plus')} Ajouter au bocal</a>`
            : `<a href="login.php" class="btn big block">Connecte-toi pour l'ajouter</a>`;

        box.innerHTML = `
            <div class="details-poster">
                ${poster ? `<img src="${esc(poster)}" alt="${esc(movie.title)}">` : ''}
                ${actionButton}
            </div>

            <div class="details-content">
                <h1>${esc(movie.title)} ${year ? `<span class="year">${esc(year)}</span>` : ''}</h1>

                <div class="chips">
                    <span class="chip accent">${icon('star')} ${movie.vote_average.toFixed(1)} / 10 sur TMDB</span>
                    ${runtime ? `<span class="chip">${icon('clock')} ${runtime}</span>` : ''}
                    ${genres ? `<span class="chip">${icon('tag')} ${esc(genres)}</span>` : ''}
                </div>

                <section class="details-block">
                    <h2>Synopsis</h2>
                    <p class="synopsis">${esc(movie.overview || "Aucun synopsis disponible en français.")}</p>
                </section>

                <section class="details-block">
                    <dl class="credits">
                        <dt>Réalisation</dt><dd>${esc(directorName)}</dd>
                        ${cast ? `<dt>Avec</dt><dd>${esc(cast)}</dd>` : ''}
                    </dl>
                </section>

                ${streamingHtml}
                ${isLoggedIn ? myRatingHtml : ''}
                ${friendsRatingsHtml}
            </div>
        `;
    } catch (e) {
        box.innerHTML = '<p class="muted">Impossible de charger la fiche de ce film.</p>';
    }
}

loadMovieDetails();
</script>

<?php require "footer.php"; ?>
