<?php
/**
 * Moteur de comptage des parties — règle AMZ v3
 * =============================================
 * Une partie est comptée UNIQUEMENT lorsque l'application de jeu (Electron)
 * accuse réception de la configuration et répond HTTP 200 ou 202.
 *
 * Aucun autre signal n'est compté : ni l'ouverture du portail, ni la sélection
 * des joueurs, ni la fin de partie. Un lancement refusé, un jeu éteint, un
 * moteur qui répond 404/500 ou qui ne répond pas du tout ne comptent pas.
 */
declare(strict_types=1);

const AMZ_STATS_FILE   = 'games.json';
const AMZ_STATS_ARCHIVE = 'games-archive.json';
const AMZ_ACCEPTED_CODES = [200, 202];
const AMZ_MAX_EVENTS   = 5000;
const AMZ_MAX_ATTEMPTS = 300;
const AMZ_DEDUP_WINDOW_SEC = 5;

function amz_stats_default(): array
{
    return [
        'version'    => 3,
        'counting'   => [
            'rule'     => 'electron_http_200_202',
            'accepted' => AMZ_ACCEPTED_CODES,
            'label'    => 'Partie comptée = configuration acceptée par l\'application de jeu (HTTP 200 ou 202).',
            'updatedAt'=> date('c'),
        ],
        'resetAt'    => date('c'),
        'lastEventAt'=> null,
        'totals'     => ['all' => 0, 'byMachine' => []],
        'periods'    => [],
        'events'     => [],
        'attempts'   => [],
        'seenEventIds' => [],
        'resets'     => [],
    ];
}

function amz_stats_load(): array
{
    $stats = JsonStore::read(AMZ_STATS_FILE, amz_stats_default());
    $default = amz_stats_default();
    foreach ($default as $key => $value) {
        if (!array_key_exists($key, $stats)) {
            $stats[$key] = $value;
        }
    }
    return $stats;
}

/**
 * Comptabilise (ou non) un lancement.
 *
 * @param array{machineId:string,gameId:string,gameTitle:string,ip:string} $machine
 * @param array{httpCode:int,latencyMs:int,error:?string,body:string}      $electron
 * @param array<string,mixed>                                             $meta  joueurs, durée, eventId, source
 * @return array<string,mixed> résultat du comptage
 */
