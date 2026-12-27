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
const SCHILDERS_META_EVENT_MAX_AGE_SECONDS = 7 * 86400;
const SCHILDERS_REVOKE_TOKEN_MAX = 64;
/** Eerste maand Profielbeheer excl. btw (maandelijks opzegbaar), conservatieve conversiewaarde. */
const SCHILDERS_PROFIELBEHEER_MONTHLY_EXCL_BTW = 79.0;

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
            'external' => false,
            'developer_token' => '',
            'oauth_client_id' => '',
            'oauth_client_secret' => '',
            'oauth_refresh_token' => '',
            'login_customer_id' => '',
            'api_version' => 'v26',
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
 * json_decode maakt van numerieke sleutels ints — behoud als string lead-id.
 */
function schilders_leads_key_to_id(mixed $id): string
{
    if (is_int($id)) {
        $id = (string) $id;
    }
    if (!is_string($id)) {
        return '';
    }

    return schilders_sanitize_lead_id($id);
}

/**
 * Parse ruwe JSON. null = leeg/ontbrekend; false = corrupt; array = ok.
 *
 * @return array{leads: array<string, array<string, mixed>>}|false|null
 */
function schilders_leads_parse_raw(?string $raw)
{
    if ($raw === null || trim($raw) === '') {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['leads']) || !is_array($decoded['leads'])) {
        return false;
    }

    $leads = [];
    foreach ($decoded['leads'] as $id => $row) {
        $leadId = schilders_leads_key_to_id($id);
        if ($leadId === '' || !is_array($row)) {
            continue;
        }
        if (!isset($row['lead_id']) || schilders_sanitize_lead_id((string) $row['lead_id']) === '') {
            $row['lead_id'] = $leadId;
        }
        $leads[$leadId] = $row;
    }

    return ['leads' => $leads];
}

/**
 * Encode store zodat lead-ids (ook alleen cijfers) objectkeys blijven.
 *
 * @param array{leads: array<string, array<string, mixed>>} $store
 */
function schilders_leads_encode_store(array $store): string|false
{
    $leadsObj = new stdClass();
    foreach ($store['leads'] as $id => $row) {
        $leadId = schilders_leads_key_to_id($id);
        if ($leadId === '' || !is_array($row)) {
            continue;
        }
        $leadsObj->{$leadId} = $row;
    }
    $json = json_encode(
        ['leads' => $leadsObj],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );

    return is_string($json) ? $json . "\n" : false;
}

/**
 * @return array{ok:bool, corrupt:bool, missing:bool, store: array{leads: array<string, array<string, mixed>>}}
 */
function schilders_leads_read_detailed(array $config): array
{
    $path = schilders_leads_path($config);
    if (!is_readable($path)) {
        return ['ok' => true, 'corrupt' => false, 'missing' => true, 'store' => schilders_leads_empty_store()];
    }

    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        return ['ok' => false, 'corrupt' => true, 'missing' => false, 'store' => schilders_leads_empty_store()];
    }

    try {
        if (!flock($fh, LOCK_SH)) {
            return ['ok' => false, 'corrupt' => true, 'missing' => false, 'store' => schilders_leads_empty_store()];
        }
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }

    $parsed = schilders_leads_parse_raw(is_string($raw) ? $raw : null);
    if ($parsed === null) {
        return ['ok' => true, 'corrupt' => false, 'missing' => false, 'store' => schilders_leads_empty_store()];
    }
    if ($parsed === false) {
        return ['ok' => false, 'corrupt' => true, 'missing' => false, 'store' => schilders_leads_empty_store()];
    }

    return ['ok' => true, 'corrupt' => false, 'missing' => false, 'store' => $parsed];
}

/**
 * @return array{leads: array<string, array<string, mixed>>}
 */
function schilders_leads_read(array $config): array
{
    return schilders_leads_read_detailed($config)['store'];
}

/**
 * @param array{leads: array<string, array<string, mixed>>} $store
 */
