<?php

declare(strict_types=1);

require_once __DIR__ . '/schilders_leads.php';

/**
 * Offline sync: Rompslomp → klantstatus, daarna eenmalig Google Ads + Meta CAPI.
 * Standaard disabled/dry-run. Geen persoonsgegevens in logs of rapport.
 */

/**
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string}|null $http
 * @return array<string, mixed>
 */
function schilders_offline_sync(array $config, ?callable $http = null): array
{
    $http ??= 'schilders_offline_http';
    $report = [
        'ok' => true,
        'enabled' => !empty($config['enabled']),
        'dry_run' => !empty($config['dry_run']) || empty($config['enabled']),
        'leads_total' => 0,
        'rompslomp_matched' => 0,
        'rompslomp_manual' => 0,
        'marked_klant' => 0,
        'google_uploaded' => 0,
        'meta_uploaded' => 0,
        'google_skipped' => 0,
        'meta_skipped' => 0,
        'errors' => [],
        'purged' => 0,
    ];

    $purge = schilders_leads_purge_expired($config);
    $report['purged'] = (int) ($purge['removed'] ?? 0);

    if (empty($config['enabled'])) {
        $store = schilders_leads_read($config);
        $report['leads_total'] = count($store['leads']);

        return $report;
    }

    try {
        $match = schilders_offline_match_rompslomp($config, $http);
        $report['rompslomp_matched'] = (int) ($match['matched'] ?? 0);
        $report['rompslomp_manual'] = (int) ($match['manual'] ?? 0);
        $report['marked_klant'] = (int) ($match['marked'] ?? 0);
        foreach (($match['errors'] ?? []) as $err) {
            $report['errors'][] = $err;
        }
    } catch (Throwable $e) {
        $report['errors'][] = 'rompslomp:' . schilders_offline_safe_error($e->getMessage());
    }

    $store = schilders_leads_read($config);
    $report['leads_total'] = count($store['leads']);

    foreach ($store['leads'] as $leadId => $lead) {
        if (!is_array($lead)) {
            continue;
        }
        if ((string) ($lead['status'] ?? '') !== 'klant') {
            continue;
        }
        if ((string) ($lead['ads_consent'] ?? '') !== 'granted') {
            $report['google_skipped']++;
            $report['meta_skipped']++;
            continue;
        }

        $waarde = $lead['waarde_excl_btw'] ?? null;
        if (!is_numeric($waarde)) {
            $report['errors'][] = 'lead:' . $leadId . ':missing_value';
            continue;
        }

        if (!schilders_offline_platform_done($lead, 'google', !empty($config['dry_run']))) {
            try {
                $g = schilders_offline_upload_google($config, $lead, $http);
                if (!empty($g['uploaded'])) {
                    $report['google_uploaded']++;
                } elseif (!empty($g['skipped'])) {
                    $report['google_skipped']++;
                }
                if (!empty($g['error'])) {
                    $report['errors'][] = 'google:' . $leadId . ':' . $g['error'];
                }
            } catch (Throwable $e) {
                $report['errors'][] = 'google:' . $leadId . ':' . schilders_offline_safe_error($e->getMessage());
                schilders_offline_record_attempt($config, $leadId, 'google', false, schilders_offline_safe_error($e->getMessage()));
            }
        }

        if (!schilders_offline_platform_done($lead, 'meta', !empty($config['dry_run']))) {
            // Herlees lead (status kan zojuist zijn bijgewerkt).
            $fresh = schilders_leads_get($config, (string) $leadId) ?? $lead;
            try {
                $m = schilders_offline_upload_meta($config, $fresh, $http);
                if (!empty($m['uploaded'])) {
                    $report['meta_uploaded']++;
                } elseif (!empty($m['skipped'])) {
                    $report['meta_skipped']++;
                }
                if (!empty($m['error'])) {
                    $report['errors'][] = 'meta:' . $leadId . ':' . $m['error'];
                }
            } catch (Throwable $e) {
                $report['errors'][] = 'meta:' . $leadId . ':' . schilders_offline_safe_error($e->getMessage());
                schilders_offline_record_attempt($config, (string) $leadId, 'meta', false, schilders_offline_safe_error($e->getMessage()));
            }
        }
    }

    return $report;
}

/**
 * @param array<string, mixed> $lead
 */
