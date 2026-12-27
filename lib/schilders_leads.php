<?php

declare(strict_types=1);

/**
 * Opslag van schildersaanvragen voor offline conversiemeting.
 * Buiten de webroot, met flock. Fouten mogen formulierverzending nooit breken.
 */

const SCHILDERS_LEAD_ID_MAX = 32;
const SCHILDERS_CLICK_ID_MAX = 200;
const SCHILDERS_UTM_MAX = 120;
const SCHILDERS_CLICK_RETENTION_DAYS = 90;

/**
 * @return array<string, mixed>
 */
function schilders_ads_default_config(): array
{
    return [
        'enabled' => false,
        'dry_run' => true,
        'leads_dir' => dirname(__DIR__) . '/../private/schilders-leads',
        'retention_days' => 180,
        'sync_token' => '',
        'google' => [
            'customer_id' => '1896497464',
            'conversion_action_id' => '7964942340',
            'developer_token' => '',
            'oauth_client_id' => '',
            'oauth_client_secret' => '',
            'oauth_refresh_token' => '',
            'login_customer_id' => '',
            'api_version' => 'v18',
        ],
        'meta' => [
            // Publiek pixel-id JP Web Creation; CAPI-token alleen via private config.
            'pixel_id' => '1714283113475920',
            'access_token' => '',
            'event_name' => 'Purchase',
            'api_version' => 'v21.0',
            'test_event_code' => '',
        ],
        'rompslomp' => [
            'base_url' => 'https://api.rompslomp.nl',
            'company_id' => '',
            'api_token' => '',
            'product_keywords' => [
                'profielbeheer',
                'digitale opname',
                'plek- en profielcheck',
                'google-bedrijfsprofiel',
            ],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function schilders_ads_load_config(?string $overridePath = null): array
{
    $candidates = [];
    if ($overridePath !== null && $overridePath !== '') {
        $candidates[] = $overridePath;
    }
    $env = getenv('JPWEB_SCHILDERS_ADS_CONFIG');
    if (is_string($env) && $env !== '') {
        $candidates[] = $env;
    }
    $webroot = dirname(__DIR__);
    $candidates[] = $webroot . '/../private/schilders-ads-config.php';
    $candidates[] = '/home/jpwebcreation/private/schilders-ads-config.php';

    $defaults = schilders_ads_default_config();
    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || $candidate === '' || !is_readable($candidate)) {
            continue;
        }
        $loaded = require $candidate;
        if (!is_array($loaded)) {
            continue;
        }

        return array_replace_recursive($defaults, $loaded);
    }

    return $defaults;
}

function schilders_leads_dir(array $config): string
{
    $dir = (string) ($config['leads_dir'] ?? '');
    if ($dir === '') {
        $dir = dirname(__DIR__) . '/../private/schilders-leads';
    }

    return rtrim($dir, '/');
}

function schilders_leads_path(array $config): string
{
    return schilders_leads_dir($config) . '/leads.json';
}

/**
 * Zorg dat de map bestaat (0700). Geeft false bij fout i.p.v. exception.
 */
function schilders_leads_ensure_dir(array $config): bool
{
    $dir = schilders_leads_dir($config);
    if (is_dir($dir)) {
        @chmod($dir, 0700);

        return true;
    }

    if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return false;
    }
    @chmod($dir, 0700);

    return true;
}

/**
 * @return array{leads: array<string, array<string, mixed>>}
 */
function schilders_leads_empty_store(): array
{
    return ['leads' => []];
}

/**
 * Lees de store onder shared lock. Lege store bij ontbrekend bestand.
 *
 * @return array{leads: array<string, array<string, mixed>>}
 */
function schilders_leads_read(array $config): array
{
    $path = schilders_leads_path($config);
    if (!is_readable($path)) {
        return schilders_leads_empty_store();
    }

    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        return schilders_leads_empty_store();
    }

    try {
        if (!flock($fh, LOCK_SH)) {
            return schilders_leads_empty_store();
        }
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }

    if (!is_string($raw) || trim($raw) === '') {
        return schilders_leads_empty_store();
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['leads']) || !is_array($decoded['leads'])) {
        return schilders_leads_empty_store();
    }

    $leads = [];
    foreach ($decoded['leads'] as $id => $row) {
        if (is_string($id) && is_array($row)) {
            $leads[$id] = $row;
        }
    }

    return ['leads' => $leads];
}

