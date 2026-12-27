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
        'corrupt' => false,
    ];

    $detailed = schilders_leads_read_detailed($config);
    if (!empty($detailed['corrupt'])) {
        $report['ok'] = false;
        $report['corrupt'] = true;
        $report['errors'][] = 'leads_store_corrupt';

        return $report;
    }

    $purge = schilders_leads_purge_expired($config);
    $report['purged'] = (int) ($purge['removed'] ?? 0);
    if (!empty($purge['corrupt'])) {
        $report['ok'] = false;
        $report['corrupt'] = true;
        $report['errors'][] = 'leads_store_corrupt';

        return $report;
    }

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

    // E10: testomgeving stuurt nooit echte conversies (dry_run afgedwongen in load_config).
    if (schilders_is_test_environment()) {
        $config['dry_run'] = true;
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

        $googleExternal = !empty($config['google']['external']);
        if ($googleExternal) {
            // Externe Google Ads-connector: PHP-sync uploadt niet naar Google; Meta blijft onafhankelijk.
            if (!schilders_offline_platform_done($lead, 'google', !empty($config['dry_run']))) {
                $report['google_skipped']++;
            }
        } elseif (!schilders_offline_platform_done($lead, 'google', !empty($config['dry_run']))) {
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
                schilders_offline_record_attempt($config, (string) $leadId, 'google', false, schilders_offline_safe_error($e->getMessage()));
            }
        }

        if (!schilders_offline_platform_done($lead, 'meta', !empty($config['dry_run']))) {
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

    if ($report['errors'] !== []) {
        $report['ok'] = false;
    }

    return $report;
}

/**
 * Kliktijd voor 90-dagenvenster: lege click_ts valt terug op ontvangen_op (E9).
 *
 * @param array<string, mixed> $lead
 */
function schilders_offline_effective_click_ts(array $lead): string
{
    $clickTs = trim((string) ($lead['click_ts'] ?? ''));
    if ($clickTs !== '') {
        return $clickTs;
    }

    return trim((string) ($lead['ontvangen_op'] ?? ''));
}

/**
 * @param array<string, mixed> $lead
 */
function schilders_offline_platform_done(array $lead, string $platform, bool $dryRun): bool
{
    $status = (string) ($lead[$platform . '_status'] ?? '');
    if ($status === 'uploaded' || str_starts_with($status, 'skipped_')) {
        return true;
    }
    if ($status === 'dry_run' && $dryRun) {
        return true;
    }

    return false;
}

function schilders_offline_platform_attempts(array $lead, string $platform): int
{
    $key = $platform . '_attempts';
    if (isset($lead[$key])) {
        return (int) $lead[$key];
    }

    return (int) ($lead['upload_attempts'] ?? 0);
}

function schilders_offline_safe_error(string $message): string
{
    $message = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[redacted]', $message) ?? $message;
    $message = preg_replace('/\+?\d[\d\s()-]{6,}\d/', '[redacted]', $message) ?? $message;
    $message = preg_replace('/\b(gclid|gbraid|wbraid|fbclid|fbc|fbp)=[A-Za-z0-9._-]+/i', '$1=[redacted]', $message) ?? $message;

    return substr($message, 0, 180);
}

/**
 * Contact-e-mail uit Rompslomp-record (verschillende velden mogelijk).
 *
 * @param array<string, mixed> $contact
 */
