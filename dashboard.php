<?php
/**
 * dashboard.php — TABLEAU DE BORD DU PARC (étape 9)
 *
 * Un seul écran pour répondre à trois questions, dans cet ordre :
 *   1. Est-ce que tout fonctionne ?        → bandeau + pastilles + alertes
 *   2. Qu'est-ce qui ne fonctionne pas ?   → liste des machines à regarder
 *   3. Combien de parties ont été jouées ?  → compteurs du jour / semaine / total
 *
 * Choix techniques hérités des étapes précédentes :
 *   - fonctionne SANS JavaScript (rafraîchissement = formulaire, ou balise meta
 *     facultative quand on active « auto ») ;
 *   - aucune ressource externe ;
 *   - on réutilise la supervision de l'étape 4 (même cache, mêmes états, même
 *     seuil d'alerte à 3 cycles) et les compteurs de l'étape 7 : aucune règle
 *     n'est réécrite ici, donc aucun risque de divergence.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/health.php';
require_once __DIR__ . '/api/lib/stats_model.php';
require_once __DIR__ . '/api/lib/central.php';

$registry = amz_registry_load();
$auto     = amz_q('auto') === '1';                 // rafraîchissement automatique
$force    = amz_q('refresh') !== null;             // bouton ACTUALISER

/* ------------------------------------------------------------------ */
/* 1. État du parc (supervision de l'étape 4)                          */
/* ------------------------------------------------------------------ */
try {
    $health = amz_health_states($registry, [
        'force'     => $force,
        'maxAgeMs'  => $auto ? 3000 : 8000,
        'timeoutMs' => (int) ($registry['settings']['healthTimeoutMs'] ?? 2500),
    ]);
} catch (Throwable $e) {
    $health = ['ok' => false, 'checkedAt' => date('c'), 'machines' => [], 'alerts' => [],
               'summary' => ['total' => 0, 'operational' => 0, 'game-only' => 0, 'portal-only' => 0, 'down' => 0, 'disabled' => 0, 'alerts' => 0],
               'error' => $e->getMessage()];
}
$sum      = $health['summary'] ?? [];
$machines = (array) ($health['machines'] ?? []);
$alerts   = (array) ($health['alerts'] ?? []);
$total    = (int) ($sum['total'] ?? 0);
$up       = (int) ($sum['operational'] ?? 0) + (int) ($sum['game-only'] ?? 0);
$degraded = (int) ($sum['portal-only'] ?? 0);
$down     = (int) ($sum['down'] ?? 0);
$disabled = (int) ($sum['disabled'] ?? 0);
$alertCount = (int) ($sum['alerts'] ?? 0);

if ($total === 0) {
    $globalState = ['idle', 'Aucune machine au registre', 'Ajoutez votre premier jeu dans Administration.'];
} elseif ($alertCount > 0) {
    $globalState = ['err', 'Parc en alerte', $alertCount . ' machine(s) hors service depuis ' . AMZ_ALERT_AFTER . ' cycles consécutifs.'];
} elseif ($down > 0 || $degraded > 0) {
    $globalState = ['warn', 'Parc partiellement disponible', ($down + $degraded) . ' machine(s) à surveiller — le reste fonctionne.'];
} else {
    $globalState = ['ok', 'Parc opérationnel', $up . ' machine(s) sur ' . $total . ' répondent correctement.'];
}

/* ------------------------------------------------------------------ */
/* 2. Compteurs (moteur de l'étape 7, vue consolidée)                  */
/* ------------------------------------------------------------------ */
$presets = amz_stats_presets();
$weekStart = $presets['week']['from'];
$today     = date('Y-m-d');

try {
    /* Délai court : un tableau de bord doit s'afficher vite, même coordinateur éteint. */
    $cons  = amz_stats_consolidated($registry, $weekStart, $today, 1200);
    $rep   = $cons['report'] ?? amz_stats_report((array) $cons['stats'], $weekStart, $today);
    $source = $cons['source'];
    $queue  = $cons['queue'] ?? [];
    $central = $cons['central'] ?? [];
} catch (Throwable $e) {
    $rep = amz_stats_report(amz_stats_load(), $weekStart, $today);
    $source = 'local';
    $queue = ['pending' => 0];
    $central = [];
}