function schilders_leads_write(array $config, array $store): bool
{
    if (!schilders_leads_ensure_dir($config)) {
        return false;
    }

    $path = schilders_leads_path($config);
    $json = schilders_leads_encode_store($store);
    if ($json === false) {
        return false;
    }

    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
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
        if (fwrite($fh, $json) === false) {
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
 * Update onder exclusive lock. Bij corrupt bestaand bestand: niets schrijven.
 *
 * @param callable(array{leads: array<string, array<string, mixed>>}): array{leads: array<string, array<string, mixed>>} $mutator
 */
function schilders_leads_mutate(array $config, callable $mutator): bool
{
    if (!schilders_leads_ensure_dir($config)) {
        return false;
    }

    $path = schilders_leads_path($config);
    $exists = is_file($path);
    $fh = @fopen($path, $exists ? 'c+b' : 'w+b');
    if ($fh === false) {
        return false;
    }

    try {
        if (!flock($fh, LOCK_EX)) {
            return false;
        }

        rewind($fh);
        $raw = stream_get_contents($fh);
        $parsed = schilders_leads_parse_raw(is_string($raw) ? $raw : null);
        if ($parsed === false) {
            // Corrupt: bestaande inhoud behouden, niet overschrijven.
            flock($fh, LOCK_UN);

            return false;
        }
        $store = $parsed ?? schilders_leads_empty_store();

        $next = $mutator($store);
        if (!is_array($next) || !isset($next['leads']) || !is_array($next['leads'])) {
            flock($fh, LOCK_UN);

            return false;
        }

        $json = schilders_leads_encode_store($next);
        if ($json === false) {
            flock($fh, LOCK_UN);

            return false;
        }

        ftruncate($fh, 0);
        rewind($fh);
        if (fwrite($fh, $json) === false) {
            flock($fh, LOCK_UN);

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

function schilders_sanitize_revoke_token(string $value): string
{
    $value = strtolower(trim($value));
    if ($value === '' || !preg_match('/^[a-z0-9]{16,' . SCHILDERS_REVOKE_TOKEN_MAX . '}$/', $value)) {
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

    return in_array($value, ['granted', 'denied', 'unknown', 'revoked'], true) ? $value : 'unknown';
}

function schilders_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

/**
 * Nederlandse telefoon naar E.164 (+31…), anders lege string.
 * Geen URLs of tekst met letters (bijv. Google-profiel).
 */
function schilders_normalize_phone(string $phone): string
{
    $phone = trim($phone);
    if ($phone === '') {
        return '';
    }
    if (preg_match('#https?://|www\.|\.(com|nl|be|org|net)\b|/maps/|/business/|g\.page/#i', $phone) === 1) {
        return '';
    }
    // Letters → geen telefoon (profielnaam/URL-fragment), behalve optionele extensie-notatie.
    if (preg_match('/[A-Za-z]/', $phone) === 1) {
        return '';
    }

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

/**
 * Telefoon uit optioneel veld; negeer profiel-URL's.
 */
function schilders_phone_from_optional_fields(string $phone, string $profielOfTelefoon = ''): string
{
    $fromPhone = schilders_normalize_phone($phone);
    if ($fromPhone !== '') {
        return $fromPhone;
    }

    return schilders_normalize_phone($profielOfTelefoon);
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

function schilders_lead_has_platform_upload(array $lead): bool
{
    return ($lead['google_status'] ?? '') === 'uploaded'
        || ($lead['meta_status'] ?? '') === 'uploaded';
}

/**
 * Wis advertentie- en persoonsvelden; upload niet meer mogelijk.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function schilders_lead_strip_ads_pii(array $row): array
{
    $row['ads_consent'] = 'revoked';
    $row['ads_consent_ts'] = schilders_amsterdam_now();
    $row['gclid'] = '';
    $row['gbraid'] = '';
    $row['wbraid'] = '';
    $row['fbclid'] = '';
    $row['fbc'] = '';
    $row['fbp'] = '';
    $row['click_ts'] = '';
    $row['email'] = '';
    $row['phone'] = '';
    $row['email_hash'] = '';
    $row['phone_hash'] = '';
    $row['revoke_token_hash'] = '';
    if (($row['google_status'] ?? '') !== 'uploaded') {
        $row['google_status'] = 'skipped_revoked';
    }
    if (($row['meta_status'] ?? '') !== 'uploaded') {
        $row['meta_status'] = 'skipped_revoked';
    }

    return $row;
}

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|null
 */
function schilders_lead_from_submission(array $input): ?array
{
    $leadId = schilders_sanitize_lead_id((string) ($input['lead_id'] ?? $input['lead_ref'] ?? ''));
    if ($leadId === '') {
        // Altijd minstens één letter zodat JSON-keys object blijven.
        $leadId = 'l' . bin2hex(random_bytes(8));
    }

    $funnel = (string) ($input['funnel'] ?? $input['pijnpunt'] ?? '');
    if (!in_array($funnel, ['eigen-aanvragen', 'voor-niets-rijden'], true)) {
        return null;
    }

    $consent = schilders_sanitize_ads_consent((string) ($input['ads_consent'] ?? 'unknown'));
    $granted = $consent === 'granted';
    $revokeToken = schilders_sanitize_revoke_token((string) ($input['revoke_token'] ?? ''));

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
        'revoke_token_hash' => $revokeToken !== '' ? hash('sha256', $revokeToken) : '',
        'status' => 'nieuw',
        'rompslomp_contact_id' => null,
        'rompslomp_quotation_id' => null,
        'waarde_excl_btw' => null,
        'klant_op' => null,
        'klant_bron' => null,
        'google_status' => 'pending',
        'google_op' => null,
        'google_error' => null,
        'meta_status' => 'pending',
        'meta_op' => null,
        'meta_error' => null,
        'google_attempts' => 0,
        'meta_attempts' => 0,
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
        $phone = schilders_phone_from_optional_fields(
            (string) ($input['phone'] ?? ''),
            (string) ($input['profiel_of_telefoon'] ?? '')
        );
        if ($phone !== '') {
            $record['phone'] = $phone;
            $record['phone_hash'] = schilders_hash_phone($phone);
        }
    }

    return $record;
}

/**
 * Voeg lead toe, of werk toestemming/ads bij bij dezelfde lead_ref (mits niet geüpload).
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
            if (!isset($store['leads'][$leadId])) {
                $store['leads'][$leadId] = $record;

                return $store;
            }

            $existing = $store['leads'][$leadId];
            if (!is_array($existing)) {
                $store['leads'][$leadId] = $record;

                return $store;
            }
            if (schilders_lead_has_platform_upload($existing)) {
                return $store;
            }

            // Latere toestemming / ontbrekende ads-gegevens bijwerken (mits nog niet geüpload).
            if (($record['ads_consent'] ?? '') === 'granted') {
                $wasGranted = ($existing['ads_consent'] ?? '') === 'granted';
                $existing['ads_consent'] = 'granted';
                if (($record['ads_consent_ts'] ?? '') !== '') {
                    $existing['ads_consent_ts'] = $record['ads_consent_ts'];
                }
                foreach (['gclid', 'gbraid', 'wbraid', 'fbclid', 'fbc', 'fbp', 'click_ts', 'email', 'phone', 'email_hash', 'phone_hash'] as $key) {
                    $newVal = (string) ($record[$key] ?? '');
                    $oldVal = (string) ($existing[$key] ?? '');
                    if ($newVal === '') {
                        continue;
                    }
                    // denied/unknown → granted: vul in; al granted: alleen lege velden.
                    if ($oldVal === '' || !$wasGranted) {
                        $existing[$key] = $record[$key];
                    }
                }
                if (($record['revoke_token_hash'] ?? '') !== '' && ($existing['revoke_token_hash'] ?? '') === '') {
                    $existing['revoke_token_hash'] = $record['revoke_token_hash'];
                }
                foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $key) {
                    if (($existing[$key] ?? '') === '' && ($record[$key] ?? '') !== '') {
                        $existing[$key] = $record[$key];
                    }
                }
            }

            $store['leads'][$leadId] = $existing;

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
        if (schilders_lead_has_platform_upload($row)) {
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
 * Intrekken op lead-id of e-mail: advertentie- en persoonsgegevens wissen.
 *
 * @return array{ok:bool, error?:string, revoked:int}
 */
function schilders_leads_revoke(array $config, string $leadId = '', string $email = ''): array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    $email = schilders_normalize_email($email);
    if ($leadId === '' && ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        return ['ok' => false, 'error' => 'missing_target', 'revoked' => 0];
    }

    $revoked = 0;
    $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $email, &$revoked): array {
        foreach ($store['leads'] as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $match = false;
            if ($leadId !== '' && $id === $leadId) {
                $match = true;
            }
            if ($email !== '' && schilders_normalize_email((string) ($row['email'] ?? '')) === $email) {
                $match = true;
            }
            if (!$match) {
                continue;
            }
            $store['leads'][$id] = schilders_lead_strip_ads_pii($row);
            $revoked++;
        }

        return $store;
    });

    if (!$ok) {
        return ['ok' => false, 'error' => 'write_failed', 'revoked' => 0];
    }

    return ['ok' => true, 'revoked' => $revoked];
}

/**
 * Browser-revoke met lead_ref + revoke_token (geen sync_token).
 *
 * @return array{ok:bool, error?:string}
 */
function schilders_leads_revoke_with_token(array $config, string $leadId, string $revokeToken): array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    $revokeToken = schilders_sanitize_revoke_token($revokeToken);
    if ($leadId === '' || $revokeToken === '') {
        return ['ok' => false, 'error' => 'invalid_request'];
    }
    $hash = hash('sha256', $revokeToken);

    $found = false;
    $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $hash, &$found): array {
        if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
            return $store;
        }
        $row = $store['leads'][$leadId];
        $stored = (string) ($row['revoke_token_hash'] ?? '');
        if ($stored === '' || !hash_equals($stored, $hash)) {
            return $store;
        }
        $found = true;
        $store['leads'][$leadId] = schilders_lead_strip_ads_pii($row);

        return $store;
    });

    if (!$ok) {
        return ['ok' => false, 'error' => 'write_failed'];
    }
    if (!$found) {
        return ['ok' => false, 'error' => 'not_found'];
    }

    return ['ok' => true];
}