function schilders_rompslomp_contact_email(array $contact): string
{
    foreach (['contact_person_email_address', 'email', 'email_address'] as $key) {
        $value = schilders_normalize_email((string) ($contact[$key] ?? ''));
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return $value;
        }
    }

    return '';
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

    // Offertes die al aan een klant-lead hangen, niet hergebruiken.
    $usedQuotationIds = [];
    foreach ($store['leads'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $qId = (int) ($row['rompslomp_quotation_id'] ?? 0);
        if ($qId > 0 && (string) ($row['status'] ?? '') === 'klant') {
            $usedQuotationIds[$qId] = true;
        }
    }

    /** @var array<int, list<array{lead_id:string, contact_id:int, quotation:array<string, mixed>}>> $claims */
    $claims = [];

    foreach ($store['leads'] as $leadId => $lead) {
        if (!is_array($lead)) {
            continue;
        }
        $leadId = (string) $leadId;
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

        // Alleen contacten waarvan het genormaliseerde e-mailadres exact klopt (als lead e-mail heeft).
        $verified = [];
        foreach ($contacts as $contact) {
            if (!is_array($contact) || !isset($contact['id'])) {
                continue;
            }
            $contactId = (int) $contact['id'];
            if ($contactId < 1) {
                continue;
            }
            if ($email !== '') {
                $contactEmail = schilders_rompslomp_contact_email($contact);
                if ($contactEmail === '' || $contactEmail !== $email) {
                    continue;
                }
            } else {
                $contactPhone = schilders_normalize_phone((string) ($contact['phone'] ?? ''));
                if ($contactPhone === '' || $contactPhone !== $phone) {
                    continue;
                }
            }
            $verified[$contactId] = $contact;
        }

        if (count($verified) === 0) {
            continue;
        }
        if (count($verified) > 1) {
            $out['manual']++;
            continue;
        }

        $contact = array_values($verified)[0];
        $contactId = (int) $contact['id'];
        $out['matched']++;

        try {
            $quotations = schilders_rompslomp_list_quotations($base, $companyId, $token, $contactId, $http);
        } catch (Throwable $e) {
            $out['errors'][] = 'rompslomp_quotations:' . schilders_offline_safe_error($e->getMessage());
            continue;
        }

        $receivedTs = strtotime((string) ($lead['ontvangen_op'] ?? '')) ?: 0;
        $chosen = null;
        $hadMatchingDenied = false;

        foreach ($quotations as $quotation) {
            if (!is_array($quotation)) {
                continue;
            }
            // Offerte moet bij dit contact horen.
            if ((int) ($quotation['contact_id'] ?? 0) !== $contactId) {
                continue;
            }

            $status = (string) ($quotation['status'] ?? '');
            $matchesProduct = $keywords === [] || schilders_rompslomp_quotation_matches_keywords($quotation, $keywords);

            if ($status === 'denied') {
                // Alleen afwijzen als de geweigerde offerte bij dit product past.
                if ($matchesProduct) {
                    $hadMatchingDenied = true;
                }
                continue;
            }
            if (!in_array($status, ['approved', 'invoiced'], true)) {
                continue;
            }
            if (!$matchesProduct) {
                continue;
            }

            $qDate = (string) ($quotation['date'] ?? '');
            $qTs = $qDate !== '' ? strtotime($qDate . ' 12:00:00') : false;
            if ($qTs !== false && $receivedTs > 0 && $qTs + 86400 < $receivedTs) {
                continue;
            }

            $qId = (int) ($quotation['id'] ?? 0);
            if ($qId > 0 && isset($usedQuotationIds[$qId])) {
                continue;
            }

            $chosen = $quotation;
            break;
        }

        if ($chosen === null) {
            schilders_leads_mutate($config, static function (array $store) use ($leadId, $contactId, $hadMatchingDenied): array {
                if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
                    return $store;
                }
                $store['leads'][$leadId]['rompslomp_contact_id'] = $contactId;
                if ($hadMatchingDenied) {
                    $store['leads'][$leadId]['status'] = 'afgewezen';
                } elseif (($store['leads'][$leadId]['status'] ?? '') === 'nieuw') {
                    $store['leads'][$leadId]['status'] = 'offerte';
                }

                return $store;
            });
            continue;
        }

        $qId = (int) ($chosen['id'] ?? 0);
        if ($qId < 1) {
            continue;
        }
        $claims[$qId][] = [
            'lead_id' => $leadId,
            'contact_id' => $contactId,
            'quotation' => $chosen,
        ];
    }

    // Elke offerte hoogstens één lead; bij meerdere claims → handmatig.
    foreach ($claims as $qId => $entries) {
        if (count($entries) > 1) {
            $out['manual'] += count($entries);
            continue;
        }
        $entry = $entries[0];
        $leadId = $entry['lead_id'];
        $contactId = $entry['contact_id'];
        $chosen = $entry['quotation'];
        $waarde = schilders_rompslomp_quotation_value($chosen);

        $ok = schilders_leads_mutate($config, static function (array $store) use ($leadId, $contactId, $qId, $waarde, $chosen): array {
            if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
                return $store;
            }
            $row = $store['leads'][$leadId];
            if (schilders_lead_has_platform_upload($row)) {
                return $store;
            }
            // Offerte al gekoppeld aan andere klant?
            foreach ($store['leads'] as $otherId => $other) {
                if (!is_array($other) || (string) $otherId === $leadId) {
                    continue;
                }
                if ((int) ($other['rompslomp_quotation_id'] ?? 0) === $qId && (string) ($other['status'] ?? '') === 'klant') {
                    return $store;
                }
            }
            $klantOp = schilders_rompslomp_quotation_datetime($chosen, $row);
            $row['status'] = 'klant';
            $row['rompslomp_contact_id'] = $contactId;
            $row['rompslomp_quotation_id'] = $qId;
            $row['waarde_excl_btw'] = $waarde;
            $row['klant_op'] = $klantOp;
            $row['klant_bron'] = 'rompslomp';
            $store['leads'][$leadId] = $row;

            return $store;
        });
        if ($ok) {
            $out['marked']++;
            $usedQuotationIds[$qId] = true;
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
 * Numeriek bedrag uit Rompslomp-veld (punt of komma als decimaal).
 */
function schilders_rompslomp_parse_money(mixed $raw): ?float
{
    if (is_int($raw) || is_float($raw)) {
        return is_finite((float) $raw) ? (float) $raw : null;
    }
    if (!is_string($raw)) {
        return null;
    }
    $clean = str_replace(',', '.', trim($raw));
    if ($clean === '' || !is_numeric($clean)) {
        return null;
    }
    $value = (float) $clean;

    return is_finite($value) ? $value : null;
}

/**
 * Regelwaarde excl. btw. price_without_vat is het regeltotaal; anders price_per_unit × quantity.
 *
 * @param array<string, mixed> $line
 */
function schilders_rompslomp_line_value_excl_btw(array $line): float
{
    $withoutVat = schilders_rompslomp_parse_money($line['price_without_vat'] ?? null);
    if ($withoutVat !== null) {
        return round($withoutVat, 2);
    }

    $unit = schilders_rompslomp_parse_money($line['price_per_unit'] ?? null);
    if ($unit === null) {
        return 0.0;
    }

    $qtyRaw = $line['quantity'] ?? 1;
    $qty = schilders_rompslomp_parse_money($qtyRaw);
    if ($qty === null || $qty <= 0) {
        $qty = 1.0;
    }

    return round($unit * $qty, 2);
}

/**
 * Herken Profielbeheer alleen aan de primaire description (niet extended_description).
 *
 * @param array<string, mixed> $line
 */
function schilders_rompslomp_line_is_profielbeheer(array $line): bool
{
    $description = strtolower(trim((string) ($line['description'] ?? '')));

    return $description !== '' && str_contains($description, 'profielbeheer');
}

/**
 * Eerste-maandbedrag excl. btw voor een Profielbeheer-regel (incl. korting).
 * Werkelijk 0 blijft 0; alleen bij ontbrekend bedrag → standaard €79.
 *
 * @param array<string, mixed> $line
 */
function schilders_rompslomp_profielbeheer_first_month(array $line): float
{
    $standard = SCHILDERS_PROFIELBEHEER_MONTHLY_EXCL_BTW;
    $unit = schilders_rompslomp_parse_money($line['price_per_unit'] ?? null);
    $withoutVat = schilders_rompslomp_parse_money($line['price_without_vat'] ?? null);
    $qty = schilders_rompslomp_parse_money($line['quantity'] ?? 1);
    if ($qty === null || $qty <= 0) {
        $qty = 1.0;
    }

    // Expliciet €0 op de regel blijft €0.
    if ($withoutVat !== null && abs($withoutVat) < 0.001) {
        return 0.0;
    }
    if ($withoutVat === null && $unit !== null && abs($unit) < 0.001) {
        return 0.0;
    }

    if ($qty <= 1.0001) {
        if ($withoutVat !== null) {
            // Prepaid-jaar zonder quantity: 12× standaard → eerste maand.
            if ($withoutVat > $standard + 0.001) {
                $months = $withoutVat / $standard;
                if (abs($months - round($months)) < 0.001 && (int) round($months) >= 2) {
                    return $standard;
                }
            }

            // Incl. korting op de eerste/enige maand (bijv. unit 79, regeltotaal 39,50).
            return round($withoutVat, 2);
        }
        if ($unit !== null) {
            return round($unit, 2);
        }

        return $standard;
    }

    // Meerdere maanden: eerste maand = unit, anders regeltotaal / quantity.
    if ($unit !== null) {
        return round($unit, 2);
    }
    if ($withoutVat !== null) {
        return round($withoutVat / $qty, 2);
    }

    return $standard;
}

/**
 * Conversiewaarde excl. btw uit de getekende offerte.
 * Per regel: Profielbeheer = eerste maand (incl. korting); overige regels = volledig regeltotaal.
 * Aparte kortingsregels tellen mee; uitkomst nooit negatief.
 *
 * @param array<string, mixed> $quotation
 */
function schilders_rompslomp_quotation_value(array $quotation): float
{
    $sum = 0.0;
    $sawProfielbeheerLine = false;

    foreach ((array) ($quotation['invoice_lines'] ?? []) as $line) {
        if (!is_array($line)) {
            continue;
        }
        if (schilders_rompslomp_line_is_profielbeheer($line)) {
            $sawProfielbeheerLine = true;
            $sum += schilders_rompslomp_profielbeheer_first_month($line);
            continue;
        }
        $sum += schilders_rompslomp_line_value_excl_btw($line);
    }

    $sum = round($sum, 2);
    if ($sum < 0) {
        $sum = 0.0;
    }

    if (!$sawProfielbeheerLine
        && $sum < 0.001
        && schilders_rompslomp_quotation_matches_keywords($quotation, ['profielbeheer'])
    ) {
        return SCHILDERS_PROFIELBEHEER_MONTHLY_EXCL_BTW;
    }

    return $sum;
}

/**
 * Conversietijd bij akkoord/factuur (E3).
 * Rompslomp geeft geen approved_at/invoiced_at; status approved/invoiced betekent
 * dat het akkoord nu bekend is → gebruik detectietijd (nu), niet de offertedatum.
 * Altijd ná klik en lead, nooit in de toekomst.
 *
 * @param array<string, mixed> $quotation
 * @param array<string, mixed>|null $lead
 */
function schilders_rompslomp_quotation_datetime(array $quotation, ?array $lead = null): string
{
    $tz = new DateTimeZone('Europe/Amsterdam');
    $now = new DateTimeImmutable('now', $tz);
    // Akkoord/factuur-moment ≈ wanneer sync de status approved/invoiced ziet.
    $candidate = $now;
    $status = (string) ($quotation['status'] ?? '');
    if (!in_array($status, ['approved', 'invoiced'], true)) {
        $date = (string) ($quotation['date'] ?? '');
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
            try {
                $candidate = new DateTimeImmutable(substr($date, 0, 10) . ' 12:00:00', $tz);
            } catch (Throwable $e) {
                $candidate = $now;
            }
        }
    }

    return schilders_offline_clamp_conversion_datetime($candidate, $lead, $now)->format('Y-m-d\TH:i:sP');
}

