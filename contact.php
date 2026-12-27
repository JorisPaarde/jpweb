<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/normalize.php';
require_once __DIR__ . '/lib/schilders_leads.php';
// Formulierfoutlog: ontbreekt het helperbestand, dan is logging een no-op (formulier blijft werken).
if (is_file(__DIR__ . '/lib/schilders_form_log.php')) {
    require_once __DIR__ . '/lib/schilders_form_log.php';
}
if (!function_exists('schilders_form_log')) {
    function schilders_form_log(string $code, string $funnel, ?array $config = null): bool
    {
        return false;
    }
}

const CONTACT_STATE_TTL = 600;
const CONTACT_CONVERSION_TTL = 600;
const CONTACT_ASSET_MAX_FILES = 5;
const CONTACT_ASSET_MAX_BYTES = 3_145_728; // 3 MB per file

function redirect_with_status(string $status, string $returnPath = '/'): void
{
    header('Location: ' . $returnPath . '?contact=' . rawurlencode($status), true, 303);
    exit;
}

function clean_input(string $key, int $maxLength): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

function input_length(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value);
    }

    return strlen($value);
}

/**
 * @return list<string>
 */
function schilders_allowed_paths(): array
{
    return [
        '/schilders/voor-niets-rijden/',
        '/schilders/eigen-aanvragen/',
    ];
}

function contact_return_path(): string
{
    $returnPath = (string) ($_POST['return_to'] ?? '/');
    $allowedPaths = array_merge([
        '/',
        '/contact/',
        '/digitale-opname/',
        '/website-installatiebedrijf/',
        '/website-vernieuwen/',
    ], schilders_allowed_paths());

    return in_array($returnPath, $allowedPaths, true) ? $returnPath : '/';
}

function is_installatie_voorbeeld_form(): bool
{
    return clean_input('form_type', 40) === 'installatie-voorbeeld'
        || contact_return_path() === '/website-installatiebedrijf/';
}

function is_schilders_voorrang_form(): bool
{
    return clean_input('form_type', 40) === 'schilders-voorrang'
        || in_array(contact_return_path(), schilders_allowed_paths(), true);
}

/**
 * @return array<string, string>
 */
function schilders_pijnpunt_labels(): array
{
    return [
        'voor-niets-rijden' => 'Digitale Opname',
        'eigen-aanvragen' => 'Profielbeheer',
    ];
}

function schilders_utm_value(string $key): string
{
    return clean_input($key, 120);
}

/**
 * UTM-waarden voor conversieclaim: gevalideerd, geen PII (geen e-mail/telefoonpatronen).
 *
 * @return array<string, string>
 */
function contact_utm_bag_from_values(string $source, string $medium, string $campaign, string $content, string $term): array
{
    $raw = [
        'utm_source' => $source,
        'utm_medium' => $medium,
        'utm_campaign' => $campaign,
        'utm_content' => $content,
        'utm_term' => $term,
    ];
    $out = [];

    foreach ($raw as $key => $value) {
        $value = trim($value);
        if ($value === '' || input_length($value) > 120) {
            continue;
        }
        if (str_contains($value, '@') || str_contains($value, ' ')) {
            continue;
        }
        // Geen lange cijferreeksen (telefoonachtig) in UTM.
        if (preg_match('/\d{8,}/', $value) === 1) {
            continue;
        }
        if (preg_match('/^[\p{L}\p{N}._%+\-|]+$/u', $value) !== 1) {
            continue;
        }
        $out[$key] = $value;
    }

    return $out;
}

/**
 * @return array<string, string>
 */
function contact_utm_from_post(): array
{
    return contact_utm_bag_from_values(
        schilders_utm_value('utm_source'),
        schilders_utm_value('utm_medium'),
        schilders_utm_value('utm_campaign'),
        schilders_utm_value('utm_content'),
        schilders_utm_value('utm_term')
    );
}

function start_form_session(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }

    ini_set('session.use_strict_mode', '1');
    session_name('jpweb_contact');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    return @session_start();
}

function store_contact_state(array $values, array $errors): void
{
    if (!start_form_session()) {
        return;
    }

    $_SESSION['contact_state'] = [
        'created_at' => time(),
        'values' => $values,
        'errors' => $errors,
    ];
    session_write_close();
}

