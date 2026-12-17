<?php

declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/normalize.php';

/** Validate an optional public domain URL without fetching or rewriting it. */
function profielcheck_valid_website(string $value): bool
{
    if ($value === '') {
        return true;
    }
    if (strlen($value) > 2048
        || preg_match('/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\x27()*+,;=%]/', $value)
        || preg_match('/%(?![0-9a-f]{2})|%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $value)) {
        return false;
    }
    $url = preg_match('~^https?://~i', $value) ? $value : 'https://' . $value;
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $host = $parts['host'] ?? '';
    return strlen($host) <= 253 && (bool) preg_match(
        '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/i',
        $host
    );
}

/** No form data is stored: only a timestamp per hashed IP (IPv6 /64). */
function profielcheck_reserve(string $ip): bool
{
    $path = sys_get_temp_dir() . '/jpweb-profielcheck-' . ai_scan_ip_hash($ip);
    $file = @fopen($path, 'c+');
    if ($file === false) {
        return false;
    }
    @chmod($path, 0600);
    try {
        if (!flock($file, LOCK_EX)) {
            return false;
        }
        $last = (int) stream_get_contents($file);
        if (time() - $last < 30) {
            return false;
        }
        rewind($file);
        return ftruncate($file, 0) && fwrite($file, (string) time()) !== false && fflush($file);
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}

/** PHP mail(), like contact.php; the existing dry-run switch always takes precedence. */
function profielcheck_mail(array $values): bool
{
    $to = 'info@jpwebcreation.nl';
    $subject = 'Aanvraag gratis vindbaarheidsrapport (jpwebcreation.nl)';
    $replyTo = $values['email'];
    $body = implode("\n", [
        'Nieuwe aanvraag via /profielcheck/.', '',
        'Bedrijfsnaam: ' . $values['company'],
        'Plaats: ' . $values['place'],
        'Website: ' . (($values['website'] ?? '') !== '' ? $values['website'] : '(niet ingevuld)'),
        'E-mail: ' . $replyTo, '',
        'Het rapport wordt later door Joris gemaakt en verstuurd.',
    ]);
    $headers = [
        'MIME-Version: 1.0',
        'From: JP Web Creation website <info@jpwebcreation.nl>',
        'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo),
        'Content-Type: text/plain; charset=UTF-8',
    ];
    if (getenv('JPWEB_AI_SCAN_MAIL_DRY_RUN') === '1') {
        $log = getenv('JPWEB_AI_SCAN_MAIL_LOG');
        if (is_string($log) && $log !== '') {
            return file_put_contents($log, json_encode([
                'to' => $to, 'reply_to' => $replyTo, 'subject' => $subject,
                'body' => $body, 'headers' => $headers,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX) !== false;
        }
        return true;
    }
    return mail($to, $subject, $body, implode("\r\n", $headers));
}

/** Inline errors preserve values without sessions, URLs, analytics or browser storage. */
function profielcheck_submit(array $post, string $ip): array
{
    if (isset($post['hp_bevestig']) && (!is_string($post['hp_bevestig']) || trim($post['hp_bevestig']) !== '')) {
        return ['received' => true, 'values' => [], 'errors' => []];
    }
    $values = ['company' => '', 'place' => '', 'website' => '', 'email' => ''];
    $errors = [];
    foreach (['company' => 160, 'place' => 160, 'email' => 254] as $key => $max) {
        $raw = is_string($post[$key] ?? null) ? trim($post[$key]) : '';
        $values[$key] = ai_scan_clean_input($key, $max, [$key => $raw]);
        $length = function_exists('mb_strlen') ? mb_strlen($raw) : strlen($raw);
        if ($raw === '' || $length > $max || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
            $errors[$key] = match ($key) {
                'company' => 'Vul je bedrijfsnaam in (maximaal 160 tekens).',
                'place' => 'Vul je plaats in (maximaal 160 tekens).',
                'email' => 'Vul een geldig e-mailadres in.',
            };
        }
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Vul een geldig e-mailadres in.';
    }
    $values['website'] = is_string($post['website'] ?? null) ? trim($post['website']) : '';
    if ((isset($post['website']) && !is_string($post['website']))
        || !profielcheck_valid_website($values['website'])) {
        $errors['website'] = 'Vul een geldig websiteadres in, bijvoorbeeld https://mijnbedrijf.nl.';
    }
    if ($errors !== []) {
        return ['received' => false, 'values' => $values, 'errors' => $errors];
    }
    $status = 503;
    if (!profielcheck_reserve($ip)) {
        $status = 429;
        $errors['form'] = 'Je hebt net een aanvraag verstuurd. Wacht een halve minuut en probeer het opnieuw.';
    } elseif (!profielcheck_mail($values)) {
        $errors['form'] = 'Je aanvraag is niet verstuurd. Probeer het later opnieuw of mail me op info@jpwebcreation.nl.';
    }
    return ['received' => $errors === [], 'values' => $values, 'errors' => $errors,
        'status' => $status];
}
