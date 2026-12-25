<?php
/**
 * launch.php — page de lancement (fonctionne sans JavaScript)
 *
 * GET  ?machine=basket&test=1  → teste la liaison avec le jeu, sans compter
 * POST {gameTitle|machineId, pseudo1..4, duration} → lance la partie,
 *      affiche le résultat réel (code HTTP) et compte si 200/202.
 *
 * C'est aussi la cible de secours du formulaire de configuration : si le
 * JavaScript du poste d'arcade est désactivé, la partie se lance quand même.
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';
require_once __DIR__ . '/api/lib/launch_service.php';

$registry = amz_registry_load();
$method   = amz_method();

$needle = trim((string) ($_POST['machineId'] ?? $_POST['gameTitle'] ?? $_GET['machine'] ?? ''));
$machine = amz_find_machine($registry, $needle);

$result = null;
$error  = null;
$eventPush  = null;      // mode grand événement : envoi de la configuration
$eventCfg   = null;

/* ---------------- Mode grand événement : on prépare la borne ----------------
   GET ?machine=basket&event=1 → envoie { mode événement, temps d'un tour } à
   l'application de jeu. Ce n'est PAS un lancement : aucune partie n'est
   comptée, les joueurs choisissent leur nombre et appuient sur START. */
if ($machine !== null && $method === 'GET' && amz_q('event') !== null) {
    $eventCfg  = amz_event_machine($machine);
    $eventPush = amz_event_push($machine, $registry);
}

/* ---------------- Liaison testée à blanc ---------------- */
if ($machine !== null && $method === 'GET' && amz_q('test') !== null) {
    $result = amz_launch_service($registry, $machine, ['test' => true], ['dryRun' => true]);
}

/* ---------------- Lancement réel ---------------- */
if ($machine !== null && $method === 'POST') {
    $pseudos = [];
    foreach (['pseudo1', 'pseudo2', 'pseudo3', 'pseudo4'] as $key) {
        $value = trim((string) ($_POST[$key] ?? ''));
        if ($value !== '') {
            $pseudos[$key] = $value;
        }
    }
    $payload = $pseudos + [
        'duration' => (int) ($_POST['duration'] ?? $_POST['gametime'] ?? 0),
    ];
    if (empty($machine['enabled'])) {
        $error = 'Cette machine est désactivée dans le registre.';
    } else {
        try {
            $result = amz_launch_service($registry, $machine, $payload, [
                'eventId' => trim((string) ($_POST['eventId'] ?? '')),
            ]);
        } catch (Throwable $e) {
            $error = 'Erreur serveur : ' . $e->getMessage();
        }
    }
}

$counted = $result !== null && !empty($result['counted']);
$accepted = $result !== null && !empty($result['accepted']);
$machineName = $machine['name'] ?? ($needle !== '' ? $needle : 'machine inconnue');

amz_page_start(
    $counted ? 'Partie lancée' : ($result !== null ? 'Lancement non compté' : 'Lancement'),
    'index.php',
    ''
);
?>

<?php if ($machine === null): ?>
  <div class="card">
    <h2>Machine inconnue</h2>
    <p class="small muted">Aucune machine ne correspond à « <?= htmlspecialchars($needle) ?> » dans le registre.</p>
    <a class="btn primary" href="index.php">← Retour au portail</a>
  </div>

<?php elseif ($error !== null): ?>
  <div class="card">
    <h2>Lancement impossible</h2>
    <p class="small" style="color:var(--err)"><?= htmlspecialchars($error) ?></p>
    <a class="btn" href="index.php">← Retour au portail</a>
  </div>

