<?php
/**
 * evenement.php — MODE GRAND ÉVÉNEMENT (étape 13)
 *
 * Cette page répond à deux questions :
 *   1. quelles machines sont en mode événement, avec quel temps de tour ?
 *   2. quelles parties ont été jouées (l'application les enregistre, le portail
 *      les rapatrie ici) ?
 *
 * Principes habituels du portail :
 *   - fonctionne SANS JavaScript (formulaires HTML, tableaux serveur) ;
 *   - aucune ressource externe ;
 *   - la récupération est automatique à l'ouverture (au plus une fois toutes
 *     les 45 s) et peut être forcée par un bouton.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';

$registry = amz_registry_load();
$notice   = null;
$noticeType = 'ok';

/* ------------------------------------------------------------------ */
/* Récupération forcée : POST → redirect → GET                         */
/* ------------------------------------------------------------------ */
if (amz_method() === 'POST' && (string) ($_POST['action'] ?? '') === 'collect') {
    $only = trim((string) ($_POST['id'] ?? ''));
    $res  = amz_event_collect($registry, $only !== '' ? [$only] : [], true);
    $msg  = 'Parties récupérées : ' . (int) $res['added'] . ' nouvelle(s) · '
        . (int) $res['synced'] . ' machine(s) jointe(s)'
        . ((int) $res['failed'] > 0 ? ' · ' . (int) $res['failed'] . ' injoignable(s)' : '');
    header('Location: evenement.php?ok=' . rawurlencode($msg));
    exit;
}

if (amz_q('ok') !== null) {
    $notice = (string) amz_q('ok');
}

/* ------------------------------------------------------------------ */
/* Récupération automatique (au plus une fois toutes les 45 s)         */
/* ------------------------------------------------------------------ */
$sync = amz_event_collect($registry);
$report = amz_event_report($registry);

$totals   = $report['totals'];
$machines = $report['machines'];
$recent   = $report['recent'];
$eventOn  = array_values(array_filter($machines, static fn(array $r): bool => $r['eventMode']));

amz_page_start(
    'Mode grand événement',
    'evenement.php',
    "Sans saisie de noms : le nombre de joueurs se choisit au bouton de la borne, START lance la partie. Les parties jouées par l'application sont rapatriées ici."
);
?>

<?php if ($notice !== null): ?>
  <div class="banner <?= $noticeType === 'err' ? 'err' : 'ok' ?>" style="margin-bottom:16px">
    <span class="dot <?= $noticeType === 'err' ? 'err' : 'ok' ?>"></span>
    <span><?= htmlspecialchars($notice) ?></span>
  </div>
<?php endif; ?>

<!-- ================= Chiffres de l'événement ================= -->
<section class="grid cols-4" style="margin-bottom:16px">
  <div class="kpi">
    <span class="val"><?= (int) $totals['games'] ?></span>
    <span class="lab">parties enregistrées</span>
  </div>
  <div class="kpi">
    <span class="val"><?= (int) $totals['today'] ?></span>
    <span class="lab">aujourd'hui</span>
  </div>
  <div class="kpi">
    <span class="val"><?= (int) $totals['players'] ?></span>
    <span class="lab">joueurs cumulés</span>
  </div>
  <div class="kpi">
    <span class="val"><?= count($eventOn) ?></span>
    <span class="lab">machine(s) en mode événement</span>
  </div>
</section>

