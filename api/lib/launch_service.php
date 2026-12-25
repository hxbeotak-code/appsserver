<?php
/**
 * Service de lancement — logique partagée.
 * Utilisé par l'API JSON (api/launch.php) et par la page de repli sans
 * JavaScript (launch.php). Une seule règle de comptage pour tout le monde :
 * HTTP 200 ou 202 renvoyé par l'application de jeu => partie comptée.
 */
declare(strict_types=1);

require_once __DIR__ . '/stats_model.php';
require_once __DIR__ . '/central.php';

/**
 * Retrouve une machine par id, gameId ou clé de jeu historique.
 * @return array<string,mixed>|null
 */
function amz_find_machine(array $registry, string $needle): ?array
{
    $needle = trim($needle);
    if ($needle === '') {
        return null;
    }
    foreach ($registry['machines'] as $m) {
        if (in_array($needle, [(string) $m['id'], (string) ($m['gameId'] ?? ''), (string) ($m['gameTitle'] ?? '')], true)) {
            return $m;
        }
    }
    // alias historiques (ex. « loyinle » → VOLTRUSH après renommage)
    foreach ($registry['machines'] as $m) {
        foreach ((array) ($m['aliases'] ?? []) as $alias) {
            if ($alias !== '' && $alias === $needle) {
                return $m;
            }
        }
    }
    // souplesse : "arcade basket" ~ "basket", "arcade connect4" ~ "connect4"
    $normalized = strtolower(preg_replace('/^arcade[\s\-_]+/i', '', $needle) ?? '');
    if ($normalized !== '') {
        foreach ($registry['machines'] as $m) {
            if (strtolower((string) $m['id']) === $normalized) {
                return $m;
            }
        }
    }
    return null;
}

/**
 * Lance une partie : transmet la configuration au jeu, applique la règle de
 * comptage et renvoie un rapport complet.
 *
 * @param array<string,mixed> $machine machine du registre
 * @param array<string,mixed> $payload configuration envoyée au jeu
 * @param array<string,mixed> $meta    eventId, source, test
 * @return array<string,mixed>
 */
function amz_launch_service(array $registry, array $machine, array $payload, array $meta = []): array
{
    $settings   = $registry['settings'] ?? [];
    $port       = (int) ($machine['electronPort'] ?? $settings['electronPort'] ?? 3000);
    $launchPath = (string) ($machine['launchPath'] ?? $settings['launchPath'] ?? '/api/data');
    $timeoutMs  = (int) ($settings['launchTimeoutMs'] ?? 5000);
    $targetUrl  = 'http://' . $machine['ip'] . ':' . $port . $launchPath;

    /* Mode grand événement : le lancement emporte aussi la configuration de
       la borne (interrupteur + temps d'un tour), pour que l'application soit
       toujours alignée sur le portail. */
    $eventCfg = amz_event_machine($machine);
    if ($eventCfg['enabled']) {
        $payload = array_merge($payload, [
            'eventMode'    => true,
            'mode'         => 'event',
            'turnSeconds'  => $eventCfg['turnSeconds'],
            'duration'     => $payload['duration'] ?? $eventCfg['turnSeconds'],
            'durationUnit' => $payload['durationUnit'] ?? 's',
        ]);
    }

    $electron = amz_post_json($targetUrl, $payload, $timeoutMs);
    $accepted = in_array($electron['httpCode'], AMZ_ACCEPTED_CODES, true);

    /* --- Nombre de joueurs et durée, extraits de la configuration ---
       Comptabilité (étape 11) : le nombre retenu est celui que l'opérateur a
       choisi à l'écran (« 3 joueurs »), même si un nom est resté vide ; à
       défaut, on compte les pseudos réellement transmis. */
    $playersCount = (int) ($payload['nbPlayers'] ?? $payload['playersCount'] ?? $payload['nbplayers'] ?? 0);
    if ($playersCount <= 0) {
        foreach (['players', 'pseudos'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $playersCount = count(array_filter($payload[$key], static fn($v) => $v !== null && $v !== ''));
                break;
            }
        }
        if ($playersCount === 0) {
            foreach (['pseudo1', 'pseudo2', 'pseudo3', 'pseudo4'] as $key) {
                if (!empty($payload[$key])) {
                    $playersCount++;
                }
            }
        }
    }
    $playersCount = max(0, min(8, $playersCount));
    $duration     = (int) ($payload['duration'] ?? $payload['gametime'] ?? $payload['gameDuration'] ?? 0);
    $durationUnit = (string) ($payload['durationUnit'] ?? '');

    /* --- Mode test : on mesure, on ne compte pas --- */
    if (!empty($meta['dryRun'])) {
        return [
            'machine'  => $machine,
            'target'   => $targetUrl,
            'electron' => $electron,
            'accepted' => $accepted,
            'counted'  => false,
            'duplicate'=> false,
            'dryRun'   => true,
            'eventId'  => null,
            'players'  => $playersCount,
            'duration' => $duration,
            'message'  => $accepted
                ? 'Liaison OK : le jeu répond HTTP ' . $electron['httpCode'] . ' — la partie serait comptée'
                : ($electron['error'] !== null
                    ? 'Liaison impossible : ' . $electron['error']
                    : 'Le jeu répond HTTP ' . $electron['httpCode'] . ' — la partie ne serait pas comptée'),
        ];
    }

    $record = amz_stats_record_launch(
        [
            'machineId' => (string) $machine['id'],
            'gameId'    => (string) ($machine['gameId'] ?? $machine['id']),
            'gameTitle' => (string) ($machine['gameTitle'] ?? ''),
            'name'      => (string) ($machine['name'] ?? ''),
            'ip'        => (string) $machine['ip'],
        ],
        $electron,
        [
            'eventId'      => (string) ($meta['eventId'] ?? ''),
            'playersCount' => $playersCount,
            'duration'     => $duration,
            'durationUnit' => $durationUnit,
            'source'       => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'payloadHash'  => hash('sha256', (string) $machine['id'] . '|' . json_encode($payload)),
        ]
    );

    /* --- Transmission au coordinateur (mode hybride, décision D2) --- */
    $forward = null;
    if (!empty($record['counted']) && !empty($record['event'])) {
        try {
            $forward = amz_central_forward($registry, $record['event']);
            amz_queue_flush($registry);            // profite du passage pour vider la file
        } catch (Throwable $e) {
            $forward = ['forwarded' => false, 'queued' => true, 'reason' => 'erreur de transmission : ' . $e->getMessage(), 'httpCode' => 0];
        }
    }

    return [
        'machine'   => $machine,
        'forward'   => $forward,
        'target'    => $targetUrl,
        'electron'  => $electron,
        'accepted'  => $accepted,
        'counted'   => (bool) $record['counted'],
        'duplicate' => (bool) $record['duplicate'],
        'eventId'   => $record['eventId'],
        'message'   => $record['reason'],
        'players'   => $playersCount,
        'duration'  => $duration,
        'quick'     => amz_stats_quick($record['stats']),
    ];
}
