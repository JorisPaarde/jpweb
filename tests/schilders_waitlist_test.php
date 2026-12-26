<?php

declare(strict_types=1);

/**
 * Voorrangslijst schilders: pagina-copy, formulierroute en validatie zonder echte mail.
 */

function schilders_page_html(): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/schilders/index.html');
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
    $port = random_int(18100, 18900);
    $router = sys_get_temp_dir() . '/jpweb-schilders-router-' . bin2hex(random_bytes(4)) . '.php';
    $rateFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash('127.0.0.1');
    @unlink($rateFile);

    // Built-in server uses the request Host; contact.php only accepts production/test hosts.
    file_put_contents($router, '<?php
        $_SERVER["HTTP_HOST"] = "jpwebcreation.nl";
        require ' . var_export($root . '/contact.php', true) . ';
    ');

    $cmd = escapeshellarg(PHP_BINARY)
        . ' -d display_errors=0 -d sendmail_path=/bin/true'
        . ' -S ' . escapeshellarg($host . ':' . $port)
        . ' ' . escapeshellarg($router);
    $descriptors = [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', '/dev/null', 'w'],
        2 => ['file', '/dev/null', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $root);
    assert_true(is_resource($proc), 'php server startte niet');

    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        usleep(50000);
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, 0.2);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
    }

    if (!$ready) {
        proc_terminate($proc);
        proc_close($proc);
        @unlink($router);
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

    return [
        'code' => $code,
        'body' => $responseBody,
        'location' => $location,
    ];
}

test('schilders pagina: slug, noindex en formulier aanwezig', static function (): void {
    $html = schilders_page_html();
    assert_true(str_contains($html, 'canonical" href="https://jpwebcreation.nl/schilders/"'), 'canonical');
    assert_true(str_contains($html, 'name="robots" content="noindex, nofollow"'), 'noindex');
    assert_true(str_contains($html, 'data-form="schilders-voorrang"'), 'form type');
    assert_true(str_contains($html, 'name="return_to" value="/schilders/"'), 'return_to');
    assert_true(str_contains($html, 'Zet mij op de voorrangslijst'), 'cta');
    assert_true(str_contains($html, 'data-open-waitlist'), 'open trigger');
});

test('schilders pagina: geen wij/we/ons/onze en geen jargon in zichtbare tekst', static function (): void {
    $copy = schilders_visible_copy(schilders_page_html());
    foreach (['SEO', 'GEO', 'API', 'pijlers', 'noindex', 'keywords'] as $word) {
        assert_true(
            !preg_match('/\b' . preg_quote($word, '/') . '\b/u', $copy),
            'jargon zichtbaar: ' . $word
        );
    }

    assert_true(!preg_match('/\bwij\b/iu', $copy), 'wij in copy');
    assert_true(!preg_match('/\bwe\b/iu', $copy), 'we in copy');
    assert_true(!preg_match('/\bons\b/iu', $copy), 'ons in copy');
    assert_true(!preg_match('/\bonze\b/iu', $copy), 'onze in copy');
});

test('contact.php: schilders-voorrang heeft subject [Voorrangslijst Schilders]', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, "'/schilders/'"), 'return path toegestaan');
    assert_true(str_contains($src, 'schilders-voorrang'), 'form type');
    assert_true(str_contains($src, '[Voorrangslijst Schilders]'), 'mail subject');
    assert_true(str_contains($src, 'is_schilders_voorrang_form'), 'handler');
});

test('schilders formulier: ongeldige inzending geeft invalid zonder mailfout aan bezoeker', static function (): void {
    $result = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/',
        'name' => 'A',
        'company' => '',
        'email' => 'geen-mail',
        'privacy' => '',
        'hp_bevestig' => '',
    ]);

    assert_same(303, $result['code'], 'moet redirecten');
    assert_true(
        is_string($result['location']) && str_contains($result['location'], '/schilders/?contact=invalid'),
        'invalid redirect: ' . (string) $result['location']
    );
});

test('schilders formulier: geldige inzending redirect naar success of error, nooit raw PHP', static function (): void {
    $result = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/',
        'name' => 'Jan Schilder',
        'company' => 'Schildersbedrijf Jan',
        'email' => 'jan@example.com',
        'phone' => '0621228884',
        'situatie' => 'zzp',
        'uitkomst' => 'vollere-agenda',
        'obstakel' => 'geen-tijd',
        'budget' => 'rond-79',
        'open_vraag' => 'Te veel heen en weer voor kleine klussen.',
        'privacy' => 'accepted',
        'hp_bevestig' => '',
    ]);

    assert_same(303, $result['code'], 'moet redirecten');
    assert_true(
        is_string($result['location'])
        && (
            str_contains($result['location'], '/schilders/?contact=success')
            || str_contains($result['location'], '/schilders/?contact=error')
            || str_contains($result['location'], '/schilders/?contact=wait')
        ),
        'verwachte statusredirect: ' . (string) $result['location']
    );
    assert_true(!str_contains($result['body'], 'Fatal error'), 'geen fatale fout');
    assert_true(!str_contains($result['body'], 'Warning:'), 'geen warning naar bezoeker');
});

test('schilders formulier: honeypot krijgt received', static function (): void {
    $result = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/',
        'name' => 'Bot',
        'company' => 'Bot BV',
        'email' => 'bot@example.com',
        'situatie' => 'zzp',
        'uitkomst' => 'vollere-agenda',
        'obstakel' => 'geen-tijd',
        'budget' => 'rond-79',
        'privacy' => 'accepted',
        'hp_bevestig' => 'ingevuld-door-bot',
    ]);

    assert_true(
        is_string($result['location']) && str_contains($result['location'], '/schilders/?contact=received'),
        'honeypot redirect: ' . (string) $result['location']
    );
});