<!-- ================= Machines ================= -->
<section class="card event-card" style="margin-bottom:16px">
  <div class="spread">
    <h2>Machines</h2>
    <span class="small muted">
      <?php if ($report['lastSync'] !== null): ?>
        dernière récupération : <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $report['lastSync']))) ?>
      <?php else: ?>
        aucune récupération pour l'instant
      <?php endif; ?>
      <?php if (!empty($sync['skipped'])): ?>
        · <span class="muted">(récupération automatique limitée à une fois toutes les 45 s)</span>
      <?php endif; ?>
    </span>
  </div>

  <?php if ($machines === []): ?>
    <p class="small muted" style="margin-top:8px">Aucune machine dans le registre.</p>
  <?php else: ?>
    <div class="table-wrap" style="margin-top:10px">
      <table>
        <thead>
          <tr>
            <th>Machine</th>
            <th>Mode événement</th>
            <th>Tour</th>
            <th>Parties</th>
            <th>Au&shy;jourd'hui</th>
            <th>Dernière partie</th>
            <th>Synchro</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($machines as $row): ?>
            <tr>
              <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
              <td>
                <?php if ($row['eventMode']): ?>
                  <span class="pill ok">grand événement</span>
                <?php else: ?>
                  <span class="muted small">normal</span>
                <?php endif; ?>
              </td>
              <td class="mono"><?= (int) $row['turnSeconds'] ?> s</td>
              <td><?= (int) $row['games'] ?></td>
              <td><?= (int) $row['gamesToday'] ?></td>
              <td class="small">
                <?php if ($row['lastGame'] !== null): ?>
                  <span class="mono"><?= htmlspecialchars(date('d/m H:i', strtotime((string) $row['lastGame']['endedAt']))) ?></span><br>
                  <span class="muted"><?= htmlspecialchars(amz_event_game_label($row['lastGame'])) ?></span>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php if ($row['lastError'] !== null): ?>
                  <span class="pill err" title="<?= htmlspecialchars((string) $row['lastError']) ?>">injoignable</span>
                <?php elseif ($row['lastSync'] !== null): ?>
                  <span class="mono muted"><?= htmlspecialchars(date('d/m H:i', strtotime((string) $row['lastSync']))) ?></span>
                <?php else: ?>
                  <span class="muted">jamais</span>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="evenement.php" style="display:inline">
                  <input type="hidden" name="action" value="collect">
                  <input type="hidden" name="id" value="<?= htmlspecialchars($row['id']) ?>">
                  <button class="btn ghost" type="submit" style="padding:6px 10px">Récupérer</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <div class="row" style="margin-top:12px">
    <form method="post" action="evenement.php" style="display:inline">
      <input type="hidden" name="action" value="collect">
      <button class="primary" type="submit">Récupérer les parties maintenant</button>
    </form>
    <a class="btn ghost" href="admin.php">Régler le mode dans l'administration →</a>
  </div>
</section>

<!-- ================= Dernières parties ================= -->
<section class="card">
  <div class="spread">
    <h2>Dernières parties</h2>
    <span class="small muted">40 dernières · enregistrées par l'application de jeu</span>
  </div>

  <?php if ($recent === []): ?>
    <p class="small muted" style="margin-top:8px">
      Aucune partie récupérée. Elles apparaissent ici dès qu'une machine en mode
      événement a terminé une partie et que le portail l'a interrogée.
    </p>
  <?php else: ?>
    <div class="table-wrap" style="margin-top:10px">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Machine</th>
            <th>Joueurs</th>
            <th>Tour</th>
            <th>Gagnant</th>
            <th>Scores</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recent as $game): ?>
            <tr>
              <td class="small mono"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $game['endedAt']))) ?></td>
              <td class="small"><?= htmlspecialchars((string) ($game['machineName'] ?? '')) ?></td>
              <td><?= (int) ($game['nbPlayers'] ?? 0) ?></td>
              <td class="mono"><?= (int) ($game['turnSeconds'] ?? 0) ?> s</td>
              <td>
                <?php if ((string) ($game['winner'] ?? '') !== ''): ?>
                  <strong><?= htmlspecialchars((string) $game['winner']) ?></strong>
                  <span class="muted small">(<?= (int) ($game['winnerScore'] ?? 0) ?>)</span>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php foreach ((array) ($game['players'] ?? []) as $player): ?>
                  <span class="mono" style="margin-right:10px">
                    <?= htmlspecialchars((string) ($player['name'] ?? '')) ?>
                    <?= (int) ($player['total'] ?? 0) ?>
                  </span>
                <?php endforeach; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php amz_page_end(); ?>
