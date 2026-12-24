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
/* Le détail des parties est borné (rotation vers games-archive.json).
   La comptabilité, elle, repose sur les compteurs journaliers (periods),
   qui sont conservés sans limite : une ligne par jour et par machine. */
const AMZ_MAX_EVENTS   = 5000;
const AMZ_MAX_ATTEMPTS = 300;
const AMZ_DEDUP_WINDOW_SEC = 5;

/**
 * Enregistre UNE partie dans les compteurs journaliers (format v2, étape 11).
 *
 * Pour chaque jour et chaque machine on conserve :
 *   games / players          → totaux du jour pour cette machine
 *   hours / hoursPlayers     → répartition horaire PAR machine
 *
 * Conserver l'horaire par machine est indispensable : sans cela, remettre à
 * zéro une machine laisserait ses heures dans le total du parc.
 *
 * @return array{periods:array<string,mixed>,totals:array<string,mixed>}
 */
function amz_stats_add_to_periods(array $stats, string $machineId, string $day, int $hour, int $players): array
{
    $periods = (array) ($stats['periods'] ?? []);
    $entry   = (array) ($periods[$day] ?? []);

    /* Compatibilité : ancien format où byMachine[machine] était un simple entier */
    $machine = $entry['byMachine'][$machineId] ?? null;
    if (!is_array($machine)) {
        $machine = [
            'games'        => (int) (is_numeric($machine) ? $machine : 0),
            'players'      => 0,
            'hours'        => [],
            'hoursPlayers' => [],
        ];
        if ($machine['games'] > 0 && !empty($entry['byHour'])) {
            $machine['hours'] = array_map('intval', (array) $entry['byHour']);
        }
    }

    $key = (string) $hour;
    $machine['games']                      = (int) ($machine['games'] ?? 0) + 1;
    $machine['players']                    = (int) ($machine['players'] ?? 0) + $players;
    $machine['hours'][$key]                = (int) ($machine['hours'][$key] ?? 0) + 1;
    $machine['hoursPlayers'][$key]         = (int) ($machine['hoursPlayers'][$key] ?? 0) + $players;

    $entry['byMachine'][$machineId] = $machine;
    unset($entry['total'], $entry['players'], $entry['byHour'], $entry['byHourPlayers']);   // toujours dérivés
    $periods[$day] = $entry;

    $totals = (array) ($stats['totals'] ?? ['all' => 0, 'players' => 0, 'byMachine' => [], 'playersByMachine' => []]);
    $totals['all']     = (int) ($totals['all'] ?? 0) + 1;
    $totals['players'] = (int) ($totals['players'] ?? 0) + $players;
    $totals['byMachine'][$machineId]        = (int) ($totals['byMachine'][$machineId] ?? 0) + 1;
    $totals['playersByMachine'][$machineId] = (int) ($totals['playersByMachine'][$machineId] ?? 0) + $players;

    return ['periods' => $periods, 'totals' => $totals];
}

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
        // Époques de remise à zéro PAR MACHINE (étape 11) : { machineId: ISO }
        'machineResets' => [],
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
            'durationUnit'=> (string) ($meta['durationUnit'] ?? ''),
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

        $playersCount = max(0, (int) ($meta['playersCount'] ?? 0));
        $added = amz_stats_add_to_periods($stats, $machineId, $day, (int) date('G'), $playersCount);
        $stats['periods'] = $added['periods'];
        $stats['totals']  = $added['totals'];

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
            'scope'        => 'global',
            'at'           => date('c'),
            'by'           => $by,
            'note'         => $note,
            'totalAtReset' => (int) ($stats['totals']['all'] ?? 0),
            'previousResetAt'=> $stats['resetAt'] ?? null,
        ];
        $stats['resets']   = $resets;
        $stats['resetAt']  = date('c');
        $stats['totals']   = ['all' => 0, 'players' => 0, 'byMachine' => [], 'playersByMachine' => []];
        $stats['periods']  = [];
        /* La remise à zéro globale efface aussi les époques par machine :
           elles seraient de toute façon antérieures à la nouvelle origine. */
        $stats['machineResets'] = [];
        return $stats;
    }, amz_stats_default());
}

/**
 * Remise à zéro des compteurs d'UNE SEULE machine (étape 11).
 *
 * Non destructive : aucune partie n'est supprimée. On enregistre simplement la
 * date à partir de laquelle cette machine recompte ; l'agrégation ignore les
 * événements antérieurs, pour cette machine uniquement.
 */