function schilders_offline_platform_done(array $lead, string $platform, bool $dryRun): bool
{
    $status = (string) ($lead[$platform . '_status'] ?? '');
    if ($status === 'uploaded') {
        return true;
    }
    // Eerdere dry-run telt als klaar zolang dry_run aan staat; bij live-modus opnieuw uploaden.
    if ($status === 'dry_run' && $dryRun) {
        return true;
    }

    return false;
}

function schilders_offline_safe_error(string $message): string
{
    $message = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[redacted]', $message) ?? $message;
    $message = preg_replace('/\+?\d[\d\s()-]{6,}\d/', '[redacted]', $message) ?? $message;
    $message = preg_replace('/\b(gclid|gbraid|wbraid|fbclid|fbc|fbp)=[A-Za-z0-9._-]+/i', '$1=[redacted]', $message) ?? $message;

    return substr($message, 0, 180);
}

/**
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 * @return array{matched:int, manual:int, marked:int, errors:list<string>}
 */
function schilders_offline_match_rompslomp(array $config, callable $http): array
{
    $out = ['matched' => 0, 'manual' => 0, 'marked' => 0, 'errors' => []];
    $rs = $config['rompslomp'] ?? [];
    if (!is_array($rs)) {
        return $out;
    }
    $token = (string) ($rs['api_token'] ?? '');
    $companyId = (string) ($rs['company_id'] ?? '');
    $base = rtrim((string) ($rs['base_url'] ?? 'https://api.rompslomp.nl'), '/');
    if ($token === '' || $companyId === '') {
        return $out;
    }

    $keywords = [];
    foreach ((array) ($rs['product_keywords'] ?? []) as $kw) {
        $kw = strtolower(trim((string) $kw));
        if ($kw !== '') {
            $keywords[] = $kw;
        }
    }

    $store = schilders_leads_read($config);
    foreach ($store['leads'] as $leadId => $lead) {
        if (!is_array($lead)) {
            continue;
        }
        if ((string) ($lead['status'] ?? '') === 'klant') {
            continue;
        }
        if ((string) ($lead['ads_consent'] ?? '') !== 'granted') {
            continue;
        }
        $email = (string) ($lead['email'] ?? '');
        $phone = (string) ($lead['phone'] ?? '');
        if ($email === '' && $phone === '') {
            continue;
        }

        try {
            $contacts = schilders_rompslomp_find_contacts($base, $companyId, $token, $email, $phone, $http);
        } catch (Throwable $e) {
            $out['errors'][] = 'rompslomp_contacts:' . schilders_offline_safe_error($e->getMessage());
            continue;
        }

        if (count($contacts) === 0) {
            continue;
        }
        if (count($contacts) > 1) {
            $out['manual']++;
            continue;
        }

        $contact = $contacts[0];
        $contactId = (int) ($contact['id'] ?? 0);
        if ($contactId < 1) {
            continue;
        }
        $out['matched']++;

        try {
            $quotations = schilders_rompslomp_list_quotations($base, $companyId, $token, $contactId, $http);
        } catch (Throwable $e) {
            $out['errors'][] = 'rompslomp_quotations:' . schilders_offline_safe_error($e->getMessage());
            continue;
        }

        $receivedTs = strtotime((string) ($lead['ontvangen_op'] ?? '')) ?: 0;
        $chosen = null;
        foreach ($quotations as $quotation) {
            if (!is_array($quotation)) {
                continue;
            }
            $status = (string) ($quotation['status'] ?? '');
            if ($status === 'denied') {
                schilders_leads_mutate($config, static function (array $store) use ($leadId): array {
                    if (isset($store['leads'][$leadId]) && is_array($store['leads'][$leadId])) {
                        $store['leads'][$leadId]['status'] = 'afgewezen';
                        $store['leads'][$leadId]['rompslomp_contact_id'] = $store['leads'][$leadId]['rompslomp_contact_id']
                            ?? null;
                    }

                    return $store;
                });
                continue;
            }
            if (!in_array($status, ['approved', 'invoiced'], true)) {
                continue;
            }
            $qDate = (string) ($quotation['date'] ?? '');
            $qTs = $qDate !== '' ? strtotime($qDate . ' 12:00:00') : false;
            if ($qTs !== false && $receivedTs > 0 && $qTs + 86400 < $receivedTs) {
                continue;
            }
            if ($keywords !== [] && !schilders_rompslomp_quotation_matches_keywords($quotation, $keywords)) {
                continue;
            }
            $chosen = $quotation;
            break;
        }

        if ($chosen === null) {
            schilders_leads_mutate($config, static function (array $store) use ($leadId, $contactId): array {
                if (isset($store['leads'][$leadId]) && is_array($store['leads'][$leadId])) {
                    $store['leads'][$leadId]['rompslomp_contact_id'] = $contactId;
                    if (($store['leads'][$leadId]['status'] ?? '') === 'nieuw') {
                        $store['leads'][$leadId]['status'] = 'offerte';
                    }
                }

                return $store;
            });
            continue;
        }

        $waarde = schilders_rompslomp_quotation_value($chosen);
        $klantOp = schilders_rompslomp_quotation_datetime($chosen);
        $qId = (int) ($chosen['id'] ?? 0);

        $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $contactId, $qId, $waarde, $klantOp): array {
            if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
                return $store;
            }
            $row = $store['leads'][$leadId];
            if (($row['google_status'] ?? '') === 'uploaded' || ($row['meta_status'] ?? '') === 'uploaded') {
                return $store;
            }
            $row['status'] = 'klant';
            $row['rompslomp_contact_id'] = $contactId;
            $row['rompslomp_quotation_id'] = $qId > 0 ? $qId : null;
            $row['waarde_excl_btw'] = $waarde;
            $row['klant_op'] = $klantOp;
            $row['klant_bron'] = 'rompslomp';
            $store['leads'][$leadId] = $row;

            return $store;
        });
        if ($ok) {
            $out['marked']++;
        }
    }

    return $out;
}

