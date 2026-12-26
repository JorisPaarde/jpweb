<?php

declare(strict_types=1);

/**
 * Schildersproductpagina's: 3 pagina's, pijnpunt-slugs, UTM, validatie zonder echte mail.
 */

/**
 * @return list<string>
 */
function schilders_page_paths(): array
{
    return [
        'schilders/index.html',
        'schilders/voor-niets-rijden/index.html',
        'schilders/eigen-aanvragen/index.html',
    ];
}

/**
 * @return array<string, string>
 */
function schilders_expected_paths(): array
{
    return [
        'algemeen' => '/schilders/',
        'voor-niets-rijden' => '/schilders/voor-niets-rijden/',
        'eigen-aanvragen' => '/schilders/eigen-aanvragen/',
    ];
}

/**
 * @return list<string>
 */
function schilders_removed_dirs(): array
{
    return [
        'schilders/google-en-reviews',
        'schilders/meerwerk-vastleggen',
        'schilders/winterwerk',
    ];
}

function schilders_page_html(string $rel): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $rel);
}

function schilders_visible_copy(string $html): string
{
    $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html) ?? $html;
    $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $html) ?? $html;
    $html = preg_replace('/<!--.*?-->/s', ' ', $html) ?? $html;
    $html = preg_replace('/<[^>]+>/', ' ', $html) ?? $html;

    return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * @return array{code:int, body:string, location:?string}
 */
function schilders_contact_post(array $post): array
{
    $root = dirname(__DIR__);
    $host = '127.0.0.1';
    $router = sys_get_temp_dir() . '/jpweb-schilders-router-' . bin2hex(random_bytes(4)) . '.php';
    $rateFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash('127.0.0.1');
    @unlink($rateFile);

    file_put_contents($router, '<?php
        $_SERVER["HTTP_HOST"] = "jpwebcreation.nl";
        require ' . var_export($root . '/contact.php', true) . ';
    ');

    $proc = null;
    $port = 0;
    $stderr = sys_get_temp_dir() . '/jpweb-schilders-stderr-' . bin2hex(random_bytes(4)) . '.log';

    // Poortbotsingen met achtergebleven php -S processen geven anders 500 van een vreemde server.
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $port = random_int(19000, 19999);
        @unlink($stderr);
        $cmd = escapeshellarg(PHP_BINARY)
            . ' -d display_errors=0 -d sendmail_path=/bin/true'
            . ' -S ' . escapeshellarg($host . ':' . $port)
            . ' ' . escapeshellarg($router);
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $stderr, 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, $root);
        assert_true(is_resource($proc), 'php server startte niet');

        $ready = false;
        for ($i = 0; $i < 40; $i++) {
            usleep(50000);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                break;
            }
            $errno = 0;
            $errstr = '';
            $socket = @fsockopen($host, $port, $errno, $errstr, 0.2);
            if (is_resource($socket)) {
                fclose($socket);
                $ready = true;
                break;
            }
        }

        if ($ready) {
            break;
        }

        proc_terminate($proc);
        proc_close($proc);
        $proc = null;
    }

    if ($proc === null || $port === 0) {
        @unlink($router);
        @unlink($stderr);
        throw new RuntimeException('php server werd niet bereikbaar');
    }

    $body = http_build_query($post);
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'Content-Type: application/x-www-form-urlencoded',
                'Content-Length: ' . strlen($body),
                'Host: jpwebcreation.nl',
            ]),
            'content' => $body,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ],
    ]);

    $responseBody = (string) @file_get_contents('http://' . $host . ':' . $port . '/contact.php', false, $context);
    $headers = $http_response_header ?? [];
    $statusLine = $headers[0] ?? '';
    preg_match('/\s(\d{3})\s/', $statusLine, $match);
    $code = isset($match[1]) ? (int) $match[1] : 0;
    $location = null;
    foreach ($headers as $header) {
        if (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, 9));
        }
    }

    proc_terminate($proc);
    proc_close($proc);
    @unlink($router);
    @unlink($rateFile);
    @unlink($stderr);

    return [
        'code' => $code,
        'body' => $responseBody,
        'location' => $location,
    ];
}

