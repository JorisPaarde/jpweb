#!/usr/bin/env python3
"""Genereer /schilders/ en de 5 pijnpunt-landingspagina's met gedeeld formulier."""

from __future__ import annotations

from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "schilders"

PAGES = [
    {
        "slug": "algemeen",
        "dir": "",
        "path": "/schilders/",
        "title": "Voorrangslijst voor schilders | JP Web Creation",
        "description": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in Kennemerland. "
            "Zet je op de voorrangslijst voor meer serieuze aanvragen."
        ),
        "og_alt": "JP Web Creation: voorrangslijst voor schilders",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Meer serieuze aanvragen, minder voor niets rijden",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Een nieuwe aanpak voor meer serieuze "
            "aanvragen zonder zelf te hoeven posten en minder voor niets rijden voor offertes."
        ),
        "card": [
            "5 plekken voor begin 2027",
            "Alleen schilders in Kennemerland",
            "Je praat rechtstreeks met mij",
            "Geen verplichting door je aan te melden",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen, vul je gegevens in, dan zet ik je op de lijst."
        ),
    },
    {
        "slug": "voor-niets-rijden",
        "dir": "voor-niets-rijden",
        "path": "/schilders/voor-niets-rijden/",
        "title": "Minder voor niets rijden voor offertes | JP Web Creation",
        "description": (
            "Vooraf gerichte foto's van schade, verflaag en bereikbaarheid, vóór je de auto "
            "instapt. Voorrangslijst voor schilders in Kennemerland."
        ),
        "og_alt": "JP Web Creation: minder voor niets rijden voor offertes",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Minder voor niets rijden voor offertes",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Het haakje: vooraf gerichte foto's "
            "van schade, verflaag en bereikbaarheid, vóór je de auto instapt."
        ),
        "card": [
            "Foto's vóór je rijdt",
            "Schade, verflaag en bereikbaarheid",
            "Jij bepaalt of je langsgaat",
            "5 plekken voor begin 2027",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen over je werk, dan zet ik je op de lijst."
        ),
    },
    {
        "slug": "eigen-aanvragen",
        "dir": "eigen-aanvragen",
        "path": "/schilders/eigen-aanvragen/",
        "title": "Eigen lokale aanvragen zonder prijsjagers | JP Web Creation",
        "description": (
            "Eigen lokale aanvragen zonder met 4 tot 6 concurrenten op prijs te bieden. "
            "Voorrangslijst voor schilders in Kennemerland."
        ),
        "og_alt": "JP Web Creation: eigen lokale aanvragen voor schilders",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Eigen lokale aanvragen, zonder prijsjagers",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Het haakje: eigen lokale aanvragen "
            "zonder met 4 tot 6 concurrenten op prijs te bieden via Werkspot, Trustoo of Homedeal."
        ),
        "card": [
            "Eigen aanvraagroute",
            "Lokaal in Kennemerland",
            "Geen gedeelde prijsronde",
            "5 plekken voor begin 2027",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen over je werk, dan zet ik je op de lijst."
        ),
    },
    {
        "slug": "meerwerk-vastleggen",
        "dir": "meerwerk-vastleggen",
        "path": "/schilders/meerwerk-vastleggen/",
        "title": "Meerwerk en houtrot vastleggen vanaf de klus | JP Web Creation",
        "description": (
            "Vanaf de klus in 1 minuut foto, omschrijving, prijs en klantakkoord vastleggen. "
            "Voorrangslijst voor schilders in Kennemerland."
        ),
        "og_alt": "JP Web Creation: meerwerk vastleggen voor schilders",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Meerwerk vastleggen vóór het discussie wordt",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Het haakje: vanaf de klus in 1 minuut "
            "foto, omschrijving, prijs en klantakkoord vastleggen — ook bij houtrot of extra werk."
        ),
        "card": [
            "Foto + omschrijving + prijs",
            "Klantakkoord op de klus",
            "Minder discussie achteraf",
            "5 plekken voor begin 2027",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen over je werk, dan zet ik je op de lijst."
        ),
    },
    {
        "slug": "winterwerk",
        "dir": "winterwerk",
        "path": "/schilders/winterwerk/",
        "title": "Binnenwerk wanneer buitenwerk stopt | JP Web Creation",
        "description": (
            "Bestaande klanten en buurtbewoners gericht benaderen voor binnenwerk. "
            "Voorrangslijst voor schilders in Kennemerland."
        ),
        "og_alt": "JP Web Creation: winterwerk en binnenwerk voor schilders",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Binnenwerk wanneer buitenwerk stopt",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Het haakje: bestaande klanten en "
            "buurtbewoners gericht benaderen voor binnenwerk, zodra buitenwerk stopt."
        ),
        "card": [
            "Gericht binnenwerk werven",
            "Bestaande klanten en buurt",
            "Rustige maanden opvangen",
            "5 plekken voor begin 2027",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen over je werk, dan zet ik je op de lijst."
        ),
    },
    {
        "slug": "google-en-reviews",
        "dir": "google-en-reviews",
        "path": "/schilders/google-en-reviews/",
        "title": "Google Bedrijfsprofiel en reviews op orde | JP Web Creation",
        "description": (
            "Google Bedrijfsprofiel op orde plus een vaste reviewstroom zonder zelf te posten. "
            "Voorrangslijst voor schilders in Kennemerland."
        ),
        "og_alt": "JP Web Creation: Google Bedrijfsprofiel en reviews voor schilders",
        "eyebrow": "Voor schilders in Kennemerland",
        "h1": "Beter gevonden op Google, vaste reviewstroom",
        "lead": (
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in regio Kennemerland "
            "(Haarlem, Hoofddorp, Heemstede, Beverwijk). Het haakje: je Google Bedrijfsprofiel "
            "op orde, plus een vaste reviewstroom zonder zelf te posten."
        ),
        "card": [
            "Bedrijfsprofiel op orde",
            "Vaste reviewstroom",
            "Zonder zelf te posten",
            "5 plekken voor begin 2027",
        ],
        "card_note": "Ik kijk eerst of het past. Past het niet, dan zeg ik dat eerlijk.",
        "form_intro": (
            "De voorrangslijst voor begin 2027 staat nu open voor 5 plekken. "
            "Beantwoord vijf korte vragen over je werk, dan zet ik je op de lijst."
        ),
    },
]