$todayTotal   = (int) ($rep['presets']['today']['total'] ?? 0);
$todayPlayers = (int) ($rep['presets']['today']['players'] ?? 0);
$weekPlayers  = (int) ($rep['presets']['week']['players'] ?? 0);
$weekTotal  = (int) ($rep['presets']['week']['total'] ?? 0);
$monthTotal = (int) ($rep['presets']['month']['total'] ?? 0);
$allTotal   = (int) ($rep['allTime'] ?? 0);
$todayByMachine = (array) ($rep['presets']['today']['byMachine'] ?? []);
$todayPlayersByMachine = (array) ($rep['presets']['today']['playersByMachine'] ?? []);

/* Dernières parties de ce poste (les autres machines gardent les leurs) */
$localRecent = [];
foreach (array_reverse((array) (amz_stats_load()['events'] ?? [])) as $ev) {
    if (is_array($ev) && !empty($ev['counted'])) {
        $localRecent[] = $ev;
    }
    if (count($localRecent) >= 8) {
        break;
    }
}
$machineNames = [];
foreach ((array) $registry['machines'] as $m) {
    $machineNames[(string) $m['id']] = (string) ($m['shortName'] ?? $m['name'] ?? $m['id']);
}

function amz_dash_time(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    $diff = time() - $ts;
    if ($diff < 60)    { return 'à l\'instant'; }
    if ($diff < 3600)  { return 'il y a ' . (int) floor($diff / 60) . ' min'; }
    if ($diff < 86400) { return 'il y a ' . (int) floor($diff / 3600) . ' h'; }
    return date('d/m/Y à H:i', $ts);
}

if ($auto) {
    header('Refresh: 15; url=dashboard.php?auto=1');
}

amz_page_start('Tableau de bord', 'dashboard.php', 'État du parc, alertes et parties jouées — un seul écran.');
?>

<!-- ======================= Bandeau d'état général ======================= -->
<div class="dash-hero is-<?= htmlspecialchars($globalState[0]) ?>">
  <div class="dash-hero-main">
    <span class="dash-hero-dot"></span>
    <div>
      <h2><?= htmlspecialchars($globalState[1]) ?></h2>
      <p><?= htmlspecialchars($globalState[2]) ?></p>
    </div>
  </div>
  <div class="dash-hero-meta">
    <span>sonde : <?= htmlspecialchars(amz_dash_time($health['checkedAt'] ?? null)) ?></span>
    <span><?= (int) ($health['durationMs'] ?? 0) ?> ms</span>
    <?php if (!empty($health['cached'])): ?><span class="muted">cache</span><?php endif; ?>
    <a class="btn ghost" href="dashboard.php?refresh=1<?= $auto ? '&amp;auto=1' : '' ?>">⟳ ACTUALISER</a>
    <a class="btn ghost" href="dashboard.php?<?= $auto ? '' : 'auto=1' ?>"><?= $auto ? '⏸ arrêter l\'auto (15 s)' : '▶ auto 15 s' ?></a>
  </div>
</div>

<?php if ($source !== 'central'): ?>
  <div class="banner warn">
    Compteurs <strong>locaux</strong> — le coordinateur
    <?= htmlspecialchars((string) ($central['url'] ?? '?')) ?> n'a pas répondu.
    Les parties des autres postes seront ajoutées à son retour.
    <?php if ((int) ($queue['pending'] ?? 0) > 0): ?>(<?= (int) $queue['pending'] ?> en attente de transmission.)<?php endif; ?>
  </div>
<?php endif; ?>

