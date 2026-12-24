<?php
/**
 * login.php — Connexion administrateur (fonctionne sans JavaScript)
 *
 * GET                    → formulaire de connexion
 * POST {password, redirect} → ouvre la session puis revient à la page demandée
 * GET ?action=logout     → ferme la session
 */
declare(strict_types=1);
require_once __DIR__ . '/partials/layout.php';

/** N'accepte qu'un chemin local : pas de redirection ouverte. */
function amz_safe_redirect(?string $target, string $fallback = 'index.php'): string
{
    $t = trim((string) $target);
    if ($t === '' || preg_match('#^[a-z]+://#i', $t) || str_starts_with($t, '//') || str_contains($t, '..')) {
        return $fallback;
    }
    return ltrim($t, '/');
}

if (amz_method() === 'GET' && amz_q('action') === 'logout') {
    amz_auth_logout();
    header('Location: ' . amz_safe_redirect(amz_q('redirect'), 'index.php') . '?logout=1');
    exit;
}

$error = null;
$redirect = amz_safe_redirect($_POST['redirect'] ?? amz_q('redirect'), 'index.php');

if (amz_method() === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    try {
        $res = amz_auth_login($password);
        if ($res['ok']) {
            header('Location: ' . $redirect);
            exit;
        }
        $error = $res['error'];
    } catch (Throwable $e) {
        $error = 'Erreur serveur : ' . $e->getMessage();
    }
} elseif (amz_auth_is_admin()) {
    header('Location: ' . $redirect);
    exit;
}

$auth = amz_auth_status();

amz_page_start('', '');
?>
<div class="login-box">
  <div class="card">
    <div class="row" style="gap:12px;margin-bottom:18px">
      <div class="brand-mark">AMZ</div>
      <div>
        <strong style="letter-spacing:.14em;font-size:13px">ADMINISTRATION</strong><br>
        <span class="small muted">AMZ Game Manager</span>
      </div>
    </div>

    <?php if ($error !== null): ?>
      <div class="pill err" style="margin-bottom:14px"><span class="dot err"></span> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($auth['mustChange'])): ?>
      <div class="pill warn" style="margin-bottom:14px">mot de passe par défaut : <?= htmlspecialchars($auth['defaultPassword']) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" style="display:flex;flex-direction:column;gap:14px">
      <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
      <label class="field">Mot de passe
        <input type="password" name="password" required autofocus autocomplete="current-password" placeholder="••••••••">
      </label>
      <button class="primary" type="submit">Se connecter</button>
    </form>

    <p class="small muted" style="margin:16px 0 0">
      Cette protection couvre l'ajout, la modification et la suppression de machines,
      la réinitialisation des compteurs et les réglages du parc.
      La consultation du portail, de l'état des machines et des statistiques reste libre.
    </p>
  </div>
</div>
<?php amz_page_end(); ?>
