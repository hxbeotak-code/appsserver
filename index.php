<?php
/**
 * index.php — PORTAIL D'ACCUEIL (étape 3)
 *
 * Grille des machines générée depuis data/machines.json : ajouter une machine
 * dans le registre suffit à la voir apparaître ici, sans toucher au code.
 *
 * ?launch=<id>  → ce serveur a été appelé par un autre portail : on redirige
 *                 vers la sélection des joueurs du jeu demandé.
 * ?mode=local   → utile pour tester sur un seul PC : les cartes ouvrent le
 *                 parcours local au lieu d'appeler les autres machines.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/launch_service.php';   // registre + compteurs
require_once __DIR__ . '/api/lib/health.php';           // supervision des machines

$registry = amz_registry_load();
$machines = array_values(array_filter($registry['machines'], static fn(array $m): bool => true));
usort($machines, static fn(array $a, array $b): int => [$a['order'] ?? 99, $a['name'] ?? ''] <=> [$b['order'] ?? 99, $b['name'] ?? '']);

$launchId = amz_q('launch');
$localMode = amz_q('mode') === 'local';
$launched  = amz_q('launched');
$viewsReady = is_file(AMZ_ROOT . '/views/nbplayers.php');
// Les pages d'administration et de statistiques arrivent aux étapes 6 et 8 :
// tant qu'elles ne sont pas installées, les liens sont affichés désactivés.
$adminReady = is_file(AMZ_ROOT . '/admin.php');
$statsReady = is_file(AMZ_ROOT . '/stats.php');

/* ------------------------------------------------------------------ */
/* Arrivée depuis un autre portail : ?launch=<jeu>                     */
/* ------------------------------------------------------------------ */
if ($launchId !== null) {
    $selected = amz_find_machine($registry, $launchId);

    if ($selected === null) {
        header('Location: index.php');
        exit;
    }
    if ($viewsReady) {
        // Le jeu choisi est mémorisé par l'écran de sélection (sessionStorage "gametype")
        header('Location: views/nbplayers.php?gmname=' . rawurlencode((string) ($selected['gameTitle'] ?? $selected['id'])));
        exit;
    }

    /* Écrans de jeu absents sur ce serveur : on l'explique au lieu de boucler. */
    amz_page_start('Installation incomplète', 'index.php', '');
    ?>
    <div class="card" style="max-width:720px;margin:0 auto">
      <h2>Écrans de jeu absents de ce serveur</h2>
      <p class="small">La machine <strong><?= htmlspecialchars((string) $selected['name']) ?></strong> a bien été
        reconnue, mais le dossier <span class="mono">views/</span> (sélection des joueurs et configuration)
        n'est pas installé ici.</p>
      <p class="small muted">Copiez le dossier complet <span class="mono">appsserver</span> sur
        <span class="mono"><?= htmlspecialchars((string) $selected['ip']) ?></span>, puis rouvrez
        <span class="mono"><?= htmlspecialchars(amz_machine_public($selected, $registry)['launchUrl']) ?></span>.</p>
      <div class="row" style="margin-top:16px">
        <a class="btn primary" href="index.php">Retour au portail</a>
        <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $selected['id'])) ?>">Lancer sans les écrans</a>
      </div>
    </div>
    <?php
    amz_page_end();
    exit;
}

/* ------------------------------------------------------------------ */
/* Portail                                                             */
/* ------------------------------------------------------------------ */
$stats = amz_stats_load();
$quick = amz_stats_quick($stats);

/* Supervision : le rendu utilise le cache (15 s) pour rester rapide ; le
   rafraîchissement automatique est assuré ensuite par js/monitor.js. */
$health = amz_health_states($registry, ['maxAgeMs' => 15000, 'timeoutMs' => 1200]);
$healthById = [];
foreach ($health['machines'] as $hm) {
    $healthById[$hm['id']] = $hm;
}
$onlineCount = (int) ($health['summary']['operational'] ?? 0) + (int) ($health['summary']['game-only'] ?? 0);
$enabled = count(array_filter($machines, static fn(array $m): bool => !empty($m['enabled'])));

amz_page_start('', 'index.php', '');
?>