/**
 * Corrigeer conversietijd t.o.v. klik/lead en "nu" (ook bij upload van oude leads).
 *
 * @param array<string, mixed> $lead
 */
function schilders_offline_effective_conversion_time(array $lead): string
{
    $tz = new DateTimeZone('Europe/Amsterdam');
    $now = new DateTimeImmutable('now', $tz);
    $raw = trim((string) ($lead['klant_op'] ?? ''));
    try {
        $candidate = $raw !== '' ? new DateTimeImmutable($raw) : $now;
        $candidate = $candidate->setTimezone($tz);
    } catch (Throwable $e) {
        $candidate = $now;
    }

    return schilders_offline_clamp_conversion_datetime($candidate, $lead, $now)->format('Y-m-d\TH:i:sP');
}

/**
 * @param array<string, mixed>|null $lead
 */
function schilders_offline_clamp_conversion_datetime(
    DateTimeImmutable $candidate,
    ?array $lead,
    ?DateTimeImmutable $now = null
): DateTimeImmutable {
    $tz = new DateTimeZone('Europe/Amsterdam');
    $now ??= new DateTimeImmutable('now', $tz);
    $candidate = $candidate->setTimezone($tz);

    $floor = null;
    if (is_array($lead)) {
        foreach (['click_ts', 'ontvangen_op'] as $key) {
            $raw = trim((string) ($lead[$key] ?? ''));
            if ($raw === '') {
                continue;
            }
            try {
                $dt = (new DateTimeImmutable($raw))->setTimezone($tz);
            } catch (Throwable $e) {
                continue;
            }
            if ($floor === null || $dt > $floor) {
                $floor = $dt;
            }
        }
    }

    if ($floor !== null && $candidate <= $floor) {
        $candidate = $floor->modify('+1 second');
    }
    if ($candidate > $now) {
        $candidate = $now;
    }
    // Als "nu" nog vóór de vloer ligt (klokscheefstand), blijf op nu (nooit toekomst).
    if ($floor !== null && $candidate <= $floor && $now <= $floor) {
        $candidate = $now;
    }

    return $candidate;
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
    if (schilders_offline_platform_attempts($lead, 'google') >= 5 && (string) ($lead['google_status'] ?? '') === 'failed') {
        return ['skipped' => true, 'error' => 'max_attempts'];
    }

    $gclid = (string) ($lead['gclid'] ?? '');
    $gbraid = (string) ($lead['gbraid'] ?? '');
    $wbraid = (string) ($lead['wbraid'] ?? '');
    $clickCount = ($gclid !== '' ? 1 : 0) + ($gbraid !== '' ? 1 : 0) + ($wbraid !== '' ? 1 : 0);
    if ($clickCount === 0) {
        return ['skipped' => true];
    }
    if ($gclid !== '') {
        $gbraid = '';
        $wbraid = '';
    } elseif ($gbraid !== '') {
        $wbraid = '';
    }

    $klantOp = schilders_offline_effective_conversion_time($lead);
    if ($klantOp === '') {
        return ['skipped' => true, 'error' => 'missing_klant_op'];
    }
    // Persist gecorrigeerde conversietijd (zelfde-dag-noon vs klik/lead / toekomst).
    if ($klantOp !== (string) ($lead['klant_op'] ?? '')) {
        schilders_leads_mutate($config, static function (array $store) use ($leadId, $klantOp): array {
            if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
                return $store;
            }
            $store['leads'][$leadId]['klant_op'] = $klantOp;

            return $store;
        });
        $lead['klant_op'] = $klantOp;
    }
    $clickTs = schilders_offline_effective_click_ts($lead);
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
        // E8: EER-toestemming meegeven (lead heeft ads_consent=granted).
        'consent' => [
            'adUserData' => 'GRANTED',
        ],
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

    $version = (string) ($g['api_version'] ?? 'v26');
    if ($version === '' || !preg_match('/^v\d+$/', $version)) {
        $version = 'v26';
    }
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
    if (!is_array($decoded)) {
        $err = 'invalid_response';
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }
    if (!empty($decoded['partialFailureError'])) {
        $err = 'partial_failure';
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }
    // E7: alleen uploaded bij geldige results[i] met gclid of conversionDateTime.
    $results = $decoded['results'] ?? null;
    if (!is_array($results) || $results === []) {
        $err = 'missing_results';
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }
    $first = $results[0] ?? null;
    if (!is_array($first)) {
        $err = 'invalid_result';
        schilders_offline_record_attempt($config, $leadId, 'google', false, $err);

        return ['error' => $err];
    }
    $hasGclid = isset($first['gclid']) && (string) $first['gclid'] !== '';
    $hasGbraid = isset($first['gbraid']) && (string) $first['gbraid'] !== '';
    $hasWbraid = isset($first['wbraid']) && (string) $first['wbraid'] !== '';
    $hasDt = isset($first['conversionDateTime']) && (string) $first['conversionDateTime'] !== '';
    if (!$hasGclid && !$hasGbraid && !$hasWbraid && !$hasDt) {
        $err = 'incomplete_result';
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
    if (schilders_offline_platform_attempts($lead, 'meta') >= 5 && (string) ($lead['meta_status'] ?? '') === 'failed') {
        return ['skipped' => true, 'error' => 'max_attempts'];
    }

    $fbc = (string) ($lead['fbc'] ?? '');
    $fbp = (string) ($lead['fbp'] ?? '');
    $emailHash = (string) ($lead['email_hash'] ?? '');
    $phoneHash = (string) ($lead['phone_hash'] ?? '');
    // Ook alleen telefoon is genoeg voor matching.
    if ($fbc === '' && $fbp === '' && $emailHash === '' && $phoneHash === '') {
        return ['skipped' => true];
    }

    $klantOp = schilders_offline_effective_conversion_time($lead);
    if ($klantOp === '') {
        return ['skipped' => true, 'error' => 'missing_klant_op'];
    }
    if ($klantOp !== (string) ($lead['klant_op'] ?? '')) {
        schilders_leads_mutate($config, static function (array $store) use ($leadId, $klantOp): array {
            if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
                return $store;
            }
            $store['leads'][$leadId]['klant_op'] = $klantOp;

            return $store;
        });
        $lead['klant_op'] = $klantOp;
    }
    $eventTime = strtotime($klantOp);
    if ($eventTime === false) {
        $eventTime = time();
    }
    if ((time() - $eventTime) > SCHILDERS_META_EVENT_MAX_AGE_SECONDS) {
        // E3: Meta weigert events ouder dan 7 dagen. In dry-run niet definitief markeren
        // en geen sync-fout (voorkomt dat een week dry-run leads "verbrandt" of de cron
        // elke dag rood zet). Live: wel definitief skippen; Google mag dan nog wel.
        if (!empty($config['dry_run'])) {
            return ['skipped' => true];
        }
        schilders_offline_record_attempt($config, $leadId, 'meta', false, 'event_too_old');

        return ['skipped' => true, 'error' => 'event_too_old'];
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

    if (!empty($config['dry_run'])) {
        schilders_offline_record_attempt($config, $leadId, 'meta', true, null, true);

        return ['uploaded' => true, 'dry_run' => true];
    }

    if ($pixelId === '' || $accessToken === '') {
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

    $decoded = json_decode($resp['body'], true);
    $received = is_array($decoded) ? (int) ($decoded['events_received'] ?? 0) : 0;
    if ($received < 1) {
        schilders_offline_record_attempt($config, $leadId, 'meta', false, 'events_received_0');

        return ['error' => 'events_received_0'];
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
        $attemptsKey = $platform . '_attempts';
        if (!$dryRun) {
            $row[$attemptsKey] = schilders_offline_platform_attempts($row, $platform) + 1;
        }
        $statusKey = $platform . '_status';
        $opKey = $platform . '_op';
        $errorKey = $platform . '_error';
        if ($success) {
            $row[$statusKey] = $dryRun ? 'dry_run' : 'uploaded';
            $row[$opKey] = schilders_amsterdam_now();
            $row[$errorKey] = null;
        } else {
            // event_too_old: duidelijk overgeslagen/mislukt, niet stil.
            $row[$statusKey] = ($error === 'event_too_old') ? 'skipped_event_too_old' : 'failed';
            $row[$errorKey] = $error;
        }
        // Aparte platformfouten; last_error blijft bruikbaar voor statusuitvoer.
        $googleError = $row['google_error'] ?? null;
        $metaError = $row['meta_error'] ?? null;
        $row['last_error'] = is_string($googleError) && $googleError !== ''
            ? $googleError
            : (is_string($metaError) && $metaError !== '' ? $metaError : null);
        $store['leads'][$leadId] = $row;

        return $store;
    });
}

