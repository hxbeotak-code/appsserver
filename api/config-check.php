<?php
/**
 * /api/config-check.php — Diagnostic d'installation au format JSON (étape 2)
 * La logique est dans api/lib/diagnostics.php, partagée avec la page diagnostic.php.
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/diagnostics.php';

amz_handle_ping();

$result = amz_run_diagnostics();

amz_json([
    'ok'         => $result['summary']['failed'] === 0,
    'summary'    => $result['summary'],
    'checks'     => $result['checks'],
    'paths'      => ['root' => AMZ_ROOT, 'data' => AMZ_DATA],
    'timezone'   => date_default_timezone_get(),
    'serverTime' => date('c'),
]);
