<?php
/**
 * /api/registry.php — Registre unique des machines (étape 2)
 *
 * GET                        → registre public (portail, monitoring, admin)
 * POST   {machine}           → ajouter une machine          [admin]
 * PUT    ?id=xxx {machine}   → modifier une machine (dont IP) [admin]
 * DELETE ?id=xxx             → supprimer une machine        [admin]
 * POST   ?action=settings    → réglages globaux + coordinateur [admin]
 * POST   ?action=test        → valider un formulaire sans enregistrer [admin]
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

amz_handle_ping();
$method = amz_method();

try {
    switch ($method) {

        /* ---------------- LECTURE ---------------- */
        case 'GET':
            amz_json(amz_registry_public());

        /* ---------------- AJOUT ---------------- */
        case 'POST':
            amz_auth_require();
            $input  = amz_input();
            $action = amz_q('action', 'add');

            if ($action === 'settings') {
                $registry = amz_registry_load();
                $central  = is_array($input['central'] ?? null) ? $input['central'] : [];
                $settings = is_array($input['settings'] ?? null) ? $input['settings'] : [];

                if (isset($central['baseUrl'])) {
                    $url = trim((string) $central['baseUrl']);
                    if ($url !== '' && !str_starts_with($url, '/')) {
                        if (!preg_match('#^https?://[^\s]+$#i', $url)) {
                            amz_error('URL du coordinateur invalide (ex. http://192.168.1.202/appsserver/)', 422);
                        }
                        if (!str_ends_with($url, '/')) {
                            $url .= '/';
                        }
                    }
                    $registry['central']['baseUrl'] = $url;
                }
                if (isset($central['mode'])) {
                    $mode = (string) $central['mode'];
                    if (!in_array($mode, ['hybrid', 'central', 'local'], true)) {
                        amz_error('Mode invalide (hybrid | central | local)', 422);
                    }
                    $registry['central']['mode'] = $mode;
                }
                if (isset($settings['monitorIntervalMs'])) {
                    $registry['settings']['monitorIntervalMs'] = max(3000, min(120000, (int) $settings['monitorIntervalMs']));
                }
                if (isset($settings['healthTimeoutMs'])) {
                    $registry['settings']['healthTimeoutMs'] = max(500, min(15000, (int) $settings['healthTimeoutMs']));
                }
                if (isset($settings['electronPort'])) {
                    $registry['settings']['electronPort'] = max(1, min(65535, (int) $settings['electronPort']));
                }
                if (isset($settings['launchTimeoutMs'])) {
                    $registry['settings']['launchTimeoutMs'] = max(500, min(20000, (int) $settings['launchTimeoutMs']));
                }
                if (isset($settings['launchPath'])) {
                    $lp = trim((string) $settings['launchPath']) ?: '/api/data';
                    $registry['settings']['launchPath'] = str_starts_with($lp, '/') ? $lp : '/' . $lp;
                }
                if (isset($settings['healthPath'])) {
                    $hp = trim((string) $settings['healthPath']) ?: '/health';
                    $registry['settings']['healthPath'] = str_starts_with($hp, '/') ? $hp : '/' . $hp;
                }
                $saved = amz_registry_save($registry);
                amz_ok(['registry' => amz_registry_public($saved)]);
            }

            // Validation à blanc (bouton « Vérifier » du formulaire)
            $dryRun = ($action === 'test');
            $registry = amz_registry_load();
            $result   = amz_machine_normalize($input, $registry, null);
            if ($result['errors'] !== []) {
                amz_error('Formulaire incomplet', 422, ['fields' => $result['errors']]);
            }
            if ($dryRun) {
                amz_ok([
                    'preview' => amz_machine_public($result['machine'], $registry),
                    'message' => 'Formulaire valide (non enregistré)',
                ]);
            }
            $registry['machines'][] = $result['machine'];
            $saved = amz_registry_save($registry);
            amz_ok([
                'message'  => 'Machine ajoutée',
                'machine'  => amz_machine_public($result['machine'], $saved),
                'registry' => amz_registry_public($saved),
            ], 201);

        /* ---------------- MODIFICATION ---------------- */
        case 'PUT':
            amz_auth_require();
            $id = amz_q('id', (string) (amz_input()['id'] ?? ''));
            if ($id === null || $id === '') {
                amz_error('Paramètre id manquant', 400);
            }
            $registry = amz_registry_load();
            $index    = amz_machine_index($registry, $id);
            if ($index === null) {
                amz_error("Machine « $id » introuvable", 404);
            }
            $input  = amz_input();
            $merged = array_merge($registry['machines'][$index], $input);
            $result = amz_machine_normalize($merged, $registry, $id);
            if ($result['errors'] !== []) {
                amz_error('Formulaire incomplet', 422, ['fields' => $result['errors']]);
            }
            $registry['machines'][$index] = $result['machine'];
            $saved = amz_registry_save($registry);
            amz_ok([
                'message'  => 'Machine mise à jour',
                'machine'  => amz_machine_public($result['machine'], $saved),
                'registry' => amz_registry_public($saved),
            ]);

        /* ---------------- SUPPRESSION ---------------- */
        case 'DELETE':
            amz_auth_require();
            $id = amz_q('id');
            if ($id === null || $id === '') {
                amz_error('Paramètre id manquant', 400);
            }
            $registry = amz_registry_load();
            $index    = amz_machine_index($registry, $id);
            if ($index === null) {
                amz_error("Machine « $id » introuvable", 404);
            }
            $removed = $registry['machines'][$index];
            // Sécurité : on garde une trace horodatée des suppressions
            $log = JsonStore::read('deleted-machines.json', []);
            $log[] = ['machine' => $removed, 'deletedAt' => date('c'), 'by' => $_SERVER['REMOTE_ADDR'] ?? '?'];
            JsonStore::write('deleted-machines.json', array_slice($log, -200));

            array_splice($registry['machines'], $index, 1);
            $saved = amz_registry_save($registry);
            amz_ok([
                'message'  => 'Machine supprimée',
                'deleted'  => $id,
                'registry' => amz_registry_public($saved),
            ]);

        default:
            amz_error('Méthode non autorisée', 405);
    }
} catch (RuntimeException $e) {
    amz_error($e->getMessage(), 500);
} catch (Throwable $e) {
    amz_error('Erreur serveur : ' . $e->getMessage(), 500);
}
