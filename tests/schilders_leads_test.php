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
        'api_version' => 'v26',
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

test('schilders config: Google Ads API-versie is configureerbaar en standaard v26', static function (): void {
    $defaults = schilders_ads_default_config();
    assert_same('v26', $defaults['google']['api_version']);
    assert_same(false, $defaults['google']['external'] ?? true);
    $example = (string) file_get_contents(dirname(__DIR__) . '/config-examples/schilders-ads-config.php');
    assert_true(str_contains($example, "'api_version' => 'v26'"));
    assert_true(str_contains($example, "'external' => false"));
    assert_true(!str_contains($example, "'api_version' => 'v18'"));
    assert_same(false, $defaults['enabled']);
    assert_same(true, $defaults['dry_run']);
});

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
            'revoke_token' => 'testrevoketoken0001',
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
        assert_same(hash('sha256', 'testrevoketoken0001'), $lead['revoke_token_hash']);

        // Idempotent: zelfde lead_id geen tweede record; e-mail niet overschrijven.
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
        assert_same('Cj0KCQjw_gclid_test', $lead2['gclid']);
        assert_same(1, count(schilders_leads_read($config)['leads']));
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('HR3-2: leads.json.lock is 600 (nieuw én bestaand 664 → 600)', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        schilders_leads_store_submission($config, [
            'lead_id' => 'lock000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'denied',
            'email' => 'lock@test.nl',
        ]);
        $lockPath = schilders_leads_path($config) . '.lock';
        assert_true(is_file($lockPath), 'lockbestand aangemaakt');
        clearstatcache(true, $lockPath);
        assert_same('0600', substr(sprintf('%o', fileperms($lockPath)), -4), 'nieuw lock 600');

        // Bestaand 664 veilig terugzetten naar 600 zonder flock te breken.
        assert_true(chmod($lockPath, 0664));
        clearstatcache(true, $lockPath);
        assert_same('0664', substr(sprintf('%o', fileperms($lockPath)), -4), 'prep 664');
        $ok = schilders_leads_mutate($config, static function (array $store): array {
            return $store;
        });
        assert_same(true, $ok, 'mutate na 664 blijft werken');
        clearstatcache(true, $lockPath);
        assert_same('0600', substr(sprintf('%o', fileperms($lockPath)), -4), 'bestaand lock → 600');

        $src = (string) file_get_contents(dirname(__DIR__) . '/lib/schilders_leads.php');
        assert_true(str_contains($src, "chmod(\$lockPath, 0600)"), 'chmod op lockpad');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: numerieke lead-id blijft bewaard na json roundtrip', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = '1234567890123456';
        schilders_leads_store_submission($config, [
            'lead_id' => $id,
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'numeric@test.nl',
            'gclid' => 'gclid_numeric',
        ]);
        $raw = (string) file_get_contents(schilders_leads_path($config));
        assert_true(str_contains($raw, '"1234567890123456"'), 'string key in JSON');

        $decoded = json_decode($raw, true);
        assert_true(is_array($decoded));
        // PHP maakt numerieke sleutels ints — parse moet ze terugzetten.
        $store = schilders_leads_parse_raw($raw);
        assert_true(is_array($store));
        assert_true(isset($store['leads'][$id]), 'lead na parse');
        assert_same('numeric@test.nl', $store['leads'][$id]['email']);

        $reread = schilders_leads_get($config, $id);
        assert_true(is_array($reread));
        assert_same('gclid_numeric', $reread['gclid']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: corrupt leads.json niet overschrijven; formulieropslag faalt stil', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $path = schilders_leads_path($config);
        file_put_contents($path, "{not-valid-json\n");
        @chmod($path, 0600);
        $before = (string) file_get_contents($path);

        $detailed = schilders_leads_read_detailed($config);
        assert_true(!empty($detailed['corrupt']));

        $ok = schilders_leads_mutate($config, static function (array $store): array {
            $store['leads']['shouldnot'] = ['lead_id' => 'shouldnot'];

            return $store;
        });
        assert_same(false, $ok);
        assert_same($before, (string) file_get_contents($path), 'bestand ongewijzigd');

        $stored = schilders_leads_store_submission($config, [
            'lead_id' => 'corr000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'corrupt@test.nl',
        ]);
        assert_same(null, $stored);
        assert_same($before, (string) file_get_contents($path));

        $report = schilders_offline_sync($config);
        assert_same(false, $report['ok']);
        assert_true(!empty($report['corrupt']));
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

test('schilders leads: later gegeven toestemming werkt ads-gegevens bij', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'late000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'denied',
            'gclid' => 'ignored_first',
            'email' => 'late@test.nl',
        ]);
        $lead = schilders_leads_get($config, $id);
        assert_same('denied', $lead['ads_consent']);
        assert_same('', $lead['gclid']);

        schilders_leads_store_submission($config, [
            'lead_id' => 'late000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_after_consent',
            'email' => 'late@test.nl',
            'phone' => '0612345678',
            'revoke_token' => 'testrevoketoken0002',
        ]);
        $updated = schilders_leads_get($config, $id);
        assert_same('granted', $updated['ads_consent']);
        assert_same('gclid_after_consent', $updated['gclid']);
        assert_same('late@test.nl', $updated['email']);
        assert_same('+31612345678', $updated['phone']);
        assert_same(hash('sha256', 'testrevoketoken0002'), $updated['revoke_token_hash']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders leads: profiel-URL is geen telefoonnummer', static function (): void {
    assert_same('', schilders_normalize_phone('https://g.page/r/schilder'));
    assert_same('', schilders_normalize_phone('www.google.com/maps/place/Schilder'));
    assert_same('', schilders_phone_from_optional_fields('', 'https://business.google.com/n/123'));
    assert_same('+31612345678', schilders_phone_from_optional_fields('', '06 1234 5678'));

    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'url0000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'url@test.nl',
            'profiel_of_telefoon' => 'https://g.page/r/abc',
        ]);
        $lead = schilders_leads_get($config, $id);
        assert_same('', $lead['phone']);
        assert_same('', $lead['phone_hash']);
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

