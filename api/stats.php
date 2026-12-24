<?php
/**
 * /api/stats.php — Statistiques des parties (étape 7)
 *
 * GET                       → rapport complet (période demandée + aujourd'hui/semaine/mois)
 * GET ?from=&to=            → plage personnalisée (AAAA-MM-JJ)
 * GET ?action=summary       → rapport seul, sans métadonnées (appels serveur à serveur)
 * GET ?action=export&format=csv|json  → téléchargement
 * GET ?action=diagnostics   → coordinateur, file d'attente, état du comptage
 * POST ?action=ingest       → reçoit les parties d'une autre machine (coordinateur)
 * POST ?action=reset        → réinitialisation NON destructive [admin + mot de passe]
 *                             scope=global (défaut) ou scope=machine&machineId=…
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/stats_model.php';
require_once __DIR__ . '/lib/central.php';

amz_handle_ping();

$method  = amz_method();
$action  = amz_q('action', 'report');

/** Valide une date AAAA-MM-JJ. */
function amz_stats_date(?string $value, string $fallback): string
{
    if ($value === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $fallback;
    }
    $ts = strtotime($value);
    return ($ts === false || date('Y-m-d', $ts) !== $value) ? $fallback : $value;
}

try {
    $registry = amz_registry_load();

    /* ================================================================ */
    /* Réception d'événements venus d'une autre machine                 */
    /* ================================================================ */
    if ($method === 'POST' && $action === 'ingest') {
        $input  = amz_input();
        $events = [];
        if (isset($input['events']) && is_array($input['events'])) {
            $events = $input['events'];
        } elseif (isset($input['event']) && is_array($input['event'])) {
            $events = [$input['event']];
        }
        if ($events === []) {
            amz_error('Aucun événement fourni', 422);
        }

        $accepted = 0;
        $rejected = [];
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            $r = amz_stats_ingest_event($event);
            if ($r['accepted']) {
                $accepted++;
            } else {
                $rejected[] = ['eventId' => $r['eventId'], 'reason' => $r['reason']];
            }
        }
        amz_json([
            'ok'       => true,
            'accepted' => $accepted,
            'rejected' => $rejected,
            'totals'   => amz_stats_load()['totals'] ?? null,
        ]);
    }

    /* ================================================================ */
    /* Réinitialisation (protégée)                                      */
    /* ================================================================ */
    if ($method === 'POST' && $action === 'reset') {
        amz_auth_require();
        $input = amz_input();
        /* Confirmation par mot de passe (décision D20, étape 8) */
        $password = (string) ($input['password'] ?? '');
        if (!amz_auth_check_password($password)) {
            amz_error('Mot de passe incorrect — réinitialisation refusée', 401);
        }

        $note  = (string) ($input['note'] ?? '');
        $scope = (string) ($input['scope'] ?? amz_q('scope') ?? 'global');

        /* Réinitialisation d'UNE machine (étape 11) */
        if ($scope === 'machine') {
            $machineId = trim((string) ($input['machineId'] ?? amz_q('machineId') ?? ''));
            $machine   = null;
            foreach ((array) $registry['machines'] as $m) {
                if ((string) $m['id'] === $machineId) {
                    $machine = $m;
                    break;
                }
            }
            if ($machine === null) {
                amz_error('Machine inconnue : ' . $machineId, 404);
            }
            $stats = amz_stats_reset_machine(
                (string) $machine['id'],
                'admin',
                $note,
                (string) ($machine['name'] ?? $machine['id'])
            );
            @unlink(JsonStore::path('health-cache.json'));
            amz_ok([
                'message' => 'Compteurs de « ' . ($machine['name'] ?? $machine['id']) . ' » remis à zéro — les autres machines et l\'historique sont intacts',
                'scope'   => 'machine',
                'machineId' => $machine['id'],
                'stats'   => amz_stats_report($stats),
            ]);
        }

        $stats = amz_stats_reset('admin', $note);
        @unlink(JsonStore::path('health-cache.json'));   // l'état du parc sera recalculé
        amz_ok([
            'message' => 'Compteurs réinitialisés — l\'historique est conservé',
            'scope'   => 'global',
            'stats'   => amz_stats_report($stats),
        ]);
    }

    if ($method !== 'GET') {
        amz_error('Méthode non autorisée', 405);
    }

    /* ================================================================ */
    /* Diagnostic                                                       */
    /* ================================================================ */
    if ($action === 'diagnostics') {
        $central = amz_central_info($registry);
        amz_json([
            'ok'          => true,
            'central'     => $central,
            'queue'       => amz_queue_status(),
            'counting'    => amz_stats_load()['counting'] ?? null,
            'serverTime'  => date('c'),
            'timezone'    => date_default_timezone_get(),
        ]);
    }

    /* ================================================================ */
    /* Lecture consolidée                                               */
    /* ================================================================ */
    $presets = amz_stats_presets();
    $from = amz_stats_date(amz_q('from'), $presets['month']['from']);
    $to   = amz_stats_date(amz_q('to'), date('Y-m-d'));
    if (strtotime($from) > strtotime($to)) {
        [$from, $to] = [$to, $from];
    }

    /* Tentative de vidage de la file locale (au plus toutes les 20 s) */
    try {
        amz_queue_flush($registry);
    } catch (Throwable) {
        // jamais bloquant
    }

    $consolidated = amz_stats_consolidated($registry, $from, $to);
    $stats  = $consolidated['stats'];
    $report = $consolidated['report'] ?? amz_stats_report((array) $stats, $from, $to);

    /* --- Export --- */
    if ($action === 'export') {
        $format = strtolower((string) (amz_q('format') ?? 'csv'));
        $stamp  = date('Ymd-His');
        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="amz-statistiques-' . $stamp . '.json"');
            echo json_encode([
                'generatedAt' => date('c'),
                'range'       => $report['range'],
                'report'      => $report,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="amz-statistiques-' . $stamp . '.csv"');
        echo "\xEF\xBB\xBF";                       // BOM : accents corrects dans Excel
        echo $stats !== null
            ? amz_stats_csv((array) $stats, $from, $to)
            : amz_stats_csv_from_report($report);
        exit;
    }

    /* --- Réponse --- */
    $payload = [
        'ok'         => true,
        'source'     => $consolidated['source'],       // central | local
        'central'    => [
            'url'      => $consolidated['central']['url'] ?? null,
            'isSelf'   => (bool) ($consolidated['central']['isSelf'] ?? true),
            'mode'     => $consolidated['central']['mode'] ?? 'hybrid',
            'reachable'=> ($consolidated['source'] === 'central'),
            'error'    => $consolidated['error'] ?? null,
        ],
        'queue'      => $consolidated['queue'],
        'stats'      => $report,
        'serverTime' => date('c'),
        'timezone'   => date_default_timezone_get(),
    ];

    if ($action === 'summary') {
        amz_json(['ok' => true, 'source' => $payload['source'], 'stats' => $report, 'serverTime' => $payload['serverTime']]);
    }

    amz_json($payload);
} catch (RuntimeException $e) {
    amz_error($e->getMessage(), 500);
} catch (Throwable $e) {
    amz_error('Erreur serveur : ' . $e->getMessage(), 500);
}