<!-- ======================= Compteurs ======================= -->
<div class="dash-kpis">
  <a class="dash-kpi" href="stats.php?preset=today">
    <span class="dash-kpi-label">Parties aujourd'hui</span>
    <span class="dash-kpi-value"><?= $todayTotal ?></span>
    <span class="dash-kpi-sub"><?= $todayPlayers ?> joueur<?= $todayPlayers > 1 ? 's' : '' ?> · <?= count($todayByMachine) ?> machine(s)</span>
  </a>
  <a class="dash-kpi" href="stats.php?preset=week">
    <span class="dash-kpi-label">7 derniers jours</span>
    <span class="dash-kpi-value"><?= $weekTotal ?></span>
    <span class="dash-kpi-sub"><?= $weekPlayers ?> joueurs · moyenne <?= $weekTotal > 0 ? round($weekTotal / 7, 1) : 0 ?> / jour</span>
  </a>
  <a class="dash-kpi" href="stats.php?preset=month">
    <span class="dash-kpi-label">Ce mois</span>
    <span class="dash-kpi-value"><?= $monthTotal ?></span>
    <span class="dash-kpi-sub">depuis le 1<sup>er</sup></span>
  </a>
  <a class="dash-kpi" href="stats.php?preset=all">
    <span class="dash-kpi-label">Depuis la remise à zéro</span>
    <span class="dash-kpi-value"><?= $allTotal ?></span>
    <span class="dash-kpi-sub"><?= htmlspecialchars((string) ($rep['resetAt'] ?? '') !== '' ? 'origine : ' . amz_dash_time((string) $rep['resetAt']) : 'aucune remise à zéro') ?></span>
  </a>
  <div class="dash-kpi is-static">
    <span class="dash-kpi-label">Machines joignables</span>
    <span class="dash-kpi-value"><?= $up ?><span class="dash-kpi-of">/<?= $total - $disabled ?></span></span>
    <span class="dash-kpi-sub"><?= $disabled ?> désactivée(s) au registre</span>
  </div>
</div>

<!-- ======================= Alertes ======================= -->
<?php if ($alerts !== []): ?>
  <div class="card dash-alerts">
    <div class="section-head">
      <h2>⚠ À regarder maintenant</h2>
      <span class="section-kicker"><?= count($alerts) ?> alerte(s)</span>
    </div>
    <ul class="dash-alert-list">
      <?php foreach ($alerts as $a): ?>
        <li>
          <span class="dot err"></span>
          <strong><?= htmlspecialchars((string) $a['name']) ?></strong>
          <span class="mono small"><?= htmlspecialchars((string) $a['ip']) ?></span>
          <span class="small">muette depuis <?= (int) ($a['failures'] ?? 0) ?> cycles<?= !empty($a['lastOkAt']) ? ' · dernière réponse ' . htmlspecialchars(amz_dash_time((string) $a['lastOkAt'])) : '' ?></span>
          <a class="btn ghost small" href="admin.php#m-<?= htmlspecialchars(urlencode((string) $a['id'])) ?>">Voir la fiche</a>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="section-note">
      Une machine ne passe en alerte qu'après <?= AMZ_ALERT_AFTER ?> cycles muets (soit ~30 s au cycle de 10 s) :
      un redémarrage de jeu ne déclenche donc pas de fausse alerte.
    </p>
  </div>
<?php endif; ?>

<!-- ======================= Le parc ======================= -->
<div class="section-head dash-park-head">
  <h2>Le parc</h2>
  <span class="section-kicker">cycle de supervision : <?= (int) round(((int) ($registry['settings']['monitorIntervalMs'] ?? 10000)) / 1000) ?> s</span>
</div>