test('schilders leads: revoke op lead-id en e-mail wist ads/PII; delete verwijdert', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'revk000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_rev',
            'email' => 'revoke@test.nl',
            'phone' => '0611112222',
            'revoke_token' => 'testrevoketoken0003',
        ]);
        $byEmail = schilders_leads_revoke($config, '', 'revoke@test.nl');
        assert_same(1, $byEmail['revoked']);
        $lead = schilders_leads_get($config, $id);
        assert_same('revoked', $lead['ads_consent']);
        assert_same('', $lead['gclid']);
        assert_same('', $lead['email']);
        assert_same('', $lead['phone']);
        assert_same('skipped_revoked', $lead['google_status']);
        assert_same('skipped_revoked', $lead['meta_status']);

        $token = 'testrevoketoken0004';
        schilders_leads_store_submission($config, [
            'lead_id' => 'brws000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'browser@test.nl',
            'gclid' => 'g',
            'revoke_token' => $token,
        ]);
        $ok = schilders_leads_revoke_with_token($config, 'brws000011112222', $token);
        assert_true(!empty($ok['ok']));
        $bad = schilders_leads_revoke_with_token($config, 'brws000011112222', 'testrevoketoken9999');
        assert_true(empty($bad['ok']));

        $del = schilders_leads_delete($config, 'brws000011112222');
        assert_same(1, $del['deleted']);
        assert_same(null, schilders_leads_get($config, 'brws000011112222'));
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
                            'contact_id' => 7,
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

        foreach ($calls as $call) {
            assert_true(
                str_contains($call['url'], 'rompslomp.test'),
                'alleen gemockte Rompslomp-URL'
            );
        }

        $report2 = schilders_offline_sync($config, $http);
        assert_same(0, $report2['google_uploaded']);
        assert_same(0, $report2['meta_uploaded']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: één offerte niet voor twee leads; mismatch e-mail/contact_id afgewezen', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $http = static function (string $method, string $url, array $headers, ?string $body): array {
        if (str_contains($url, '/contacts?')) {
            return [
                'status' => 200,
                'body' => json_encode([
                    'contacts' => [
                        ['id' => 7, 'contact_person_email_address' => 'shared@test.nl'],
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
                            'id' => 55,
                            'contact_id' => 7,
                            'status' => 'approved',
                            'date' => '2026-12-28',
                            'invoice_lines' => [
                                ['description' => 'Profielbeheer', 'price_without_vat' => '100'],
                            ],
                        ],
                        [
                            'id' => 56,
                            'contact_id' => 999,
                            'status' => 'approved',
                            'date' => '2026-12-28',
                            'invoice_lines' => [
                                ['description' => 'Profielbeheer', 'price_without_vat' => '50'],
                            ],
                        ],
                    ],
                ]),
            ];
        }

        return ['status' => 500, 'body' => 'no'];
    };

    try {
        schilders_leads_store_submission($config, [
            'lead_id' => 'dup1000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'shared@test.nl',
            'gclid' => 'a',
            'ontvangen_op' => '2026-12-20T10:00:00+01:00',
        ]);
        schilders_leads_store_submission($config, [
            'lead_id' => 'dup2000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'shared@test.nl',
            'gclid' => 'b',
            'ontvangen_op' => '2026-12-21T10:00:00+01:00',
        ]);

        $report = schilders_offline_sync($config, $http);
        assert_same(0, $report['marked_klant']);
        assert_true($report['rompslomp_manual'] >= 2, 'beide leads handmatig');

        $lead1 = schilders_leads_get($config, 'dup1000011112222');
        $lead2 = schilders_leads_get($config, 'dup2000011112222');
        assert_same('nieuw', $lead1['status']);
        assert_same('nieuw', $lead2['status']);
        assert_same(null, $lead1['rompslomp_quotation_id']);
        assert_same(null, $lead2['rompslomp_quotation_id']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: geweigerde offerte ander product zet lead niet op afgewezen', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $http = static function (string $method, string $url, array $headers, ?string $body): array {
        if (str_contains($url, '/contacts?')) {
            return [
                'status' => 200,
                'body' => json_encode([
                    'contacts' => [
                        ['id' => 3, 'contact_person_email_address' => 'deny@test.nl'],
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
                            'id' => 10,
                            'contact_id' => 3,
                            'status' => 'denied',
                            'date' => '2026-12-28',
                            'invoice_lines' => [
                                ['description' => 'Website redesign', 'price_without_vat' => '900'],
                            ],
                        ],
                    ],
                ]),
            ];
        }

        return ['status' => 500, 'body' => 'no'];
    };

    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'othr000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'email' => 'deny@test.nl',
            'gclid' => 'x',
            'ontvangen_op' => '2026-12-20T10:00:00+01:00',
        ]);
        schilders_offline_sync($config, $http);
        $lead = schilders_leads_get($config, $id);
        assert_true($lead['status'] !== 'afgewezen', 'ander product denied → geen afgewezen');
        assert_same(3, $lead['rompslomp_contact_id']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: live upload Google v26 + Meta; gescheiden pogingen; phone-only Meta', static function (): void {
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
            return ['status' => 200, 'body' => json_encode([
                'results' => [[
                    'gclid' => 'gclid_live',
                    'conversionDateTime' => '2026-12-27 15:00:00+01:00',
                    'orderId' => 'live000011112222',
                ]],
            ])];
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
            'phone' => '0612345678',
        ]);
        schilders_leads_mark_klant($config, $id, 1490.0, '2026-12-27T15:00:00+01:00');

        $report = schilders_offline_sync($config, $http);
        assert_same(1, $report['google_uploaded']);
        assert_same(1, $report['meta_uploaded']);

        $googleUrls = [];
        $metaBodies = [];
        $expectedPh = schilders_hash_phone('0612345678');
        assert_same(hash('sha256', '31612345678'), $expectedPh, 'E2: Meta ph zonder +');
        foreach ($calls as $call) {
            if (str_contains($call['url'], 'uploadClickConversions')) {
                $googleUrls[] = $call['url'];
                assert_true(str_contains($call['url'], '/v26/'), 'Google API v26');
                assert_true(str_contains((string) $call['body'], 'gclid_live'));
                assert_true(str_contains((string) $call['body'], '1490'));
                assert_true(str_contains((string) $call['body'], '"adUserData":"GRANTED"'), 'E8 consent');
            }
            if (str_contains($call['url'], 'graph.facebook.com')) {
                $metaBodies[] = $call['body'];
                assert_true(str_contains((string) $call['body'], '"ph"'));
                assert_true(str_contains((string) $call['body'], $expectedPh), 'E2 hashed digits');
                assert_true(!str_contains((string) $call['body'], '0612345678'), 'geen plaintext telefoon');
                assert_true(!str_contains((string) $call['body'], hash('sha256', '+31612345678')), 'geen hash mét +');
            }
        }
        assert_same(1, count($googleUrls));
        assert_same(1, count($metaBodies));

        $lead = schilders_leads_get($config, $id);
        assert_same('uploaded', $lead['google_status']);
        assert_same('uploaded', $lead['meta_status']);
        assert_true(($lead['google_attempts'] ?? 0) >= 1);
        assert_true(($lead['meta_attempts'] ?? 0) >= 1);

        $calls = [];
        $report2 = schilders_offline_sync($config, $http);
        assert_same(0, $report2['google_uploaded']);
        assert_same(0, $report2['meta_uploaded']);
        assert_same(0, count($calls), 'geen tweede upload-calls');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: Meta events_received=0 faalt; ouder dan 7 dagen overgeslagen', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['dry_run'] = false;

    try {
        $idZero = schilders_leads_store_submission($config, [
            'lead_id' => 'meta000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'fbc' => 'fb.1.1.x',
            'email' => 'meta0@test.nl',
        ]);
        schilders_leads_mark_klant($config, $idZero, 10.0, '2026-12-27T12:00:00+01:00');

        $httpZero = static function (string $method, string $url, array $headers, ?string $body): array {
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return ['status' => 200, 'body' => json_encode(['access_token' => 't'])];
            }
            if (str_contains($url, 'uploadClickConversions')) {
                return ['status' => 200, 'body' => json_encode([
                    'results' => [['gclid' => 'x', 'conversionDateTime' => '2026-12-27 12:00:00+01:00']],
                ])];
            }
            if (str_contains($url, 'graph.facebook.com')) {
                return ['status' => 200, 'body' => json_encode(['events_received' => 0])];
            }

            return ['status' => 404, 'body' => 'no'];
        };
        schilders_offline_sync($config, $httpZero);
        $leadZero = schilders_leads_get($config, $idZero);
        assert_same('failed', $leadZero['meta_status']);
        assert_same('events_received_0', $leadZero['last_error']);
        assert_true(($leadZero['meta_attempts'] ?? 0) >= 1);
        assert_same(0, (int) ($leadZero['google_attempts'] ?? 0), 'geen google click → geen google attempt');

        schilders_leads_delete($config, $idZero);

        $idOld = schilders_leads_store_submission($config, [
            'lead_id' => 'oldm000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'fbc' => 'fb.1.1.old',
            'email' => 'old@test.nl',
        ]);
        $oldDate = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))
            ->modify('-10 days')
            ->format('Y-m-d\TH:i:sP');
        schilders_leads_mark_klant($config, $idOld, 20.0, $oldDate);
        // Ontvangst/klik ook in het verleden (anders tilt conversietijd-correctie naar "nu").
        schilders_leads_mutate($config, static function (array $store) use ($idOld, $oldDate): array {
            $store['leads'][$idOld]['ontvangen_op'] = $oldDate;
            $store['leads'][$idOld]['click_ts'] = $oldDate;
            $store['leads'][$idOld]['klant_op'] = $oldDate;

            return $store;
        });

        $called = 0;
        $httpNone = static function () use (&$called): array {
            $called++;

            return ['status' => 500, 'body' => 'should-not-call'];
        };
        $report = schilders_offline_sync($config, $httpNone);
        assert_same(0, $called, 'geen Meta HTTP voor te oude events');
        $leadOld = schilders_leads_get($config, $idOld);
        assert_same('skipped_event_too_old', $leadOld['meta_status']);
        assert_same('event_too_old', $leadOld['last_error']);
        assert_true(str_contains(json_encode($report['errors']), 'event_too_old'));

        $called = 0;
        schilders_offline_sync($config, $httpNone);
        assert_same(0, $called, 'te oud blijft overgeslagen: geen tweede Meta-poging / geen dubbel');
        assert_same('skipped_event_too_old', schilders_leads_get($config, $idOld)['meta_status']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: Rompslomp-waarde excl. btw; Profielbeheer eerste maand (M1/M2/M3)', static function (): void {
    // M1: unit 79, regeltotaal 39,50 → korting telt (39,50), niet unit 79.
    $qM1 = [
        'invoice_lines' => [
            [
                'description' => 'Profielbeheer',
                'price_per_unit' => '79.00',
                'quantity' => 1,
                'price_without_vat' => '39.50',
            ],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qM1) - 39.5) < 0.001, 'M1 korting');

    // M2: Profielbeheer 79 + website 1400 → 1479.
    $qM2 = [
        'invoice_lines' => [
            ['description' => 'Profielbeheer', 'price_without_vat' => '79.00'],
            ['description' => 'Website schilders', 'price_without_vat' => '1400.00'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qM2) - 1479.0) < 0.001, 'M2 som');

    // M3: Digitale Opname 1490 + Profielbeheer 12×79 → 1569.
    $qM3 = [
        'invoice_lines' => [
            ['description' => 'Digitale Opname schilders', 'price_without_vat' => '1490.00'],
            [
                'description' => 'Profielbeheer',
                'price_per_unit' => '79.00',
                'quantity' => 12,
                'price_without_vat' => '948.00',
            ],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qM3) - 1569.0) < 0.001, 'M3 DO + eerste maand');

    $qUnitOnly = [
        'invoice_lines' => [
            ['description' => 'Profielbeheer', 'price_per_unit' => '79', 'quantity' => '3'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qUnitOnly) - 79.0) < 0.001, 'unit zonder without_vat');

    $qDigitale = [
        'invoice_lines' => [
            ['description' => 'Digitale Opname schilders', 'price_without_vat' => '1490.00'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qDigitale) - 1490.0) < 0.001, 'echte offertewaarde');

    $qFallback = [
        'invoice_lines' => [
            ['description' => 'Google-bedrijfsprofiel / profielbeheer', 'vat_percentage' => 21],
        ],
    ];
    assert_true(
        abs(schilders_rompslomp_quotation_value($qFallback) - SCHILDERS_PROFIELBEHEER_MONTHLY_EXCL_BTW) < 0.001,
        'geen bedrag → conservatief €79'
    );

    $qNoQty = [
        'invoice_lines' => [
            ['description' => 'Profielbeheer', 'price_without_vat' => '948.00'],
        ],
    ];
    assert_true(
        abs(schilders_rompslomp_quotation_value($qNoQty) - 79.0) < 0.001,
        '948 zonder quantity → eerste maand €79'
    );

    // Alleen primaire description; terloopse vermelding in extended telt niet als Profielbeheer.
    $qExtended = [
        'invoice_lines' => [
            [
                'description' => 'Website redesign',
                'extended_description' => 'Inclusief Profielbeheer-setup',
                'price_without_vat' => '900.00',
            ],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qExtended) - 900.0) < 0.001, 'extended geen Profielbeheer');

    // Aparte kortingsregel telt mee; som nooit negatief.
    $qDiscount = [
        'invoice_lines' => [
            ['description' => 'Website', 'price_without_vat' => '100'],
            ['description' => 'Korting intro', 'price_without_vat' => '-30'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qDiscount) - 70.0) < 0.001, 'kortingsregel');

    $qNeg = [
        'invoice_lines' => [
            ['description' => 'Correctie', 'price_without_vat' => '-50'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qNeg) - 0.0) < 0.001, 'nooit negatief');

    $qZero = [
        'invoice_lines' => [
            ['description' => 'Profielbeheer', 'price_without_vat' => '0', 'price_per_unit' => '0'],
        ],
    ];
    assert_true(abs(schilders_rompslomp_quotation_value($qZero) - 0.0) < 0.001, 'echt 0 blijft 0');
});

