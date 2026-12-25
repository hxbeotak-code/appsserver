<?php
/**
 * admin.php — ADMINISTRATION DU PARC (étape 6)
 *
 * Tout se fait depuis le navigateur, sans jamais toucher à un fichier :
 * ajouter, modifier (dont l'IP), désactiver, supprimer, réordonner une machine,
 * régler la supervision, changer le mot de passe, exporter le registre.
 *
 * Deux principes :
 *   - les formulaires sont de vrais formulaires HTML (marche sans JavaScript) ;
 *   - après chaque action : redirection (POST → redirect → GET), donc un
 *     rafraîchissement de page ne rejoue jamais une modification.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/launch_service.php';
require_once __DIR__ . '/api/lib/health.php';

/* ------------------------------------------------------------------ */
/* Accès réservé                                                       */
/* ------------------------------------------------------------------ */
if (!amz_auth_is_admin()) {
    header('Location: login.php?redirect=admin.php');
    exit;
}

$registry = amz_registry_load();
$action   = (string) ($_POST['action'] ?? amz_q('action') ?? '');
$errors   = [];
$notice   = null;
$noticeType = 'ok';

/* ------------------------------------------------------------------ */
/* Export du registre                                                  */
/* ------------------------------------------------------------------ */
if (amz_q('export') !== null) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="machines-' . date('Ymd-His') . '.json"');
    echo json_encode(amz_registry_public($registry), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ------------------------------------------------------------------ */
/* Actions POST                                                        */
/* ------------------------------------------------------------------ */
if (amz_method() === 'POST') {
    try {
        switch ($action) {

            /* ---------- Ajout / modification ---------- */
            case 'save': {
                $input    = $_POST;
                $editId   = trim((string) ($_POST['originalId'] ?? ''));
                $existing = $editId !== '' ? amz_machine_index($registry, $editId) : null;

                $base = $existing !== null ? $registry['machines'][$existing] : [];
                $merged = array_merge($base, $input);
                $merged['enabled'] = isset($_POST['enabled']);
                $merged['order']   = (int) ($_POST['order'] ?? 99);

                $result = amz_machine_normalize($merged, $registry, $existing !== null ? $editId : null);
                if ($result['errors'] !== []) {
                    $errors = $result['errors'];
                    $notice = 'Formulaire incomplet : corrigez les champs signalés.';
                    $noticeType = 'err';
                    break;                                   // on réaffiche le formulaire
                }

                if ($existing !== null) {
                    // l'identifiant peut changer : on remplace la fiche au même rang
                    $registry['machines'][$existing] = $result['machine'];
                    $msg = 'Machine « ' . $result['machine']['name'] . ' » mise à jour';
                } else {
                    $registry['machines'][] = $result['machine'];
                    $msg = 'Machine « ' . $result['machine']['name'] . ' » ajoutée au parc';
                }
                amz_registry_save($registry);

                // Invalide le cache de supervision : l'état sera recalculé aussitôt
                @unlink(JsonStore::path(AMZ_HEALTH_CACHE));

                /* Mode grand événement : la configuration part tout de suite
                   vers l'application (interrupteur + temps d'un tour). */
                if (!empty($result['machine']['enabled'])) {
                    $cfgEvent = amz_event_machine($result['machine']);
                    $push     = amz_event_push($result['machine'], $registry);
                    $msg .= $push['ok']
                        ? ($cfgEvent['enabled']
                            ? ' · mode grand événement envoyé (' . $cfgEvent['turnSeconds'] . ' s/tour)'
                            : ' · mode normal rétabli sur le jeu')
                        : ' · application injoignable : utilisez « Envoyer à l\'application » quand le jeu sera allumé';
                }

                header('Location: admin.php?ok=' . rawurlencode($msg));
                exit;
            }

            /* ---------- Mode grand événement : envoi de la configuration ---------- */
            case 'event-push': {
                $id = trim((string) ($_POST['id'] ?? ''));
                if ($id === '') {
                    $sent = 0;
                    $lost = 0;
                    foreach ($registry['machines'] as $m) {
                        if (empty($m['enabled'])) {
                            continue;
                        }
                        $r = amz_event_push($m, $registry);
                        if ($r['ok']) {
                            $sent++;
                        } else {
                            $lost++;
                        }
                    }
                    $msg = 'Configuration événement envoyée à ' . $sent . ' machine(s)'
                        . ($lost > 0 ? ' · ' . $lost . ' application(s) injoignable(s)' : '');
                } else {
                    $index = amz_machine_index($registry, $id);
                    if ($index === null) {
                        throw new RuntimeException('Machine introuvable : ' . $id);
                    }
                    $machine = $registry['machines'][$index];
                    $r = amz_event_push($machine, $registry);
                    $msg = $r['ok']
                        ? 'Configuration événement envoyée à « ' . ($machine['name'] ?? $id) . ' » ('
                            . amz_event_machine($machine)['turnSeconds'] . ' s/tour)'
                        : 'Application de « ' . ($machine['name'] ?? $id) . ' » injoignable (HTTP ' . $r['httpCode'] . ')'
                            . ($r['error'] !== null ? ' — ' . $r['error'] : '');
                    if (!$r['ok']) {
                        $noticeType = 'err';
                    }
                }
                header('Location: admin.php?ok=' . rawurlencode($msg));
                exit;
            }

            /* ---------- Mode grand événement : récupération des parties ---------- */
            case 'event-collect': {
                $result = amz_event_collect($registry, [], true);
                header('Location: evenement.php?ok=' . rawurlencode(
                    'Parties récupérées : ' . $result['added'] . ' nouvelle(s) · '
                    . $result['synced'] . ' machine(s) jointe(s)'
                    . ($result['failed'] > 0 ? ' · ' . $result['failed'] . ' injoignable(s)' : '')
                ));
                exit;
            }

            /* ---------- Suppression ---------- */
            case 'delete': {
                $id = trim((string) ($_POST['id'] ?? ''));
                $index = amz_machine_index($registry, $id);
                if ($index === null) {
                    throw new RuntimeException('Machine introuvable : ' . $id);
                }
                $removed = $registry['machines'][$index];
                $log = JsonStore::read('deleted-machines.json', []);
                $log[] = ['machine' => $removed, 'deletedAt' => date('c'), 'by' => $_SERVER['REMOTE_ADDR'] ?? '?'];
                JsonStore::write('deleted-machines.json', array_slice($log, -200));

                array_splice($registry['machines'], $index, 1);
                amz_registry_save($registry);
                @unlink(JsonStore::path(AMZ_HEALTH_CACHE));

                header('Location: admin.php?ok=' . rawurlencode('Machine « ' . ($removed['name'] ?? $id) . ' » supprimée'));
                exit;
            }

            /* ---------- Activation / désactivation ---------- */
            case 'toggle': {
                $id = trim((string) ($_POST['id'] ?? ''));
                $index = amz_machine_index($registry, $id);
                if ($index === null) {
                    throw new RuntimeException('Machine introuvable : ' . $id);
                }
                $registry['machines'][$index]['enabled'] = empty($registry['machines'][$index]['enabled']);
                $state = !empty($registry['machines'][$index]['enabled']) ? 'activée' : 'désactivée';
                amz_registry_save($registry);
                @unlink(JsonStore::path(AMZ_HEALTH_CACHE));

                header('Location: admin.php?ok=' . rawurlencode(($registry['machines'][$index]['name'] ?? $id) . ' ' . $state));
                exit;
            }

            /* ---------- Remise à zéro des compteurs d'UNE machine ----------
               Non destructif : seule la date d'origine de cette machine change,
               les parties restent dans l'historique (étape 11). */
            case 'reset-machine': {
                $id = trim((string) ($_POST['id'] ?? ''));
                $index = amz_machine_index($registry, $id);
                if ($index === null) {
                    throw new RuntimeException('Machine introuvable : ' . $id);
                }
                $machine = $registry['machines'][$index];

                if (!amz_auth_check_password((string) ($_POST['password'] ?? ''))) {
                    throw new RuntimeException('Mot de passe incorrect — les compteurs n\'ont pas été modifiés.');
                }
                if (empty($_POST['confirm'])) {
                    throw new RuntimeException('Cochez la case de confirmation avant de remettre à zéro.');
                }

                amz_stats_reset_machine(
                    (string) $machine['id'],
                    'admin',
                    trim((string) ($_POST['note'] ?? '')),
                    (string) ($machine['name'] ?? $machine['id'])
                );
                @unlink(JsonStore::path(AMZ_HEALTH_CACHE));

                header('Location: admin.php?ok=' . rawurlencode('Compteurs de « ' . ($machine['name'] ?? $id) . ' » remis à zéro (les autres machines sont intactes)') . '#m-' . urlencode((string) $machine['id']));
                exit;
            }

            /* ---------- Réglages généraux ---------- */
            case 'settings': {
                $s = $_POST['settings'] ?? [];
                $c = $_POST['central'] ?? [];
                if (isset($s['monitorIntervalMs'])) {
                    $registry['settings']['monitorIntervalMs'] = max(3000, min(120000, (int) $s['monitorIntervalMs']));
                }
                if (isset($s['healthTimeoutMs'])) {
                    $registry['settings']['healthTimeoutMs'] = max(500, min(15000, (int) $s['healthTimeoutMs']));
                }
                if (isset($s['launchTimeoutMs'])) {
                    $registry['settings']['launchTimeoutMs'] = max(500, min(20000, (int) $s['launchTimeoutMs']));
                }
                if (isset($s['electronPort'])) {
                    $registry['settings']['electronPort'] = max(1, min(65535, (int) $s['electronPort']));
                }
                if (isset($c['baseUrl'])) {
                    $url = trim((string) $c['baseUrl']);
                    if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
                        throw new RuntimeException('URL du coordinateur invalide (ex. http://192.168.1.202/appsserver/)');
                    }
                    if ($url !== '' && !str_ends_with($url, '/')) {
                        $url .= '/';
                    }
                    $registry['central']['baseUrl'] = $url;
                }
                if (isset($c['mode'])) {
                    $mode = (string) $c['mode'];
                    if (!in_array($mode, ['hybrid', 'central', 'local'], true)) {
                        throw new RuntimeException('Mode inconnu');
                    }
                    $registry['central']['mode'] = $mode;
                }
                amz_registry_save($registry);
                @unlink(JsonStore::path(AMZ_HEALTH_CACHE));

                header('Location: admin.php?ok=' . rawurlencode('Réglages enregistrés'));
                exit;
            }

            /* ---------- Mot de passe ---------- */
            case 'password': {
                $current = (string) ($_POST['current'] ?? '');
                $new     = (string) ($_POST['new'] ?? '');
                $confirm = (string) ($_POST['confirm'] ?? '');
                $auth    = amz_auth_boot();
                if (!password_verify($current, (string) ($auth['passwordHash'] ?? ''))) {
                    throw new RuntimeException('Mot de passe actuel incorrect');
                }
                if ($new !== $confirm) {
                    throw new RuntimeException('Les deux saisies du nouveau mot de passe diffèrent');
                }
                amz_auth_set_password($new);
                header('Location: admin.php?ok=' . rawurlencode('Mot de passe modifié'));
                exit;
            }

            default:
                throw new RuntimeException('Action inconnue');
        }
    } catch (Throwable $e) {
        $errors['global'] = $e->getMessage();
        $notice = $e->getMessage();
        $noticeType = 'err';
    }
}

