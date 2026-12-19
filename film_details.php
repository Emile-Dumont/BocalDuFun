<?php
require "db.php";
require "auth.php";

if (!isset($_GET['id'])) { header("Location: dashboard.php"); exit; }

$film_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// 1. Infos du Film + Ma Note
$stmt = $pdo->prepare("
    SELECT f.*, u.username as added_by_name, r.rating as my_rating
    FROM films f 
    JOIN users u ON f.added_by = u.id 
    LEFT JOIN ratings r ON f.id = r.film_id AND r.user_id = ?
    WHERE f.id = ?
");
$stmt->execute([$user_id, $film_id]);
$film = $stmt->fetch();

if (!$film || !user_can_access_film($pdo, $film_id, $user_id)) {
    show_error(404, "Film introuvable", "Ce film n'existe pas ou ne fait partie d'aucun de tes bocaux.");
}

// 2. Récupérer les notes des AUTRES membres
$stmt = $pdo->prepare("
    SELECT r.rating, u.username, u.id as r_user_id
    FROM ratings r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.film_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$film_id]);
$allRatings = $stmt->fetchAll();

require "header.php";
?>

<div class="container narrow page">
    <a href="dashboard.php?filter=seen" class="btn-back"><?= icon('arrow-left') ?> Retour aux films vus</a>

    <div class="film-details-container">
        <div class="details-poster">
            <img src="<?= htmlspecialchars($film['poster_url']) ?>" alt="<?= htmlspecialchars($film['title']) ?>">
            <?php if (!empty($film['tmdb_id'])): ?>
                <a href="preview.php?id=<?= intval($film['tmdb_id']) ?>" class="btn block"><?= icon('film') ?> Fiche complète</a>
            <?php endif; ?>
        </div>

        <div class="details-content">
            <p class="eyebrow">Déjà vu</p>
            <h1><?= htmlspecialchars($film['title']) ?></h1>
            <p class="added-by">Ajouté par <strong><?= htmlspecialchars($film['added_by_name']) ?></strong></p>

            <section class="details-block">
                <h2>Ma note</h2>
                <div class="rating-stars" role="group" aria-label="Noter ce film">
                    <?php
                    for ($i = 5.0; $i >= 0.5; $i -= 0.5):
                        $isHalf = (floor($i) != $i);
                        $class = $isHalf ? 'star-left' : 'star-right';
                        if (isset($film['my_rating']) && $film['my_rating'] >= $i) $class .= ' filled';
                    ?>
                        <a href="rate_film.php?id=<?= $film['id'] ?>&rating=<?= $i ?>&from=details&<?= csrf_query() ?>" class="<?= $class ?>" aria-label="<?= $i ?> sur 5"></a>
                    <?php endfor; ?>
                </div>
                <div class="row" style="margin-top: 10px">
                    <span class="muted small"><?= isset($film['my_rating']) ? 'Ta note : ' . floatval($film['my_rating']) . ' / 5' : 'Clique sur les étoiles pour noter' ?></span>
                    <?php if (isset($film['my_rating'])): ?>
                        <a href="rate_film.php?id=<?= $film['id'] ?>&action=delete&from=details&<?= csrf_query() ?>" class="link-danger"
                           onclick="return confirm('Supprimer ta note pour ce film ?');">Supprimer ma note</a>
                    <?php endif; ?>
                </div>
            </section>

            <section class="details-block">
                <h2>Citation du film</h2>
                <?php if (!empty($film['quote'])): ?>
                    <blockquote class="film-quote">« <?= htmlspecialchars($film['quote']) ?> »</blockquote>
                <?php else: ?>
                    <p class="muted" style="margin-bottom: 14px">Pas encore de réplique culte pour ce film.</p>
                <?php endif; ?>
                <button type="button" onclick="document.getElementById('quoteModal').classList.remove('hidden')" class="btn btn-small">
                    <?= icon('edit') ?> <?= empty($film['quote']) ? 'Ajouter une citation' : 'Modifier la citation' ?>
                </button>
            </section>

            <section class="details-block">
                <h2>Notes du groupe</h2>
                <?php if (empty($allRatings)): ?>
                    <p class="muted">Personne n'a encore noté ce film.</p>
                <?php else: ?>
                    <div class="ratings-list">
                        <?php foreach ($allRatings as $rating): ?>
                            <div class="member-rating-row">
                                <span class="avatar-small"><?= htmlspecialchars(mb_strtoupper(mb_substr($rating['username'], 0, 1))) ?></span>
                                <span class="member-name"><?= htmlspecialchars($rating['username']) ?></span>
                                <span class="member-score">★ <?= floatval($rating['rating']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>

<div id="quoteModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="quoteTitle">
    <div class="modal-head">
        <h2 id="quoteTitle">Citation du film</h2>
        <button type="button" class="btn-close" onclick="document.getElementById('quoteModal').classList.add('hidden')" aria-label="Fermer"><?= icon('x') ?></button>
    </div>
    <form action="save_quote.php" method="post" class="modal-body">
        <?= csrf_field() ?>
        <input type="hidden" name="film_id" value="<?= $film['id'] ?>">
        <input type="hidden" name="from" value="details">
        <label for="quote" class="sr-only">Citation</label>
        <textarea id="quote" name="quote" rows="4" placeholder="Ex : « Je suis ton père. »"><?= htmlspecialchars($film['quote'] ?? '') ?></textarea>
        <div class="modal-foot">
            <button type="button" class="btn" onclick="document.getElementById('quoteModal').classList.add('hidden')">Annuler</button>
            <button type="submit" class="btn primary">Enregistrer</button>
        </div>
    </form>
</div>

<?php require "footer.php"; ?>
