<?php

declare(strict_types=1);

/**
 * Schilders offline meting: opslag, toestemming, honeypot, Rompslomp-match, uploads (gemockt).
 */

require_once dirname(__DIR__) . '/lib/schilders_leads.php';
require_once dirname(__DIR__) . '/lib/schilders_offline.php';

function schilders_leads_test_config(string $dir): array
{
    $config = schilders_ads_default_config();
    $config['leads_dir'] = $dir;
    $config['enabled'] = true;
    $config['dry_run'] = true;
    $config['retention_days'] = 180;
    $config['rompslomp'] = [
        'base_url' => 'https://rompslomp.test',
        'company_id' => '42',
        'api_token' => 'test-rompslomp-token',
        'product_keywords' => ['profielbeheer', 'digitale opname'],
    ];
    $config['google'] = array_merge($config['google'], [
        'developer_token' => 'dev',
        'oauth_client_id' => 'cid',
        'oauth_client_secret' => 'sec',
        'oauth_refresh_token' => 'ref',
    ]);
    $config['meta'] = array_merge($config['meta'], [
        'pixel_id' => '999',
        'access_token' => 'meta-token',
        'event_name' => 'Purchase',
    ]);

    return $config;
}

function schilders_leads_test_tmpdir(): string
{
    $dir = sys_get_temp_dir() . '/jpweb-schilders-leads-' . bin2hex(random_bytes(4));
    mkdir($dir, 0700, true);

    return $dir;
}

