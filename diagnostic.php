<?php
/**
 * diagnostic.php — Vérification d'installation (étape 2)
 *
 * Page intégralement rendue par PHP : elle fonctionne même si le navigateur
 * bloque JavaScript ou si le réseau filtre les requêtes XHR (postes d'arcade
 * verrouillés, aperçus en cadre isolé, navigateurs anciens).
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/diagnostics.php';

$diag     = amz_run_diagnostics();
$summary  = $diag['summary'];
$isAdmin  = amz_auth_is_admin();
$auth     = amz_auth_status();
$registry = amz_registry_load();
$version  = amz_probe_self('/api/version.php');

amz_page_start(
    'Diagnostic du serveur',
    'diagnostic.php',
    'Contrôle du socle : PHP, droits d\'écriture, registre des machines, protection de l\'administration.'
);
?>

<div class="grid cols-3" style="margin-bottom:16px">
  <div class="card">
    <h2>Serveur</h2>
    <div class="kpi"><span class="val">v<?= htmlspecialchars(AMZ_VERSION) ?></span><span class="lab">version du portail</span></div>
    <div class="hr"></div>
    <div class="small muted mono"><?= htmlspecialchars(amz_server_base()) ?></div>
    <div class="small muted mono">PHP <?= htmlspecialchars(PHP_VERSION) ?> · <?= htmlspecialchars(date_default_timezone_get()) ?></div>
  </div>
  <div class="card">
    <h2>Registre</h2>
    <div class="kpi"><span class="val"><?= count($registry['machines']) ?></span><span class="lab">machines déclarées</span></div>
    <div class="hr"></div>
    <div class="small muted">Mise à jour : <?= htmlspecialchars($registry['updatedAt'] ? date('d/m/Y H:i', strtotime((string) $registry['updatedAt'])) : '—') ?></div>
    <div class="small muted mono"><?= htmlspecialchars((string) ($registry['central']['baseUrl'] ?? '')) ?></div>
  </div>
  <div class="card">
    <h2>Contrôles</h2>
    <div class="kpi"><span class="val"><?= (int) $summary['passed'] ?>/<?= (int) $summary['total'] ?></span><span class="lab">tests réussis</span></div>
    <div class="hr"></div>
    <div class="row">
      <?php if ($summary['failed'] === 0): ?>
        <span class="pill ok"><span class="dot ok"></span> installation valide</span>
      <?php else: ?>
        <span class="pill err"><span class="dot err"></span> <?= (int) $summary['failed'] ?> problème(s)</span>
      <?php endif; ?>
      <?php if ($summary['warnings'] > 0): ?>
        <span class="pill warn"><?= (int) $summary['warnings'] ?> avertissement(s)</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="grid cols-2">
  <section class="card">
    <div class="spread">
      <h2>Vérifications d'installation</h2>
      <a class="btn ghost" href="diagnostic.php">↻ Relancer l'analyse</a>
    </div>
    <div class="check-list">
      <?php foreach ($diag['checks'] as $c):
          $cls  = $c['ok'] ? 'ok' : ($c['level'] === 'warn' ? 'warn' : 'err');
          $mark = $c['ok'] ? '✓' : ($c['level'] === 'warn' ? '!' : '✕');
      ?>
        <div class="check-row <?= $cls ?>">
          <div class="mark"><?= $mark ?></div>
          <div class="body">
            <div class="label"><?= htmlspecialchars($c['label']) ?></div>
            <?php if ($c['detail'] !== ''): ?><div class="detail"><?= htmlspecialchars($c['detail']) ?></div><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="small muted" style="margin:14px 0 0">
      JSON équivalent : <a href="api/config-check.php" target="_blank" rel="noopener">api/config-check.php</a>
    </p>
  </section>

  <section>
    <section class="card">
      <h2>Administration</h2>
      <?php if ($isAdmin): ?>
        <div class="row" style="margin-bottom:12px">
          <span class="pill ok"><span class="dot ok"></span> connecté</span>
          <?php if (!empty($auth['mustChange'])): ?>
            <span class="pill warn">mot de passe par défaut</span>
          <?php endif; ?>
        </div>
        <p class="small muted">Session ouverte : les modifications du registre sont autorisées sur ce navigateur.</p>
        <div class="row" style="margin-top:12px">
          <a class="btn ghost" href="login.php?action=logout&amp;redirect=diagnostic.php">Se déconnecter</a>
        </div>
      <?php else: ?>
        <div class="row" style="margin-bottom:12px">
          <span class="pill err"><span class="dot err"></span> non connecté</span>
          <?php if (!empty($auth['mustChange'])): ?>
            <span class="pill warn">mot de passe initial : <?= htmlspecialchars($auth['defaultPassword']) ?></span>
          <?php endif; ?>
        </div>
        <form method="post" action="login.php" style="display:flex;flex-direction:column;gap:12px">
          <input type="hidden" name="redirect" value="diagnostic.php">
          <label class="field">Mot de passe administrateur
            <input type="password" name="password" required autocomplete="current-password" placeholder="amz2026 par défaut">
          </label>
          <div class="row">
            <button class="primary" type="submit">Se connecter</button>
            <span class="small muted">Protège l'ajout, la modification et la réinitialisation.</span>
          </div>
        </form>
      <?php endif; ?>
      <p class="small muted" style="margin:14px 0 0">
        La consultation du portail, de l'état des machines et des statistiques reste libre, sans mot de passe.
      </p>
    </section>

    <section class="card" style="margin-top:16px">
      <div class="spread">
        <h2>Machines du registre</h2>
        <a class="small" href="api/registry.php" target="_blank" rel="noopener">JSON brut ↗</a>
      </div>
      <?php if (empty($registry['machines'])): ?>
        <p class="muted small">Registre vide : ajoutez une machine depuis l'administration (étape 6).</p>
      <?php else: ?>
        <div class="check-list">
          <?php foreach ($registry['machines'] as $m):
              $pub = amz_machine_public($m, $registry);
          ?>
            <div class="check-row <?= !empty($m['enabled']) ? '' : 'err' ?>">
              <?php if (!empty($m['image'])): ?>
                <img src="<?= htmlspecialchars((string) $m['image']) ?>" alt=""
                     style="width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid var(--line);flex:0 0 44px">
              <?php else: ?>
                <div class="mark" style="color:<?= htmlspecialchars($m['color']) ?>">●</div>
              <?php endif; ?>
              <div class="body">
                <div class="label">
                  <?= htmlspecialchars($m['name']) ?>
                  <span class="small muted">· <?= htmlspecialchars($m['ip']) ?></span>
                </div>
                <div class="detail"><?= htmlspecialchars($pub['launchUrl']) ?></div>
                <div class="detail">Electron → <?= htmlspecialchars($pub['electronUrl']) ?></div>
              </div>
              <span class="pill <?= $pub['isCentral'] ? 'ok' : 'idle' ?>"><?= $pub['isCentral'] ? 'coordinateur' : (!empty($m['enabled']) ? 'membre' : 'désactivée') ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </section>
</div>

<details class="card" style="margin-top:16px">
  <summary style="cursor:pointer;color:var(--txt-2);font-size:13px">Détail technique (JSON de /api/config-check.php)</summary>
  <pre class="json" style="margin-top:12px"><?= htmlspecialchars((string) json_encode([
      'ok'        => $summary['failed'] === 0,
      'summary'   => $summary,
      'checks'    => $diag['checks'],
      'paths'     => ['root' => AMZ_ROOT, 'data' => AMZ_DATA],
      'timezone'  => date_default_timezone_get(),
      'serverTime'=> date('c'),
  ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
</details>

<?php amz_page_end(); ?>