<?php elseif ($eventPush !== null): ?>
  <section class="card event-card">
    <div class="spread">
      <h2><?= $eventPush['ok'] ? 'Mode grand événement envoyé' : 'Application injoignable' ?></h2>
      <span class="pill <?= $eventPush['ok'] ? 'ok' : 'err' ?>"><?= htmlspecialchars((string) $machine['name']) ?></span>
    </div>

    <?php if ($eventPush['ok']): ?>
      <p class="small" style="margin-top:8px">
        La borne est prête : aucune saisie de nom n'est nécessaire.
      </p>
      <div class="grid cols-3" style="margin-top:12px">
        <div class="kpi"><span class="val"><?= (int) $eventCfg['turnSeconds'] ?></span><span class="lab">secondes par tour</span></div>
        <div class="kpi"><span class="val">1 → 4</span><span class="lab">bouton JOUEURS (broche 7)</span></div>
        <div class="kpi"><span class="val">START</span><span class="lab">bouton de la borne (broche 6)</span></div>
      </div>
      <ol class="small" style="margin:14px 0 0;padding-left:18px;line-height:1.7">
        <li>Le joueur appuie sur <strong>JOUEURS</strong> : l'écran affiche « CHOISIR NOMBRE DE JOUEURS ».</li>
        <li>Chaque nouvel appui incrémente 1 → 2 → 3 → 4 → 1 ; <strong>START</strong> s'allume.</li>
        <li><strong>START</strong> lance la partie. Les deux boutons sont ensuite inactifs.</li>
        <li>À la fin, l'application enregistre la partie ; <strong>JOUEURS</strong> redevient actif pour la suivante.</li>
      </ol>
      <p class="small muted" style="margin-top:12px">
        Les parties jouées sont visibles dans <a href="evenement.php">Événement</a>
        (récupération automatique à l'ouverture de la page).
      </p>
    <?php else: ?>
      <p class="small" style="color:var(--err);margin-top:8px">
        Aucune réponse de l'application de jeu (HTTP <?= (int) $eventPush['httpCode'] ?>).
        Vérifiez que le jeu est lancé sur ce PC, puis réessayez.
        <?php if ($eventPush['error'] !== null): ?>
          <br><span class="muted"><?= htmlspecialchars((string) $eventPush['error']) ?></span>
        <?php endif; ?>
      </p>
      <p class="small muted" style="margin-top:8px">
        Adresse essayée : <span class="mono"><?= htmlspecialchars($eventPush['target']) ?></span>
      </p>
    <?php endif; ?>

    <div class="row" style="margin-top:16px">
      <a class="btn primary" href="evenement.php">Voir l'événement</a>
      <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $machine['id'])) ?>&amp;event=1">Renvoyer</a>
      <a class="btn ghost" href="index.php">← Retour au portail</a>
    </div>
  </section>
<?php elseif ($counted): ?>
  <?php /* Rechargement automatique du portail après 8 s : le poste est prêt pour la partie suivante */ ?>
  <meta http-equiv="refresh" content="8;url=index.php?launched=<?= htmlspecialchars((string) $machine['id']) ?>">
  <div class="card" style="max-width:720px;margin:0 auto;text-align:center;padding:34px">
    <div style="font-size:56px;line-height:1">🏁</div>
    <h2 style="justify-content:center;color:var(--ok);font-size:15px;letter-spacing:.18em">PARTIE LANCÉE</h2>
    <p style="font-size:20px;margin:6px 0 2px"><strong><?= htmlspecialchars((string) $machineName) ?></strong></p>
    <p class="small muted">Le jeu a accepté la configuration (HTTP <?= (int) $result['electron']['httpCode'] ?>)
      en <?= (int) $result['electron']['latencyMs'] ?> ms.</p>
    <div class="grid cols-3" style="margin:22px 0">
      <div class="kpi"><span class="val"><?= (int) $result['quick']['today'] ?></span><span class="lab">parties aujourd'hui</span></div>
      <div class="kpi"><span class="val"><?= (int) ($result['quick']['byMachine'][$machine['id']] ?? 0) ?></span><span class="lab">sur cette machine</span></div>
      <div class="kpi"><span class="val"><?= (int) $result['quick']['total'] ?></span><span class="lab">total du parc</span></div>
    </div>
    <p class="small muted">Joueurs : <?= (int) $result['players'] ?> · Durée : <?= (int) $result['duration'] ?> min</p>
    <div class="row" style="justify-content:center;margin-top:18px">
      <a class="btn primary" href="index.php">Retour au portail</a>
      <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $machine['id'])) ?>">Relancer une partie</a>
    </div>
    <p class="small muted" style="margin-top:16px">Retour automatique au portail dans 8 secondes.</p>
  </div>

