<?php

declare(strict_types=1);

/** Real route in a subprocess; mail() disabled as an extra guard against accidental delivery. */
function profielcheck_request(string $method = 'GET', array $post = [], array $get = [], ?string $ip = null, ?string $mailLog = null): array
{
    $ip ??= '192.0.2.' . random_int(1, 254);
    $mailLog ??= tempnam(sys_get_temp_dir(), 'profielcheck-mail-');
    $code = 'ob_start(); http_response_code(200);'
        . 'putenv("JPWEB_AI_SCAN_MAIL_DRY_RUN=1");'
        . 'putenv(' . var_export('JPWEB_AI_SCAN_MAIL_LOG=' . $mailLog, true) . ');'
        . 'putenv("JPWEB_AI_SCAN_TEST_CATCH_REDIRECT=1");'
        . '$_SERVER = ' . var_export(['REQUEST_METHOD' => $method, 'REMOTE_ADDR' => $ip, 'HTTP_HOST' => 'jpwebcreation.nl'], true) . ';'
        . '$_POST = ' . var_export($post, true) . '; $_GET = ' . var_export($get, true) . ';'
        . '$location = ""; try { require ' . var_export(dirname(__DIR__) . '/profielcheck/index.php', true) . '; }'
        . 'catch (RuntimeException $e) { if (!str_starts_with($e->getMessage(), "REDIRECT ")) throw $e; $location = substr($e->getMessage(), 9); http_response_code($e->getCode()); }'
        . '$body = ob_get_clean(); echo json_encode(["status" => http_response_code(), "body" => $body, "location" => $location]);';
    $out = shell_exec('php -d disable_functions=mail -d display_errors=stderr -r ' . escapeshellarg($code));
    $result = json_decode((string) $out, true, 512, JSON_THROW_ON_ERROR);
    $result['mails'] = array_map(static fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), is_file($mailLog) ? (file($mailLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : []);
    return $result;
}

function profielcheck_fixture(callable $fn): void
{
    // Unique per test and cleared afterwards, including the rate-limit file.
    $ip = '2001:db8:' . bin2hex(random_bytes(2)) . ':' . bin2hex(random_bytes(2)) . '::1';
    $log = tempnam(sys_get_temp_dir(), 'profielcheck-mail-');
    try {
        $fn($ip, $log, ['company' => 'Voorbeeldbedrijf & Co', 'place' => 'Haarlem', 'email' => 'aanvrager@example.nl']);
    } finally {
        @unlink($log);
        @unlink(sys_get_temp_dir() . '/jpweb-profielcheck-' . ai_scan_ip_hash($ip));
    }
}

test('profielcheck GET: four fields, optional website, one button and quiet copy', static function (): void {
    profielcheck_fixture(static function ($ip, $log): void {
        $r = profielcheck_request('GET', [], [], $ip, $log);
        assert_same(200, $r['status']);
        $dom = new DOMDocument();
        @$dom->loadHTML($r['body']);
        $xp = new DOMXPath($dom);
        assert_same(3, $xp->query('//input[@required]')->length);
        foreach (['company', 'place', 'website', 'email'] as $name) {
            assert_same(1, $xp->query('//input[@name="' . $name . '"]')->length);
        }
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $utm) {
            assert_same(1, $xp->query('//input[@type="hidden" and @name="' . $utm . '" and @maxlength="120"]')->length);
            assert_same(0, $xp->query('//input[@name="utm_term"]')->length);
        }
        assert_same(1, $xp->query('//input[@name="website" and @type="text" and @inputmode="url" and @autocomplete="url" and @placeholder="https://..." and @maxlength="2048" and not(@required)]')->length);
        assert_same('Website (optioneel)', $xp->query('//label[@for="check-website"]')->item(0)->textContent);
        assert_same(['company', 'place', 'website', 'email'], array_map(
            static fn ($node) => $node->getAttribute('name'),
            iterator_to_array($xp->query('//div[@class="check-field"]/input'))
        ));
        assert_same(1, $xp->query('//button')->length);
        assert_same(0, $xp->query('//script[not(ancestor::head) and not(@src="/assets/js/jpwc-meet.js")]|//nav')->length);
        assert_true(str_contains($r['body'], 'geen cookies/localStorage/sessionStorage'));
        assert_same(1, $xp->query('//img[@src="/assets/logo/logo-mark.svg"]')->length);
        $visible = $xp->query('//body')->item(0)->textContent;
        foreach (['Haveka', 'Supper', 'Mike', 'pijlers', 'API', 'noindex', 'keywords', 'JavaScript', 'SEO'] as $word) {
            assert_true(!str_contains($visible, $word), 'no visible ' . $word);
        }
        assert_true(str_contains($r['body'], 'name="robots" content="noindex, nofollow"'));
        assert_same([], $r['mails']);
    });
});