function schilders_leads_test_rmtree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            schilders_leads_test_rmtree($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

test('schilders leads: opslag met ads consent bewaart click-ID en hashes', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'abcd1234efgh5678',
            'funnel' => 'eigen-aanvragen',
            'form_page' => '/schilders/eigen-aanvragen/',
            'ads_consent' => 'granted',
            'gclid' => 'Cj0KCQjw_gclid_test',
            'fbclid' => 'IwAR0_fbclid_test',
            'fbc' => 'fb.1.123.IwAR0_fbclid_test',
            'fbp' => 'fb.1.123.456',
            'email' => 'Schilder@Test.nl',
            'phone' => '06-12345678',
            'utm_source' => 'google',
        ]);
        assert_same('abcd1234efgh5678', $id);
        $lead = schilders_leads_get($config, $id);
        assert_true(is_array($lead), 'lead aanwezig');
        assert_same('granted', $lead['ads_consent']);
        assert_same('Cj0KCQjw_gclid_test', $lead['gclid']);
        assert_same('schilder@test.nl', $lead['email']);
        assert_same(schilders_hash_email('schilder@test.nl'), $lead['email_hash']);
        assert_same('+31612345678', $lead['phone']);
        assert_same('nieuw', $lead['status']);

        // Idempotent: zelfde lead_id geen tweede record.
        $again = schilders_leads_store_submission($config, [
            'lead_id' => 'abcd1234efgh5678',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'other@test.nl',
            'gclid' => 'other',
        ]);
        assert_same('abcd1234efgh5678', $again);
        $lead2 = schilders_leads_get($config, $id);
        assert_same('schilder@test.nl', $lead2['email']);
        assert_same(1, count(schilders_leads_read($config)['leads']));
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: zonder ads consent geen click-ID of e-mail in store', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'zzzz1111yyyy2222',
            'funnel' => 'voor-niets-rijden',
            'ads_consent' => 'denied',
            'gclid' => 'should-not-store',
            'email' => 'geheim@test.nl',
            'phone' => '0611111111',
            'utm_campaign' => 'schilders-voor-niets-rijden',
        ]);
        $lead = schilders_leads_get($config, $id);
        assert_true(is_array($lead));
        assert_same('denied', $lead['ads_consent']);
        assert_same('', $lead['gclid']);
        assert_same('', $lead['email']);
        assert_same('', $lead['email_hash']);
        assert_same('', $lead['phone']);
        assert_same('schilders-voor-niets-rijden', $lead['utm_campaign']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: ongeldige click-ID wordt genegeerd', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'badc000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'bad id with spaces!',
            'email' => 'ok@test.nl',
        ]);
        $lead = schilders_leads_get($config, $id);
        assert_same('', $lead['gclid']);
        assert_same('ok@test.nl', $lead['email']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: handmatig klant markeren met werkelijke waarde', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'hand000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_hand',
            'email' => 'hand@test.nl',
        ]);
        $result = schilders_leads_mark_klant($config, $id, 79.0);
        assert_true(!empty($result['ok']));
        $lead = $result['lead'];
        assert_same('klant', $lead['status']);
        assert_true(is_numeric($lead['waarde_excl_btw']) && abs((float) $lead['waarde_excl_btw'] - 79.0) < 0.001, 'waarde');
        assert_same('handmatig', $lead['klant_bron']);
        assert_true(is_string($lead['klant_op']) && $lead['klant_op'] !== '');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: Rompslomp approved offerte → klant + dry-run uploads', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $calls = [];
    $http = static function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
        $calls[] = ['method' => $method, 'url' => $url, 'body' => $body];
        if (str_contains($url, '/contacts?')) {
            return [
                'status' => 200,
                'body' => json_encode([
                    'contacts' => [
                        ['id' => 7, 'contact_person_email_address' => 'schilder@test.nl', 'phone' => '0612345678'],
                    ],
                ]),
            ];
        }
        if (str_contains($url, '/quotations?')) {
            return [
                'status' => 200,
                'body' => json_encode([
                    'quotations' => [
                        [
                            'id' => 99,
                            'status' => 'approved',
                            'date' => '2026-12-28',
                            'invoice_lines' => [
                                [
                                    'description' => 'Profielbeheer schilders',
                                    'price_without_vat' => '79.00',
                                ],
                            ],
                        ],
                    ],
                ]),
            ];
        }

        return ['status' => 500, 'body' => 'unexpected'];
    };

    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'auto000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_auto',
            'fbc' => 'fb.1.1.x',
            'email' => 'schilder@test.nl',
            'phone' => '0612345678',
            'ontvangen_op' => '2026-12-20T10:00:00+01:00',
        ]);

        $report = schilders_offline_sync($config, $http);
        assert_true(!empty($report['ok']));
        assert_same(1, $report['marked_klant']);
        assert_same(1, $report['google_uploaded']);
        assert_same(1, $report['meta_uploaded']);

        $lead = schilders_leads_get($config, $id);
        assert_same('klant', $lead['status']);
        assert_true(is_numeric($lead['waarde_excl_btw']) && abs((float) $lead['waarde_excl_btw'] - 79.0) < 0.001, 'waarde excl btw');
        assert_same('rompslomp', $lead['klant_bron']);
        assert_same(99, $lead['rompslomp_quotation_id']);
        assert_same('dry_run', $lead['google_status']);
        assert_same('dry_run', $lead['meta_status']);

        // Geen echte Google/Meta calls in dry-run (alleen Rompslomp).
        foreach ($calls as $call) {
            assert_true(
                str_contains($call['url'], 'rompslomp.test'),
                'alleen gemockte Rompslomp-URL'
            );
        }

        // Tweede sync: geen dubbele dry-run uploads.
        $report2 = schilders_offline_sync($config, $http);
        assert_same(0, $report2['google_uploaded']);
        assert_same(0, $report2['meta_uploaded']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: live upload naar Google en Meta (gemockt), eenmalig', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['dry_run'] = false;
    $calls = [];
    $http = static function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
        $calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return ['status' => 200, 'body' => json_encode(['access_token' => 'ya29.test'])];
        }
        if (str_contains($url, 'uploadClickConversions')) {
            return ['status' => 200, 'body' => json_encode(['results' => [['orderId' => 'live000011112222']]])];
        }
        if (str_contains($url, 'graph.facebook.com')) {
            return ['status' => 200, 'body' => json_encode(['events_received' => 1])];
        }

        return ['status' => 404, 'body' => 'no'];
    };

    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'live000011112222',
            'funnel' => 'voor-niets-rijden',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_live',
            'fbc' => 'fb.1.1.live',
            'email' => 'live@test.nl',
        ]);
        schilders_leads_mark_klant($config, $id, 1490.0, '2026-12-27T15:00:00+01:00');

        $report = schilders_offline_sync($config, $http);
        assert_same(1, $report['google_uploaded']);
        assert_same(1, $report['meta_uploaded']);

        $googleBodies = [];
        $metaBodies = [];
        foreach ($calls as $call) {
            if (str_contains($call['url'], 'uploadClickConversions')) {
                $googleBodies[] = $call['body'];
            }
            if (str_contains($call['url'], 'graph.facebook.com')) {
                $metaBodies[] = $call['body'];
            }
        }
        assert_same(1, count($googleBodies));
        assert_same(1, count($metaBodies));
        assert_true(str_contains((string) $googleBodies[0], 'gclid_live'));
        assert_true(str_contains((string) $googleBodies[0], 'live000011112222'));
        assert_true(str_contains((string) $googleBodies[0], '1490'));
        assert_true(str_contains((string) $metaBodies[0], '"event_name":"Purchase"'));
        assert_true(str_contains((string) $metaBodies[0], 'live000011112222'));
        assert_true(!str_contains((string) $metaBodies[0], 'live@test.nl'), 'geen plaintext e-mail naar Meta');

        $lead = schilders_leads_get($config, $id);
        assert_same('uploaded', $lead['google_status']);
        assert_same('uploaded', $lead['meta_status']);

        $calls = [];
        $report2 = schilders_offline_sync($config, $http);
        assert_same(0, $report2['google_uploaded']);
        assert_same(0, $report2['meta_uploaded']);
        assert_same(0, count($calls), 'geen tweede upload-calls');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: zonder ads consent geen upload', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['dry_run'] = false;
    $calls = [];
    $http = static function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
        $calls[] = $url;

        return ['status' => 200, 'body' => '{}'];
    };
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'deny000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'denied',
            'gclid' => 'ignored',
            'email' => 'deny@test.nl',
        ]);
        // Forceer klantstatus ondanks denied (handmatige edge-case).
        schilders_leads_mutate($config, static function (array $store) use ($id): array {
            $store['leads'][$id]['status'] = 'klant';
            $store['leads'][$id]['waarde_excl_btw'] = 79;
            $store['leads'][$id]['klant_op'] = schilders_amsterdam_now();
            $store['leads'][$id]['gclid'] = 'should-not-upload';

            return $store;
        });
        $report = schilders_offline_sync($config, $http);
        assert_true($report['google_skipped'] >= 1 || $report['meta_skipped'] >= 1);
        assert_same(0, $report['google_uploaded']);
        assert_same(0, $report['meta_uploaded']);
        assert_same(0, count($calls));
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: disabled sync uploadt niets', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['enabled'] = false;
    $calls = 0;
    $http = static function () use (&$calls): array {
        $calls++;

        return ['status' => 200, 'body' => '{}'];
    };
    try {
        schilders_leads_store_submission($config, [
            'lead_id' => 'off0000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'x',
            'email' => 'off@test.nl',
        ]);
        $report = schilders_offline_sync($config, $http);
        assert_same(false, $report['enabled']);
        assert_same(0, $calls);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: safe summary bevat geen e-mail of click-ID', static function (): void {
    $summary = schilders_lead_safe_summary([
        'lead_id' => 'safe000011112222',
        'funnel' => 'eigen-aanvragen',
        'status' => 'klant',
        'ads_consent' => 'granted',
        'gclid' => 'secret_gclid',
        'email' => 'secret@test.nl',
        'email_hash' => 'abc',
        'waarde_excl_btw' => 79,
        'google_status' => 'pending',
        'meta_status' => 'pending',
    ]);
    $json = json_encode($summary);
    assert_true(!str_contains($json, 'secret@test.nl'));
    assert_true(!str_contains($json, 'secret_gclid'));
    assert_true(!empty($summary['has_google_click']));
});

