<?php
/**
 * Modèle du registre des machines.
 * Ajouter / modifier / supprimer une machine = opérer sur data/machines.json.
 * Aucune machine n'est codée en dur : c'est ce qui rend le parc extensible.
 */
declare(strict_types=1);

const AMZ_REGISTRY_FILE = 'machines.json';

const AMZ_REGISTRY_DEFAULT = [
    'version'   => 3,
    'updatedAt' => null,
    /* L'URL du coordinateur n'est plus écrite ici : elle vient de
       config/adresses.txt (voir api/lib/addresses.php). */
    'central'   => ['baseUrl' => '', 'mode' => 'hybrid'],
    'settings'  => [
        'monitorIntervalMs' => 10000,
        'healthTimeoutMs'   => 2500,
        'electronPort'      => 3000,
        'healthPath'        => '/health',
        'launchPath'        => '/api/data',
        'launchTimeoutMs'   => 5000,
        'allowPublicOrigins' => false,
    ],
    'machines'  => [],
];

function amz_registry_load(): array
{
    $data = JsonStore::read(AMZ_REGISTRY_FILE, AMZ_REGISTRY_DEFAULT);
    foreach (['version', 'central', 'settings', 'machines'] as $key) {
        if (!isset($data[$key])) {
            $data[$key] = AMZ_REGISTRY_DEFAULT[$key];
        }
    }
    if (!is_array($data['machines'])) {
        $data['machines'] = [];
    }

    /* Adresse du coordinateur : fichier d'adresses, sinon ce PC lui-même. */
    if (trim((string) ($data['central']['baseUrl'] ?? '')) === '') {
        $cfg = amz_addresses();
        $data['central']['baseUrl'] = $cfg['central'] ?? amz_server_base();
    }

    /* Les adresses du fichier config/adresses.txt gagnent toujours. */
    return amz_addresses_apply($data);
}

function amz_registry_save(array $data): array
{
    unset($data['_addresses']);                 // jamais écrit dans le fichier
    $data['version']   = 3;
    $data['updatedAt'] = date('c');
    $data['machines']  = array_values($data['machines']);
    usort($data['machines'], static fn(array $a, array $b): int => [$a['order'], $a['name']] <=> [$b['order'], $b['name']]);
    JsonStore::write(AMZ_REGISTRY_FILE, $data);
    return $data;
}

function amz_slug(string $value): string
{
    $v = strtolower(trim($value));
    $v = preg_replace('/[^a-z0-9]+/', '-', $v) ?? '';
    return trim($v, '-');
}

function amz_machine_index(array $registry, string $id): ?int
{
    foreach ($registry['machines'] as $i => $m) {
        if (($m['id'] ?? null) === $id) {
            return $i;
        }
    }
    return null;
}

/**
 * Règles de jeu par défaut, déduites du type de jeu (étape 10).
 * Elles ne servent qu'à PRÉ-REMPLIR : tout est ensuite réglable dans
 * l'administration, sans toucher au code.
 *
 * @return array{maxPlayers:int,durations:array<int,array{value:int,label:string}>,durationOptional:bool,durationUnit:string}
 */
function amz_play_defaults(string $key): array
{
    $key = strtolower($key);
    $minutes = static fn(array $values): array => array_map(
        static fn(int $v): array => ['value' => $v, 'label' => $v . ' min'],
        $values
    );
    $turns = static fn(array $values): array => array_map(
        static fn(int $v): array => ['value' => $v, 'label' => $v . ' s / tour'],
        $values
    );

    if (str_contains($key, 'basket') || str_contains($key, 'crazyshoot')) {
        /* 5 tours par joueur : la durée réglée est celle d'un tour, en secondes */
        return ['maxPlayers' => 4, 'durations' => $turns([15, 30, 60]), 'durationOptional' => false, 'durationUnit' => 's/tour'];
    }
    if (str_contains($key, 'voltrush') || str_contains($key, 'loyinle')) {
        return ['maxPlayers' => 2, 'durations' => $minutes([3, 5, 10]), 'durationOptional' => false, 'durationUnit' => 'min'];
    }
    if (str_contains($key, 'bowling')) {
        return ['maxPlayers' => 2, 'durations' => $minutes([5, 10]), 'durationOptional' => false, 'durationUnit' => 'min'];
    }
    if (str_contains($key, 'connect')) {
        return ['maxPlayers' => 4, 'durations' => $minutes([10, 15, 25]), 'durationOptional' => false, 'durationUnit' => 'min'];
    }
    return ['maxPlayers' => 4, 'durations' => $minutes([10, 15, 25]), 'durationOptional' => true, 'durationUnit' => 'min'];
}

