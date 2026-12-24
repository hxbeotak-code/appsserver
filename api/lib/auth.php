<?php
/**
 * Authentification de l'administration (étape 2 + interface à l'étape 6).
 * - Mot de passe haché (password_hash / PASSWORD_DEFAULT) dans data/auth.json
 * - Session PHP httpOnly, SameSite=Lax
 * - Mot de passe initial : amz2026 (mustChange = true)
 */
declare(strict_types=1);

const AMZ_DEFAULT_PASSWORD = 'amz2026';
const AMZ_AUTH_FILE        = 'auth.json';

function amz_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('AMZGM');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $secure,
    ]);
    @session_start();
}

/** Crée data/auth.json au premier lancement (mot de passe par défaut). */
function amz_auth_boot(): array
{
    if (!JsonStore::exists(AMZ_AUTH_FILE)) {
        $data = [
            'passwordHash' => password_hash(AMZ_DEFAULT_PASSWORD, PASSWORD_DEFAULT),
            'mustChange'   => true,
            'updatedAt'    => date('c'),
            'lastLoginAt'  => null,
            'loginFailures' => [],
        ];
        try {
            JsonStore::write(AMZ_AUTH_FILE, $data);
        } catch (Throwable) {
            // dossier data/ non inscriptible : l'API répondra 503 plus loin
        }
        return $data;
    }
    return JsonStore::read(AMZ_AUTH_FILE, []);
}

function amz_auth_is_admin(): bool
{
    amz_session_start();
    return ($_SESSION['amz_admin'] ?? false) === true;
}

function amz_auth_status(): array
{
    $auth = amz_auth_boot();
    return [
        'authenticated' => amz_auth_is_admin(),
        'mustChange'    => (bool) ($auth['mustChange'] ?? false),
        'defaultPassword' => AMZ_DEFAULT_PASSWORD,
        'updatedAt'     => $auth['updatedAt'] ?? null,
        'lastLoginAt'   => $auth['lastLoginAt'] ?? null,
    ];
}

/**
 * Vérifie un mot de passe sans ouvrir de session (étape 8 : confirmation
 * demandée avant une réinitialisation des compteurs).
 * Le compteur d'échecs est partagé avec la page de connexion.
 */
function amz_auth_check_password(string $password): bool
{
    $auth  = amz_auth_boot();
    $hash  = (string) ($auth['passwordHash'] ?? '');
    $now   = time();
    $fails = array_values(array_filter(
        (array) ($auth['loginFailures'] ?? []),
        static fn($t) => is_numeric($t) && ($now - (int) $t) < 300
    ));
    if (count($fails) >= 8 && ($now - (int) max($fails)) < 60) {
        return false;
    }
    if ($hash === '' || !password_verify($password, $hash)) {
        $fails[] = $now;
        $auth['loginFailures'] = array_slice($fails, -20);
        JsonStore::write(AMZ_AUTH_FILE, $auth);
        return false;
    }
    if ($fails !== []) {
        $auth['loginFailures'] = [];
        JsonStore::write(AMZ_AUTH_FILE, $auth);
    }
    return true;
}

/** Anti-bruteforce simple : 8 échecs → 60 s de blocage. */
function amz_auth_login(string $password): array
{
    $auth = amz_auth_boot();
    $now  = time();
    $fails = array_values(array_filter(
        (array) ($auth['loginFailures'] ?? []),
        static fn($t) => is_numeric($t) && ($now - (int) $t) < 300
    ));
    if (count($fails) >= 8 && ($now - (int) max($fails)) < 60) {
        return ['ok' => false, 'error' => 'Trop de tentatives. Réessayez dans une minute.', 'code' => 429];
    }
    $hash = (string) ($auth['passwordHash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        $fails[] = $now;
        $auth['loginFailures'] = array_slice($fails, -20);
        JsonStore::write(AMZ_AUTH_FILE, $auth);
        return ['ok' => false, 'error' => 'Mot de passe incorrect', 'code' => 401];
    }
    amz_session_start();
    session_regenerate_id(true);
    $_SESSION['amz_admin']    = true;
    $_SESSION['amz_login_at'] = $now;

    $auth['loginFailures'] = [];
    $auth['lastLoginAt']   = date('c');
    JsonStore::write(AMZ_AUTH_FILE, $auth);

    return ['ok' => true];
}

function amz_auth_logout(): void
{
    amz_session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
    }
    @session_destroy();
}

function amz_auth_set_password(string $new, bool $keepSession = true): void
{
    if (mb_strlen($new) < 6) {
        throw new InvalidArgumentException('Le mot de passe doit contenir au moins 6 caractères');
    }
    $auth = amz_auth_boot();
    $auth['passwordHash'] = password_hash($new, PASSWORD_DEFAULT);
    $auth['mustChange']   = false;
    $auth['updatedAt']    = date('c');
    $auth['loginFailures'] = [];
    JsonStore::write(AMZ_AUTH_FILE, $auth);
    if ($keepSession) {
        amz_session_start();
        $_SESSION['amz_admin'] = true;
    }
}

/** Barrière des écritures : toute modification passe par ici. */
function amz_auth_require(): void
{
    if (!amz_auth_is_admin()) {
        amz_error('Authentification administrateur requise', 401, ['needLogin' => true]);
    }
}
