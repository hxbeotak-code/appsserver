<?php
/**
 * views/config.php — ÉCRAN 2/2 : GAME CONFIGURATION (refonte étape 10)
 *
 * Trois corrections par rapport à la version précédente :
 *   1. le nombre de joueurs choisi à l'écran 1 est réellement pris en compte
 *      (avant, js/config.js l'ignorait dès que l'URL contenait « gmname ») ;
 *   2. la durée porte le nom attendu par launch.php : une partie lancée SANS
 *      JavaScript est maintenant comptée avec la bonne durée ;
 *   3. le retour arrière pointe vers nbplayers.php (le lien .html était mort).
 *
 * Les champs sont générés par PHP : le nombre de joueurs, les durées et le nom
 * de la machine viennent du registre, jamais du code.
 */
declare(strict_types=1);
if (!defined('AMZ_ROOT')) {
    require_once dirname(__DIR__) . '/api/lib/bootstrap.php';
}
require_once dirname(__DIR__) . '/api/lib/launch_service.php';

$registry = amz_registry_load();
$gmname   = (string) (amz_q('gmname') ?? '');

$machine = $gmname !== '' ? amz_find_machine($registry, $gmname) : null;
if ($machine === null) {
    foreach ($registry['machines'] as $m) {
        if (!empty($m['enabled'])) {
            $machine = $m;
            break;
        }
    }
}

$rules    = $machine !== null ? amz_machine_rules($machine) : ['maxPlayers' => 4, 'durations' => [], 'durationOptional' => true, 'durationUnit' => 'min'];
$maxP     = max(1, (int) $rules['maxPlayers']);
$nbPlayers = (int) (amz_q('nbplayers') ?? 2);
$nbPlayers = max(1, min($maxP, $nbPlayers));
$durations = (array) $rules['durations'];

$gmEsc    = htmlspecialchars((string) ($machine['gameTitle'] ?? $gmname), ENT_QUOTES);
$name     = htmlspecialchars((string) ($machine['shortName'] ?? $machine['name'] ?? 'Jeu'), ENT_QUOTES);
$image    = (string) ($machine['image'] ?? '');
$machineEsc = htmlspecialchars((string) ($machine['id'] ?? ''), ENT_QUOTES);
$eventId  = 'evt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));