/**
 * @return array{ok:bool, error?:string, deleted:int}
 */
function schilders_leads_delete(array $config, string $leadId): array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '') {
        return ['ok' => false, 'error' => 'invalid_lead', 'deleted' => 0];
    }

    $deleted = 0;
    $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, &$deleted): array {
        if (isset($store['leads'][$leadId])) {
            unset($store['leads'][$leadId]);
            $deleted = 1;
        }

        return $store;
    });

    if (!$ok) {
        return ['ok' => false, 'error' => 'write_failed', 'deleted' => 0];
    }

    return ['ok' => true, 'deleted' => $deleted];
}

/**
 * @return array{removed:int, corrupt?:bool}
 */
function schilders_leads_purge_expired(array $config): array
{
    $detailed = schilders_leads_read_detailed($config);
    if (!empty($detailed['corrupt'])) {
        return ['removed' => 0, 'corrupt' => true];
    }

    $days = (int) ($config['retention_days'] ?? 180);
    if ($days < 1) {
        $days = 180;
    }
    $cutoff = time() - ($days * 86400);
    $removed = 0;

    $ok = schilders_leads_mutate($config, static function (array $store) use ($cutoff, &$removed): array {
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

    if (!$ok) {
        return ['removed' => 0, 'corrupt' => true];
    }

    return ['removed' => $removed];
}

/**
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
        'has_phone_hash' => ((string) ($lead['phone_hash'] ?? '') !== ''),
        'waarde_excl_btw' => $lead['waarde_excl_btw'] ?? null,
        'google_status' => (string) ($lead['google_status'] ?? ''),
        'meta_status' => (string) ($lead['meta_status'] ?? ''),
        'google_error' => $lead['google_error'] ?? null,
        'meta_error' => $lead['meta_error'] ?? null,
        'google_attempts' => (int) ($lead['google_attempts'] ?? $lead['upload_attempts'] ?? 0),
        'meta_attempts' => (int) ($lead['meta_attempts'] ?? $lead['upload_attempts'] ?? 0),
        'last_error' => $lead['last_error'] ?? null,
        'klant_bron' => $lead['klant_bron'] ?? null,
        'rompslomp_quotation_id' => $lead['rompslomp_quotation_id'] ?? null,
    ];
}