function amz_stats_reset_machine(string $machineId, string $by = 'admin', string $note = '', ?string $machineName = null): array
{
    $machineId = trim($machineId);
    if ($machineId === '') {
        throw new RuntimeException('Machine inconnue');
    }

    return JsonStore::update(AMZ_STATS_FILE, function (array $stats) use ($machineId, $by, $note, $machineName): array {
        $before = amz_stats_aggregate($stats, '2000-01-01', date('Y-m-d'));
        $totals = (array) ($stats['totals'] ?? ['all' => 0, 'byMachine' => []]);

        $resets   = (array) ($stats['resets'] ?? []);
        $resets[] = [
            'scope'        => 'machine',
            'machineId'    => $machineId,
            'machineName'  => $machineName,
            'at'           => date('c'),
            'by'           => $by,
            'note'         => $note,
            'totalAtReset' => (int) ($before['byMachine'][$machineId] ?? 0),
            'playersAtReset' => (int) ($before['playersByMachine'][$machineId] ?? 0),
        ];
        $stats['resets'] = $resets;

        $machineResets = (array) ($stats['machineResets'] ?? []);
        $machineResets[$machineId] = date('c');
        $stats['machineResets'] = $machineResets;

        /* On retire la machine des compteurs journaliers : les autres machines
           — et l'historique détaillé des parties — ne bougent pas d'une seule
           partie. C'est une remise à zéro « de compteur », pas une suppression. */
        unset($totals['byMachine'][$machineId], $totals['playersByMachine'][$machineId]);
        $totals['all']     = array_sum(array_map('intval', (array) ($totals['byMachine'] ?? [])));
        $totals['players'] = array_sum(array_map('intval', (array) ($totals['playersByMachine'] ?? [])));
        $stats['totals'] = $totals;

        $periods = (array) ($stats['periods'] ?? []);
        foreach ($periods as $day => $entry) {
            unset($periods[$day]['byMachine'][$machineId]);
            /* champs dérivés d'anciens enregistrements : on les recalcule */
            if (isset($periods[$day]['total'])) {
                $periods[$day]['total'] = array_sum(array_map('intval', (array) $periods[$day]['byMachine']));
            }
            if (isset($periods[$day]['byHour'])) {
                $periods[$day]['byHour'] = [];
            }
        }
        $stats['periods'] = $periods;

        return $stats;
    }, amz_stats_default());
}

/**
 * Compteurs du jour, pour le portail (étape 3/11).
 * Calculés à partir des événements : la remise à zéro d'une machine est donc
 * respectée ici aussi.
 */
