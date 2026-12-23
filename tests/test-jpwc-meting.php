<?php

declare(strict_types=1);

/**
 * JPWC-meting: korte links (/s/<slug>), Consent Mode v2 + GTM en jpwc-meet.js.
 * Included from tests/run.php.
 */

/** Real HTTP via PHP's built-in server (CLI does not keep header state). */
function meting_short_request(string $dir, string $slug, string $method = 'GET', string $ua = 'Mozilla/5.0 (Macintosh) Safari/605.1'): array
{
    static $port = null, $proc = null, $currentDir = null;
    if ($proc === null || $currentDir !== $dir) {
        if ($proc !== null) {
            proc_terminate($proc);
            proc_close($proc);
        }
        $port = random_int(20000, 40000);
        $router = sys_get_temp_dir() . '/meting-router-' . $port . '.php';
        file_put_contents($router, '<?php $_GET["slug"] = rawurldecode(substr(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH), 3)); require ' . var_export(dirname(__DIR__) . '/s/index.php', true) . ';');
        $proc = proc_open(['php', '-S', '127.0.0.1:' . $port, $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['WEEKBOARD_DATA_DIR' => $dir, 'PATH' => (string) getenv('PATH')]);
        $currentDir = $dir;
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
            usleep(100000);
        }
    }
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => $ua === '' ? '' : 'User-Agent: ' . $ua . "\r\n", 'follow_location' => 0, 'ignore_errors' => true]]);
    @file_get_contents('http://127.0.0.1:' . $port . '/s/' . rawurlencode($slug), false, $ctx);
    $headers = $http_response_header ?? [];
    preg_match('~ (\d{3})~', $headers[0] ?? '', $m);
    $location = '';
    $clean = [];
    foreach ($headers as $h) {
        $clean[] = $h;
        if (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, 9));
        }
    }
    return ['status' => (int) ($m[1] ?? 0), 'headers' => $clean, 'location' => $location];
}

function meting_fixture(callable $fn): void
{
    $dir = sys_get_temp_dir() . '/meting-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir . '/korte-links.json', json_encode([
        'versie' => 1,
        'bijgewerkt' => null,
        'links' => [
            'fb-1' => ['doel' => 'https://jpwebcreation.nl/profielcheck/', 'utm_source' => 'facebook', 'utm_medium' => 'social', 'utm_campaign' => 'dec'],
            'q1' => ['doel' => 'https://jpwebcreation.nl/profielbeheer/?a=1#aanmelden', 'utm_source' => 'linkedin', 'utm_medium' => 'post', 'utm_campaign' => 'x'],
            'evil' => ['doel' => 'https://evil.example/', 'utm_source' => 'x'],
            'evil2' => ['doel' => 'https://jpwebcreation.nl.evil.example/', 'utm_source' => 'x'],
            'ok-demo' => ['doel' => 'https://acme.voorbeeld.jpwebcreation.nl/', 'utm_source' => 'x'],
        ],
    ]));
    try {
        $fn($dir);
    } finally {
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
    }
}

function meting_opens(string $dir, string $slug): int
{
    $d = json_decode((string) file_get_contents($dir . '/korte-links.json'), true);
    return (int) ($d['links'][$slug]['opens'] ?? 0);
}

test('korte link: 302 met UTM, no-store en noindex', static function (): void {
    meting_fixture(static function (string $dir): void {
        $r = meting_short_request($dir, 'FB-1');
        assert_same(302, $r['status']);
        assert_same('https://jpwebcreation.nl/profielcheck/?utm_source=facebook&utm_medium=social&utm_campaign=dec', $r['location']);
        assert_true(in_array('Cache-Control: no-store', $r['headers'], true), 'no-store');
        assert_true(in_array('X-Robots-Tag: noindex, nofollow', $r['headers'], true), 'noindex');
    });
});

test('korte link: bestaande query en fragment blijven intact', static function (): void {
    meting_fixture(static function (string $dir): void {
        $r = meting_short_request($dir, 'q1');
        assert_same('https://jpwebcreation.nl/profielbeheer/?a=1&utm_source=linkedin&utm_medium=post&utm_campaign=x#aanmelden', $r['location']);
    });
});