/**
 * Mag deze klant-lead nog naar Google (externe connector of PHP)?
 *
 * @param array<string, mixed> $lead
 */
function schilders_offline_google_upload_allowed(array $lead): bool
{
    if ((string) ($lead['status'] ?? '') !== 'klant') {
        return false;
    }
    if ((string) ($lead['ads_consent'] ?? '') !== 'granted') {
        return false;
    }
    if (schilders_offline_platform_done($lead, 'google', false)) {
        return false;
    }
    $gclid = (string) ($lead['gclid'] ?? '');
    $gbraid = (string) ($lead['gbraid'] ?? '');
    $wbraid = (string) ($lead['wbraid'] ?? '');
    if ($gclid === '' && $gbraid === '' && $wbraid === '') {
        return false;
    }
    $waarde = $lead['waarde_excl_btw'] ?? null;
    if (!is_numeric($waarde)) {
        return false;
    }
    $clickTs = schilders_offline_effective_click_ts($lead);
    $klantOp = schilders_offline_effective_conversion_time($lead);
    if ($clickTs !== '' && !schilders_offline_within_click_window($clickTs, $klantOp, SCHILDERS_CLICK_RETENTION_DAYS)) {
        return false;
    }

    return true;
}

/**
 * JSON-export voor externe Google Ads-connector (alleen CLI).
 *
 * @return array<string, mixed>
 */
