<?php
/**
 * /api/version.php — Identité du serveur (étape 2)
 * Sert de sonde « l'ordinateur est-il allumé et le portail installé ? »
 * Réponse volontairement minimale et rapide (pas d'accès disque lourd).
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

amz_handle_ping();

$registry = [];
try {
    $registry = amz_registry_load();
} catch (Throwable) {
    // registre illisible : le serveur reste joignable, on le signale
}

$host  = $_SERVER['SERVER_ADDR'] ?? ($_SERVER['SERVER_NAME'] ?? null);
$match = null;
foreach (($registry['machines'] ?? []) as $m) {
    if (($m['ip'] ?? null) === $host) {
        $match = $m;
        break;
    }
}

amz_json([
    'ok'          => true,
    'app'         => 'AMZ GAME MANAGER',
    'version'     => AMZ_VERSION,
    'status'      => 'ok',
    'role'        => 'xampp-portal',
    'machine'     => $match ? ['id' => $match['id'], 'name' => $match['name'], 'gameId' => $match['gameId']] : null,
    'host'        => $host,
    'base'        => amz_server_base(),
    'central'     => $registry['central'] ?? null,
    'registryOk'  => $registry !== [],
    'machineCount'=> count($registry['machines'] ?? []),
    'php'         => PHP_VERSION,
    'serverTime'  => date('c'),
    'uptimeBoot'  => @filemtime(__FILE__) ?: null,
]);
