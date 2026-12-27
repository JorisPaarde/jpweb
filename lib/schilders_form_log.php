<?php

declare(strict_types=1);

/**
 * Formulierfoutlog voor de schilders-funnels (include-veilig, geen side effects bij include).
 *
 * Schrijft één regel per fout, zonder persoonsgegevens:
 *   <tijd> schilders form error <code> funnel=<pijnpunt>
 * Een logfout mag het formulier nooit breken: alles wordt afgevangen.
 *
 * Productie: /home/jpwebcreation/private/schilders-form.log (naast schilders-leads).
 * Test:     /home/jpwebcreation/private/test/schilders-form.log (naast test/schilders-leads).
 */

const SCHILDERS_FORM_LOG_FILE = 'schilders-form.log';
const SCHILDERS_FORM_LOG_CODES = ['mail_failed', 'store_failed'];
const SCHILDERS_FORM_LOG_FUNNELS = ['eigen-aanvragen', 'voor-niets-rijden'];

/**
 * Kandidaat-paden in volgorde van voorkeur:
 * 1. naast de leads-map (dirname(leads-map)/schilders-form.log)
 * 2. fallback: binnen de leads-map zelf (map is al 700 en schrijfbaar voor de store)
 *
 * @param array<string, mixed> $config
 * @return list<string>
 */
function schilders_form_log_candidates(array $config): array
{
    $dir = rtrim((string) ($config['leads_dir'] ?? ''), '/');
    if ($dir === '') {
        return [];
    }

    return [
        dirname($dir) . '/' . SCHILDERS_FORM_LOG_FILE,
        $dir . '/' . SCHILDERS_FORM_LOG_FILE,
    ];
}

function schilders_form_log_line(string $code, string $funnel, ?DateTimeImmutable $now = null): ?string
{
    if (!in_array($code, SCHILDERS_FORM_LOG_CODES, true)) {
        return null;
    }
    if (!in_array($funnel, SCHILDERS_FORM_LOG_FUNNELS, true)) {
        $funnel = 'unknown';
    }
    $now ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam'));

    return $now->format('c') . ' schilders form error ' . $code . ' funnel=' . $funnel . "\n";
}

/**
 * Schrijf één foutregel. Geeft true bij succes, false bij elke fout; gooit nooit.
 * Het logbestand krijgt mode 600; mappen worden niet aangemaakt of aangepast.
 *
 * @param array<string, mixed>|null $config leads-config; null = schilders_ads_load_config()
 */
function schilders_form_log(string $code, string $funnel, ?array $config = null): bool
{
    try {
        $line = schilders_form_log_line($code, $funnel);
        if ($line === null) {
            return false;
        }
        if ($config === null) {
            if (!function_exists('schilders_ads_load_config')) {
                return false;
            }
            $config = schilders_ads_load_config();
        }

        foreach (schilders_form_log_candidates($config) as $path) {
            if (is_link($path) || (file_exists($path) && !is_file($path))) {
                continue;
            }
            if (!is_dir(dirname($path)) || !is_writable(dirname($path))) {
                continue;
            }
            $old = umask(0077);
            try {
                $written = @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
            } finally {
                umask($old);
            }
            if ($written === false) {
                continue;
            }
            @chmod($path, 0600);

            return true;
        }
    } catch (Throwable $e) {
        // Bewust stil: logging mag het formulier nooit breken.
    }

    return false;
}