function amz_stats_quick(array $stats): array
{
    $day = date('Y-m-d');
    $today = amz_stats_aggregate($stats, $day, $day);
    $all   = amz_stats_aggregate($stats, '2000-01-01', $day);

    return [
        'total'        => (int) $all['total'],
        'players'      => (int) $all['players'],
        'today'        => (int) $today['total'],
        'todayPlayers' => (int) $today['players'],
        'byMachine'    => (array) $all['byMachine'],
        'lastEventAt'  => $stats['lastEventAt'] ?? null,
        'resetAt'      => $stats['resetAt'] ?? null,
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
/**
 * Époque d'un événement : une partie reçue d'une autre machine n'est acceptée
 * que si elle est postérieure à la remise à zéro globale ET à celle de sa
 * machine (étape 11).
 */
function amz_stats_epoch_of(array $stats, string $machineId): int
{
    $global    = (int) strtotime((string) ($stats['resetAt'] ?? '1970-01-01'));
    $byMachine = (array) ($stats['machineResets'] ?? []);
    $own       = isset($byMachine[$machineId]) ? (int) strtotime((string) $byMachine[$machineId]) : 0;
    return max($global, $own);
}

/**
 * Agrégation d'une plage de dates, PARTIES ET JOUEURS (étape 11).
 *
 * Source : les compteurs journaliers (data/games.json → periods), et non
 * l'historique détaillé. C'est volontaire : les compteurs journaliers sont
 * conservés indéfiniment (une ligne par jour et par machine), alors que le
 * détail des parties est borné. Une comptabilité ne doit pas s'arrêter au
 * 20 000ᵉ lancement.
 *
 * Format lu :
 *   periods[jour].byMachine[machine] = { games, players, hours{h}, hoursPlayers{h} }
 * L'ancien format (byMachine[machine] = entier + byHour global) reste lu.
 *
 * @return array{total:int,players:int,byMachine:array<string,int>,playersByMachine:array<string,int>,
 *               series:array<int,array<string,mixed>>,hours:array<int,int>,hoursPlayers:array<int,int>,days:int}
 */
function amz_stats_aggregate(array $stats, string $from, string $to): array
{
    $hours        = array_fill(0, 24, 0);
    $hoursPlayers = array_fill(0, 24, 0);
    $byMachine    = [];
    $playersBy    = [];
    $total        = 0;
    $players      = 0;

    $startTs = strtotime($from . ' 00:00:00');
    $endTs   = strtotime($to . ' 23:59:59');
    if ($startTs === false || $endTs === false || $startTs > $endTs) {
        return [
            'total' => 0, 'players' => 0, 'byMachine' => [], 'playersByMachine' => [],
            'series' => [], 'hours' => $hours, 'hoursPlayers' => $hoursPlayers, 'days' => 0,
        ];
    }

    /* On parcourt les jours réellement enregistrés (une ligne par jour) : quel
       que soit l'âge de l'historique, le coût reste proportionnel au nombre de
       jours et non à la largeur de la plage demandée. */
    $periods = (array) ($stats['periods'] ?? []);
    $dayData = [];

    foreach ($periods as $day => $entry) {
        $ts = strtotime((string) $day . ' 12:00:00');
        if ($ts === false || $ts < $startTs || $ts > $endTs) {
            continue;
        }
        $entry = (array) $entry;
        $dayTotal = 0;
        $dayPlayers = 0;
        $dayBy = [];
        $dayByP = [];

        foreach ((array) ($entry['byMachine'] ?? []) as $mid => $machine) {
            $mid = (string) $mid;
            if (is_array($machine)) {
                $games   = (int) ($machine['games'] ?? 0);
                $n       = (int) ($machine['players'] ?? 0);
                $mHours  = (array) ($machine['hours'] ?? []);
                $mHoursP = (array) ($machine['hoursPlayers'] ?? []);
            } else {
                /* ancien format : parties seules, heures globales du jour */
                $games   = (int) $machine;
                $n       = 0;
                $mHours  = (array) ($entry['byHour'] ?? []);
                $mHoursP = [];
            }
            if ($games === 0 && $n === 0) {
                continue;
            }

            $dayTotal   += $games;
            $dayPlayers += $n;
            $dayBy[$mid]  = (int) ($dayBy[$mid] ?? 0) + $games;
            $dayByP[$mid] = (int) ($dayByP[$mid] ?? 0) + $n;
            $byMachine[$mid]  = (int) ($byMachine[$mid] ?? 0) + $games;
            $playersBy[$mid]  = (int) ($playersBy[$mid] ?? 0) + $n;

            foreach ($mHours as $h => $c) {
                $h = (int) $h;
                if ($h >= 0 && $h < 24) {
                    $hours[$h] += (int) $c;
                }
            }
            foreach ($mHoursP as $h => $c) {
                $h = (int) $h;
                if ($h >= 0 && $h < 24) {
                    $hoursPlayers[$h] += (int) $c;
                }
            }
        }

        /* Jour au format historique simple : on retombe sur byHour global */
        if ($dayTotal === 0 && !empty($entry['total'])) {
            $dayTotal   = (int) $entry['total'];
            $dayPlayers = (int) ($entry['players'] ?? 0);
            foreach ((array) ($entry['byHour'] ?? []) as $h => $c) {
                if ((int) $h >= 0 && (int) $h < 24) {
                    $hours[(int) $h] += (int) $c;
                }
            }
        }

        $total   += $dayTotal;
        $players += $dayPlayers;

        $dayData[$day] = [
            'date'             => (string) $day,
            'total'            => $dayTotal,
            'players'          => $dayPlayers,
            'byMachine'        => $dayBy,
            'playersByMachine' => $dayByP,
        ];
    }

    /* Série continue (jours sans partie inclus) pour les graphiques, bornée à
       4 000 jours pour rester légère même sur une plage très large. */
    $series = [];
    $cursor = $startTs;
    $guard  = 0;
    while ($cursor <= $endTs && $guard < 4000) {
        $day = date('Y-m-d', $cursor);
        $series[] = $dayData[$day] ?? [
            'date' => $day, 'total' => 0, 'players' => 0,
            'byMachine' => [], 'playersByMachine' => [],
        ];
        $cursor = strtotime('+1 day', $cursor);
        $guard++;
    }
    ksort($byMachine);
    ksort($playersBy);

    return [
        'total'            => $total,
        'players'          => $players,
        'byMachine'        => $byMachine,
        'playersByMachine' => $playersBy,
        'series'           => $series,
        'hours'            => $hours,
        'hoursPlayers'     => $hoursPlayers,
        'days'             => count($series),
    ];
}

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

    /* Les presets sont recalculés à partir des compteurs journaliers : la
       remise à zéro d'une machine s'y reflète immédiatement (étape 11). */
    $presetTotals = [];
    foreach ($presets as $key => $preset) {
        $agg = ($key === 'all')
            ? amz_stats_aggregate($stats, '2000-01-01', date('Y-m-d'))
            : amz_stats_aggregate($stats, $preset['from'], $preset['to']);
        $presetTotals[$key] = [
            'label'      => $preset['label'],
            'from'       => $preset['from'],
            'to'         => $preset['to'],
            'total'      => (int) ($agg['total'] ?? 0),
            'players'    => (int) ($agg['players'] ?? 0),
            'byMachine'  => (array) ($agg['byMachine'] ?? []),
            'playersByMachine' => (array) ($agg['playersByMachine'] ?? []),
        ];
    }

    $allTime = amz_stats_aggregate($stats, '2000-01-01', date('Y-m-d'));

    /* Tableau par machine sur la plage demandée (parties + joueurs) */
    $machines = [];
    foreach ((array) ($range['byMachine'] ?? []) as $machineId => $count) {
        $playersN = (int) ($range['playersByMachine'][$machineId] ?? 0);
        $machines[] = [
            'machineId' => $machineId,
            'total'     => (int) $count,
            'players'   => $playersN,
            'avgPlayers'=> $count > 0 ? round($playersN / $count, 2) : 0,
        ];
    }
    usort($machines, static fn(array $a, array $b): int => $b['total'] <=> $a['total']);

    $rangePlayers = (int) ($range['players'] ?? 0);

    return [
        'range'      => ['from' => $from, 'to' => $to, 'days' => (int) $range['days']],
        'total'      => (int) $range['total'],
        'players'    => $rangePlayers,
        'avgPlayers' => $range['total'] > 0 ? round($rangePlayers / $range['total'], 2) : 0,
        'byMachine'  => $range['byMachine'],
        'playersByMachine' => $range['playersByMachine'],
        'machines'   => $machines,
        'series'     => $range['series'],
        'hours'      => $range['hours'],
        'hoursPlayers' => $range['hoursPlayers'],
        'presets'    => $presetTotals,
        'allTime'    => (int) $allTime['total'],
        'allPlayers' => (int) $allTime['players'],
        'allByMachine' => (array) $allTime['byMachine'],
        'allPlayersByMachine' => (array) $allTime['playersByMachine'],
        'resetAt'    => $stats['resetAt'] ?? null,
        'machineResets' => (array) ($stats['machineResets'] ?? []),
        'lastEventAt'=> $stats['lastEventAt'] ?? null,
        'resets'     => array_slice(array_reverse((array) ($stats['resets'] ?? [])), 0, 12),
        'eventsCount'=> count((array) ($stats['events'] ?? [])),
        'attemptsCount' => count((array) ($stats['attempts'] ?? [])),
        'counting'   => $stats['counting'] ?? null,
    ];
}

/**
 * Export CSV — parties ET joueurs (étape 11, pour la comptabilité).
 * Colonnes : date ; parties ; joueurs ; puis, par machine, parties et joueurs.
 * Séparateur « ; » + BOM UTF-8 : s'ouvre directement dans Excel.
 */
function amz_stats_csv_from_report(array $report): string
{
    $series = (array) ($report['series'] ?? []);
    $machineIds = array_keys((array) ($report['byMachine'] ?? []));
    sort($machineIds);

    $header = ['date', 'parties', 'joueurs'];
    foreach ($machineIds as $id) {
        $header[] = $id . '_parties';
        $header[] = $id . '_joueurs';
    }
    $lines = [implode(';', $header)];

    foreach ($series as $row) {
        $cells = [
            (string) ($row['date'] ?? ''),
            (string) (int) ($row['total'] ?? 0),
            (string) (int) ($row['players'] ?? 0),
        ];
        foreach ($machineIds as $id) {
            $cells[] = (string) (int) ($row['byMachine'][$id] ?? 0);
            $cells[] = (string) (int) ($row['playersByMachine'][$id] ?? 0);
        }
        $lines[] = implode(';', $cells);
    }

    $total = ['TOTAL', (string) (int) ($report['total'] ?? 0), (string) (int) ($report['players'] ?? 0)];
    foreach ($machineIds as $id) {
        $total[] = (string) (int) ($report['byMachine'][$id] ?? 0);
        $total[] = (string) (int) ($report['playersByMachine'][$id] ?? 0);
    }
    $lines[] = implode(';', $total);

    return implode("\r\n", $lines) . "\r\n";
}

function amz_stats_csv(array $stats, string $from, string $to): string
{
    return amz_stats_csv_from_report(amz_stats_report($stats, $from, $to));
}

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
        /* Remise à zéro propre à cette machine (étape 11) */
        $machineEpoch = (int) strtotime((string) ((array) ($stats['machineResets'] ?? []))[$machineId] ?? '1970-01-01');
        if ($eventTs !== false && $machineEpoch > 0 && $eventTs < $machineEpoch) {
            $result['reason'] = 'antérieur à la réinitialisation de la machine ' . $machineId;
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

        $incomingPlayers = max(0, (int) ($event['players'] ?? 0));
        $added = amz_stats_add_to_periods($stats, $machineId, $day, $hour, $incomingPlayers);
        $stats['periods'] = $added['periods'];
        $stats['totals']  = $added['totals'];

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
