<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/profielcheck.php';

ai_scan_security_headers();
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
$values = array_merge(
    ['company' => '', 'place' => '', 'website' => '', 'email' => ''],
    profielcheck_utm_from([])
);
$errors = [];
$method = ai_scan_request_method();
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit('Deze pagina kun je openen of gebruiken om je aanvraag te versturen.');
}
if ($method === 'POST') {
    $result = profielcheck_submit($_POST, ai_scan_client_ip());
    if ($result['received']) {
        ai_scan_redirect('/profielcheck/?status=ontvangen');
    }
    $values = $result['values'];
    $errors = $result['errors'];
    http_response_code(isset($errors['form']) ? $result['status'] : 422);
    if (($result['status'] ?? 0) === 429) {
        header('Retry-After: 30');
    }
} else {
    // Seed hidden UTM fields from the landing URL only (no cookies / storage).
    $values = array_merge($values, profielcheck_utm_from($_GET));
}
$received = $method !== 'POST' && ($_GET['status'] ?? '') === 'ontvangen';
$h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$firstError = isset($errors['form']) ? 'form' : array_key_first(array_intersect_key($values, $errors));
?><!DOCTYPE html>
<html lang="nl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Gratis vindbaarheidsrapport | JP Web Creation</title>
  <meta name="description" content="Vraag een gratis vindbaarheidsrapport aan voor je Google-bedrijfsprofiel. Je krijgt het van mij per mail, zonder verplichtingen.">
  <meta property="og:title" content="Hoe vindbaar is jouw bedrijf?">
  <meta property="og:description" content="Ik bekijk je Google-bedrijfsprofiel en stuur je een gratis vindbaarheidsrapport per mail. Je zit nergens aan vast.">
  <meta property="og:url" content="https://jpwebcreation.nl/profielcheck/">
  <meta property="og:image" content="https://jpwebcreation.nl/assets/social/jpwebcreation-og.jpg">
  <meta name="twitter:card" content="summary_large_image">
  <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('consent', 'default', {analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', wait_for_update: 500});
    (function () {
      try {
        var c = JSON.parse(localStorage.getItem('jpwc_consent') || 'null');
        if (c && c.v === 1 && Date.now() - c.ts < 31536000000) {
          var ads = c.ads ? 'granted' : 'denied';
          gtag('consent', 'update', {analytics_storage: c.analytics ? 'granted' : 'denied', ad_storage: ads, ad_user_data: ads, ad_personalization: ads});
        }
      } catch (e) {}
    })();
  </script>
  <!-- Google Tag Manager -->
  <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
  new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
  j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
  'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
  })(window,document,'script','dataLayer','GTM-WQ8RDBNK');</script>
  <!-- End Google Tag Manager -->
  <link rel="icon" href="/favicon.svg?v=20260714" type="image/svg+xml">
  <link rel="stylesheet" href="/styles.css?v=103">
  <link rel="stylesheet" href="/profielcheck/profielcheck.css?v=2">
  <script>
    /* UTM uit de URL in verborgen velden; geen cookies/localStorage/sessionStorage. */
    (function () {
      try {
        var params = new URLSearchParams(window.location.search);
        var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];
        document.addEventListener('DOMContentLoaded', function () {
          for (var i = 0; i < keys.length; i++) {
            var key = keys[i];
            var el = document.querySelector('form input[name="' + key + '"]');
            if (!el) continue;
            var raw = params.get(key);
            if (typeof raw === 'string' && raw.trim() !== '') {
              el.value = raw.trim().slice(0, 120);
            }
          }
        });
      } catch (e) {}
    })();
  </script>