/**
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 * @return list<array<string, mixed>>
 */
function schilders_rompslomp_find_contacts(
    string $base,
    string $companyId,
    string $token,
    string $email,
    string $phone,
    callable $http
): array {
    $headers = [
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/json',
    ];
    $found = [];

    if ($email !== '') {
        $url = $base . '/api/v1/companies/' . rawurlencode($companyId)
            . '/contacts?per_page=20&search[contact_person_email_address]=' . rawurlencode($email);
        $resp = $http('GET', $url, $headers, null);
        if ($resp['status'] >= 200 && $resp['status'] < 300) {
            $data = json_decode($resp['body'], true);
            foreach ((array) ($data['contacts'] ?? []) as $contact) {
                if (is_array($contact) && isset($contact['id'])) {
                    $found[(int) $contact['id']] = $contact;
                }
            }
        } elseif ($resp['status'] >= 400) {
            throw new RuntimeException('contacts_http_' . $resp['status']);
        }
    }

    if ($found === [] && $phone !== '') {
        $url = $base . '/api/v1/companies/' . rawurlencode($companyId)
            . '/contacts?per_page=20&search[q]=' . rawurlencode($phone);
        $resp = $http('GET', $url, $headers, null);
        if ($resp['status'] >= 200 && $resp['status'] < 300) {
            $data = json_decode($resp['body'], true);
            foreach ((array) ($data['contacts'] ?? []) as $contact) {
                if (!is_array($contact) || !isset($contact['id'])) {
                    continue;
                }
                $contactPhone = schilders_normalize_phone((string) ($contact['phone'] ?? ''));
                if ($contactPhone !== '' && $contactPhone === $phone) {
                    $found[(int) $contact['id']] = $contact;
                }
            }
        } elseif ($resp['status'] >= 400) {
            throw new RuntimeException('contacts_phone_http_' . $resp['status']);
        }
    }

    return array_values($found);
}

/**
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 * @return list<array<string, mixed>>
 */
function schilders_rompslomp_list_quotations(
    string $base,
    string $companyId,
    string $token,
    int $contactId,
    callable $http
): array {
    $headers = [
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/json',
    ];
    $url = $base . '/api/v1/companies/' . rawurlencode($companyId)
        . '/quotations?selection=all&per_page=50&search[contact_id]=' . $contactId;
    $resp = $http('GET', $url, $headers, null);
    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        throw new RuntimeException('quotations_http_' . $resp['status']);
    }
    $data = json_decode($resp['body'], true);
    $list = [];
    foreach ((array) ($data['quotations'] ?? []) as $row) {
        if (is_array($row)) {
            $list[] = $row;
        }
    }

    return $list;
}

/**
 * @param array<string, mixed> $quotation
 * @param list<string> $keywords
 */