/**
 * Schrijf de store atomisch onder exclusive lock.
 *
 * @param array{leads: array<string, array<string, mixed>>} $store
 */
function schilders_leads_write(array $config, array $store): bool
{
    if (!schilders_leads_ensure_dir($config)) {
        return false;
    }

    $path = schilders_leads_path($config);
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
    $json = json_encode($store, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json)) {
        return false;
    }

    $fh = @fopen($tmp, 'cb');
    if ($fh === false) {
        return false;
    }

    try {
        if (!flock($fh, LOCK_EX)) {
            return false;
        }
        ftruncate($fh, 0);
        rewind($fh);
        if (fwrite($fh, $json . "\n") === false) {
            return false;
        }
        fflush($fh);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }

    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);

        return false;
    }
    @chmod($path, 0600);

    return true;
}

/**
 * Update onder exclusive lock (read-modify-write).
 *
 * @param callable(array{leads: array<string, array<string, mixed>>}): array{leads: array<string, array<string, mixed>>} $mutator
 */
function schilders_leads_mutate(array $config, callable $mutator): bool
{
    if (!schilders_leads_ensure_dir($config)) {
        return false;
    }

    $path = schilders_leads_path($config);
    $fh = @fopen($path, file_exists($path) ? 'c+b' : 'w+b');
    if ($fh === false) {
        return false;
    }

    try {
        if (!flock($fh, LOCK_EX)) {
            return false;
        }

        rewind($fh);
        $raw = stream_get_contents($fh);
        $store = schilders_leads_empty_store();
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['leads']) && is_array($decoded['leads'])) {
                $leads = [];
                foreach ($decoded['leads'] as $id => $row) {
                    if (is_string($id) && is_array($row)) {
                        $leads[$id] = $row;
                    }
                }
                $store = ['leads' => $leads];
            }
        }

        $next = $mutator($store);
        if (!is_array($next) || !isset($next['leads']) || !is_array($next['leads'])) {
            return false;
        }

        $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }

        ftruncate($fh, 0);
        rewind($fh);
        if (fwrite($fh, $json . "\n") === false) {
            return false;
        }
        fflush($fh);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }

    @chmod($path, 0600);

    return true;
}

function schilders_sanitize_lead_id(string $value): string
{
    $value = strtolower(trim($value));
    if ($value === '' || !preg_match('/^[a-z0-9]{8,' . SCHILDERS_LEAD_ID_MAX . '}$/', $value)) {
        return '';
    }

    return $value;
}

function schilders_sanitize_click_id(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{1,' . SCHILDERS_CLICK_ID_MAX . '}$/', $value)) {
        return '';
    }

    return $value;
}

function schilders_sanitize_utm(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        $value = mb_substr($value, 0, SCHILDERS_UTM_MAX);
    } else {
        $value = substr($value, 0, SCHILDERS_UTM_MAX);
    }

    return $value;
}

function schilders_sanitize_ads_consent(string $value): string
{
    $value = strtolower(trim($value));

    return in_array($value, ['granted', 'denied', 'unknown'], true) ? $value : 'unknown';
}

function schilders_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

/**
 * Nederlandse telefoon naar E.164 (+31…), anders lege string.
 */
function schilders_normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }
    if (str_starts_with($digits, '0') && strlen($digits) >= 9) {
        $digits = '31' . substr($digits, 1);
    }
    if (!preg_match('/^[1-9]\d{7,14}$/', $digits)) {
        return '';
    }

    return '+' . $digits;
}

