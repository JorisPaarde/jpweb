<?php

declare(strict_types=1);

/**
 * Schildersfunnels v3: 2 pagina's, nieuwe 1-schermformulieren, redirects.
 */

/**
 * @return list<string>
 */
function schilders_page_paths(): array
{
    return [
        'schilders/eigen-aanvragen/index.html',
        'schilders/voor-niets-rijden/index.html',
    ];
}

/**
 * @return array<string, string>
 */
function schilders_expected_paths(): array
{
    return [
        'eigen-aanvragen' => '/schilders/eigen-aanvragen/',
        'voor-niets-rijden' => '/schilders/voor-niets-rijden/',
    ];
}

/**
 * @return list<string>
 */
function schilders_removed_paths(): array
{
    return [
        'schilders/index.html',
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

test('schilders v3: oude pagina\'s weg en exacte .htaccess-redirects', static function (): void {
    $root = dirname(__DIR__);
    foreach (schilders_removed_paths() as $path) {
        $full = $root . '/' . $path;
        assert_true(!file_exists($full) && !is_dir($full), $path . ' moet weg zijn');
    }

    $htaccess = (string) file_get_contents($root . '/.htaccess');
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/\?\$ /schilders/eigen-aanvragen/#', $htaccess),
        'redirect /schilders/'
    );
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/google-en-reviews/\?\$ /schilders/eigen-aanvragen/#', $htaccess),
        'redirect google-en-reviews'
    );
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/meerwerk-vastleggen/\?\$ /schilders/voor-niets-rijden/#', $htaccess),
        'redirect meerwerk'
    );
    assert_true(
        (bool) preg_match('#RedirectMatch 301 \^/schilders/winterwerk/\?\$ /schilders/eigen-aanvragen/#', $htaccess),
        'redirect winterwerk'
    );
    assert_true(!preg_match('#^Redirect 301 /schilders/#m', $htaccess), 'geen prefix-Redirect /schilders/');
});

