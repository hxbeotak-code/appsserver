<?php
/**
 * Supervision du parc (étape 4)
 * =============================
 * Deux sondes par machine, en parallèle :
 *   1. le portail XAMPP          → http://<ip><appPath>api/version.php
 *   2. l'application de jeu      → http://<ip>:<port><healthPath>
 *
 * États (décision D10) :
 *   🟢 operational  portail + jeu répondent
 *   🟢 game-only    jeu répond, portail absent (le jeu fait foi)
 *   🟠 portal-only  portail répond, jeu muet
 *   🔴 down         aucun des deux
 *   ⚪ disabled     machine désactivée dans le registre
 *
 * Une machine 🔴 pendant 3 sondes consécutives passe en ALERTE.
 */
declare(strict_types=1);

const AMZ_HEALTH_CACHE   = 'health-cache.json';
const AMZ_HEALTH_STATE   = 'health-state.json';
const AMZ_ALERT_AFTER    = 3;

/** Sonde plusieurs URL en parallèle (curl_multi). @return array<string,array<string,mixed>> */
function amz_probe_multi(array $urls, int $timeoutMs = 2500): array
{
    $results = [];
    foreach ($urls as $key => $url) {
        $results[$key] = [
            'reachable' => false, 'httpCode' => 0, 'latencyMs' => 0,
            'json' => null, 'error' => null, 'url' => $url,
        ];
    }
    if (!function_exists('curl_multi_init')) {
        foreach ($urls as $key => $url) {
            $r = amz_probe($url, $timeoutMs);
            $results[$key] = array_merge($results[$key], [
                'reachable' => $r['reachable'], 'httpCode' => $r['httpCode'],
                'latencyMs' => $r['latencyMs'], 'json' => $r['json'], 'error' => $r['error'],
            ]);
        }
        return $results;
    }

    $multi = curl_multi_init();
    $handles = [];
    $start = microtime(true);

    foreach ($urls as $key => $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_TIMEOUT_MS        => max(300, $timeoutMs),
            CURLOPT_CONNECTTIMEOUT_MS => max(250, min($timeoutMs, 1500)),
            CURLOPT_FOLLOWLOCATION    => false,
            CURLOPT_SSL_VERIFYPEER    => false,
            CURLOPT_SSL_VERIFYHOST    => 0,
            CURLOPT_USERAGENT         => 'AMZ-GameManager/' . AMZ_VERSION,
            CURLOPT_HTTPHEADER        => ['Accept: application/json', 'Cache-Control: no-cache'],
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[$key] = $ch;
    }

    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 0.2);
        }
    } while ($running && $status === CURLM_OK
        && (microtime(true) - $start) * 1000 < $timeoutMs + 900);

    foreach ($handles as $key => $ch) {
        $body = curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $total = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        $error = curl_error($ch);
        $json = null;
        if (is_string($body) && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }
        $results[$key]['httpCode']  = $code;
        $results[$key]['latencyMs'] = $total;
        $results[$key]['json']      = $json;
        $results[$key]['reachable'] = $code > 0;
        $results[$key]['error']     = ($code === 0) ? ($error ?: 'aucune réponse') : null;
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
    return $results;
}

/** Détermine l'état à partir des deux sondes. */
function amz_health_state_of(array $portal, array $electron, bool $enabled): string
{
    if (!$enabled) {
        return 'disabled';
    }
    $portalOk   = !empty($portal['reachable']) && (int) $portal['httpCode'] >= 200 && (int) $portal['httpCode'] < 500;
    $electronOk = !empty($electron['reachable']) && (int) $electron['httpCode'] >= 200 && (int) $electron['httpCode'] < 300;

    if ($portalOk && $electronOk) {
        return 'operational';
    }
    if ($electronOk) {
        return 'game-only';      // D10 : le jeu fait foi, le portail n'est pas indispensable
    }
    if ($portalOk) {
        return 'portal-only';
    }
    return 'down';
}

