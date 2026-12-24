<?php
/**
 * liaison.php — Diagnostic de liaison portail ↔ applications de jeu
 *
 * Répond à la question : « pourquoi le compteur ne bouge pas ? »
 * Pour chaque machine : les deux sondes de supervision, l'état du dernier
 * envoi de configuration, et les tentatives refusées avec leur code HTTP réel.
 *
 * ?probe=<id>  → envoie RÉELLEMENT une configuration test au jeu.
 *                À n'utiliser que si personne ne joue : cela peut démarrer
 *                une partie sur la borne.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/launch_service.php';
require_once __DIR__ . '/api/lib/health.php';

$registry = amz_registry_load();
$health   = amz_health_states($registry, ['maxAgeMs' => 3000, 'timeoutMs' => 2000]);
$stats    = amz_stats_load();
$quick    = amz_stats_quick($stats);

$healthById = [];
foreach ($health['machines'] as $hm) {
    $healthById[$hm['id']] = $hm;
}

/* Tentatives refusées, regroupées par machine (les 3 dernières) */
$attemptsByMachine = [];
foreach (array_reverse((array) $stats['attempts']) as $attempt) {
    $mid = (string) ($attempt['machineId'] ?? '');
    if (!isset($attemptsByMachine[$mid])) {
        $attemptsByMachine[$mid] = [];
    }
    if (count($attemptsByMachine[$mid]) < 3) {
        $attemptsByMachine[$mid][] = $attempt;
    }
}

/* Envoi de test réel, uniquement sur demande explicite */
$probeId = amz_q('probe');
$probeResult = null;
$probeTarget = null;
if ($probeId !== null) {
    $probeTarget = amz_find_machine($registry, $probeId);
    if ($probeTarget !== null) {
        $probeResult = amz_launch_service($registry, $probeTarget, ['test' => true, 'pseudo1' => 'TEST'], ['dryRun' => true]);
    }
}

$lastEvents = array_slice(array_reverse((array) $stats['events']), 0, 10);

amz_page_start(
    'Diagnostic de liaison',
    'liaison.php',
    'Vérifie, machine par machine, que le portail joint le PC de jeu et que la configuration est bien acceptée.'
);
?>

<?php if ($probeResult !== null): ?>
  <?php $e = $probeResult['electron']; ?>
  <div class="card" style="margin-bottom:16px;border-color:<?= $probeResult['accepted'] ? 'rgba(46,230,168,.5)' : 'rgba(255,77,94,.5)' ?>">
    <div class="spread">
      <h2>Envoi de test vers <?= htmlspecialchars((string) $probeTarget['name']) ?></h2>
      <span class="pill <?= $probeResult['accepted'] ? 'ok' : 'err' ?>">
        <span class="dot <?= $probeResult['accepted'] ? 'ok' : 'err' ?>"></span>
        <?= $probeResult['accepted'] ? 'configuration acceptée' : 'configuration refusée' ?>
      </span>
    </div>
    <div class="grid cols-3" style="margin:12px 0">
      <div><div class="small muted">Cible</div><div class="mono small"><?= htmlspecialchars((string) $probeResult['target']) ?></div></div>
      <div><div class="small muted">Code HTTP reçu</div><div class="mono small"><?= (int) $e['httpCode'] ?: 'aucun' ?></div></div>
      <div><div class="small muted">Latence</div><div class="mono small"><?= (int) $e['latencyMs'] ?> ms</div></div>
    </div>
    <p class="small"><?= htmlspecialchars((string) ($probeResult['message'] ?? '')) ?></p>
    <p class="small muted">Rien n'a été compté : c'était un test.</p>
    <?php if (!empty($e['body'])): ?>
      <div class="small muted" style="margin-top:8px">Réponse du jeu :</div>
      <pre class="json"><?= htmlspecialchars(substr((string) $e['body'], 0, 600)) ?></pre>
    <?php endif; ?>
    <?php if (!$probeResult['accepted'] && (int) $e['httpCode'] === 404): ?>
      <div class="banner warn" style="margin-top:12px">
        <span class="dot warn"></span>
        <span><strong>HTTP 404</strong> : l'application de jeu n'expose pas la route
          <span class="mono">/api/data</span>. Ajoutez-la dans le serveur Electron du jeu
          (voir <span class="mono">docs/INTEGRATION-JEU.md</span>), ou corrigez le champ
          <span class="mono">launchPath</span> de cette machine.</span>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card" style="margin-bottom:16px">
  <div class="spread">
    <h2>Compteur actuel</h2>
    <span class="small muted">Règle : une partie est comptée quand le jeu répond HTTP 200 ou 202</span>
  </div>
  <div class="grid cols-4" style="margin-top:8px">
    <div class="kpi"><span class="val"><?= (int) $quick['today'] ?></span><span class="lab">parties aujourd'hui</span></div>
    <div class="kpi"><span class="val"><?= (int) $quick['total'] ?></span><span class="lab">total du parc</span></div>
    <div class="kpi"><span class="val"><?= count((array) $stats['attempts']) ?></span><span class="lab">tentatives refusées</span></div>
    <div class="kpi"><span class="val"><?= htmlspecialchars(amz_time_short($stats['lastEventAt'] ?? null)) ?></span><span class="lab">dernière partie comptée</span></div>
  </div>