function schilders_hash_email(string $email): string
{
    $normalized = schilders_normalize_email($email);
    if ($normalized === '' || !filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    return hash('sha256', $normalized);
}

function schilders_hash_phone(string $phone): string
{
    $normalized = schilders_normalize_phone($phone);
    if ($normalized === '') {
        return '';
    }

    return hash('sha256', $normalized);
}

function schilders_amsterdam_now(): string
{
    try {
        $dt = new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam'));
    } catch (Throwable $e) {
        $dt = new DateTimeImmutable('now');
    }

    return $dt->format('Y-m-d\TH:i:sP');
}

/**
 * Bouw een leadrecord uit een geslaagde formulierinzending.
 * Zonder advertentietoestemming: geen click-ID's, e-mail of telefoon.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|null
 */
function schilders_lead_from_submission(array $input): ?array
{
    $leadId = schilders_sanitize_lead_id((string) ($input['lead_id'] ?? $input['lead_ref'] ?? ''));
    if ($leadId === '') {
        $leadId = bin2hex(random_bytes(8));
    }

    $funnel = (string) ($input['funnel'] ?? $input['pijnpunt'] ?? '');
    if (!in_array($funnel, ['eigen-aanvragen', 'voor-niets-rijden'], true)) {
        return null;
    }

    $consent = schilders_sanitize_ads_consent((string) ($input['ads_consent'] ?? 'unknown'));
    $granted = $consent === 'granted';

    $record = [
        'lead_id' => $leadId,
        'ontvangen_op' => (string) ($input['ontvangen_op'] ?? schilders_amsterdam_now()),
        'funnel' => $funnel,
        'form_page' => (string) ($input['form_page'] ?? ''),
        'utm_source' => schilders_sanitize_utm((string) ($input['utm_source'] ?? '')),
        'utm_medium' => schilders_sanitize_utm((string) ($input['utm_medium'] ?? '')),
        'utm_campaign' => schilders_sanitize_utm((string) ($input['utm_campaign'] ?? '')),
        'utm_content' => schilders_sanitize_utm((string) ($input['utm_content'] ?? '')),
        'utm_term' => schilders_sanitize_utm((string) ($input['utm_term'] ?? '')),
        'ads_consent' => $consent,
        'ads_consent_ts' => (string) ($input['ads_consent_ts'] ?? ''),
        'gclid' => '',
        'gbraid' => '',
        'wbraid' => '',
        'fbclid' => '',
        'fbc' => '',
        'fbp' => '',
        'click_ts' => '',
        'email' => '',
        'phone' => '',
        'email_hash' => '',
        'phone_hash' => '',
        'status' => 'nieuw',
        'rompslomp_contact_id' => null,
        'rompslomp_quotation_id' => null,
        'waarde_excl_btw' => null,
        'klant_op' => null,
        'klant_bron' => null,
        'google_status' => 'pending',
        'google_op' => null,
        'meta_status' => 'pending',
        'meta_op' => null,
        'upload_attempts' => 0,
        'last_error' => null,
    ];

    if ($granted) {
        $record['gclid'] = schilders_sanitize_click_id((string) ($input['gclid'] ?? ''));
        $record['gbraid'] = schilders_sanitize_click_id((string) ($input['gbraid'] ?? ''));
        $record['wbraid'] = schilders_sanitize_click_id((string) ($input['wbraid'] ?? ''));
        $record['fbclid'] = schilders_sanitize_click_id((string) ($input['fbclid'] ?? ''));
        $record['fbc'] = schilders_sanitize_click_id((string) ($input['fbc'] ?? ''));
        $record['fbp'] = schilders_sanitize_click_id((string) ($input['fbp'] ?? ''));
        $clickTs = trim((string) ($input['click_ts'] ?? ''));
        if ($clickTs !== '' && preg_match('/^\d{4}-\d{2}-\d{2}T/', $clickTs)) {
            $record['click_ts'] = substr($clickTs, 0, 40);
        }

        $email = schilders_normalize_email((string) ($input['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $record['email'] = $email;
            $record['email_hash'] = schilders_hash_email($email);
        }
        $phoneRaw = (string) ($input['phone'] ?? $input['profiel_of_telefoon'] ?? '');
        $phone = schilders_normalize_phone($phoneRaw);
        if ($phone !== '') {
            $record['phone'] = $phone;
            $record['phone_hash'] = schilders_hash_phone($phone);
        }
    }

    return $record;
}

/**
 * Voeg een lead toe. Bestaand lead_id → geen tweede record (idempotent).
 * Geeft lead_id terug of null bij fout / geweigerd.
 *
 * @param array<string, mixed> $input
 */
function schilders_leads_store_submission(array $config, array $input): ?string
{
    try {
        $record = schilders_lead_from_submission($input);
        if ($record === null) {
            return null;
        }

        $leadId = (string) $record['lead_id'];
        $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $record): array {
            if (isset($store['leads'][$leadId])) {
                return $store;
            }
            $store['leads'][$leadId] = $record;

            return $store;
        });

        return $ok ? $leadId : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * @return array<string, mixed>|null
 */
function schilders_leads_get(array $config, string $leadId): ?array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '') {
        return null;
    }
    $store = schilders_leads_read($config);

    return isset($store['leads'][$leadId]) && is_array($store['leads'][$leadId])
        ? $store['leads'][$leadId]
        : null;
}

/**
 * Markeer handmatig als klant met werkelijke waarde excl. btw.
 *
 * @return array{ok:bool, error?:string, lead?:array<string, mixed>}
 */
function schilders_leads_mark_klant(array $config, string $leadId, float $waardeExclBtw, ?string $klantOp = null): array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '') {
        return ['ok' => false, 'error' => 'invalid_lead'];
    }
    if (!is_finite($waardeExclBtw) || $waardeExclBtw < 0) {
        return ['ok' => false, 'error' => 'invalid_value'];
    }

    $klantOp = $klantOp !== null && $klantOp !== '' ? $klantOp : schilders_amsterdam_now();
    $updated = null;
    $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $waardeExclBtw, $klantOp, &$updated): array {
        if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
            return $store;
        }
        $row = $store['leads'][$leadId];
        // Al geüpload: waarde/status niet meer wijzigen (voorkomt dubbele of gewijzigde uploads).
        if (($row['google_status'] ?? '') === 'uploaded' || ($row['meta_status'] ?? '') === 'uploaded') {
            $updated = $row;

            return $store;
        }
        $row['status'] = 'klant';
        $row['waarde_excl_btw'] = round($waardeExclBtw, 2);
        $row['klant_op'] = $klantOp;
        $row['klant_bron'] = 'handmatig';
        $store['leads'][$leadId] = $row;
        $updated = $row;

        return $store;
    });

    if (!$ok || $updated === null) {
        return ['ok' => false, 'error' => $updated === null ? 'not_found' : 'write_failed'];
    }

    return ['ok' => true, 'lead' => $updated];
}