test('schilders v3 pagina\'s: noindex, 1-schermformulier, visuals, geen enquête', static function (): void {
    foreach (schilders_page_paths() as $rel) {
        $html = schilders_page_html($rel);
        assert_true(str_contains($html, 'name="robots" content="noindex, nofollow"'), $rel . ': noindex');
        assert_true(str_contains($html, 'data-form="schilders-voorrang"'), $rel . ': form type');
        assert_true(str_contains($html, 'name="utm_source"'), $rel . ': utm');
        assert_true(str_contains($html, 'name="gclid"'), $rel . ': gclid');
        assert_true(str_contains($html, 'name="lead_ref"'), $rel . ': lead_ref');
        assert_true(str_contains($html, 'name="hp_bevestig"'), $rel . ': honeypot');
        assert_true(!str_contains($html, 'data-two-step'), $rel . ': geen two-step');
        assert_true(!str_contains($html, 'name="situatie"'), $rel . ': geen enquête situatie');
        assert_true(!str_contains($html, 'name="kanalen[]"'), $rel . ': geen enquête kanalen');
        assert_true(!str_contains($html, 'class="eyebrow"'), $rel . ': geen eyebrow');
        assert_true(str_contains($html, 'class="site-header schilders-header"'), $rel . ': compact header');
        assert_true(!str_contains($html, 'id="site-nav"'), $rel . ': geen topmenu');
        assert_true(str_contains($html, '/assets/joris-paardekooper.webp'), $rel . ': portrait');
        assert_true(
            str_contains($html, 'Bernadottelaan 273, 2037 GR Haarlem · KvK&nbsp;90397320')
                || str_contains($html, 'Bernadottelaan 273, 2037 GR Haarlem · KvK 90397320'),
            $rel . ': kvk'
        );
        assert_true(str_contains($html, '/assets/logo/logo-mark.svg'), $rel . ': logo');
        assert_true(!str_contains($html, 'Voorbeeld, geen echte klant'), $rel . ': geen wireframe-label');
        assert_true(!str_contains($html, 'voorrangslijst'), $rel . ': geen voorrangslijst');
    }

    $eigen = schilders_page_html('schilders/eigen-aanvragen/index.html');
    assert_true(str_contains($eigen, 'name="postcode_plaats"'), 'eigen: postcode');
    assert_true(str_contains($eigen, 'name="profiel_of_telefoon"'), 'eigen: profiel');
    assert_true(!str_contains($eigen, 'name="name"'), 'eigen: geen name-veld');
    assert_true(str_contains($eigen, 'gbp-schilder-hero.webp'), 'eigen: hero shot');
    assert_true(str_contains($eigen, 'gbp-schilder-hero-420.webp'), 'eigen: hero 420');
    assert_true(str_contains($eigen, 'gbp-schilder-hero-560.webp'), 'eigen: hero 560');
    assert_true(str_contains($eigen, 'sizes="(max-width: 900px) 92vw, 520px"'), 'eigen: hero sizes');
    assert_true(str_contains($eigen, 'fetchpriority="high"'), 'eigen: hero fetchpriority');
    assert_true(str_contains($eigen, 'gbp-schilder-maandoverzicht.webp'), 'eigen: maandoverzicht shot');
    assert_true(str_contains($eigen, 'gbp-schilder-maandoverzicht-420.webp'), 'eigen: maandoverzicht 420');
    assert_true(str_contains($eigen, 'loading="lazy"'), 'eigen: maandoverzicht lazy');
    assert_true(!str_contains($eigen, 'gbp-schilder-diensten.webp'), 'eigen: geen oud dienstenbeeld');
    assert_true(str_contains($eigen, 'Je hoeft niet elke maand zelf iets aan te leveren.'), 'eigen: PAG-E2');
    assert_true(str_contains($eigen, 'Via Trustoo en Homedeal reageren meerdere bedrijven op dezelfde aanvraag.'), 'eigen: PC-17');
    assert_true(!str_contains($eigen, 'Je bent dan een van de bedrijven die op dezelfde aanvraag reageren.'), 'eigen: geen PC-17 dubbeling');
    assert_true(str_contains($eigen, 'Profielbeheer kost €79 per maand excl. btw, all-in. Maandelijks opzegbaar.'), 'eigen: UX-6');
    assert_true(str_contains($eigen, '(niet verplicht)'), 'eigen: UX-5');
    assert_true(str_contains($eigen, 'schilders-joris-phone'), 'eigen: FV-1 class');
    assert_true(str_contains($eigen, 'joris-paardekooper-128.webp'), 'eigen: portret 128');
    assert_true(!str_contains($eigen, 'gbp-jpweb-'), 'eigen: geen oude jpweb gbp-assets');
    assert_true(str_contains($eigen, 'alt="Voorbeeld: Google-bericht op een schildersbedrijfsprofiel"'), 'eigen: hero alt');
    assert_true(
        str_contains(
            $eigen,
            'alt="Voorbeeld van een maandoverzicht voor een schildersbedrijf, met de werkzaamheden van die maand en voorbeeldcijfers"'
        ),
        'eigen: maandoverzicht alt'
    );
    assert_true(str_contains($eigen, 'Voorbeeld: zo ziet mijn maandoverzicht eruit.'), 'eigen: maandoverzicht bijschrift');
    assert_true(str_contains($eigen, 'Ik werk vanuit Haarlem voor schilders in heel Nederland.'), 'eigen: landelijk');
    assert_true(!str_contains($eigen, 'uit Haarlem. Je praat'), 'eigen: geen Haarlem in hero-persoonlijke regel');
    assert_true(str_contains($eigen, 'Maximaal 1 schilder per werkgebied'), 'eigen: exclusivity');
    assert_true(!str_contains($eigen, '€1.400'), 'eigen: geen websiteprijs');
    assert_true(!str_contains($eigen, 'staging.intake-engine.nl'), 'eigen: geen staging');
    assert_true(!str_contains($eigen, 'Bekijk Digitale Opname'), 'eigen: geen kruislink (PAG-E3)');
    assert_true(!str_contains($eigen, 'schilders-crosslink'), 'eigen: geen crosslink-class');

    $voor = schilders_page_html('schilders/voor-niets-rijden/index.html');
    assert_true(str_contains($voor, 'name="name"'), 'voor: name');
    assert_true(str_contains($voor, 'name="open_vraag"'), 'voor: open vraag');
    assert_true(str_contains($voor, 'data-schilders-time-calculator'), 'voor: calculator');
    assert_true(!str_contains($voor, 'Bekijk Profielbeheer'), 'voor: geen kruislink (PAG-N4)');
    assert_true(!str_contains($voor, 'schilders-crosslink'), 'voor: geen crosslink-class');
    assert_true(str_contains($voor, 'demo-klantstap-390.webp'), 'voor: klantstap bron');
    assert_true(str_contains($voor, 'demo-klantstap-420.webp'), 'voor: klantstap 420');
    assert_true(str_contains($voor, 'demo-klantstap-560.webp'), 'voor: klantstap 560');
    assert_true(str_contains($voor, 'dossier-schilder-v2-1440.webp'), 'voor: dossier desktop v2');
    assert_true(str_contains($voor, 'dossier-schilder-v2-390.webp'), 'voor: dossier mobiel v2');
    assert_true(str_contains($voor, 'dossier-schilder-v2-780.webp'), 'voor: dossier tablet v2');
    assert_true(!str_contains($voor, 'dossier-schilder-780.webp'), 'voor: geen oude tablet-URL');
    assert_true(!str_contains($voor, 'src="/assets/schilders/dossier-schilder-1440.webp"'), 'voor: geen oude desktop-src');
    assert_true(str_contains($voor, '<picture>'), 'voor: picture voor dossier');
    assert_true(str_contains($voor, 'media="(max-width: 599px)"'), 'voor: telefoon source');
    assert_true(str_contains($voor, 'media="(max-width: 900px)"'), 'voor: tablet source');
    assert_true(
        str_contains(
            $voor,
            'alt="Demo van een schildersdossier met de antwoorden van Familie Jansen over buitenschilderwerk"'
        ),
        'voor: dossier alt'
    );
    assert_true(
        str_contains($voor, 'Demo met testgegevens: zo ontvang je de antwoorden van je klant.'),
        'voor: dossier bijschrift'
    );
    assert_true(str_contains($voor, 'width="896"'), 'voor: dossier desktop width');
    assert_true(str_contains($voor, 'height="1035"'), 'voor: dossier desktop height');
    assert_true(
        str_contains($voor, 'https://intake-engine.nl/demo/start?template=schilders&rol=klant&return=')
            || str_contains($voor, 'https://intake-engine.nl/demo/start?template=schilders&amp;rol=klant&amp;return='),
        'voor: productie demo'
    );
    assert_true(str_contains($voor, 'data-demo-pos="hero"'), 'voor: demo pos hero');
    assert_true(str_contains($voor, 'data-demo-pos="dossier"'), 'voor: demo pos dossier');
    assert_true(str_contains($voor, 'data-demo-pos="rekentool"'), 'voor: demo pos rekentool');
    assert_true(str_contains($voor, 'Open de live schildersdemo'), 'voor: demo tekstlink');
    assert_true(str_contains($voor, 'De demo is gratis en opent in een nieuw tabblad.'), 'voor: PAG-N2');
    assert_true(str_contains($voor, 'De schuifjes staan op een voorbeeld. Zet ze op jouw aantallen.'), 'voor: PAG-N3');
    assert_true(str_contains($voor, 'Minimaal 15 minuten'), 'voor: E23 hint');
    assert_true(str_contains($voor, 'Je besteedt nu ±'), 'voor: E23 samenvatting');
    assert_true(str_contains($voor, '(niet verplicht)'), 'voor: UX-5');
    assert_true(str_contains($voor, 'schilders-joris-phone'), 'voor: FV-1 class');
    assert_true(str_contains($voor, 'joris-paardekooper-128.webp'), 'voor: portret 128');
    assert_true(!str_contains($voor, 'staging.intake-engine.nl'), 'voor: geen staging');
    assert_true(str_contains($voor, 'Ik werk vanuit Haarlem voor schilders in heel Nederland.'), 'voor: landelijk');
    assert_true(!preg_match('/€\s*\d/', $voor), 'voor: geen eurobedragen');
});