/* Registre minimal pour le JavaScript (aucune requête réseau) */
$registryJs = [];
foreach ($registry['machines'] as $m) {
    $registryJs[] = [
        'id'      => $m['id'],
        'title'   => $m['gameTitle'] ?? $m['id'],
        'name'    => $m['name'],
        'ip'      => $m['ip'],
        'port'    => (int) ($m['electronPort'] ?? 3000),
        'enabled' => (bool) ($m['enabled'] ?? true),
    ];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#070a10">
  <title><?= $name ?> · Configuration · AMZ</title>
  <link rel="stylesheet" href="../css/theme.css">
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%23ff5c00'/><text x='16' y='22' font-size='14' font-family='sans-serif' font-weight='bold' text-anchor='middle' fill='%2304150f'>AMZ</text></svg>">
</head>
<body class="setup-body">
<header class="setup-top">
  <a class="setup-brand" href="../index.php">
    <span class="setup-mark">AMZ</span>
    <span class="setup-brand-txt"><strong>GAME MANAGER</strong><small>mise en place de la partie</small></span>
  </a>
  <div class="setup-steps" aria-label="Étape 2 sur 2">
    <span class="setup-step">1 · Joueurs</span>
    <span class="setup-step is-on">2 · Partie</span>
  </div>
  <a class="btn ghost" href="nbplayers.php?gmname=<?= $gmEsc ?>">← Joueurs</a>
</header>

<main class="setup-main">
  <section class="setup-intro">
    <?php if ($image !== '' && is_file(AMZ_ROOT . '/' . $image)): ?>
      <img class="setup-thumb" src="<?= htmlspecialchars($image) ?>" alt="">
    <?php endif; ?>
    <div>
      <span class="eyebrow"><span></span> <?= $name ?> · <?= $nbPlayers ?> joueur<?= $nbPlayers > 1 ? 's' : '' ?></span>
      <h1>CONFIGURATION DE LA PARTIE</h1>
      <p class="muted">
        <?php if ($durations !== []): ?>
          Choisissez la durée<?= $rules['durationUnit'] === 's/tour' ? ' d\'un tour' : '' ?>, puis saisissez les noms.
        <?php else: ?>
          Saisissez les noms des joueurs.
        <?php endif; ?>
        La machine <strong><?= htmlspecialchars((string) ($machine['name'] ?? '')) ?></strong>
        (<span class="mono"><?= htmlspecialchars((string) ($machine['ip'] ?? '')) ?></span>) va recevoir la partie.
      </p>
    </div>
  </section>

  <form id="formpseudo" method="post" action="../launch.php" class="setup-form">
    <input type="hidden" name="machineId" value="<?= $machineEsc ?>">
    <input type="hidden" name="eventId" value="<?= htmlspecialchars($eventId, ENT_QUOTES) ?>">
    <input type="hidden" name="gameId" value="<?= htmlspecialchars((string) ($machine['gameId'] ?? ''), ENT_QUOTES) ?>">
    <input type="hidden" name="nbPlayers" value="<?= $nbPlayers ?>">
    <input type="hidden" name="durationUnit" value="<?= htmlspecialchars((string) $rules['durationUnit'], ENT_QUOTES) ?>">

    <?php if ($durations !== []): ?>
      <section class="setup-block">
        <h2 class="setup-block-title">Durée<?= $rules['durationUnit'] === 's/tour' ? ' d\'un tour' : '' ?></h2>
        <div class="setup-durations">
          <?php foreach ($durations as $i => $opt): $id = 'duree-' . $i; ?>
            <input class="setup-radio" type="radio" id="<?= $id ?>" name="duration"
                   value="<?= (int) $opt['value'] ?>" <?= $i === 0 ? 'checked' : '' ?>>
            <label class="setup-duration" for="<?= $id ?>"><?= htmlspecialchars((string) $opt['label']) ?></label>
          <?php endforeach; ?>
          <?php if (!empty($rules['durationOptional'])): ?>
            <input class="setup-radio" type="radio" id="duree-libre" name="duration" value="0">
            <label class="setup-duration" for="duree-libre">libre</label>
          <?php endif; ?>
        </div>
        <?php if ($rules['durationUnit'] === 's/tour'): ?>
          <p class="setup-note">Le jeu enchaîne 5 tours par joueur : la valeur est la durée d'un tour.</p>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <input type="hidden" name="duration" value="0">
    <?php endif; ?>

    <section class="setup-block">
      <h2 class="setup-block-title">Noms des joueurs</h2>
      <div class="setup-players">
        <?php for ($i = 1; $i <= $nbPlayers; $i++): ?>
          <label class="field">
            Joueur <?= $i ?><?= $i === 1 ? ' *' : '' ?>
            <input type="text" name="pseudo<?= $i ?>" id="pseudo<?= $i ?>" autocomplete="off"
                   maxlength="20" placeholder="Pseudo <?= $i ?>" <?= $i === 1 ? 'required' : '' ?>>
          </label>
        <?php endfor; ?>
      </div>
      <p class="setup-note">Les noms vides sont ignorés par le jeu. Seul le premier est obligatoire.</p>
    </section>

    <div class="setup-actions">
      <button type="submit" id="sendBtn" class="btn btn-launch">▶ LANCER LA PARTIE</button>
      <a class="btn ghost" href="nbplayers.php?gmname=<?= $gmEsc ?>">← Retour</a>
      <span class="setup-legend">
        Une partie n'est comptée que si le jeu confirme le lancement (HTTP 200 ou 202).
      </span>
    </div>
  </form>
</main>

<footer class="setup-foot">
  <span>© AMZ Elite Entertainment</span>
  <span class="muted"><?= htmlspecialchars((string) ($machine['name'] ?? '')) ?> · <?= htmlspecialchars((string) ($machine['ip'] ?? '')) ?></span>
</footer>

<script>
  window.AMZ_GAME_REGISTRY = <?= json_encode($registryJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  window.AMZ_CURRENT_GAME  = <?= json_encode((string) ($machine['gameTitle'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
  window.AMZ_NB_PLAYERS    = <?= $nbPlayers ?>;
  window.AMZ_CURRENT_UNIT  = <?= json_encode((string) $rules['durationUnit'], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="../js/apiService.js"></script>
<script src="../js/setup.js"></script>
</body>
</html>
