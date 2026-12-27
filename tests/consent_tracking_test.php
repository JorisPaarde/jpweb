<?php

declare(strict_types=1);

/**
 * GTM + cookiekeuze op PHP-pagina's, honeypot-status en kaart na toestemming.
 * Included from tests/run.php.
 */

require_once dirname(__DIR__) . '/lib/consent.php';

function consent_test_src(string $rel): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $rel);
}

function consent_test_squash(string $s): string
{
    return (string) preg_replace('/\s+/', ' ', trim($s));
}

test('contact: honeypot krijgt status received, geen success', static function (): void {
    $src = consent_test_src('contact.php');
    $honeypot = strpos($src, "clean_input('website', 200) !== ''");
    assert_true($honeypot !== false, 'honeypot gevonden');
    $next = substr($src, (int) $honeypot, 200);
    assert_true(str_contains($next, "redirect_with_status('received', \$returnPath)"), 'honeypot moet naar received');
    // Drie mail-paden: schilders, installatie-voorbeeld én algemeen contactformulier.
    assert_same(3, substr_count($src, 'store_contact_conversion($returnPath'), 'claim alleen na echte mail');
    assert_same(3, substr_count($src, "redirect_with_status('success'"), 'success alleen na mail()');
    assert_true(str_contains($src, "redirect_with_status('error'"), 'foutpad blijft');
});

test('consent.js: conversie alleen bij ?contact=success en niet op ingelogde pagina\'s', static function (): void {
    $js = consent_test_src('consent.js');
    assert_true(str_contains($js, 'get("contact") !== "success"') || str_contains($js, 'get("contact") === "success"'), 'event alleen op success');
    assert_true(!str_contains($js, 'get("contact") === "received"'), 'received telt niet mee');
    assert_true(str_contains($js, 'action=conversion'), 'one-time conversieclaim');
    assert_true(str_contains($js, 'hasMeasurementConsent'), 'meten of advertenties');
    assert_true(str_contains($js, 'pendingConversion'), 'uitgestelde toestemming');
    assert_true(str_contains($js, 'fetchConversionClaim'), 'claim fetch met retry');
    assert_true(str_contains($js, 'retryable'), 'technische fout blijft retrybaar');
    assert_true(str_contains($js, 'scheduleClaimRetry'), 'latere poging na fout');
    assert_true(str_contains($js, 'jpwc_contact_success:" + claimId'), 'dedupe per claim-id');
    assert_true(str_contains($js, 'utmFromPayload'), 'UTM uit claim');
    assert_true(str_contains($js, 'jpwc_schilders_utm'), 'UTM-sessie na toestemming');
    assert_true(str_contains($js, 'clearSchildersUtmStorage'), 'URG6-2 UTM wissen zonder meettoestemming');
    assert_true(str_contains($js, 'removeItem(SCHILDERS_UTM_STORAGE)'), 'URG6-2 sessionStorage remove');
    assert_true(str_contains($js, 'data-no-conversion-events'), 'vlag voor ingelogde pagina\'s');
    assert_true(str_contains($js, 'event: "consent_update"'), 'consent_update blijft');
    assert_true(str_contains($js, 'event: "contact_form_success"'), 'contact_form_success blijft');
    assert_true(str_contains($js, 'event: "phone_click"'), 'phone_click blijft');
});

test('contact.php: conversieclaim endpoint zonder persoonsgegevens', static function (): void {
    $src = consent_test_src('contact.php');
    assert_true(str_contains($src, "(\$_GET['action'] ?? '') === 'conversion'"), 'GET action=conversion');
    assert_true(str_contains($src, 'store_contact_conversion'), 'bewijs na echte mail');
    assert_true(str_contains($src, 'send_contact_conversion'), 'claim endpoint');
    assert_true(str_contains($src, 'CONTACT_CONVERSION_TTL'), 'ttl');
    assert_true(str_contains($src, "'complete'"), 'complete wist bewijs');
    assert_true(str_contains($src, 'contact_utm_bag_from_values'), 'utm validatie');
    assert_true(str_contains($src, "'id' => \$id"), 'uniek claim-id');
    // Honeypot mag geen conversiebewijs zetten.
    $hp = strpos($src, "clean_input('website', 200) !== ''");
    assert_true($hp !== false, 'honeypot');
    $slice = substr($src, (int) $hp, 260);
    assert_true(str_contains($slice, "redirect_with_status('received'"), 'honeypot → received');
    assert_true(!str_contains($slice, 'store_contact_conversion'), 'honeypot zonder claim');
});