test('schilders formulieren: click-ID velden aanwezig op beide pagina\'s', static function (): void {
    foreach (['schilders/eigen-aanvragen/index.html', 'schilders/voor-niets-rijden/index.html'] as $rel) {
        $html = (string) file_get_contents(dirname(__DIR__) . '/' . $rel);
        foreach (['lead_ref', 'ads_consent', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'fbc', 'fbp', 'click_ts'] as $name) {
            assert_true(str_contains($html, 'name="' . $name . '"'), $rel . ' mist ' . $name);
        }
        assert_true(str_contains($html, 'name="robots" content="noindex, nofollow"'), $rel . ' noindex');
    }
});

test('script.js: click-ID opslag alleen met advertentietoestemming', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'jpwc_schilders_click'));
    assert_true(str_contains($js, 'hasJpwcAdsConsent'));
    assert_true(str_contains($js, 'clearSchildersClickStorage'));
    assert_true(str_contains($js, 'jpwc:consent'));
    assert_true(str_contains($js, 'fillSchildersAttributionFields'));
});

test('consent.js: jpwc:consent event voor click-ID sync', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/consent.js');
    assert_true(str_contains($js, 'jpwc:consent'));
});

test('privacyverklaring: offline terugkoppeling in gewone taal', static function (): void {
    $html = (string) file_get_contents(dirname(__DIR__) . '/privacyverklaring/index.html');
    assert_true(str_contains($html, 'schilderspagina'));
    assert_true(str_contains($html, 'Conversions API') || str_contains($html, 'terugsturen'));
    assert_true(str_contains($html, '27 december 2026'));
});

