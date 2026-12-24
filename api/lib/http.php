<?php
/**
 * Couche HTTP : réponses JSON, CORS restreint au réseau local, lecture des entrées,
 * sonde réseau (curl) utilisée par le monitoring.
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/* CORS                                                               */
/* ------------------------------------------------------------------ */

/**
 * Une origine est autorisée si son hôte est une IP privée, localhost,
 * un nom de machine local, ou si aucune origine n'est fournie (curl, Electron).
 */
function amz_origin_allowed(?string $origin): bool
{
    if ($origin === null || $origin === '') {
        return true;                       // appels serveur à serveur / outils
    }
    $host = parse_url($origin, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return false;
    }
    $host = strtolower($host);
    if ($host === 'localhost' || $host === '::1') {
        return true;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) === false) {
        return true;                       // nom NetBIOS/mDNS type "pc-basket"
    }
    return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

function amz_send_cors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if ($origin && amz_origin_allowed($origin)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Credentials: true');
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-AMZ-Token, X-Requested-With');
    header('Access-Control-Max-Age: 600');
}

/* ------------------------------------------------------------------ */
/* Réponses                                                           */
/* ------------------------------------------------------------------ */

function amz_json(mixed $data, int $code = 200): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        amz_send_cors();
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function amz_ok(array $payload = [], int $code = 200): void
{
    amz_json(array_merge(['ok' => true, 'serverTime' => date('c')], $payload), $code);
}

function amz_error(string $message, int $code = 400, array $extra = []): void
{
    amz_json(array_merge([
        'ok'      => false,
        'error'   => $message,
        'code'    => $code,
        'status'  => 'error',
    ], $extra), $code);
}

/* ------------------------------------------------------------------ */
/* Entrées                                                            */
/* ------------------------------------------------------------------ */

function amz_method(): string
{
    $m = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    // XAMPP/Apache ne transmet pas PUT/DELETE dans $_POST : on lit le corps brut.
    if ($m === 'POST' && isset($_POST['_method'])) {
        $m = strtoupper((string) $_POST['_method']);
    }
    return $m;
}

function amz_raw_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

function amz_input(): array
{
    $raw = amz_raw_body();
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        parse_str($raw, $parsed);
        if (is_array($parsed) && $parsed !== []) {
            return $parsed;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

function amz_q(string $key, ?string $default = null): ?string
{
    $v = $_GET[$key] ?? null;
    if (is_array($v)) {
        return $default;
    }
    if ($v === null || $v === '') {
        return $default;
    }
    return (string) $v;
}

function amz_bool(mixed $v, bool $default = false): bool
{
    if (is_bool($v)) {
        return $v;
    }
    if ($v === null) {
        return $default;
    }
    return in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on', 'oui'], true);
}

function amz_handle_ping(): void
{
    if (amz_method() === 'OPTIONS') {
        http_response_code(204);
        amz_send_cors();
        exit;
    }
}

/* ------------------------------------------------------------------ */
/* Sonde réseau (étape 4 l'utilise intensivement)                      */
/* ------------------------------------------------------------------ */

/**
 * Requête HTTP GET rapide et silencieuse.
 * @return array{reachable:bool,httpCode:int,latencyMs:int,json:?array,body:string,error:?string}
 */
function amz_probe(string $url, int $timeoutMs = 2500): array
{
    $start = microtime(true);
    $result = [
        'reachable' => false,
        'httpCode'  => 0,
        'latencyMs' => 0,
        'json'      => null,
        'body'      => '',
        'error'     => null,
    ];

    if (!function_exists('curl_init')) {
        $result['error'] = 'extension curl absente';
        return $result;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER  => true,
        CURLOPT_TIMEOUT_MS      => max(200, $timeoutMs),
        CURLOPT_CONNECTTIMEOUT_MS => max(200, min($timeoutMs, 1500)),
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 3,
        CURLOPT_SSL_VERIFYPEER  => false,
        CURLOPT_SSL_VERIFYHOST  => 0,
        CURLOPT_USERAGENT       => 'AMZ-GameManager/' . AMZ_VERSION,
        CURLOPT_HTTPHEADER      => ['Accept: application/json', 'Cache-Control: no-cache'],
    ]);
    $body = curl_exec($ch);
    $result['httpCode']  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $result['latencyMs'] = (int) round((microtime(true) - $start) * 1000);
    if ($body === false) {
        $result['error'] = curl_error($ch) ?: 'injoignable';
    } else {
        $result['body']      = (string) $body;
        $result['reachable'] = $result['httpCode'] > 0;
        $decoded = json_decode($result['body'], true);
        if (is_array($decoded)) {
            $result['json'] = $decoded;
        }
    }
    curl_close($ch);
    return $result;
}

/** Sonde locale (sans curl) : utile quand le serveur s'interroge lui-même. */
function amz_probe_self(string $path = '/api/version.php'): array
{
    $url = 'http://127.0.0.1' . $path;
    $start = microtime(true);
    $r = @file_get_contents($url, false, stream_context_create([
        'http' => ['timeout' => 2, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"],
    ]));
    return [
        'reachable' => $r !== false,
        'latencyMs' => (int) round((microtime(true) - $start) * 1000),
        'json'      => $r !== false ? json_decode($r, true) : null,
    ];
}

/** Base URL du serveur courant, ex. http://192.168.1.202/appsserver/ */
function amz_server_base(): string
{
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/x.php'));
    $base   = rtrim($dir, '/');                 // .../appsserver/api  → .../appsserver
    $base   = preg_replace('#/api$#', '', $base) ?? $base;
    return $scheme . '://' . $host . $base . '/';
}

/**
 * POST JSON vers une application tierce (Electron) — utilisé par /api/launch.php.
 * @return array{reachable:bool,httpCode:int,latencyMs:int,json:?array,body:string,error:?string}
 */
function amz_post_json(string $url, mixed $payload, int $timeoutMs = 5000): array
{
    $start  = microtime(true);
    $result = ['reachable' => false, 'httpCode' => 0, 'latencyMs' => 0, 'json' => null, 'body' => '', 'error' => null];

    if (!function_exists('curl_init')) {
        $result['error'] = 'extension curl absente côté serveur';
        return $result;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $result['error'] = 'charge utile non sérialisable';
        return $result;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER    => true,
        CURLOPT_POST              => true,
        CURLOPT_POSTFIELDS        => $json,
        CURLOPT_TIMEOUT_MS        => max(500, $timeoutMs),
        CURLOPT_CONNECTTIMEOUT_MS => max(300, min($timeoutMs, 2500)),
        CURLOPT_HTTPHEADER        => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Expect:',
        ],
        CURLOPT_USERAGENT         => 'AMZ-GameManager/' . AMZ_VERSION,
        CURLOPT_FOLLOWLOCATION    => false,   // une redirection n'est pas un lancement réussi
        CURLOPT_SSL_VERIFYPEER    => false,
        CURLOPT_SSL_VERIFYHOST    => 0,
    ]);
    $body = curl_exec($ch);
    $result['httpCode']  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $result['latencyMs'] = (int) round((microtime(true) - $start) * 1000);
    if ($body === false) {
        $result['error'] = curl_error($ch) ?: 'aucune réponse';
    } else {
        $result['body']      = (string) $body;
        $result['reachable'] = $result['httpCode'] > 0;
        $decoded = json_decode($result['body'], true);
        if (is_array($decoded)) {
            $result['json'] = $decoded;
        }
    }
    curl_close($ch);
    return $result;
}

/** Format court d'un horodatage ISO, pour les tableaux de bord. */
function amz_time_short(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts === false ? '—' : date('d/m H:i', $ts);
}