/**
 * Règles effectives d'une machine : celles du registre, complétées par les
 * valeurs par défaut du jeu quand le champ est absent (anciens registres).
 *
 * @return array{maxPlayers:int,players:array<int,int>,durations:array<int,array{value:int,label:string}>,durationOptional:bool,durationUnit:string}
 */
function amz_machine_rules(array $m): array
{
    $defaults = amz_play_defaults((string) ($m['gameId'] ?? $m['id'] ?? ''));

    $max = (int) ($m['maxPlayers'] ?? 0);
    if ($max < 1 || $max > 8) {
        $max = (int) $defaults['maxPlayers'];
    }
    if ($max > 8) {
        $max = 8;
    }

    $durations = [];
    foreach ((array) ($m['durations'] ?? $m['durationOptions'] ?? []) as $opt) {
        if (!is_array($opt)) {
            continue;
        }
        $value = (int) ($opt['value'] ?? 0);
        if ($value < 1) {
            continue;
        }
        $durations[] = ['value' => $value, 'label' => trim((string) ($opt['label'] ?? '')) ?: ($value . ' min')];
    }
    if (($m['durations'] ?? null) === null && ($m['durationOptions'] ?? null) === null) {
        $durations = $defaults['durations'];
    }

    $optional = (bool) ($m['durationOptional'] ?? $defaults['durationOptional']);

    return [
        'maxPlayers'       => $max,
        'players'          => range(1, $max),
        'durations'        => $durations,
        'durationOptional' => $optional,
        'durationUnit'     => (string) ($m['durationUnit'] ?? $defaults['durationUnit']),
    ];
}

/**
 * Valide et normalise une machine reçue du client.
 * @param array<string,mixed> $input
 * @param array<string,mixed> $registry registre courant (unicité de l'id)
 * @param string|null $existingId id en cours de modification
 * @return array{machine:?array,errors:array<string,string>}
 */
