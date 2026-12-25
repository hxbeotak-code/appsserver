<?php
/**
 * AMZ GAME MANAGER — bootstrap commun à toutes les API
 * Cible : XAMPP / PHP 8.0+ (aucune dépendance externe)
 */
declare(strict_types=1);

define('AMZ_VERSION', '3.0.0');
define('AMZ_ROOT', dirname(__DIR__, 2));          // racine du dossier appsserver
define('AMZ_DATA', AMZ_ROOT . '/data');
define('AMZ_CONFIG', AMZ_ROOT . '/config');        // adresses du parc (adresses.txt)
define('AMZ_TIMEZONE', 'Africa/Porto-Novo');

date_default_timezone_set(AMZ_TIMEZONE);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/addresses.php';
require_once __DIR__ . '/registry_model.php';
require_once __DIR__ . '/event_model.php';     // mode grand événement (étape 13)

// Les erreurs PHP ne doivent jamais casser le JSON renvoyé au client.
ini_set('display_errors', '0');
error_reporting(E_ALL);

set_error_handler(static function (int $no, string $str, string $file = '', int $line = 0): bool {
    $GLOBALS['AMZ_LAST_ERROR'] = $str . ' @ ' . basename($file) . ':' . $line;
    return true;
});