if (amz_q('ok') !== null) {
    $notice = (string) amz_q('ok');
    $noticeType = 'ok';
}

/* ------------------------------------------------------------------ */
/* Formulaire : édition ou ajout                                       */
/* ------------------------------------------------------------------ */
$editId   = trim((string) (amz_q('edit') ?? $_POST['originalId'] ?? ''));
$editing  = $editId !== '' ? amz_find_machine($registry, $editId) : null;
$index    = $editing !== null ? amz_machine_index($registry, (string) $editing['id']) : null;

$defaults = [
    'id' => '', 'name' => '', 'shortName' => '', 'gameTitle' => '', 'description' => '',
    'ip' => '', 'webPort' => 80, 'appPath' => '/appsserver/', 'launchPath' => '/api/data',
    'electronPort' => (int) ($registry['settings']['electronPort'] ?? 3000), 'healthPath' => '/health',
    'image' => 'assets/images/web/', 'color' => '#2ee6a8', 'enabled' => true,
    'order' => count($registry['machines']) + 1, 'gameId' => '',
];
$form = $defaults;
if ($editing !== null) {
    $form = array_merge($form, $editing);
}
if ($_POST !== [] && $action === 'save') {
    $form = array_merge($form, $_POST, ['enabled' => isset($_POST['enabled'])]);
}