<div class="dash-park">
  <?php foreach ($machines as $m):
      $state  = (string) ($m['state'] ?? 'down');
      $color  = (string) ($m['color'] ?? 'idle');
      $id     = (string) ($m['id'] ?? '');
      $played = (int) ($todayByMachine[$id] ?? 0);
      $playedPlayers = (int) ($todayPlayersByMachine[$id] ?? 0);
      $portalOn = !empty($m['portal']['reachable']);
      $gameOn   = !empty($m['electron']['reachable']);
  ?>
    <article class="dash-card state-<?= htmlspecialchars($color) ?><?= !empty($m['alert']) ? ' is-alert' : '' ?><?= empty($m['enabled']) ? ' is-off' : '' ?>">
      <header>
        <span class="dot <?= htmlspecialchars($color) ?>"></span>
        <div class="dash-card-id">
          <strong><?= htmlspecialchars((string) $m['name']) ?></strong>
          <span class="mono small"><?= htmlspecialchars((string) $m['ip']) ?></span>
        </div>
        <span class="pill <?= htmlspecialchars($color) ?>"><?= htmlspecialchars((string) ($m['label'] ?? $state)) ?></span>
      </header>

      <div class="dash-card-probes">
        <span class="dash-probe <?= $portalOn ? 'on' : 'off' ?>">
          <span class="dot <?= $portalOn ? 'ok' : 'err' ?>"></span> Portail
          <em><?= $portalOn ? (int) ($m['portal']['latencyMs'] ?? 0) . ' ms' : 'muet' ?></em>
        </span>
        <span class="dash-probe <?= $gameOn ? 'on' : 'off' ?>">
          <span class="dot <?= $gameOn ? 'ok' : 'err' ?>"></span> Jeu
          <em><?= $gameOn ? (int) ($m['electron']['latencyMs'] ?? 0) . ' ms' : 'muet' ?></em>
        </span>
      </div>

      <div class="dash-card-stats">
        <div>
          <span class="dash-mini-value"><?= $played ?></span>
          <span class="dash-mini-label">
            partie<?= $played > 1 ? 's' : '' ?> aujourd'hui<?php
              $playedPlayers = (int) ($todayPlayersByMachine[$id] ?? 0);
              if ($playedPlayers > 0): ?> · <?= $playedPlayers ?>&nbsp;joueur<?= $playedPlayers > 1 ? 's' : '' ?><?php endif; ?>
          </span>
        </div>
        <div class="right">
          <span class="dash-mini-label"><?= !empty($m['lastOkAt']) ? 'vue ' . htmlspecialchars(amz_dash_time((string) $m['lastOkAt'])) : 'jamais vue' ?></span>
          <?php if (!empty($m['alert'])): ?><span class="pill err">alerte</span><?php endif; ?>
        </div>
      </div>

      <footer class="dash-card-actions">
        <a class="btn ghost" href="<?= htmlspecialchars((string) ($m['portal']['url'] ?? '#')) ?>" target="_blank" rel="noopener">Portail ↗</a>
        <?php if (!empty($m['enabled'])): ?>
          <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode($id)) ?>">Lancer</a>
        <?php endif; ?>
        <a class="btn ghost" href="admin.php#m-<?= htmlspecialchars(urlencode($id)) ?>">Fiche</a>
      </footer>
    </article>
  <?php endforeach; ?>

  <?php if ($machines === []): ?>
    <div class="card">
      <h2>Aucune machine</h2>
      <p class="section-note">Le registre est vide. <a href="admin.php">Ajoutez un jeu</a> pour le voir apparaître ici.</p>
    </div>
  <?php endif; ?>
</div>

<!-- ======================= Activité + raccourcis ======================= -->
<div class="grid cols-2 dash-bottom">
  <div class="card">
    <div class="section-head">
      <h2>Dernières parties</h2>
      <span class="section-kicker">ce poste</span>
    </div>
    <?php if ($localRecent === []): ?>
      <p class="section-note">Aucune partie enregistrée sur ce poste pour l'instant.</p>
    <?php else: ?>
      <table class="stat-table compact">
        <thead><tr><th>Quand</th><th>Machine</th><th class="num">Joueurs</th></tr></thead>
        <tbody>
        <?php foreach ($localRecent as $ev): ?>
          <tr>
            <td class="mono small"><?= htmlspecialchars(amz_dash_time((string) ($ev['at'] ?? ''))) ?></td>
            <td><?= htmlspecialchars($machineNames[(string) ($ev['machineId'] ?? '')] ?? (string) ($ev['machineId'] ?? '?')) ?></td>
            <td class="num"><?= (int) ($ev['players'] ?? 0) > 0 ? (int) $ev['players'] : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="section-head">
      <h2>Accès rapides</h2>
      <span class="section-kicker">tout se règle ici</span>
    </div>
    <div class="dash-links">
      <a href="index.php">⌂ Portail d'accueil</a>
      <a href="stats.php">▦ Statistiques par période</a>
      <a href="admin.php">⚙ Ajouter / modifier une machine</a>
      <a href="admin.php">↺ Remettre à zéro les compteurs d'une machine</a>
      <a href="api/config-check.php" target="_blank" rel="noopener">✚ Diagnostic technique (JSON)</a>
      <a href="api/stats.php?action=diagnostics" target="_blank" rel="noopener">⇄ Coordinateur &amp; file d'attente</a>
    </div>
    <p class="section-note">
      Source des compteurs : <strong><?= $source === 'central' ? 'coordinateur' : 'ce poste' ?></strong>
      <?= $source === 'central' ? '(' . htmlspecialchars((string) ($central['url'] ?? '')) . ')' : '' ?>.
    </p>
  </div>
</div>

<?php amz_page_end(); ?>
