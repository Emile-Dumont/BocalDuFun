<?php require "header.php"; ?>

<section class="hero">
    <div class="container">
        <p class="eyebrow">Ciné-club entre amis</p>
        <h1>Ne perdez plus 30&nbsp;minutes à choisir un film.</h1>
        <p class="lead">Remplissez un bocal à plusieurs avec les films que vous voulez voir, puis laissez le hasard décider de la soirée.</p>

        <div class="actions">
            <?php if (!isset($_SESSION['user_id'])): ?>
                <a href="register.php" class="btn primary big">Créer mon bocal <?= icon('arrow-right') ?></a>
                <a href="login.php" class="btn big">J'ai déjà un compte</a>
            <?php else: ?>
                <a href="lists.php" class="btn primary big"><?= icon('folder') ?> Mes bocaux</a>
                <a href="discovery.php" class="btn big"><?= icon('compass') ?> Découvrir des films</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="container section-end">
    <?php if (!isset($_SESSION['user_id'])): ?>
        <div class="steps">
            <div class="step">
                <span class="step-num">01</span>
                <h3>Créez un bocal</h3>
                <p>Une liste commune pour le couple, la coloc ou la bande du vendredi.</p>
            </div>
            <div class="step">
                <span class="step-num">02</span>
                <h3>Remplissez-le</h3>
                <p>Chacun ajoute ses envies : affiche, durée et plateformes arrivent toutes seules.</p>
            </div>
            <div class="step">
                <span class="step-num">03</span>
                <h3>Tirez au sort</h3>
                <p>Filtrez par genre, durée ou plateforme, et la roulette tranche.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="section-title">
        <h2>Tendances de la semaine</h2>
        <a href="discovery.php" class="link small">Tout voir</a>
    </div>

    <div id="suggestions" class="film-grid">
        <p class="muted">Chargement des tendances…</p>
    </div>
</div>

<script>
async function loadSuggestions() {
    const container = document.getElementById("suggestions");
    try {
        const response = await fetch(`tmdb.php?path=trending/movie/week&language=fr-FR`);
        const data = await response.json();
        container.innerHTML = "";

        data.results.filter(m => m.poster_path).slice(0, 12).forEach(movie => {
            const poster = "https://image.tmdb.org/t/p/w500" + movie.poster_path;
            const year = movie.release_date ? movie.release_date.substring(0, 4) : '';
            container.innerHTML += `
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
                </article>`;
        });
    } catch (e) {
        container.innerHTML = '<p class="muted">Impossible de charger les tendances pour le moment.</p>';
        console.error("Erreur API", e);
    }
}
loadSuggestions();
</script>

<?php require "footer.php"; ?>