function schilders_rompslomp_quotation_matches_keywords(array $quotation, array $keywords): bool
{
    $hay = '';
    foreach ((array) ($quotation['invoice_lines'] ?? []) as $line) {
        if (!is_array($line)) {
            continue;
        }
        $hay .= ' ' . strtolower((string) ($line['description'] ?? ''));
        $hay .= ' ' . strtolower((string) ($line['extended_description'] ?? ''));
    }
    foreach ($keywords as $kw) {
        if ($kw !== '' && str_contains($hay, $kw)) {
            return true;
        }
    }

    return false;
}

/**
 * Som van price_without_vat op de offerteregels (werkelijke waarde excl. btw).
 *
 * @param array<string, mixed> $quotation
 */
function schilders_rompslomp_quotation_value(array $quotation): float
{
    $sum = 0.0;
    foreach ((array) ($quotation['invoice_lines'] ?? []) as $line) {
        if (!is_array($line)) {
            continue;
        }
        $raw = $line['price_without_vat'] ?? $line['price_per_unit'] ?? null;
        if (is_numeric($raw)) {
            $sum += (float) $raw;
        } elseif (is_string($raw) && is_numeric(str_replace(',', '.', $raw))) {
            $sum += (float) str_replace(',', '.', $raw);
        }
    }

    return round($sum, 2);
}

/**
 * @param array<string, mixed> $quotation
 */
function schilders_rompslomp_quotation_datetime(array $quotation): string
{
    $date = (string) ($quotation['date'] ?? '');
    if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
        try {
            $dt = new DateTimeImmutable(substr($date, 0, 10) . ' 12:00:00', new DateTimeZone('Europe/Amsterdam'));

            return $dt->format('Y-m-d\TH:i:sP');
        } catch (Throwable $e) {
            // fall through
        }
    }

    return schilders_amsterdam_now();
}

/**
 * @param array<string, mixed> $lead
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 * @return array{uploaded?:bool, skipped?:bool, error?:string, dry_run?:bool}
 */
