<?php
/**
 * stats.php — STATISTIQUES DES PARTIES (étape 8)
 *
 * Page « parties jouées sur une période » : totaux, aujourd'hui, semaine, mois,
 * tout, détail par machine, série quotidienne, heures de pointe, historique.
 *
 * Principes repris des étapes précédentes :
 *   - la page fonctionne SANS JavaScript : filtres = liens et formulaires HTML,
 *     ACTUALISER = simple rechargement, graphiques = barres en CSS pur ;
 *   - aucune ressource externe (les postes d'arcade n'ont pas Internet) ;
 *   - les compteurs officiels viennent du serveur (jamais du navigateur) ;
 *   - RÉINITIALISER est protégé ET confirmé par le mot de passe (D20) ;
 *     la réinitialisation reste non destructive (l'historique est conservé).
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/stats_model.php';
require_once __DIR__ . '/api/lib/central.php';

/* ------------------------------------------------------------------ */
/* Réinitialisation : POST → redirect → GET                            */
/* ------------------------------------------------------------------ */
$registry = amz_registry_load();
$notice   = null;
$noticeType = 'ok';

if (amz_method() === 'POST' && (string) ($_POST['action'] ?? '') === 'reset') {
    if (!amz_auth_is_admin()) {
        $notice = 'Session administrateur requise : connectez-vous avant de réinitialiser.';
        $noticeType = 'err';
    } elseif (empty($_POST['confirm'])) {
        $notice = 'Cochez la case de confirmation avant de réinitialiser.';
        $noticeType = 'err';
    } elseif (!amz_auth_check_password((string) ($_POST['password'] ?? ''))) {
        $notice = 'Mot de passe incorrect — réinitialisation refusée.';
        $noticeType = 'err';
    } else {
        amz_stats_reset('admin', trim((string) ($_POST['note'] ?? '')));
        @unlink(JsonStore::path('health-cache.json'));
        header('Location: stats.php?reset=1&preset=' . urlencode((string) ($_POST['preset'] ?? 'week')));
        exit;
    }
}
if (amz_q('reset') !== null) {
    $notice = 'Compteurs remis à zéro. L\'historique des parties est conservé.';
}

