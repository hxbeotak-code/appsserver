<?php
/**
 * MODE GRAND ÉVÉNEMENT (étape 13) — côté game manager.
 *
 * Un événement grand public se joue sans saisie de noms : le joueur choisit le
 * nombre de participants avec un bouton de la borne, et lance avec START.
 * Chaque machine du parc peut être basculée dans ce mode, avec un temps de tour
 * fixé une fois pour toutes pour la durée de l'événement.
 *
 * Ce module fait trois choses :
 *   1. composer et pousser la configuration vers l'application Electron
 *      (POST /api/event/config, avec repli sur /api/data) ;
 *   2. récupérer les parties enregistrées par l'application
 *      (GET /api/event/games) et les conserver dans data/event-games.json ;
 *   3. présenter un rapport prêt à afficher (totaux, dernière partie, erreurs).
 *
 * Le portail n'intervient plus entre deux parties : les boutons de la borne
 * pilotent tout. Il sert à configurer le mode et à rapatrier les résultats.
 */
declare(strict_types=1);

const AMZ_EVENT_STORE = 'event-games.json';
const AMZ_EVENT_TURN_DEFAULT = 30;         // secondes, si la machine n'en déclare aucune
const AMZ_EVENT_MAX_GAMES = 500;           // parties conservées par machine dans le portail
const AMZ_EVENT_SYNC_MIN_SEC = 45;         // intervalle minimal entre deux collectes automatiques

/* ------------------------------------------------------------------ */
/* Configuration d'une machine                                         */
/* ------------------------------------------------------------------ */

/**
 * Réglages effectifs du mode événement pour une machine, avec repli sur les
 * durées du jeu quand rien n'a été saisi.
 *
 * @return array{enabled:bool,turnSeconds:int,turnUnit:string}
 */
function amz_event_machine(array $machine): array
{
    $defaults = amz_play_defaults((string) ($machine['gameId'] ?? $machine['id'] ?? ''));
    $fallback = (int) ($defaults['durations'][0]['value'] ?? AMZ_EVENT_TURN_DEFAULT);

    $turn = (int) ($machine['eventTurnSeconds'] ?? 0);
    if ($turn < 1) {
        $turn = $fallback > 0 ? $fallback : AMZ_EVENT_TURN_DEFAULT;
    }

    return [
        'enabled'     => !empty($machine['eventMode']),
        'turnSeconds' => $turn,
        'turnUnit'    => (string) ($machine['durationUnit'] ?? $defaults['durationUnit']),
    ];
}

/** Charge utile envoyée à l'application Electron. */
function amz_event_payload(array $machine, array $registry = []): array
{
    $cfg = amz_event_machine($machine);

    return [
        'mode'         => $cfg['enabled'] ? 'event' : 'normal',
        'eventMode'    => $cfg['enabled'],
        'turnSeconds'  => $cfg['turnSeconds'],
        /* doublons volontaires : d'anciennes versions du jeu ne lisent que
           « duration » / « gameDuration ». */
        'duration'     => $cfg['turnSeconds'],
        'durationUnit' => 's',
        'nbPlayers'    => 0,          // choisi sur la borne, plus par le portail
        'machineId'    => (string) ($machine['id'] ?? ''),
        'gameId'       => (string) ($machine['gameId'] ?? ''),
        'gameTitle'    => (string) ($machine['gameTitle'] ?? ''),
        'source'       => 'amz-game-manager',
    ];
}

/** URL de l'application de jeu pour un chemin donné. */
function amz_event_target(array $machine, array $registry, string $path): string
{
    $port = (int) ($machine['electronPort'] ?? ($registry['settings']['electronPort'] ?? 3000));
    return 'http://' . (string) ($machine['ip'] ?? '') . ':' . $port . $path;
}

/**
 * Envoie la configuration du mode événement à une machine.
 *
 * @return array{ok:bool,httpCode:int,error:?string,target:string,payload:array}
 */
function amz_event_push(array $machine, array $registry): array
{
    $payload = amz_event_payload($machine, $registry);
    $timeout = (int) ($registry['settings']['eventTimeoutMs'] ?? 1800);

    $target = amz_event_target($machine, $registry, '/api/event/config');
    $res    = amz_post_json($target, $payload, $timeout);

    /* Application pas encore mise à jour : /api/data existe toujours et le
       processus principal y lit la même configuration. */
    if ((int) ($res['httpCode'] ?? 0) === 404) {
        $target = amz_event_target($machine, $registry, (string) ($machine['launchPath'] ?? '/api/data'));
        $res    = amz_post_json($target, $payload, $timeout);
    }

    $code = (int) ($res['httpCode'] ?? 0);

    return [
        'ok'       => in_array($code, [200, 201, 202], true),
        'httpCode' => $code,
        'error'    => $res['error'] ?? null,
        'target'   => $target,
        'payload'  => $payload,
    ];
}

/* ------------------------------------------------------------------ */
/* Stockage local des parties récupérées                               */
/* ------------------------------------------------------------------ */