</div>

<div class="grid cols-2">
<?php foreach ($registry['machines'] as $m):
    $hs    = $healthById[$m['id']] ?? null;
    $pub   = amz_machine_public($m, $registry);
    $count = (int) ($quick['byMachine'][$m['id']] ?? 0);
    $attempts = $attemptsByMachine[$m['id']] ?? [];
?>
  <section class="card">
    <div class="spread" style="margin-bottom:10px">
      <h2 style="margin:0"><?= htmlspecialchars((string) $m['name']) ?></h2>
      <span class="pill <?= htmlspecialchars((string) ($hs['color'] ?? 'idle')) ?>">
        <span class="dot <?= htmlspecialchars((string) ($hs['color'] ?? 'idle')) ?>"></span>
        <?= htmlspecialchars((string) ($hs['label'] ?? 'non vérifiée')) ?>
      </span>
    </div>

    <div class="check-list">
      <div class="check-row <?= !empty($hs['portal']['reachable']) ? 'ok' : 'err' ?>">
        <div class="mark"><?= !empty($hs['portal']['reachable']) ? '✓' : '✕' ?></div>
        <div class="body">
          <div class="label">Portail installé et joignable</div>
          <div class="detail">GET <?= htmlspecialchars($pub['serverProbeUrl']) ?> → <?= (int) ($hs['portal']['httpCode'] ?? 0) ?> · <?= (int) ($hs['portal']['latencyMs'] ?? 0) ?> ms</div>
        </div>
      </div>

      <div class="check-row <?= !empty($hs['electron']['reachable']) ? 'ok' : 'warn' ?>">
        <div class="mark"><?= !empty($hs['electron']['reachable']) ? '✓' : '!' ?></div>
        <div class="body">
          <div class="label">Application de jeu : sonde /health</div>
          <div class="detail">GET <?= htmlspecialchars((string) $pub['electronUrl']) ?> → <?= (int) ($hs['electron']['httpCode'] ?? 0) ?>
            <?php if (!empty($hs['electron']['reachable'])): ?>
              <?php if (!empty($hs['electron']['version'])): ?>· version <?= htmlspecialchars((string) $hs['electron']['version']) ?><?php endif; ?>
            <?php else: ?>
              · pas de route /health (étape 5) — <strong>le comptage n'en dépend pas</strong>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="check-row <?= $count > 0 ? 'ok' : '' ?>">
        <div class="mark">Σ</div>
        <div class="body">
          <div class="label"><?= $count ?> partie<?= $count > 1 ? 's' : '' ?> comptée<?= $count > 1 ? 's' : '' ?> sur cette machine</div>
          <div class="detail">Cible de lancement : <?= htmlspecialchars((string) $pub['launchEndpoint']) ?></div>
        </div>
      </div>

      <?php foreach ($attempts as $a): ?>
        <div class="check-row err">
          <div class="mark">✕</div>
          <div class="body">
            <div class="label">Refusé — HTTP <?= (int) ($a['httpCode'] ?? 0) ?: 'aucune réponse' ?> (<?= htmlspecialchars(amz_time_short($a['at'] ?? null)) ?>)</div>
            <div class="detail"><?= htmlspecialchars((string) ($a['error'] ?? $a['body'] ?? '')) ?: 'sans détail' ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="row" style="margin-top:14px">
      <a class="btn" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $m['id'])) ?>">Lancer une partie</a>
      <a class="btn ghost" href="liaison.php?probe=<?= htmlspecialchars(urlencode((string) $m['id'])) ?>"
         onclick="return confirm('Envoyer une configuration test au jeu ?\n\nCela peut démarrer une partie sur la borne. À ne faire que si personne ne joue.');">
        Tester l'envoi
      </a>
    </div>
    <p class="small muted" style="margin:8px 0 0">« Tester l'envoi » écrit réellement sur le PC de jeu, mais ne compte rien.</p>
  </section>