test('korte link: telt alleen menselijke GET-opens', static function (): void {
    meting_fixture(static function (string $dir): void {
        meting_short_request($dir, 'fb-1');
        meting_short_request($dir, 'fb-1');
        assert_same(2, meting_opens($dir, 'fb-1'));
        $d = json_decode((string) file_get_contents($dir . '/korte-links.json'), true);
        date_default_timezone_set('Europe/Amsterdam');
        assert_same(2, $d['links']['fb-1']['opens_per_dag'][date('Y-m-d')]);
        meting_short_request($dir, 'fb-1', 'HEAD');
        meting_short_request($dir, 'fb-1', 'GET', '');
        foreach (['facebookexternalhit/1.1', 'LinkedInBot/1.0', 'curl/8.0', 'Mozilla/5.0 HeadlessChrome', 'WhatsApp/2.23', 'python-requests/2.31'] as $ua) {
            $r = meting_short_request($dir, 'fb-1', 'GET', $ua);
            assert_same(302, $r['status']);
        }
        assert_same(2, meting_opens($dir, 'fb-1'), 'bots/HEAD/lege UA tellen niet mee');
        assert_true(!is_file($dir . '/korte-links.json.tmp'), 'geen .tmp achtergebleven');
    });
});

test('korte link: onbekende of ongeldige slug geeft 404', static function (): void {
    meting_fixture(static function (string $dir): void {
        foreach (['bestaat-niet', '../etc', '-x', str_repeat('a', 42), ''] as $slug) {
            $r = meting_short_request($dir, $slug);
            assert_same(404, $r['status'], $slug);
            assert_same('', $r['location']);
            assert_true(in_array('X-Robots-Tag: noindex, nofollow', $r['headers'], true), 'noindex op 404');
        }
    });
});

test('korte link: geen open redirect buiten de allowlist', static function (): void {
    meting_fixture(static function (string $dir): void {
        assert_same(404, meting_short_request($dir, 'evil')['status']);
        assert_same(404, meting_short_request($dir, 'evil2')['status']);
        assert_same(302, meting_short_request($dir, 'ok-demo')['status']);
    });
});

test('.htaccess: rewrite voor /s/<slug> staat binnen mod_rewrite-blok', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/.htaccess');
    $rule = 'RewriteRule ^s/([a-z0-9_-]+)/?$ s/index.php?slug=$1 [L,QSA,NC]';
    $pos = strpos($src, $rule);
    assert_true($pos !== false, 'rule aanwezig');
    $open = strrpos(substr($src, 0, $pos), '<IfModule mod_rewrite.c>');
    $close = strpos($src, '</IfModule>', $pos);
    assert_true($open !== false && $close !== false && strpos(substr($src, $open, $pos - $open), '</IfModule>') === false);
});

/** Render a page route and return its HTML. */
function meting_page_html(string $page, array $get = []): string
{
    $code = 'ob_start(); http_response_code(200); putenv("JPWEB_AI_SCAN_MAIL_DRY_RUN=1");'
        . '$_SERVER = ' . var_export(['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '192.0.2.10', 'HTTP_HOST' => 'jpwebcreation.nl'], true) . ';'
        . '$_GET = ' . var_export($get, true) . '; $_POST = [];'
        . 'require ' . var_export(dirname(__DIR__) . '/' . $page . '/index.php', true) . '; echo ob_get_clean();';
    return (string) shell_exec('php -d display_errors=stderr -r ' . escapeshellarg($code));
}

foreach (['profielbeheer', 'profielcheck'] as $page) {
    test("$page: Consent Mode v2 default denied, GTM en jpwc-meet.js", static function () use ($page): void {
        $html = meting_page_html($page);
        $head = (string) substr($html, 0, (int) strpos($html, '</head>'));
        foreach (['analytics_storage: \'denied\'', 'ad_storage: \'denied\'', 'ad_user_data: \'denied\'', 'ad_personalization: \'denied\'', "localStorage.getItem('jpwc_consent')", 'GTM-WQ8RDBNK', 'googletagmanager.com/gtm.js'] as $needle) {
            assert_true(str_contains($head, $needle), "head mist $needle");
        }
        assert_true(strpos($head, "'consent', 'default'") < strpos($head, 'gtm.js'), 'consent default vóór GTM');
        assert_true(str_contains($html, 'src="/assets/js/jpwc-meet.js"') && str_contains($html, 'data-pagina="' . $page . '"'), 'meet-script');
        assert_true(is_file(dirname(__DIR__) . '/assets/js/jpwc-meet.js'));
    });
}