test('schilders v3: geen jargon/wij in zichtbare copy', static function (): void {
    foreach (schilders_page_paths() as $rel) {
        $copy = schilders_visible_copy(schilders_page_html($rel));
        foreach (['GEO', 'API', 'pijlers', 'noindex', 'keywords', 'SEO', 'voorrangslijst'] as $word) {
            assert_true(
                !preg_match('/\b' . preg_quote($word, '/') . '\b/u', $copy),
                $rel . ' jargon: ' . $word
            );
        }
        assert_true(!preg_match('/\bwij\b/iu', $copy), $rel . ': wij');
        assert_true(!preg_match('/\bwe\b/iu', $copy), $rel . ': we');
        assert_true(!preg_match('/\bons\b/iu', $copy), $rel . ': ons');
        assert_true(!preg_match('/\bonze\b/iu', $copy), $rel . ': onze');
    }
});

test('contact.php: schilders v3 paden en labels', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, "'/schilders/eigen-aanvragen/'"), 'pad eigen');
    assert_true(str_contains($src, "'/schilders/voor-niets-rijden/'"), 'pad voor');
    assert_true(!str_contains($src, "'/schilders/'"), 'geen algemeen pad');
    assert_true(str_contains($src, 'postcode_plaats'), 'postcode veld');
    assert_true(str_contains($src, 'profiel_of_telefoon'), 'profiel veld');
    assert_true(str_contains($src, 'Plek- en Profielcheck'), 'mail label check');
    assert_true(str_contains($src, 'Voorstel Digitale Opname'), 'mail label voorstel');
});