test('privacyverklaring: Meta advertentiemeting in definitieve ik-vorm', static function (): void {
    $html = consent_test_src('privacyverklaring/index.html');
    $flat = consent_test_squash($html);
    assert_true(str_contains($flat, 'Meta (Facebook en Instagram)'), 'noemt Meta');
    assert_true(!str_contains($flat, 'als ik daarvoor een pixel gebruik'), 'geen tijdelijke pixelzin');
    assert_true(!str_contains($flat, 'zodra die meting is ingericht'), 'geen tijdelijke inrichtzin');
    assert_true(str_contains($flat, 'Bij akkoord voor advertenties verwerkt Meta'), 'definitieve delen-tekst');
    assert_true(str_contains($flat, 'Met Google Ads en Meta (Facebook en Instagram) meet ik'), 'definitieve advertentietekst');
});

test('consent: PHP-fragment is gelijk aan het statische fragment op de homepage', static function (): void {
    ob_start();
    jpwc_consent_head();
    $php = (string) ob_get_clean();
    $html = consent_test_src('index.html');
    $start = strpos($html, '<script>' . "\n" . '      window.dataLayer');
    $end = strpos($html, '<!-- End Google Tag Manager -->');
    assert_true($start !== false && $end !== false, 'fragment in index.html gevonden');
    $static = substr($html, (int) $start, (int) $end - (int) $start + strlen('<!-- End Google Tag Manager -->'));
    assert_true(str_contains(consent_test_squash($php), consent_test_squash($static)), 'zelfde default, restore en GTM');
    $default = strpos($php, "gtag('consent', 'default'");
    $update = strpos($php, "gtag('consent', 'update'");
    $gtm = strpos($php, "event:'gtm.js'");
    assert_true($default !== false && $update !== false && $gtm !== false && $default < $update && $update < $gtm, 'volgorde default, update, gtm.js');
    ob_start();
    jpwc_consent_noscript();
    assert_true(str_contains((string) ob_get_clean(), 'ns.html?id=GTM-WQ8RDBNK'), 'noscript');
});

test('consent: GTM op publieke PHP-pagina\'s, niet op app, admin en token-pagina\'s', static function (): void {
    foreach (['login/index.php', 'login/vergeten/index.php', 'ai-scan/index.php'] as $rel) {
        $src = consent_test_src($rel);
        assert_true(substr_count($src, 'jpwc_consent_head()') === substr_count($src, '<head>'), $rel . ': head');
        assert_true(substr_count($src, 'jpwc_consent_noscript()') === substr_count($src, '<head>'), $rel . ': noscript');
        assert_true(str_contains($src, 'jpwc_consent_html_attr(true)'), $rel . ': geen conversie-events');
    }
    foreach ([
        'app/layout.php', 'app/confirm-email.php', 'dashboard/index.php', 'admin/scans.php', 'admin/tier.php',
        'admin/blokkade.php', 'ai-scan.php', 'ai-scan/wachtwoord/index.php', 'wie-ik-ben/index.php',
    ] as $rel) {
        $src = consent_test_src($rel);
        assert_true(!str_contains($src, 'GTM-') && !str_contains($src, 'jpwc_consent_head'), $rel . ': geen GTM');
    }
    foreach (['ai-scan.php', 'ai-scan/wachtwoord/index.php', 'app/confirm-email.php'] as $rel) {
        assert_true(str_contains(consent_test_src($rel), "header('Referrer-Policy: no-referrer');"), $rel . ': token niet als referrer');
    }
});

test('contact: Google Maps pas na klik of toestemming', static function (): void {
    $html = consent_test_src('contact/index.html');
    assert_true(preg_match('~<iframe[^>]+google\\.com/maps~', $html) !== 1, 'geen kaart-iframe in de HTML');
    assert_true(str_contains($html, 'data-map-src="https://www.google.com/maps?cid=10877726827564355710&amp;output=embed"'), 'kaartbron');
    assert_true(str_contains($html, 'data-map-load>Kaart tonen</button>'), 'knop');
});