/**
 * @return array<string, mixed>
 */
function schilders_valid_post(string $pijnpunt, string $returnTo): array
{
    return [
        'form_type' => 'schilders-voorrang',
        'return_to' => $returnTo,
        'pijnpunt' => $pijnpunt,
        'name' => 'Jan Schilder',
        'company' => 'Schildersbedrijf Jan',
        'email' => 'jan@example.com',
        'phone' => '0621228884',
        'situatie' => 'alleen-ik',
        'offertes_gemaakt' => '4',
        'langs_geweest' => '3',
        'langs_zonder_opdracht' => '2',
        'uren_admin' => '6',
        'hulpmiddel' => 'Excel',
        'kanalen' => ['mond-tot-mond', 'google'],
        'leadkosten' => '120',
        'maanden' => ['nov', 'dec'],
        'open_vraag' => 'Te veel ritten voor kleine klussen.',
        'utm_source' => 'google',
        'utm_medium' => 'cpc',
        'utm_campaign' => 'schilders-kennemerland',
        'utm_content' => $pijnpunt,
        'utm_term' => 'schilder haarlem',
        'privacy' => 'accepted',
        'hp_bevestig' => '',
    ];
}

test('schilders: vervallen pagina\'s zijn verwijderd en .htaccess redirect', static function (): void {
    $root = dirname(__DIR__);
    foreach (schilders_removed_dirs() as $dir) {
        assert_true(!is_dir($root . '/' . $dir), $dir . ' moet weg zijn');
    }

    $htaccess = (string) file_get_contents($root . '/.htaccess');
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/google-en-reviews/\?\$ /schilders/eigen-aanvragen/#', $htaccess),
        'redirect google-en-reviews'
    );
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/meerwerk-vastleggen/\?\$ /schilders/#', $htaccess),
        'redirect meerwerk-vastleggen'
    );
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/winterwerk/\?\$ /schilders/#', $htaccess),
        'redirect winterwerk'
    );
});

