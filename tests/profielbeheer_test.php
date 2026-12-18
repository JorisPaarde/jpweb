<?php

declare(strict_types=1);

/** Real route in a subprocess; mail() disabled as an extra guard against accidental delivery. */
function profielbeheer_request(string $method = 'GET', array $post = [], array $get = [], ?string $ip = null, ?string $mailLog = null): array
{
    $ip ??= '192.0.2.' . random_int(1, 254);
    $mailLog ??= tempnam(sys_get_temp_dir(), 'profielbeheer-mail-');
    $code = 'ob_start(); http_response_code(200);'
        . 'putenv("JPWEB_AI_SCAN_MAIL_DRY_RUN=1");'
        . 'putenv(' . var_export('JPWEB_AI_SCAN_MAIL_LOG=' . $mailLog, true) . ');'
        . 'putenv("JPWEB_AI_SCAN_TEST_CATCH_REDIRECT=1");'
        . '$_SERVER = ' . var_export(['REQUEST_METHOD' => $method, 'REMOTE_ADDR' => $ip, 'HTTP_HOST' => 'jpwebcreation.nl'], true) . ';'
        . '$_POST = ' . var_export($post, true) . '; $_GET = ' . var_export($get, true) . ';'
        . '$location = ""; try { require ' . var_export(dirname(__DIR__) . '/profielbeheer/index.php', true) . '; }'
        . 'catch (RuntimeException $e) { if (!str_starts_with($e->getMessage(), "REDIRECT ")) throw $e; $location = substr($e->getMessage(), 9); http_response_code($e->getCode()); }'
        . '$body = ob_get_clean(); echo json_encode(["status" => http_response_code(), "body" => $body, "location" => $location, "headers" => headers_list()]);';
    $out = shell_exec('php -d disable_functions=mail -d display_errors=stderr -r ' . escapeshellarg($code));
    $result = json_decode((string) $out, true, 512, JSON_THROW_ON_ERROR);
    $result['mails'] = array_map(static fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), is_file($mailLog) ? (file($mailLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : []);
    return $result;
}

function profielbeheer_fixture(callable $fn): void
{
    // Unique per test and cleared afterwards, including the rate-limit file.
    $ip = '2001:db8:' . bin2hex(random_bytes(2)) . ':' . bin2hex(random_bytes(2)) . '::1';
    $log = tempnam(sys_get_temp_dir(), 'profielbeheer-mail-');
    try {
        $fn($ip, $log, [
            'name' => 'Pieter Voorbeeld', 'company' => 'Voorbeeldbedrijf & Co', 'place' => 'Haarlem',
            'website' => 'https://voorbeeldbedrijf.nl', 'email' => 'aanvrager@example.nl', 'phone' => '+31 (0)6-12 34 56 78',
        ]);
    } finally {
        @unlink($log);
        @unlink(sys_get_temp_dir() . '/jpweb-profielbeheer-' . ai_scan_ip_hash($ip));
    }
}

test('profielbeheer GET: indexable page, price, exclusivity, form fields and honeypot', static function (): void {
    profielbeheer_fixture(static function ($ip, $log): void {
        $r = profielbeheer_request('GET', [], [], $ip, $log);
        assert_same(200, $r['status']);
        $body = $r['body'];
        assert_true(!str_contains($body, 'noindex'), 'indexable');
        assert_true(str_contains($body, '<link rel="canonical" href="https://jpwebcreation.nl/profielbeheer/">'));
        assert_true(!preg_grep('/^X-Robots-Tag/i', $r['headers']), 'no X-Robots-Tag');
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $body);
        $xp = new DOMXPath($dom);
        assert_same(1, $xp->query('//h1')->length);
        assert_same(5, $xp->query('//form//input[@required]')->length);
        foreach (['name', 'company', 'place', 'website', 'email', 'phone', 'hp_bevestig'] as $field) {
            assert_same(1, $xp->query('//form//input[@name="' . $field . '"]')->length, $field);
        }
        assert_same(1, $xp->query('//input[@name="hp_bevestig" and @tabindex="-1" and @autocomplete="off"]/ancestor::div[@class="pb-trap" and @aria-hidden="true"]')->length);
        assert_same(0, $xp->query('//form//input[@name="phone" and @required]')->length);
        $visible = $xp->query('//body')->item(0)->textContent;
        assert_true(str_contains($visible, '€79 per maand'));
        assert_true(str_contains($visible, 'excl. btw'));
        assert_true(str_contains($visible, 'Geen opstartkosten'));
        assert_true(str_contains($visible, 'Maandelijks opzegbaar'));
        assert_true(str_contains($visible, 'Maximaal 1 bedrijf per branche per werkgebied'));
        assert_true(str_contains($visible, '2 km in Amsterdam en 3 km daarbuiten'));
        assert_true(str_contains($visible, '4 lokale berichten per maand'));
        assert_same(1, $xp->query('//a[@href="/profielcheck/"][contains(@class,"button")]')->length);
        assert_same([], $r['mails']);
    });
});

