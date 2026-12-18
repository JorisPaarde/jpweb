<?php

declare(strict_types=1);

require_once __DIR__ . '/profielcheck.php';

/** Same URL/domain rules as /profielcheck/, but the field is required here. */
function profielbeheer_valid_website(string $value): bool
{
    return $value !== '' && profielcheck_valid_website($value);
}

/** Optional phone number: digits, spaces, +, - and parentheses only. */
function profielbeheer_valid_phone(string $value): bool
{
    if ($value === '') {
        return true;
    }
    if (strlen($value) > 30 || !preg_match('/^\+?[0-9 ()\-]+$/', $value)) {
        return false;
    }
    $digits = strlen((string) preg_replace('/\D/', '', $value));
    return $digits >= 6 && $digits <= 15;
}

/** No form data is stored: only a timestamp per hashed IP (IPv6 /64). */
function profielbeheer_reserve(string $ip): bool
{
    $path = sys_get_temp_dir() . '/jpweb-profielbeheer-' . ai_scan_ip_hash($ip);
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

/** PHP mail(), like profielcheck_mail; the existing dry-run switch always takes precedence. */
function profielbeheer_mail(array $values): bool
{
    $to = 'info@jpwebcreation.nl';
    $subject = 'Aanmelding Profielbeheer (jpwebcreation.nl)';
    $replyTo = $values['email'];
    $body = implode("\n", [
        'Nieuwe aanmelding via /profielbeheer/.', '',
        'Naam: ' . $values['name'],
        'Bedrijfsnaam: ' . $values['company'],
        'Plaats: ' . $values['place'],
        'Website of Google-profiel: ' . $values['website'],
        'E-mail: ' . $replyTo,
        'Telefoon: ' . ($values['phone'] !== '' ? $values['phone'] : '(niet ingevuld)'), '',
        'Controleer eerst of de branche in dit werkgebied nog vrij is (2 km in Amsterdam, 3 km daarbuiten).',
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
function profielbeheer_submit(array $post, string $ip): array
{
    if (isset($post['hp_bevestig']) && (!is_string($post['hp_bevestig']) || trim($post['hp_bevestig']) !== '')) {
        return ['received' => true, 'values' => [], 'errors' => []];
    }
    $values = ['name' => '', 'company' => '', 'place' => '', 'website' => '', 'email' => '', 'phone' => ''];
    $errors = [];
    $messages = [
        'name' => 'Vul je naam in (maximaal 160 tekens).',
        'company' => 'Vul je bedrijfsnaam in (maximaal 160 tekens).',
        'place' => 'Vul je plaats in (maximaal 160 tekens).',
        'email' => 'Vul een geldig e-mailadres in.',
    ];
    foreach (['name' => 160, 'company' => 160, 'place' => 160, 'email' => 254] as $key => $max) {
        $raw = is_string($post[$key] ?? null) ? trim($post[$key]) : '';
        $values[$key] = ai_scan_clean_input($key, $max, [$key => $raw]);
        $length = function_exists('mb_strlen') ? mb_strlen($raw) : strlen($raw);
        if ($raw === '' || $length > $max || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
            $errors[$key] = $messages[$key];
        }
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = $messages['email'];
    }
    $values['website'] = is_string($post['website'] ?? null) ? trim($post['website']) : '';
    if ((isset($post['website']) && !is_string($post['website']))
        || !profielbeheer_valid_website($values['website'])) {
        $errors['website'] = 'Vul het adres van je website of Google-profiel in, bijvoorbeeld https://mijnbedrijf.nl.';
    }
    $values['phone'] = is_string($post['phone'] ?? null) ? trim($post['phone']) : '';
    if ((isset($post['phone']) && !is_string($post['phone'])) || !profielbeheer_valid_phone($values['phone'])) {
        $errors['phone'] = 'Gebruik alleen cijfers, spaties, + - en haakjes, bijvoorbeeld 06 12 34 56 78.';
    }
    if ($errors !== []) {
        return ['received' => false, 'values' => $values, 'errors' => $errors];
    }
    $status = 503;
    if (!profielbeheer_reserve($ip)) {
        $status = 429;
        $errors['form'] = 'Je hebt net een aanmelding verstuurd. Wacht een halve minuut en probeer het opnieuw.';
    } elseif (!profielbeheer_mail($values)) {
        $errors['form'] = 'Je aanmelding is niet verstuurd. Probeer het later opnieuw of mail me op info@jpwebcreation.nl.';
    }
    return ['received' => $errors === [], 'values' => $values, 'errors' => $errors,
        'status' => $status];
}