test('profielcheck GET with UTM query: hidden fields seeded from URL', static function (): void {
    profielcheck_fixture(static function ($ip, $log): void {
        $r = profielcheck_request('GET', [], [
            'utm_source' => 'facebook',
            'utm_medium' => 'social',
            'utm_campaign' => 'dec-check',
            'utm_content' => 'ad-a',
            'utm_term' => 'should-ignore',
        ], $ip, $log);
        assert_same(200, $r['status']);
        $dom = new DOMDocument();
        @$dom->loadHTML($r['body']);
        $xp = new DOMXPath($dom);
        assert_same('facebook', $xp->query('//input[@name="utm_source"]')->item(0)->getAttribute('value'));
        assert_same('social', $xp->query('//input[@name="utm_medium"]')->item(0)->getAttribute('value'));
        assert_same('dec-check', $xp->query('//input[@name="utm_campaign"]')->item(0)->getAttribute('value'));
        assert_same('ad-a', $xp->query('//input[@name="utm_content"]')->item(0)->getAttribute('value'));
        assert_same(0, $xp->query('//input[@name="utm_term"]')->length);
    });
});

test('profielcheck valid POST: PHP mail payload and PRG confirmation', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $r = profielcheck_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same('/profielcheck/?status=ontvangen', $r['location']);
        assert_same(1, count($r['mails']));
        $mail = $r['mails'][0];
        assert_same('info@jpwebcreation.nl', $mail['to']);
        assert_same($post['email'], $mail['reply_to']);
        assert_true(in_array('Reply-To: ' . $post['email'], $mail['headers'], true));
        foreach ($post as $value) assert_true(str_contains($mail['body'], $value));
        assert_true(str_contains($mail['body'], 'Website: (niet ingevuld)'));
        assert_true(str_contains($mail['body'], 'Bron (UTM): (niet meegegeven)'));
        $confirmed = profielcheck_request('GET', [], ['status' => 'ontvangen'], $ip, $log);
        assert_true(str_contains($confirmed['body'], 'Bedankt voor je aanvraag.'));
        assert_true(!str_contains($confirmed['body'], '<form'));
        assert_same(1, count($confirmed['mails']), 'GET never sends mail');
    });
});

test('profielcheck POST with UTM: values appear in mail body, not headers', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $post += [
            'utm_source' => 'linkedin',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'profiel-q1',
            'utm_content' => 'banner-1',
            'utm_term' => 'ignored-term',
        ];
        $r = profielcheck_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same(1, count($r['mails']));
        $mail = $r['mails'][0];
        assert_true(str_contains($mail['body'], "Bron (UTM):\nutm_source: linkedin\nutm_medium: cpc\nutm_campaign: profiel-q1\nutm_content: banner-1"));
        assert_true(!str_contains($mail['body'], 'utm_term'));
        assert_true(!str_contains($mail['body'], 'ignored-term'));
        foreach ($mail['headers'] as $header) {
            assert_true(!str_contains(strtolower($header), 'utm_'), 'UTM never in mail headers');
        }
        assert_true(!str_contains($mail['subject'], "\n") && !str_contains($mail['subject'], "\r"));
    });
});

test('profielcheck UTM: invalid values dropped; header-injection chars stripped', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $post += [
            'utm_source' => "google\r\nBcc: evil@example.nl",
            'utm_medium' => 'cpc with spaces',
            'utm_campaign' => 'ok-campaign',
            'utm_content' => 'user@example.nl',
        ];
        $r = profielcheck_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        $mail = $r['mails'][0];
        assert_true(str_contains($mail['body'], 'utm_campaign: ok-campaign'));
        assert_true(!str_contains($mail['body'], 'utm_source:'));
        assert_true(!str_contains($mail['body'], 'utm_medium:'));
        assert_true(!str_contains($mail['body'], 'utm_content:'));
        assert_true(!str_contains($mail['body'], 'Bcc:'));
        assert_true(!str_contains($mail['body'], 'evil@example.nl'));
        foreach ($mail['headers'] as $header) {
            assert_true(!str_contains($header, 'Bcc:'));
            assert_true(!str_contains($header, 'evil@'));
        }
    });
});