<div class="row" style="justify-content:flex-end;gap:8px;margin-bottom:4px">
  <button type="button" class="btn ghost" id="btn-fullscreen" title="Masque la barre d'adresse et les onglets du navigateur">
    ⛶ Plein écran
  </button>
  <a class="btn ghost" href="liaison.php" title="Vérifier la liaison entre le portail et les applications de jeu">⚡ Diagnostic de liaison</a>
</div>

<section class="hero">
  <div class="eyebrow"><span></span> ARCADE MANAGEMENT SYSTEM · RÉSEAU LOCAL</div>
  <h1>GAME <em>CONTROL</em> CENTER</h1>
  <p class="hero-copy">Sélectionnez une machine pour lancer une partie ou accéder à ses réglages.
    Chaque machine conserve son propre serveur : ce portail est identique sur les <?= count($machines) ?> postes.</p>
  <div class="hero-meta">
    <span><strong><?= $enabled ?></strong> machine<?= $enabled > 1 ? 's' : '' ?> active<?= $enabled > 1 ? 's' : '' ?></span>
    <span class="sep">·</span>
    <span><strong><?= (int) $quick['today'] ?></strong> partie<?= (int) $quick['today'] > 1 ? 's' : '' ?> aujourd'hui · <strong><?= (int) ($quick['todayPlayers'] ?? 0) ?></strong> joueur<?= (int) ($quick['todayPlayers'] ?? 0) > 1 ? 's' : '' ?></span>
    <span class="sep">·</span>
    <span><strong><?= (int) $quick['total'] ?></strong> au total</span>
    <span class="sep">·</span>
    <span data-health-online><strong><?= $onlineCount ?>/<?= (int) ($health['summary']['total'] ?? 0) ?></strong> en ligne</span>
    <span class="sep">·</span>
    <span class="small" data-health-checked>vérifié <?= htmlspecialchars(date('H:i:s', strtotime((string) $health['checkedAt']))) ?></span>
    <span class="sep">·</span>
    <span class="mono small"><?= htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost') ?></span>
  </div>
</section>

<?php if (!empty($health['alerts'])): ?>
  <div class="banner err" style="margin-bottom:18px" data-health-alerts>
    <span class="dot err"></span>
    <span><strong>Alerte :</strong>
      <?= htmlspecialchars(implode(', ', array_map(static fn(array $a): string => (string) $a['name'], $health['alerts']))) ?>
      — hors service depuis <?= AMZ_ALERT_AFTER ?> vérifications consécutives.</span>
  </div>
<?php endif; ?>

<?php if ($launched !== null): ?>
  <div class="banner ok" style="margin-bottom:18px">
    <span class="dot ok"></span>
    Partie lancée sur <strong><?= htmlspecialchars((string) (amz_find_machine($registry, $launched)['name'] ?? $launched)) ?></strong>.
    Le poste est prêt pour la partie suivante.
  </div>
<?php endif; ?>

<?php if ($localMode): ?>
  <div class="banner warn" style="margin-bottom:18px">
    <span class="dot warn"></span>
    <span><strong>Mode local</strong> — les cartes ouvrent le parcours de ce serveur au lieu d'appeler les autres PC.
      Utilisez <a href="index.php">le mode réseau</a> en exploitation.</span>
  </div>
<?php endif; ?>