function amz_event_store_load(): array
{
    $data = JsonStore::read(AMZ_EVENT_STORE, ['version' => 1, 'machines' => []]);
    if (!isset($data['machines']) || !is_array($data['machines'])) {
        $data['machines'] = [];
    }
    $data['version'] = 1;
    return $data;
}

function amz_event_store_save(array $data): array
{
    $data['version']   = 1;
    $data['updatedAt'] = date('c');
    JsonStore::write(AMZ_EVENT_STORE, $data);
    return $data;
}

/** Normalise une partie reçue de l'application. */
function amz_event_game_normalize(array $game): array
{
    $players = [];
    foreach ((array) ($game['players'] ?? []) as $index => $player) {
        $scores = [];
        foreach ((array) ($player['scores'] ?? []) as $score) {
            $scores[] = max(0, (int) $score);
        }
        $players[] = [
            'name'  => trim((string) ($player['name'] ?? ('PLAYER ' . ($index + 1)))),
            'scores' => $scores,
            'total' => max(0, (int) ($player['total'] ?? array_sum($scores))),
        ];
    }

    return [
        'id'          => (string) ($game['id'] ?? ''),
        'machineId'   => (string) ($game['machineId'] ?? ''),
        'gameId'      => (string) ($game['gameId'] ?? ''),
        'startedAt'   => $game['startedAt'] ?? null,
        'endedAt'     => $game['endedAt'] ?? date('c'),
        'nbPlayers'   => max(0, (int) ($game['nbPlayers'] ?? count($players))),
        'turnSeconds' => max(0, (int) ($game['turnSeconds'] ?? 0)),
        'turns'       => max(1, (int) ($game['turns'] ?? 5)),
        'players'     => $players,
        'winner'      => trim((string) ($game['winner'] ?? '')),
        'winnerScore' => (int) ($game['winnerScore'] ?? 0),
        'source'      => (string) ($game['source'] ?? 'event'),
    ];
}

/** Fusionne les parties d'une machine (dédoublonnage par identifiant). */
function amz_event_store_merge(array $data, string $machineId, array $games): array
{
    $entry = $data['machines'][$machineId] ?? ['games' => []];
    if (!isset($entry['games']) || !is_array($entry['games'])) {
        $entry['games'] = [];
    }

    $known = [];
    foreach ($entry['games'] as $existing) {
        $known[(string) ($existing['id'] ?? '')] = true;
    }

    $added = 0;
    foreach ($games as $game) {
        $clean = amz_event_game_normalize((array) $game);
        if ($clean['id'] === '') {
            $clean['id'] = 'evt-' . substr(sha1(json_encode($clean)), 0, 16);
        }
        if (isset($known[$clean['id']])) {
            continue;
        }
        $known[$clean['id']] = true;
        $entry['games'][] = $clean;
        $added++;
    }

    usort($entry['games'], static fn(array $a, array $b): int => strcmp((string) $a['endedAt'], (string) $b['endedAt']));
    if (count($entry['games']) > AMZ_EVENT_MAX_GAMES) {
        $entry['games'] = array_slice($entry['games'], -AMZ_EVENT_MAX_GAMES);
    }
    $entry['count'] = count($entry['games']);
    $data['machines'][$machineId] = $entry;

    return [$data, $added];
}

/* ------------------------------------------------------------------ */
/* Récupération depuis les applications                                */
/* ------------------------------------------------------------------ */

/**
 * Récupère les parties d'UNE machine.
 * @return array{ok:bool,games:array,summary:array,error:?string,httpCode:int,target:string}
 */
function amz_event_fetch(array $machine, array $registry): array
{
    $timeout = (int) ($registry['settings']['eventFetchTimeoutMs'] ?? 1500);
    $target  = amz_event_target($machine, $registry, '/api/event/games?limit=500');
    $res     = amz_probe($target, $timeout);
    $json    = $res['json'] ?? null;

    if (!is_array($json) || !isset($json['games']) || !is_array($json['games'])) {
        return [
            'ok'       => false,
            'games'    => [],
            'summary'  => [],
            'error'    => $res['error'] ?? ($res['httpCode'] > 0 ? 'réponse inattendue (HTTP ' . $res['httpCode'] . ')' : 'injoignable'),
            'httpCode' => (int) $res['httpCode'],
            'target'   => $target,
        ];
    }

    return [
        'ok'       => true,
        'games'    => $json['games'],
        'summary'  => (array) ($json['summary'] ?? []),
        'error'    => null,
        'httpCode' => (int) $res['httpCode'],
        'target'   => $target,
    ];
}

/**
 * Récupère les parties de toutes les machines (ou d'une seule).
 *
 * @param array<int,string> $only identifiants à interroger (vide = toutes)
 * @param bool $force ignorer l'intervalle minimal entre deux collectes
 * @return array{synced:int,failed:int,added:int,machines:array<string,mixed>,at:string}
 */