test('schilders pagina\'s: alle slugs, noindex, formulier en UTM-velden aanwezig', static function (): void {
    $expected = schilders_expected_paths();
    foreach (schilders_page_paths() as $rel) {
        $html = schilders_page_html($rel);
        assert_true(str_contains($html, 'name="robots" content="noindex, nofollow"'), $rel . ': noindex');
        assert_true(str_contains($html, 'data-form="schilders-voorrang"'), $rel . ': form type');
        assert_true(str_contains($html, 'name="utm_source"'), $rel . ': utm_source');
        assert_true(str_contains($html, 'name="utm_medium"'), $rel . ': utm_medium');
        assert_true(str_contains($html, 'name="utm_campaign"'), $rel . ': utm_campaign');
        assert_true(str_contains($html, 'name="utm_content"'), $rel . ': utm_content');
        assert_true(str_contains($html, 'name="utm_term"'), $rel . ': utm_term');
        assert_true(str_contains($html, 'data-utm="utm_source"'), $rel . ': utm js hook');
        assert_true(!str_contains($html, 'Voor schilders in heel Nederland'), $rel . ': geen doelgroep-eyebrow');
        assert_true(!str_contains($html, 'heel Nederland'), $rel . ': geen heel Nederland');
        assert_true(!str_contains($html, 'Kennemerland'), $rel . ': geen Kennemerland');
        assert_true(!str_contains($html, 'class="eyebrow">'), $rel . ': geen eyebrow');
        assert_true(str_contains($html, 'name="situatie"'), $rel . ': situatie');
        assert_true(str_contains($html, 'name="kanalen[]"'), $rel . ': kanalen');
        assert_true(str_contains($html, 'name="maanden[]"'), $rel . ': maanden');
        assert_true(str_contains($html, 'id="nap-bedrijf"'), $rel . ': nap json-ld');
        assert_true(str_contains($html, 'class="site-header schilders-header"'), $rel . ': compact header');
        assert_true(!str_contains($html, 'id="site-nav"'), $rel . ': geen topmenu');
        assert_true(!str_contains($html, 'class="nav-toggle"'), $rel . ': geen hamburger');
        assert_true(str_contains($html, 'Meld je gratis aan'), $rel . ': cta');
        assert_true(str_contains($html, 'data-two-step="1"'), $rel . ': two-step');
        assert_true(str_contains($html, 'data-schilders-next'), $rel . ': next button');
        assert_true(str_contains($html, 'data-schilders-back'), $rel . ': back button');
        assert_true(str_contains($html, 'Stap 1 van 2'), $rel . ': step 1');
        assert_true(str_contains($html, 'Stap 2 van 2'), $rel . ': step 2');
        assert_true(str_contains($html, 'Verder naar de vijf vragen'), $rel . ': next label');
        assert_true(str_contains($html, '/assets/joris-paardekooper.webp'), $rel . ': portrait');
        assert_true(str_contains($html, 'Joris Paardekooper Overman van JP Web Creation'), $rel . ': portrait alt');
        assert_true(str_contains($html, 'Bernadottelaan 273, 2037 GR Haarlem · KvK 90397320'), $rel . ': kvk line');
        assert_true(str_contains($html, 'Gratis en vrijblijvend. Na je antwoorden reageer ik binnen één werkdag.'), $rel . ': microcopy');
        assert_true(str_contains($html, 'om contact met mij op te nemen'), $rel . ': privacy zonder voorrangslijst');

        $slug = null;
        foreach ($expected as $key => $path) {
            if (str_contains($html, 'name="return_to" value="' . $path . '"')) {
                $slug = $key;
                break;
            }
        }
        assert_true($slug !== null, $rel . ': return_to');
        assert_true(str_contains($html, 'name="pijnpunt" value="' . $slug . '"'), $rel . ': pijnpunt');
        assert_true(str_contains($html, 'canonical" href="https://jpwebcreation.nl' . $expected[$slug] . '"'), $rel . ': canonical');

        if ($slug === 'algemeen') {
            assert_true(str_contains($html, 'Bekijk Profielbeheer'), $rel . ': productkaart 1');
            assert_true(str_contains($html, 'Bekijk Digitale Opname'), $rel . ': productkaart 2');
            assert_true(!str_contains($html, 'Voorbeeld, geen echte klant'), $rel . ': geen voorbeeld op keuze');
            assert_true(!str_contains($html, '/schilders/google-en-reviews/'), $rel . ': geen oude link');
            assert_true(!str_contains($html, '/schilders/meerwerk-vastleggen/'), $rel . ': geen oude link');
            assert_true(!str_contains($html, '/schilders/winterwerk/'), $rel . ': geen oude link');
        } else {
            assert_true(str_contains($html, 'Voorbeeld, geen echte klant'), $rel . ': voorbeeld label');
        }
    }
});

test('schilders pagina\'s: geen schaarste/jargon in zichtbare tekst', static function (): void {
    foreach (schilders_page_paths() as $rel) {
        $copy = schilders_visible_copy(schilders_page_html($rel));
        foreach (['GEO', 'API', 'pijlers', 'noindex', 'keywords', 'SEO'] as $word) {
            assert_true(
                !preg_match('/\b' . preg_quote($word, '/') . '\b/u', $copy),
                $rel . ' jargon zichtbaar: ' . $word
            );
        }
        foreach (['5 plekken', 'voorrangslijst', '1.400', '300/mnd', 'Begin 2027'] as $needle) {
            assert_true(!str_contains($copy, $needle), $rel . ' schaarste/oude copy: ' . $needle);
        }
        assert_true(!preg_match('/\bwij\b/iu', $copy), $rel . ': wij');
        assert_true(!preg_match('/\bwe\b/iu', $copy), $rel . ': we');
        assert_true(!preg_match('/\bons\b/iu', $copy), $rel . ': ons');
        assert_true(!preg_match('/\bonze\b/iu', $copy), $rel . ': onze');
    }
});