/* Les durées sont stockées en tableau : on les remet au format du champ texte. */
if (is_array($form['durations'] ?? $form['durationOptions'] ?? null)) {
    $form['durationOptions'] = implode(', ', array_map(
        static fn(array $o): string => (int) $o['value'] . ':' . (string) $o['label'],
        (array) ($form['durations'] ?? $form['durationOptions'])
    ));
} elseif (!isset($form['durationOptions'])) {
    $form['durationOptions'] = '';
}
if (is_array($form['aliases'] ?? null)) {
    $form['aliases'] = implode(', ', $form['aliases']);
}
$form['durationOptional'] = !empty($form['durationOptional']) ? '1' : '0';

$formValue = static fn(string $key, mixed $fallback = ''): string
    => htmlspecialchars((string) ($form[$key] ?? $fallback), ENT_QUOTES);
$checked = static fn(string $key): string => !empty($form[$key]) ? 'checked' : '';

$addresses = amz_addresses_report($registry);

$imageLibrary = $registry['imageLibrary'] ?? [];
$health = amz_health_states($registry, ['maxAgeMs' => 5000, 'timeoutMs' => 1200]);

/* Compteurs par machine, pour la remise à zéro individuelle (étape 11) */
$statsAll = amz_stats_report(amz_stats_load(), '2000-01-01', date('Y-m-d'));
$statsById = [];
foreach ((array) ($statsAll['machines'] ?? []) as $row) {
    $statsById[(string) $row['machineId']] = $row;
}
foreach ((array) ($statsAll['machineResets'] ?? []) as $mid => $iso) {
    $statsById[(string) $mid] = ($statsById[(string) $mid] ?? ['machineId' => $mid, 'total' => 0, 'players' => 0]);
    $statsById[(string) $mid]['resetAt'] = $iso;
}
$healthById = [];
foreach ($health['machines'] as $hm) {
    $healthById[$hm['id']] = $hm;
}

amz_page_start(
    'Administration du parc',
    'admin.php',
    'Ajouter, modifier, désactiver ou supprimer une machine. Les adresses IP se règlent dans config/adresses.txt.'
);
?>

<?php if ($notice !== null): ?>
  <div class="banner <?= $noticeType === 'ok' ? 'ok' : 'err' ?>" style="margin-bottom:16px">
    <span class="dot <?= $noticeType === 'ok' ? 'ok' : 'err' ?>"></span>
    <span><?= htmlspecialchars($notice) ?></span>
  </div>
<?php endif; ?>

<?php if (isset($errors['global'])): ?>
  <div class="banner err" style="margin-bottom:16px">
    <span class="dot err"></span><span><?= htmlspecialchars($errors['global']) ?></span>
  </div>
<?php endif; ?>

<!-- Adresses du parc : fichier unique (config/adresses.txt) -->
<?php if (!$addresses['exists']): ?>
  <div class="banner err" style="margin-bottom:16px">
    <span class="dot err"></span>
    <span>
      Fichier <span class="mono">config/adresses.txt</span> introuvable :
      aucune adresse n'est déclarée. Créez-le avec une ligne par jeu
      (<span class="mono">basket = 192.168.1.202</span>) et une ligne
      <span class="mono">coordinateur = http://…/appsserver/</span>.
    </span>
  </div>