</head>
<body class="profielcheck-page">
  <!-- Google Tag Manager (noscript) -->
  <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-WQ8RDBNK" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
  <!-- End Google Tag Manager (noscript) -->
  <header class="check-header">
    <a class="brand" href="/" aria-label="JP Web Creation home">
      <img src="/assets/logo/logo-mark.svg" alt="" width="38" height="38">
      <span>JP Web Creation</span>
    </a>
  </header>
  <main class="check-main">
    <section class="check-card" aria-labelledby="check-title">
      <?php if ($received): ?>
      <p class="check-eyebrow">Aanvraag ontvangen</p>
      <h1 id="check-title">Bedankt voor je aanvraag.</h1>
      <p class="check-intro">Ik maak je vindbaarheidsrapport en stuur het naar je e-mailadres. Je hoeft nu niets meer te doen.</p>
      <p class="check-next">Wil je dat ik je Google-bedrijfsprofiel voortaan bijhoud? <a href="/profielbeheer/">Bekijk Profielbeheer</a>.</p>
      <a class="check-home" href="/">Naar JP Web Creation <span aria-hidden="true">↗</span></a>
      <?php else: ?>
      <p class="check-eyebrow">Gratis · Zonder verplichtingen</p>
      <h1 id="check-title">Hoe vindbaar is jouw bedrijf?</h1>
      <p class="check-intro">Ik bekijk je Google-bedrijfsprofiel en stuur je een gratis vindbaarheidsrapport per mail. Je zit nergens aan vast.</p>
      <form method="post" action="/profielcheck/" accept-charset="UTF-8" novalidate>
        <?php if ($errors !== []): ?>
        <p class="check-error-summary" role="alert"<?= $firstError === 'form' ? ' tabindex="-1" autofocus' : '' ?>><?= $h($errors['form'] ?? 'Controleer de gemarkeerde velden en probeer het opnieuw.') ?></p>
        <?php endif; ?>
        <?php foreach (['company' => 'Bedrijfsnaam', 'place' => 'Plaats', 'website' => 'Website (optioneel)', 'email' => 'E-mailadres'] as $key => $label): ?>
        <div class="check-field">
          <label for="check-<?= $key ?>"><?= $label ?></label>
          <input id="check-<?= $key ?>" name="<?= $key ?>" type="<?= $key === 'email' ? 'email' : 'text' ?>" autocomplete="<?= ['company' => 'organization', 'place' => 'address-level2', 'website' => 'url', 'email' => 'email'][$key] ?>" maxlength="<?= ['company' => 160, 'place' => 160, 'website' => 2048, 'email' => 254][$key] ?>" value="<?= $h($values[$key]) ?>"<?= $key === 'website' ? ' inputmode="url" placeholder="https://..."' : ' required' ?><?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="check-' . $key . '-error"' : '' ?><?= $firstError === $key ? ' autofocus' : '' ?>>
          <?php if (isset($errors[$key])): ?>
          <span class="check-field-error" id="check-<?= $key ?>-error"><?= $h($errors[$key]) ?></span>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php foreach (PROFIELCHECK_UTM_KEYS as $utmKey): ?>
        <input type="hidden" name="<?= $h($utmKey) ?>" value="<?= $h((string) ($values[$utmKey] ?? '')) ?>" maxlength="120" autocomplete="off">
        <?php endforeach; ?>
        <div class="check-trap" aria-hidden="true">
          <label for="check-confirm">Laat dit veld leeg</label>
          <input id="check-confirm" type="text" name="hp_bevestig" tabindex="-1" autocomplete="off">
        </div>
        <button class="button primary" type="submit">Vraag mijn gratis rapport aan <span aria-hidden="true">↗</span></button>
        <p class="check-privacy">Ik gebruik je gegevens voor je rapport. Lees mijn <a href="/privacyverklaring/">privacyverklaring</a>.</p>
      </form>
      <?php endif; ?>
    </section>
  </main>
  <footer class="check-footer">Een persoonlijke check door Joris · JP Web Creation</footer>
  <script defer src="/assets/js/jpwc-meet.js" data-pagina="profielcheck"></script>
</body>
</html>