test('schilders offline: conversietijd na klik/lead, nooit in de toekomst', static function (): void {
    $tz = new DateTimeZone('Europe/Amsterdam');
    $now = new DateTimeImmutable('now', $tz);
    // Vaste middag-setup op gisteren: noon 12:00 ligt altijd vóór de lead
    // (15:00), ongeacht hoe vroeg CI vandaag draait.
    $day = $now->modify('-1 day')->setTime(0, 0, 0);
    $noonSameDay = $day->setTime(12, 0, 0);
    $click = $day->setTime(14, 0, 0);
    $received = $day->setTime(15, 0, 0);
    // Noon ligt vóór de middagklik → moet omhoog naar ná de lead.
    assert_true($noonSameDay < $received, 'testdata: noon vóór lead');

    $lead = [
        'click_ts' => $click->format('Y-m-d\TH:i:sP'),
        'ontvangen_op' => $received->format('Y-m-d\TH:i:sP'),
    ];
    $q = ['date' => $received->format('Y-m-d')];
    $dt = schilders_rompslomp_quotation_datetime($q, $lead);
    $ts = strtotime($dt);
    assert_true($ts !== false);
    assert_true($ts > $received->getTimestamp(), 'na lead');
    assert_true($ts <= time() + 2, 'niet in de toekomst');

    $effective = schilders_offline_effective_conversion_time([
        'klant_op' => $noonSameDay->format('Y-m-d\TH:i:sP'),
        'click_ts' => $click->format('Y-m-d\TH:i:sP'),
        'ontvangen_op' => $received->format('Y-m-d\TH:i:sP'),
    ]);
    assert_true(strtotime($effective) > $received->getTimestamp());
    assert_true(strtotime($effective) <= time() + 2);
});