<?php else: ?>
  <section class="card address-card" style="margin-bottom:16px">
    <div class="spread">
      <h2>Adresses du parc</h2>
      <span class="small muted">
        <span class="mono">config/adresses.txt</span>
        · <?= (int) $addresses['count'] ?> adresse(s) de jeu
        · modifié le <?= $addresses['mtime'] !== null ? htmlspecialchars(date('d/m/Y H:i', strtotime($addresses['mtime']))) : '—' ?>
      </span>
    </div>
    <p class="small muted" style="margin:6px 0 0">
      C'est le <strong>seul endroit</strong> où changer une adresse : elle s'applique partout
      (portail, tableau de bord, statistiques, liaison). Coordinateur actuel :
      <span class="mono"><?= htmlspecialchars((string) ($addresses['central'] ?? $registry['central']['baseUrl'] ?? '')) ?></span>
    </p>
    <?php if ($addresses['missing'] !== []): ?>
      <p class="small" style="margin:8px 0 0">
        <span class="pill warn">à compléter</span>
        Machine(s) sans ligne dans le fichier :
        <strong><?= htmlspecialchars(implode(', ', $addresses['missing'])) ?></strong>
        — elles gardent leur ancienne adresse en attendant.
      </p>
    <?php endif; ?>
    <?php if ($addresses['unknown'] !== []): ?>
      <p class="small" style="margin:6px 0 0">
        <span class="pill warn">sans machine</span>
        Ligne(s) sans machine correspondante :
        <strong><?= htmlspecialchars(implode(', ', $addresses['unknown'])) ?></strong>
        (machine supprimée ? ligne à effacer).
      </p>
    <?php endif; ?>
    <?php if ($addresses['errors'] !== []): ?>
      <p class="small" style="margin:6px 0 0;color:var(--err)">
        Erreur(s) de lecture : <?= htmlspecialchars(implode(' · ', $addresses['errors'])) ?>
      </p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php
/* ---------- Remise à zéro des compteurs d'une machine (étape 11) ----------
   Vue dédiée : la confirmation a besoin de place (mot de passe + case + note),
   on ne l'entasse donc pas dans la ligne de la machine. */
$resetId = trim((string) ($_GET['reset'] ?? ''));
if ($resetId === '' && $action === 'reset-machine' && isset($errors['global'])) {
    $resetId = trim((string) ($_POST['id'] ?? ''));            // on réaffiche le formulaire en erreur
}
$resetIndex   = $resetId !== '' ? amz_machine_index($registry, $resetId) : null;
$resetMachine = $resetIndex !== null ? $registry['machines'][$resetIndex] : null;
$resetStats   = $resetMachine !== null ? ($statsById[(string) $resetMachine['id']] ?? null) : null;
?>

<?php if ($resetMachine !== null): ?>
<section class="card reset-card" id="zone-reset">
  <div class="spread">
    <h2>Remise à zéro des compteurs — <?= htmlspecialchars((string) $resetMachine['name']) ?></h2>
    <a class="btn ghost" href="admin.php#m-<?= htmlspecialchars(urlencode((string) $resetMachine['id'])) ?>">Annuler</a>
  </div>

  <p class="reset-summary">
    Cette machine a compté
    <strong><?= (int) ($resetStats['total'] ?? 0) ?></strong> partie(s) et
    <strong><?= (int) ($resetStats['players'] ?? 0) ?></strong> joueur(s)
    depuis la dernière remise à zéro<?php if (!empty($resetStats['resetAt'])): ?>
      (origine : <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $resetStats['resetAt']))) ?>)<?php endif; ?>.
  </p>

  <form method="post" action="admin.php" class="admin-reset-form">
    <input type="hidden" name="action" value="reset-machine">
    <input type="hidden" name="id" value="<?= htmlspecialchars((string) $resetMachine['id']) ?>">

    <p class="hint">
      Seuls les compteurs de cette machine repartent de zéro — parties, joueurs et heures de pointe.
      Les autres machines ne bougent pas et <strong>aucune partie n'est supprimée</strong> :
      l'historique complet reste disponible pour les exports et le tableau de bord.
      Le geste est inscrit au journal des remises à zéro (page statistiques).
    </p>

    <label class="field">Mot de passe administrateur
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <label class="field">Note (facultative, visible dans le journal)
      <input type="text" name="note" maxlength="120" placeholder="ex. fin de mois, maintenance…">
    </label>
    <label class="check-inline">
      <input type="checkbox" name="confirm" value="1" required>
      <span>Je confirme la remise à zéro des compteurs de <?= htmlspecialchars((string) $resetMachine['name']) ?>.</span>
    </label>

    <div class="row">
      <button class="danger" type="submit">Remettre les compteurs à zéro</button>
      <a class="btn ghost" href="admin.php#m-<?= htmlspecialchars(urlencode((string) $resetMachine['id'])) ?>">Annuler</a>
    </div>
  </form>
</section>
<?php elseif ($resetId !== ''): ?>
<section class="card reset-card" id="zone-reset">
  <h2>Machine introuvable</h2>
  <p class="small muted">Aucune machine ne porte l'identifiant « <?= htmlspecialchars($resetId) ?> ».</p>
</section>
<?php endif; ?>