<section aria-labelledby="machines-title">
  <div class="section-head">
    <div>
      <span class="section-kicker">VOTRE PARC ARCADE</span>
      <h2 id="machines-title">Machines de jeux</h2>
    </div>
    <span class="section-note">
      <?= $localMode ? 'PARCOURS LOCAL' : 'SÉLECTIONNER POUR JOUER' ?> <span>↗</span>
    </span>
  </div>

  <?php if ($machines === []): ?>
    <div class="card">
      <h2>Registre vide</h2>
      <p class="small muted">Aucune machine déclarée. Ajoutez-en une depuis l'administration (étape 6)
        ou dans <span class="mono">data/machines.json</span>.</p>
    </div>
  <?php else: ?>
    <div class="machine-grid">
      <?php foreach ($machines as $index => $m):
          $pub      = amz_machine_public($m, $registry);
          $isOn     = !empty($m['enabled']);
          /* Mode grand événement : plus d'écran de noms, le bouton prépare la
             borne (mode + temps d'un tour) et les joueurs utilisent les boutons. */
          $eventCfg = amz_event_machine($m);
          $playUrl  = $eventCfg['enabled']
              ? 'launch.php?machine=' . rawurlencode((string) $m['id']) . '&event=1'
              : ($localMode && $viewsReady
                  ? 'views/nbplayers.php?gmname=' . rawurlencode((string) ($m['gameTitle'] ?? $m['id']))
                  : $pub['launchUrl']);
          $count    = (int) ($quick['byMachine'][$m['id']] ?? 0);
      ?>
        <?php $hs = $healthById[$m['id']] ?? null; ?>
        <article class="machine-card <?= $isOn ? '' : 'is-off' ?><?= !empty($hs['alert']) ? ' is-alert' : '' ?>"
                 data-machine="<?= htmlspecialchars((string) $m['id']) ?>"
                 data-state="<?= htmlspecialchars((string) ($hs['state'] ?? 'unknown')) ?>"
                 style="--card-accent:<?= htmlspecialchars((string) ($m['color'] ?? '#2ee6a8')) ?>">
          <a class="card-media" href="<?= htmlspecialchars($playUrl) ?>" aria-label="Jouer à <?= htmlspecialchars((string) $m['name']) ?>">
            <img src="<?= htmlspecialchars((string) ($m['image'] ?? '')) ?>" alt="<?= htmlspecialchars((string) ($m['name'] ?? '')) ?>" loading="lazy">
            <span class="card-index"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span>
            <span class="card-state" data-state-label
                  title="<?= htmlspecialchars((string) ($hs['label'] ?? 'état inconnu')) ?>">
              <span class="dot <?= htmlspecialchars((string) ($hs['color'] ?? 'idle')) ?> <?= $isOn ? 'live' : '' ?>"></span>
              <span data-state-text><?= htmlspecialchars((string) ($hs['stateShort'] ?? 'non vérifiée')) ?></span>
              <?php if (!empty($hs['portal']['latencyMs']) || !empty($hs['electron']['latencyMs'])): ?>
                <span class="latency" data-state-latency>
                  <?= (int) max((int) ($hs['portal']['latencyMs'] ?? 0), (int) ($hs['electron']['latencyMs'] ?? 0)) ?> ms
                </span>
              <?php endif; ?>
            </span>
          </a>

          <div class="card-body">
            <h3><?= htmlspecialchars((string) $m['name']) ?></h3>
            <p><?= htmlspecialchars((string) ($m['description'] ?? '')) ?></p>

            <div class="card-facts">
              <span class="mono"><?= htmlspecialchars((string) $m['ip']) ?>:<?= (int) ($m['electronPort'] ?? 3000) ?></span>
              <span class="sep">·</span>
              <span><?= $count ?> partie<?= $count > 1 ? 's' : '' ?></span>
              <?php if ($eventCfg['enabled']): ?>
                <span class="sep">·</span>
                <span class="pill ok" title="Mode grand événement : nombre de joueurs au bouton, START lance">
                  événement · <?= (int) $eventCfg['turnSeconds'] ?> s
                </span>
              <?php endif; ?>
              <?php if ($hs !== null): ?>
                <span class="sep">·</span>
                <span class="small" data-state-legend title="Portail / application de jeu">
                  <span data-state-portal><?= $hs['portal']['reachable'] ? 'portail ✓' : 'portail ✕' ?></span>
                  / <span data-state-electron><?= $hs['electron']['reachable'] ? 'jeu ✓' : 'jeu ✕' ?></span>
                </span>
              <?php endif; ?>
            </div>

            <div class="card-actions">
              <a class="btn primary" href="<?= htmlspecialchars($playUrl) ?>"><?= $eventCfg['enabled'] ? '▶ Mode événement' : '▶ Jouer' ?></a>
              <?php if ($adminReady): ?>
                <a class="btn ghost" href="<?= htmlspecialchars($pub['adminUrl']) ?>">Réglages</a>
              <?php else: ?>
                <span class="btn ghost is-disabled" title="Page d'administration — étape 6">Réglages</span>
              <?php endif; ?>
              <?php if ($statsReady): ?>
                <a class="btn ghost" href="<?= htmlspecialchars($pub['statsUrl']) ?>">Stats</a>
              <?php else: ?>
                <span class="btn ghost is-disabled" title="Page de statistiques — étape 8">Stats</span>
              <?php endif; ?>
              <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $m['id'])) ?>&amp;test=1"
                 title="Vérifie que l'application de jeu répond, sans compter de partie">Test</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section style="margin-top:26px">
  <div class="card" data-health-panel>
    <div class="spread">
      <h2>Supervision du parc</h2>
      <span class="row small muted">
        <span class="dot ok live"></span>
        <span data-health-status>vérification automatique toutes les <?= (int) round(((int) ($registry['settings']['monitorIntervalMs'] ?? 10000)) / 1000) ?> s</span>
      </span>
    </div>
    <div class="grid cols-4" style="margin-top:6px">
      <div class="kpi"><span class="val" data-health-count="operational"><?= (int) ($health['summary']['operational'] ?? 0) ?></span><span class="lab">opérationnelles</span></div>
      <div class="kpi"><span class="val" data-health-count="game-only"><?= (int) ($health['summary']['game-only'] ?? 0) ?></span><span class="lab">jeu seul</span></div>
      <div class="kpi"><span class="val" data-health-count="portal-only"><?= (int) ($health['summary']['portal-only'] ?? 0) ?></span><span class="lab">portail seul</span></div>
      <div class="kpi"><span class="val" data-health-count="down"><?= (int) ($health['summary']['down'] ?? 0) ?></span><span class="lab">hors service</span></div>
    </div>
    <p class="small muted" style="margin:10px 0 0">
      Sonde&nbsp;: portail <span class="mono">api/version.php</span> + application de jeu <span class="mono">:3000/health</span>,
      en parallèle, <?= (int) ($health['timeoutMs'] ?? 2500) ?> ms max · dernière vérification
      <span data-health-checked-inline><?= htmlspecialchars(date('H:i:s', strtotime((string) $health['checkedAt']))) ?></span>
      <?= !empty($health['cached']) ? '(cache)' : '' ?>
    </p>
  </div>