test('schilders offline: google_error en meta_error blijven gescheiden', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['enabled'] = true;
    $config['dry_run'] = false;
    $config['google']['developer_token'] = 'tok';
    $config['google']['oauth_client_id'] = 'cid';
    $config['google']['oauth_client_secret'] = 'sec';
    $config['google']['oauth_refresh_token'] = 'ref';
    $config['meta']['access_token'] = 'meta-tok';
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'err0000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'GclidErrTest0001',
            'fbc' => 'fb.1.1.xxx',
            'email' => 'err@test.nl',
        ]);
        assert_true(is_string($id) && $id !== '');
        schilders_leads_mutate($config, static function (array $store) use ($id): array {
            $store['leads'][$id]['status'] = 'klant';
            $store['leads'][$id]['waarde_excl_btw'] = 79;
            $store['leads'][$id]['klant_op'] = schilders_amsterdam_now();

            return $store;
        });

        $http = static function (string $method, string $url, array $headers, ?string $body): array {
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return ['status' => 200, 'body' => '{"access_token":"at"}'];
            }
            if (str_contains($url, 'googleads.googleapis.com')) {
                return ['status' => 200, 'body' => json_encode([
                    'results' => [[
                        'gclid' => 'GclidErrTest0001',
                        'conversionDateTime' => '2026-12-27 12:00:00+01:00',
                    ]],
                ])];
            }
            if (str_contains($url, 'graph.facebook.com')) {
                return ['status' => 500, 'body' => '{"error":{"message":"boom"}}'];
            }

            return ['status' => 404, 'body' => ''];
        };
        schilders_offline_sync($config, $http);
        $lead = schilders_leads_get($config, $id);
        assert_same('uploaded', $lead['google_status']);
        assert_true(($lead['google_error'] ?? null) === null || $lead['google_error'] === '');
        assert_same('failed', $lead['meta_status']);
        assert_true(is_string($lead['meta_error'] ?? null) && $lead['meta_error'] !== '');
        assert_same($lead['meta_error'], $lead['last_error'], 'last_error blijft bruikbaar');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('schilders offline: google.external slaat PHP-Google over; CLI export/check/ack', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['enabled'] = true;
    $config['dry_run'] = false;
    $config['google']['external'] = true;
    $config['meta']['access_token'] = '';
    $googleCalls = 0;
    $http = static function (string $method, string $url) use (&$googleCalls): array {
        if (str_contains($url, 'googleads') || str_contains($url, 'oauth2.googleapis')) {
            $googleCalls++;
        }

        return ['status' => 200, 'body' => '{"events_received":1}'];
    };
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'ext0000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'GclidExtTest0001',
            'email' => 'ext@test.nl',
            'click_ts' => (new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i:sP'),
        ]);
        schilders_leads_mutate($config, static function (array $store) use ($id): array {
            $store['leads'][$id]['status'] = 'klant';
            $store['leads'][$id]['waarde_excl_btw'] = 79;
            $store['leads'][$id]['klant_op'] = schilders_amsterdam_now();

            return $store;
        });
        $report = schilders_offline_sync($config, $http);
        assert_same(0, $googleCalls, 'geen Google HTTP bij external');
        assert_true($report['google_skipped'] >= 1);

        $preview = schilders_offline_google_export($config, true);
        assert_true($preview['ok']);
        assert_true(count($preview['conversions']) >= 1);
        $row = $preview['conversions'][0];
        assert_same($id, $row['lead_id']);
        assert_true(isset($row['gclid']));
        assert_true(!isset($row['email']));
        assert_true(str_contains((string) $row['conversionAction'], '7964942340'));
        // E8: export neemt consent.adUserData mee, gelijk aan directe upload.
        assert_true(isset($row['consent']) && is_array($row['consent']), 'E8 export consent');
        assert_same('GRANTED', $row['consent']['adUserData'] ?? null, 'E8 export adUserData GRANTED');

        $empty = schilders_offline_google_export(array_merge($config, ['enabled' => false]), false);
        assert_same([], $empty['conversions'], 'disabled zonder preview = leeg');

        $check = schilders_offline_google_check($config, $id);
        assert_true($check['ok'] && $check['allowed']);

        $ack = schilders_offline_google_ack($config, $id, 'uploaded');
        assert_true($ack['ok']);
        assert_same('uploaded', schilders_leads_get($config, $id)['google_status']);

        // Idempotent.
        $ack2 = schilders_offline_google_ack($config, $id, 'uploaded');
        assert_true($ack2['ok']);

        // Ingetrokken: ack zet geen toestemming terug.
        schilders_leads_revoke($config, $id, '');
        $revoked = schilders_leads_get($config, $id);
        assert_true(($revoked['ads_consent'] ?? '') === 'revoked' || ($revoked['email'] ?? '') === '');
        $statusBeforeUploadAck = (string) ($revoked['google_status'] ?? '');
        // L-3: uploaded-ack mag een geweigerde lead niet als uploaded markeren.
        $ackUploadRevoked = schilders_offline_google_ack($config, $id, 'uploaded');
        assert_true($ackUploadRevoked['ok']);
        $afterUploadAck = schilders_leads_get($config, $id);
        assert_true(($afterUploadAck['google_status'] ?? '') !== 'uploaded' || $statusBeforeUploadAck === 'uploaded');
        assert_same($statusBeforeUploadAck, (string) ($afterUploadAck['google_status'] ?? ''), 'L-3: google_status ongewijzigd bij revoked+uploaded');
        $ackFail = schilders_offline_google_ack($config, $id, 'failed', 'connector_error');
        assert_true($ackFail['ok']);
        $after = schilders_leads_get($config, $id);
        assert_true(($after['email'] ?? '') === '');
        assert_true(($after['ads_consent'] ?? '') !== 'granted');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('E8: google_export neemt consent.adUserData GRANTED mee; geweigerde leads blijven eruit', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $granted = schilders_leads_store_submission($config, [
            'lead_id' => 'exporte8granted01',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_export_e8',
            'email' => 'export-e8@test.nl',
        ]);
        schilders_leads_mutate($config, static function (array $store) use ($granted): array {
            $store['leads'][$granted]['status'] = 'klant';
            $store['leads'][$granted]['waarde_excl_btw'] = 79;
            $store['leads'][$granted]['klant_op'] = schilders_amsterdam_now();

            return $store;
        });

        $denied = schilders_leads_store_submission($config, [
            'lead_id' => 'exporte8denied0001',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'denied',
            'gclid' => 'gclid_denied_e8',
            'email' => 'deny-e8@test.nl',
        ]);
        schilders_leads_mutate($config, static function (array $store) use ($denied): array {
            $store['leads'][$denied]['status'] = 'klant';
            $store['leads'][$denied]['waarde_excl_btw'] = 79;
            $store['leads'][$denied]['klant_op'] = schilders_amsterdam_now();
            $store['leads'][$denied]['gclid'] = 'gclid_denied_e8';

            return $store;
        });

        $export = schilders_offline_google_export($config, true);
        assert_true($export['ok']);
        $ids = array_map(static fn(array $row): string => (string) ($row['lead_id'] ?? ''), $export['conversions']);
        assert_true(in_array($granted, $ids, true), 'granted lead in export');
        assert_true(!in_array($denied, $ids, true), 'denied lead niet in export');
        foreach ($export['conversions'] as $row) {
            assert_same('GRANTED', $row['consent']['adUserData'] ?? null, 'E8 elke exportregel GRANTED');
            assert_true(isset($row['conversionAction'], $row['conversionDateTime'], $row['conversionValue'], $row['currencyCode'], $row['orderId']), 'bestaande exportvelden intact');
        }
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

test('schilders CLI: revoke, delete en google_export/check/ack; HTTP weigert CLI-only', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/api/schilders-offline.php');
    assert_true(str_contains($src, 'revoke --lead='));
    assert_true(str_contains($src, 'revoke --email='));
    assert_true(str_contains($src, 'delete --lead='));
    assert_true(str_contains($src, 'browser_revoke'));
    assert_true(str_contains($src, 'schilders_leads_revoke_with_token'));
    assert_true(str_contains($src, 'google_export'));
    assert_true(str_contains($src, 'google_check'));
    assert_true(str_contains($src, 'google_ack'));
    assert_true(str_contains($src, 'cli_only'));
    assert_true(str_contains($src, 'SCHILDERS_OFFLINE_CLI_ONLY_ACTIONS'));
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

test('schilders formulieren: verborgen meetvelden correct geparsed (DOM)', static function (): void {
    $fields = [
        'lead_ref' => 'data-schilders-lead-ref',
        'revoke_token' => 'data-schilders-revoke-token',
        'ads_consent' => 'data-schilders-ads-consent',
        'ads_consent_ts' => 'data-schilders-ads-consent-ts',
        'click_ts' => null,
        'gclid' => null,
        'gbraid' => null,
        'wbraid' => null,
        'fbclid' => null,
        'fbc' => null,
        'fbp' => null,
    ];

    foreach (['schilders/eigen-aanvragen/index.html', 'schilders/voor-niets-rijden/index.html'] as $rel) {
        $path = dirname(__DIR__) . '/' . $rel;
        $html = (string) file_get_contents($path);
        assert_true(str_contains($html, 'name="robots" content="noindex, nofollow"'), $rel . ' noindex');

        // Geen afgekapt <input … zonder > vóór de volgende tag (regressie ads_consent).
        assert_true(
            preg_match('/<input\b[^>]*$/m', $html) !== 1
            || !preg_match('/<input\b[^>\n]*\n\s*</', $html),
            $rel . ' heeft geen afgekapt input-tag'
        );
        assert_true(
            preg_match('/data-schilders-ads-consent\s*\n\s*</', $html) !== 1,
            $rel . ' ads_consent moet op dezelfde regel sluiten'
        );

        $dom = new DOMDocument();
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        assert_true($loaded !== false, $rel . ' parseerbaar');
        $xp = new DOMXPath($dom);
        $forms = $xp->query('//form[@data-form="schilders-voorrang"]');
        assert_same(1, $forms->length, $rel . ' één formulier');

        foreach ($fields as $name => $dataAttr) {
            $nodes = $xp->query('//form[@data-form="schilders-voorrang"]//input[@type="hidden" and @name="' . $name . '"]');
            assert_same(1, $nodes->length, $rel . ' mist of dubbel: ' . $name);
            $el = $nodes->item(0);
            assert_true($el instanceof DOMElement, $rel . ' ' . $name);
            assert_same('', (string) $el->getAttribute('value'), $rel . ' ' . $name . ' leeg value');
            if ($dataAttr !== null) {
                assert_true($el->hasAttribute($dataAttr), $rel . ' ' . $name . ' mist ' . $dataAttr);
            }
            if (in_array($name, ['gclid', 'gbraid', 'wbraid', 'fbclid', 'fbc', 'fbp', 'click_ts'], true)) {
                assert_same($name, (string) $el->getAttribute('data-schilders-click'), $rel . ' ' . $name . ' data-schilders-click');
            }
        }
    }
});

test('script.js: click-ID opslag alleen met advertentietoestemming; browser-revoke', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'jpwc_schilders_click'));
    assert_true(str_contains($js, 'hasJpwcAdsConsent'));
    assert_true(str_contains($js, 'clearSchildersClickStorage'));
    assert_true(str_contains($js, 'jpwc:consent'));
    assert_true(str_contains($js, 'fillSchildersAttributionFields'));
    assert_true(str_contains($js, 'revokeSchildersServerLeadsFromBrowser'));
    assert_true(str_contains($js, 'browser_revoke'));
    assert_true(str_contains($js, 'data-schilders-revoke-token'));
});