<div class="spread" style="margin-bottom:14px">
  <div class="row">
    <a class="btn primary" href="admin.php#form-machine">+ Ajouter une machine</a>
    <a class="btn ghost" href="admin.php?export=1">⭳ Exporter le registre</a>
    <a class="btn ghost" href="liaison.php">⚡ Diagnostic de liaison</a>
  </div>
  <span class="small muted"><?= count($registry['machines']) ?> machine(s) · registre mis à jour le
    <?= htmlspecialchars($registry['updatedAt'] ? date('d/m/Y H:i', strtotime((string) $registry['updatedAt'])) : '—') ?></span>
</div>

<!-- ================= Liste des machines ================= -->
<section class="card" style="margin-bottom:16px">
  <h2>Machines du parc</h2>
  <div class="admin-list">
    <?php foreach ($registry['machines'] as $m):
        $hs = $healthById[$m['id']] ?? null;
        $pub = amz_machine_public($m, $registry);
    ?>
      <div class="admin-row <?= empty($m['enabled']) ? 'is-off' : '' ?>">
        <img class="admin-thumb" src="<?= htmlspecialchars((string) ($m['image'] ?? '')) ?>" alt="" loading="lazy">

        <div class="admin-id">
          <strong><?= htmlspecialchars((string) $m['name']) ?></strong>
          <span class="mono small muted"><?= htmlspecialchars((string) $m['id']) ?> · <?= htmlspecialchars((string) $m['ip']) ?>
            <?= (int) ($m['webPort'] ?? 80) !== 80 ? ':' . (int) $m['webPort'] : '' ?> · jeu :<?= (int) ($m['electronPort'] ?? 3000) ?></span>
          <?php $rules = amz_machine_rules($m); ?>
          <span class="small muted">
            <?= $rules['maxPlayers'] === 1 ? '1 joueur' : '1 à ' . $rules['maxPlayers'] . ' joueurs' ?> ·
            <?= $rules['durations'] === []
                ? 'durée libre'
                : htmlspecialchars(implode(' / ', array_map(static fn(array $o): string => $o['label'], $rules['durations']))) ?>
          </span>
        </div>

        <div class="admin-state">
          <span class="pill <?= htmlspecialchars((string) ($hs['color'] ?? 'idle')) ?>">
            <span class="dot <?= htmlspecialchars((string) ($hs['color'] ?? 'idle')) ?>"></span>
            <?= htmlspecialchars((string) ($hs['label'] ?? 'non vérifiée')) ?>
          </span>
        </div>

        <div class="admin-counters">
          <span class="small">
            <strong><?= (int) ($statsById[(string) $m['id']]['total'] ?? 0) ?></strong> partie(s) ·
            <strong><?= (int) ($statsById[(string) $m['id']]['players'] ?? 0) ?></strong> joueur(s)
            <span class="muted">depuis la dernière remise à zéro</span>
          </span>
          <?php if (!empty($statsById[(string) $m['id']]['resetAt'])): ?>
            <span class="small muted">origine : <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $statsById[(string) $m['id']]['resetAt']))) ?></span>
          <?php endif; ?>

          <a class="admin-reset-link" href="admin.php?reset=<?= htmlspecialchars(urlencode((string) $m['id'])) ?>#zone-reset">
            ↺ Remettre les compteurs à zéro
          </a>
        </div>

        <div class="admin-actions">
          <a class="btn ghost" href="admin.php?edit=<?= htmlspecialchars(urlencode((string) $m['id'])) ?>#form-machine">Modifier</a>

          <form method="post" action="admin.php" style="display:inline">
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= htmlspecialchars((string) $m['id']) ?>">
            <button class="ghost" type="submit"><?= empty($m['enabled']) ? 'Activer' : 'Désactiver' ?></button>
          </form>

          <form method="post" action="admin.php" style="display:inline"
                onsubmit="return confirm('Supprimer définitivement « <?= htmlspecialchars(addslashes((string) $m['name'])) ?> » ?\n\nLa fiche sera archivée dans data/deleted-machines.json mais retirée du portail.');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= htmlspecialchars((string) $m['id']) ?>">
            <button class="danger" type="submit">Supprimer</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if ($registry['machines'] === []): ?>
      <p class="small muted">Aucune machine. Ajoutez la première ci-dessous.</p>
    <?php endif; ?>
  </div>
</section>