function schilders_offline_upload_google(array $config, array $lead, callable $http): array
{
    $leadId = (string) ($lead['lead_id'] ?? '');
    if (schilders_offline_platform_done($lead, 'google', !empty($config['dry_run']))) {
        return ['skipped' => true];
    }
    if ((int) ($lead['upload_attempts'] ?? 0) >= 5 && (string) ($lead['google_status'] ?? '') === 'failed') {
        return ['skipped' => true, 'error' => 'max_attempts'];
    }

    $gclid = (string) ($lead['gclid'] ?? '');
    $gbraid = (string) ($lead['gbraid'] ?? '');
    $wbraid = (string) ($lead['wbraid'] ?? '');
    $clickCount = ($gclid !== '' ? 1 : 0) + ($gbraid !== '' ? 1 : 0) + ($wbraid !== '' ? 1 : 0);
    if ($clickCount === 0) {
        return ['skipped' => true];
    }
    // Precies één click-ID: gclid heeft voorrang.
    if ($gclid !== '') {
        $gbraid = '';
        $wbraid = '';
    } elseif ($gbraid !== '') {
        $wbraid = '';
    }

    $clickTs = (string) ($lead['click_ts'] ?? $lead['ontvangen_op'] ?? '');
    $klantOp = (string) ($lead['klant_op'] ?? '');
    if ($klantOp === '') {
        return ['skipped' => true, 'error' => 'missing_klant_op'];
    }
    if ($clickTs !== '' && !schilders_offline_within_click_window($clickTs, $klantOp, SCHILDERS_CLICK_RETENTION_DAYS)) {
        return ['skipped' => true, 'error' => 'outside_window'];
    }

    $g = $config['google'] ?? [];
    if (!is_array($g)) {
        return ['skipped' => true, 'error' => 'google_config'];
    }
    $customerId = preg_replace('/\D+/', '', (string) ($g['customer_id'] ?? '')) ?? '';
    $actionId = preg_replace('/\D+/', '', (string) ($g['conversion_action_id'] ?? '')) ?? '';
    if ($customerId === '' || $actionId === '') {
        return ['skipped' => true, 'error' => 'google_ids'];
    }

    $conversion = [
        'conversionAction' => 'customers/' . $customerId . '/conversionActions/' . $actionId,
        'conversionDateTime' => schilders_offline_google_datetime($klantOp),
        'conversionValue' => (float) $lead['waarde_excl_btw'],
        'currencyCode' => 'EUR',
        'orderId' => $leadId,
    ];
    if ($gclid !== '') {
        $conversion['gclid'] = $gclid;
    } elseif ($gbraid !== '') {
        $conversion['gbraid'] = $gbraid;
    } else {
        $conversion['wbraid'] = $wbraid;
    }

    if (!empty($config['dry_run'])) {
        schilders_offline_record_attempt($config, $leadId, 'google', true, null, true);

        return ['uploaded' => true, 'dry_run' => true];
    }

    $developerToken = (string) ($g['developer_token'] ?? '');
    $clientId = (string) ($g['oauth_client_id'] ?? '');
    $clientSecret = (string) ($g['oauth_client_secret'] ?? '');
    $refresh = (string) ($g['oauth_refresh_token'] ?? '');
    if ($developerToken === '' || $clientId === '' || $clientSecret === '' || $refresh === '') {
        return ['skipped' => true, 'error' => 'google_secrets_missing'];
    }

    $access = schilders_offline_google_access_token($clientId, $clientSecret, $refresh, $http);
    if ($access === '') {
        schilders_offline_record_attempt($config, $leadId, 'google', false, 'oauth_failed');

        return ['error' => 'oauth_failed'];
    }

    $version = (string) ($g['api_version'] ?? 'v18');
    $url = 'https://googleads.googleapis.com/' . $version . '/customers/' . $customerId . ':uploadClickConversions';
    $headers = [
        'Authorization' => 'Bearer ' . $access,
        'developer-token' => $developerToken,
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ];
    $loginCustomer = preg_replace('/\D+/', '', (string) ($g['login_customer_id'] ?? '')) ?? '';
    if ($loginCustomer !== '') {
        $headers['login-customer-id'] = $loginCustomer;
    }

    $body = json_encode([
        'conversions' => [$conversion],
        'partialFailure' => true,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resp = $http('POST', $url, $headers, is_string($body) ? $body : null);
    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        $err = 'http_' . $resp['status'];
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }

    $decoded = json_decode($resp['body'], true);
    if (is_array($decoded) && !empty($decoded['partialFailureError'])) {
        $err = 'partial_failure';
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }

    schilders_offline_record_attempt($config, $leadId, 'google', true, null, false);

    return ['uploaded' => true];
}

/**
 * @param array<string, mixed> $lead
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 * @return array{uploaded?:bool, skipped?:bool, error?:string, dry_run?:bool}
 */
function schilders_offline_upload_meta(array $config, array $lead, callable $http): array
{
    $leadId = (string) ($lead['lead_id'] ?? '');
    if (schilders_offline_platform_done($lead, 'meta', !empty($config['dry_run']))) {
        return ['skipped' => true];
    }
    if ((int) ($lead['upload_attempts'] ?? 0) >= 5 && (string) ($lead['meta_status'] ?? '') === 'failed') {
        return ['skipped' => true, 'error' => 'max_attempts'];
    }

    $fbc = (string) ($lead['fbc'] ?? '');
    $fbp = (string) ($lead['fbp'] ?? '');
    $emailHash = (string) ($lead['email_hash'] ?? '');
    $phoneHash = (string) ($lead['phone_hash'] ?? '');
    if ($fbc === '' && $fbp === '' && $emailHash === '') {
        return ['skipped' => true];
    }

    $klantOp = (string) ($lead['klant_op'] ?? '');
    if ($klantOp === '') {
        return ['skipped' => true, 'error' => 'missing_klant_op'];
    }
    $eventTime = strtotime($klantOp);
    if ($eventTime === false) {
        $eventTime = time();
    }

    $m = $config['meta'] ?? [];
    if (!is_array($m)) {
        return ['skipped' => true, 'error' => 'meta_config'];
    }
    $pixelId = (string) ($m['pixel_id'] ?? '');
    $accessToken = (string) ($m['access_token'] ?? '');
    $eventName = (string) ($m['event_name'] ?? 'Purchase');
    if ($eventName === '') {
        $eventName = 'Purchase';
    }

    $userData = [];
    if ($fbc !== '') {
        $userData['fbc'] = $fbc;
    }
    if ($fbp !== '') {
        $userData['fbp'] = $fbp;
    }
    if ($emailHash !== '') {
        $userData['em'] = [$emailHash];
    }
    if ($phoneHash !== '') {
        $userData['ph'] = [$phoneHash];
    }

    $funnel = (string) ($lead['funnel'] ?? 'eigen-aanvragen');
    $eventSourceUrl = 'https://jpwebcreation.nl/schilders/' . $funnel . '/';

    $event = [
        'event_name' => $eventName,
        'event_time' => $eventTime,
        'event_id' => $leadId,
        'action_source' => 'system_generated',
        'user_data' => $userData,
        'custom_data' => [
            'currency' => 'EUR',
            'value' => (float) $lead['waarde_excl_btw'],
            'content_name' => 'schilders_' . $funnel,
        ],
        'event_source_url' => $eventSourceUrl,
    ];

    if (!empty($config['dry_run']) || $pixelId === '' || $accessToken === '') {
        if (!empty($config['dry_run'])) {
            schilders_offline_record_attempt($config, $leadId, 'meta', true, null, true);

            return ['uploaded' => true, 'dry_run' => true];
        }

        return ['skipped' => true, 'error' => 'meta_secrets_missing'];
    }

    $version = (string) ($m['api_version'] ?? 'v21.0');
    $url = 'https://graph.facebook.com/' . $version . '/' . rawurlencode($pixelId) . '/events';
    $payload = [
        'data' => [$event],
        'access_token' => $accessToken,
    ];
    $testCode = (string) ($m['test_event_code'] ?? '');
    if ($testCode !== '') {
        $payload['test_event_code'] = $testCode;
    }

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resp = $http('POST', $url, [
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ], is_string($body) ? $body : null);

    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        $err = 'http_' . $resp['status'];
        schilders_offline_record_attempt($config, $leadId, 'meta', false, $err);

        return ['error' => $err];
    }

    schilders_offline_record_attempt($config, $leadId, 'meta', true, null, false);

    return ['uploaded' => true];
}

