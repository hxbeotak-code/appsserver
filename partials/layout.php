<?php
/**
 * Gabarit commun des pages (en-tête + navigation + pied de page).
 * La navigation n'affiche que les pages réellement présentes sur le disque :
 * chaque étape du projet ajoute sa page sans casser les autres.
 */
declare(strict_types=1);

if (!defined('AMZ_ROOT')) {
    require_once dirname(__DIR__) . '/api/lib/bootstrap.php';
}

function amz_nav_items(): array
{
    $items = [
        'index.php'      => ['Portail', '⌂'],
        'dashboard.php'  => ['Tableau de bord', '▤'],
        'stats.php'      => ['Statistiques', '▦'],
        'evenement.php'  => ['Événement', '★'],
        'liaison.php'    => ['Liaison', '⚡'],
        'admin.php'      => ['Administration', '⚙'],
        'diagnostic.php' => ['Diagnostic', '✓'],
    ];
    $out = [];
    foreach ($items as $file => [$label, $icon]) {
        if (is_file(AMZ_ROOT . '/' . $file)) {
            $out[$file] = ['label' => $label, 'icon' => $icon];
        }
    }
    return $out;
}

function amz_page_start(string $title, string $active = '', string $subtitle = ''): void
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= htmlspecialchars($title) ?> · AMZ GAME MANAGER</title>
<link rel="stylesheet" href="css/theme.css">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%232ee6a8'/><text x='16' y='22' font-size='14' font-family='sans-serif' font-weight='bold' text-anchor='middle' fill='%2304150f'>AMZ</text></svg>">
</head>
<body>
<header class="topbar">
  <div class="brand">
    <div class="brand-mark">AMZ</div>
    <div class="brand-txt">
      <strong>GAME MANAGER</strong>
      <span><?= htmlspecialchars($host) ?></span>
    </div>
  </div>
  <nav class="nav">
    <?php foreach (amz_nav_items() as $file => $item): ?>
      <a href="<?= htmlspecialchars($file) ?>" class="<?= $file === $active ? 'active' : '' ?>"><?= $item['icon'] ?> <?= htmlspecialchars($item['label']) ?></a>
    <?php endforeach; ?>
    <a href="api/config-check.php" target="_blank" rel="noopener">✚ Diagnostic JSON</a>
  </nav>
</header>
<main class="wrap">
<?php if ($title !== ''): ?>
  <div class="page-head">
    <h1><?= htmlspecialchars($title) ?></h1>
    <?php if ($subtitle !== ''): ?><p><?= htmlspecialchars($subtitle) ?></p><?php endif; ?>
  </div>
<?php endif; ?>
<?php
}

function amz_page_end(string $version = AMZ_VERSION): void
{
    ?>
</main>
<footer class="foot">
  <span>AMZ GAME MANAGER v<?= htmlspecialchars($version) ?></span>
  <span class="muted">·</span>
  <span id="foot-version" class="muted">serveur : <?= htmlspecialchars($_SERVER['SERVER_ADDR'] ?? '?') ?></span>
  <span class="muted">·</span>
  <span class="muted" id="foot-clock"></span>
</footer>
<script src="js/api.js"></script>
<script>
  (function () {
    const clock = document.getElementById('foot-clock');
    const tick = () => { if (clock) clock.textContent = new Date().toLocaleString('fr-FR'); };
    tick(); setInterval(tick, 1000);
  })();
</script>
</body>
</html>
<?php
}