function schilders_offline_google_export(array $config, bool $preview = false): array
{
    $enabled = !empty($config['enabled']);
    $dryRun = !empty($config['dry_run']) || !$enabled;
    // Zonder --preview: disabled/dry_run geeft niets vrij.
    if ($dryRun && !$preview) {
        return [
            'ok' => true,
            'preview' => false,
            'enabled' => $enabled,
            'dry_run' => $dryRun,
            'conversions' => [],
        ];
    }

    $detailed = schilders_leads_read_detailed($config);
    if (!empty($detailed['corrupt'])) {
        return ['ok' => false, 'error' => 'leads_store_corrupt', 'corrupt' => true, 'conversions' => []];
    }

    $g = is_array($config['google'] ?? null) ? $config['google'] : [];
    $customerId = preg_replace('/\D+/', '', (string) ($g['customer_id'] ?? '1896497464')) ?: '1896497464';
    $actionId = preg_replace('/\D+/', '', (string) ($g['conversion_action_id'] ?? '7964942340')) ?: '7964942340';
    $conversionAction = 'customers/' . $customerId . '/conversionActions/' . $actionId;

    $conversions = [];
    foreach ($detailed['store']['leads'] as $lead) {
        if (!is_array($lead) || !schilders_offline_google_upload_allowed($lead)) {
            continue;
        }
        $leadId = (string) ($lead['lead_id'] ?? '');
        $row = [
            'lead_id' => $leadId,
            'conversionDateTime' => schilders_offline_google_datetime(schilders_offline_effective_conversion_time($lead)),
            'conversionValue' => (float) $lead['waarde_excl_btw'],
            'currencyCode' => 'EUR',
            'orderId' => $leadId,
            'conversionAction' => $conversionAction,
            // E8: gelijk aan directe Google-upload; alleen GRANTED (upload_allowed filtert rest).
            'consent' => [
                'adUserData' => 'GRANTED',
            ],
        ];
        $gclid = (string) ($lead['gclid'] ?? '');
        $gbraid = (string) ($lead['gbraid'] ?? '');
        $wbraid = (string) ($lead['wbraid'] ?? '');
        if ($gclid !== '') {
            $row['gclid'] = $gclid;
        } elseif ($gbraid !== '') {
            $row['gbraid'] = $gbraid;
        } else {
            $row['wbraid'] = $wbraid;
        }
        $conversions[] = $row;
    }

    return [
        'ok' => true,
        'preview' => $preview,
        'enabled' => $enabled,
        'dry_run' => $dryRun,
        'conversions' => $conversions,
    ];
}