MONTHS = [
    ("jan", "januari"),
    ("feb", "februari"),
    ("mrt", "maart"),
    ("apr", "april"),
    ("mei", "mei"),
    ("jun", "juni"),
    ("jul", "juli"),
    ("aug", "augustus"),
    ("sep", "september"),
    ("okt", "oktober"),
    ("nov", "november"),
    ("dec", "december"),
]

CHANNELS = [
    ("mond-tot-mond", "Mond-tot-mond / vaste klanten"),
    ("google", "Google"),
    ("eigen-website", "Eigen website"),
    ("werkspot", "Werkspot"),
    ("trustoo", "Trustoo"),
    ("homedeal", "Homedeal"),
    ("solvari", "Solvari"),
    ("anders", "Anders"),
]


def form_html(page: dict, depth: int) -> str:
    privacy = "../" * depth + "privacyverklaring/"
    return f"""          <form
            class="contact-form"
            action="/contact.php"
            method="post"
            accept-charset="UTF-8"
            data-form="schilders-voorrang"
            data-pijnpunt="{page['slug']}"
            novalidate
          >
            <input type="hidden" name="return_to" value="{page['path']}">
            <input type="hidden" name="form_type" value="schilders-voorrang">
            <input type="hidden" name="pijnpunt" value="{page['slug']}">
            <input type="hidden" name="utm_source" value="" data-utm="utm_source">
            <input type="hidden" name="utm_medium" value="" data-utm="utm_medium">
            <input type="hidden" name="utm_campaign" value="" data-utm="utm_campaign">
            <input type="hidden" name="utm_content" value="" data-utm="utm_content">
            <input type="hidden" name="utm_term" value="" data-utm="utm_term">
            <p id="contact-status" class="form-status" role="status" aria-live="polite" hidden></p>

            <fieldset class="form-fieldset">
              <legend>1. Hoeveel offertes en bezoeken had je de afgelopen 4 weken?</legend>
              <p class="field-hint">Eerst je bedrijfsgrootte. Daarna drie korte getallen. Nul mag.</p>
              <div class="form-check-grid form-check-grid-single" role="radiogroup" aria-describedby="contact-situatie-error">
                <label class="form-check"><input type="radio" name="situatie" value="alleen-ik" required> <span>Alleen ik</span></label>
                <label class="form-check"><input type="radio" name="situatie" value="team-2-5" required> <span>2–5 mensen</span></label>
                <label class="form-check"><input type="radio" name="situatie" value="team-6-15" required> <span>6–15 mensen</span></label>
                <label class="form-check"><input type="radio" name="situatie" value="team-meer-15" required> <span>Meer dan 15</span></label>
              </div>
              <span id="contact-situatie-error" class="field-error" hidden></span>

              <div class="schilders-number-grid" data-offertes-block>
                <label>
                  Offertes gemaakt
                  <input id="contact-offertes_gemaakt" type="number" name="offertes_gemaakt" inputmode="numeric" min="0" max="999" step="1">
                  <span id="contact-offertes_gemaakt-error" class="field-error" hidden></span>
                </label>
                <label>
                  Langs geweest
                  <input id="contact-langs_geweest" type="number" name="langs_geweest" inputmode="numeric" min="0" max="999" step="1">
                  <span id="contact-langs_geweest-error" class="field-error" hidden></span>
                </label>
                <label>
                  Langs geweest zonder opdracht
                  <input id="contact-langs_zonder_opdracht" type="number" name="langs_zonder_opdracht" inputmode="numeric" min="0" max="999" step="1">
                  <span id="contact-langs_zonder_opdracht-error" class="field-error" hidden></span>
                </label>
              </div>
              <label class="form-check schilders-soft-check">
                <input type="checkbox" name="offertes_weet_niet" value="1" data-toggle-block="offertes">
                <span>Weet ik niet</span>
              </label>
              <span id="contact-offertes-error" class="field-error" hidden></span>
            </fieldset>

            <fieldset class="form-fieldset">
              <legend>2. Hoeveel uur ging vorige week naar offertes, administratie en planning?</legend>
              <p class="field-hint">Ook ’s avonds. En waarmee deed je dat?</p>
              <div class="schilders-number-grid schilders-number-grid-pair" data-uren-block>
                <label>
                  Uren vorige week
                  <input id="contact-uren_admin" type="number" name="uren_admin" inputmode="decimal" min="0" max="168" step="0.5">
                  <span id="contact-uren_admin-error" class="field-error" hidden></span>
                </label>
                <label>
                  Hulpmiddel
                  <input id="contact-hulpmiddel" type="text" name="hulpmiddel" maxlength="160" placeholder="Papier, Excel, app, boekhouder…">
                  <span id="contact-hulpmiddel-error" class="field-error" hidden></span>
                </label>
              </div>
              <label class="form-check schilders-soft-check">
                <input type="checkbox" name="uren_weet_niet" value="1" data-toggle-block="uren">
                <span>Weet ik niet</span>
              </label>
              <span id="contact-uren-error" class="field-error" hidden></span>
            </fieldset>

            <fieldset class="form-fieldset">
              <legend>3. Hoe kwamen je klanten de afgelopen 3 maanden bij je?</legend>
              <p class="field-hint">Vink aan wat klopt. Vul daaronder in wat je aan platforms betaalde.</p>
              <div class="form-check-grid form-check-grid-single" role="group" aria-describedby="contact-kanalen-error">
{channel_checks()}
              </div>
              <span id="contact-kanalen-error" class="field-error" hidden></span>

              <div class="schilders-number-grid schilders-number-grid-pair" data-leads-block>
                <label>
                  Betaald aan platforms (€)
                  <input id="contact-leadkosten" type="number" name="leadkosten" inputmode="decimal" min="0" max="999999" step="1">
                  <span id="contact-leadkosten-error" class="field-error" hidden></span>
                </label>
              </div>
              <div class="schilders-soft-checks">
                <label class="form-check schilders-soft-check">
                  <input type="checkbox" name="leadkosten_niets" value="1" data-toggle-block="leads">
                  <span>Niets betaald</span>
                </label>
                <label class="form-check schilders-soft-check">
                  <input type="checkbox" name="leadkosten_weet_niet" value="1" data-toggle-block="leads">
                  <span>Weet ik niet</span>
                </label>
              </div>
              <span id="contact-leadkosten_keuze-error" class="field-error" hidden></span>
            </fieldset>

            <fieldset class="form-fieldset">
              <legend>4. In welke maanden had je minder werk dan je aankon?</legend>
              <p class="field-hint">Afgelopen jaar. Tik aan wat klopt, of kies geen enkele maand.</p>
              <div class="schilders-month-grid" role="group" aria-describedby="contact-maanden-error" data-months-block>
{month_checks()}
              </div>
              <label class="form-check schilders-soft-check">
                <input type="checkbox" name="geen_rustige_maand" value="1" data-toggle-block="months">
                <span>Geen enkele maand</span>
              </label>
              <span id="contact-maanden-error" class="field-error" hidden></span>
            </fieldset>

            <label>
              5. Waar ging de afgelopen maand de meeste tijd of het meeste werk verloren?
              <span class="field-hint">Optioneel. 1–3 zinnen is genoeg. “Niets bijzonders” mag ook.</span>
              <textarea id="contact-open_vraag" name="open_vraag" rows="3" maxlength="2000"></textarea>
              <span id="contact-open_vraag-error" class="field-error" hidden></span>
            </label>

            <label>
              Je naam
              <input id="contact-name" type="text" name="name" autocomplete="name" maxlength="120" required>
              <span id="contact-name-error" class="field-error" hidden></span>
            </label>

            <label>
              Naam van je bedrijf
              <input id="contact-company" type="text" name="company" autocomplete="organization" maxlength="160" required>
              <span id="contact-company-error" class="field-error" hidden></span>
            </label>

            <label>
              E-mailadres
              <input id="contact-email" type="email" name="email" autocomplete="email" maxlength="254" required>
              <span id="contact-email-error" class="field-error" hidden></span>
            </label>

            <label>
              Telefoonnummer
              <span class="field-hint">Optioneel. Handig als ik je even wil bellen.</span>
              <input id="contact-phone" type="tel" name="phone" autocomplete="tel" maxlength="40">
              <span id="contact-phone-error" class="field-error" hidden></span>
            </label>

            <label class="form-honeypot" aria-hidden="true">
              Laat dit veld leeg
              <input type="text" name="hp_bevestig" tabindex="-1" autocomplete="off">
            </label>

            <label class="form-consent">
              <input id="contact-privacy" type="checkbox" name="privacy" value="accepted" required>
              <span>
                Ik ga ermee akkoord dat mijn gegevens worden gebruikt om mij op de voorrangslijst te zetten en contact met mij op te nemen.
                Lees de <a href="{privacy}">privacyverklaring</a>.
              </span>
              <span id="contact-privacy-error" class="field-error form-consent-error" hidden></span>
            </label>

            <button class="button primary" type="submit">Plek reserveren</button>
            <p class="form-after-submit">Ik reageer binnen één werkdag.</p>
          </form>"""