function amz_machine_normalize(array $input, array $registry, ?string $existingId = null): array
{
    $errors = [];
    $settings = $registry['settings'] ?? AMZ_REGISTRY_DEFAULT['settings'];

    $name = trim((string) ($input['name'] ?? ''));
    if (mb_strlen($name) < 2) {
        $errors['name'] = 'Le nom doit contenir au moins 2 caractères';
    } elseif (mb_strlen($name) > 60) {
        $errors['name'] = 'Le nom ne doit pas dépasser 60 caractères';
    }

    $id = amz_slug((string) ($input['id'] ?? '')) ?: amz_slug($name);
    if ($id === '') {
        $errors['id'] = 'Identifiant impossible à générer (utilisez des lettres ou des chiffres)';
    }
    if ($existingId === null) {
        // création : l'id doit être libre
        if (amz_machine_index($registry, $id) !== null) {
            $errors['id'] = "L'identifiant « $id » existe déjà";
        }
    } elseif ($id !== $existingId && amz_machine_index($registry, $id) !== null) {
        $errors['id'] = "L'identifiant « $id » existe déjà";
    }

    /* L'adresse IP ne se saisit plus : elle est lue dans config/adresses.txt
       (une ligne « identifiant = adresse »). Voir docs/ADRESSES-IP.md. */
    $declared = amz_address_config_for($id);
    if ($declared !== null) {
        $ip = (string) $declared['ip'];
    } elseif ($existingId !== null) {
        $index = amz_machine_index($registry, $existingId);
        $ip = trim((string) ($registry['machines'][$index]['ip'] ?? ''));   // on garde l'adresse connue
    } else {
        $ip = '';
    }

    $ipClean = preg_replace('#^https?://#i', '', $ip) ?? '';
    $ipClean = rtrim(explode('/', $ipClean)[0], '/');
    if ($ipClean === '') {
        $errors['ip'] = 'Adresse absente : ajoutez la ligne « ' . $id . ' = 192.168.1.xxx » dans config/adresses.txt';
    } elseif (preg_match('/^[0-9.]+$/', $ipClean)) {
        // uniquement des chiffres et des points : ce doit être une IPv4 valide
        if (filter_var($ipClean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $errors['ip'] = 'Adresse IPv4 invalide (exemple : 192.168.1.202)';
        }
    } elseif (filter_var($ipClean, FILTER_VALIDATE_IP) === false
        && !preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9\-]{1,63})*$/', $ipClean)) {
        $errors['ip'] = 'Adresse IPv4 ou nom de machine invalide';
    }
    if (mb_strlen($ipClean) > 253) {
        $errors['ip'] = 'Adresse trop longue';
    }

    $appPath = trim((string) ($input['appPath'] ?? '/appsserver/'));
    if ($appPath === '') {
        $appPath = '/appsserver/';
    }
    if (!str_starts_with($appPath, '/')) {
        $appPath = '/' . $appPath;
    }
    if (!str_ends_with($appPath, '/')) {
        $appPath .= '/';
    }
    if (str_contains($appPath, '..')) {
        $errors['appPath'] = 'Chemin d\'application invalide';
    }

    // Port du serveur web (XAMPP) : 80 par défaut, mais certains postes utilisent 8080
    $webPort = (int) ($input['webPort'] ?? 80);
    if ($webPort < 1 || $webPort > 65535) {
        $errors['webPort'] = 'Le port web doit être compris entre 1 et 65535';
    }

    $port = (int) ($input['electronPort'] ?? ($settings['electronPort'] ?? 3000));
    if ($port < 1 || $port > 65535) {
        $errors['electronPort'] = 'Le port doit être compris entre 1 et 65535';
    }

    $healthPath = trim((string) ($input['healthPath'] ?? ($settings['healthPath'] ?? '/health')));
    if ($healthPath === '') {
        $healthPath = '/health';
    }
    if (!str_starts_with($healthPath, '/')) {
        $healthPath = '/' . $healthPath;
    }

    // Clé de jeu historique (utilisée par les écrans de configuration : "arcade basket"…)
    $gameTitle = trim((string) ($input['gameTitle'] ?? ''));
    if ($gameTitle !== '' && !preg_match('/^[a-zA-Z0-9 \-_]+$/', $gameTitle)) {
        $errors['gameTitle'] = 'Clé de jeu invalide (lettres, chiffres, espaces et tirets uniquement)';
    }
    if ($gameTitle === '') {
        $gameTitle = 'arcade ' . $id;
    }

    // Chemin de lancement sur l'application Electron (POST de configuration)
    $launchPath = trim((string) ($input['launchPath'] ?? ($settings['launchPath'] ?? '/api/data')));
    if ($launchPath === '') {
        $launchPath = '/api/data';
    }
    if (!str_starts_with($launchPath, '/')) {
        $launchPath = '/' . $launchPath;
    }
    if (str_contains($launchPath, '..')) {
        $errors['launchPath'] = 'Chemin de lancement invalide';
    }

    $image = trim((string) ($input['image'] ?? ''));
    if ($image !== '' && (str_contains($image, '..') || preg_match('#^[a-z]+:#i', $image) && !preg_match('#^https?://#i', $image))) {
        $errors['image'] = 'Chemin d\'image invalide';
    }
    if ($image === '') {
        $image = 'assets/images/' . $id . '.png';
    }

    $color = trim((string) ($input['color'] ?? ''));
    if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        $errors['color'] = 'Couleur attendue au format #RRGGBB';
    }
    if ($color === '') {
        $fallback = ['#2ee6a8', '#ff8a3d', '#7c9dff', '#ff5c8a', '#ffd166'];
        $color = $fallback[count($registry['machines']) % count($fallback)];
    }

    /* ---------- Règles de jeu : joueurs et durées (étape 10) ---------- */
    $playDefaults = amz_play_defaults((string) ($input['gameId'] ?? $id));

    $maxPlayers = (int) ($input['maxPlayers'] ?? $playDefaults['maxPlayers']);
    if ($maxPlayers < 1 || $maxPlayers > 8) {
        $errors['maxPlayers'] = 'Le nombre de joueurs doit être compris entre 1 et 8';
    }

    $durationsRaw = $input['durationOptions'] ?? null;
    $durationOptional = amz_bool($input['durationOptional'] ?? false, false);
    $durations = [];
    if ($durationsRaw === null || $durationsRaw === '') {
        // champ non transmis : on garde les valeurs par défaut du jeu
        $durations = $playDefaults['durations'];
    } elseif (is_array($durationsRaw)) {
        foreach ($durationsRaw as $opt) {
            if (!is_array($opt)) {
                continue;
            }
            $value = (int) ($opt['value'] ?? 0);
            if ($value < 1) {
                continue;
            }
            $label = trim((string) ($opt['label'] ?? ''));
            $durations[] = ['value' => $value, 'label' => $label !== '' ? $label : $value . ' min'];
        }
    } else {
        // Format « 15:15 s / tour, 30:30 s / tour » ou « 3, 5, 10 »
        foreach (preg_split('/[;,]+/', (string) $durationsRaw) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            [$value, $label] = array_pad(explode(':', $chunk, 2), 2, '');
            $value = (int) trim($value);
            $label = trim((string) $label);
            if ($value < 1 || $value > 7200) {
                $errors['durationOptions'] = 'Durée invalide : « ' . $chunk . ' » (attendu entre 1 et 7200)';
                continue;
            }
            $durations[] = ['value' => $value, 'label' => $label !== '' ? $label : $value . ' min'];
        }
        if (count($durations) > 4) {
            $errors['durationOptions'] = '4 durées maximum par machine';
        }
        if ($durations === [] && !$durationOptional && !isset($errors['durationOptions'])) {
            $errors['durationOptions'] = 'Indiquez au moins une durée (ex. « 15:15 s / tour ») ou cochez « durée facultative »';
        }
    }

    $durationUnit = trim((string) ($input['durationUnit'] ?? $playDefaults['durationUnit']));
    if ($durationUnit === '') {
        $durationUnit = $playDefaults['durationUnit'];
    }
    if (mb_strlen($durationUnit) > 16) {
        $errors['durationUnit'] = 'Unité trop longue (16 caractères maximum)';
    }

    /* ---------- Mode grand événement (étape 13) ----------
       Interrupteur par machine + temps d'un tour pour tout l'événement.
       Champs absents d'une requête partielle : on conserve l'existant. */
    $previous = [];
    if ($existingId !== null) {
        $prevIndex = amz_machine_index($registry, $existingId);
        if ($prevIndex !== null) {
            $previous = $registry['machines'][$prevIndex];
        }
    }

    $eventMode = array_key_exists('eventMode', $input)
        ? amz_bool($input['eventMode'], false)
        : (bool) ($previous['eventMode'] ?? false);

    $eventTurnSeconds = (int) ($input['eventTurnSeconds'] ?? 0);
    if ($eventTurnSeconds < 1) {
        $eventTurnSeconds = (int) ($previous['eventTurnSeconds'] ?? 0);
    }
    if ($eventTurnSeconds < 1) {
        $eventTurnSeconds = (int) ($durations[0]['value'] ?? AMZ_EVENT_TURN_DEFAULT);
    }
    if ($eventTurnSeconds < 1 || $eventTurnSeconds > 3600) {
        $errors['eventTurnSeconds'] = "Le temps d'un tour doit être compris entre 1 et 3600 secondes";
    }

    /* Alias : anciennes clés de jeu encore utilisées par des liens existants */
    $aliases = [];
    $aliasesRaw = $input['aliases'] ?? '';
    foreach (preg_split('/[,\n]+/', is_array($aliasesRaw) ? implode(',', $aliasesRaw) : (string) $aliasesRaw) ?: [] as $alias) {
        $alias = amz_slug($alias);
        if ($alias !== '' && $alias !== $id) {
            $aliases[] = $alias;
        }
    }

    $repoUrl = trim((string) ($input['repoUrl'] ?? ''));
    if ($repoUrl !== '' && filter_var($repoUrl, FILTER_VALIDATE_URL) === false) {
        $errors['repoUrl'] = 'Adresse du dépôt invalide';
    }

    if ($errors !== []) {
        return ['machine' => null, 'errors' => $errors];
    }

    $machine = [
        'id'          => $id,
        'name'        => mb_strtoupper($name),
        'shortName'   => trim((string) ($input['shortName'] ?? '')) ?: $name,
        'gameTitle'   => $gameTitle,
        'description' => trim((string) ($input['description'] ?? '')),
        'ip'          => $ipClean,
        'appPath'     => $appPath,
        'webPort'     => $webPort,
        'launchPath'  => $launchPath,
        'electronPort'=> $port,
        'healthPath'  => $healthPath,
        'image'         => $image,
        'imageOriginal' => trim((string) ($input['imageOriginal'] ?? '')),
        'color'       => $color,
        'enabled'     => amz_bool($input['enabled'] ?? true, true),
        'order'       => (int) ($input['order'] ?? (count($registry['machines']) + 1)),
        'gameId'      => amz_slug((string) ($input['gameId'] ?? '')) ?: $id,
        // --- règles de jeu (étape 10) ---
        'maxPlayers'       => $maxPlayers,
        'durations'        => $durations,
        'durationOptional' => $durationOptional,
        'durationUnit'     => $durationUnit,
        // --- mode grand événement (étape 13) ---
        'eventMode'        => $eventMode,
        'eventTurnSeconds' => $eventTurnSeconds,
        'aliases'          => $aliases,
        'repoUrl'          => $repoUrl,
    ];

    return ['machine' => $machine, 'errors' => []];
}