function send_contact_state(): void
{
    $state = null;

    if (start_form_session()) {
        $candidate = $_SESSION['contact_state'] ?? null;
        unset($_SESSION['contact_state']);
        session_write_close();

        if (
            is_array($candidate)
            && isset($candidate['created_at'], $candidate['values'], $candidate['errors'])
            && is_int($candidate['created_at'])
            && (time() - $candidate['created_at']) <= CONTACT_STATE_TTL
            && is_array($candidate['values'])
            && is_array($candidate['errors'])
        ) {
            $state = [
                'values' => $candidate['values'],
                'errors' => $candidate['errors'],
            ];
        }
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($state ?? ['values' => [], 'errors' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Bewijs van een echte geslaagde verzending (geen honeypot, geen directe success-URL).
 * Geen persoonsgegevens: uniek claim-id, pad, optioneel pijnpunt/UTM, tijdstip.
 * UTM hoort bij de korte serverclaim (nodig na redirect naar ?contact=success).
 *
 * @param array{pijnpunt?:string, utm?:array<string, string>} $meta
 */
function store_contact_conversion(string $path, array $meta = []): void
{
    if (!start_form_session()) {
        return;
    }

    try {
        $id = bin2hex(random_bytes(16));
    } catch (Throwable) {
        $id = bin2hex(hash('sha256', uniqid((string) mt_rand(), true), true));
    }

    $entry = [
        'id' => $id,
        'created_at' => time(),
        'path' => $path,
    ];
    $pijnpunt = isset($meta['pijnpunt']) ? (string) $meta['pijnpunt'] : '';
    if ($pijnpunt !== '') {
        $entry['pijnpunt'] = $pijnpunt;
    }

    $utm = isset($meta['utm']) && is_array($meta['utm']) ? $meta['utm'] : contact_utm_from_post();
    $utmClean = contact_utm_bag_from_values(
        (string) ($utm['utm_source'] ?? ''),
        (string) ($utm['utm_medium'] ?? ''),
        (string) ($utm['utm_campaign'] ?? ''),
        (string) ($utm['utm_content'] ?? ''),
        (string) ($utm['utm_term'] ?? '')
    );
    if ($utmClean !== []) {
        $entry['utm'] = $utmClean;
    }

    $_SESSION['contact_conversion'] = $entry;
    session_write_close();
}

/**
 * Lees of rond af: one-time conversiebewijs voor de dataLayer.
 * Zonder complete=1 blijft het bewijs staan (uitgestelde toestemming / herladen / retry).
 * Met complete=1 wordt het gewist (na fire of weigering).
 */
function send_contact_conversion(): void
{
    $complete = (string) ($_GET['complete'] ?? '') === '1';
    $payload = ['ok' => false];

    if (start_form_session()) {
        $candidate = $_SESSION['contact_conversion'] ?? null;

        if (
            is_array($candidate)
            && isset($candidate['created_at'], $candidate['path'], $candidate['id'])
            && is_int($candidate['created_at'])
            && (time() - $candidate['created_at']) <= CONTACT_CONVERSION_TTL
            && is_string($candidate['path'])
            && $candidate['path'] !== ''
            && is_string($candidate['id'])
            && $candidate['id'] !== ''
        ) {
            $payload = [
                'ok' => true,
                'id' => $candidate['id'],
                'form_page' => $candidate['path'],
            ];
            if (isset($candidate['pijnpunt']) && is_string($candidate['pijnpunt']) && $candidate['pijnpunt'] !== '') {
                $payload['pijnpunt'] = $candidate['pijnpunt'];
            }
            if (isset($candidate['utm']) && is_array($candidate['utm'])) {
                foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $utmKey) {
                    if (
                        isset($candidate['utm'][$utmKey])
                        && is_string($candidate['utm'][$utmKey])
                        && $candidate['utm'][$utmKey] !== ''
                    ) {
                        $payload[$utmKey] = $candidate['utm'][$utmKey];
                    }
                }
            }
        } else {
            unset($_SESSION['contact_conversion']);
        }

        if ($complete) {
            unset($_SESSION['contact_conversion']);
        }

        session_write_close();
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function contact_allowed_services(): array
{
    return [
        'cv en ketel',
        'warmtepomp',
        'airco',
        'zonnepanelen',
        'laadpaal en elektra',
        'loodgieterswerk',
        'anders',
    ];
}

function contact_selected_services(): array
{
    $raw = $_POST['services'] ?? [];
    if (!is_array($raw)) {
        return [];
    }

    $allowed = contact_allowed_services();
    $selected = [];

    foreach ($raw as $value) {
        $value = trim((string) $value);
        if (in_array($value, $allowed, true) && !in_array($value, $selected, true)) {
            $selected[] = $value;
        }
    }

    return $selected;
}

function contact_looks_like_phone(string $value): bool
{
    $digits = preg_replace('/\D+/', '', $value) ?? '';

    return strlen($digits) >= 9 && strlen($digits) <= 15;
}

/**
 * @return list<array{name:string,type:string,content:string}>
 */
function contact_collect_assets(array &$errors): array
{
    if (!isset($_FILES['assets'])) {
        return [];
    }

    $names = $_FILES['assets']['name'] ?? null;
    $types = $_FILES['assets']['type'] ?? null;
    $tmpNames = $_FILES['assets']['tmp_name'] ?? null;
    $errorsList = $_FILES['assets']['error'] ?? null;
    $sizes = $_FILES['assets']['size'] ?? null;

    if (!is_array($names) || !is_array($tmpNames) || !is_array($errorsList) || !is_array($sizes)) {
        return [];
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    $attachments = [];
    $count = count($names);

    if ($count > CONTACT_ASSET_MAX_FILES) {
        $errors['assets'] = 'Je kunt maximaal ' . CONTACT_ASSET_MAX_FILES . ' bestanden meesturen.';

        return [];
    }

    for ($i = 0; $i < $count; $i++) {
        $errorCode = (int) ($errorsList[$i] ?? UPLOAD_ERR_NO_FILE);

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            $errors['assets'] = 'Een of meer bestanden konden niet worden geüpload. Probeer het opnieuw.';

            return [];
        }

        $size = (int) ($sizes[$i] ?? 0);
        $tmp = (string) ($tmpNames[$i] ?? '');
        $originalName = basename((string) ($names[$i] ?? 'bestand'));

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $errors['assets'] = 'Een of meer bestanden konden niet worden geüpload. Probeer het opnieuw.';

            return [];
        }

        if ($size <= 0 || $size > CONTACT_ASSET_MAX_BYTES) {
            $errors['assets'] = 'Elk bestand mag maximaal 3 MB zijn.';

            return [];
        }

        $mime = '';
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmp);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string) mime_content_type($tmp);
        }

        if (!isset($allowedMime[$mime])) {
            $errors['assets'] = 'Stuur alleen afbeeldingen (jpg, png, webp of gif).';

            return [];
        }

        $content = file_get_contents($tmp);
        if ($content === false) {
            $errors['assets'] = 'Een of meer bestanden konden niet worden gelezen. Probeer het opnieuw.';

            return [];
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $originalName) ?? 'bestand';
        $safeName = trim($safeName, '-') ?: ('bestand.' . $allowedMime[$mime]);

        $attachments[] = [
            'name' => $safeName,
            'type' => $mime,
            'content' => $content,
        ];
    }

    return $attachments;
}

/**
 * @param list<array{name:string,type:string,content:string}> $attachments
 */
function contact_send_mail(string $to, string $subject, string $body, ?string $replyTo, array $attachments = []): bool
{
    $headers = [
        'MIME-Version: 1.0',
        'From: JP Web Creation website <info@jpwebcreation.nl>',
    ];

    if ($replyTo !== null && $replyTo !== '') {
        $headers[] = 'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo);
    }

    if ($attachments === []) {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';

        return mail($to, $subject, $body, implode("\r\n", $headers));
    }

    $boundary = 'jpweb_' . bin2hex(random_bytes(12));
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $parts = [];
    $parts[] = '--' . $boundary;
    $parts[] = 'Content-Type: text/plain; charset=UTF-8';
    $parts[] = 'Content-Transfer-Encoding: 8bit';
    $parts[] = '';
    $parts[] = $body;

    foreach ($attachments as $attachment) {
        $parts[] = '--' . $boundary;
        $parts[] = 'Content-Type: ' . $attachment['type'] . '; name="' . $attachment['name'] . '"';
        $parts[] = 'Content-Transfer-Encoding: base64';
        $parts[] = 'Content-Disposition: attachment; filename="' . $attachment['name'] . '"';
        $parts[] = '';
        $parts[] = chunk_split(base64_encode($attachment['content']));
    }

    $parts[] = '--' . $boundary . '--';
    $parts[] = '';

    return mail($to, $subject, implode("\r\n", $parts), implode("\r\n", $headers));
}

$allowedHosts = ['jpwebcreation.nl', 'www.jpwebcreation.nl', 'test.jpwebcreation.nl'];
$requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$requestHost = preg_replace('/:\d+$/', '', $requestHost) ?? '';

if (!in_array($requestHost, $allowedHosts, true)) {
    http_response_code(400);
    exit('Bad Request');
}

/**
 * E24: Origin/Referer-check. Ontbrekende headers laten we door (sommige browsers
 * of privacytools sturen geen Origin bij same-origin POST), zodat legitieme
 * inzendingen niet sneuvelen. Is de header wél aanwezig, dan moet de host kloppen.
 */
function contact_request_origin_allowed(array $allowedHosts): bool
{
    $localDevHosts = ['127.0.0.1', 'localhost'];
    $okHosts = array_merge($allowedHosts, $localDevHosts);

    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin !== '') {
        $parts = parse_url($origin);
        $host = strtolower((string) ($parts['host'] ?? ''));
        return $host !== '' && in_array($host, $okHosts, true);
    }

    $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if ($referer !== '') {
        $parts = parse_url($referer);
        $host = strtolower((string) ($parts['host'] ?? ''));
        // Geen host in Referer: niet blokkeren.
        if ($host === '') {
            return true;
        }
        return in_array($host, $okHosts, true);
    }

    return true;
}

$requestMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? '');

if ($requestMethod === 'GET' && (string) ($_GET['action'] ?? '') === 'state') {
    send_contact_state();
}

if ($requestMethod === 'GET' && (string) ($_GET['action'] ?? '') === 'conversion') {
    send_contact_conversion();
}

if ($requestMethod === 'POST' && !contact_request_origin_allowed($allowedHosts)) {
    http_response_code(403);
    exit('Forbidden');
}

if ($requestMethod !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    ai_scan_error_page(
        405,
        'Dit adres werkt alleen vanuit het contactformulier',
        'Ik kan deze pagina niet openen door het adres in te typen. Gebruik het formulier op de website. Lukt het dan niet, mail me op info@jpwebcreation.nl.',
        '/#contact',
        'Naar het contactformulier'
    );
}

$returnPath = contact_return_path();

// Honeypot: nieuwe naam hp_bevestig (autofill vult 'website' vaak). Oude naam nog meenemen.
// Bot krijgt een gewone bevestiging met status "received", zodat de conversie
// (contact_form_success) alleen na een echte verzending afgaat.
if (clean_input('hp_bevestig', 200) !== '' || clean_input('website', 200) !== '') {
    redirect_with_status('received', $returnPath);
}

$privacyAccepted = (string) ($_POST['privacy'] ?? '') === 'accepted';
$errors = [];

