<?php
/**
 * Coordination entre machines (décision D2 : mode hybride)
 * =======================================================
 * - Chaque machine écrit ses parties dans son propre data/games.json.
 * - Elle les transmet aussi au coordinateur (192.168.1.202), qui tient le
 *   décompte consolidé.
 * - Si le coordinateur est éteint : l'événement part dans data/queue-local.json
 *   et sera renvoyé automatiquement à son retour. **Aucune partie perdue.**
 * - Les lectures (page statistiques, tableau de bord) privilégient le
 *   coordinateur ; à défaut, elles affichent les données locales et le disent.
 */
declare(strict_types=1);

const AMZ_QUEUE_FILE   = 'queue-local.json';
const AMZ_FLUSH_MIN_SEC = 20;

/** Identité du coordinateur vue depuis ce serveur. */
function amz_central_info(array $registry): array
{
    $url   = (string) ($registry['central']['baseUrl'] ?? '');
    $host  = (string) (parse_url($url, PHP_URL_HOST) ?: '');
    $port  = (int) (parse_url($url, PHP_URL_PORT) ?: 80);
    $mode  = (string) ($registry['central']['mode'] ?? 'hybrid');

    $ownPort = (int) ($_SERVER['SERVER_PORT'] ?? 80);
    $ownIps  = amz_local_ips();
    $hostIsLocal = $host === '' || in_array($host, $ownIps, true);

    return [
        'url'    => $url,
        'host'   => $host,
        'port'   => $port,
        'mode'   => $mode,
        'isSelf' => $hostIsLocal && ($port === $ownPort || $port === 80),
        'ownIps' => $ownIps,
        'ownPort'=> $ownPort,
    ];
}

/** Toutes les adresses possibles de ce serveur. */
function amz_local_ips(): array
{
    $ips = [];
    foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            $ips[] = (string) $_SERVER[$key];
        }
    }
    $name = @gethostname();
    if ($name) {
        $resolved = @gethostbynamel($name);
        if (is_array($resolved)) {
            $ips = array_merge($ips, $resolved);
        }
    }
    $ips[] = '127.0.0.1';
    $ips[] = 'localhost';
    return array_values(array_unique(array_filter($ips)));
}

/* ---------------------------------------------------------------------- */
/* File d'attente locale                                                   */
/* ---------------------------------------------------------------------- */

function amz_queue_load(): array
{
    $queue = JsonStore::read(AMZ_QUEUE_FILE, ['items' => [], 'lastFlushAt' => null, 'lastError' => null]);
    if (!isset($queue['items']) || !is_array($queue['items'])) {
        $queue['items'] = [];
    }
    return $queue;
}

function amz_queue_push(array $event, ?string $error = null): void
{
    JsonStore::update(AMZ_QUEUE_FILE, function (array $queue) use ($event, $error): array {
        $items = (array) ($queue['items'] ?? []);
        foreach ($items as $item) {
            if (($item['event']['id'] ?? null) === ($event['id'] ?? null)) {
                return $queue;                       // déjà en attente
            }
        }
        $items[] = ['event' => $event, 'queuedAt' => date('c'), 'error' => $error];
        $queue['items'] = array_slice($items, -1000);   // garde-fou
        $queue['lastError'] = $error;
        return $queue;
    }, ['items' => [], 'lastFlushAt' => null, 'lastError' => null]);
}

/**
 * Envoie un événement au coordinateur.
 * @return array{forwarded:bool,queued:bool,reason:string,httpCode:int}
 */
function amz_central_forward(array $registry, array $event): array
{
    $central = amz_central_info($registry);
    if ($central['isSelf'] || $central['url'] === '') {
        return ['forwarded' => false, 'queued' => false, 'reason' => 'ce serveur est le coordinateur', 'httpCode' => 0];
    }

    $endpoint = rtrim($central['url'], '/') . '/api/stats.php?action=ingest';
    $response = amz_post_json($endpoint, ['event' => $event, 'from' => (string) ($event['source'] ?? '')], 2500);

    if ($response['reachable'] && (int) $response['httpCode'] === 200 && is_array($response['json']) && ($response['json']['ok'] ?? false)) {
        return ['forwarded' => true, 'queued' => false, 'reason' => 'transmis au coordinateur', 'httpCode' => 200];
    }

    amz_queue_push($event, $response['error'] ?? ('HTTP ' . $response['httpCode']));
    return [
        'forwarded' => false,
        'queued'    => true,
        'reason'    => 'coordinateur injoignable — événement mis en file locale',
        'httpCode'  => (int) $response['httpCode'],
    ];
}