/**
 * @return array<string, mixed>
 */
function schilders_offline_google_check(array $config, string $leadId): array
{
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '') {
        return ['ok' => false, 'allowed' => false, 'error' => 'invalid_lead'];
    }
    $lead = schilders_leads_get($config, $leadId);
    if ($lead === null) {
        return ['ok' => false, 'allowed' => false, 'error' => 'not_found'];
    }
    $allowed = schilders_offline_google_upload_allowed($lead);

    return [
        'ok' => true,
        'allowed' => $allowed,
        'lead' => schilders_lead_safe_summary($lead),
    ];
}

/**
 * Idempotente ack na externe Google-upload. Intrekken mag geen PII/toestemming terugzetten.
 *
 * @return array<string, mixed>
 */
function schilders_offline_google_ack(
    array $config,
    string $leadId,
    string $status,
    ?string $error = null
): array {
    $leadId = schilders_sanitize_lead_id($leadId);
    if ($leadId === '') {
        return ['ok' => false, 'error' => 'invalid_lead'];
    }
    if (!in_array($status, ['uploaded', 'failed'], true)) {
        return ['ok' => false, 'error' => 'invalid_status'];
    }
    $safeError = $error !== null && $error !== '' ? schilders_offline_safe_error($error) : null;

    $result = ['ok' => false, 'error' => 'ack_failed'];
    $mutated = schilders_leads_mutate($config, static function (array $store) use ($leadId, $status, $safeError, &$result): array {
        if (!isset($store['leads'][$leadId]) || !is_array($store['leads'][$leadId])) {
            $result = ['ok' => false, 'error' => 'not_found'];

            return $store;
        }
        $row = $store['leads'][$leadId];

        // Ingetrokken/geweigerd: nooit persoonsgegevens of toestemming terugzetten.
        // L-3: uploaded-ack mag een geweigerde lead niet als uploaded markeren.
        if ((string) ($row['ads_consent'] ?? '') === 'revoked'
            || (string) ($row['ads_consent'] ?? '') === 'denied'
            || (string) ($row['status'] ?? '') === 'revoked'
        ) {
            if ($status === 'uploaded') {
                $result = ['ok' => true, 'lead' => schilders_lead_safe_summary($row), 'skipped' => 'revoked'];

                return $store;
            }
            $row['google_status'] = 'failed';
            $row['google_error'] = $safeError ?? 'ack_failed';
            $row['google_attempts'] = schilders_offline_platform_attempts($row, 'google') + 1;
            $metaError = $row['meta_error'] ?? null;
            $row['last_error'] = is_string($row['google_error'] ?? null) && $row['google_error'] !== ''
                ? $row['google_error']
                : (is_string($metaError) && $metaError !== '' ? $metaError : null);
            $store['leads'][$leadId] = $row;
            $result = ['ok' => true, 'lead' => schilders_lead_safe_summary($row)];

            return $store;
        }

        if ($status === 'uploaded') {
            // Idempotent: al uploaded blijft uploaded.
            if ((string) ($row['google_status'] ?? '') !== 'uploaded') {
                $row['google_attempts'] = schilders_offline_platform_attempts($row, 'google') + 1;
            }
            $row['google_status'] = 'uploaded';
            $row['google_op'] = (string) ($row['google_op'] ?? '') !== ''
                ? $row['google_op']
                : schilders_amsterdam_now();
            $row['google_error'] = null;
        } else {
            if ((string) ($row['google_status'] ?? '') === 'uploaded') {
                // Al geslaagd: failed-ack overschrijft niet.
                $result = ['ok' => true, 'lead' => schilders_lead_safe_summary($row)];

                return $store;
            }
            $row['google_attempts'] = schilders_offline_platform_attempts($row, 'google') + 1;
            $row['google_status'] = 'failed';
            $row['google_error'] = $safeError ?? 'ack_failed';
        }
        $metaError = $row['meta_error'] ?? null;
        $row['last_error'] = is_string($row['google_error'] ?? null) && $row['google_error'] !== ''
            ? $row['google_error']
            : (is_string($metaError) && $metaError !== '' ? $metaError : null);
        $store['leads'][$leadId] = $row;
        $result = ['ok' => true, 'lead' => schilders_lead_safe_summary($row)];

        return $store;
    });

    if (!$mutated) {
        return ['ok' => false, 'error' => 'leads_store_corrupt', 'corrupt' => true];
    }

    return $result;
}

/**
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
