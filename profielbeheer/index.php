<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/profielbeheer.php';

ai_scan_security_headers();
header('Content-Type: text/html; charset=UTF-8');
$values = ['name' => '', 'company' => '', 'place' => '', 'website' => '', 'email' => '', 'phone' => ''];
$errors = [];
$method = ai_scan_request_method();
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit('Deze pagina kun je openen of gebruiken om je aanmelding te versturen.');
}
if ($method === 'POST') {
    $result = profielbeheer_submit($_POST, ai_scan_client_ip());
    if ($result['received']) {
        ai_scan_redirect('/profielbeheer/?status=ontvangen');
    }
    $values = $result['values'];
    $errors = $result['errors'];
    http_response_code(isset($errors['form']) ? $result['status'] : 422);
    if (($result['status'] ?? 0) === 429) {
        header('Retry-After: 30');
    }
}
$received = $method !== 'POST' && ($_GET['status'] ?? '') === 'ontvangen';
$h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$firstError = isset($errors['form']) ? 'form' : array_key_first(array_intersect_key($values, $errors));
$fields = [
    'name' => ['Je naam', 'text', 'name', 160, true],
    'company' => ['Bedrijfsnaam', 'text', 'organization', 160, true],
    'place' => ['Plaats', 'text', 'address-level2', 160, true],
    'website' => ['Website of Google-profiel', 'text', 'url', 2048, true],
    'email' => ['E-mailadres', 'email', 'email', 254, true],
    'phone' => ['Telefoon (optioneel)', 'tel', 'tel', 30, false],
];
?><!doctype html>
<html lang="nl">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Google-bedrijfsprofiel laten bijhouden | Profielbeheer | JP Web Creation</title>
    <meta name="description" content="Ik houd je Google-bedrijfsprofiel actief: 4 lokale berichten per maand, foto's en diensten op orde en elke maand een overzicht. €79 per maand excl. btw.">
    <meta name="robots" content="max-image-preview:large">
    <link rel="canonical" href="https://jpwebcreation.nl/profielbeheer/">
    <meta property="og:locale" content="nl_NL">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="JP Web Creation">
    <meta property="og:title" content="Profielbeheer: een Google-bedrijfsprofiel dat blijft meedoen">
    <meta property="og:description" content="Ik houd je Google-bedrijfsprofiel actief en sterk. 4 lokale berichten per maand, foto's en diensten op orde, €79 per maand excl. btw.">
    <meta property="og:url" content="https://jpwebcreation.nl/profielbeheer/">
    <meta property="og:image" content="https://jpwebcreation.nl/assets/social/jpwebcreation-og.jpg">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="JP Web Creation: websites die voor je werken">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Profielbeheer: een Google-bedrijfsprofiel dat blijft meedoen">
    <meta name="twitter:description" content="Ik houd je Google-bedrijfsprofiel actief en sterk. 4 lokale berichten per maand, foto's en diensten op orde, €79 per maand excl. btw.">
    <meta name="twitter:image" content="https://jpwebcreation.nl/assets/social/jpwebcreation-og.jpg">
    <link rel="icon" href="/favicon.svg?v=20260714" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png?v=20260714" sizes="32x32" type="image/png">
    <link rel="shortcut icon" href="/favicon.ico?v=20260714" type="image/x-icon">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260714">
    <link rel="stylesheet" href="/styles.css?v=103">
    <link rel="stylesheet" href="/profielbeheer/profielbeheer.css?v=1">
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
    <script type="application/ld+json">
      {
        "@context": "https://schema.org",
        "@type": "Service",
        "name": "Profielbeheer voor je Google-bedrijfsprofiel",
        "serviceType": "Beheer van een Google-bedrijfsprofiel",
        "description": "Ik houd je Google-bedrijfsprofiel actief: 4 lokale berichten per maand, categorieën, diensten en foto's op orde en elke maand een overzicht.",
        "url": "https://jpwebcreation.nl/profielbeheer/",
        "provider": { "@id": "https://jpwebcreation.nl/#bedrijf" },
        "offers": {
          "@type": "Offer",
          "price": "79",
          "priceCurrency": "EUR",
          "priceSpecification": {
            "@type": "UnitPriceSpecification",
            "price": "79",
            "priceCurrency": "EUR",
            "unitCode": "MON",
            "valueAddedTaxIncluded": false
          }
        }
      }
    </script>
      <script type="application/ld+json" id="nap-bedrijf">
      {
        "@context": "https://schema.org",
        "@graph": [
          {
            "@type": "ProfessionalService",
            "@id": "https://jpwebcreation.nl/#bedrijf",
            "name": "JP Web Creation",
            "legalName": "JP Web Creation",
            "url": "https://jpwebcreation.nl/",
            "email": "info@jpwebcreation.nl",
            "telephone": "+31621228884",
            "vatID": "NL004813310B95",
            "identifier": {
              "@type": "PropertyValue",
              "propertyID": "KvK",
              "value": "90397320"
            },
            "address": {
              "@type": "PostalAddress",
              "streetAddress": "Bernadottelaan 273",
              "postalCode": "2037 GR",
              "addressLocality": "Haarlem",
              "addressCountry": "NL"
            },
            "areaServed": [
              {
                "@type": "City",
                "name": "Haarlem"
              },
              {
                "@type": "Country",
                "name": "NL"
              }
            ],
            "founder": {
              "@id": "https://jpwebcreation.nl/#joris"
            },
            "sameAs": [
              "https://www.linkedin.com/company/jpwebcreation",
              "https://trustoo.nl/noord-holland/haarlem/webdesign/jpwebcreation/"
            ]
          },
          {
            "@type": "WebSite",
            "@id": "https://jpwebcreation.nl/#website",
            "url": "https://jpwebcreation.nl/",
            "name": "JP Web Creation",
            "inLanguage": "nl-NL",
            "publisher": {
              "@id": "https://jpwebcreation.nl/#bedrijf"
            }
          },
          {
            "@type": "Person",
            "@id": "https://jpwebcreation.nl/#joris",
            "name": "Joris Paardekooper Overman",
            "worksFor": {
              "@id": "https://jpwebcreation.nl/#bedrijf"
            }
          }
        ]
      }
    </script>
  </head>
  <body class="project-page profielbeheer-page">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-WQ8RDBNK" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <header class="site-header">
      <a class="brand" href="/" aria-label="JP Web Creation home">
        <span class="brand-mark" aria-hidden="true">
          <img class="brand-mark-image brand-mark-image-light" src="/assets/logo/logo-mark-diap.svg" alt="" width="38" height="38">
          <img class="brand-mark-image brand-mark-image-dark" src="/assets/logo/logo-mark.svg" alt="" width="38" height="38">
        </span>
        <span>JP Web Creation</span>
      </a>
      <button class="nav-toggle" type="button" aria-label="Menu openen" aria-expanded="false" aria-controls="site-nav">
        <span></span><span></span><span></span>
      </button>
      <nav id="site-nav" class="site-nav" aria-label="Hoofdnavigatie">
        <a href="/#diensten">Websites</a>
        <a href="/#werk">Werk</a>
        <a href="/#kosten">Prijzen</a>
        <a href="/#over-mij">Over mij</a>
        <a href="/ai/">AI</a>
        <a href="/blog/">Blog</a>
        <a href="/contact/">Contact</a>
      </nav>
      <a class="header-phone" href="tel:+31621228884">06 21 22 88 84</a>
    </header>

    <main>
      <?php if ($received): ?>
      <div class="pb-thanks" role="status">
        <div class="pb-thanks-inner">
          <p class="pb-thanks-title">Bedankt, ik heb je aanmelding ontvangen.</p>
          <p>Ik kijk eerst of jouw branche in jouw werkgebied nog vrij is en neem daarna contact met je op. Je hoeft nu niets meer te doen.</p>
        </div>
      </div>
      <?php endif; ?>

      <section class="pb-hero" aria-labelledby="pb-title">
        <p class="eyebrow">Profielbeheer · Google-bedrijfsprofiel</p>
        <h1 id="pb-title">Een Google-bedrijfsprofiel dat blijft meedoen</h1>
        <p class="pb-lead">Ik houd je Google-bedrijfsprofiel actief en sterk. Elke maand plaats ik nieuwe berichten, houd ik je diensten en foto's op orde en laat ik je zien wat ik gedaan heb.</p>
        <ul class="pb-facts" aria-label="In het kort">
          <li><strong>€79 per maand</strong> excl. btw, all-in</li>
          <li><strong>Geen opstartkosten</strong></li>
          <li><strong>Maandelijks opzegbaar</strong></li>
        </ul>
        <div class="pb-actions">
          <a class="button primary" href="#aanmelden">Meld je aan</a>
          <a class="button pb-ghost" href="/profielcheck/">Eerst een gratis profielcheck</a>
        </div>
      </section>

      <section class="pb-section pb-split" aria-labelledby="pb-probleem">
        <div class="pb-split-head">
          <p class="eyebrow">Herken je dit?</p>
          <h2 id="pb-probleem">Je profiel staat stil, de rest van de buurt niet</h2>
        </div>
        <div class="pb-split-body">
          <p>Als iemand in de buurt zoekt naar iemand zoals jij, kijkt die persoon vaak naar het Google-bedrijfsprofiel. Dat is het blokje met je naam, foto's en openingstijden. Wie daar niets nieuws ziet, kiest sneller iemand anders.</p>
          <ul class="pb-list">
            <li><strong>Het laatste bericht is van vorig jaar.</strong> Of er staat nog nooit iets.</li>
            <li><strong>De foto's zijn oud.</strong> Je werkbus, je team of je winkel zien er nu anders uit.</li>
            <li><strong>Je diensten staan er niet bij.</strong> Klanten zien niet wat je allemaal doet.</li>
            <li><strong>Je komt er niet aan toe.</strong> Het staat al maanden op je lijstje, maar het werk gaat voor.</li>
          </ul>
          <p>Dat is geen slordigheid. Het is een klus die niemand dringend vindt, tot je merkt dat klanten bij een ander uitkomen.</p>
        </div>
      </section>

      <section class="pb-section pb-split pb-tinted" aria-labelledby="pb-wat">
        <div class="pb-split-head">
          <p class="eyebrow">Wat ik doe</p>
          <h2 id="pb-wat">Elke maand houd ik je profiel bij</h2>
        </div>
        <div class="pb-split-body">
          <ol class="pb-steps">
            <li>
              <h3>4 lokale berichten per maand</h3>
              <p>Ik schrijf en plaats vier korte berichten over jouw werk, jouw buurt of je aanbod. Ik vraag je niet elke keer om input.</p>
            </li>
            <li>
              <h3>Categorieën en diensten kloppen</h3>
              <p>Ik zorg dat je profiel de juiste categorieën heeft en dat al je diensten erop staan, met een korte uitleg erbij.</p>
            </li>
            <li>
              <h3>Foto's op orde</h3>
              <p>Ik houd je foto's actueel, zodat klanten zien hoe het er nu uitziet. Heb je zelf nieuwe foto's, dan zet ik ze erbij.</p>
            </li>
            <li>
              <h3>Elke maand een helder overzicht</h3>
              <p>Je krijgt een korte mail met wat ik gedaan heb en hoe je profiel ervoor staat. Zonder tabellen en zonder vakjargon.</p>
            </li>
          </ol>
          <p>Je blijft zelf eigenaar van je profiel. Ik regel samen met jou dat ik erbij kan. Ik beloof geen plek bovenaan Google, wel een profiel dat er verzorgd en actueel uitziet.</p>
        </div>
      </section>

      <section class="pb-section pb-split" aria-labelledby="pb-prijs">
        <div class="pb-split-head">
          <p class="eyebrow">Prijs en plek</p>
          <h2 id="pb-prijs">Eén vaste prijs, en één bedrijf per branche</h2>
        </div>
        <div class="pb-split-body">
          <ul class="price-list pb-price">
            <li>
              <span class="price-label">Profielbeheer</span>
              <span class="price-value">
                <span class="price-main"><span class="price-amount">€79</span> per maand excl. btw</span>
                <span class="price-detail">alles inbegrepen, geen extra kosten</span>
              </span>
            </li>
            <li>
              <span class="price-label">Opstartkosten</span>
              <span class="price-value"><span class="price-main">Geen</span></span>
            </li>
            <li>
              <span class="price-label">Opzeggen</span>
              <span class="price-value"><span class="price-main">Maandelijks</span></span>
            </li>
          </ul>
          <h3 class="pb-sub">Maximaal 1 bedrijf per branche per werkgebied</h3>
          <p>Ik help niet twee concurrenten in dezelfde straat. Per branche werk ik voor maximaal één bedrijf in een werkgebied. Dat gebied is 2 km in Amsterdam en 3 km daarbuiten.</p>
          <p>Is jouw plek al vergeven, dan laat ik dat weten voordat er iets begint.</p>
        </div>
      </section>

      <section id="aanmelden" class="pb-section pb-split pb-signup" aria-labelledby="pb-aanmelden">
        <div class="pb-split-head">
          <p class="eyebrow">Aanmelden</p>
          <h2 id="pb-aanmelden">Meld je aan voor Profielbeheer</h2>
          <p class="pb-muted">Vul je gegevens in. Ik kijk of jouw branche in jouw werkgebied nog vrij is en neem contact met je op. Je zit nergens aan vast.</p>
          <p class="pb-muted">Wil je eerst weten hoe je profiel ervoor staat? Vraag dan de <a href="/profielcheck/">gratis profielcheck</a> aan.</p>
        </div>
        <div class="pb-split-body">
          <?php if ($received): ?>
          <div class="pb-card">
            <h3 class="pb-sub">Aanmelding ontvangen</h3>
            <p>Bedankt. Ik neem snel contact met je op via het e-mailadres dat je hebt ingevuld.</p>
            <a class="pb-home" href="/">Naar JP Web Creation <span aria-hidden="true">↗</span></a>
          </div>
          <?php else: ?>
          <form class="pb-card pb-form" method="post" action="/profielbeheer/" accept-charset="UTF-8" novalidate>
            <?php if ($errors !== []): ?>
            <p class="pb-error-summary" role="alert"<?= $firstError === 'form' ? ' tabindex="-1" autofocus' : '' ?>><?= $h($errors['form'] ?? 'Controleer de gemarkeerde velden en probeer het opnieuw.') ?></p>
            <?php endif; ?>
            <?php foreach ($fields as $key => [$label, $type, $autocomplete, $max, $required]): ?>
            <div class="pb-field">
              <label for="pb-<?= $key ?>"><?= $h($label) ?></label>
              <input id="pb-<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>" maxlength="<?= $max ?>" value="<?= $h($values[$key]) ?>"<?= $key === 'website' ? ' inputmode="url" placeholder="https://..."' : '' ?><?= $key === 'phone' ? ' inputmode="tel"' : '' ?><?= $required ? ' required' : '' ?><?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="pb-' . $key . '-error"' : '' ?><?= $firstError === $key ? ' autofocus' : '' ?>>
              <?php if (isset($errors[$key])): ?>
              <span class="pb-field-error" id="pb-<?= $key ?>-error"><?= $h($errors[$key]) ?></span>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <div class="pb-trap" aria-hidden="true">
              <label for="pb-confirm">Laat dit veld leeg</label>
              <input id="pb-confirm" type="text" name="hp_bevestig" tabindex="-1" autocomplete="off">
            </div>
            <button class="button primary" type="submit">Meld mij aan voor Profielbeheer <span aria-hidden="true">↗</span></button>
            <p class="pb-privacy">Ik gebruik je gegevens om contact met je op te nemen over Profielbeheer. Lees mijn <a href="/privacyverklaring/">privacyverklaring</a>.</p>
          </form>
          <?php endif; ?>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="footer-company">
        <strong class="footer-name">&copy; 2026 JP Web Creation</strong>
        <address class="footer-address">Bernadottelaan 273, 2037 GR Haarlem</address>
        <p class="footer-contact"><a href="tel:+31621228884">06 21 22 88 84</a> <span aria-hidden="true">&middot;</span> <a href="mailto:info@jpwebcreation.nl">info@jpwebcreation.nl</a></p>
        <p class="footer-reg">KvK 90397320 <span aria-hidden="true">&middot;</span> Btw NL004813310B95</p>
      </div>
      <nav class="footer-links" aria-label="Footer">
        <a href="/contact/">Contact</a>
        <a href="/privacyverklaring/">Privacyverklaring</a>
        <a href="/algemene-voorwaarden/">Algemene voorwaarden</a>
        <button type="button" class="footer-cookie-link" data-cookie-settings>Cookie-instellingen</button>
      </nav>
    </footer>
    <script src="/script.js?v=54"></script>
    <script src="/consent.js?v=15" defer></script>
    <script defer src="/assets/js/jpwc-meet.js" data-pagina="profielbeheer"></script>
  </body>
</html>