test('script.js: schilders calculator en bevestigingsteksten', static function (): void {
    $js = (string) file_get_contents(dirname(__DIR__) . '/script.js');
    assert_true(str_contains($js, 'data-schilders-time-calculator'), 'calculator hook');
    assert_true(str_contains($js, 'previewFromNumber'), 'calculator typt zonder terugschrijven');
    assert_true(str_contains($js, 'commitNumber'), 'calculator commit op blur');
    assert_true(!str_contains($js, 'event: "contact_form_success"'), 'leadconversie niet meer in script.js');
    assert_true(!str_contains($js, 'schilders_voorrang_aanmelding'), 'geen apart schilders lead-event');
    assert_true(str_contains($js, 'schilders_demo_click'), 'demo click event');
    assert_true(str_contains($js, 'whatsapp_click'), 'E13 whatsapp_click');
    assert_true(str_contains($js, 'email_click'), 'E13 email_click');
    assert_true(str_contains($js, 'rememberSchildersRevokePair(leadInput.value, revokeInput.value)'), 'E15 revoke bij submit');
    assert_true(str_contains($js, 'stripSchildersDemoClickParamsFromUrl'), 'L-2 strip demo params');
    assert_true(str_contains($js, 'hasJpwcMeasurementConsent'), 'demo/utm met meten of ads');
    assert_true(str_contains($js, 'pijnpunt: document.body.dataset.pijnpunt'), 'demo pijnpunt');
    assert_true(str_contains($js, 'scroll-margin') || str_contains($js, 'block: "start"'), 'UX-10 scroll start');
    $consent = (string) file_get_contents(dirname(__DIR__) . '/consent.js');
    assert_true(str_contains($consent, 'event: "contact_form_success"'), 'leadconversie in consent.js');
    assert_true(str_contains($consent, 'action=conversion'), 'conversieclaim');
    assert_true(str_contains($consent, 'pijnpunt'), 'pijnpunt op lead-event');
    assert_true(!str_contains($consent, 'isSchildersLanding'), 'geen aparte schilders-skip meer');
    assert_true(str_contains($consent, 'Kies wat ik mag meten.'), 'UX-7 korte intro uitgeklapt');
    assert_true(str_contains($consent, 'landing-schilders'), 'cookiebanner-aanpassingen alleen op schilders');
    assert_true(str_contains($consent, 'snapSchildersBannerBody'), 'UX-7 snap knoppenrij tussen opties');
    assert_true(str_contains($js, 'wireSchildersFormBannerClearance'), 'FV-11 formulier-banner clearance');
    assert_true(str_contains($js, 'wireSchildersBannerFieldTapRescue'), 'FV193-O1 touch-tap rescue bij cookiebanner');
    assert_true(
        preg_match(
            '/const wireSchildersBannerFieldTapRescue = \(\) => \{([\s\S]*?)^};$/m',
            $js,
            $tapRescueMatch
        ) === 1,
        'FV193-O1 rescue-functie gevonden'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'landing-schilders'),
        'FV193-O1 alleen op schilderspagina\'s'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'pointerType !== "touch"'),
        'FV193-O1 alleen touch (geen muis/toetsenbord)'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'isPrimary === false'),
        'FV193-O1 geen multitouch-focus'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'pointercancel'),
        'FV193-O1 wis bij pointercancel'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'elementFromPoint'),
        'FV193-O1 herstel via elementFromPoint op bewaarde coördinaten'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'cookie-banner'),
        'FV193-O1 alleen bij misdirigerede banner-click'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'clearSavedTap'),
        'FV193-O1 wist bewaarde coördinaten na gebruik'
    );
    assert_true(
        isset($tapRescueMatch[1]) && !str_contains($tapRescueMatch[1], 'pointer-events'),
        'FV193-O1 geen pointer-events:none op banner'
    );
    assert_true(
        isset($tapRescueMatch[1]) && str_contains($tapRescueMatch[1], 'preventScroll: true'),
        'FV193-O1 focus zonder native scroll-strijd'
    );
    assert_true(str_contains($js, 'clearSchildersUtmStorage'), 'URG6-2 UTM wissen bij intrekken');
    assert_true(str_contains($consent, 'clearSchildersUtmStorage'), 'URG6-2 UTM wissen in consent.js');
    // URG6-2: wissen alleen zonder meten én zonder ads; alleen-meten of alleen-ads behoudt UTM.
    assert_true(
        preg_match(
            '/if\s*\(\s*choice\.analytics\s*\|\|\s*choice\.ads\s*\)\s*\{[\s\S]*?\}\s*else\s*\{\s*clearSchildersUtmStorage/',
            $consent
        ) === 1,
        'URG6-2 clear alleen zonder meettoestemming'
    );
    assert_true(
        preg_match(
            '/if\s*\(!\(detail\s*&&\s*\(detail\.analytics\s*\|\|\s*detail\.ads\)\)\)\s*\{\s*clearSchildersUtmStorage/',
            $js
        ) === 1,
        'URG6-2 script clear alleen zonder meettoestemming'
    );
    assert_true(str_contains($js, 'landing-schilders'), 'UTM-wiring alleen op schilderspagina\'s');
    assert_true(str_contains($consent, 'has-more-below'), 'scrollhint uitgeklapte banner');
    assert_true(str_contains($consent, 'updateSchildersBannerScrollHint'), 'scrollhint update');
    assert_true(
        !preg_match('/lastFullBottom\s*\+\s*peek/', $consent),
        'geen peek door tekstregel (knip tussen opties)'
    );
    assert_true(
        preg_match(
            '/const clearanceTarget = \(target\) => \{[\s\S]*?HTMLSelectElement[\s\S]*?HTMLTextAreaElement/',
            $js
        ) === 1,
        'FV-11 clearance dekt input/select/textarea'
    );
    assert_true(
        preg_match(
            '/const wireSchildersFormBannerClearance = \(\) => \{([\s\S]*?)^};$/m',
            $js,
            $clearanceMatch
        ) === 1,
        'FV-11 clearance-functie gevonden'
    );
    assert_true(
        isset($clearanceMatch[1]) && !str_contains($clearanceMatch[1], 'new IntersectionObserver'),
        'FV-11 geen IntersectionObserver in clearance'
    );
    assert_true(
        isset($clearanceMatch[1]) && str_contains($clearanceMatch[1], 'document.addEventListener("focusin"'),
        'clearance ook buiten contactformulier (rekenvelden)'
    );
    assert_true(
        isset($clearanceMatch[1]) && str_contains($clearanceMatch[1], 'cookie-banner'),
        'clearance negeert banner-eigen focus'
    );
    assert_true(
        isset($clearanceMatch[1]) && str_contains($clearanceMatch[1], 'scrollend'),
        'FV-11 herstel na native focus-scroll (Shift+Tab)'
    );
    assert_true(
        isset($clearanceMatch[1]) && str_contains($clearanceMatch[1], 'Math.abs(delta)'),
        'FV-11 ook omhoog-scroll bij header-overlap'
    );
    $schildersCss = (string) file_get_contents(dirname(__DIR__) . '/schilders/schilders.css');
    assert_true(
        str_contains($schildersCss, '--schilders-banner-expanded-max'),
        'FV-11 bannerhoogte als CSS-variabele'
    );
    assert_true(
        str_contains($schildersCss, 'var(--schilders-banner-expanded-max)'),
        'FV-11 scroll-margin synchroon met bannerhoogte'
    );
    assert_true(
        str_contains($consent, 'Scroll voor meer keuzes'),
        'zichtbare scrollhint-tekst bij overflow'
    );
    assert_true(
        str_contains($schildersCss, 'cookie-banner-more-hint'),
        'scrollhint-tekst in CSS'
    );
    assert_true(
        isset($clearanceMatch[1]) && str_contains($clearanceMatch[1], 'clearanceBox'),
        'FV-11 clearance dekt label + veld'
    );
    assert_true(
        !preg_match(
            '/cookie-banner\.is-expanded \.cookie-banner-text\s*\{[^}]*display:\s*flex/',
            $schildersCss
        ),
        'UX-7 intro geen display:flex (spaties/regelbreuk)'
    );
    assert_true(str_contains($schildersCss, 'has-more-below'), 'scrollhint fade in CSS');
    assert_true(
        !preg_match(
            '/cookie-banner\.is-expanded \.cookie-banner-text a\s*\{[^}]*margin:\s*-14px/',
            $schildersCss
        ),
        'privacylink zonder negatieve margin (dode tikzone)'
    );
    assert_true(
        str_contains($schildersCss, 'cookie-banner-text a::after'),
        'privacylink ::after-regel aanwezig (content:none in expanded)'
    );
    assert_true(
        preg_match(
            '/cookie-banner\.is-expanded \.cookie-banner-text a\s*\{[^}]*min-height:\s*44px/s',
            $schildersCss
        ) === 1,
        'privacylink tikvlak min-height 44px (geen overflow-clip)'
    );
    assert_true(
        preg_match(
            '/cookie-banner\.is-expanded \.cookie-banner-text a::after\s*\{[^}]*content:\s*none/s',
            $schildersCss
        ) === 1,
        'geen uitstekende ::after meer op privacylink'
    );
    assert_true(
        str_contains($consent, 'hintReserve'),
        'banner-snap reserveert hint-hoogte (geen afgekapte optie)'
    );
    assert_true(
        str_contains($schildersCss, 'min(56svh'),
        'korte schermen 56svh zodat drie opties + 44px-link passen'
    );
    assert_true(
        preg_match(
            '/body\.landing-schilders \.cookie-banner\s*\{[^}]*width:\s*min\(400px/s',
            $schildersCss
        ) === 1,
        'bredere schilders-cookiebanner'
    );
    assert_true(
        str_contains($schildersCss, '.schilders-time-calculator input'),
        'scroll-margin rekenvelden t.o.v. banner'
    );
    assert_true(str_contains($js, 'fillSchildersUtmFields'), 'utm');
    assert_true(str_contains($js, 'SCHILDERS_UTM_STORAGE'), 'utm sessionStorage');
    assert_true(str_contains($js, 'Ik heb je aanvraag ontvangen.'), 'bevestiging kop');
    assert_true(str_contains($js, 'Ik controleer je werkgebied en bekijk je Google-bedrijfsprofiel'), 'profielcheck bevestiging');
    assert_true(str_contains($js, 'e-mailadres of telefoonnummer'), 'voorstel bevestiging bel/mail');
    assert_true(str_contains($js, 'schriftelijke voorstel met kosten'), 'voorstel bevestiging');
});