test('script.js: click-ID via jpwc_demo_* alleen mét ads-consent; geen BroadcastChannel-deling', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'jpwc_demo_gclid'), 'demolink-param');
    assert_true(str_contains($js, 'jpwc_demo_click_ts'), 'kliktijd-param');
    assert_true(str_contains($js, 'syncSchildersDemoLinks'), 'demolink bijwerken');
    assert_true(str_contains($js, 'applySchildersDemoClickParams'));
    assert_true(str_contains($js, 'readSchildersClickFromDemoReturn'));
    assert_true(str_contains($js, 'wireSchildersClickClearChannel'), 'alleen cleared-kanaal');
    assert_true(str_contains($js, 'BroadcastChannel'), 'cleared via BroadcastChannel');
    assert_true(!str_contains($js, 'requestSchildersClickFromOtherTabs'), 'geen ID-deling');
    assert_true(!str_contains($js, 'type === "request"'), 'geen request-berichten');
    assert_true(!str_contains($js, '__jpwcSchildersClick'), 'geen productietesthaak');
    assert_true(str_contains($js, 'hasJpwcAdsRefusal'), 'weigering respecteren');
    assert_true(str_contains($js, 'scrubLegacySchildersClickPending'), 'legacy pending opruimen');
    assert_true(str_contains($js, 'Oorspronkelijke gclid'), 'landings-URL blijft');
    assert_true(!str_contains($js, 'persistSchildersClickPending'), 'geen pending-schrijven');
    assert_true(!str_contains($js, 'stripSchildersClickIdsFromUrl'), 'geen gclid-URL-strip');
    assert_true(str_contains($js, 'hasJpwcAdsConsent() ? readSchildersClickBag() : {}'), 'demo-params alleen mét ads-consent');
    // L-2: jpwc_demo_* altijd strippen; met toestemming opslaan, zonder alleen tab-geheugen.
    assert_true(str_contains($js, 'stripSchildersDemoClickParamsFromUrl()'), 'L-2 strip bij laden');
    assert_true(str_contains($js, 'if (fromDemo)'), 'demo-return lezen');
    assert_true(str_contains($js, 'persistSchildersClickIds'));
    assert_true(str_contains($js, 'appendSchildersUtm'));
});

