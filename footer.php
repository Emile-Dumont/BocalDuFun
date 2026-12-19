</main>

<footer class="footer">
    <div class="container">
        <span class="brand">Bocal</span>
        <span>&copy; <?= date("Y") ?> · Fait pour les soirées où personne n'arrive à choisir 🍿</span>
    </div>
</footer>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const drawBtn = document.getElementById("drawBtn");
    const roulette = document.getElementById("roulette");

    if (!drawBtn || !roulette) return;

    drawBtn.addEventListener("click", async (e) => {
        e.preventDefault();
        
        // 1. On récupère toutes les affiches
        let allPosters = Array.from(document.querySelectorAll(".film-card img")).map(img => img.src);
        const fallbackPoster = "";
        
        // On mélange le tableau d'images pour l'animation
        allPosters.sort(() => Math.random() - 0.5); 

        // 2. On ouvre la fenêtre
        roulette.classList.remove("hidden");
        
        // Structure de base
        roulette.innerHTML = `
            <div class="roulette-show">
                <p class="eyebrow">Tirage en cours</p>
                <h2>La roulette tourne…</h2>
                <div class="roulette-frame">
                    <img id="roulette-img" src="${esc(allPosters[0] || fallbackPoster)}" alt="">
                </div>
                <p class="muted">Quel film ce soir ?</p>
            </div>
        `;

        const imgElement = document.getElementById("roulette-img");
        let interval = null;

        // 3. ANIMATION VISUELLE 
        if (allPosters.length > 0) {
            let i = 0;
            interval = setInterval(() => {
                // On boucle sur le tableau mélangé
                imgElement.src = allPosters[i % allPosters.length];
                i++;
            }, 80); // Change l'image toutes les 80ms
        }

        try {
            // --- NOUVEAUTÉ : LECTURE DES FILTRES ---
            
            // On ferme la petite modale des choix si elle est ouverte
            const filterModal = document.getElementById('filterModal');
            if (filterModal) filterModal.classList.add('hidden');

            // On récupère les valeurs que tu as tapées
            const genre = document.getElementById("filterGenre") ? document.getElementById("filterGenre").value.trim() : "";
            const runtime = document.getElementById("filterRuntime") ? document.getElementById("filterRuntime").value : "";
            const provider = document.getElementById("filterProvider") ? document.getElementById("filterProvider").value.trim() : "";
            
            // On construit la fin de l'URL avec les paramètres
            const params = new URLSearchParams();
            if (genre) params.append("genre", genre);
            if (runtime) params.append("runtime", runtime);
            if (provider) params.append("provider", provider);
            
            // 4. Appel au serveur (avec les filtres envoyés !)
            const response = await fetch("draw.php?" + params.toString());
            
            // ----------------------------------------

            if (!response.ok) throw new Error("Erreur réseau");
            const film = await response.json();

            // On laisse tourner 1.5s pour le suspense
            setTimeout(() => {
                if (interval) clearInterval(interval);

                if (!film) {
                    roulette.innerHTML = `
                        <div class="roulette-show">
                            <h2>Aucun film ne correspond</h2>
                            <p class="muted roulette-msg">Essaie avec moins de critères.</p>
                            <button class="btn" onclick="closeRoulette()">Fermer</button>
                        </div>`;
                    return;
                }

                // 5. AFFICHAGE DU GAGNANT
                roulette.innerHTML = `
                    <div class="roulette-show roulette-winner">
                        <p class="eyebrow">Le hasard a choisi</p>
                        <a href="preview.php?id=${esc(film.tmdb_id)}" class="roulette-frame" title="Voir la fiche">
                            <img src="${esc(film.poster_url)}" alt="">
                        </a>
                        <h2 class="roulette-title"><a href="preview.php?id=${esc(film.tmdb_id)}">${esc(film.title)}</a></h2>
                        <div class="roulette-actions">
                            <a href="seen.php?id=${esc(film.id)}&token=${CSRF_TOKEN}" class="btn primary">${icon('play')} On regarde ! 🍿</a>
                            <button class="btn" onclick="document.getElementById('drawBtn').click()">${icon('refresh')} Relancer</button>
                            <button class="btn ghost" onclick="closeRoulette()">Fermer</button>
                        </div>
                    </div>
                `;

                // 6. CONFETTIS !
                launchConfetti();

            }, 1500);

        } catch (error) {
            if (interval) clearInterval(interval);
            roulette.innerHTML = `
                <div class="roulette-show">
                    <h2>Petit souci</h2>
                    <p class="muted roulette-msg">Le tirage n'a pas marché, réessaie.</p>
                    <button class="btn" onclick="closeRoulette()">Fermer</button>
                </div>`;
        }
    });
});

function closeRoulette() {
    const roulette = document.getElementById("roulette");
    if (roulette) {
        roulette.classList.add("hidden");
        roulette.innerHTML = ""; 
    }
}

// Fonction Confettis
function launchConfetti() {
    if (typeof confetti !== "function" || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    var duration = 3 * 1000;
    var animationEnd = Date.now() + duration;
    var defaults = { startVelocity: 30, spread: 360, ticks: 60, zIndex: 9999, colors: ['#e3a43b', '#f0b65a', '#efe7da', '#c46a3a'] };

    function random(min, max) { return Math.random() * (max - min) + min; }

    var interval = setInterval(function() {
        var timeLeft = animationEnd - Date.now();
        if (timeLeft <= 0) { return clearInterval(interval); }
        var particleCount = 50 * (timeLeft / duration);
        confetti(Object.assign({}, defaults, { particleCount, origin: { x: random(0.1, 0.3), y: Math.random() - 0.2 } }));
        confetti(Object.assign({}, defaults, { particleCount, origin: { x: random(0.7, 0.9), y: Math.random() - 0.2 } }));
    }, 250);
}
</script>

</body>
</html>