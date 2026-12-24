<?php
/**
 * AMZ GAME MANAGER — Lecture du fichier d'adresses (config/adresses.txt)
 * ----------------------------------------------------------------------
 * Source de vérité UNIQUE pour :
 *   - l'adresse du serveur central (coordinateur) ;
 *   - l'adresse IP de chaque PC de jeu (clé = identifiant de la machine).
 *
 * Aucune adresse n'est écrite ailleurs dans le code : ce fichier est lu à
 * chaque chargement du registre, et ses valeurs s'appliquent par-dessus
 * data/machines.json. Modifier une adresse = modifier une ligne ici.
 */
declare(strict_types=1);

const AMZ_ADDRESSES_FILE = 'adresses.txt';
const AMZ_ADDRESSES_CENTRAL_KEYS = ['coordinateur', 'central', 'centre', 'serveur'];

/**
 * Lit le fichier d'adresses (résultat mis en cache pour la requête).
 *
 * @return array{
 *   file:string, exists:bool, readable:bool, lines:int,
 *   central:?string, mode:?string,
 *   machines:array<string,array{ip:string,port?:int}>,
 *   errors:array<int,string>, ignored:array<int,string>
 * }
 */
function amz_addresses(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $path = AMZ_CONFIG . '/' . AMZ_ADDRESSES_FILE;
    $out = [
        'file'     => $path,
        'exists'   => is_file($path),
        'readable' => is_readable($path),
        'lines'    => 0,
        'central'  => null,
        'mode'     => null,
        'machines' => [],
        'errors'   => [],
        'ignored'  => [],
    ];

    if (!$out['exists']) {
        return $cache = $out;
    }

    $raw = @file_get_contents($path);
    if ($raw === false) {
        $out['readable'] = false;
        return $cache = $out;
    }

    /* BOM éventuel (fichier enregistré avec le Bloc-notes en UTF-8) */
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

    $ports = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $index => $line) {
        $num  = $index + 1;
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || $line[0] === ';' || $line[0] === '/') {
            continue;                                   // commentaire ou ligne vide
        }
        $out['lines']++;

        $pos = strpos($line, '=');
        if ($pos === false) {
            $pos = strpos($line, ':');
        }
        if ($pos === false) {
            $out['errors'][] = 'ligne ' . $num . ' : il manque le signe « = »';
            continue;
        }

        $key = strtolower(trim(substr($line, 0, $pos)));
        $val = trim(substr($line, $pos + 1));

        /* commentaire en fin de ligne : « basket = 192.168.1.202  # PC du fond » */
        $val = trim((string) (preg_replace('/\s+#.*$/', '', $val) ?? $val));

        if ($key === '') {
            continue;
        }

        if (in_array($key, AMZ_ADDRESSES_CENTRAL_KEYS, true)) {
            $url = amz_address_central_url($val);
            if ($url === '') {
                $out['errors'][] = 'ligne ' . $num . ' : adresse du coordinateur vide ou invalide';
                continue;
            }
            $out['central'] = $url;
            continue;
        }

        if ($key === 'mode') {
            $mode = strtolower($val);
            if (in_array($mode, ['hybrid', 'central', 'local'], true)) {
                $out['mode'] = $mode;
            } else {
                $out['errors'][] = 'ligne ' . $num . ' : mode inconnu (hybride, central ou local)';
            }
            continue;
        }

        /* « basket.port = 3000 » : port du jeu pour une machine */
        if (str_contains($key, '.')) {
            [$subId, $subKey] = explode('.', $key, 2);
            if ($subKey === 'port' && $subId !== '') {
                $port = (int) $val;
                if ($port >= 1 && $port <= 65535) {
                    $ports[$subId] = $port;
                } else {
                    $out['errors'][] = 'ligne ' . $num . ' : port invalide pour « ' . $subId . ' »';
                }
                continue;
            }
            $out['ignored'][] = 'ligne ' . $num . ' : clé « ' . $key . ' » non reconnue';
            continue;
        }

        $ip = amz_address_host($val);
        if ($ip === '') {
            $out['errors'][] = 'ligne ' . $num . ' : adresse invalide pour « ' . $key . ' »';
            continue;
        }
        $out['machines'][$key] = ['ip' => $ip];
    }

    foreach ($ports as $id => $port) {
        if (isset($out['machines'][$id])) {
            $out['machines'][$id]['port'] = $port;
        } else {
            $out['ignored'][] = 'port défini pour « ' . $id . ' » qui n\'a pas d\'adresse';
        }
    }

    return $cache = $out;
}