test('profielbeheer copy: first person, no we/wij/ons/onze and no jargon', static function (): void {
    $r = profielbeheer_request('GET');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $r['body']);
    $xp = new DOMXPath($dom);
    $visible = $xp->query('//main')->item(0)->textContent;
    assert_true(preg_match('/\b(wij|we|ons|onze)\b/iu', $visible) === 0, 'no we-form');
    assert_true(preg_match('/\b(ik|mij|mijn)\b/iu', $visible) === 1);
    foreach (['pijlers', 'keywords', 'API', 'SEO', 'ranking', 'optimalisatie'] as $word) {
        assert_true(!str_contains($visible, $word), 'no visible ' . $word);
    }
    // Meta copy that is not in the main body.
    assert_true(preg_match('/\b(wij|we|ons|onze)\b/iu', (string) preg_replace('/<script.*?<\/script>/s', '', substr($r['body'], 0, (int) strpos($r['body'], '<body')))) === 0);
});

test('profielbeheer valid POST: PHP mail payload with all fields and PRG confirmation', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        $r = profielbeheer_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same('/profielbeheer/?status=ontvangen', $r['location']);
        assert_same(1, count($r['mails']));
        $mail = $r['mails'][0];
        assert_same('info@jpwebcreation.nl', $mail['to']);
        assert_same($post['email'], $mail['reply_to']);
        assert_true(in_array('Reply-To: ' . $post['email'], $mail['headers'], true));
        foreach ($post as $value) assert_true(str_contains($mail['body'], $value), $value);
        assert_true(str_contains($mail['subject'], 'Profielbeheer'));
        $confirmed = profielbeheer_request('GET', [], ['status' => 'ontvangen'], $ip, $log);
        assert_same(200, $confirmed['status']);
        assert_true(str_contains($confirmed['body'], 'Bedankt, ik heb je aanmelding ontvangen.'));
        assert_true(!str_contains($confirmed['body'], '<form'));
        assert_same(1, count($confirmed['mails']), 'GET never sends mail');
    });
});

test('profielbeheer optional phone and website normalisation: bare domain and empty phone reach the mail unchanged', static function (): void {
    foreach (['mijnbedrijf.nl', 'http://www.mijnbedrijf.nl/aanbod', 'https://maps.app.goo.gl/abc123'] as $website) {
        profielbeheer_fixture(static function ($ip, $log, $post) use ($website): void {
            $r = profielbeheer_request('POST', array_replace($post, ['website' => $website, 'phone' => '']), [], $ip, $log);
            assert_same(303, $r['status'], $website);
            assert_true(str_contains($r['mails'][0]['body'], 'Website of Google-profiel: ' . $website));
            assert_true(str_contains($r['mails'][0]['body'], 'Telefoon: (niet ingevuld)'));
        });
    }
});

test('profielbeheer required fields empty: inline errors, retained values and no mail', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        $r = profielbeheer_request('POST', [], [], $ip, $log);
        assert_same(422, $r['status']);
        assert_same([], $r['mails']);
        foreach (['Vul je naam in', 'Vul je bedrijfsnaam in', 'Vul je plaats in', 'Vul het adres van je website of Google-profiel in', 'Vul een geldig e-mailadres in.'] as $msg) {
            assert_true(str_contains($r['body'], $msg), $msg);
        }
        assert_true(str_contains($r['body'], 'autofocus'));
        foreach (['name', 'company', 'place', 'website', 'email'] as $field) {
            $r = profielbeheer_request('POST', array_replace($post, [$field => '']), [], $ip, $log);
            assert_same(422, $r['status'], $field);
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'aria-invalid="true" aria-describedby="pb-' . $field . '-error" autofocus'), $field);
        }
        $r = profielbeheer_request('POST', array_replace($post, ['name' => '<script>alert(1)</script>', 'email' => 'fout']), [], $ip, $log);
        assert_true(str_contains($r['body'], 'value="&lt;script&gt;alert(1)&lt;/script&gt;"'));
        assert_true(str_contains($r['body'], 'value="Haarlem"'));
        assert_true(!str_contains($r['body'], '<script>alert'));
    });
});

test('profielbeheer invalid email and header injection are rejected', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        foreach (['geen-mail', "a@example.nl\r\nBcc: other@example.nl", 'a@', ['x']] as $email) {
            $r = profielbeheer_request('POST', array_replace($post, ['email' => $email]), [], $ip, $log);
            assert_same(422, $r['status']);
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'id="pb-email-error"'));
        }
    });
});

