<?php
/**
 * /api/launch.php — Lancement d'un jeu et comptage des parties (règle v3)
 * ======================================================================
 * POST {machineId|gameId|gameTitle, payload:{...}, eventId?}
 *      → transmet la configuration au jeu ; partie comptée seulement si le
 *        jeu répond HTTP 200 ou 202.
 * POST ?action=test  → mesure la liaison sans compter
 * GET                → état du compteur + 20 derniers lancements
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/launch_service.php';

amz_handle_ping();

try {
    $method = amz_method();

    /* ---------------- Lecture : compteur + historique ---------------- */
    if ($method === 'GET') {
        $stats = amz_stats_load();
        amz_json([
            'ok'        => true,
            'counting'  => $stats['counting'],
            'quick'     => amz_stats_quick($stats),
            'recent'    => array_slice(array_reverse((array) $stats['events']), 0, 20),
            'attempts'  => array_slice(array_reverse((array) $stats['attempts']), 0, 20),
        ]);
    }

    if ($method !== 'POST') {
        amz_error('Méthode non autorisée', 405);
    }

    $input    = amz_input();
    $action   = amz_q('action', 'launch');
    $registry = amz_registry_load();

    $needle = (string) ($input['machineId'] ?? $input['gameId'] ?? $input['gameTitle'] ?? amz_q('machine') ?? '');
    $machine = amz_find_machine($registry, $needle);

    if ($machine === null) {
        amz_error('Machine introuvable dans le registre (' . $needle . ')', 404);
    }
    if (empty($machine['enabled'])) {
        amz_error('Machine désactivée : ' . ($machine['name'] ?? $machine['id']), 409);
    }

    $payload = is_array($input['payload'] ?? null) ? $input['payload'] : [];
    $result  = amz_launch_service($registry, $machine, $payload, [
        'eventId' => trim((string) ($input['eventId'] ?? '')),
        'dryRun'  => ($action === 'test'),
    ]);

    $electron = $result['electron'];
    $base = [
        'machine' => [
            'id'   => $machine['id'],
            'name' => $machine['name'] ?? $machine['id'],
            'ip'   => $machine['ip'],
        ],
        'electron' => [
            'url'       => $result['target'],
            'httpCode'  => $electron['httpCode'],
            'latencyMs' => $electron['latencyMs'],
            'error'     => $electron['error'],
            'body'      => mb_substr((string) $electron['body'], 0, 400),
        ],
        'players'  => $result['players'],
        'duration' => $result['duration'],
    ];

    /* ---------------- Test à blanc ---------------- */
    if (!empty($result['dryRun'])) {
        amz_json(array_merge($base, [
            'ok'       => true,
            'counted'  => false,
            'dryRun'   => true,
            'accepted' => $result['accepted'],
            'message'  => $result['accepted']
                ? 'Liaison OK : le jeu répondrait HTTP ' . $electron['httpCode'] . ' et la partie serait comptée'
                : ($electron['error'] ?? 'Le jeu a répondu HTTP ' . $electron['httpCode'] . ' — ne compterait pas'),
        ]));
    }

    /* ---------------- Partie comptée ---------------- */
    if ($result['counted']) {
        amz_json(array_merge($base, [
            'ok'        => true,
            'counted'   => true,
            'duplicate' => $result['duplicate'],
            'eventId'   => $result['eventId'],
            'message'   => $result['message'],
            'forward'   => $result['forward'],
            'counter'   => [
                'total'        => (int) $result['quick']['total'],
                'today'        => (int) $result['quick']['today'],
                'machineTotal' => (int) ($result['quick']['byMachine'][$machine['id']] ?? 0),
            ],
        ]));
    }

    /* ---------------- Doublon ---------------- */
    if ($result['duplicate']) {
        amz_json(array_merge($base, [
            'ok'        => true,
            'counted'   => false,
            'duplicate' => true,
            'eventId'   => $result['eventId'],
            'message'   => $result['message'],
            'counter'   => ['total' => (int) $result['quick']['total'], 'today' => (int) $result['quick']['today']],
        ]));
    }

    /* ---------------- Lancement non compté ---------------- */
    amz_json(array_merge($base, [
        'ok'      => true,
        'counted' => false,
        'eventId' => $result['eventId'],
        'message' => $result['message'],
        'hint'    => $electron['error'] !== null
            ? 'Vérifiez que le PC de jeu est allumé et que l\'application du jeu est lancée.'
            : 'Le serveur du jeu a répondu, mais n\'a pas accepté la configuration.',
        'counter' => ['total' => (int) $result['quick']['total'], 'today' => (int) $result['quick']['today']],
    ]));
} catch (RuntimeException $e) {
    amz_error($e->getMessage(), 500);
} catch (Throwable $e) {
    amz_error('Erreur serveur : ' . $e->getMessage(), 500);
}
