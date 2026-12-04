(function () {
  "use strict";

  const registry = window.AMZ_GAME_REGISTRY || [];
  const params = new URLSearchParams(window.location.search);
  const launchId = params.get("launch");

  // A portal card opens the same application on the target machine with a
  // launch parameter. That target instance forwards the user to its local
  // player-selection workflow instead of showing the portal again.
  if (launchId) {
    const selectedGame = registry.findById(launchId);
    if (!selectedGame) {
      window.location.replace("./");
      return;
    }
    const target = new URL(selectedGame.appPath + "views/nbplayers.html", window.location.origin);
    target.searchParams.set("gmname", selectedGame.title);
    window.location.replace(target.toString());
    return;
  }

  const grid = document.getElementById("machine-grid");
  const count = document.getElementById("machine-count");
  if (!grid) return;

  count.textContent = registry.length + (registry.length > 1 ? " MACHINES ENREGISTRÉES" : " MACHINE ENREGISTRÉE");

  grid.innerHTML = registry.map(function (game, index) {
    const destination = "http://" + game.ip + game.appPath + "?launch=" + encodeURIComponent(game.id);
    return `
      <a class="machine-card" href="${destination}" aria-label="Configurer ${game.name}">
        <div class="card-image-wrap">
          <img class="card-image" src="${game.image}" alt="${game.alt}" loading="lazy" />
          <span class="card-index">0${index + 1}</span>
          <span class="card-arrow" aria-hidden="true">↗</span>
          <span class="image-shade"></span>
        </div>
        <div class="card-content">
          <div class="card-label">MACHINE ARCADE</div>
          <h3>${game.name}</h3>
          <p>${game.description}</p>
          <div class="card-footer"><span class="machine-ip">${game.ip}</span><span class="configure-link">CONFIGURER <b>→</b></span></div>
        </div>
      </a>`;
  }).join("");
})();