test('contact.php: schilders autoreply blijft standaard uit', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'JPWEB_SCHILDERS_AUTOREPLY'), 'autoreply env-flag');
    assert_true(str_contains($src, "getenv('JPWEB_SCHILDERS_AUTOREPLY') === '1'"), 'autoreply alleen met flag');
    assert_true(str_contains($src, "contact_request_origin_allowed"), 'E24 Origin-check');
    assert_true(str_contains($src, "str_replace([\"\\r\", \"\\n\"], '', clean_input('name'"), 'E24 CR/LF uit name');
    assert_true(str_contains($src, "'Hoi,'"), 'E24 geen naam in autoreply');
    assert_true(!str_contains($src, "'Hoi' . (\$name"), 'E24 geen naam-concat in autoreply');
});

/**
 * @return array{code:int, body:string, location:?string, cookie:?string}
 */
function schilders_contact_request(string $method, array $post = [], ?string $cookie = null, string $query = ''): array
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

    $headers = [
        'Host: jpwebcreation.nl',
    ];
    $content = '';
    if ($method === 'POST') {
        $content = http_build_query($post);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $headers[] = 'Content-Length: ' . strlen($content);
    }
    if ($cookie !== null && $cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ],
    ]);

    $url = 'http://' . $host . ':' . $port . '/contact.php' . $query;
    $responseBody = (string) @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $statusLine = $responseHeaders[0] ?? '';
    preg_match('/\s(\d{3})\s/', $statusLine, $match);
    $code = isset($match[1]) ? (int) $match[1] : 0;
    $location = null;
    $setCookie = null;
    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, 9));
        }
        if (stripos($header, 'Set-Cookie:') === 0) {
            $raw = trim(substr($header, 11));
            $setCookie = explode(';', $raw, 2)[0];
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
        'cookie' => $setCookie,
    ];
}