/** Renvoie les événements en attente (au plus 50 par passage). */
function amz_queue_flush(array $registry, bool $force = false): array
{
    $central = amz_central_info($registry);
    if ($central['isSelf'] || $central['url'] === '') {
        return ['sent' => 0, 'remaining' => 0, 'skipped' => 'coordinateur local'];
    }

    $queue = amz_queue_load();
    $items = (array) ($queue['items'] ?? []);
    if ($items === []) {
        return ['sent' => 0, 'remaining' => 0, 'skipped' => 'file vide'];
    }

    $last = $queue['lastFlushAt'] ?? null;
    if (!$force && $last !== null && (time() - (int) strtotime($last)) < AMZ_FLUSH_MIN_SEC) {
        return ['sent' => 0, 'remaining' => count($items), 'skipped' => 'trop tôt (throttle)'];
    }

    $batch = array_slice($items, 0, 50);
    $endpoint = rtrim($central['url'], '/') . '/api/stats.php?action=ingest';
    $response = amz_post_json($endpoint, ['events' => array_map(static fn(array $i): array => $i['event'], $batch)], 4000);

    $ok = $response['reachable'] && (int) $response['httpCode'] === 200 && is_array($response['json']) && ($response['json']['ok'] ?? false);
    if (!$ok) {
        JsonStore::update(AMZ_QUEUE_FILE, function (array $q) use ($response): array {
            $q['lastFlushAt'] = date('c');
            $q['lastError']   = $response['error'] ?? ('HTTP ' . $response['httpCode']);
            return $q;
        }, ['items' => []]);
        return ['sent' => 0, 'remaining' => count($items), 'error' => $response['error'] ?? ('HTTP ' . $response['httpCode'])];
    }

    $updated = JsonStore::update(AMZ_QUEUE_FILE, function (array $q) use ($batch): array {
        $sentIds = array_map(static fn(array $i): string => (string) ($i['event']['id'] ?? ''), $batch);
        $q['items'] = array_values(array_filter((array) ($q['items'] ?? []), static function (array $item) use ($sentIds): bool {
            return !in_array((string) ($item['event']['id'] ?? ''), $sentIds, true);
        }));
        $q['lastFlushAt'] = date('c');
        $q['lastError']   = null;
        return $q;
    }, ['items' => []]);

    return ['sent' => count($batch), 'remaining' => count((array) ($updated['items'] ?? []))];
}

/** État de la file pour les écrans de diagnostic. */
function amz_queue_status(): array
{
    $queue = amz_queue_load();
    return [
        'pending'     => count((array) ($queue['items'] ?? [])),
        'lastFlushAt' => $queue['lastFlushAt'] ?? null,
        'lastError'   => $queue['lastError'] ?? null,
        'oldestAt'    => $queue['items'][0]['queuedAt'] ?? null,
    ];
}

/* ---------------------------------------------------------------------- */
/* Lecture consolidée                                                      */
/* ---------------------------------------------------------------------- */

/**
 * Récupère les statistiques : chez le coordinateur en priorité, sinon en local.
 * @return array{stats:array,source:string,central:array,queue:array}
 */
function amz_stats_consolidated(array $registry, ?string $from = null, ?string $to = null, int $timeoutMs = 3000): array
{
    $central = amz_central_info($registry);
    $queue   = amz_queue_status();

    if (!$central['isSelf'] && $central['url'] !== '' && $central['mode'] !== 'local') {
        $query = ['action' => 'summary'];
        if ($from !== null) { $query['from'] = $from; }
        if ($to !== null)   { $query['to']   = $to; }
        $endpoint = rtrim($central['url'], '/') . '/api/stats.php?' . http_build_query($query);

        $response = amz_probe($endpoint, $timeoutMs);
        if ($response['reachable'] && (int) $response['httpCode'] === 200
            && is_array($response['json']) && !empty($response['json']['stats'])) {
            return [
                'report'    => (array) $response['json']['stats'],   // rapport déjà agrégé par le coordinateur
                'stats'     => null,
                'source'    => 'central',
                'central'   => $central,
                'queue'     => $queue,
                'latencyMs' => $response['latencyMs'],
            ];
        }
        return [
            'report'  => null,
            'stats'   => amz_stats_load(),
            'source'  => 'local',
            'central' => $central,
            'queue'   => $queue,
            'error'   => $response['error'] ?? ('HTTP ' . $response['httpCode']),
        ];
    }

    return ['report' => null, 'stats' => amz_stats_load(), 'source' => 'local', 'central' => $central, 'queue' => $queue];
}