<?php endforeach; ?>
</div>

<section class="card" style="margin-top:16px">
  <h2>Derniers lancements comptés</h2>
  <?php if ($lastEvents === []): ?>
    <p class="small muted">Aucune partie comptée pour l'instant. C'est normal si les parties n'ont pas encore été
      lancées <strong>depuis le portail</strong> : démarrer l'application de jeu directement sur le PC ne compte pas.</p>
  <?php else: ?>
    <div class="check-list">
      <?php foreach ($lastEvents as $ev): ?>
        <div class="check-row ok">
          <div class="mark">●</div>
          <div class="body">
            <div class="label"><?= htmlspecialchars((string) ($ev['name'] ?? $ev['machineId'])) ?> — HTTP <?= (int) ($ev['httpCode'] ?? 0) ?></div>
            <div class="detail"><?= htmlspecialchars(amz_time_short($ev['at'] ?? null)) ?> · <?= (int) ($ev['players'] ?? 0) ?> joueur(s) · <?= (int) ($ev['duration'] ?? 0) ?> min · <?= (int) ($ev['latencyMs'] ?? 0) ?> ms</div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:16px">
  <h2>Pourquoi le compteur ne bouge pas ?</h2>
  <div class="check-list">
    <div class="check-row warn">
      <div class="mark">1</div>
      <div class="body">
        <div class="label">Le jeu a été démarré directement sur le PC</div>
        <div class="detail">Seules les parties envoyées par le portail sont comptées. Ouvrir l'application Electron à la main ne compte rien — c'est volontaire : cela éviterait de compter les tests, les redémarrages et les parties d'entretien.</div>
      </div>
    </div>
    <div class="check-row warn">
      <div class="mark">2</div>
      <div class="body">
        <div class="label">Le jeu n'a pas répondu 200 ou 202</div>
        <div class="detail">S'il répond 404 (route absente), 500 (erreur interne) ou ne répond pas, la partie est refusée : elle apparaît ci-dessus en rouge, mais n'entre pas dans le compteur.</div>
      </div>
    </div>
    <div class="check-row warn">
      <div class="mark">3</div>
      <div class="body">
        <div class="label">La page de statistiques n'existe pas encore</div>
        <div class="detail">Les compteurs sont déjà enregistrés, mais l'écran détaillé (périodes, par machine, réinitialisation) est livré à l'étape 8. En attendant : ce tableau, les cartes du portail et <span class="mono">GET /api/launch.php</span>.</div>
      </div>
    </div>
  </div>
</section>

<?php amz_page_end(); ?>