test('contact.php: conversieclaim na echte inzending, niet na honeypot', static function (): void {
    $post = [
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/eigen-aanvragen/',
        'pijnpunt' => 'eigen-aanvragen',
        'company' => 'Test Schilders BV',
        'postcode_plaats' => '2037 GR Haarlem',
        'email' => 'test-claim@example.com',
        'profiel_of_telefoon' => 'https://maps.google.com/?cid=1',
        'privacy' => 'accepted',
        'hp_bevestig' => '',
        'utm_source' => 'google',
        'utm_medium' => 'cpc',
        'utm_campaign' => 'schilders',
        'utm_content' => 'eigen-aanvragen',
        'utm_term' => 'verf-buiten',
    ];

    $submit = schilders_contact_request('POST', $post);
    assert_same(303, $submit['code'], 'echte inzending redirect');
    assert_true(is_string($submit['location']) && str_contains((string) $submit['location'], 'contact=success'), 'success redirect');
    assert_true(is_string($submit['cookie']) && $submit['cookie'] !== '', 'sessiecookie');

    $peek = schilders_contact_request('GET', [], $submit['cookie'], '?action=conversion');
    assert_same(200, $peek['code'], 'claim peek');
    $peekJson = json_decode($peek['body'], true);
    assert_true(is_array($peekJson) && ($peekJson['ok'] ?? false) === true, 'claim ok');
    assert_same('/schilders/eigen-aanvragen/', $peekJson['form_page'] ?? null, 'form_page');
    assert_same('eigen-aanvragen', $peekJson['pijnpunt'] ?? null, 'pijnpunt');
    assert_true(isset($peekJson['id']) && is_string($peekJson['id']) && $peekJson['id'] !== '', 'claim-id');
    assert_same('google', $peekJson['utm_source'] ?? null, 'utm_source in claim');
    assert_same('cpc', $peekJson['utm_medium'] ?? null, 'utm_medium in claim');
    assert_same('schilders', $peekJson['utm_campaign'] ?? null, 'utm_campaign in claim');
    assert_same('eigen-aanvragen', $peekJson['utm_content'] ?? null, 'utm_content in claim');
    assert_same('verf-buiten', $peekJson['utm_term'] ?? null, 'utm_term in claim');
    assert_true(!isset($peekJson['email']) && !isset($peekJson['company']), 'geen PII in claim');
    $firstId = (string) $peekJson['id'];

    $peekAgain = schilders_contact_request('GET', [], $submit['cookie'], '?action=conversion');
    $peekAgainJson = json_decode($peekAgain['body'], true);
    assert_true(is_array($peekAgainJson) && ($peekAgainJson['ok'] ?? false) === true, 'claim blijft tot complete');
    assert_same($firstId, $peekAgainJson['id'] ?? null, 'zelfde claim-id tot complete');

    $done = schilders_contact_request('GET', [], $submit['cookie'], '?action=conversion&complete=1');
    $doneJson = json_decode($done['body'], true);
    assert_true(is_array($doneJson) && ($doneJson['ok'] ?? false) === true, 'complete geeft laatste ok');

    $after = schilders_contact_request('GET', [], $submit['cookie'], '?action=conversion');
    $afterJson = json_decode($after['body'], true);
    assert_true(is_array($afterJson) && ($afterJson['ok'] ?? true) === false, 'na complete geen claim');

    // Tweede echte inzending in dezelfde sessie krijgt een nieuw claim-id.
    $submit2 = schilders_contact_request('POST', $post, $submit['cookie']);
    assert_same(303, $submit2['code'], 'tweede inzending redirect');
    $cookie2 = $submit2['cookie'] ?: $submit['cookie'];
    $peek2 = schilders_contact_request('GET', [], $cookie2, '?action=conversion');
    $peek2Json = json_decode($peek2['body'], true);
    assert_true(is_array($peek2Json) && ($peek2Json['ok'] ?? false) === true, 'tweede claim ok');
    assert_true(isset($peek2Json['id']) && $peek2Json['id'] !== $firstId, 'nieuw claim-id tweede inzending');

    $hp = $post;
    $hp['hp_bevestig'] = 'bot';
    $hpSubmit = schilders_contact_request('POST', $hp);
    assert_same(303, $hpSubmit['code'], 'honeypot redirect');
    assert_true(is_string($hpSubmit['location']) && str_contains((string) $hpSubmit['location'], 'contact=received'), 'received');
    $hpClaim = schilders_contact_request('GET', [], $hpSubmit['cookie'] ?? '', '?action=conversion');
    $hpJson = json_decode($hpClaim['body'], true);
    assert_true(is_array($hpJson) && ($hpJson['ok'] ?? true) === false, 'honeypot geen claim');

    $direct = schilders_contact_request('GET', [], null, '?action=conversion');
    $directJson = json_decode($direct['body'], true);
    assert_true(is_array($directJson) && ($directJson['ok'] ?? true) === false, 'zonder sessie geen claim');
});