test('profielcheck UTM retained on validation error without browser storage', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $r = profielcheck_request('POST', array_replace($post, [
            'email' => 'fout',
            'utm_source' => 'facebook',
            'utm_medium' => 'social',
            'utm_campaign' => 'retarget',
            'utm_content' => 'slot-2',
        ]), [], $ip, $log);
        assert_same(422, $r['status']);
        assert_same([], $r['mails']);
        $dom = new DOMDocument();
        @$dom->loadHTML($r['body']);
        $xp = new DOMXPath($dom);
        assert_same('facebook', $xp->query('//input[@name="utm_source"]')->item(0)->getAttribute('value'));
        assert_same('social', $xp->query('//input[@name="utm_medium"]')->item(0)->getAttribute('value'));
        assert_same('retarget', $xp->query('//input[@name="utm_campaign"]')->item(0)->getAttribute('value'));
        assert_same('slot-2', $xp->query('//input[@name="utm_content"]')->item(0)->getAttribute('value'));
        $src = file_get_contents(dirname(__DIR__) . '/profielcheck/index.php')
            . file_get_contents(dirname(__DIR__) . '/lib/profielcheck.php');
        assert_true(!str_contains($src, 'localStorage.setItem'));
        assert_true(!str_contains($src, 'sessionStorage.setItem'));
        assert_true(!str_contains($src, 'document.cookie'));
    });
});

test('profielcheck invalid fields: errors, escaped retained values and no mail', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        foreach ([[], ['company' => [], 'place' => [], 'email' => []], array_replace($post, ['email' => 'geen-mail']), array_replace($post, ['email' => "a@example.nl\r\nBcc: other@example.nl"]), array_replace($post, ['place' => str_repeat('x', 161)])] as $input) {
            $r = profielcheck_request('POST', $input, [], $ip, $log);
            assert_same(422, $r['status']);
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'aria-invalid="true" aria-describedby="check-'));
            assert_true(str_contains($r['body'], 'autofocus'));
        }
        $r = profielcheck_request('POST', array_replace($post, ['company' => '<script>alert(1)</script>', 'email' => 'fout']), [], $ip, $log);
        assert_true(str_contains($r['body'], 'value="&lt;script&gt;alert(1)&lt;/script&gt;"'));
        assert_true(str_contains($r['body'], 'value="Haarlem"'));
        assert_true(str_contains($r['body'], 'Vul een geldig e-mailadres in.'));
        assert_true(!str_contains($r['body'], '<script>alert'));
        $empty = profielcheck_request('POST', [], [], $ip, $log);
        assert_true(str_contains($empty['body'], 'Vul je bedrijfsnaam in'));
        assert_true(str_contains($empty['body'], 'Vul je plaats in'));
    });
});

test('profielcheck honeypot: silent confirmation, no mail or reservation', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $r = profielcheck_request('POST', $post + ['hp_bevestig' => 'bot'], [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same([], $r['mails']);
        assert_same(303, profielcheck_request('POST', $post, [], $ip, $log)['status']);
    });
});

test('profielcheck rate limit: duplicate and IPv6 same /64 blocked, retry after cooldown', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $post['website'] = 'mijnbedrijf.nl/aanbod?a=1&b=2';
        profielcheck_request('POST', $post, [], $ip, $log);
        $otherIp = substr($ip, 0, -1) . '2';
        $r = profielcheck_request('POST', $post, [], $otherIp, $log);
        assert_same(429, $r['status']);
        assert_true(str_contains($r['body'], 'Wacht een halve minuut'));
        assert_true(str_contains($r['body'], 'value="Haarlem"'));
        assert_true(str_contains($r['body'], 'value="mijnbedrijf.nl/aanbod?a=1&amp;b=2"'));
        assert_same(1, count($r['mails']));
        file_put_contents(sys_get_temp_dir() . '/jpweb-profielcheck-' . ai_scan_ip_hash($ip), (string) (time() - 31));
        $r = profielcheck_request('POST', $post, [], $ip, $log);
        assert_same(303, $r['status']);
        assert_same(2, count($r['mails']));
    });
});