<!-- ================= Formulaire machine ================= -->
<section class="card" id="form-machine" style="margin-bottom:16px">
  <div class="spread">
    <h2><?= $editing !== null ? 'Modifier la machine' : 'Ajouter une machine' ?></h2>
    <?php if ($editing !== null): ?>
      <a class="btn ghost" href="admin.php#form-machine">✕ Annuler la modification</a>
    <?php endif; ?>
  </div>

  <?php if ($errors !== [] && !isset($errors['global'])): ?>
    <div class="banner err" style="margin-bottom:14px">
      <span class="dot err"></span>
      <span><?= count($errors) ?> champ(s) à corriger — voir les messages sous chaque champ.</span>
    </div>
  <?php endif; ?>

  <form method="post" action="admin.php" class="admin-form">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="originalId" value="<?= $formValue('id') ?>">

    <div class="grid cols-2">
      <label class="field">Nom affiché *
        <input name="name" value="<?= $formValue('name') ?>" required maxlength="60" placeholder="ARCADE BASKET">
        <?php if (isset($errors['name'])): ?><span class="field-error"><?= htmlspecialchars($errors['name']) ?></span><?php endif; ?>
      </label>

      <label class="field">Identifiant (technique)
        <input name="id" value="<?= $formValue('id') ?>" placeholder="basket" pattern="[a-z0-9\-_]*">
        <span class="hint">Laisser vide pour le générer depuis le nom.</span>
        <?php if (isset($errors['id'])): ?><span class="field-error"><?= htmlspecialchars($errors['id']) ?></span><?php endif; ?>
      </label>

      <div class="field field-readonly">
        <span>Adresse IP du PC de jeu</span>
        <?php $declaredIp = amz_address_config_for((string) ($formValue('id') !== '' ? $formValue('id') : amz_slug((string) ($_POST['name'] ?? '')))); ?>
        <?php if ($declaredIp !== null): ?>
          <span class="mono address-value"><?= htmlspecialchars((string) $declaredIp['ip']) ?></span>
          <span class="hint">Lue dans <span class="mono">config/adresses.txt</span> (ligne « <?= htmlspecialchars((string) ($formValue('id') !== '' ? $formValue('id') : amz_slug((string) ($_POST['name'] ?? '')))) ?> »).</span>
        <?php else: ?>
          <span class="mono address-value muted">à déclarer</span>
          <span class="hint">Ajoutez une ligne <span class="mono">identifiant = adresse</span> dans <span class="mono">config/adresses.txt</span>, puis enregistrez à nouveau.</span>
        <?php endif; ?>
        <?php if (isset($errors['ip'])): ?><span class="field-error"><?= htmlspecialchars($errors['ip']) ?></span><?php endif; ?>
      </div>

      <label class="field">Port du serveur web (XAMPP)
        <input name="webPort" type="number" min="1" max="65535" value="<?= $formValue('webPort', '80') ?>">
        <span class="hint">80 par défaut. 8080 si XAMPP utilise ce port.</span>
        <?php if (isset($errors['webPort'])): ?><span class="field-error"><?= htmlspecialchars($errors['webPort']) ?></span><?php endif; ?>
      </label>

      <label class="field">Port du jeu (Electron)
        <input name="electronPort" type="number" min="1" max="65535" value="<?= $formValue('electronPort', '3000') ?>">
        <?php if (isset($errors['electronPort'])): ?><span class="field-error"><?= htmlspecialchars($errors['electronPort']) ?></span><?php endif; ?>
      </label>

      <label class="field">Clé de jeu historique
        <input name="gameTitle" value="<?= $formValue('gameTitle') ?>" placeholder="arcade basket">
        <span class="hint">Celle utilisée par les écrans du jeu (« arcade connect4 », « arcade basket »…).</span>
        <?php if (isset($errors['gameTitle'])): ?><span class="field-error"><?= htmlspecialchars($errors['gameTitle']) ?></span><?php endif; ?>
      </label>

      <label class="field">Chemin du portail
        <input name="appPath" value="<?= $formValue('appPath', '/appsserver/') ?>" placeholder="/appsserver/">
        <?php if (isset($errors['appPath'])): ?><span class="field-error"><?= htmlspecialchars($errors['appPath']) ?></span><?php endif; ?>
      </label>

      <label class="field">Route de lancement du jeu
        <input name="launchPath" value="<?= $formValue('launchPath', '/api/data') ?>" placeholder="/api/data">
        <?php if (isset($errors['launchPath'])): ?><span class="field-error"><?= htmlspecialchars($errors['launchPath']) ?></span><?php endif; ?>
      </label>

      <label class="field">Ordre d'affichage
        <input name="order" type="number" min="1" max="999" value="<?= $formValue('order', '1') ?>">
      </label>

      <label class="field">Couleur d'accent
        <input name="color" value="<?= $formValue('color', '#2ee6a8') ?>" placeholder="#2ee6a8">
        <?php if (isset($errors['color'])): ?><span class="field-error"><?= htmlspecialchars($errors['color']) ?></span><?php endif; ?>
      </label>

      <label class="field">Nombre de joueurs (maximum)
        <input name="maxPlayers" type="number" min="1" max="8" value="<?= $formValue('maxPlayers', '4') ?>">
        <span class="hint">L'écran de sélection n'affichera que les choix possibles (ex. 1 et 2 pour VOLTRUSH).</span>
        <?php if (isset($errors['maxPlayers'])): ?><span class="field-error"><?= htmlspecialchars($errors['maxPlayers']) ?></span><?php endif; ?>
      </label>

      <label class="field">Durées proposées
        <input name="durationOptions" value="<?= $formValue('durationOptions') ?>" placeholder="15:15 s / tour, 30:30 s / tour">
        <span class="hint">Format « valeur:libellé », séparés par des virgules. Ex. basket « 15:15 s / tour, 30:30 s / tour », VoltRush « 3:3 min, 5:5 min, 10:10 min ».</span>
        <?php if (isset($errors['durationOptions'])): ?><span class="field-error"><?= htmlspecialchars($errors['durationOptions']) ?></span><?php endif; ?>
      </label>

      <label class="field">Unité de durée (transmise au jeu)
        <input name="durationUnit" value="<?= $formValue('durationUnit', 'min') ?>" placeholder="min">
        <span class="hint">« min » ou « s/tour » : c'est ce que le jeu reçoit comme signification de la valeur.</span>
        <?php if (isset($errors['durationUnit'])): ?><span class="field-error"><?= htmlspecialchars($errors['durationUnit']) ?></span><?php endif; ?>
      </label>

      <label class="field">Mode grand événement
        <input type="hidden" name="eventMode" value="0">
        <span class="row" style="gap:10px;align-items:center">
          <input type="checkbox" name="eventMode" value="1" <?= $checked('eventMode') ?> style="width:18px;height:18px;flex:0 0 18px">
          <span class="hint" style="margin:0">Sans saisie de noms : PLAYER 1…4, nombre de joueurs au bouton, START lance la partie.</span>
        </span>
      </label>

      <label class="field">Temps d'un tour pendant l'événement (s)
        <input name="eventTurnSeconds" type="number" min="1" max="3600" value="<?= $formValue('eventTurnSeconds', '30') ?>">
        <span class="hint">Une seule valeur, valable tout l'événement : elle est envoyée à l'application.</span>
        <?php if (isset($errors['eventTurnSeconds'])): ?><span class="field-error"><?= htmlspecialchars($errors['eventTurnSeconds']) ?></span><?php endif; ?>
      </label>

      <label class="field">Anciennes clés de jeu (alias)
        <input name="aliases" value="<?= $formValue('aliases') ?>" placeholder="loyinle">
        <span class="hint">Séparez par des virgules. Les liens existants (?launch=loyinle) continuent de fonctionner.</span>
      </label>

      <label class="field">Dépôt du jeu (documentation)
        <input name="repoUrl" value="<?= $formValue('repoUrl') ?>" placeholder="https://github.com/…">
        <?php if (isset($errors['repoUrl'])): ?><span class="field-error"><?= htmlspecialchars($errors['repoUrl']) ?></span><?php endif; ?>
      </label>
    </div>

    <label class="field" style="flex-direction:row;align-items:center;gap:10px">
      <input type="hidden" name="durationOptional" value="0">
      <input type="checkbox" name="durationOptional" value="1" <?= $formValue('durationOptional') === '1' ? 'checked' : '' ?>>
      <span>La durée est facultative (jeux sans chronomètre)</span>
    </label>

    <label class="field" style="margin-top:4px">Description courte
      <input name="description" value="<?= $formValue('description') ?>" maxlength="160" placeholder="Basket arcade temps réel.">
    </label>

    <div class="field">
      <span>Visuel de la machine</span>
      <input name="image" id="image-input" value="<?= $formValue('image') ?>" placeholder="assets/images/web/basket00-card.jpg">
      <div class="image-picker">
        <?php foreach ($imageLibrary as $img): ?>
          <button type="button" class="picker-item" data-image="<?= htmlspecialchars((string) $img['file']) ?>"
                  title="<?= htmlspecialchars((string) $img['label']) ?>">
            <img src="<?= htmlspecialchars((string) $img['file']) ?>" alt="<?= htmlspecialchars((string) $img['label']) ?>" loading="lazy">
            <span><?= htmlspecialchars((string) $img['label']) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
      <span class="hint">Cliquez un visuel pour l'utiliser, ou indiquez un chemin / une URL.</span>
      <?php if (isset($errors['image'])): ?><span class="field-error"><?= htmlspecialchars($errors['image']) ?></span><?php endif; ?>
    </div>

    <label class="field" style="flex-direction:row;align-items:center;gap:10px;margin-top:6px">
      <input type="checkbox" name="enabled" value="1" <?= $checked('enabled') ?> style="width:18px;height:18px;flex:0 0 18px">
      <span style="text-transform:none;letter-spacing:0;font-size:13.5px;color:var(--txt)">Machine active (visible et supervisée)</span>
    </label>

    <div class="row" style="margin-top:16px">
      <button class="primary" type="submit"><?= $editing !== null ? 'Enregistrer les modifications' : 'Ajouter la machine' ?></button>
      <?php if ($editing !== null): ?>
        <a class="btn ghost" href="admin.php">Annuler</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- ================= Mode grand événement ================= -->