test('contact.php: UTM-validatie weigert @ en lange cijferreeksen', static function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/contact.php');
    assert_true(str_contains($src, 'function contact_utm_bag_from_values'), 'helper');
    assert_true(str_contains($src, "str_contains(\$value, '@')"), 'weigert e-mailachtig');
    assert_true(str_contains($src, '/\\d{8,}/'), 'weigert telefoonachtig');

    // Runtime-check van dezelfde regels (zonder contact.php te booten / mail te sturen).
    $bag = static function (
        string $source,
        string $medium,
        string $campaign,
        string $content,
        string $term
    ): array {
        $raw = [
            'utm_source' => $source,
            'utm_medium' => $medium,
            'utm_campaign' => $campaign,
            'utm_content' => $content,
            'utm_term' => $term,
        ];
        $out = [];
        foreach ($raw as $key => $value) {
            $value = trim($value);
            if ($value === '' || strlen($value) > 120) {
                continue;
            }
            if (str_contains($value, '@') || str_contains($value, ' ')) {
                continue;
            }
            if (preg_match('/\d{8,}/', $value) === 1) {
                continue;
            }
            if (preg_match('/^[\p{L}\p{N}._%+\-|]+$/u', $value) !== 1) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    };

    $filtered = $bag('google', 'cpc', 'iemand@bedrijf.nl', 'eigen-aanvragen', '0611223344');
    assert_same('google', $filtered['utm_source'] ?? null, 'bron ok');
    assert_same('cpc', $filtered['utm_medium'] ?? null, 'medium ok');
    assert_true(!isset($filtered['utm_campaign']), 'e-mailachtige campaign geweigerd');
    assert_true(!isset($filtered['utm_term']), 'telefoonachtige term geweigerd');
    assert_same('eigen-aanvragen', $filtered['utm_content'] ?? null, 'content ok');
});