if (is_schilders_voorrang_form()) {
    $pijnpuntLabels = schilders_pijnpunt_labels();
    $pijnpunt = clean_input('pijnpunt', 40);
    if (!isset($pijnpuntLabels[$pijnpunt])) {
        $pijnpunt = 'eigen-aanvragen';
    }

    $name = str_replace(["\r", "\n"], '', clean_input('name', 120));
    $company = clean_input('company', 160);
    $email = clean_input('email', 254);
    $phone = clean_input('phone', 40);
    $postcodePlaats = clean_input('postcode_plaats', 120);
    $profielOfTelefoon = clean_input('profiel_of_telefoon', 300);
    $openVraag = clean_input('open_vraag', 500);

    $utmSource = schilders_utm_value('utm_source');
    $utmMedium = schilders_utm_value('utm_medium');
    $utmCampaign = schilders_utm_value('utm_campaign');
    $utmContent = schilders_utm_value('utm_content');
    $utmTerm = schilders_utm_value('utm_term');

    $leadRef = schilders_sanitize_lead_id(clean_input('lead_ref', 40));
    $revokeToken = schilders_sanitize_revoke_token(clean_input('revoke_token', SCHILDERS_REVOKE_TOKEN_MAX));
    $adsConsent = schilders_sanitize_ads_consent(clean_input('ads_consent', 20));
    $adsConsentTs = clean_input('ads_consent_ts', 40);
    $clickTs = clean_input('click_ts', 40);
    $gclid = schilders_sanitize_click_id(clean_input('gclid', SCHILDERS_CLICK_ID_MAX));
    $gbraid = schilders_sanitize_click_id(clean_input('gbraid', SCHILDERS_CLICK_ID_MAX));
    $wbraid = schilders_sanitize_click_id(clean_input('wbraid', SCHILDERS_CLICK_ID_MAX));
    $fbclid = schilders_sanitize_click_id(clean_input('fbclid', SCHILDERS_CLICK_ID_MAX));
    $fbc = schilders_sanitize_click_id(clean_input('fbc', SCHILDERS_CLICK_ID_MAX));
    $fbp = schilders_sanitize_click_id(clean_input('fbp', SCHILDERS_CLICK_ID_MAX));
    if ($adsConsent !== 'granted') {
        $gclid = $gbraid = $wbraid = $fbclid = $fbc = $fbp = '';
        $clickTs = '';
    }
    $storePhone = schilders_phone_from_optional_fields($phone, $profielOfTelefoon);

    $isProfielcheck = $pijnpunt === 'eigen-aanvragen';

    if ($isProfielcheck) {
        if (input_length($company) < 2) {
            $errors['company'] = 'Vul de naam van je bedrijf in.';
        }
        if (input_length($postcodePlaats) < 2) {
            $errors['postcode_plaats'] = 'Vul je postcode of plaats in.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Vul een geldig e-mailadres in.';
        }
    } else {
        if (input_length($name) < 2) {
            $errors['name'] = 'Vul je naam in.';
        }
        if (input_length($company) < 2) {
            $errors['company'] = 'Vul de naam van je bedrijf in.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Vul een geldig e-mailadres in.';
        }
    }

    if (!$privacyAccepted) {
        $errors['privacy'] = 'Geef toestemming om contact met je op te nemen.';
    }

    if ($errors !== []) {
        $stateValues = [
            'name' => $name,
            'company' => $company,
            'email' => $email,
            'phone' => $phone,
            'postcode_plaats' => $postcodePlaats,
            'profiel_of_telefoon' => $profielOfTelefoon,
            'open_vraag' => $openVraag,
        ];
        store_contact_state($stateValues, $errors);
        redirect_with_status('invalid', $returnPath);
    }

    $clientIp = ai_scan_client_ip();

    if (random_int(1, 50) === 1) {
        contact_rate_cleanup(sys_get_temp_dir(), 86400);
    }

    $rateLimitFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash($clientIp);

    if (is_file($rateLimitFile) && (time() - (int) filemtime($rateLimitFile)) < 30) {
        redirect_with_status('wait', $returnPath);
    }

    @touch($rateLimitFile);

    $safeEmail = str_replace(["\r", "\n"], '', $email);
    $subjectCore = '[Schilders · ' . $pijnpuntLabels[$pijnpunt] . ']';
    $subjectLabel = $subjectCore . ' ' . $company;
    $subject = $subjectLabel;

    if (function_exists('mb_encode_mimeheader')) {
        $subject = mb_encode_mimeheader($subject, 'UTF-8');
    }

    $utmLines = [
        'UTM source: ' . ($utmSource !== '' ? $utmSource : '-'),
        'UTM medium: ' . ($utmMedium !== '' ? $utmMedium : '-'),
        'UTM campaign: ' . ($utmCampaign !== '' ? $utmCampaign : '-'),
        'UTM content: ' . ($utmContent !== '' ? $utmContent : '-'),
        'UTM term: ' . ($utmTerm !== '' ? $utmTerm : '-'),
        'Lead-id: ' . ($leadRef !== '' ? $leadRef : '-'),
        'Advertentietoestemming: ' . $adsConsent,
    ];

    if ($isProfielcheck) {
        $body = implode("\n", array_merge([
            $subjectLabel,
            '',
            'Formulier: Plek- en Profielcheck',
            'Pijnpunt: ' . $pijnpuntLabels[$pijnpunt] . ' (' . $pijnpunt . ')',
            'Bedrijf: ' . $company,
            'Postcode of plaats: ' . $postcodePlaats,
            'E-mail: ' . $email,
            'Profiel of telefoon: ' . ($profielOfTelefoon !== '' ? $profielOfTelefoon : '-'),
            '',
        ], $utmLines));
    } else {
        $body = implode("\n", array_merge([
            $subjectLabel,
            '',
            'Formulier: Voorstel Digitale Opname',
            'Pijnpunt: ' . $pijnpuntLabels[$pijnpunt] . ' (' . $pijnpunt . ')',
            'Naam: ' . $name,
            'Bedrijf: ' . $company,
            'E-mail: ' . $email,
            'Telefoon: ' . ($phone !== '' ? $phone : '-'),
            '',
            'Welke vraag mis je nu het vaakst bij een aanvraag?:',
            $openVraag !== '' ? $openVraag : '-',
            '',
        ], $utmLines));
    }

    // E11 / HOST-2 / PC-2: lead opslaan vóór mail; zelfde lead_ref maakt geen duplicaat.
    // Opslagfout blokkeert de mail niet; mislukte mail laat de lead niet verdwijnen.
    $adsConfig = schilders_ads_load_config();
    $storedLeadId = null;
    try {
        $storedLeadId = schilders_leads_store_submission($adsConfig, [
            'lead_id' => $leadRef,
            'funnel' => $pijnpunt,
            'form_page' => $returnPath,
            'utm_source' => $utmSource,
            'utm_medium' => $utmMedium,
            'utm_campaign' => $utmCampaign,
            'utm_content' => $utmContent,
            'utm_term' => $utmTerm,
            'ads_consent' => $adsConsent,
            'ads_consent_ts' => $adsConsentTs,
            'click_ts' => $clickTs,
            'gclid' => $gclid,
            'gbraid' => $gbraid,
            'wbraid' => $wbraid,
            'fbclid' => $fbclid,
            'fbc' => $fbc,
            'fbp' => $fbp,
            'email' => $email,
            'phone' => $storePhone,
            'company' => $company,
            'postcode_plaats' => $postcodePlaats,
            'profiel_of_telefoon' => $profielOfTelefoon,
            'sent' => false,
            'revoke_token' => $revokeToken,
        ]);
        if (!is_string($storedLeadId) || $storedLeadId === '') {
            schilders_form_log('store_failed', $pijnpunt, $adsConfig);
            $storedLeadId = null;
        }
    } catch (Throwable $e) {
        // Opslagfout mag de mail niet blokkeren; wel zichtbaar maken (zonder details).
        schilders_form_log('store_failed', $pijnpunt, $adsConfig);
        $storedLeadId = null;
    }

    $sent = contact_send_mail('info@jpwebcreation.nl', $subject, $body, $safeEmail);

    if (!$sent) {
        schilders_form_log('mail_failed', $pijnpunt, $adsConfig);
    } elseif (is_string($storedLeadId) && $storedLeadId !== '') {
        try {
            schilders_leads_mark_sent($adsConfig, $storedLeadId, true);
        } catch (Throwable $e) {
            // sent-markering is secundair; lead blijft staan met sent=false.
        }
    }

    // H4 — bevestigingsmail als niet-actief concept (testversie).
    // Alleen via PHP mail() / Hoasted, nooit Resend. Geen harde reactietermijn.
    // Zet JPWEB_SCHILDERS_AUTOREPLY=1 pas na expliciete OK van Joris.
    if (
        $sent
        && getenv('JPWEB_SCHILDERS_AUTOREPLY') === '1'
        && filter_var($safeEmail, FILTER_VALIDATE_EMAIL)
    ) {
        if ($isProfielcheck) {
            $autoSubject = 'Ik heb je Plek- en Profielcheck ontvangen';
            $autoBody = implode("\n", [
                'Hoi,',
                '',
                'Ik heb je aanvraag voor de gratis Plek- en Profielcheck ontvangen.',
                'Ik controleer je werkgebied en bekijk je Google-bedrijfsprofiel.',
                'Ik stuur je mijn bevindingen per mail naar dit adres.',
                'Je hebt niets besteld.',
                '',
                'Zet info@jpwebcreation.nl in je contacten, dan valt mijn mail minder snel in spam.',
                '',
                'Met vriendelijke groet,',
                'Joris Paardekooper Overman',
                'JP Web Creation',
                '06 21 22 88 84',
            ]);
        } else {
            $autoSubject = 'Ik heb je aanvraag voor Digitale Opname ontvangen';
            $autoBody = implode("\n", [
                'Hoi,',
                '',
                'Ik heb je aanvraag ontvangen.',
                'Ik neem contact met je op via het e-mailadres of telefoonnummer dat je hebt ingevuld.',
                'Ik bespreek kort hoe jij nu opnames doet. Daarna krijg je mijn schriftelijke voorstel met kosten.',
                '',
                'Met vriendelijke groet,',
                'Joris Paardekooper Overman',
                'JP Web Creation',
                '06 21 22 88 84',
            ]);
        }

        if (function_exists('mb_encode_mimeheader')) {
            $autoSubject = mb_encode_mimeheader($autoSubject, 'UTF-8');
        }

        contact_send_mail($safeEmail, $autoSubject, $autoBody, 'info@jpwebcreation.nl');
    }

    if ($sent) {
        store_contact_conversion($returnPath, [
            'pijnpunt' => $pijnpunt,
            'utm' => contact_utm_bag_from_values($utmSource, $utmMedium, $utmCampaign, $utmContent, $utmTerm),
        ]);
        redirect_with_status('success', $returnPath);
    }

    redirect_with_status('error', $returnPath);
}

