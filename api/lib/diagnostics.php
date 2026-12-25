<?php
/**
 * Contrôles d'installation — logique partagée.
 * Utilisée à la fois par l'API JSON (api/config-check.php) et par la page
 * diagnostic.php, qui la rend en HTML côté serveur (aucun JavaScript requis).
 */
declare(strict_types=1);

/** @return array{checks:array<int,array<string,mixed>>,summary:array<string,int>} */
function amz_run_diagnostics(): array
{
    $checks = [];
    $add = static function (string $id, string $label, bool $ok, string $detail = '', string $level = 'error') use (&$checks): void {
        $checks[] = ['id' => $id, 'label' => $label, 'ok' => $ok, 'detail' => $detail, 'level' => $ok ? 'ok' : $level];
    };

    /* ---------- Environnement ---------- */
    $add('php', 'PHP 8.0 ou supérieur', version_compare(PHP_VERSION, '8.0.0', '>='), 'Version détectée : ' . PHP_VERSION);
    $add('json', 'Extension JSON', extension_loaded('json'), extension_loaded('json') ? 'disponible' : 'activez php_json dans php.ini');
    $add('curl', 'Extension cURL (monitoring réseau)', extension_loaded('curl'), extension_loaded('curl') ? 'disponible' : 'décommentez extension=curl dans php.ini');
    $add('mbstring', 'Extension mbstring', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'disponible' : 'activez php_mbstring dans php.ini');
    $add('session', 'Sessions PHP (connexion admin)', session_status() !== PHP_SESSION_DISABLED, 'session.save_path = ' . (ini_get('session.save_path') ?: 'valeur par défaut'));

    /* ---------- Droits d'écriture ---------- */
    $dataExists   = is_dir(AMZ_DATA);
    $dataWritable = $dataExists && is_writable(AMZ_DATA);
    $add('data-dir', 'Dossier data/ présent', $dataExists, AMZ_DATA);
    $add('data-writable', 'Dossier data/ inscriptible', $dataWritable, $dataWritable ? 'Apache peut écrire' : 'Windows : clic droit sur data → Propriétés → Sécurité');

    $probeWrite = false;
    if ($dataWritable) {
        try {
            JsonStore::write('_selfcheck.json', ['at' => date('c')]);
            $back = JsonStore::read('_selfcheck.json', []);
            @unlink(JsonStore::path('_selfcheck.json'));
            $probeWrite = isset($back['at']);
        } catch (Throwable) {
            $probeWrite = false;
        }
    }
    $add('write-test', 'Écriture + relecture JSON', $probeWrite, $probeWrite ? 'aller-retour réussi' : 'écriture impossible dans data/');

    /* ---------- Registre ---------- */
    $registryOk = false;
    $machineCount = 0;
    $detail = 'data/machines.json illisible';
    try {
        $reg = amz_registry_load();
        $machineCount = count($reg['machines'] ?? []);
        $registryOk = $machineCount > 0;
        $detail = $machineCount . ' machine(s) dans le registre';
    } catch (Throwable $e) {
        $detail = $e->getMessage();
    }
    $add('registry', 'Registre des machines lisible', $registryOk, $detail);

    /* ---------- Images des machines ---------- */
    $imagesTotal = 0;
    $imagesMissing = [];
    try {
        foreach ((amz_registry_load()['machines'] ?? []) as $m) {
            $img = (string) ($m['image'] ?? '');
            if ($img === '') {
                continue;
            }
            $imagesTotal++;
            if (preg_match('#^https?://#i', $img)) {
                continue;                      // image distante : non vérifiable hors ligne
            }
            if (!is_file(AMZ_ROOT . '/' . ltrim($img, '/'))) {
                $imagesMissing[] = $img;
            }
        }
    } catch (Throwable) {
    }
    $add(
        'images',
        'Images des machines présentes',
        $imagesMissing === [] && $imagesTotal > 0,
        $imagesMissing === []
            ? $imagesTotal . ' visuel(s) trouvé(s) dans assets/images/web/'
            : 'manquant(s) : ' . implode(', ', array_slice($imagesMissing, 0, 3)),
        'warn'
    );

    /* ---------- Fichier d'adresses (étape 12) ---------- */
    $addr = amz_addresses();
    if (!$addr['exists']) {
        $add('addresses', "Fichier d'adresses présent", false, $addr['file'] . ' introuvable', 'error');
    } else {
        $addrOk = $addr['readable'] && $addr['machines'] !== [] && $addr['errors'] === [];
        $addrDetail = count($addr['machines']) . ' adresse(s) de jeu lue(s)'
            . ($addr['central'] !== null ? ' · coordinateur ' . $addr['central'] : ' · coordinateur non déclaré')
            . ($addr['errors'] !== [] ? ' · ' . implode(' ; ', array_slice($addr['errors'], 0, 2)) : '');
        $add('addresses', "Fichier d'adresses lisible", $addrOk, $addrDetail, 'error');
    }

    /* ---------- Mode grand événement (étape 13) ---------- */
    $evtReport = amz_event_report(amz_registry_load());
    $evtOn     = array_values(array_filter($evtReport['machines'], static fn(array $r): bool => $r['eventMode']));
    $add(
        'event',
        'Mode grand événement',
        true,
        $evtOn === []
            ? 'inactif sur tout le parc'
            : count($evtOn) . ' machine(s) en mode événement · '
                . (int) $evtReport['totals']['games'] . ' partie(s) récupérée(s)'
                . ($evtReport['lastSync'] !== null ? ' · dernière synchro ' . date('d/m H:i', strtotime((string) $evtReport['lastSync'])) : ''),
        'info'
    );

    /* ---------- Authentification ---------- */
    $authOk = false;
    $mustChange = false;
    $authDetail = '';
    try {
        $auth = amz_auth_boot();
        $authOk = !empty($auth['passwordHash']);
        $mustChange = (bool) ($auth['mustChange'] ?? false);
        $authDetail = $authOk
            ? ($mustChange ? 'mot de passe par défaut encore actif (amz2026)' : 'mot de passe personnalisé')
            : 'data/auth.json invalide';
    } catch (Throwable $e) {
        $authDetail = $e->getMessage();
    }
    $add('auth', 'Administration protégée', $authOk, $authDetail, $mustChange ? 'warn' : 'error');

    /* ---------- Réseau ---------- */
    $add('server-base', 'URL de base détectée', true, amz_server_base());

    $centralUrl = '';
    try {
        $centralUrl = (string) (amz_registry_load()['central']['baseUrl'] ?? '');
    } catch (Throwable) {
    }
    if ($centralUrl !== '') {
        $probe = amz_probe(rtrim($centralUrl, '/') . '/api/version.php', 2000);
        $isSelf = parse_url($centralUrl, PHP_URL_HOST) === ($_SERVER['SERVER_ADDR'] ?? '');
        $add(
            'central',
            'Coordinateur joignable',
            $probe['reachable'],
            $probe['reachable']
                ? $centralUrl . ' (' . $probe['latencyMs'] . ' ms)'
                : $centralUrl . ' — injoignable' . ($isSelf ? ' (ce PC est le coordinateur : normal)' : ''),
            'warn'
        );
    }

    /* ---------- Identification du PC ---------- */
    $localIps = [];
    try {
        $name = gethostname();
        $resolved = $name ? @gethostbynamel($name) : false;
        if (is_array($resolved)) {
            $localIps = $resolved;
        }
    } catch (Throwable) {
    }
    $add('local-ip', 'IP(s) locale(s) détectée(s)', $localIps !== [], $localIps ? implode(', ', $localIps) : 'indéterminée (fréquent sous XAMPP/Windows)', 'warn');

    $failed = count(array_filter($checks, static fn(array $c): bool => !$c['ok'] && $c['level'] === 'error'));

    return [
        'checks'  => $checks,
        'summary' => [
            'total'    => count($checks),
            'passed'   => count(array_filter($checks, static fn(array $c): bool => $c['ok'])),
            'failed'   => $failed,
            'warnings' => count(array_filter($checks, static fn(array $c): bool => !$c['ok'] && $c['level'] === 'warn')),
        ],
    ];
}