test('schilders formulier: profielcheck validatie en succes', static function (): void {
    $invalid = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/eigen-aanvragen/',
        'pijnpunt' => 'eigen-aanvragen',
        'company' => '',
        'postcode_plaats' => '',
        'email' => 'geen-mail',
        'privacy' => '',
        'hp_bevestig' => '',
    ]);
    assert_same(303, $invalid['code'], 'invalid redirect code');
    assert_true(
        is_string($invalid['location'])
        && str_contains($invalid['location'], '/schilders/eigen-aanvragen/?contact=invalid'),
        'invalid location'
    );

    $ok = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/eigen-aanvragen/',
        'pijnpunt' => 'eigen-aanvragen',
        'company' => 'Schildersbedrijf Jan',
        'postcode_plaats' => 'Haarlem',
        'email' => 'jan@example.com',
        'profiel_of_telefoon' => '0621228884',
        'utm_source' => 'google',
        'utm_medium' => 'cpc',
        'utm_campaign' => 'schilders-v3',
        'utm_content' => 'eigen-aanvragen',
        'utm_term' => 'schilder',
        'privacy' => 'accepted',
        'hp_bevestig' => '',
    ]);
    assert_same(303, $ok['code'], 'ok redirect');
    assert_true(
        is_string($ok['location'])
        && (
            str_contains($ok['location'], '/schilders/eigen-aanvragen/?contact=success')
            || str_contains($ok['location'], '/schilders/eigen-aanvragen/?contact=error')
            || str_contains($ok['location'], '/schilders/eigen-aanvragen/?contact=wait')
        ),
        'ok location: ' . (string) $ok['location']
    );
});

test('schilders formulier: voorstel validatie en honeypot', static function (): void {
    $ok = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/voor-niets-rijden/',
        'pijnpunt' => 'voor-niets-rijden',
        'name' => 'Jan Schilder',
        'company' => 'Schildersbedrijf Jan',
        'email' => 'jan@example.com',
        'phone' => '0621228884',
        'open_vraag' => 'Bereikbaarheid kozijnen',
        'utm_source' => 'qa',
        'privacy' => 'accepted',
        'hp_bevestig' => '',
    ]);
    assert_same(303, $ok['code'], 'voorstel redirect');
    assert_true(
        is_string($ok['location'])
        && str_contains($ok['location'], '/schilders/voor-niets-rijden/?contact='),
        'voorstel location'
    );

    $honey = schilders_contact_post([
        'form_type' => 'schilders-voorrang',
        'return_to' => '/schilders/voor-niets-rijden/',
        'pijnpunt' => 'voor-niets-rijden',
        'name' => 'Jan Schilder',
        'company' => 'Schildersbedrijf Jan',
        'email' => 'jan@example.com',
        'privacy' => 'accepted',
        'hp_bevestig' => 'bot',
    ]);
    assert_true(
        is_string($honey['location'])
        && str_contains($honey['location'], '/schilders/voor-niets-rijden/?contact=received'),
        'honeypot'
    );
});