function amz_event_collect(array $registry, array $only = [], bool $force = false): array
{
    $data = amz_event_store_load();

    $lastSync = null;
    foreach ($data['machines'] as $entry) {
        if (!empty($entry['lastSync']) && ($lastSync === null || $entry['lastSync'] > $lastSync)) {
            $lastSync = (string) $entry['lastSync'];
        }
    }
    if (!$force && $lastSync !== null && (time() - (int) strtotime($lastSync)) < AMZ_EVENT_SYNC_MIN_SEC) {
        return ['synced' => 0, 'failed' => 0, 'added' => 0, 'skipped' => true, 'machines' => [], 'at' => $lastSync];
    }

    $synced = 0;
    $failed = 0;
    $added  = 0;
    $detail = [];

    foreach ($registry['machines'] as $machine) {
        $id = (string) ($machine['id'] ?? '');
        if ($id === '') {
            continue;
        }
        if ($only !== [] && !in_array($id, $only, true)) {
            continue;
        }
        /* Une machine sans mode événement et sans partie connue n'a rien à
           raconter : on ne la sonde pas. */
        if ($only === [] && empty($machine['eventMode']) && empty($data['machines'][$id]['games'])) {
            continue;
        }

        $res = amz_event_fetch($machine, $registry);
        if (!$res['ok']) {
            $failed++;
            $data['machines'][$id]['lastError'] = $res['error'];
            $data['machines'][$id]['lastAttempt'] = date('c');
            $detail[$id] = ['ok' => false, 'error' => $res['error']];
            continue;
        }

        [$data, $count] = amz_event_store_merge($data, $id, $res['games']);
        $data['machines'][$id]['lastSync']    = date('c');
        $data['machines'][$id]['lastError']   = null;
        $data['machines'][$id]['appSummary']  = $res['summary'];
        unset($data['machines'][$id]['lastAttempt']);
        $synced++;
        $added += $count;
        $detail[$id] = ['ok' => true, 'added' => $count, 'total' => count($data['machines'][$id]['games'])];
    }

    amz_event_store_save($data);

    return [
        'synced'   => $synced,
        'failed'   => $failed,
        'added'    => $added,
        'skipped'  => false,
        'machines' => $detail,
        'at'       => date('c'),
    ];
}

/* ------------------------------------------------------------------ */
/* Rapport prêt à afficher                                             */
/* ------------------------------------------------------------------ */

/**
 * @return array{machines:array,recent:array,totals:array<string,int>,lastSync:?string}
 */
function amz_event_report(array $registry): array
{
    $data   = amz_event_store_load();
    $rows   = [];
    $recent = [];
    $totals = ['games' => 0, 'today' => 0, 'players' => 0, 'enabled' => 0];
    $today  = date('Y-m-d');
    $lastSync = null;

    foreach ($registry['machines'] as $machine) {
        $id   = (string) ($machine['id'] ?? '');
        $cfg  = amz_event_machine($machine);
        $entry = $data['machines'][$id] ?? [];
        $games = (array) ($entry['games'] ?? []);

        $gamesToday = 0;
        $lastGame   = null;
        foreach ($games as $game) {
            $endedDay = substr((string) ($game['endedAt'] ?? ''), 0, 10);
            if ($endedDay === $today) {
                $gamesToday++;
            }
            if ($lastGame === null || (string) $game['endedAt'] > (string) $lastGame['endedAt']) {
                $lastGame = $game;
            }
            $recent[] = $game + ['machineName' => (string) ($machine['name'] ?? $id), 'machineId' => $id];
        }

        $totals['games']   += count($games);
        $totals['today']   += $gamesToday;
        $totals['players'] += array_sum(array_map(static fn(array $g): int => (int) ($g['nbPlayers'] ?? 0), $games));
        if ($cfg['enabled']) {
            $totals['enabled']++;
        }
        if (!empty($entry['lastSync']) && ($lastSync === null || $entry['lastSync'] > $lastSync)) {
            $lastSync = (string) $entry['lastSync'];
        }

        $rows[] = [
            'id'          => $id,
            'name'        => (string) ($machine['name'] ?? $id),
            'enabled'     => !empty($machine['enabled']),
            'eventMode'   => $cfg['enabled'],
            'turnSeconds' => $cfg['turnSeconds'],
            'turnUnit'    => $cfg['turnUnit'],
            'games'       => count($games),
            'gamesToday'  => $gamesToday,
            'lastGame'    => $lastGame,
            'lastSync'    => $entry['lastSync'] ?? null,
            'lastError'   => $entry['lastError'] ?? null,
            'turnLabel'   => $cfg['turnSeconds'] . ' s',
        ];
    }

    usort($recent, static fn(array $a, array $b): int => strcmp((string) $b['endedAt'], (string) $a['endedAt']));

    return [
        'machines' => $rows,
        'recent'   => array_slice($recent, 0, 40),
        'totals'   => $totals,
        'lastSync' => $lastSync,
        'file'     => JsonStore::path(AMZ_EVENT_STORE),
    ];
}

/** Libellé court d'une partie : « 3 joueurs · 30 s/tour ». */
function amz_event_game_label(array $game): string
{
    $nb = (int) ($game['nbPlayers'] ?? 0);
    $turn = (int) ($game['turnSeconds'] ?? 0);
    return $nb . ' joueur' . ($nb > 1 ? 's' : '') . ($turn > 0 ? ' · ' . $turn . ' s/tour' : '');
}
