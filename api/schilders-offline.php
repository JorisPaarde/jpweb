<?php

declare(strict_types=1);

/**
 * Schilders offline-conversies: sync + handmatig markeren + toestemming intrekken.
 *
 * CLI (op de server, na deploy):
 *   php api/schilders-offline.php sync
 *   php api/schilders-offline.php mark --lead=<id> --waarde=<bedrag>
 *   php api/schilders-offline.php status
 *   php api/schilders-offline.php purge
 *   php api/schilders-offline.php revoke --lead=<id>
 *   php api/schilders-offline.php revoke --email=<adres>
 *   php api/schilders-offline.php delete --lead=<id>
 *   php api/schilders-offline.php google_export [--preview]
 *   php api/schilders-offline.php google_check --lead=<id>
 *   php api/schilders-offline.php google_ack --lead=<id> --status=uploaded|failed [--error=...]
 *
 * HTTP (alleen met sync_token in private config):
 *   Authorization: Bearer <token>
 *   GET|POST ?action=sync|status|purge
 *   POST ?action=mark  body JSON: {lead_id, waarde_excl_btw}
 *   POST ?action=revoke body JSON: {lead_id} of {email}
 *   POST ?action=delete body JSON: {lead_id}
 *
 * Publiek (geen sync_token; wel lead_ref + revoke_token van dezelfde browser):
 *   POST ?action=browser_revoke  body JSON: {lead_id, revoke_token}
 *
 * google_export / google_check / google_ack zijn CLI-only (niet via HTTP).
 * Standaard disabled/dry-run via schilders-ads-config.php.
 * Geen persoonsgegevens in output.
 */

require_once dirname(__DIR__) . '/lib/schilders_leads.php';
require_once dirname(__DIR__) . '/lib/schilders_offline.php';

/** @var list<string> */
const SCHILDERS_OFFLINE_CLI_ONLY_ACTIONS = ['google_export', 'google_check', 'google_ack'];

function schilders_offline_cli_args(array $argv): array
{
    $out = [
        'cmd' => $argv[1] ?? 'sync',
        'lead' => '',
        'waarde' => '',
        'email' => '',
        'status' => '',
        'error' => '',
        'preview' => false,
    ];
    foreach (array_slice($argv, 2) as $arg) {
        if ($arg === '--preview') {
            $out['preview'] = true;
        } elseif (str_starts_with($arg, '--lead=')) {
            $out['lead'] = substr($arg, 7);
        } elseif (str_starts_with($arg, '--waarde=')) {
            $out['waarde'] = substr($arg, 9);
        } elseif (str_starts_with($arg, '--email=')) {
            $out['email'] = substr($arg, 8);
        } elseif (str_starts_with($arg, '--status=')) {
            $out['status'] = substr($arg, 9);
        } elseif (str_starts_with($arg, '--error=')) {
            $out['error'] = substr($arg, 8);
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
        $detailed = schilders_leads_read_detailed($config);
        if (!empty($detailed['corrupt'])) {
            return ['ok' => false, 'error' => 'leads_store_corrupt', 'corrupt' => true];
        }
        $summaries = [];
        foreach ($detailed['store']['leads'] as $lead) {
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
        if (!empty($result['corrupt'])) {
            return ['ok' => false, 'error' => 'leads_store_corrupt', 'corrupt' => true, 'removed' => 0];
        }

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

    if ($action === 'revoke') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');
        $email = (string) ($params['email'] ?? '');
        $result = schilders_leads_revoke($config, $leadId, $email);
        if (empty($result['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'revoke_failed'),
                'revoked' => (int) ($result['revoked'] ?? 0),
            ];
        }

        return ['ok' => true, 'revoked' => (int) ($result['revoked'] ?? 0)];
    }

    if ($action === 'delete') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');
        $result = schilders_leads_delete($config, $leadId);
        if (empty($result['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'delete_failed'),
                'deleted' => (int) ($result['deleted'] ?? 0),
            ];
        }

        return ['ok' => true, 'deleted' => (int) ($result['deleted'] ?? 0)];
    }

    if ($action === 'browser_revoke') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');
        $token = (string) ($params['revoke_token'] ?? '');
        $result = schilders_leads_revoke_with_token($config, $leadId, $token);
        if (empty($result['ok'])) {
            // Geen onderscheid not_found vs invalid naar buiten (geen enumeratie).
            return ['ok' => false, 'error' => 'revoke_failed'];
        }

        return ['ok' => true];
    }

    if ($action === 'sync') {
        return schilders_offline_sync($config);
    }

    if ($action === 'google_export') {
        return schilders_offline_google_export($config, !empty($params['preview']));
    }

    if ($action === 'google_check') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');

        return schilders_offline_google_check($config, $leadId);
    }

    if ($action === 'google_ack') {
        $leadId = (string) ($params['lead_id'] ?? $params['lead'] ?? '');
        $status = (string) ($params['status'] ?? '');
        $error = isset($params['error']) ? (string) $params['error'] : null;

        return schilders_offline_google_ack($config, $leadId, $status, $error);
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
        'email' => $args['email'],
        'status' => $args['status'],
        'error' => $args['error'],
        'preview' => $args['preview'],
    ];
    $result = schilders_offline_run_action((string) $args['cmd'], $config, $params);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    exit(!empty($result['ok']) || isset($result['enabled']) || isset($result['conversions']) ? 0 : 1);
}

// HTTP
$config = schilders_ads_load_config();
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

// CLI-only acties nooit via HTTP, ook niet met sync_token.
if (in_array($action, SCHILDERS_OFFLINE_CLI_ONLY_ACTIONS, true)) {
    schilders_offline_json(['ok' => false, 'error' => 'cli_only'], 403);
}

// Publieke browser-revoke: alleen met lead_id + revoke_token, geen sync_token.
if ($action === 'browser_revoke') {
    if ($method !== 'POST') {
        schilders_offline_json(['ok' => false, 'error' => 'method'], 405);
    }
    $result = schilders_offline_run_action('browser_revoke', $config, $body);
    schilders_offline_json($result, !empty($result['ok']) ? 200 : 400);
}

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

if (in_array($action, ['mark', 'revoke', 'delete'], true) && $method !== 'POST') {
    schilders_offline_json(['ok' => false, 'error' => 'method'], 405);
}

$result = schilders_offline_run_action($action, $config, $body);
$status = !empty($result['ok']) || isset($result['enabled']) ? 200 : 400;
schilders_offline_json($result, $status);