test('consent.js: jpwc:consent event voor click-ID sync', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/consent.js');
    assert_true(str_contains($js, 'jpwc:consent'));
});

test('privacyverklaring: offline terugkoppeling in gewone taal (ik-vorm)', static function (): void {
    $html = (string) file_get_contents(dirname(__DIR__) . '/privacyverklaring/index.html');
    assert_true(str_contains($html, 'schilderspagina'));
    assert_true(str_contains($html, 'technische code van'));
    assert_true(!str_contains($html, 'gclid'));
    assert_true(!str_contains($html, 'fbclid'));
    assert_true(!str_contains($html, 'Conversions API'));
    assert_true(str_contains($html, '27 december 2026'));
});

test('contact.php: leadopslag vóór mail, honeypot slaat over', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'schilders_leads_store_submission'));
    assert_true(str_contains($src, 'schilders_leads_mark_sent'));
    assert_true(str_contains($src, 'schilders_form_log'));
    assert_true(str_contains($src, "'sent' => false"));
    assert_true(str_contains($src, 'Lead-id:'));
    assert_true(str_contains($src, 'schilders_phone_from_optional_fields'));
    assert_true(str_contains($src, 'revoke_token'));
    $storePos = strpos($src, 'schilders_leads_store_submission');
    $mailPos = strpos($src, "contact_send_mail('info@jpwebcreation.nl', \$subject, \$body, \$safeEmail)");
    assert_true($storePos !== false && $mailPos !== false && $storePos < $mailPos, 'opslag vóór mail');
    $hp = strpos($src, "clean_input('website', 200) !== ''");
    assert_true($hp !== false);
    $slice = substr($src, (int) $hp, 260);
    assert_true(str_contains($slice, "redirect_with_status('received'"));
    assert_true(!str_contains($slice, 'schilders_leads_store_submission'));
});

test('contact.php: opslagfout breekt verzending niet (try/catch + form log)', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'catch (Throwable $e)'));
    assert_true(str_contains($src, 'schilders_ads_load_config'));
    assert_true(str_contains($src, "schilders_form_log('store_failed'"));
    assert_true(str_contains($src, "schilders_form_log('mail_failed'"));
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
            'revoke_token' => 'testrevoketoken0005',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_store_ok',
            'utm_source' => 'google',
        ]);
        assert_true(
            str_contains($ok['location'], 'contact=success') || str_contains($ok['location'], 'contact=error'),
            'success of mail-error: ' . $ok['location']
        );

        // E11/HOST-2/PC-2: lead staat er ook bij mail-fout; sent volgt de mail.
        $lead = schilders_leads_get($config, 'store0011223344');
        assert_true(is_array($lead), 'lead opgeslagen vóór/ondanks mail');
        assert_same('gclid_store_ok', $lead['gclid']);
        assert_same('leadstore@example.com', $lead['email']);
        assert_same('+31612345678', $lead['phone']);
        assert_same('eigen-aanvragen', $lead['funnel']);
        assert_same('Schildersbedrijf Test', $lead['company'] ?? '');
        assert_same('Haarlem', $lead['postcode_plaats'] ?? '');
        assert_same('0612345678', $lead['profiel_of_telefoon'] ?? '');
        assert_same(hash('sha256', 'testrevoketoken0005'), $lead['revoke_token_hash']);
        if (str_contains($ok['location'], 'contact=success')) {
            assert_true(!empty($lead['sent']), 'sent=true na geslaagde mail');
        } else {
            assert_true(empty($lead['sent']), 'sent=false bij mislukte mail');
        }

        // Rate-limit reset voor tweede echte inzending in dezelfde test.
        @unlink($rateFile);
        $urlOnly = $postLead([
            'form_type' => 'schilders-voorrang',
            'return_to' => '/schilders/eigen-aanvragen/',
            'pijnpunt' => 'eigen-aanvragen',
            'company' => 'Profiel URL BV',
            'postcode_plaats' => 'Haarlem',
            'email' => 'profileurl@example.com',
            'profiel_of_telefoon' => 'https://g.page/r/abc',
            'privacy' => 'accepted',
            'hp_bevestig' => '',
            'lead_ref' => 'purl000011112222',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_purl',
        ]);
        assert_true(
            str_contains($urlOnly['location'], 'contact=success')
            || str_contains($urlOnly['location'], 'contact=error'),
            'tweede inzending success/error: ' . $urlOnly['location']
        );
        $leadUrl = schilders_leads_get($config, 'purl000011112222');
        assert_true(is_array($leadUrl), 'lead met profiel-URL opgeslagen');
        assert_same('', $leadUrl['phone']);
        assert_same('https://g.page/r/abc', $leadUrl['profiel_of_telefoon'] ?? '');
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

test('E2: Meta phone-hash is SHA256 van cijfers zonder +', static function (): void {
    assert_same('+31612345678', schilders_normalize_phone('06-12345678'));
    assert_same(hash('sha256', '31612345678'), schilders_hash_phone('06-12345678'));
    assert_same(hash('sha256', '31612345678'), schilders_hash_phone('+31612345678'));
    assert_true(schilders_hash_phone('+31612345678') !== hash('sha256', '+31612345678'));
});

