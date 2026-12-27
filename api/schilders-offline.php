<?php

declare(strict_types=1);

/**
 * Schilders offline-conversies: sync + handmatig markeren.
 *
 * CLI (op de server, na deploy):
 *   php api/schilders-offline.php sync
 *   php api/schilders-offline.php mark --lead=<id> --waarde=<bedrag>
 *   php api/schilders-offline.php status
 *   php api/schilders-offline.php purge
 *
 * HTTP (alleen met sync_token in private config):
 *   Authorization: Bearer <token>
 *   GET|POST ?action=sync|status|purge
 *   POST ?action=mark  body JSON: {lead_id, waarde_excl_btw}
 *
 * Standaard disabled/dry-run via schilders-ads-config.php.
 * Geen persoonsgegevens in output.
 */

require_once dirname(__DIR__) . '/lib/schilders_leads.php';
require_once dirname(__DIR__) . '/lib/schilders_offline.php';

function schilders_offline_cli_args(array $argv): array
{
    $out = ['cmd' => $argv[1] ?? 'sync', 'lead' => '', 'waarde' => ''];
    foreach (array_slice($argv, 2) as $arg) {
        if (str_starts_with($arg, '--lead=')) {
            $out['lead'] = substr($arg, 7);
        } elseif (str_starts_with($arg, '--waarde=')) {
            $out['waarde'] = substr($arg, 9);
        }
    }

    return $out;
}

/**
 * @return array<string, mixed>
 */
function schilders_offline_run_action(string $action, array $config, array $params = []): array
{
    if ($action === 'status') {
        $store = schilders_leads_read($config);
        $summaries = [];
        foreach ($store['leads'] as $lead) {
            if (is_array($lead)) {
                $summaries[] = schilders_lead_safe_summary($lead);
            }
        }

        return [
            'ok' => true,
            'enabled' => !empty($config['enabled']),
            'dry_run' => !empty($config['dry_run']) || empty($config['enabled']),
            'leads' => $summaries,
        ];
    }

    if ($action === 'purge') {
        $result = schilders_leads_purge_expired($config);

        return ['ok' => true, 'removed' => (int) ($result['removed'] ?? 0)];
    }

    if ($action === 'mark') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');
        $waarde = $params['waarde_excl_btw'] ?? $params['waarde'] ?? null;
        if (!is_numeric($waarde)) {
            return ['ok' => false, 'error' => 'invalid_value'];
        }
        $result = schilders_leads_mark_klant($config, $leadId, (float) $waarde);
        if (empty($result['ok'])) {
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'mark_failed')];
        }

        return [
            'ok' => true,
            'lead' => schilders_lead_safe_summary($result['lead'] ?? []),
        ];
    }

    if ($action === 'sync') {
        return schilders_offline_sync($config);
    }

    return ['ok' => false, 'error' => 'unknown_action'];
}

function schilders_offline_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (PHP_SAPI === 'cli') {
    $args = schilders_offline_cli_args($argv ?? []);
    $config = schilders_ads_load_config();
    $params = [
        'lead_id' => $args['lead'],
        'waarde_excl_btw' => $args['waarde'],
    ];
    $result = schilders_offline_run_action((string) $args['cmd'], $config, $params);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    exit(!empty($result['ok']) || isset($result['enabled']) ? 0 : 1);
}

// HTTP
$config = schilders_ads_load_config();
$expected = (string) ($config['sync_token'] ?? '');
$header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$got = '';
if (preg_match('/^Bearer\s+(\S+)/i', $header, $m)) {
    $got = $m[1];
}
if ($got === '') {
    $got = (string) ($_SERVER['HTTP_X_SCHILDERS_SYNC_TOKEN'] ?? '');
}

if (strlen($expected) < 32 || $got === '' || !hash_equals($expected, $got)) {
    schilders_offline_json(['ok' => false, 'error' => 'unauthorized'], 401);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? '');
$raw = file_get_contents('php://input') ?: '';
$body = [];
if ($raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $body = $decoded;
    }
}
if ($action === '' && isset($body['action'])) {
    $action = (string) $body['action'];
}
if ($action === '') {
    $action = 'status';
}

if ($action === 'mark' && $method !== 'POST') {
    schilders_offline_json(['ok' => false, 'error' => 'method'], 405);
}

$result = schilders_offline_run_action($action, $config, $body);
$status = !empty($result['ok']) || isset($result['enabled']) ? 200 : 400;
schilders_offline_json($result, $status);