<?php
$eventReport = amz_event_report($registry);
$eventMachines = array_values(array_filter($eventReport['machines'], static fn(array $r): bool => $r['eventMode']));
?>
<section class="card event-card" style="margin-bottom:16px">
  <div class="spread">
    <h2>Mode grand événement</h2>
    <span class="small muted">
      <?= count($eventMachines) ?> machine(s) en mode événement ·
      <?= (int) $eventReport['totals']['games'] ?> partie(s) récupérée(s)
      <?= (int) $eventReport['totals']['today'] > 0 ? '· ' . (int) $eventReport['totals']['today'] . " aujourd'hui" : '' ?>
    </span>
  </div>
  <p class="small muted" style="margin:6px 0 0">
    Sans saisie de noms : les joueurs s'appellent PLAYER 1 à PLAYER 4, le nombre de joueurs
    se choisit au bouton de la borne et START lance la partie. Le temps d'un tour est fixé
    une fois pour toutes. Les parties jouées sont enregistrées par l'application et
    rapatriées ici.
  </p>
  <?php if ($eventMachines === []): ?>
    <p class="small" style="margin:8px 0 0">
      <span class="pill warn">inactif</span>
      Aucune machine en mode événement. Activez-le dans la fiche d'une machine
      (champ « Mode grand événement »), puis enregistrez.
    </p>
  <?php else: ?>
    <div class="table-wrap" style="margin-top:10px">
      <table>
        <thead>
          <tr><th>Machine</th><th>Tour</th><th>Parties</th><th>Au&shy;jourd'hui</th><th>Dernière partie</th><th>Synchro</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($eventMachines as $row): ?>
            <tr>
              <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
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
                  <span class="pill err">injoignable</span>
                <?php elseif ($row['lastSync'] !== null): ?>
                  <span class="muted mono"><?= htmlspecialchars(date('d/m H:i', strtotime((string) $row['lastSync']))) ?></span>
                <?php else: ?>
                  <span class="muted">jamais</span>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="admin.php" style="display:inline">
                  <input type="hidden" name="action" value="event-push">
                  <input type="hidden" name="id" value="<?= htmlspecialchars($row['id']) ?>">
                  <button class="btn ghost" type="submit" style="padding:6px 10px">Envoyer</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="row" style="margin-top:12px">
    <form method="post" action="admin.php" style="display:inline">
      <input type="hidden" name="action" value="event-push">
      <button class="primary" type="submit">Envoyer à toutes les machines</button>
    </form>
    <form method="post" action="admin.php" style="display:inline">
      <input type="hidden" name="action" value="event-collect">
      <button class="btn" type="submit">Récupérer les parties</button>
    </form>
    <a class="btn ghost" href="evenement.php">Voir l'événement →</a>
  </div>