def channel_checks() -> str:
    lines = []
    for value, label in CHANNELS:
        lines.append(
            f'                <label class="form-check"><input type="checkbox" name="kanalen[]" value="{value}"> <span>{label}</span></label>'
        )
    return "\n".join(lines)


def month_checks() -> str:
    lines = []
    for value, label in MONTHS:
        lines.append(
            f'                <label class="form-check"><input type="checkbox" name="maanden[]" value="{value}"> <span>{label}</span></label>'
        )
    return "\n".join(lines)


def page_html(page: dict) -> str:
    depth = 2 if page["dir"] else 1
    root = "../" * depth
    css_styles = f"{root}styles.css?v=102"
    css_page = f"{'../' if page['dir'] else ''}schilders.css?v=4"
    js = f"{root}script.js?v=26"
    brand = root
    card_items = "\n".join(
        f"            <li><span>{i:02d}</span><strong>{text}</strong></li>"
        for i, text in enumerate(page["card"], start=1)
    )
    return f"""<!doctype html>
<html lang="nl">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{page['title']}</title>
    <meta
      name="description"
      content="{page['description']}"
    >
    <meta name="robots" content="noindex, nofollow">
    <link rel="canonical" href="https://jpwebcreation.nl{page['path']}">
    <meta property="og:locale" content="nl_NL">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="JP Web Creation">
    <meta property="og:title" content="{page['title']}">
    <meta property="og:description" content="{page['description']}">
    <meta property="og:url" content="https://jpwebcreation.nl{page['path']}">
    <meta property="og:image" content="https://jpwebcreation.nl/assets/social/jpwebcreation-og.jpg">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{page['og_alt']}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{page['title']}">
    <meta name="twitter:description" content="{page['description']}">
    <meta name="twitter:image" content="https://jpwebcreation.nl/assets/social/jpwebcreation-og.jpg">
    <meta name="twitter:image:alt" content="{page['og_alt']}">
    <link rel="preconnect" href="https://jpwebcreation.nl">
    <link rel="icon" href="/favicon.svg?v=20260714" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png?v=20260714" sizes="32x32" type="image/png">
    <link rel="shortcut icon" href="/favicon.ico?v=20260714" type="image/x-icon">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260714">
    <link rel="stylesheet" href="{css_styles}">
    <link rel="stylesheet" href="{css_page}">
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){{dataLayer.push(arguments);}}
      gtag('consent', 'default', {{analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', wait_for_update: 500}});
      (function () {{
        try {{
          var c = JSON.parse(localStorage.getItem('jpwc_consent') || 'null');
          if (c && c.v === 1 && Date.now() - c.ts < 31536000000) {{
            var ads = c.ads ? 'granted' : 'denied';
            gtag('consent', 'update', {{analytics_storage: c.analytics ? 'granted' : 'denied', ad_storage: ads, ad_user_data: ads, ad_personalization: ads}});
          }}
        }} catch (e) {{}}
      }})();
    </script>
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){{w[l]=w[l]||[];w[l].push({{'gtm.start':
    new Date().getTime(),event:'gtm.js'}});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    }})(window,document,'script','dataLayer','GTM-WQ8RDBNK');</script>
    <!-- End Google Tag Manager -->
  </head>
  <body class="project-page ai-page landing-schilders" data-pijnpunt="{page['slug']}">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-WQ8RDBNK" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <header class="site-header">
      <a class="brand" href="{brand}" aria-label="JP Web Creation home">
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
      <section class="ai-hero schilders-hero" aria-labelledby="schilders-title">
        <div class="ai-hero-copy">
          <p class="eyebrow">{page['eyebrow']}</p>
          <h1 id="schilders-title">{page['h1']}</h1>
          <p>
            {page['lead']}
          </p>
          <div class="hero-actions ai-hero-actions">
            <button
              class="button primary"
              type="button"
              data-open-waitlist
              aria-controls="voorrang"
              aria-expanded="false"
            >
              Zet mij op de voorrangslijst
            </button>
            <a class="button ghost" href="tel:+31621228884">Bel 06 21 22 88 84</a>
          </div>
          <p class="landing-hero-note">Vijf korte vragen. Gratis en vrijblijvend.</p>
        </div>
        <aside class="ai-process-card" aria-label="Wat je vooraf weet">
          <p class="eyebrow">Wat je vooraf weet</p>
          <ol>
{card_items}
          </ol>
          <p>{page['card_note']}</p>
        </aside>
      </section>

      <section
        id="voorrang"
        class="contact-section schilders-waitlist"
        aria-labelledby="schilders-waitlist-title"
        hidden
      >
        <div>
          <p class="eyebrow">Voorrangslijst</p>
          <h2 id="schilders-waitlist-title">Plek reserveren</h2>
          <p class="schilders-waitlist-intro">
            {page['form_intro']}
          </p>

{form_html(page, depth)}
        </div>
        <div class="contact-panel">
          <p class="eyebrow landing-contact-eyebrow">Liever direct?</p>
          <a href="tel:+31621228884">
            <span>Bel</span>
            <strong>06 21 22 88 84</strong>
          </a>
          <a href="https://wa.me/31621228884" target="_blank" rel="noopener">
            <span>App</span>
            <strong>WhatsApp</strong>
          </a>
          <a href="mailto:info@jpwebcreation.nl">
            <span>Mail</span>
            <strong>info@jpwebcreation.nl</strong>
          </a>
          <p>Je neemt rechtstreeks contact met mij op.</p>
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
    <script src="{js}"></script>
    <script src="/consent.js?v=2" defer></script>
  </body>
</html>
"""


def main() -> None:
    for page in PAGES:
        target_dir = OUT / page["dir"] if page["dir"] else OUT
        target_dir.mkdir(parents=True, exist_ok=True)
        path = target_dir / "index.html"
        path.write_text(page_html(page), encoding="utf-8")
        print(f"wrote {path.relative_to(ROOT)}")


if __name__ == "__main__":
    main()