test('contact.php: schilders-onderwerpen en toegestane paden', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, '[Voorrangslijst Schilders]'), 'algemeen subject');
    assert_true(str_contains($src, '[Voorrangslijst Schilders · '), 'pijnpunt subject prefix');
    assert_true(str_contains($src, "'Profielbeheer'"), 'label profielbeheer');
    assert_true(str_contains($src, "'Digitale Opname'"), 'label digitale opname');
    foreach (array_keys(schilders_expected_paths()) as $slug) {
        if ($slug === 'algemeen') {
            continue;
        }
        assert_true(str_contains($src, "'/schilders/" . $slug . "/'"), 'pad ' . $slug);
    }
    assert_true(!str_contains($src, 'meerwerk-vastleggen'), 'geen meerwerk pad');
    assert_true(!str_contains($src, 'winterwerk'), 'geen winterwerk pad');
    assert_true(!str_contains($src, 'google-en-reviews'), 'geen google-en-reviews pad');
    assert_true(str_contains($src, 'utm_source'), 'utm in mail body');
    assert_true(str_contains($src, 'schilders_voorrang_aanmelding') === false, 'ga4 event blijft in js');
    assert_true(str_contains($src, 'Geef toestemming om contact met je op te nemen.'), 'privacy fout zonder voorrangslijst');
});

test('script.js: UTM-invulling, GA4 en bevestiging zonder voorrangslijst', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'fillSchildersUtmFields'), 'utm helper');
    assert_true(str_contains($js, 'schilders_voorrang_aanmelding'), 'ga4 event');
    assert_true(str_contains($js, 'schilders_voorrang_stap2'), 'ga4 step2 event');
    assert_true(str_contains($js, 'data-schilders-next'), 'two-step next');
    assert_true(str_contains($js, 'validateSchildersStep1'), 'step1 validation');
    assert_true(str_contains($js, 'pijnpunt:'), 'pijnpunt parameter');
    assert_true(
        str_contains($js, 'Ik heb je aanmelding ontvangen. Ik bekijk je antwoorden en reageer binnen één werkdag.'),
        'bevestigingstekst'
    );
    assert_true(!str_contains($js, 'Je staat op de voorrangslijst.'), 'geen voorrangslijst in bevestiging');
    assert_true(
        str_contains($js, 'Geef toestemming om contact met je op te nemen.'),
        'privacy fout schilders'
    );
});

test('schilders formulier: ongeldige inzending geeft invalid', static function (): void {
    $result = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/voor-niets-rijden/',
        'pijnpunt' => 'voor-niets-rijden',
        'name' => 'A',
        'company' => '',
        'email' => 'geen-mail',
        'privacy' => '',
        'hp_bevestig' => '',
    ]);

    assert_same(303, $result['code'], 'moet redirecten');
    assert_true(
        is_string($result['location'])
        && str_contains($result['location'], '/schilders/voor-niets-rijden/?contact=invalid'),
        'invalid redirect: ' . (string) $result['location']
    );
});

test('schilders formulier: geldige inzending per pijnpunt-slug', static function (): void {
    foreach (schilders_expected_paths() as $slug => $path) {
        $result = schilders_contact_post(schilders_valid_post($slug, $path));
        assert_same(303, $result['code'], $slug . ' moet redirecten');
        assert_true(
            is_string($result['location'])
            && (
                str_contains($result['location'], $path . '?contact=success')
                || str_contains($result['location'], $path . '?contact=error')
                || str_contains($result['location'], $path . '?contact=wait')
            ),
            $slug . ' statusredirect: ' . (string) $result['location']
        );
        assert_true(!str_contains($result['body'], 'Fatal error'), $slug . ': geen fatale fout');
        assert_true(!str_contains($result['body'], 'Warning:'), $slug . ': geen warning');
    }
});

test('schilders formulier: honeypot krijgt received op pijnpuntpagina', static function (): void {
    $post = schilders_valid_post('eigen-aanvragen', '/schilders/eigen-aanvragen/');
    $post['hp_bevestig'] = 'ingevuld-door-bot';
    $result = schilders_contact_post($post);

    assert_true(
        is_string($result['location'])
        && str_contains($result['location'], '/schilders/eigen-aanvragen/?contact=received'),
        'honeypot redirect: ' . (string) $result['location']
    );
});