/** Libellés et couleurs associés aux états. */
function amz_health_meta(string $state): array
{
    return match ($state) {
        'operational' => ['label' => 'Opérationnelle',           'short' => 'en ligne',            'color' => 'ok',   'level' => 3],
        'game-only'   => ['label' => 'Jeu actif',                'short' => 'portail non installé', 'color' => 'ok',   'level' => 3],
        'portal-only' => ['label' => 'Portail seul',             'short' => 'jeu indisponible',     'color' => 'warn', 'level' => 2],
        'down'        => ['label' => 'Hors service',             'short' => 'injoignable',          'color' => 'err',  'level' => 1],
        default       => ['label' => 'Désactivée',               'short' => 'désactivée',           'color' => 'idle', 'level' => 0],
    };
}

/**
 * Renvoie l'état du parc.
 *
 * @param array<string,mixed> $registry
 * @param array{timeoutMs?:int,maxAgeMs?:int,force?:bool,ids?:array<int,string>} $opts
 * @return array<string,mixed>
 */
function amz_health_states(array $registry, array $opts = []): array
{
    $maxAgeMs  = (int) ($opts['maxAgeMs'] ?? 5000);
    $force     = !empty($opts['force']);
    $onlyIds   = $opts['ids'] ?? null;
    $timeoutMs = (int) ($opts['timeoutMs'] ?? ($registry['settings']['healthTimeoutMs'] ?? 2500));

    /* ---------- Cache : évite de bombarder les machines ---------- */
    if (!$force && $onlyIds === null) {
        try {
            $cache = JsonStore::read(AMZ_HEALTH_CACHE, []);
            $age = time() - (int) strtotime((string) ($cache['checkedAt'] ?? '1970-01-01'));
            if (!empty($cache['payload']) && $age * 1000 <= $maxAgeMs) {
                $cache['payload']['cached'] = true;
                $cache['payload']['cacheAgeMs'] = $age * 1000;
                return $cache['payload'];
            }
        } catch (Throwable) {
            // cache illisible : on resonde
        }
    }

    /* ---------- Préparation des sondes ---------- */
    $machines = [];
    foreach ($registry['machines'] as $m) {
        if ($onlyIds !== null && !in_array((string) $m['id'], $onlyIds, true)) {
            continue;
        }
        $pub = amz_machine_public($m, $registry);
        $machines[] = ['raw' => $m, 'pub' => $pub];
    }

    $urls = [];
    foreach ($machines as $i => $entry) {
        if (empty($entry['raw']['enabled'])) {
            continue;                                  // machine désactivée : pas de sonde
        }
        $urls['portal_' . $i]   = $entry['pub']['serverProbeUrl'];
        $urls['electron_' . $i] = $entry['pub']['electronUrl'];
    }

    $started  = microtime(true);
    $probes   = $urls === [] ? [] : amz_probe_multi($urls, $timeoutMs);
    $duration = (int) round((microtime(true) - $started) * 1000);

    /* ---------- Construction du rapport + mémoire d'état ---------- */
    $stateStore = [];
    try {
        $stateStore = JsonStore::read(AMZ_HEALTH_STATE, []);
    } catch (Throwable) {
    }

    $report  = [];
    $summary = ['total' => count($machines), 'operational' => 0, 'game-only' => 0, 'portal-only' => 0, 'down' => 0, 'disabled' => 0, 'alerts' => 0];

    foreach ($machines as $i => $entry) {
        $raw     = $entry['raw'];
        $pub     = $entry['pub'];
        $id      = (string) $raw['id'];
        $enabled = !empty($raw['enabled']);
        $empty   = ['reachable' => false, 'httpCode' => 0, 'latencyMs' => 0, 'json' => null, 'error' => 'désactivée'];

        $portal   = $enabled ? ($probes['portal_' . $i] ?? $empty) : $empty;
        $electron = $enabled ? ($probes['electron_' . $i] ?? $empty) : $empty;

        $state = amz_health_state_of($portal, $electron, $enabled);
        $meta  = amz_health_meta($state);

        $previous = $stateStore[$id] ?? ['failures' => 0, 'lastOkAt' => null, 'alert' => false, 'alertSince' => null];
        $healthy  = in_array($state, ['operational', 'game-only'], true);

        /* Une machine désactivée volontairement n'accumule pas d'échec :
           elle ne doit jamais apparaître en alerte (étape 9). */
        $failures = ($healthy || !$enabled) ? 0 : ((int) ($previous['failures'] ?? 0) + 1);
        $alert    = $failures >= AMZ_ALERT_AFTER && $state === 'down';
        $alertSince = $previous['alertSince'] ?? null;
        if ($alert && $alertSince === null) {
            $alertSince = date('c');
        }
        if (!$alert) {
            $alertSince = null;
        }

        $stateStore[$id] = [
            'state'      => $state,
            'failures'   => $failures,
            'lastOkAt'   => $healthy ? date('c') : ($previous['lastOkAt'] ?? null),
            'lastCheckAt'=> date('c'),
            'alert'      => $alert,
            'alertSince' => $alertSince,
        ];

        $electronHealth = is_array($electron['json'] ?? null) ? $electron['json'] : [];
        $portalInfo     = is_array($portal['json'] ?? null) ? $portal['json'] : [];

        $report[] = [
            'id'          => $id,
            'name'        => (string) ($raw['name'] ?? $id),
            'ip'          => (string) $raw['ip'],
            'enabled'     => $enabled,
            'state'       => $state,
            'label'       => $meta['label'],
            'stateShort'  => $meta['short'],
            'color'       => $meta['color'],
            'alert'       => $alert,
            'failures'    => $failures,
            'lastOkAt'    => $stateStore[$id]['lastOkAt'],
            'portal'      => [
                'url'       => $pub['serverProbeUrl'],
                'reachable' => $enabled && $portal['reachable'] && (int) $portal['httpCode'] < 500,
                'httpCode'  => (int) $portal['httpCode'],
                'latencyMs' => (int) $portal['latencyMs'],
                'version'   => $portalInfo['version'] ?? null,
                'error'     => $portal['error'],
            ],
            'electron'    => [
                'url'       => $pub['electronUrl'],
                'reachable' => $electron['reachable'] && (int) $electron['httpCode'] >= 200 && (int) $electron['httpCode'] < 300,
                'httpCode'  => (int) $electron['httpCode'],
                'latencyMs' => (int) $electron['latencyMs'],
                'status'    => $electronHealth['status'] ?? null,
                'game'      => $electronHealth['game'] ?? null,
                'version'   => $electronHealth['version'] ?? null,
                'uptimeSec' => $electronHealth['uptimeSec'] ?? null,
                'lastGameAt'=> $electronHealth['lastGameAt'] ?? null,
                'error'     => $electron['error'],
            ],
        ];

        $summary[$state] = ($summary[$state] ?? 0) + 1;
        if ($alert) {
            $summary['alerts']++;
        }
    }

    usort($report, static fn(array $a, array $b): int => $a['name'] <=> $b['name']);

    $payload = [
        'ok'         => true,
        'checkedAt'  => date('c'),
        'durationMs' => $duration,
        'timeoutMs'  => $timeoutMs,
        'cached'     => false,
        'summary'    => $summary,
        'machines'   => $report,
        'alerts'     => array_values(array_filter($report, static fn(array $m): bool => !empty($m['alert']))),
    ];

    /* ---------- Persistance (cache + mémoire d'état) ---------- */
    if ($onlyIds === null) {
        try {
            JsonStore::write(AMZ_HEALTH_STATE, $stateStore);
            JsonStore::write(AMZ_HEALTH_CACHE, ['checkedAt' => $payload['checkedAt'], 'payload' => $payload]);
        } catch (Throwable) {
            // disque non inscriptible : la supervision reste fonctionnelle sans cache
        }
    }

    return $payload;
}

/** Résumé court pour les pages (une seule ligne). */
function amz_health_line(array $health): string
{
    $s = $health['summary'];
    $up = ($s['operational'] ?? 0) + ($s['game-only'] ?? 0);
    return $up . ' / ' . ($s['total'] ?? 0) . ' machine(s) en ligne';
}
