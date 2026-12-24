<?php
/**
 * views/nbplayers.php — ÉCRAN 1/2 : PLAYER SELECTION (refonte étape 10)
 *
 * Ce que l'opérateur voit : le jeu et la machine concernés, puis uniquement les
 * nombres de joueurs réellement possibles pour ce jeu (réglé dans
 * l'administration : 1-2 pour VOLTRUSH, 1-4 pour Basket et Connect 4…).
 *
 * Aucune ressource externe, aucun JavaScript nécessaire : chaque choix est un
 * lien vers l'écran 2.
 */
declare(strict_types=1);
if (!defined('AMZ_ROOT')) {
    require_once dirname(__DIR__) . '/api/lib/bootstrap.php';
}
require_once dirname(__DIR__) . '/api/lib/launch_service.php';

$registry = amz_registry_load();
$gmname   = (string) (amz_q('gmname') ?? '');

/* Sans clé de jeu, on prend la première machine active : l'écran reste utilisable. */
$machine = $gmname !== '' ? amz_find_machine($registry, $gmname) : null;
if ($machine === null) {
    foreach ($registry['machines'] as $m) {
        if (!empty($m['enabled'])) {
            $machine = $m;
            break;
        }
    }
}
$rules   = $machine !== null ? amz_machine_rules($machine) : ['players' => [1, 2, 3, 4], 'maxPlayers' => 4];
$gmEsc   = htmlspecialchars((string) ($machine['gameTitle'] ?? $gmname), ENT_QUOTES);
$name    = htmlspecialchars((string) ($machine['shortName'] ?? $machine['name'] ?? 'Jeu'), ENT_QUOTES);
$image   = (string) ($machine['image'] ?? '');
$players = $rules['players'];
$hints   = [1 => 'Solo', 2 => 'Duel', 3 => '3 joueurs', 4 => '4 joueurs'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#070a10">
  <title><?= $name ?> · Nombre de joueurs · AMZ</title>
  <link rel="stylesheet" href="../css/theme.css">
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%23ff5c00'/><text x='16' y='22' font-size='14' font-family='sans-serif' font-weight='bold' text-anchor='middle' fill='%2304150f'>AMZ</text></svg>">
</head>
<body class="setup-body">
<header class="setup-top">
  <a class="setup-brand" href="../index.php">
    <span class="setup-mark">AMZ</span>
    <span class="setup-brand-txt"><strong>GAME MANAGER</strong><small>mise en place de la partie</small></span>
  </a>
  <div class="setup-steps" aria-label="Étape 1 sur 2">
    <span class="setup-step is-on">1 · Joueurs</span>
    <span class="setup-step">2 · Partie</span>
  </div>
  <a class="btn ghost" href="../index.php">← Portail</a>
</header>

<main class="setup-main">
  <section class="setup-intro">
    <?php if ($image !== '' && is_file(AMZ_ROOT . '/' . $image)): ?>
      <img class="setup-thumb" src="<?= htmlspecialchars($image) ?>" alt="">
    <?php endif; ?>
    <div>
      <span class="eyebrow"><span></span> <?= $name ?></span>
      <h1>COMBIEN DE JOUEURS ?</h1>
      <p class="muted">Choisissez le nombre de joueurs, puis les noms et la durée sur l'écran suivant.</p>
    </div>
  </section>

  <div class="setup-choices">
    <?php foreach ($players as $n): ?>
      <a class="setup-choice" href="config.php?nbplayers=<?= (int) $n ?>&amp;gmname=<?= $gmEsc ?>">
        <span class="setup-choice-num"><?= (int) $n ?></span>
        <span class="setup-choice-label"><?= htmlspecialchars($hints[$n] ?? ($n . ' joueurs')) ?></span>
        <span class="setup-choice-go">Choisir →</span>
      </a>
    <?php endforeach; ?>
  </div>

  <p class="setup-note">
    Le nombre maximum de joueurs est réglé dans <a href="../admin.php">l'administration</a> pour chaque machine :
    aucun code à modifier.
  </p>
</main>

<footer class="setup-foot">
  <span>© AMZ Elite Entertainment</span>
  <span class="muted"><?= htmlspecialchars((string) ($machine['name'] ?? '')) ?> · <?= htmlspecialchars((string) ($machine['ip'] ?? '')) ?></span>
</footer>
</body>
</html>