test('E3: dry-run markeert event_too_old niet definitief; live wel', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['dry_run'] = true;
    $oldDate = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))
        ->modify('-10 days')
        ->format('Y-m-d\TH:i:sP');
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'dryold0011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'fbc' => 'fb.1.1.dry',
            'email' => 'dryold@test.nl',
        ]);
        schilders_leads_mark_klant($config, $id, 20.0, $oldDate);
        schilders_leads_mutate($config, static function (array $store) use ($id, $oldDate): array {
            $store['leads'][$id]['ontvangen_op'] = $oldDate;
            $store['leads'][$id]['click_ts'] = $oldDate;
            $store['leads'][$id]['klant_op'] = $oldDate;

            return $store;
        });
        $report = schilders_offline_sync($config, static fn (): array => ['status' => 500, 'body' => 'no']);
        assert_true($report['meta_skipped'] >= 1, 'dry-run slaat te oude Meta over');
        assert_true(!str_contains(json_encode($report['errors']), 'event_too_old'), 'dry-run geen sync-fout');
        assert_true(!empty($report['ok']), 'dry-run sync blijft ok');
        $lead = schilders_leads_get($config, $id);
        assert_same('pending', $lead['meta_status'], 'dry-run verbrandt Meta-status niet');
        assert_true(($lead['meta_error'] ?? null) === null || $lead['meta_error'] === '');

        // Akkoord/factuur-tijd: approved → detectietijd (nu), niet offertedatum.
        $q = ['status' => 'approved', 'date' => '2020-01-01'];
        $dt = schilders_rompslomp_quotation_datetime($q, [
            'ontvangen_op' => (new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i:sP'),
        ]);
        $ts = strtotime($dt);
        assert_true($ts !== false && (time() - $ts) < 120, 'approved gebruikt nu als akkoordmoment');
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('E7: Google-upload met lege/ongeldige results telt als failed', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    $config['dry_run'] = false;
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'gbad000011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'granted',
            'gclid' => 'gclid_bad_resp',
            'email' => 'gbad@test.nl',
        ]);
        schilders_leads_mark_klant($config, $id, 79.0, schilders_amsterdam_now());
        $http = static function (string $method, string $url, array $headers, ?string $body): array {
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return ['status' => 200, 'body' => json_encode(['access_token' => 't'])];
            }
            if (str_contains($url, 'uploadClickConversions')) {
                return ['status' => 200, 'body' => '{}'];
            }

            return ['status' => 404, 'body' => 'no'];
        };
        schilders_offline_sync($config, $http);
        $lead = schilders_leads_get($config, $id);
        assert_same('failed', $lead['google_status']);
        assert_same('missing_results', $lead['google_error']);
        assert_true(($lead['google_attempts'] ?? 0) >= 1);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('E9: lege click_ts valt terug op ontvangen_op voor 90-dagenvenster', static function (): void {
    $ontvangen = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))
        ->modify('-10 days')
        ->format('Y-m-d\TH:i:sP');
    $klant = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))
        ->format('Y-m-d\TH:i:sP');
    $lead = [
        'click_ts' => '',
        'ontvangen_op' => $ontvangen,
        'klant_op' => $klant,
    ];
    $clickTs = schilders_offline_effective_click_ts($lead);
    assert_same($ontvangen, $clickTs);
    assert_true(schilders_offline_within_click_window($clickTs, $klant, SCHILDERS_CLICK_RETENTION_DAYS));

    $leadOld = [
        'click_ts' => '',
        'ontvangen_op' => (new DateTimeImmutable('-120 days'))->format('Y-m-d\TH:i:sP'),
        'klant_op' => $klant,
    ];
    $oldTs = schilders_offline_effective_click_ts($leadOld);
    assert_true(!schilders_offline_within_click_window($oldTs, $klant, SCHILDERS_CLICK_RETENTION_DAYS));
});

test('E10: testomgeving forceert aparte leads_dir en dry_run', static function (): void {
    $prev = getenv('JPWEB_SCHILDERS_ENV');
    putenv('JPWEB_SCHILDERS_ENV=test');
    try {
        assert_true(schilders_is_test_environment());
        $config = schilders_ads_default_config();
        assert_same(SCHILDERS_LEADS_DIR_TEST, $config['leads_dir']);
        $loaded = schilders_ads_load_config('/nonexistent/schilders-ads-config.php');
        assert_same(SCHILDERS_LEADS_DIR_TEST, $loaded['leads_dir']);
        assert_true(!empty($loaded['dry_run']));
    } finally {
        if ($prev === false) {
            putenv('JPWEB_SCHILDERS_ENV');
        } else {
            putenv('JPWEB_SCHILDERS_ENV=' . $prev);
        }
    }
});

test('E4: browser_ads_attach alleen met revoke_token; weigering wijzigt niets', static function (): void {
    $dir = schilders_leads_test_tmpdir();
    $config = schilders_leads_test_config($dir);
    try {
        $id = schilders_leads_store_submission($config, [
            'lead_id' => 'attch0011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'unknown',
            'company' => 'Attach BV',
            'postcode_plaats' => 'Haarlem',
            'revoke_token' => 'attachrevoketoken01',
            'sent' => false,
        ]);
        $lead = schilders_leads_get($config, $id);
        assert_same('', $lead['gclid']);
        assert_same('unknown', $lead['ads_consent']);

        $denied = schilders_leads_attach_ads_after_consent($config, $id, 'attachrevoketoken01', [
            'ads_consent' => 'denied',
            'gclid' => 'should_not_store',
        ]);
        assert_true(empty($denied['ok']));
        assert_same('', schilders_leads_get($config, $id)['gclid']);

        $wrong = schilders_leads_attach_ads_after_consent($config, $id, 'wrongrevoketoken0001', [
            'ads_consent' => 'granted',
            'gclid' => 'stolen',
        ]);
        assert_true(empty($wrong['ok']));
        assert_same('', schilders_leads_get($config, $id)['gclid']);

        $ok = schilders_leads_attach_ads_after_consent($config, $id, 'attachrevoketoken01', [
            'ads_consent' => 'granted',
            'ads_consent_ts' => schilders_amsterdam_now(),
            'gclid' => 'gclid_after',
            'fbclid' => 'fbclid_after',
            'click_ts' => '2026-12-27T12:00:00+01:00',
        ]);
        assert_true(!empty($ok['ok']));
        $updated = schilders_leads_get($config, $id);
        assert_same('granted', $updated['ads_consent']);
        assert_same('gclid_after', $updated['gclid']);
        assert_same('fbclid_after', $updated['fbclid']);
        assert_same('Attach BV', $updated['company']);
    } finally {
        schilders_leads_test_rmtree($dir);
    }
});