/**
 * Verwijder leads ouder dan retention_days. Geen persoonsgegevens in return.
 *
 * @return array{removed:int}
 */
function schilders_leads_purge_expired(array $config): array
{
    $days = (int) ($config['retention_days'] ?? 180);
    if ($days < 1) {
        $days = 180;
    }
    $cutoff = time() - ($days * 86400);
    $removed = 0;

    schilders_leads_mutate($config, static function (array $store) use ($cutoff, &$removed): array {
        $next = [];
        foreach ($store['leads'] as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $received = (string) ($row['ontvangen_op'] ?? '');
            $ts = $received !== '' ? strtotime($received) : false;
            if ($ts !== false && $ts < $cutoff) {
                $removed++;
                continue;
            }
            $next[$id] = $row;
        }
        $store['leads'] = $next;

        return $store;
    });

    return ['removed' => $removed];
}

/**
 * Veilige samenvatting zonder e-mail, telefoon of click-ID's in platte tekst.
 *
 * @param array<string, mixed> $lead
 * @return array<string, mixed>
 */
function schilders_lead_safe_summary(array $lead): array
{
    return [
        'lead_id' => (string) ($lead['lead_id'] ?? ''),
        'funnel' => (string) ($lead['funnel'] ?? ''),
        'status' => (string) ($lead['status'] ?? ''),
        'ads_consent' => (string) ($lead['ads_consent'] ?? ''),
        'has_google_click' => ((string) ($lead['gclid'] ?? '') !== '' || (string) ($lead['gbraid'] ?? '') !== '' || (string) ($lead['wbraid'] ?? '') !== ''),
        'has_meta_click' => ((string) ($lead['fbc'] ?? '') !== '' || (string) ($lead['fbp'] ?? '') !== '' || (string) ($lead['fbclid'] ?? '') !== ''),
        'has_email_hash' => ((string) ($lead['email_hash'] ?? '') !== ''),
        'waarde_excl_btw' => $lead['waarde_excl_btw'] ?? null,
        'google_status' => (string) ($lead['google_status'] ?? ''),
        'meta_status' => (string) ($lead['meta_status'] ?? ''),
        'upload_attempts' => (int) ($lead['upload_attempts'] ?? 0),
        'klant_bron' => $lead['klant_bron'] ?? null,
    ];
}