/* ------------------------------------------------------------------ */
/* Période demandée                                                    */
/* ------------------------------------------------------------------ */
function amz_stats_clean_date(?string $value): ?string
{
    if ($value === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $ts = strtotime($value);
    return ($ts === false || date('Y-m-d', $ts) !== $value) ? null : $value;
}

$presets   = amz_stats_presets();
$presetKey = (string) (amz_q('preset') ?? '');
$fromQ     = amz_stats_clean_date(amz_q('from'));
$toQ       = amz_stats_clean_date(amz_q('to'));

if (!isset($presets[$presetKey])) {
    $presetKey = ($fromQ !== null || $toQ !== null) ? 'custom' : 'week';
}
if ($presetKey === 'custom') {
    $from = $fromQ ?? $presets['week']['from'];
    $to   = $toQ   ?? $presets['week']['to'];
} else {
    $from = $presets[$presetKey]['from'];
    $to   = $presets[$presetKey]['to'];
}
if (strtotime($from) > strtotime($to)) {
    [$from, $to] = [$to, $from];
}

/* Vidage opportuniste de la file locale (jamais bloquant) */
try {
    amz_queue_flush($registry);
} catch (Throwable) {
    // la file sera retentée plus tard
}

$consolidated = amz_stats_consolidated($registry, $from, $to);
$report  = $consolidated['report'] ?? amz_stats_report((array) $consolidated['stats'], $from, $to);
$source  = $consolidated['source'];                 // central | local
$central = $consolidated['central'] ?? [];
$queue   = $consolidated['queue']   ?? [];
$centralError = $consolidated['error'] ?? null;

/* Noms « parlants » des machines, tirés du registre */
$machineNames = [];
foreach ((array) $registry['machines'] as $m) {
    $machineNames[(string) $m['id']] = [
        'name'  => (string) ($m['shortName'] ?? $m['name'] ?? $m['id']),
        'color' => (string) ($m['color'] ?? '#7c9dff'),
        'image' => (string) ($m['image'] ?? ''),
    ];
}

/* Historique local des dernières parties (le serveur seul peut le dire) */
$localStats = amz_stats_load();
$recentEvents = [];
foreach (array_reverse((array) ($localStats['events'] ?? [])) as $ev) {
    if (!is_array($ev) || !empty($ev['counted']) && $ev['counted'] === false) {
        continue;
    }
    $at = substr((string) ($ev['at'] ?? ''), 0, 10);
    if ($at < $from || $at > $to) {
        continue;
    }
    $recentEvents[] = $ev;
    if (count($recentEvents) >= 15) {
        break;
    }
}

/* Helpers d'affichage */
$jours  = [1 => 'lun', 2 => 'mar', 3 => 'mer', 4 => 'jeu', 5 => 'ven', 6 => 'sam', 7 => 'dim'];
$mois   = [1 => 'janv', 'févr', 'mars', 'avr', 'mai', 'juin', 'juil', 'août', 'sept', 'oct', 'nov', 'déc'];

function amz_stat_label_day(string $date): string
{
    $ts = strtotime($date);
    return $ts === false ? $date : date('d/m', $ts);
}
function amz_stat_fr_datetime(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts === false ? $iso : date('d/m/Y à H:i', $ts);
}
function amz_stat_pct(int $part, int $total): string
{
    return $total > 0 ? number_format(100 * $part / $total, 0, ',', ' ') . ' %' : '0 %';
}

$series = (array) ($report['series'] ?? []);
$hours  = (array) ($report['hours'] ?? array_fill(0, 24, 0));
$maxDay = 0;
foreach ($series as $p) {
    $maxDay = max($maxDay, (int) $p['total']);
}
$maxHour = max(1, ...array_map('intval', array_values($hours) ?: [0]));
$totalRange = (int) ($report['total'] ?? 0);

/* Ne pas dessiner 400 barres : au-delà de 62 jours on regroupe par semaine */
$byWeek = (int) ($report['range']['days'] ?? 0) > 62;
$bars = [];
if ($byWeek) {
    foreach ($series as $point) {
        $ts = strtotime((string) $point['date']);
        $key = date('o-\WW', $ts ?: time());
        if (!isset($bars[$key])) {
            $bars[$key] = ['date' => (string) $point['date'], 'label' => 'sem. ' . date('W', $ts ?: time()), 'total' => 0, 'players' => 0];
        }
        $bars[$key]['total'] += (int) $point['total'];
        $bars[$key]['players'] += (int) ($point['players'] ?? 0);
    }
    $bars = array_values($bars);
} else {
    foreach ($series as $point) {
        $bars[] = [
            'date'    => (string) $point['date'],
            'label'   => amz_stat_label_day((string) $point['date']),
            'total'   => (int) $point['total'],
            'players' => (int) ($point['players'] ?? 0),
        ];
    }
}
$maxBar = 0;
foreach ($bars as $b) {
    $maxBar = max($maxBar, (int) $b['total']);
}
$maxBar = max(1, $maxBar);

amz_page_start('Statistiques', 'stats.php', 'Parties réellement lancées sur le parc — compteurs tenus par le serveur.');
?>

<?php if ($notice !== null): ?>
  <div class="banner <?= htmlspecialchars($noticeType) ?>"><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<!-- ============================ Source des données ============================ -->
<?php if ($source === 'central'): ?>
  <div class="banner ok">
    <strong>Données consolidées</strong> — lues sur le coordinateur
    <?= htmlspecialchars((string) ($central['url'] ?? '')) ?>.
    <?php if ((int) ($queue['pending'] ?? 0) > 0): ?>
      <?= (int) $queue['pending'] ?> partie(s) de ce poste encore en attente d'envoi.
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="banner warn">
    <strong>Données locales</strong> — le coordinateur
    <?= htmlspecialchars((string) ($central['url'] ?? '?')) ?> n'a pas répondu<?= $centralError ? ' (' . htmlspecialchars((string) $centralError) . ')' : '' ?>.
    Les parties de cet écran sont exactes, mais celles des autres machines peuvent manquer :
    elles seront ajoutées automatiquement au retour du coordinateur.
    <?php if ((int) ($queue['pending'] ?? 0) > 0): ?>
      <br>File d'attente : <strong><?= (int) $queue['pending'] ?></strong> partie(s) à transmettre.
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- ============================ Indicateurs ============================ -->
<div class="stat-kpis">
  <?php
  $kpiMeta = [
      'today' => ['label' => 'Aujourd\'hui', 'icon' => '☀'],
      'week'  => ['label' => '7 derniers jours', 'icon' => '7'],
      'month' => ['label' => 'Ce mois', 'icon' => '▦'],
      'all'   => ['label' => 'Tout', 'icon' => 'Σ'],
  ];
  foreach ($kpiMeta as $key => $meta):
      $p = (array) ($report['presets'][$key] ?? []);
      $t = (int) ($p['total'] ?? 0);
  ?>
    <a class="stat-kpi" href="stats.php?preset=<?= urlencode($key) ?>">
      <span class="stat-kpi-icon"><?= htmlspecialchars($meta['icon']) ?></span>
      <span class="stat-kpi-value"><?= $t ?></span>
      <span class="stat-kpi-label"><?= htmlspecialchars($meta['label']) ?></span>
      <span class="stat-kpi-sub"><?= (int) ($p['players'] ?? 0) ?> joueur<?= (int) ($p['players'] ?? 0) > 1 ? 's' : '' ?></span>
      <span class="stat-kpi-sub muted"><?= $key === 'all'
          ? 'depuis la remise à zéro'
          : htmlspecialchars(amz_stat_label_day((string) $p['from']) . ' → ' . amz_stat_label_day((string) $p['to'])) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<!-- ============================ Période ============================ -->
<div class="card stat-filter">
  <div class="stat-filter-row">
    <span class="eyebrow">Période affichée</span>
    <div class="stat-presets">
      <?php foreach (['today' => 'Aujourd\'hui', 'week' => '7 derniers jours', 'month' => 'Ce mois', 'all' => 'Tout'] as $key => $label): ?>
        <a href="stats.php?preset=<?= urlencode($key) ?>" class="stat-preset <?= $presetKey === $key ? 'is-on' : '' ?>"><?= htmlspecialchars($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <form class="stat-dates" method="get" action="stats.php">
    <input type="hidden" name="preset" value="custom">
    <label for="from">du</label>
    <input type="date" id="from" name="from" value="<?= htmlspecialchars($from) ?>" max="<?= htmlspecialchars(date('Y-m-d')) ?>">
    <label for="to">au</label>
    <input type="date" id="to" name="to" value="<?= htmlspecialchars($to) ?>" max="<?= htmlspecialchars(date('Y-m-d')) ?>">
    <button type="submit" class="btn btn-refresh">⟳ ACTUALISER</button>
    <span class="muted small"><?= (int) ($report['range']['days'] ?? 0) ?> jour(s) ·
      dernière partie : <?= htmlspecialchars(amz_stat_fr_datetime($report['lastEventAt'] ?? null)) ?></span>
  </form>

  <div class="stat-actions">
    <a class="btn ghost" href="api/stats.php?action=export&amp;format=csv&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>">⭳ Export CSV (Excel)</a>
    <a class="btn ghost" href="api/stats.php?action=export&amp;format=json&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>">⭳ Export JSON</a>
    <span class="stat-range-total">
      <?= $totalRange ?> partie<?= $totalRange > 1 ? 's' : '' ?> ·
      <strong><?= (int) ($report['players'] ?? 0) ?></strong> joueur<?= (int) ($report['players'] ?? 0) > 1 ? 's' : '' ?>
      · <?= number_format((float) ($report['avgPlayers'] ?? 0), 2, ',', ' ') ?> joueur(s)/partie
    </span>
  </div>
</div>

<!-- ============================ Graphiques ============================ -->
<div class="grid cols-2 stat-charts">
  <div class="card">
    <div class="section-head">
      <h2>Parties par <?= $byWeek ? 'semaine' : 'jour' ?></h2>
      <span class="section-kicker"><?= count($bars) ?> point(s)</span>
    </div>
    <?php if ($totalRange === 0): ?>
      <p class="section-note">Aucune partie comptée sur cette période.</p>
    <?php else: ?>
      <div class="bars">
        <?php foreach ($bars as $b): $h = (int) round(100 * (int) $b['total'] / $maxBar); ?>
          <div class="bar-col" title="<?= htmlspecialchars($b['label'] . ' : ' . (int) $b['total'] . ' partie(s) · ' . (int) ($b['players'] ?? 0) . ' joueur(s)') ?>">
            <span class="bar-val"><?= (int) $b['total'] > 0 ? (int) $b['total'] : '' ?></span>
            <div class="bar-track"><div class="bar-fill" style="height:<?= max(2, $h) ?>%"></div></div>
            <span class="bar-label"><?= htmlspecialchars($b['label']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="section-head">
      <h2>Heures de pointe</h2>
      <span class="section-kicker">0 h → 23 h</span>
    </div>
    <?php if ($totalRange === 0): ?>
      <p class="section-note">Rien à afficher pour l'instant.</p>
    <?php else: ?>
      <div class="hours">
        <?php for ($h = 0; $h < 24; $h++): $v = (int) ($hours[$h] ?? 0); $pct = (int) round(100 * $v / $maxHour); ?>
          <div class="hour-col" title="<?= sprintf('%02d h', $h) ?> : <?= $v ?> partie(s) · <?= (int) ($report['hoursPlayers'][$h] ?? 0) ?> joueur(s)">
            <div class="hour-track"><div class="hour-fill<?= $v === 0 ? ' is-empty' : '' ?>" style="height:<?= max(2, $pct) ?>%"></div></div>
            <span class="hour-label"><?= $h % 3 === 0 ? $h : '' ?></span>
          </div>
        <?php endfor; ?>
      </div>
      <p class="section-note">
        Pic à <?= (int) array_search($maxHour, array_map('intval', $hours), true) ?> h
        (<?= $maxHour ?> partie<?= $maxHour > 1 ? 's' : '' ?>).
      </p>
    <?php endif; ?>
  </div>
</div>

<!-- ============================ Par machine ============================ -->
<div class="card">
  <div class="section-head">
    <h2>Détail par machine</h2>
    <span class="section-kicker"><?= count((array) ($report['machines'] ?? [])) ?> machine(s) ayant compté</span>
  </div>
  <?php if (empty($report['machines'])): ?>
    <p class="section-note">Aucune partie enregistrée sur cette période.</p>
  <?php else: ?>
    <table class="stat-table">
      <thead>
        <tr><th>Machine</th><th class="num">Parties</th><th class="num">Joueurs</th><th class="num">Joueurs / partie</th><th>Part du total</th></tr>
      </thead>
      <tbody>
      <?php foreach ((array) $report['machines'] as $row):
          $mid = (string) $row['machineId'];
          $count = (int) $row['total'];
          $meta = $machineNames[$mid] ?? ['name' => $mid, 'color' => '#7c9dff', 'image' => ''];
          $pct = $totalRange > 0 ? (int) round(100 * $count / $totalRange) : 0;
      ?>
        <tr>
          <td>
            <span class="stat-machine">
              <?php if ($meta['image'] !== '' && is_file(AMZ_ROOT . '/' . $meta['image'])): ?>
                <img src="<?= htmlspecialchars($meta['image']) ?>" alt="">
              <?php else: ?>
                <span class="stat-machine-dot" style="background:<?= htmlspecialchars($meta['color']) ?>"></span>
              <?php endif; ?>
              <span><?= htmlspecialchars($meta['name']) ?><?= $meta['name'] === $mid ? '' : ' <span class="muted small">(' . htmlspecialchars($mid) . ')</span>' ?></span>
            </span>
          </td>
          <td class="num"><strong><?= $count ?></strong></td>
          <td class="num"><strong><?= (int) ($row['players'] ?? 0) ?></strong></td>
          <td class="num small"><?= number_format((float) ($row['avgPlayers'] ?? 0), 2, ',', ' ') ?></td>
          <td>
            <span class="stat-bar"><span style="width:<?= max(2, $pct) ?>%;background:<?= htmlspecialchars($meta['color']) ?>"></span></span>
            <span class="muted small"><?= amz_stat_pct($count, $totalRange) ?></span>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <th>Total période</th>
          <th class="num"><?= $totalRange ?></th>
          <th class="num"><?= (int) ($report['players'] ?? 0) ?></th>
          <th class="num"><?= number_format((float) ($report['avgPlayers'] ?? 0), 2, ',', ' ') ?></th>
          <th></th>
        </tr>
      </tfoot>
    </table>
  <?php endif; ?>
</div>

<!-- ============================ Historique ============================ -->
<div class="grid cols-2">
  <div class="card">
    <div class="section-head">
      <h2>Dernières parties</h2>
      <span class="section-kicker">enregistrées sur ce poste</span>
    </div>
    <?php if ($recentEvents === []): ?>
      <p class="section-note">Aucune partie récente sur ce poste pour la période.
        <?php if ($source === 'central'): ?>Le décompte consolidé, lui, reste celui affiché ci-dessus.<?php endif; ?>
      </p>
    <?php else: ?>
      <table class="stat-table compact">
        <thead><tr><th>Quand</th><th>Machine</th><th class="num">Joueurs</th><th class="num">Durée</th></tr></thead>
        <tbody>
        <?php foreach ($recentEvents as $ev):
            $mid = (string) ($ev['machineId'] ?? $ev['machine'] ?? '?');
            $meta = $machineNames[$mid] ?? ['name' => $mid];
            $players  = (int) ($ev['players'] ?? 0);
            $duration = (int) ($ev['duration'] ?? 0);
        ?>
          <tr>
            <td class="mono small"><?= htmlspecialchars(amz_stat_fr_datetime((string) ($ev['at'] ?? ''))) ?></td>
            <td><?= htmlspecialchars($meta['name']) ?></td>
            <td class="num"><?= $players > 0 ? $players : '<span class="muted">—</span>' ?></td>
            <td class="num small"><?= $duration > 0 ? $duration . ' s' : '<span class="muted">—</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="section-head">
      <h2>Remises à zéro</h2>
      <span class="section-kicker">journal conservé</span>
    </div>
    <div class="resets-meta">
      <span><strong><?= (int) ($report['allTime'] ?? 0) ?></strong> partie(s) · <strong><?= (int) ($report['allPlayers'] ?? 0) ?></strong> joueur(s) comptés depuis l'origine</span>
      <span class="muted">origine des compteurs : <?= htmlspecialchars(amz_stat_fr_datetime($report['resetAt'] ?? null)) ?></span>
    </div>
    <?php if (empty($report['resets'])): ?>
      <p class="section-note">Aucune réinitialisation depuis l'installation.</p>
    <?php else: ?>
      <table class="stat-table compact">
        <thead><tr><th>Quand</th><th>Portée</th><th class="num">Total avant</th><th>Note</th></tr></thead>
        <tbody>
        <?php foreach ((array) $report['resets'] as $r): ?>
          <tr>
            <td class="mono small"><?= htmlspecialchars(amz_stat_fr_datetime((string) ($r['at'] ?? ''))) ?></td>
            <td class="small"><?= ($r['scope'] ?? 'global') === 'machine'
                ? 'machine : ' . htmlspecialchars((string) ($r['machineName'] ?? $r['machineId'] ?? '?'))
                : 'tout le parc' ?></td>
            <td class="num"><?= (int) ($r['totalAtReset'] ?? 0) ?><?= ($r['scope'] ?? 'global') === 'machine' && isset($r['playersAtReset']) ? '<br><span class="muted small">' . (int) $r['playersAtReset'] . ' joueur(s)</span>' : '' ?></td>
            <td class="small"><?= ($r['note'] ?? '') !== '' ? htmlspecialchars((string) $r['note']) : '<span class="muted">—</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- ============================ Réinitialisation ============================ -->
<div class="card stat-reset<?= amz_auth_is_admin() ? '' : ' is-locked' ?>">
  <div class="section-head">
    <h2>RÉINITIALISER les compteurs</h2>
    <span class="section-kicker">non destructif</span>
  </div>
  <p class="section-note">
    Les compteurs repartent de zéro à partir de maintenant. <strong>Aucune partie n'est supprimée</strong> :
    l'historique complet reste disponible pour les exports et le tableau de bord,
    et l'opération est inscrite au journal ci-dessus.
  </p>

  <?php if (!amz_auth_is_admin()): ?>
    <p class="section-note">Cette action demande une session administrateur.</p>
    <a class="btn" href="login.php?redirect=stats.php">Se connecter</a>
  <?php else: ?>
    <form method="post" action="stats.php" class="stat-reset-form">
      <input type="hidden" name="action" value="reset">
      <input type="hidden" name="preset" value="<?= htmlspecialchars($presetKey) ?>">
      <label for="reset-password">Mot de passe administrateur</label>
      <input type="password" id="reset-password" name="password" required autocomplete="current-password" placeholder="••••••••">
      <label for="reset-note">Note (facultative)</label>
      <input type="text" id="reset-note" name="note" maxlength="120" placeholder="ex. fin de mois, tournoi…">
      <label class="stat-check">
        <input type="checkbox" name="confirm" value="1" required>
        <span>Je confirme la remise à zéro des compteurs (<?= $totalRange ?> partie<?= $totalRange > 1 ? 's' : '' ?> sur la période affichée, <?= (int) ($report['allTime'] ?? 0) ?> au total).</span>
      </label>
      <button type="submit" class="btn btn-danger">RÉINITIALISER</button>
    </form>
  <?php endif; ?>
</div>

<?php amz_page_end(); ?>