/** Nettoie une valeur d'adresse de machine : « http://192.168.1.202:80/x » → « 192.168.1.202 ». */
function amz_address_host(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $value = (string) (preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $value) ?? $value);
    $value = explode('/', $value)[0];
    $value = explode('?', $value)[0];

    /* port éventuel : on ne garde que l'hôte (le port a sa propre clé) */
    if (substr_count($value, ':') === 1) {
        $value = explode(':', $value)[0];
    }
    $value = trim($value, " \t[]");

    if ($value === '') {
        return '';
    }
    if (preg_match('/^[0-9.]+$/', $value)) {
        return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $value : '';
    }
    $host = '/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9\-]{1,63})*$/';
    return preg_match($host, $value) ? strtolower($value) : '';
}

/** Normalise l'URL du coordinateur : « 192.168.1.202/appsserver » → « http://192.168.1.202/appsserver/ ». */
function amz_address_central_url(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $host = amz_address_host(preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $value) ?? $value);
    if ($host === '') {
        return '';
    }
    $path = '/appsserver/';
    $candidate = preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', $value) ?? $value;
    $slash = strpos($candidate, '/');
    if ($slash !== false) {
        $path = substr($candidate, $slash);
        $path = '/' . trim($path, '/') . '/';
        if ($path === '//') {
            $path = '/';
        }
    }
    return 'http://' . $host . $path;
}

/** Adresse déclarée pour une machine, ou null si le fichier ne la connaît pas. */
function amz_address_config_for(string $machineId, bool $refresh = false): ?array
{
    $cfg = amz_addresses($refresh);
    return $cfg['machines'][strtolower(trim($machineId))] ?? null;
}

/**
 * Applique le fichier d'adresses sur un registre chargé.
 * Les valeurs du fichier gagnent toujours ; une machine absente du fichier
 * conserve l'adresse enregistrée (compatibilité avec un parc plus large).
 */
function amz_addresses_apply(array $registry): array
{
    $cfg = amz_addresses();
    if (!$cfg['exists']) {
        return $registry;
    }

    if ($cfg['central'] !== null) {
        $registry['central']['baseUrl'] = $cfg['central'];
    }
    if ($cfg['mode'] !== null) {
        $registry['central']['mode'] = $cfg['mode'];
    }

    foreach ($registry['machines'] as $index => $machine) {
        $id = (string) ($machine['id'] ?? '');
        if ($id === '' || !isset($cfg['machines'][$id])) {
            continue;
        }
        $registry['machines'][$index]['ip'] = $cfg['machines'][$id]['ip'];
        if (isset($cfg['machines'][$id]['port'])) {
            $registry['machines'][$index]['electronPort'] = (int) $cfg['machines'][$id]['port'];
        }
    }

    return $registry;
}

/**
 * Rapport lisible pour l'administration et le diagnostic.
 *
 * @return array{file:string,mtime:?string,exists:bool,count:int,central:?string,
 *               missing:array<int,string>,unknown:array<int,string>,errors:array<int,string>}
 */
function amz_addresses_report(array $registry): array
{
    $cfg = amz_addresses();
    $declared = array_keys($cfg['machines']);
    $registered = [];
    foreach (($registry['machines'] ?? []) as $machine) {
        $id = (string) ($machine['id'] ?? '');
        if ($id !== '') {
            $registered[] = $id;
        }
    }

    return [
        'file'    => $cfg['file'],
        'exists'  => $cfg['exists'],
        'mtime'   => $cfg['exists'] ? (string) date('c', (int) @filemtime($cfg['file'])) : null,
        'count'   => count($cfg['machines']),
        'central' => $cfg['central'],
        'missing' => array_values(array_diff($registered, $declared)),   // machines sans ligne
        'unknown' => array_values(array_diff($declared, $registered)),   // lignes sans machine
        'errors'  => $cfg['errors'],
    ];
}