test('profielcheck website: empty, https, http and bare domains reach the mail unchanged', static function (): void {
    foreach (['', 'https://mijnbedrijf.nl', 'http://www.mijnbedrijf.nl/aanbod', 'mijnbedrijf.nl', 'www.mijnbedrijf.nl/aanbod?a=1&b=2', 'https://mijnbedrijf.nl/' . str_repeat('a', 2048 - strlen('https://mijnbedrijf.nl/'))] as $website) {
        profielcheck_fixture(static function ($ip, $log, $post) use ($website): void {
            $r = profielcheck_request('POST', $post + ['website' => $website], [], $ip, $log);
            assert_same(303, $r['status'], $website);
            assert_same(1, count($r['mails']));
            assert_true(str_contains($r['mails'][0]['body'], 'Website: ' . ($website === '' ? '(niet ingevuld)' : $website)));
        });
    }
});

test('profielcheck website: invalid input gives an associated error, retains escaped value and sends no mail', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        foreach (['rommel', 'mijn bedrijf.nl', 'https://mijnbedrijf.nl/een pad', 'javascript:alert(1)', 'javascript://mijnbedrijf.nl', 'data:text/plain,test', 'ftp://mijnbedrijf.nl', "https://mijnbedrijf.nl\r\nBcc: other@example.nl", "mijnbedrijf\n.nl", "mijnbedrijf.nl\0x", 'https://mijnbedrijf.nl/%0d%0aBcc:test', 'https://mijnbedrijf.nl/%zz', 'https://mijnbedrijf.nl/<script>"', 'mijn_bedrijf.nl', 'https://user@mijnbedrijf.nl', 'https://localhost', 'https://mijnbedrijf.nl/' . str_repeat('a', 2049 - strlen('https://mijnbedrijf.nl/')), []] as $website) {
            $r = profielcheck_request('POST', $post + ['website' => $website], [], $ip, $log);
            assert_same(422, $r['status']);
            assert_same([], $r['mails']);
            assert_true(str_contains($r['body'], 'Vul een geldig websiteadres in, bijvoorbeeld https://mijnbedrijf.nl.'));
            assert_true(str_contains($r['body'], 'aria-invalid="true" aria-describedby="check-website-error" autofocus'));
            assert_true(str_contains($r['body'], 'id="check-website-error"'));
            if (is_string($website)) {
                assert_true(str_contains($r['body'], 'value="' . htmlspecialchars($website, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'));
            }
        }
    });
});

test('profielcheck website: retained and escaped when another field fails', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        $r = profielcheck_request('POST', array_replace($post, ['website' => 'https://mijnbedrijf.nl/?a=1&b=2', 'email' => 'fout']), [], $ip, $log);
        assert_same(422, $r['status']);
        assert_same([], $r['mails']);
        assert_true(str_contains($r['body'], 'value="https://mijnbedrijf.nl/?a=1&amp;b=2"'));
        assert_true(!str_contains($r['body'], 'id="check-website-error"'));
        $r = profielcheck_request('POST', array_replace($post, ['website' => 'rommel', 'email' => 'fout']), [], $ip, $log);
        assert_true(str_contains($r['body'], 'aria-describedby="check-website-error" autofocus'));
    });
});

test('profielcheck website: retained on mail failure without real delivery', static function (): void {
    profielcheck_fixture(static function ($ip, $log, $post): void {
        // A directory cannot be appended to: dry-run mail fails without calling mail().
        $r = profielcheck_request('POST', $post + ['website' => 'www.mijnbedrijf.nl/?a=1&b=2'], [], $ip, sys_get_temp_dir());
        assert_same(503, $r['status']);
        assert_true(str_contains($r['body'], 'Je aanvraag is niet verstuurd.'));
        assert_true(str_contains($r['body'], 'value="www.mijnbedrijf.nl/?a=1&amp;b=2"'));
        assert_same([], $r['mails']);
    });
});

test('profielcheck has no external mail provider or automatic report delivery', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/lib/profielcheck.php');
    assert_true(!str_contains(strtolower($source), 'resend'));
    assert_true(str_contains($source, 'return mail('));
    assert_true(str_contains($source, "getenv('JPWEB_AI_SCAN_MAIL_DRY_RUN')"));
    assert_true(!str_contains(file_get_contents(dirname(__DIR__) . '/sitemap.xml'), '/profielcheck/'));
});
