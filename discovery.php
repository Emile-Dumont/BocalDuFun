<?php
require "db.php";
require "auth.php";

// 1. On récupère TOUS les films notés par l'utilisateur (Pour le mixeur)
$stmt = $pdo->prepare("
    SELECT DISTINCT f.title, r.rating 
    FROM ratings r 
    JOIN films f ON r.film_id = f.id 
    WHERE r.user_id = ? 
    ORDER BY f.title ASC
");
$stmt->execute([$_SESSION['user_id']]);
$allRatedFilms = $stmt->fetchAll();

// 2. On récupère tous les films DÉJÀ VUS pour les exclure des suggestions
$stmtSeen = $pdo->prepare("
    SELECT DISTINCT f.title 
    FROM films f
    JOIN group_users gu ON f.group_id = gu.group_id
    WHERE gu.user_id = ? AND f.seen = 1
    UNION
    SELECT DISTINCT f.title
    FROM ratings r
    JOIN films f ON r.film_id = f.id
    WHERE r.user_id = ?
");
$stmtSeen->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$seenFilms = $stmtSeen->fetchAll(PDO::FETCH_COLUMN);
// On met tout en minuscules pour que la comparaison avec l'API soit parfaite
$seenFilmsLower = array_map('strtolower', $seenFilms);

require "header.php";
?>

<div class="container page">
    <div class="page-head">
        <div>
            <p class="eyebrow">Découvrir</p>
            <h1>Que regarder ce soir ?</h1>
            <p class="lead">Mélange des films que tu as aimés pour obtenir des idées sur-mesure. Les films déjà vus sont masqués.</p>
        </div>
    </div>

    <?php if (!empty($allRatedFilms)): ?>
    <section class="panel">
        <div class="panel-title row" style="justify-content: space-between">
            <h2 class="row" style="gap: 10px; font-size: 1rem"><?= icon('sparkle') ?> Mixeur de recommandations <span class="chip accent"><span id="selectedCount">0</span>/3</span></h2>
            <div class="input-icon" style="width: 220px">
                <?= icon('search') ?>
                <label for="filterMyFilms" class="sr-only">Filtrer mes films</label>
                <input type="text" id="filterMyFilms" placeholder="Filtrer mes films…">
            </div>
        </div>
        <div id="likedTagsContainer" class="mixer-tags">
            <?php foreach ($allRatedFilms as $f): ?>
                <button type="button" class="tag liked-tag"
                        data-title="<?= htmlspecialchars(strtolower($f['title'])) ?>"
                        onclick="toggleLikedFilm(this, '<?= htmlspecialchars(addslashes($f['title'])) ?>')">
                    <?= htmlspecialchars($f['title']) ?> <small>★ <?= floatval($f['rating']) ?></small>
                </button>
            <?php endforeach; ?>
        </div>
        <p class="field-hint">Choisis 1 à 3 films pour générer des suggestions qui leur ressemblent.</p>
    </section>
    <?php else: ?>
        <span id="selectedCount" class="hidden">0</span>
        <input type="hidden" id="filterMyFilms">
    <?php endif; ?>

    <section class="panel">
        <form action="javascript:void(0);" id="searchForm" class="search-xl">
            <div class="input-icon">
                <?= icon('search') ?>
                <label for="searchInput" class="sr-only">Rechercher un film</label>
                <input type="search" id="searchInput" placeholder="Rechercher un film précis (ex : Inception)">
            </div>
            <button type="submit" class="btn primary big">Rechercher</button>
        </form>
        <div class="filter-bar" style="margin-top: 14px">
            <label for="genreSelect" class="sr-only">Genre</label>
            <select id="genreSelect">
                <option value="">Tous les genres</option>
                <option value="28">Action</option><option value="12">Aventure</option><option value="16">Animation</option>
                <option value="35">Comédie</option><option value="80">Crime</option><option value="18">Drame</option>
                <option value="10751">Familial</option><option value="14">Fantastique</option><option value="36">Histoire</option>
                <option value="27">Horreur</option><option value="10402">Musique</option><option value="9648">Mystère</option>
                <option value="10749">Romance</option><option value="878">Science-fiction</option><option value="53">Thriller</option>
                <option value="10752">Guerre</option><option value="37">Western</option>
            </select>
            <label for="sortSelect" class="sr-only">Trier par</label>
            <select id="sortSelect">
                <option value="popularity.desc">Tendances actuelles</option>
                <option value="vote_count.desc">Grands classiques</option>
                <option value="vote_average.desc">Mieux notés</option>
                <option value="revenue.desc">Plus gros succès</option>
            </select>
            <button type="button" onclick="applyFilters()" class="btn">Filtrer</button>
        </div>
    </section>

    <div class="section-title">
        <h2 id="sectionTitle">Tendances actuelles</h2>
    </div>
    <div id="movieGrid" class="film-grid"></div>

    <div class="center" style="margin-top: 40px">
        <button type="button" id="loadMoreBtn" onclick="loadMore()" class="btn big hidden">Voir plus de films</button>
    </div>
</div>

<script>
const grid = document.getElementById('movieGrid');
const sectionTitle = document.getElementById('sectionTitle');
const searchInput = document.getElementById('searchInput');
const loadMoreBtn = document.getElementById('loadMoreBtn');
const filterMyFilms = document.getElementById('filterMyFilms');

let currentMode = 'discover'; 
let currentQuery = '';
let currentPage = 1;
let selectedLikedFilms = [];

// Liste d'exclusion pour ne pas proposer des films déjà vus
const alreadySeenFilms = <?= json_encode($seenFilmsLower) ?>;

function filterUnseen(movies) {
    return movies.filter(movie => !alreadySeenFilms.includes(movie.title.toLowerCase()));
}

// --- FILTRER SES PROPRES FILMS DANS LE MIXEUR ---
filterMyFilms.addEventListener('input', (e) => {
    const val = e.target.value.toLowerCase();
    document.querySelectorAll('.liked-tag').forEach(tag => {
        const title = tag.getAttribute('data-title');
        tag.classList.toggle('hidden', !title.includes(val));
    });
});

function createMovieCard(movie) {
    if (!movie.poster_path) return ''; 
    const poster = `https://image.tmdb.org/t/p/w500${movie.poster_path}`;
    const year = movie.release_date ? movie.release_date.substring(0, 4) : 'N/A';
    
    return `
        <article class="film-card">
            <div class="card-poster-wrapper">
                <a href="preview.php?id=${esc(movie.id)}" class="details-link">
                    <img src="${esc(poster)}" alt="${esc(movie.title)}" loading="lazy">
                    <span class="rating-badge">★ ${movie.vote_average.toFixed(1)}</span>
                </a>
            </div>
            <div class="film-info">
                <h3><a href="preview.php?id=${esc(movie.id)}">${esc(movie.title)}</a></h3>
                <span class="meta">${esc(year)}</span>
            </div>
        </article>
    `;
}

function toggleLikedFilm(btn, title) {
    if (selectedLikedFilms.includes(title)) {
        selectedLikedFilms = selectedLikedFilms.filter(f => f !== title);
        btn.classList.remove('is-selected');
    } else {
        if (selectedLikedFilms.length >= 3) return alert("Tu peux choisir 3 films maximum.");
        selectedLikedFilms.push(title);
        btn.classList.add('is-selected');
    }
    document.getElementById('selectedCount').innerText = selectedLikedFilms.length;
    
    // Vider la recherche manuelle si on utilise les tags
    searchInput.value = '';

    if (selectedLikedFilms.length > 0) {
        currentMode = 'recommendations';
        currentPage = 1;
        sectionTitle.innerText = "Mixage en cours…";
        grid.innerHTML = '<p class="muted">Recherche de pépites…</p>';
        fetchRecommendations(currentPage);
    } else {
        applyFilters();
    }
}

async function fetchRecommendations(page) {
    try {
        let allRecs = [];
        for (let title of selectedLikedFilms) {
            const s = await fetch(`tmdb.php?path=search/movie&language=fr-FR&query=${encodeURIComponent(title)}`);
            const sData = await s.json();
            if (sData.results.length > 0) {
                const r = await fetch(`tmdb.php?path=movie/${sData.results[0].id}/recommendations&language=fr-FR&page=${page}`);
                const rData = await r.json();
                allRecs = allRecs.concat(rData.results);
            }
        }
        
        // Supprimer doublons de l'API
        const unique = Array.from(new Map(allRecs.map(m => [m.id, m])).values());
        
        // Supprimer les films déjà vus et mélanger
        const unseenOnly = filterUnseen(unique).sort(() => Math.random() - 0.5);
        
        if (page === 1) grid.innerHTML = "";
        grid.innerHTML += unseenOnly.slice(0, 18).map(createMovieCard).join('');
        loadMoreBtn.classList.toggle('hidden', unseenOnly.length === 0);
        sectionTitle.innerText = "Dans l'esprit de " + selectedLikedFilms.join(", ");
    } catch (e) {
        console.error(e);
    }
}

async function fetchDiscover(page) {
    const genre = document.getElementById('genreSelect').value;
    const sort = document.getElementById('sortSelect').value;
    let url = `tmdb.php?path=discover/movie&language=fr-FR&page=${page}&sort_by=${sort}&vote_count.gte=300`;
    if (genre) url += `&with_genres=${genre}`;
    
    try {
        const res = await fetch(url);
        const data = await res.json();
        
        // Filtrer les films vus
        const unseenData = filterUnseen(data.results);
        
        grid.innerHTML += unseenData.map(createMovieCard).join('');
        loadMoreBtn.classList.toggle('hidden', !(data.page < data.total_pages));
    } catch (e) {
        console.error(e);
    }
}

function applyFilters() {
    // Décocher les tags si on utilise les filtres
    selectedLikedFilms = [];
    document.getElementById('selectedCount').innerText = 0;
    document.querySelectorAll('.liked-tag').forEach(btn => {
        btn.classList.remove('is-selected');
    });
    searchInput.value = '';

    currentMode = 'discover'; 
    currentPage = 1; 
    grid.innerHTML = "";
    
    const genreText = document.getElementById('genreSelect').options[document.getElementById('genreSelect').selectedIndex].text;
    if (document.getElementById('genreSelect').value) {
        sectionTitle.innerText = genreText;
    } else {
        sectionTitle.innerText = document.getElementById('sortSelect').options[document.getElementById('sortSelect').selectedIndex].text;
    }

    fetchDiscover(currentPage);
}

// --- RECHERCHE MANUELLE ---
// (On ne filtre pas les films vus ici, pour permettre de chercher un film précis et l'ajouter à un autre bocal)
searchInput.addEventListener('input', async (e) => {
    const query = e.target.value.trim();
    if (query.length < 3) {
        if (query.length === 0) applyFilters();
        return;
    }
    
    // Décocher les tags
    selectedLikedFilms = [];
    document.getElementById('selectedCount').innerText = 0;
    document.querySelectorAll('.liked-tag').forEach(btn => {
        btn.classList.remove('is-selected');
    });

    currentMode = 'search';
    currentQuery = query;
    currentPage = 1;
    sectionTitle.innerText = `Résultats pour « ${query} »`;
    grid.innerHTML = "";
    
    await fetchSearch(currentQuery, currentPage);
});

async function fetchSearch(query, page) {
    try {
        const res = await fetch(`tmdb.php?path=search/movie&language=fr-FR&query=${encodeURIComponent(query)}&page=${page}`);
        const data = await res.json();
        grid.innerHTML += data.results.map(createMovieCard).join('');
        loadMoreBtn.classList.toggle('hidden', !(data.page < data.total_pages));
    } catch (e) {
        console.error(e);
    }
}

async function loadMore() {
    currentPage++;
    const oldText = loadMoreBtn.innerText;
    loadMoreBtn.innerText = "Chargement…";
    
    if (currentMode === 'discover') await fetchDiscover(currentPage);
    else if (currentMode === 'recommendations') await fetchRecommendations(currentPage);
    else if (currentMode === 'search') await fetchSearch(currentQuery, currentPage);
    
    loadMoreBtn.innerText = oldText;
}
document.getElementById('searchForm').addEventListener('submit', function(e) {
    e.preventDefault();
    document.getElementById('searchInput').blur(); 
});
// Démarrage initial
applyFilters();

</script>

<?php require "footer.php"; ?>

<?php require "footer.php"; ?>