function schilders_offline_within_click_window(string $clickTs, string $klantOp, int $days): bool
{
    $click = strtotime($clickTs);
    $klant = strtotime($klantOp);
    if ($click === false || $klant === false) {
        return true;
    }

    return $klant >= $click && ($klant - $click) <= ($days * 86400);
}

function schilders_offline_google_datetime(string $iso): string
{
    try {
        $dt = new DateTimeImmutable($iso);
        $dt = $dt->setTimezone(new DateTimeZone('Europe/Amsterdam'));

        return $dt->format('Y-m-d H:i:sP');
    } catch (Throwable $e) {
        return (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d H:i:sP');
    }
}

/**
 * @param callable(string,string,array<string,string>,?string): array{status:int, body:string} $http
 */
function schilders_offline_google_access_token(
    string $clientId,
    string $clientSecret,
    string $refreshToken,
    callable $http
): string {
    $body = http_build_query([
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'refresh_token' => $refreshToken,
        'grant_type' => 'refresh_token',
    ]);
    $resp = $http('POST', 'https://oauth2.googleapis.com/token', [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept' => 'application/json',
    ], $body);
    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        return '';
    }
    $data = json_decode($resp['body'], true);

    return is_array($data) ? (string) ($data['access_token'] ?? '') : '';
}

function schilders_offline_record_attempt(
    array $config,
    string $leadId,
    string $platform,
    bool $success,
    ?string $error,
    bool $dryRun = false
): void {
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '' || !in_array($platform, ['google', 'meta'], true)) {
        return;
    }

    schilders_leads_mutate($config, static function (array $store) use ($leadId, $platform, $success, $error, $dryRun): array {
        if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
            return $store;
        }
        $row = $store['leads'][$leadId];
        if (!$dryRun) {
            $row['upload_attempts'] = (int) ($row['upload_attempts'] ?? 0) + 1;
        }
        $statusKey = $platform . '_status';
        $opKey = $platform . '_op';
        if ($success) {
            $row[$statusKey] = $dryRun ? 'dry_run' : 'uploaded';
            $row[$opKey] = schilders_amsterdam_now();
            $row['last_error'] = null;
        } else {
            $row[$statusKey] = 'failed';
            $row['last_error'] = $error;
        }
        $store['leads'][$leadId] = $row;

        return $store;
    });
}

/**
 * Echte HTTP-client (curl). Voor tests injecteerbaar.
 *
 * @param array<string, string> $headers
 * @return array{status:int, body:string}
 */
function schilders_offline_http(string $method, string $url, array $headers, ?string $body): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => 'curl_missing'];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['status' => 0, 'body' => 'curl_init_failed'];
    }

    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => $headerLines,
        CURLOPT_POSTFIELDS => $body,
    ]);

    $responseBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => is_string($responseBody) ? $responseBody : '',
    ];
}
