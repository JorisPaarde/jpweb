<?php

declare(strict_types=1);

/**
 * Branded korte links: /s/<slug> -> 302 naar een allowlisted doel met UTM's.
 * Leest/schrijft hetzelfde formaat als weekboard (korte-links.json: {versie, bijgewerkt, links: {slug: ...}}).
 * Telt alleen menselijke GET-opens. Geen cookies, geen IP, geen PII.
 */

date_default_timezone_set('Europe/Amsterdam');

const S_BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|linkedinbot|whatsapp|telegrambot|slackbot|curl|wget|python|headless|lighthouse|preview|pingdom|uptime/i';

function s_not_found(): never
{
    http_response_code(404);
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Niet gevonden';
    exit;
}

function s_target_allowed(string $url): bool
{
    $parts = parse_url($url);
    if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
        return false;
    }
    if (preg_match('/[\x00-\x20]/', $url) || str_contains($url, '\\')) {
        return false;
    }
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';
    if ($path === '' || $path[0] !== '/') {
        return false;
    }
    return $host === 'jpwebcreation.nl'
        || (bool) preg_match('/^[a-z0-9-]+\.voorbeeld\.jpwebcreation\.nl$/', $host);
}

function s_add_utm(string $url, array $utm): string
{
    $fragment = '';
    if (($pos = strpos($url, '#')) !== false) {
        $fragment = substr($url, $pos);
        $url = substr($url, 0, $pos);
    }
    $query = '';
    if (($pos = strpos($url, '?')) !== false) {
        $query = substr($url, $pos + 1);
        $url = substr($url, 0, $pos);
    }
    parse_str($query, $existing);
    foreach ($utm as $key => $value) {
        if ($value !== '' && !isset($existing[$key])) {
            $query .= ($query === '' ? '' : '&') . $key . '=' . rawurlencode($value);
        }
    }
    return $url . ($query === '' ? '' : '?' . $query) . $fragment;
}

function s_is_human(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        return false;
    }
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    return $ua !== '' && !preg_match(S_BOT_PATTERN, $ua);
}

function s_count_open(string $file, string $slug): void
{
    $lockFile = dirname($file) . '/korte-links.lock';
    $lf = @fopen($lockFile, 'c+');
    if ($lf === false) {
        return;
    }
    try {
        if (!flock($lf, LOCK_EX)) {
            return;
        }
        $raw = @file_get_contents($file);
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data) || !isset($data['links'][$slug]) || !is_array($data['links'][$slug])) {
            return;
        }
        $day = date('Y-m-d');
        $data['links'][$slug]['opens'] = (int) ($data['links'][$slug]['opens'] ?? 0) + 1;
        $perDay = is_array($data['links'][$slug]['opens_per_dag'] ?? null) ? $data['links'][$slug]['opens_per_dag'] : [];
        $perDay[$day] = (int) ($perDay[$day] ?? 0) + 1;
        ksort($perDay);
        if (count($perDay) > 90) {
            $perDay = array_slice($perDay, -90, null, true);
        }
        $data['links'][$slug]['opens_per_dag'] = $perDay;
        $data['bijgewerkt'] = date('Y-m-d\TH:i:s');
        $tmp = $file . '.tmp.' . getmypid();
        if (file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $file);
        }
    } finally {
        flock($lf, LOCK_UN);
        fclose($lf);
    }
}

$slug = strtolower((string) ($_GET['slug'] ?? ''));
if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,40}$/', $slug)) {
    s_not_found();
}

$dir = getenv('WEEKBOARD_DATA_DIR') ?: '/home/jpwebcreation/weekboard-data';
$file = rtrim($dir, '/') . '/korte-links.json';
$raw = is_file($file) ? @file_get_contents($file) : false;
$decoded = $raw !== false ? json_decode($raw, true) : null;
$entry = is_array($decoded) && isset($decoded['links'][$slug]) && is_array($decoded['links'][$slug])
    ? $decoded['links'][$slug]
    : null;
$doel = $entry !== null ? (string) ($entry['doel'] ?? '') : '';
if ($doel === '' || !s_target_allowed($doel)) {
    s_not_found();
}

if (s_is_human()) {
    s_count_open($file, $slug);
}

$utm = [];
foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $key) {
    $utm[$key] = (string) ($entry[$key] ?? '');
}
$target = s_add_utm($doel, $utm);

http_response_code(302);
header('Location: ' . $target);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
exit;