/**
 * Enrichit une machine avec ses URL calculées (le client ne les devine jamais).
 */
function amz_machine_public(array $m, array $registry): array
{
    $ip       = $m['ip'] ?? '';
    $appPath  = $m['appPath'] ?? '/appsserver/';
    $port     = (int) ($m['electronPort'] ?? 3000);
    $health   = $m['healthPath'] ?? '/health';
    $launch   = $m['launchPath'] ?? ($registry['settings']['launchPath'] ?? '/api/data');
    $gameId   = $m['gameId'] ?? ($m['id'] ?? '');
    $webPort  = (int) ($m['webPort'] ?? 80);
    $host     = $ip . ($webPort !== 80 ? ':' . $webPort : '');
    $base     = 'http://' . $host . $appPath;

    $centralHost = parse_url((string) ($registry['central']['baseUrl'] ?? ''), PHP_URL_HOST);

    return array_merge($m, [
        'portalUrl'       => $base,
        // ?launch=xxx : le portail distant redirige directement vers la sélection des joueurs
        'launchUrl'       => $base . '?launch=' . rawurlencode((string) $gameId),
        'adminUrl'        => $base . 'admin.php',
        'statsUrl'        => $base . 'stats.php',
        // sonde XAMPP (l'ordinateur est-il allumé + portail installé ?)
        'serverProbeUrl'  => $base . 'api/version.php',
        // sonde Electron (le jeu est-il réellement opérationnel ?)
        'electronUrl'     => 'http://' . $ip . ':' . $port . $health,
        // cible exacte du comptage : 200/202 => partie lancée
        'launchEndpoint'  => 'http://' . $ip . ':' . $port . $launch,
        'isCentral'       => $centralHost !== null && $centralHost !== false && $centralHost === $ip,
    ]);
}

/** Vue « client » du registre : machines publiques + méta serveur. */
function amz_registry_public(?array $registry = null): array
{
    $registry = $registry ?? amz_registry_load();
    $machines = array_map(
        static fn(array $m): array => amz_machine_public($m, $registry),
        $registry['machines']
    );
    return [
        'ok'         => true,
        'version'    => $registry['version'] ?? 3,
        'updatedAt'  => $registry['updatedAt'] ?? null,
        'central'    => $registry['central'] ?? AMZ_REGISTRY_DEFAULT['central'],
        'settings'   => $registry['settings'] ?? AMZ_REGISTRY_DEFAULT['settings'],
        'machines'   => $machines,
        'meta'       => [
            'serverBase'    => amz_server_base(),
            'serverHost'    => $_SERVER['SERVER_ADDR'] ?? null,
            'serverVersion' => AMZ_VERSION,
            'machineCount'  => count($machines),
            'enabledCount'  => count(array_filter($machines, static fn($m) => !empty($m['enabled']))),
            'dataWritable'  => is_writable(AMZ_DATA),
        ],
    ];
}
