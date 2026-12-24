<?php
/**
 * /api/health.php — État du parc (étape 4)
 *
 * GET                → sonde toutes les machines (cache 5 s)
 * GET ?force=1       → force une nouvelle vérification
 * GET ?ids=basket    → sonde une seule machine
 * GET ?light=1       → réponse allégée (badges du portail)
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/health.php';

amz_handle_ping();

if (amz_method() !== 'GET') {
    amz_error('Méthode non autorisée', 405);
}

try {
    $registry = amz_registry_load();
    $ids = null;
    if (amz_q('ids') !== null) {
        $ids = array_values(array_filter(array_map('trim', explode(',', (string) amz_q('ids')))));
    }

    $health = amz_health_states($registry, [
        'force'     => amz_q('force') !== null,
        'ids'       => $ids,
        'timeoutMs' => (int) ($registry['settings']['healthTimeoutMs'] ?? 2500),
    ]);

    if (amz_q('light') !== null) {
        $health['machines'] = array_map(static function (array $m): array {
            return [
                'id'    => $m['id'],
                'name'  => $m['name'],
                'ip'    => $m['ip'],
                'state' => $m['state'],
                'label' => $m['label'],
                'color' => $m['color'],
                'alert' => $m['alert'],
                'portal' => ['reachable' => $m['portal']['reachable'], 'latencyMs' => $m['portal']['latencyMs']],
                'electron' => ['reachable' => $m['electron']['reachable'], 'latencyMs' => $m['electron']['latencyMs']],
            ];
        }, $health['machines']);
        $health['alerts'] = array_map(static fn(array $m): string => (string) $m['id'], $health['alerts']);
    }

    amz_json($health);
} catch (RuntimeException $e) {
    amz_error($e->getMessage(), 500);
} catch (Throwable $e) {
    amz_error('Erreur serveur : ' . $e->getMessage(), 500);
}