</section>

<!-- ================= Réglages ================= -->
<div class="grid cols-2">
  <section class="card">
    <h2>Réglages de la supervision</h2>
    <form method="post" action="admin.php" class="admin-form">
      <input type="hidden" name="action" value="settings">
      <label class="field">Cycle de vérification (ms)
        <input name="settings[monitorIntervalMs]" type="number" min="3000" max="120000" step="1000"
               value="<?= (int) ($registry['settings']['monitorIntervalMs'] ?? 10000) ?>">
        <span class="hint">10000 = toutes les 10 secondes.</span>
      </label>
      <label class="field">Délai maximum d'une sonde (ms)
        <input name="settings[healthTimeoutMs]" type="number" min="500" max="15000" step="100"
               value="<?= (int) ($registry['settings']['healthTimeoutMs'] ?? 2500) ?>">
      </label>
      <label class="field">Délai d'envoi au jeu (ms)
        <input name="settings[launchTimeoutMs]" type="number" min="500" max="20000" step="100"
               value="<?= (int) ($registry['settings']['launchTimeoutMs'] ?? 5000) ?>">
      </label>
      <label class="field">Port de jeu par défaut
        <input name="settings[electronPort]" type="number" min="1" max="65535"
               value="<?= (int) ($registry['settings']['electronPort'] ?? 3000) ?>">
      </label>
      <div class="field field-readonly">
        <span>Coordinateur (source de vérité)</span>
        <span class="mono address-value"><?= htmlspecialchars((string) ($registry['central']['baseUrl'] ?? '')) ?></span>
        <span class="hint">Défini par la ligne <span class="mono">coordinateur =</span> de <span class="mono">config/adresses.txt</span>.</span>
      </div>
      <label class="field">Mode
        <select name="central[mode]">
          <?php foreach (['hybrid' => 'Hybride (recommandé)', 'central' => 'Tout par le coordinateur', 'local' => 'Local uniquement'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($registry['central']['mode'] ?? 'hybrid') === $value ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="primary" type="submit">Enregistrer les réglages</button>
    </form>
  </section>

  <section class="card">
    <h2>Sécurité</h2>
    <?php $authInfo = amz_auth_status(); ?>
    <?php if (!empty($authInfo['mustChange'])): ?>
      <div class="banner warn" style="margin-bottom:12px">
        <span class="dot warn"></span>
        <span>Mot de passe par défaut encore actif. Changez-le maintenant.</span>
      </div>
    <?php endif; ?>
    <form method="post" action="admin.php" class="admin-form">
      <input type="hidden" name="action" value="password">
      <label class="field">Mot de passe actuel
        <input type="password" name="current" required autocomplete="current-password">
      </label>
      <label class="field">Nouveau mot de passe (6 caractères minimum)
        <input type="password" name="new" required minlength="6" autocomplete="new-password">
      </label>
      <label class="field">Confirmer le nouveau mot de passe
        <input type="password" name="confirm" required minlength="6" autocomplete="new-password">
      </label>
      <button class="primary" type="submit">Changer le mot de passe</button>
    </form>

    <div class="hr"></div>
    <h2>Modes de salle</h2>
    <div class="check-list">
      <div class="check-row">
        <div class="mark">⛶</div>
        <div class="body">
          <div class="label">Plein écran</div>
          <div class="detail">Bouton disponible sur le portail : masque la barre d'adresse et les onglets.</div>
        </div>
      </div>
      <div class="check-row">
        <div class="mark">@</div>
        <div class="body">
          <div class="label">Dernière connexion admin</div>
          <div class="detail"><?= htmlspecialchars((string) ($authInfo['lastLoginAt'] ?? '—')) ?></div>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
  // Sélecteur visuel d'images (amélioration : le champ reste utilisable à la main)
  (function () {
    const input = document.getElementById('image-input');
    if (!input) return;
    document.querySelectorAll('.picker-item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        input.value = btn.getAttribute('data-image');
        document.querySelectorAll('.picker-item').forEach(function (b) { b.classList.remove('selected'); });
        btn.classList.add('selected');
        input.focus();
      });
    });
  })();
</script>

<?php amz_page_end(); ?>