test('contact.php: leadopslag na mail, honeypot slaat over', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'schilders_leads_store_submission'));
    assert_true(str_contains($src, 'Lead-id:'));
    $hp = strpos($src, "clean_input('website', 200) !== ''");
    assert_true($hp !== false);
    $slice = substr($src, (int) $hp, 260);
    assert_true(str_contains($slice, "redirect_with_status('received'"));
    assert_true(!str_contains($slice, 'schilders_leads_store_submission'));
});

test('contact.php: opslagfout breekt verzending niet (try/catch)', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'catch (Throwable $e)'));
    assert_true(str_contains($src, 'schilders_ads_load_config'));
});

test('contact.php: geslaagde schildersinzending schrijft lead; honeypot niet', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $configPath = $dir . '/config.php';
    $config = schilders_leads_test_config($dir);
    file_put_contents(
        $configPath,
        "<?php\nreturn " . var_export($config, true) . ";\n"
    );

    $root = dirname(__DIR__);
    $host = '127.0.0.1';
    $router = sys_get_temp_dir() . '/jpweb-schilders-leads-router-' . bin2hex(random_bytes(4)) . '.php';
    $rateFile = sys_get_temp_dir() . '/jpweb-contact-' . ai_scan_ip_hash('127.0.0.1');
    @unlink($rateFile);

    file_put_contents($router, '<?php
        putenv(' . var_export('JPWEB_SCHILDERS_ADS_CONFIG=' . $configPath, true) . ');
        $_SERVER["HTTP_HOST"] = "jpwebcreation.nl";
        require ' . var_export($root . '/contact.php', true) . ';
    ');

    $proc = null;
    $port = 0;
    $stderr = sys_get_temp_dir() . '/jpweb-schilders-leads-stderr-' . bin2hex(random_bytes(4)) . '.log';
    try {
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
            assert_true(is_resource($proc), 'php server');

            $ready = false;
            for ($i = 0; $i < 40; $i++) {
                usleep(50000);
                $status = proc_get_status($proc);
                if (!$status['running']) {
                    break;
                }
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
        assert_true($proc !== null && $port > 0, 'server klaar');

        $postLead = static function (array $post) use ($host, $port): array {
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
            @file_get_contents('http://' . $host . ':' . $port . '/contact.php', false, $context);
            $headers = $http_response_header ?? [];
            $location = '';
            foreach ($headers as $header) {
                if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                }
            }

            return ['location' => $location];
        };

        $honey = $postLead([
            'form_type' => 'schilders-voorrang',
            'return_to' => '/schilders/eigen-aanvragen/',
            'pijnpunt' => 'eigen-aanvragen',
            'company' => 'Bot BV',
            'postcode_plaats' => 'Haarlem',
            'email' => 'bot@example.com',
            'privacy' => 'accepted',
            'hp_bevestig' => 'spam',
            'lead_ref' => 'honey0011223344',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_honey',
        ]);
        assert_true(str_contains($honey['location'], 'contact=received'), 'honeypot received');
        assert_same(null, schilders_leads_get($config, 'honey0011223344'), 'honeypot geen lead');

        $ok = $postLead([
            'form_type' => 'schilders-voorrang',
            'return_to' => '/schilders/eigen-aanvragen/',
            'pijnpunt' => 'eigen-aanvragen',
            'company' => 'Schildersbedrijf Test',
            'postcode_plaats' => 'Haarlem',
            'email' => 'leadstore@example.com',
            'profiel_of_telefoon' => '0612345678',
            'privacy' => 'accepted',
            'hp_bevestig' => '',
            'lead_ref' => 'store0011223344',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_store_ok',
            'utm_source' => 'google',
        ]);
        assert_true(
            str_contains($ok['location'], 'contact=success') || str_contains($ok['location'], 'contact=error'),
            'success of mail-error: ' . $ok['location']
        );

        if (str_contains($ok['location'], 'contact=success')) {
            $lead = schilders_leads_get($config, 'store0011223344');
            assert_true(is_array($lead), 'lead opgeslagen');
            assert_same('gclid_store_ok', $lead['gclid']);
            assert_same('leadstore@example.com', $lead['email']);
            assert_same('eigen-aanvragen', $lead['funnel']);
        }
    } finally {
        if (is_resource($proc)) {
            proc_terminate($proc);
            proc_close($proc);
        }
        @unlink($router);
        @unlink($stderr);
        @unlink($rateFile);
        schilders_leads_test_rmtree($dir);
    }
});