if (is_installatie_voorbeeld_form()) {
    $name = str_replace(["\r", "\n"], '', clean_input('name', 120));
    $company = clean_input('company', 160);
    $area = clean_input('area', 160);
    $services = contact_selected_services();
    $hasWebsite = clean_input('has_website', 10);
    $currentWebsite = clean_input('current_website', 300);
    $deliveryMethod = clean_input('delivery_method', 20);
    $deliveryContact = clean_input('delivery_contact', 254);
    $phone = clean_input('phone', 40);
    $goal = clean_input('goal', 2000);
    $attachments = contact_collect_assets($errors);

    if (input_length($name) < 2) {
        $errors['name'] = 'Vul je naam in.';
    }

    if (input_length($company) < 2) {
        $errors['company'] = 'Vul de naam van je bedrijf in.';
    }

    if (input_length($area) < 2) {
        $errors['area'] = 'Vul je plaats of werkgebied in.';
    }

    if ($services === []) {
        $errors['services'] = 'Kies minstens één vakgebied.';
    }

    if ($hasWebsite !== 'yes' && $hasWebsite !== 'no') {
        $errors['has_website'] = 'Kies of je al een website hebt.';
    }

    if ($hasWebsite === 'yes') {
        if ($currentWebsite === '' || !filter_var($currentWebsite, FILTER_VALIDATE_URL)) {
            $errors['current_website'] = 'Vul een geldige url in, of kies "Nee, nog geen site".';
        }
    } else {
        $currentWebsite = '';
    }

    if ($deliveryMethod !== 'email' && $deliveryMethod !== 'whatsapp') {
        $errors['delivery_method'] = 'Kies e-mail of WhatsApp.';
    }

    $replyTo = null;

    if ($deliveryMethod === 'email') {
        if (!filter_var($deliveryContact, FILTER_VALIDATE_EMAIL)) {
            $errors['delivery_contact'] = 'Vul een geldig e-mailadres in.';
        } else {
            $replyTo = $deliveryContact;
        }
    } elseif ($deliveryMethod === 'whatsapp') {
        if (!contact_looks_like_phone($deliveryContact)) {
            $errors['delivery_contact'] = 'Vul een geldig 06-nummer in voor WhatsApp.';
        }
    }

    if (!$privacyAccepted) {
        $errors['privacy'] = 'Geef toestemming om je voorbeeld te maken en contact op te nemen.';
    }

    if ($errors !== []) {
        store_contact_state([
            'name' => $name,
            'company' => $company,
            'area' => $area,
            'services' => $services,
            'has_website' => $hasWebsite,
            'current_website' => $currentWebsite,
            'delivery_method' => $deliveryMethod,
            'delivery_contact' => $deliveryContact,
            'phone' => $phone,
            'goal' => $goal,
        ], $errors);
        redirect_with_status('invalid', $returnPath);
    }

    $clientIp = ai_scan_client_ip();

    if (random_int(1, 50) === 1) {
        contact_rate_cleanup(sys_get_temp_dir(), 86400);
    }

    $rateLimitFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash($clientIp);

    if (is_file($rateLimitFile) && (time() - (int) filemtime($rateLimitFile)) < 30) {
        redirect_with_status('wait', $returnPath);
    }

    @touch($rateLimitFile);

    $subjectLabel = 'Voorbeeldaanvraag: ' . $company . ', ' . $area;
    $subject = $subjectLabel;

    if (function_exists('mb_encode_mimeheader')) {
        $subject = mb_encode_mimeheader($subject, 'UTF-8');
    }

    $websiteLine = $hasWebsite === 'yes'
        ? $currentWebsite
        : 'Nee, nog geen site';

    $deliveryLabel = $deliveryMethod === 'whatsapp' ? 'WhatsApp' : 'E-mail';
    $attachmentNames = array_map(static fn(array $file): string => $file['name'], $attachments);

    $body = implode("\n", [
        $subjectLabel,
        '',
        'Naam: ' . $name,
        'Bedrijf: ' . $company,
        'Plaats of werkgebied: ' . $area,
        'Wat doe je?: ' . implode(', ', $services),
        'Huidige website: ' . $websiteLine,
        'Voorbeeld sturen via: ' . $deliveryLabel,
        'Contact voor voorbeeld: ' . $deliveryContact,
        'Telefoon (optioneel): ' . ($phone !== '' ? $phone : '-'),
        'Bijlagen: ' . ($attachmentNames !== [] ? implode(', ', $attachmentNames) : '-'),
        '',
        'Wat moet de website vooral doen?:',
        $goal !== '' ? $goal : '-',
    ]);

    $sent = contact_send_mail('info@jpwebcreation.nl', $subject, $body, $replyTo, $attachments);
    if ($sent) {
        store_contact_conversion($returnPath);
        redirect_with_status('success', $returnPath);
    }

    redirect_with_status('error', $returnPath);
}