test('E11: form log formaat zonder PII; HOST-2 geen duplicaat op retry', static function (): void {
    require_once dirname(__DIR__) . '/lib/schilders_form_log.php';
    $base = sys_get_temp_dir() . '/jpweb-formlog-' . bin2hex(random_bytes(4));
    mkdir($base, 0700);
    $leads = $base . '/schilders-leads';
    mkdir($leads, 0700);
    $cfg = ['leads_dir' => $leads];
    try {
        assert_true(schilders_form_log('mail_failed', 'eigen-aanvragen', $cfg));
        $log = $base . '/schilders-form.log';
        assert_true(is_file($log));
        $line = trim((string) file_get_contents($log));
        assert_true((bool) preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2} schilders form error mail_failed funnel=eigen-aanvragen$/',
            $line
        ), 'formaat: ' . $line);
        assert_true(!str_contains($line, '@') && !str_contains($line, '06'));

        $config = schilders_leads_test_config($leads);
        $id1 = schilders_leads_store_submission($config, [
            'lead_id' => 'host200011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'unknown',
            'company' => 'Host2 BV',
            'sent' => false,
        ]);
        $id2 = schilders_leads_store_submission($config, [
            'lead_id' => 'host200011112222',
            'funnel' => 'eigen-aanvragen',
            'ads_consent' => 'unknown',
            'company' => 'Andere Naam',
            'sent' => true,
        ]);
        assert_same($id1, $id2);
        assert_same(1, count(schilders_leads_read($config)['leads']));
        $lead = schilders_leads_get($config, $id1);
        assert_same('Host2 BV', $lead['company'], 'bestaande company blijft');
        assert_true(!empty($lead['sent']), 'sent=true op retry');
    } finally {
        schilders_leads_test_rmtree($base);
    }
});

test('E5/PAG: geen kruislinks tussen schilderspagina\'s', static function (): void {
    $eigen = (string) file_get_contents(dirname(__DIR__) . '/schilders/eigen-aanvragen/index.html');
    $voor = (string) file_get_contents(dirname(__DIR__) . '/schilders/voor-niets-rijden/index.html');
    assert_true(!str_contains($eigen, 'Bekijk Digitale Opname'));
    assert_true(!str_contains($eigen, '/schilders/voor-niets-rijden/">Bekijk'));
    assert_true(!str_contains($voor, 'Bekijk Profielbeheer'));
    assert_true(!str_contains($voor, '/schilders/eigen-aanvragen/">Bekijk'));
    assert_true(!str_contains($eigen, 'schilders-crosslink'));
    assert_true(!str_contains($voor, 'schilders-crosslink'));
});

test('E12: script vernieuwt lead_ref na success', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'renewSchildersLeadRefAfterSuccess'));
    assert_true(str_contains($js, 'attachSchildersClickIdsAfterConsent'));
    assert_true(str_contains($js, 'browser_ads_attach'));
    assert_true(str_contains($js, 'get("contact") !== "success"'));
});

test('E4: late attach alleen voor pending lead van deze aanvraag', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'jpwc_schilders_attach_pending'));
    assert_true(str_contains($js, 'rememberSchildersAttachPending'));
    assert_true(str_contains($js, 'readSchildersAttachPending'));
    assert_true(str_contains($js, 'clearSchildersAttachPending'));
    // Mag niet meer alle revoke-paren uit localStorage nalopen.
    $attachPos = strpos($js, 'const attachSchildersClickIdsAfterConsent');
    assert_true($attachPos !== false);
    $nextFn = strpos($js, "\nconst ", $attachPos + 10);
    $attachBody = $nextFn === false
        ? substr($js, $attachPos)
        : substr($js, $attachPos, $nextFn - $attachPos);
    assert_true(str_contains($attachBody, 'readSchildersAttachPending'));
    assert_true(!str_contains($attachBody, 'SCHILDERS_REVOKE_STORAGE'));
    assert_true(!str_contains($attachBody, 'forEach((row)'));
    assert_true(str_contains($js, 'rememberSchildersAttachPending(leadInput.value, revokeInput.value)'));
});

test('E4: click-ID fragment overleeft 303 zonder storage vóór toestemming', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'jpwc_sclk'));
    assert_true(str_contains($js, 'buildSchildersClickFragment'));
    assert_true(str_contains($js, 'adoptSchildersClickFragmentIntoMemory'));
    assert_true(str_contains($js, 'applySchildersClickFragmentToFormAction'));
    assert_true(str_contains($js, 'applySchildersClickFragmentToFormAction(form)'));
    assert_true(str_contains($js, '__jpwc_sclk_mem'));
    // Weigering wist ook pending attach.
    $consentPos = strpos($js, 'window.addEventListener("jpwc:consent"');
    assert_true($consentPos !== false);
    $consentBlock = substr($js, $consentPos, 900);
    assert_true(str_contains($consentBlock, 'clearSchildersAttachPending'));
});

test('E4: synchroon head-script stript jpwc_sclk vóór GTM op beide schilderspagina\'s', static function (): void {
    $root = dirname(__DIR__);
    $build = (string) file_get_contents($root . '/tools/build_schilders_pages.py');
    assert_true(str_contains($build, 'SCHILDERS_CLICK_FRAGMENT_BOOT'));
    assert_true(str_contains($build, '__jpwc_sclk_mem'));
    foreach ([
        '/schilders/eigen-aanvragen/index.html',
        '/schilders/voor-niets-rijden/index.html',
    ] as $rel) {
        $html = (string) file_get_contents($root . $rel);
        $bootPos = strpos($html, "var FLAG = 'jpwc_sclk'");
        $gtmPos = strpos($html, 'googletagmanager.com/gtm.js');
        $consentPos = strpos($html, "gtag('consent', 'default'");
        assert_true($bootPos !== false, $rel . ': mist head-boot');
        assert_true($gtmPos !== false, $rel . ': mist GTM');
        assert_true($consentPos !== false, $rel . ': mist consent-default');
        assert_true($bootPos < $consentPos, $rel . ': boot moet vóór consent-default');
        assert_true($bootPos < $gtmPos, $rel . ': boot moet vóór GTM');
        assert_true(str_contains($html, 'window.__jpwc_sclk_mem'));
        $bootEnd = strpos($html, '</script>', $bootPos);
        assert_true($bootEnd !== false, $rel . ': boot script einde');
        $boot = substr($html, $bootPos, $bootEnd - $bootPos);
        assert_true(!str_contains($boot, 'dataLayer'), $rel . ': boot mag dataLayer niet raken');
    }
});

test('cache-bust: script.js overal op v=53', static function (): void {
    $root = dirname(__DIR__);
    $build = (string) file_get_contents($root . '/tools/build_schilders_pages.py');
    assert_true(str_contains($build, 'SCRIPT_V = "53"'));
    assert_true(str_contains($build, 'SCHILDERS_CSS_V = "34"'));
    assert_true(str_contains($build, 'CONSENT_V = "15"'));
    foreach ([
        '/index.html',
        '/schilders/eigen-aanvragen/index.html',
        '/schilders/voor-niets-rijden/index.html',
        '/404.html',
    ] as $rel) {
        $html = (string) file_get_contents($root . $rel);
        assert_true(str_contains($html, 'script.js?v=53'), $rel . ' mist v=53');
        assert_true(!str_contains($html, 'script.js?v=52'), $rel . ' heeft nog v=52');
    }
});