</section>

<section style="margin-top:18px">
  <div class="grid cols-3">
    <div class="card">
      <h2>Règle de comptage</h2>
      <p class="small muted">Une partie est comptée quand l'application de jeu accepte la configuration
        et répond <strong>HTTP 200 ou 202</strong>. Le comptage est fait par le serveur, jamais par le navigateur.</p>
    </div>
    <div class="card">
      <h2>Ajouter une machine</h2>
      <p class="small muted">Aucune modification de code : une entrée dans
        <span class="mono">data/machines.json</span> et la carte apparaît ici.
        Le formulaire d'administration arrive à l'étape 6.</p>
    </div>
    <div class="card">
      <h2>Supervision</h2>
      <p class="small muted">L'état vert / orange / rouge de chaque poste, rafraîchi automatiquement,
        arrive à l'étape 4. Les données techniques sont déjà disponibles :
        <a href="api/registry.php" target="_blank" rel="noopener">registre JSON</a>.</p>
    </div>
  </div>
</section>

<script src="js/monitor.js"></script>
<script>
  // Plein écran : un clic, sans clavier — indispensable sur une borne d'arcade
  (function () {
    const btn = document.getElementById('btn-fullscreen');
    if (!btn) return;
    const root = document.documentElement;
    function isFull() { return document.fullscreenElement || document.webkitFullscreenElement; }
    function sync() {
      const on = !!isFull();
      btn.textContent = on ? '⛶ Quitter le plein écran' : '⛶ Plein écran';
      document.body.classList.toggle('is-fullscreen', on);
    }
    btn.addEventListener('click', function () {
      try {
        if (!isFull()) {
          const req = root.requestFullscreen || root.webkitRequestFullscreen;
          if (req) { req.call(root); } else { btn.textContent = '⛶ non disponible'; }
        } else {
          const exit = document.exitFullscreen || document.webkitExitFullscreen;
          if (exit) { exit.call(document); }
        }
      } catch (e) { btn.textContent = '⛶ non disponible'; }
    });
    document.addEventListener('fullscreenchange', sync);
    document.addEventListener('webkitfullscreenchange', sync);
  })();
</script>
<?php amz_page_end(); ?>