$name = str_replace(["\r", "\n"], '', clean_input('name', 120));
$company = clean_input('company', 160);
$email = clean_input('email', 254);
$phone = clean_input('phone', 40);
$message = clean_input('message', 5000);

if (input_length($name) < 2) {
    $errors['name'] = 'Vul je naam in.';
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Vul een geldig e-mailadres in.';
}

if (input_length($message) < 10) {
    $errors['message'] = 'Omschrijf je vraag in minimaal 10 tekens.';
}

if (!$privacyAccepted) {
    $errors['privacy'] = 'Geef toestemming om op je vraag te reageren.';
}

if ($errors !== []) {
    store_contact_state([
        'name' => $name,
        'company' => $company,
        'email' => $email,
        'phone' => $phone,
        'message' => $message,
    ], $errors);
    redirect_with_status('invalid', $returnPath);
}

$clientIp = ai_scan_client_ip();

if (random_int(1, 50) === 1) {
    contact_rate_cleanup(sys_get_temp_dir(), 86400);
}

// IPv6 telt per /64, zodat wisselen van adres binnen hetzelfde netwerk de limiet niet omzeilt.
$rateLimitFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash($clientIp);

if (is_file($rateLimitFile) && (time() - (int) filemtime($rateLimitFile)) < 30) {
    redirect_with_status('wait', $returnPath);
}