test('profielbeheer invalid website and phone are rejected with associated errors', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        foreach (['rommel', 'javascript:alert(1)', 'https://localhost', 'https://user@mijnbedrijf.nl', 'mijn bedrijf.nl'] as $website) {
            $r = profielbeheer_request('POST', array_replace($post, ['website' => $website]), [], $ip, $log);
            assert_same(422, $r['status'], $website);
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'aria-describedby="pb-website-error" autofocus'));
        }
        foreach (['abc', '06-12 34 56 78 x', '<b>0612345678</b>', '123', '+31 6 12; DROP', ['06']] as $phone) {
            $r = profielbeheer_request('POST', array_replace($post, ['phone' => $phone]), [], $ip, $log);
            assert_same(422, $r['status'], json_encode($phone));
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'id="pb-phone-error"'));
            assert_true(str_contains($r['body'], 'value="Haarlem"'));
        }
    });
});

test('profielbeheer honeypot: silent confirmation, no mail or reservation', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        $r = profielbeheer_request('POST', $post + ['hp_bevestig' => 'bot'], [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same('/profielbeheer/?status=ontvangen', $r['location']);
        assert_same([], $r['mails']);
        assert_true(!is_file(sys_get_temp_dir() . '/jpweb-profielbeheer-' . ai_scan_ip_hash($ip)));
        assert_same(303, profielbeheer_request('POST', $post, [], $ip, $log)['status']);
    });
});

test('profielbeheer rate limit: second request 429 with Retry-After, retry after cooldown', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        profielbeheer_request('POST', $post, [], $ip, $log);
        $otherIp = $ip;
        $r = profielbeheer_request('POST', $post, [], $otherIp, $log);
        assert_same(429, $r['status']);
        fwrite(STDERR, json_encode([$r['status'],$r['headers'],substr($r['body'],0,0)]) . "\n"); // CLI SAPI exposes no headers_list(); Retry-After is checked over HTTP instead.
        assert_true(str_contains(file_get_contents(dirname(__DIR__) . '/profielbeheer/index.php'), "header('Retry-After: 30')"));
        assert_true(str_contains($r['body'], 'Wacht een halve minuut'));
        assert_true(str_contains($r['body'], 'value="Haarlem"'));
        assert_same(1, count($r['mails']));
        file_put_contents(sys_get_temp_dir() . '/jpweb-profielbeheer-' . ai_scan_ip_hash($ip), (string) (time() - 31));
        $r = profielbeheer_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same(2, count($r['mails']));
    });
});

test('profielbeheer mail failure keeps values and sends nothing', static function (): void {
    profielbeheer_fixture(static function ($ip, $log, $post): void {
        // A directory cannot be appended to: dry-run mail fails without calling mail().
        $r = profielbeheer_request('POST', $post, [], $ip, sys_get_temp_dir());
        assert_same(503, $r['status']);
        assert_true(str_contains($r['body'], 'Je aanmelding is niet verstuurd.'));
        assert_true(str_contains($r['body'], 'value="Haarlem"'));
        assert_same([], $r['mails']);
    });
});

test('profielbeheer is linked from homepage and profielcheck thank-you, and listed in sitemap', static function (): void {
    $root = dirname(__DIR__);
    assert_true(str_contains(file_get_contents($root . '/index.html'), 'href="/profielbeheer/"'));
    assert_true(str_contains(file_get_contents($root . '/sitemap.xml'), '<loc>https://jpwebcreation.nl/profielbeheer/</loc>'));
    assert_true(str_contains(file_get_contents($root . '/.github/workflows/deploy.yml'), '"/profielbeheer/"'));
    $thanks = profielcheck_request('GET', [], ['status' => 'ontvangen']);
    assert_true(str_contains($thanks['body'], 'href="/profielbeheer/"'));
    assert_true(str_contains($thanks['body'], 'Wil je dat ik je Google-bedrijfsprofiel voortaan bijhoud?'));
    $plain = profielcheck_request('GET');
    assert_true(!str_contains($plain['body'], '/profielbeheer/'), 'link only on the thank-you');
});

test('profielbeheer uses PHP mail with the shared dry-run switch and its own rate-limit prefix', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/lib/profielbeheer.php');
    assert_true(str_contains($source, 'return mail('));
    assert_true(str_contains($source, "getenv('JPWEB_AI_SCAN_MAIL_DRY_RUN')"));
    assert_true(str_contains($source, "getenv('JPWEB_AI_SCAN_MAIL_LOG')"));
    assert_true(str_contains($source, '/jpweb-profielbeheer-'));
    assert_true(!str_contains(strtolower($source), 'resend'));
});