<?php elseif ($result !== null && !empty($result['dryRun'])): ?>
  <div class="card" style="max-width:760px;margin:0 auto">
    <div class="row" style="margin-bottom:10px">
      <span class="pill <?= $accepted ? 'ok' : 'err' ?>"><span class="dot <?= $accepted ? 'ok' : 'err' ?>"></span>
        <?= $accepted ? 'liaison établie' : 'liaison impossible' ?></span>
      <span class="pill"><?= htmlspecialchars((string) $machineName) ?></span>
      <span class="pill">HTTP <?= (int) $result['electron']['httpCode'] ?></span>
      <span class="pill idle">test — rien n'a été compté</span>
    </div>
    <p><?= htmlspecialchars((string) ($result['message'] ?? '')) ?></p>
    <div class="grid cols-2" style="margin-top:14px">
      <div><div class="lab small muted">Cible testée</div><div class="mono small"><?= htmlspecialchars((string) $result['target']) ?></div></div>
      <div><div class="lab small muted">Latence</div><div class="mono small"><?= (int) $result['electron']['latencyMs'] ?> ms</div></div>
    </div>
    <?php if (!empty($result['electron']['body'])): ?>
      <pre class="json" style="margin-top:14px"><?= htmlspecialchars(substr((string) $result['electron']['body'], 0, 300)) ?></pre>
    <?php endif; ?>
    <div class="row" style="margin-top:16px">
      <a class="btn primary" href="index.php">← Retour au portail</a>
      <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $machine['id'])) ?>&amp;test=1">Retester</a>
    </div>
  </div>

<?php elseif ($result !== null): ?>
  <div class="card" style="max-width:760px;margin:0 auto">
    <div class="row" style="margin-bottom:10px">
      <span class="pill err"><span class="dot err"></span> non comptée</span>
      <span class="pill"><?= htmlspecialchars((string) $machineName) ?></span>
      <span class="pill <?= $accepted ? 'ok' : 'warn' ?>">HTTP <?= (int) $result['electron']['httpCode'] ?></span>
    </div>
    <p><?= htmlspecialchars((string) ($result['message'] ?? '')) ?></p>
    <p class="small muted"><?= htmlspecialchars((string) ($result['electron']['error'] ?? '')) ?></p>
    <pre class="json"><?= htmlspecialchars((string) $result['target'] . "\n" . substr((string) $result['electron']['body'], 0, 300)) ?></pre>
    <div class="row" style="margin-top:16px">
      <a class="btn primary" href="index.php">← Retour au portail</a>
      <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $machine['id'])) ?>&amp;test=1">Retester la liaison</a>
    </div>
  </div>

<?php else: ?>
  <div class="card" style="max-width:760px;margin:0 auto">
    <h2>Lancer une partie</h2>
    <p class="small muted">Machine : <strong><?= htmlspecialchars((string) $machineName) ?></strong> ·
      cible : <span class="mono"><?= htmlspecialchars(amz_machine_public($machine, $registry)['launchEndpoint']) ?></span></p>
    <form method="post" action="launch.php" style="display:flex;flex-direction:column;gap:12px;margin-top:14px">
      <input type="hidden" name="machineId" value="<?= htmlspecialchars((string) $machine['id']) ?>">
      <div class="grid cols-2">
        <label class="field">Joueur 1<input name="pseudo1" autocomplete="off" required></label>
        <label class="field">Joueur 2<input name="pseudo2" autocomplete="off"></label>
      </div>
      <label class="field">Durée (minutes)
        <input name="duration" type="number" min="1" max="120" value="10">
      </label>
      <div class="row">
        <button class="primary" type="submit">Lancer la partie</button>
        <a class="btn ghost" href="launch.php?machine=<?= htmlspecialchars(urlencode((string) $machine['id'])) ?>&amp;test=1">Tester la liaison</a>
        <a class="btn ghost" href="index.php">Annuler</a>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php amz_page_end(); ?>
