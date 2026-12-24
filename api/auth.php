<?php
/**
 * /api/auth.php — Session administrateur (étape 2)
 *
 * GET                       → état de la session
 * POST {password}           → connexion
 * POST ?action=logout       → déconnexion
 * POST ?action=password {"current","new"} → changement de mot de passe
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

amz_handle_ping();
$method = amz_method();

try {
    if ($method === 'GET') {
        amz_ok(['auth' => amz_auth_status()]);
    }

    if ($method !== 'POST') {
        amz_error('Méthode non autorisée', 405);
    }

    $action = amz_q('action', 'login');
    $input  = amz_input();

    if ($action === 'logout') {
        amz_auth_logout();
        amz_ok(['message' => 'Déconnecté', 'auth' => amz_auth_status()]);
    }

    if ($action === 'password') {
        amz_auth_require();
        $current = (string) ($input['current'] ?? '');
        $new     = (string) ($input['new'] ?? '');
        $auth    = amz_auth_boot();
        if (!password_verify($current, (string) ($auth['passwordHash'] ?? ''))) {
            amz_error('Mot de passe actuel incorrect', 403);
        }
        try {
            amz_auth_set_password($new);
        } catch (InvalidArgumentException $e) {
            amz_error($e->getMessage(), 422);
        }
        amz_ok(['message' => 'Mot de passe modifié', 'auth' => amz_auth_status()]);
    }

    $password = (string) ($input['password'] ?? '');
    if ($password === '') {
        amz_error('Mot de passe requis', 422);
    }
    $res = amz_auth_login($password);
    if (!$res['ok']) {
        amz_error($res['error'], $res['code']);
    }
    amz_ok([
        'message' => 'Connexion réussie',
        'auth'    => amz_auth_status(),
        'warning' => amz_auth_status()['mustChange']
            ? 'Mot de passe par défaut : changez-le depuis l\'administration'
            : null,
    ]);
} catch (Throwable $e) {
    amz_error('Erreur serveur : ' . $e->getMessage(), 500);
}