function amz_stats_record_launch(array $machine, array $electron, array $meta = []): array
{
    $httpCode  = (int) ($electron['httpCode'] ?? 0);
    $counted   = in_array($httpCode, AMZ_ACCEPTED_CODES, true);
    $now       = date('c');
    $day       = date('Y-m-d');
    $eventId   = (string) ($meta['eventId'] ?? '');
    if ($eventId === '') {
        $eventId = 'evt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    }
    $payloadHash = (string) ($meta['payloadHash'] ?? '');

    $result = [
        'counted'   => false,
        'duplicate' => false,
        'eventId'   => $eventId,
        'httpCode'  => $httpCode,
        'reason'    => '',
        'totals'    => null,
    ];

    $written = JsonStore::update(AMZ_STATS_FILE, function (array $stats) use (
        $machine, $electron, $meta, $counted, $now, $day, $eventId, $payloadHash, &$result
    ): array {
        $events = (array) ($stats['events'] ?? []);

        /* --- 1. Dédoublonnage --- */
        $seen = (array) ($stats['seenEventIds'] ?? []);
        if (in_array($eventId, $seen, true)) {
            $result['duplicate'] = true;
            $result['reason']    = 'Événement déjà comptabilisé';
            return $stats;
        }
        if ($payloadHash !== '') {
            $last = end($events);
            if (is_array($last)
                && ($last['payloadHash'] ?? null) === $payloadHash
                && (time() - (int) strtotime((string) ($last['at'] ?? 'now'))) <= AMZ_DEDUP_WINDOW_SEC) {
                $result['duplicate'] = true;
                $result['reason']    = 'Lancement identique il y a moins de ' . AMZ_DEDUP_WINDOW_SEC . ' s';
                return $stats;
            }
        }

        /* --- 2. Refus : on garde une trace de diagnostic, sans compter --- */
        if (!$counted) {
            $attempts = (array) ($stats['attempts'] ?? []);
            $attempts[] = [
                'eventId'   => $eventId,
                'machineId' => $machine['machineId'] ?? null,
                'gameId'    => $machine['gameId'] ?? null,
                'ip'        => $machine['ip'] ?? null,
                'httpCode'  => (int) ($electron['httpCode'] ?? 0),
                'latencyMs' => (int) ($electron['latencyMs'] ?? 0),
                'error'     => $electron['error'] ?? null,
                'body'      => mb_substr((string) ($electron['body'] ?? ''), 0, 300),
                'at'        => $now,
                'counted'   => false,
            ];
            $stats['attempts'] = array_slice($attempts, -AMZ_MAX_ATTEMPTS);
            $result['reason'] = $electron['error'] !== null
                ? 'Application de jeu injoignable : ' . $electron['error']
                : 'L\'application de jeu a répondu HTTP ' . ($electron['httpCode'] ?? 0) . ' — lancement non compté';
            return $stats;
        }

        /* --- 3. Comptage effectif --- */
        $machineId = (string) ($machine['machineId'] ?? $machine['gameId'] ?? 'inconnue');
        $event = [
            'id'          => $eventId,
            'machineId'   => $machineId,
            'gameId'      => $machine['gameId'] ?? $machineId,
            'gameTitle'   => $machine['gameTitle'] ?? null,
            'name'        => $machine['name'] ?? null,
            'ip'          => $machine['ip'] ?? null,
            'httpCode'    => (int) ($electron['httpCode'] ?? 0),
            'latencyMs'   => (int) ($electron['latencyMs'] ?? 0),
            'players'     => (int) ($meta['playersCount'] ?? 0),
            'duration'    => (int) ($meta['duration'] ?? 0),
            'at'          => $now,
            'source'      => (string) ($meta['source'] ?? ''),
            'payloadHash' => $payloadHash,
            'counted'     => true,
        ];

        $events[] = $event;
        if (count($events) > AMZ_MAX_EVENTS) {
            $archived = array_splice($events, 0, count($events) - AMZ_MAX_EVENTS);
            $archive  = JsonStore::read(AMZ_STATS_ARCHIVE, []);
            $archive  = array_merge(is_array($archive) ? $archive : [], $archived);
            JsonStore::write(AMZ_STATS_ARCHIVE, array_slice($archive, -20000));
        }
        $stats['events'] = array_values($events);

        $totals = (array) ($stats['totals'] ?? ['all' => 0, 'byMachine' => []]);
        $totals['all'] = (int) ($totals['all'] ?? 0) + 1;
        $totals['byMachine'][$machineId] = (int) ($totals['byMachine'][$machineId] ?? 0) + 1;
        $stats['totals'] = $totals;

        $periods = (array) ($stats['periods'] ?? []);
        $periods[$day]['total'] = (int) ($periods[$day]['total'] ?? 0) + 1;
        $periods[$day]['byMachine'][$machineId] = (int) ($periods[$day]['byMachine'][$machineId] ?? 0) + 1;
        $hourKey = (int) date('G');
        $periods[$day]['byHour'][$hourKey] = (int) ($periods[$day]['byHour'][$hourKey] ?? 0) + 1;
        $stats['periods'] = $periods;

        $seen[] = $eventId;
        $stats['seenEventIds'] = array_slice($seen, -AMZ_MAX_EVENTS);
        $stats['lastEventAt'] = $now;

        $result['counted'] = true;
        $result['event']   = $event;               // remis à l'appelant : transmission au coordinateur
        $result['reason']  = 'Configuration acceptée par le jeu (HTTP ' . ($electron['httpCode'] ?? 0) . ') — partie comptée';
        $result['totals']  = $totals;
        return $stats;
    }, amz_stats_default());

    $result['stats'] = $written;
    return $result;
}

/** Réinitialisation NON destructive : nouvelle origine, historique conservé. */
function amz_stats_reset(string $by = 'admin', string $note = ''): array
{
    return JsonStore::update(AMZ_STATS_FILE, function (array $stats) use ($by, $note): array {
        $resets   = (array) ($stats['resets'] ?? []);
        $resets[] = [
            'at'           => date('c'),
            'by'           => $by,
            'note'         => $note,
            'totalAtReset' => (int) ($stats['totals']['all'] ?? 0),
            'previousResetAt'=> $stats['resetAt'] ?? null,
        ];
        $stats['resets']   = $resets;
        $stats['resetAt']  = date('c');
        $stats['totals']   = ['all' => 0, 'byMachine' => []];
        $stats['periods']  = [];
        return $stats;
    }, amz_stats_default());
}

/** Compteur du jour + total courant (utilisé dès le lancement d'un jeu). */
function amz_stats_quick(array $stats): array
{
    $day = date('Y-m-d');
    return [
        'total'      => (int) ($stats['totals']['all'] ?? 0),
        'today'      => (int) ($stats['periods'][$day]['total'] ?? 0),
        'byMachine'  => (array) ($stats['totals']['byMachine'] ?? []),
        'lastEventAt'=> $stats['lastEventAt'] ?? null,
        'resetAt'    => $stats['resetAt'] ?? null,
    ];
}

/* ====================================================================== */
/* Agrégations (étape 7)                                                   */
/* ====================================================================== */

/**
 * Calcule les totaux d'une période à partir des agrégats quotidiens
 * (`periods`), qui ne sont jamais tronqués — contrairement à `events`.
 *
 * @param array<string,mixed> $stats
 * @return array<string,mixed>
 */
function amz_stats_aggregate(array $stats, string $from, string $to): array
{
    $periods  = (array) ($stats['periods'] ?? []);
    $byMachine = [];
    $series   = [];
    $hours    = array_fill(0, 24, 0);
    $total    = 0;

    $cursor = strtotime($from . ' 00:00:00');
    $end    = strtotime($to . ' 23:59:59');
    if ($cursor === false || $end === false || $cursor > $end) {
        return ['total' => 0, 'byMachine' => [], 'series' => [], 'hours' => $hours, 'days' => 0];
    }

    $guard = 0;
    while ($cursor <= $end && $guard < 4000) {
        $day = date('Y-m-d', $cursor);
        $entry = $periods[$day] ?? null;
        $dayTotal = (int) ($entry['total'] ?? 0);
        $total += $dayTotal;

        foreach ((array) ($entry['byMachine'] ?? []) as $machineId => $count) {
            $byMachine[$machineId] = (int) ($byMachine[$machineId] ?? 0) + (int) $count;
        }
        foreach ((array) ($entry['byHour'] ?? []) as $hour => $count) {
            $h = (int) $hour;
            if ($h >= 0 && $h < 24) {
                $hours[$h] += (int) $count;
            }
        }

        $series[] = [
            'date'      => $day,
            'total'     => $dayTotal,
            'byMachine' => (array) ($entry['byMachine'] ?? []),
        ];

        $cursor = strtotime('+1 day', $cursor);
        $guard++;
    }

    return [
        'total'     => $total,
        'byMachine' => $byMachine,
        'series'    => $series,
        'hours'     => $hours,
        'days'      => count($series),
    ];
}

/** Bornes prêtes à l'emploi : aujourd'hui, semaine (7 j), mois, tout. */
function amz_stats_presets(): array
{
    $today = date('Y-m-d');
    return [
        'today' => ['label' => "Aujourd'hui",   'from' => $today, 'to' => $today],
        'week'  => ['label' => '7 derniers jours', 'from' => date('Y-m-d', strtotime('-6 days')), 'to' => $today],
        'month' => ['label' => 'Ce mois',        'from' => date('Y-m-01'), 'to' => $today],
        'all'   => ['label' => 'Tout',           'from' => date('Y-m-d', strtotime('-365 days')), 'to' => $today],
    ];
}

/** Résumé complet pour la page de statistiques et le tableau de bord. */
function amz_stats_report(array $stats, ?string $from = null, ?string $to = null): array
{
    $presets = amz_stats_presets();
    $from = $from ?: $presets['month']['from'];
    $to   = $to   ?: $presets['month']['to'];

    $range = amz_stats_aggregate($stats, $from, $to);

    $presetTotals = [];
    foreach ($presets as $key => $preset) {
        $agg = ($key === 'all')
            ? ['total' => (int) ($stats['totals']['all'] ?? 0), 'byMachine' => (array) ($stats['totals']['byMachine'] ?? [])]
            : amz_stats_aggregate($stats, $preset['from'], $preset['to']);
        $presetTotals[$key] = [
            'label' => $preset['label'],
            'from'  => $preset['from'],
            'to'    => $preset['to'],
            'total' => (int) ($agg['total'] ?? 0),
            'byMachine' => (array) ($agg['byMachine'] ?? []),
        ];
    }

    /* Tableau par machine sur la plage demandée */
    $machines = [];
    foreach ((array) ($range['byMachine'] ?? []) as $machineId => $count) {
        $machines[] = ['machineId' => $machineId, 'total' => (int) $count];
    }
    usort($machines, static fn(array $a, array $b): int => $b['total'] <=> $a['total']);

    return [
        'range'      => ['from' => $from, 'to' => $to, 'days' => (int) $range['days']],
        'total'      => (int) $range['total'],
        'byMachine'  => $range['byMachine'],
        'machines'   => $machines,
        'series'     => $range['series'],
        'hours'      => $range['hours'],
        'presets'    => $presetTotals,
        'allTime'    => (int) ($stats['totals']['all'] ?? 0),
        'allByMachine' => (array) ($stats['totals']['byMachine'] ?? []),
        'resetAt'    => $stats['resetAt'] ?? null,
        'lastEventAt'=> $stats['lastEventAt'] ?? null,
        'resets'     => array_slice(array_reverse((array) ($stats['resets'] ?? [])), 0, 10),
        'eventsCount'=> count((array) ($stats['events'] ?? [])),
        'attemptsCount' => count((array) ($stats['attempts'] ?? [])),
        'counting'   => $stats['counting'] ?? null,
    ];
}

/** Export CSV depuis un rapport déjà agrégé (source = coordinateur). */
function amz_stats_csv_from_report(array $report): string
{
    $series = (array) ($report['series'] ?? []);
    $machineIds = array_keys((array) ($report['byMachine'] ?? []));
    sort($machineIds);

    $lines = [implode(';', array_merge(['date', 'total'], $machineIds))];
    foreach ($series as $row) {
        $cells = [(string) ($row['date'] ?? ''), (string) (int) ($row['total'] ?? 0)];
        foreach ($machineIds as $id) {
            $cells[] = (string) (int) ($row['byMachine'][$id] ?? 0);
        }
        $lines[] = implode(';', $cells);
    }
    $lines[] = implode(';', array_merge(['TOTAL', (string) (int) ($report['total'] ?? 0)], array_map(
        static fn(string $id): string => (string) (int) ($report['byMachine'][$id] ?? 0),
        $machineIds
    )));

    return implode("\r\n", $lines) . "\r\n";
}

/** Export CSV (une ligne par jour) — pour les rapports mensuels. */
function amz_stats_csv(array $stats, string $from, string $to): string
{
    $agg = amz_stats_aggregate($stats, $from, $to);
    $machineIds = array_keys((array) $agg['byMachine']);
    sort($machineIds);

    $header = array_merge(['date', 'total'], $machineIds);
    $lines = [implode(';', $header)];
    foreach ($agg['series'] as $row) {
        $cells = [$row['date'], (string) $row['total']];
        foreach ($machineIds as $id) {
            $cells[] = (string) ((int) ($row['byMachine'][$id] ?? 0));
        }
        $lines[] = implode(';', $cells);
    }
    $lines[] = implode(';', array_merge(['TOTAL', (string) $agg['total']], array_map(
        static fn(string $id): string => (string) (int) ($agg['byMachine'][$id] ?? 0),
        $machineIds
    )));

    return implode("\r\n", $lines) . "\r\n";
}

/**
 * Reçoit un événement venu d'une autre machine (mode hybride) et l'intègre au
 * décompte consolidé. Refuse : les doublons, les non-200/202, et tout ce qui
 * précède la dernière réinitialisation.
 *
 * @param array<string,mixed> $event
 * @return array{accepted:bool,reason:string,eventId:?string}
 */
function amz_stats_ingest_event(array $event): array
{
    $eventId  = (string) ($event['id'] ?? '');
    $httpCode = (int) ($event['httpCode'] ?? 0);
    $machineId = (string) ($event['machineId'] ?? '');
    $at        = (string) ($event['at'] ?? date('c'));

    if ($eventId === '' || $machineId === '') {
        return ['accepted' => false, 'reason' => 'événement incomplet (id ou machineId manquant)', 'eventId' => $eventId ?: null];
    }
    if (!in_array($httpCode, AMZ_ACCEPTED_CODES, true)) {
        return ['accepted' => false, 'reason' => 'code HTTP ' . $httpCode . ' : une partie n\'est comptée que sur 200 ou 202', 'eventId' => $eventId];
    }

    $result = ['accepted' => false, 'reason' => '', 'eventId' => $eventId];

    JsonStore::update(AMZ_STATS_FILE, function (array $stats) use ($event, $eventId, $machineId, $at, &$result): array {
        $resetTs = (int) strtotime((string) ($stats['resetAt'] ?? '1970-01-01'));
        $eventTs = (int) strtotime($at);

        $seen = (array) ($stats['seenEventIds'] ?? []);
        if (in_array($eventId, $seen, true)) {
            $result['reason'] = 'déjà comptabilisé';
            return $stats;
        }
        if ($eventTs !== false && $eventTs < $resetTs) {
            $result['reason'] = 'antérieur à la réinitialisation du ' . ($stats['resetAt'] ?? '');
            return $stats;
        }

        $day = date('Y-m-d', $eventTs ?: time());
        $hour = (int) date('G', $eventTs ?: time());

        $events = (array) ($stats['events'] ?? []);
        $events[] = [
            'id'        => $eventId,
            'machineId' => $machineId,
            'gameId'    => (string) ($event['gameId'] ?? $machineId),
            'gameTitle' => $event['gameTitle'] ?? null,
            'name'      => $event['name'] ?? null,
            'ip'        => $event['ip'] ?? null,
            'httpCode'  => (int) $event['httpCode'],
            'latencyMs' => (int) ($event['latencyMs'] ?? 0),
            'players'   => (int) ($event['players'] ?? 0),
            'duration'  => (int) ($event['duration'] ?? 0),
            'at'        => $at,
            'source'    => 'coordinateur:relais',
            'counted'   => true,
        ];
        if (count($events) > AMZ_MAX_EVENTS) {
            $events = array_slice($events, -AMZ_MAX_EVENTS);
        }
        $stats['events'] = array_values($events);

        $totals = (array) ($stats['totals'] ?? ['all' => 0, 'byMachine' => []]);
        $totals['all'] = (int) ($totals['all'] ?? 0) + 1;
        $totals['byMachine'][$machineId] = (int) ($totals['byMachine'][$machineId] ?? 0) + 1;
        $stats['totals'] = $totals;

        $periods = (array) ($stats['periods'] ?? []);
        $periods[$day]['total'] = (int) ($periods[$day]['total'] ?? 0) + 1;
        $periods[$day]['byMachine'][$machineId] = (int) ($periods[$day]['byMachine'][$machineId] ?? 0) + 1;
        $periods[$day]['byHour'][$hour] = (int) ($periods[$day]['byHour'][$hour] ?? 0) + 1;
        $stats['periods'] = $periods;

        $seen[] = $eventId;
        $stats['seenEventIds'] = array_slice($seen, -AMZ_MAX_EVENTS);
        if ($stats['lastEventAt'] === null || strtotime($at) > (int) strtotime((string) $stats['lastEventAt'])) {
            $stats['lastEventAt'] = $at;
        }

        $result['accepted'] = true;
        $result['reason']   = 'intégré';
        return $stats;
    }, amz_stats_default());

    return $result;
}