@touch($rateLimitFile);

$safeEmail = str_replace(["\r", "\n"], '', $email);
$subjectLabels = [
    '/contact/' => 'Nieuwe aanvraag via de contactpagina (jpwebcreation.nl)',
    '/digitale-opname/' => 'Kennismaking Digitale Opname via jpwebcreation.nl',
    '/website-installatiebedrijf/' => 'Aanvraag via landingspagina installatiebedrijf (jpwebcreation.nl)',
    '/website-vernieuwen/' => 'Aanvraag via pagina website laten maken of vernieuwen (jpwebcreation.nl)',
];
$subjectLabel = $subjectLabels[$returnPath] ?? 'Nieuwe aanvraag via jpwebcreation.nl';
$subject = $subjectLabel;

if (function_exists('mb_encode_mimeheader')) {
    $subject = mb_encode_mimeheader($subject, 'UTF-8');
}

$body = implode("\n", [
    $subjectLabel,
    '',
    'Naam: ' . $name,
    'Bedrijf: ' . ($company !== '' ? $company : '-'),
    'E-mail: ' . $email,
    'Telefoon: ' . ($phone !== '' ? $phone : '-'),
    '',
    'Vraag:',
    $message,
]);

$sent = contact_send_mail('info@jpwebcreation.nl', $subject, $body, $safeEmail);

if ($sent) {
    store_contact_conversion($returnPath);
    redirect_with_status('success', $returnPath);
}

redirect_with_status('error', $returnPath);
