#!/usr/bin/env python3
"""Genereer de 2 schildersfunnels v3: Profielbeheer + Digitale Opname."""

from __future__ import annotations

import shutil
import subprocess
import sys
from pathlib import Path
from urllib.parse import quote

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "schilders"

STYLES_V = "103"
SCHILDERS_CSS_V = "31"
SCRIPT_V = "52"
CONSENT_V = "12"

# Synchroon vóór GTM: #jpwc_sclk=… → paginageheugen, strip uit URL.
# Geen dataLayer/cookies/localStorage/sessionStorage vóór ads-toestemming.
SCHILDERS_CLICK_FRAGMENT_BOOT = """    <script>
(function () {
  var FLAG = 'jpwc_sclk';
  var KEYS = ['gclid', 'gbraid', 'wbraid', 'fbclid'];
  try {
    var raw = (location.hash || '').replace(/^#/, '');
    if (!raw || raw.indexOf(FLAG) === -1) return;
    var params = new URLSearchParams(raw);
    var flagOk = params.get(FLAG) === '1';
    var bag = {};
    var i, key, val, ts, hasId, left, next, c, refused, ms;
    for (i = 0; i < KEYS.length; i++) {
      key = KEYS[i];
      val = String(params.get(key) || '').trim().slice(0, 200);
      if (/^[A-Za-z0-9._-]+$/.test(val)) bag[key] = val;
    }
    ts = String(params.get('click_ts') || '');
    hasId = !!(bag.gclid || bag.gbraid || bag.wbraid || bag.fbclid);
    params.delete(FLAG);
    for (i = 0; i < KEYS.length; i++) params.delete(KEYS[i]);
    params.delete('click_ts');
    left = params.toString();
    next = location.pathname + location.search + (left ? '#' + left : '');
    try {
      history.replaceState({}, '', next);
    } catch (e) {
      return;
    }
    if (!flagOk || !hasId) return;
    refused = false;
    try {
      c = JSON.parse(localStorage.getItem('jpwc_consent') || 'null');
      if (c && c.v === 1 && !c.ads) refused = true;
    } catch (e2) {}
    if (refused) return;
    if (/^\\d{4}-\\d{2}-\\d{2}T/.test(ts)) {
      ms = Date.parse(ts);
      if (!isNaN(ms) && ms <= Date.now() + 60000 && Date.now() - ms <= 7776000000) {
        bag.click_ts = ts;
      }
    }
    if (!bag.click_ts) bag.click_ts = new Date().toISOString();
    window.__jpwc_sclk_mem = bag;
  } catch (e3) {}
})();
    </script>
"""

# Productie-demo als klant (koppeling.md). UTM wordt client-side aangevuld.
DEMO_RETURN = "/schilders/voor-niets-rijden/#voorstel"
DEMO_URL = (
    "https://intake-engine.nl/demo/start"
    "?template=schilders"
    "&rol=klant"
    f"&return={quote(DEMO_RETURN, safe='')}"
)
PERSONAL_LINE = "Ik ben Joris Paardekooper Overman. Je praat rechtstreeks met mij."
PERSONAL_META = "Bernadottelaan 273, 2037 GR Haarlem · KvK&nbsp;90397320"
PRIVACY_TEXT = (
    'Ik ga akkoord met de <a href="{privacy}">privacyverklaring</a> en geef toestemming '
    "om contact met mij op te nemen over deze aanvraag."
)

PAGES = [
    {
        "slug": "eigen-aanvragen",
        "dir": "eigen-aanvragen",
        "path": "/schilders/eigen-aanvragen/",
        "title": "Eigen aanvragen via Google | JP Web Creation",
        "description": (
            "Laat je Google-bedrijfsprofiel bijhouden voor €79/mnd excl. btw. "
            "Maximaal 1 schilder per werkgebied. Vraag je gratis Plek- en Profielcheck aan."
        ),
        "og_alt": "JP Web Creation: Profielbeheer voor schilders",
        "form_anchor": "plek-profielcheck",
        "layout": "profielbeheer",
    },
    {
        "slug": "voor-niets-rijden",
        "dir": "voor-niets-rijden",
        "path": "/schilders/voor-niets-rijden/",
        "title": "Digitale Opname voor schilders | JP Web Creation",
        "description": (
            "Bekijk foto's, schilderwerk en gewenste periode vóór je de bus instapt. "
            "Probeer de schildersdemo. Vraag daarna een schriftelijk voorstel met kosten aan."
        ),
        "og_alt": "JP Web Creation: Digitale Opname voor schilders",
        "form_anchor": "voorstel",
        "layout": "digitale-opname",
    },
]


def personal_photo(*, loading: str = "lazy") -> str:
    return f"""            <img
              class="schilders-personal-photo"
              src="/assets/joris-paardekooper-128.webp"
              srcset="/assets/joris-paardekooper-128.webp 128w, /assets/joris-paardekooper.webp 800w"
              sizes="64px"
              alt="Joris Paardekooper Overman van JP Web Creation"
              width="64"
              height="64"
              loading="{loading}"
              decoding="async"
            >"""


def personal_inline() -> str:
    return f"""          <div class="schilders-personal">
{personal_photo()}
            <div class="schilders-personal-copy">
              <strong>Joris Paardekooper Overman</strong>
              <p>{PERSONAL_LINE}</p>
              <p class="schilders-personal-meta">{PERSONAL_META}</p>
            </div>
          </div>"""


def joris_block(intro: str, faqs_html: str, cross_html: str) -> str:
    return f"""      <section class="schilders-story schilders-joris-section" aria-labelledby="schilders-joris-title">
        <div class="section-heading">
          <h2 id="schilders-joris-title">Je praat rechtstreeks met mij</h2>
        </div>
        <div class="schilders-story-copy">
          <div class="schilders-personal">
{personal_photo()}
            <div class="schilders-personal-copy">
              <p>{intro}</p>
              <p class="schilders-personal-meta">Bernadottelaan 273, 2037 GR Haarlem · KvK&nbsp;90397320</p>
            </div>
          </div>
          <p>
            <a class="button ghost schilders-joris-phone" href="tel:+31621228884">Bel 06 21 22 88 84</a>
          </p>
          <div class="schilders-faq">
{faqs_html}
          </div>
{cross_html}
        </div>
      </section>"""


def exclusivity_diagram() -> str:
    return """          <aside class="schilders-exclusivity" aria-label="Werkgebied-exclusiviteit">
            <svg class="schilders-exclusivity-svg" viewBox="0 0 320 220" role="img" aria-labelledby="exclusivity-title exclusivity-desc">
              <title id="exclusivity-title">Maximaal 1 schilder per werkgebied</title>
              <desc id="exclusivity-desc">Cirkel van 3 kilometer. In Amsterdam geldt 2 kilometer, daarbuiten 3 kilometer.</desc>
              <circle cx="160" cy="100" r="78" fill="rgba(49,95,79,0.10)" stroke="#315f4f" stroke-width="2"></circle>
              <circle cx="160" cy="100" r="6" fill="#e5ad4d"></circle>
              <text x="160" y="100" text-anchor="middle" dy="32" fill="#143024" font-size="13" font-family="system-ui,sans-serif">3 km</text>
            </svg>
            <p class="schilders-exclusivity-label"><strong>Maximaal 1 schilder per werkgebied</strong></p>
            <p class="schilders-exclusivity-note">Amsterdam: 2 km. Daarbuiten: 3 km.</p>
          </aside>"""


def faq_items(items: list[tuple[str, str]]) -> str:
    blocks = []
    for question, answer in items:
        blocks.append(
            f"""          <div class="schilders-faq-item">
            <h3>{question}</h3>
            <p>{answer}</p>
          </div>"""
        )
    return "\n".join(blocks)


def content_profielbeheer() -> str:
    bullets = "\n".join(
        f"            <li><strong>{title}</strong> {text}</li>"
        for title, text in [
            (
                "4 lokale berichten:",
                "Ik schrijf en plaats 4 berichten per maand over jouw schilderwerk en aanbod. Je hoeft niet elke maand zelf iets aan te leveren.",
            ),
            (
                "Categorieën en diensten op orde:",
                "Ik houd je categorieën en diensten passend bij het schilderwerk dat je uitvoert.",
            ),
            (
                "Foto's op orde:",
                "Eigen werkfoto's die je doorstuurt, zet ik erbij. Zo blijft je recente schilderwerk zichtbaar.",
            ),
            (
                "Een helder maandoverzicht:",
                "Je krijgt elke maand een korte mail met wat ik gedaan heb en hoe je profiel ervoor staat, zonder vakjargon.",
            ),
        ]
    )
    faqs = faq_items(
        [
            (
                "Moet ik zelf teksten schrijven?",
                "Nee. Ik schrijf en plaats de 4 lokale berichten per maand. Heb je eigen werkfoto's, dan stuur je die door en zet ik ze erbij.",
            ),
            (
                "Wat levert Profielbeheer mij op?",
                "Een verzorgd en actueel Google-bedrijfsprofiel waarop klanten je diensten, werkfoto's en contactgegevens zien. Hoeveel mensen contact opnemen, hangt ook af van de vraag in jouw regio. Je kunt maandelijks opzeggen.",
            ),
            (
                "Blijf ik eigenaar van mijn profiel?",
                "Ja. Je blijft zelf eigenaar. Ik regel samen met jou dat ik als beheerder erbij kan.",
            ),
        ]
    )
    # PAG-E3: één product per pagina — geen kruislink naar Digitale Opname.
    cross = ""
    return f"""      <section class="schilders-story" aria-labelledby="schilders-contrast-title">
        <div class="section-heading">
          <h2 id="schilders-contrast-title">Een aanvraag die rechtstreeks bij jou binnenkomt</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Via Trustoo en Homedeal reageren meerdere bedrijven op dezelfde aanvraag.
          </p>
          <p>
            Vindt een klant je telefoonnummer via jouw eigen Google-bedrijfsprofiel, dan belt die
            klant rechtstreeks met jou. Je eigen schilderwerk, diensten en contactgegevens staan bij elkaar.
          </p>
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-maand-title">
        <div class="section-heading">
          <h2 id="schilders-maand-title">Dit doe ik elke maand voor je</h2>
        </div>
        <div class="schilders-story-copy">
          <ul class="schilders-bullet-list">
{bullets}
          </ul>
          <p>Je blijft zelf eigenaar van je Google-bedrijfsprofiel. Ik regel samen met jou dat ik erbij kan.</p>
          <figure class="schilders-shot">
            <img
              src="/assets/schilders/gbp-schilder-maandoverzicht.webp"
              srcset="/assets/schilders/gbp-schilder-maandoverzicht-420.webp 420w, /assets/schilders/gbp-schilder-maandoverzicht-560.webp 560w, /assets/schilders/gbp-schilder-maandoverzicht.webp 780w"
              sizes="(max-width: 900px) 92vw, 390px"
              alt="Voorbeeld van een maandoverzicht voor een schildersbedrijf, met de werkzaamheden van die maand en voorbeeldcijfers"
              width="780"
              height="1100"
              loading="lazy"
              decoding="async"
            >
            <figcaption>Voorbeeld: zo ziet mijn maandoverzicht eruit.</figcaption>
          </figure>
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-exclusief-title">
        <div class="section-heading">
          <h2 id="schilders-exclusief-title">Ik help niet twee concurrenten in dezelfde straat</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Ik werk voor maximaal 1 bedrijf per branche per werkgebied: 2 km in Amsterdam en 3 km daarbuiten.
            Voor deze dienst betekent dat maximaal 1 schilder in dat werkgebied.
          </p>
          <p>
            Is jouw plek al vergeven, dan laat ik dat weten voordat er iets begint. Met de gratis
            Plek- en Profielcheck controleer ik je werkgebied en bekijk ik je Google-bedrijfsprofiel.
          </p>
{exclusivity_diagram()}
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-prijs-title">
        <div class="section-heading">
          <h2 id="schilders-prijs-title">€79 per maand, alles erin</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Profielbeheer kost €79 per maand excl. btw, all-in. €0 opstartkosten. Maandelijks opzegbaar.
          </p>
          <p>
            De 4 lokale berichten, het bijhouden van categorieën, diensten en foto's en het korte
            maandoverzicht zitten erin. Je houdt zelf de regie over je profiel en je abonnement.
          </p>
          <p>
            <a class="button primary" href="#plek-profielcheck">Check mijn plek en profiel</a>
          </p>
        </div>
      </section>

{form_profielbeheer()}

{joris_block(
        "Ik werk vanuit Haarlem voor schilders in heel Nederland. Ik bekijk je Google-bedrijfsprofiel zelf. Besluit je te starten, dan regel ik samen met jou de toegang en houd ik je profiel bij.",
        faqs,
        cross,
    )}
"""


def form_profielbeheer() -> str:
    privacy = "../../privacyverklaring/"
    return f"""      <section
        id="plek-profielcheck"
        class="contact-section schilders-waitlist is-open"
        aria-labelledby="schilders-waitlist-title"
      >
        <div>
          <h2 id="schilders-waitlist-title">Gratis Plek- en Profielcheck</h2>
          <p class="schilders-waitlist-intro">
            Laat je bedrijfsnaam en plaats achter. Ik controleer of jouw werkgebied nog vrij is
            en bekijk je Google-bedrijfsprofiel. Ik stuur je mijn bevindingen per mail. Je zit nergens aan vast.
          </p>
          <form
            class="contact-form"
            action="/contact.php"
            method="post"
            accept-charset="UTF-8"
            data-form="schilders-voorrang"
            data-pijnpunt="eigen-aanvragen"
            novalidate
          >
            <input type="hidden" name="return_to" value="/schilders/eigen-aanvragen/">
            <input type="hidden" name="form_type" value="schilders-voorrang">
            <input type="hidden" name="pijnpunt" value="eigen-aanvragen">
            <input type="hidden" name="utm_source" value="" data-utm="utm_source">
            <input type="hidden" name="utm_medium" value="" data-utm="utm_medium">
            <input type="hidden" name="utm_campaign" value="" data-utm="utm_campaign">
            <input type="hidden" name="utm_content" value="" data-utm="utm_content">
            <input type="hidden" name="utm_term" value="" data-utm="utm_term">
            <input type="hidden" name="lead_ref" value="" data-schilders-lead-ref>
            <input type="hidden" name="revoke_token" value="" data-schilders-revoke-token>
            <input type="hidden" name="ads_consent" value="" data-schilders-ads-consent>
            <input type="hidden" name="ads_consent_ts" value="" data-schilders-ads-consent-ts>
            <input type="hidden" name="click_ts" value="" data-schilders-click="click_ts">
            <input type="hidden" name="gclid" value="" data-schilders-click="gclid">
            <input type="hidden" name="gbraid" value="" data-schilders-click="gbraid">
            <input type="hidden" name="wbraid" value="" data-schilders-click="wbraid">
            <input type="hidden" name="fbclid" value="" data-schilders-click="fbclid">
            <input type="hidden" name="fbc" value="" data-schilders-click="fbc">
            <input type="hidden" name="fbp" value="" data-schilders-click="fbp">
            <p id="contact-status" class="form-status" role="status" aria-live="polite" hidden></p>

            <label>
              Naam van je schildersbedrijf
              <span class="field-hint">Zoals je bedrijf op Google staat.</span>
              <input id="contact-company" type="text" name="company" autocomplete="organization" maxlength="160" required>
              <span id="contact-company-error" class="field-error" hidden></span>
            </label>

            <label>
              Postcode of plaats
              <span class="field-hint">Van de vestiging waarvoor je de check aanvraagt.</span>
              <input id="contact-postcode_plaats" type="text" name="postcode_plaats" autocomplete="postal-code" maxlength="120" required>
              <span id="contact-postcode_plaats-error" class="field-error" hidden></span>
            </label>

            <label>
              E-mailadres
              <span class="field-hint">Hier stuur ik mijn bevindingen naartoe.</span>
              <input id="contact-email" type="email" name="email" autocomplete="email" maxlength="254" required>
              <span id="contact-email-error" class="field-error" hidden></span>
            </label>

            <label>
              Link naar je Google-bedrijfsprofiel of telefoonnummer (niet verplicht)
              <span class="field-hint">Helpt mij het juiste profiel te vinden.</span>
              <input id="contact-profiel_of_telefoon" type="text" name="profiel_of_telefoon" maxlength="300">
              <span id="contact-profiel_of_telefoon-error" class="field-error" hidden></span>
            </label>

            <label class="form-honeypot" aria-hidden="true">
              Laat dit veld leeg
              <input type="text" name="hp_bevestig" tabindex="-1" autocomplete="off">
            </label>

            <label class="form-consent">
              <input id="contact-privacy" type="checkbox" name="privacy" value="accepted" required>
              <span>{PRIVACY_TEXT.format(privacy=privacy)}</span>
              <span id="contact-privacy-error" class="field-error form-consent-error" hidden></span>
            </label>

            <button class="button primary" type="submit">Check mijn plek en profiel</button>
            <p class="form-after-submit">Gratis en vrijblijvend. Je vraagt een check aan en bestelt niets.</p>
          </form>
        </div>
        <div class="contact-panel">
          <p><strong>Liever direct?</strong></p>
          <a href="tel:+31621228884"><span>Bel</span><strong>06 21 22 88 84</strong></a>
          <a href="https://wa.me/31621228884" target="_blank" rel="noopener"><span>App</span><strong>WhatsApp</strong></a>
          <a href="mailto:info@jpwebcreation.nl"><span>Mail</span><strong>info@jpwebcreation.nl</strong></a>
          <p>Je neemt rechtstreeks contact met mij op.</p>
        </div>
      </section>"""


def time_calculator() -> str:
    return f"""          <div
            class="schilders-time-calculator"
            data-schilders-time-calculator
          >
            <div class="schilders-time-field">
              <div class="schilders-time-field-head">
                <label for="schilders-opnames">Opnames per maand</label>
                <input id="schilders-opnames-num" type="number" inputmode="numeric" min="0" max="100" step="1" value="12" data-schilders-num="opnames" aria-label="Opnames per maand als getal">
              </div>
              <input id="schilders-opnames" class="schilders-time-range" type="range" min="0" max="100" step="1" value="12" data-schilders-range="opnames">
            </div>
            <div class="schilders-time-field">
              <div class="schilders-time-field-head">
                <label for="schilders-deel">Deel zonder opdracht</label>
                <span class="schilders-time-unit">
                  <input id="schilders-deel-num" type="number" inputmode="numeric" min="0" max="100" step="1" value="50" data-schilders-num="deel" aria-label="Deel zonder opdracht als percentage">
                  <span aria-hidden="true">%</span>
                </span>
              </div>
              <input id="schilders-deel" class="schilders-time-range" type="range" min="0" max="100" step="1" value="50" data-schilders-range="deel">
            </div>
            <div class="schilders-time-field">
              <div class="schilders-time-field-head">
                <label for="schilders-minuten">Tijd per opname inclusief heen- en terugreis</label>
                <span class="schilders-time-unit">
                  <input id="schilders-minuten-num" type="number" inputmode="numeric" min="15" max="240" step="1" value="90" data-schilders-num="minuten" aria-label="Minuten per opname als getal">
                  <span aria-hidden="true">min</span>
                </span>
              </div>
              <p class="schilders-time-field-hint">Minimaal 15 minuten</p>
              <input id="schilders-minuten" class="schilders-time-range" type="range" min="15" max="240" step="1" value="90" data-schilders-range="minuten">
            </div>
            <div class="schilders-time-result" aria-live="polite">
              <div>
                <span class="schilders-time-result-label">Uur per maand aan opnames zonder opdracht</span>
                <strong><span data-schilders-month-hours>9,0</span></strong>
              </div>
              <div>
                <span class="schilders-time-result-label">Uur per jaar aan opnames zonder opdracht</span>
                <strong><span data-schilders-year-hours>108,0</span></strong>
              </div>
            </div>
            <p class="schilders-time-note" data-schilders-time-summary>
              Je besteedt nu ±<span data-schilders-month-hours-text>9,0</span> uur per maand aan opnames zonder opdracht.
              Ik laat je zien hoeveel daarvan je kunt overslaan.
              <a
                href="{DEMO_URL}"
                target="_blank"
                rel="noopener noreferrer"
                data-schilders-demo-link
                data-demo-pos="rekentool"
              >Open de live schildersdemo</a>
            </p>
          </div>"""


def content_digitale_opname() -> str:
    bullets = "\n".join(
        f"            <li><strong>{title}</strong> {text}</li>"
        for title, text in [
            (
                "Het schilderwerk:",
                "binnen, buiten of beide, plus de onderdelen die de klant wil laten schilderen.",
            ),
            (
                "Staat en bereikbaarheid:",
                "hoe het werk erbij staat en hoe de onderdelen bereikbaar zijn.",
            ),
            (
                "Foto's:",
                "de geüploade foto's bij dezelfde aanvraag, zodat je het werk en details kunt bekijken.",
            ),
            (
                "Periode en adres:",
                "wanneer de klant het werk wil laten doen en waar het is.",
            ),
        ]
    )
    faqs = faq_items(
        [
            (
                "Moet mijn klant iets installeren?",
                "Nee. Je klant opent een persoonlijke link op de telefoon. Je kunt de opname ook zelf of samen invullen.",
            ),
            (
                "Wat als een foto onduidelijk is?",
                "Dan vraag je gericht een extra foto of plan je een bezoek. Jij kiest de volgende stap op basis van het dossier.",
            ),
            (
                "Wat kost het?",
                "Je krijgt vooraf mijn schriftelijke voorstel met kosten, afgestemd op hoe je de opname wilt gebruiken. Jij beslist daarna of je verder wilt.",
            ),
        ]
    )
    # PAG-N4: één product per pagina — geen kruislink naar Profielbeheer.
    cross = ""
    return f"""      <section class="schilders-story" aria-labelledby="schilders-contrast-title">
        <div class="section-heading">
          <h2 id="schilders-contrast-title">Eerst kijken, dan pas rijden</h2>
        </div>
        <div class="schilders-story-copy">
          <h3>Hoe het nu vaak gaat</h3>
          <p>
            Een aanvraag komt binnen. Je belt terug, plant een afspraak en rijdt heen en terug.
            Pas ter plekke hoor je wanneer de klant wil beginnen en zie je wat er moet gebeuren.
            Daarna werk je de opname uit.
          </p>
          <h3>Met Digitale Opname</h3>
          <p>
            Je klant opent een persoonlijke link op de telefoon en vult de opname in. Foto's en
            antwoorden staan in één dossier. Jij bekijkt eerst de klus en kiest daarna je volgende stap:
            een offerte voorbereiden, een extra foto vragen of een gericht bezoek plannen.
          </p>
        </div>
      </section>

      <section class="schilders-story schilders-story-dossier" aria-labelledby="schilders-dossier-title">
        <div class="section-heading">
          <h2 id="schilders-dossier-title">Dit ligt er voordat je een afspraak plant</h2>
        </div>
        <div class="schilders-story-copy schilders-dossier-body">
          <div class="schilders-dossier-copy">
            <ul class="schilders-bullet-list">
{bullets}
            </ul>
            <p>
              Alles staat bij elkaar in één dossier per aanvraag. Je hoeft antwoorden en losse foto's
              niet bij elkaar te zoeken.
            </p>
            <p>
              <a
                href="{DEMO_URL}"
                target="_blank"
                rel="noopener noreferrer"
                data-schilders-demo-link
                data-demo-pos="dossier"
              >Open de live schildersdemo</a>
            </p>
          </div>
          <figure class="schilders-shot schilders-dossier-shot">
            <picture>
              <source
                media="(max-width: 599px)"
                srcset="/assets/schilders/dossier-schilder-v2-390.webp"
                width="390"
                height="1113"
              >
              <source
                media="(max-width: 900px)"
                srcset="/assets/schilders/dossier-schilder-v2-780.webp"
                width="780"
                height="901"
              >
              <img
                src="/assets/schilders/dossier-schilder-v2-1440.webp"
                alt="Demo van een schildersdossier met de antwoorden van Familie Jansen over buitenschilderwerk"
                width="896"
                height="1035"
                loading="lazy"
                decoding="async"
              >
            </picture>
            <figcaption>Demo met testgegevens: zo ontvang je de antwoorden van je klant.</figcaption>
          </figure>
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-reken-title">
        <div class="section-heading">
          <h2 id="schilders-reken-title">Hoeveel tijd zit er in opnames zonder opdracht?</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            De schuifjes staan op een voorbeeld. Zet ze op jouw aantallen. Je ziet hoeveel uur per
            maand en per jaar je nu besteedt aan opnames die geen opdracht opleveren, inclusief reistijd.
          </p>
{time_calculator()}
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-tweede-title">
        <div class="section-heading">
          <h2 id="schilders-tweede-title">Je klant doet de eerste opname. Jij de tweede, als die nodig is.</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Je klant opent een persoonlijke link op de telefoon en hoeft niets te installeren.
            Binnen of buiten, onderdelen, staat, bereikbaarheid, foto's, periode en adres staan daarna bij elkaar.
          </p>
          <p>
            Twijfel je over de ondergrond, houtrot of bereikbaarheid? Dan vraag je een extra foto of
            ga je gericht kijken. Je kunt de opname ook zelf invullen of samen met je klant doen,
            bijvoorbeeld aan de telefoon.
          </p>
        </div>
      </section>

{form_digitale_opname()}

{joris_block(
        "Ik werk vanuit Haarlem voor schilders in heel Nederland. Ik bespreek met je welke informatie je vooraf wilt ontvangen en maak daarvoor een schriftelijk voorstel met kosten.",
        faqs,
        cross,
    )}
"""


def form_digitale_opname() -> str:
    privacy = "../../privacyverklaring/"
    return f"""      <section
        id="voorstel"
        class="contact-section schilders-waitlist is-open"
        aria-labelledby="schilders-waitlist-title"
      >
        <div>
          <h2 id="schilders-waitlist-title">Wil je dit voor jouw schildersbedrijf?</h2>
          <p class="schilders-waitlist-intro">
            Laat je gegevens achter. Ik neem contact op om kort door te nemen hoe jij nu opnames doet.
            Daarna krijg je mijn schriftelijke voorstel met kosten. Jij beslist of je verder wilt.
          </p>
          <form
            class="contact-form"
            action="/contact.php"
            method="post"
            accept-charset="UTF-8"
            data-form="schilders-voorrang"
            data-pijnpunt="voor-niets-rijden"
            novalidate
          >
            <input type="hidden" name="return_to" value="/schilders/voor-niets-rijden/">
            <input type="hidden" name="form_type" value="schilders-voorrang">
            <input type="hidden" name="pijnpunt" value="voor-niets-rijden">
            <input type="hidden" name="utm_source" value="" data-utm="utm_source">
            <input type="hidden" name="utm_medium" value="" data-utm="utm_medium">
            <input type="hidden" name="utm_campaign" value="" data-utm="utm_campaign">
            <input type="hidden" name="utm_content" value="" data-utm="utm_content">
            <input type="hidden" name="utm_term" value="" data-utm="utm_term">
            <input type="hidden" name="lead_ref" value="" data-schilders-lead-ref>
            <input type="hidden" name="revoke_token" value="" data-schilders-revoke-token>
            <input type="hidden" name="ads_consent" value="" data-schilders-ads-consent>
            <input type="hidden" name="ads_consent_ts" value="" data-schilders-ads-consent-ts>
            <input type="hidden" name="click_ts" value="" data-schilders-click="click_ts">
            <input type="hidden" name="gclid" value="" data-schilders-click="gclid">
            <input type="hidden" name="gbraid" value="" data-schilders-click="gbraid">
            <input type="hidden" name="wbraid" value="" data-schilders-click="wbraid">
            <input type="hidden" name="fbclid" value="" data-schilders-click="fbclid">
            <input type="hidden" name="fbc" value="" data-schilders-click="fbc">
            <input type="hidden" name="fbp" value="" data-schilders-click="fbp">
            <p id="contact-status" class="form-status" role="status" aria-live="polite" hidden></p>

            <label>
              Je naam
              <input id="contact-name" type="text" name="name" autocomplete="name" maxlength="120" required>
              <span id="contact-name-error" class="field-error" hidden></span>
            </label>

            <label>
              Naam van je schildersbedrijf
              <input id="contact-company" type="text" name="company" autocomplete="organization" maxlength="160" required>
              <span id="contact-company-error" class="field-error" hidden></span>
            </label>

            <label>
              E-mailadres
              <span class="field-hint">Hier stuur ik mijn reactie naartoe.</span>
              <input id="contact-email" type="email" name="email" autocomplete="email" maxlength="254" required>
              <span id="contact-email-error" class="field-error" hidden></span>
            </label>

            <label>
              Telefoonnummer (niet verplicht)
              <span class="field-hint">Handig als je liever even belt of appt.</span>
              <input id="contact-phone" type="tel" name="phone" autocomplete="tel" maxlength="40">
              <span id="contact-phone-error" class="field-error" hidden></span>
            </label>

            <label>
              Welke vraag mis je nu het vaakst bij een aanvraag? (niet verplicht)
              <span class="field-hint">Eén korte zin is genoeg.</span>
              <input id="contact-open_vraag" type="text" name="open_vraag" maxlength="500">
              <span id="contact-open_vraag-error" class="field-error" hidden></span>
            </label>

            <label class="form-honeypot" aria-hidden="true">
              Laat dit veld leeg
              <input type="text" name="hp_bevestig" tabindex="-1" autocomplete="off">
            </label>

            <label class="form-consent">
              <input id="contact-privacy" type="checkbox" name="privacy" value="accepted" required>
              <span>{PRIVACY_TEXT.format(privacy=privacy)}</span>
              <span id="contact-privacy-error" class="field-error form-consent-error" hidden></span>
            </label>

            <button class="button primary" type="submit">Vraag mijn voorstel aan</button>
            <p class="form-after-submit">Vrijblijvend. Je krijgt eerst een schriftelijk voorstel met kosten en beslist daarna.</p>
          </form>
        </div>
        <div class="contact-panel">
          <p><strong>Liever direct?</strong></p>
          <a href="tel:+31621228884"><span>Bel</span><strong>06 21 22 88 84</strong></a>
          <a href="https://wa.me/31621228884" target="_blank" rel="noopener"><span>App</span><strong>WhatsApp</strong></a>
          <a href="mailto:info@jpwebcreation.nl"><span>Mail</span><strong>info@jpwebcreation.nl</strong></a>
          <p>Je neemt rechtstreeks contact met mij op.</p>
        </div>
      </section>"""


def hero_profielbeheer() -> str:
    return f"""      <section class="ai-hero schilders-hero schilders-hero-split" aria-labelledby="schilders-title">
        <div class="ai-hero-copy">
          <h1 id="schilders-title">Laat klanten jou rechtstreeks bellen via Google</h1>
          <p>
            Ik houd je Google-bedrijfsprofiel elke maand bij met 4 berichten over jouw schilderwerk.
            Per werkgebied help ik maar 1 schilder. Check gratis of jouw plek nog vrij is en wat er
            op je profiel beter kan.
          </p>
          <div class="hero-actions ai-hero-actions">
            <a class="button primary" href="#plek-profielcheck">Check mijn plek en profiel</a>
          </div>
          <p class="landing-hero-note landing-hero-price">
            Profielbeheer kost €79 per maand excl. btw, all-in. Maandelijks opzegbaar.
          </p>
          <p class="landing-hero-note">
            Gratis en vrijblijvend. Ik bekijk je Google-bedrijfsprofiel en stuur je mijn bevindingen per mail.
          </p>
{personal_inline()}
        </div>
        <figure class="schilders-hero-media">
          <img
            src="/assets/schilders/gbp-schilder-hero.webp"
            srcset="/assets/schilders/gbp-schilder-hero-420.webp 420w, /assets/schilders/gbp-schilder-hero-560.webp 560w, /assets/schilders/gbp-schilder-hero.webp 780w"
            sizes="(max-width: 900px) 92vw, 520px"
            alt="Voorbeeld: Google-bericht op een schildersbedrijfsprofiel"
            width="780"
            height="1100"
            loading="eager"
            fetchpriority="high"
            decoding="async"
          >
          <figcaption>Voorbeeld: zo kan een Google-bericht op een schildersbedrijfsprofiel eruitzien.</figcaption>
        </figure>
      </section>"""


def hero_digitale_opname() -> str:
    return f"""      <section class="ai-hero schilders-hero schilders-hero-split" aria-labelledby="schilders-title">
        <div class="ai-hero-copy">
          <h1 id="schilders-title">Bekijk het schilderwerk vóór je de bus instapt</h1>
          <p>
            Met mijn Digitale Opname stuurt je klant via één link vooraf foto's en de gewenste periode.
            Alles komt samen in één dossier per aanvraag. Jij kiest: offerte voorbereiden, een extra
            foto vragen of gericht langsgaan.
          </p>
          <div class="hero-actions ai-hero-actions">
            <a
              class="button primary"
              href="{DEMO_URL}"
              target="_blank"
              rel="noopener noreferrer"
              data-schilders-demo-link
              data-demo-pos="hero"
            >Probeer de schildersdemo</a>
            <a class="button ghost" href="#voorstel">Vraag een voorstel aan</a>
          </div>
          <p class="landing-hero-note">
            De demo is gratis en opent in een nieuw tabblad. Probeer zelf hoe je klant de opname invult.
            Je hoeft niets te installeren. Voor gebruik in je bedrijf krijg je vooraf mijn schriftelijke
            voorstel met kosten.
          </p>
{personal_inline()}
        </div>
        <figure class="schilders-hero-media">
          <img
            src="/assets/schilders/demo-klantstap-390.webp"
            srcset="/assets/schilders/demo-klantstap-420.webp 420w, /assets/schilders/demo-klantstap-560.webp 560w, /assets/schilders/demo-klantstap-390.webp 780w"
            sizes="(max-width: 900px) 92vw, 520px"
            alt="Keuze voor binnen- of buitenschilderwerk in de schildersdemo"
            width="780"
            height="740"
            loading="eager"
            fetchpriority="high"
            decoding="async"
          >
          <figcaption>Mijn schildersdemo met testgegevens.</figcaption>
        </figure>
      </section>"""


def middle_content(page: dict) -> str:
    if page["layout"] == "profielbeheer":
        return content_profielbeheer()
    return content_digitale_opname()


def hero_content(page: dict) -> str:
    if page["layout"] == "profielbeheer":
        return hero_profielbeheer()
    return hero_digitale_opname()


def page_html(page: dict) -> str:
    depth = 2
    root = "../" * depth
    css_styles = f"{root}styles.css?v={STYLES_V}"
    css_page = f"../schilders.css?v={SCHILDERS_CSS_V}"
    js = f"{root}script.js?v={SCRIPT_V}"

    return f"""<!doctype html>
<html lang="nl">
  <head>
    <meta charset="utf-8">
{SCHILDERS_CLICK_FRAGMENT_BOOT}
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{page['title']}</title>
    <meta name="description" content="{page['description']}">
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
  <body class="project-page ai-page landing-schilders landing-schilders-v3" data-pijnpunt="{page['slug']}">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-WQ8RDBNK" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <header class="site-header schilders-header">
      <a class="brand" href="/" aria-label="JP Web Creation home">
        <span class="brand-mark" aria-hidden="true">
          <img class="brand-mark-image" src="/assets/logo/logo-mark.svg" alt="" width="38" height="38">
        </span>
        <span>JP Web Creation</span>
      </a>
      <a class="header-phone" href="tel:+31621228884">06 21 22 88 84</a>
    </header>

    <main>
{hero_content(page)}

{middle_content(page)}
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
    <script src="/consent.js?v={CONSENT_V}" defer></script>
  </body>
</html>
"""


def main() -> None:
    for page in PAGES:
        target_dir = OUT / page["dir"]
        target_dir.mkdir(parents=True, exist_ok=True)
        path = target_dir / "index.html"
        path.write_text(page_html(page), encoding="utf-8")
        print(f"wrote {path.relative_to(ROOT)}")

    index_html = OUT / "index.html"
    if index_html.exists():
        index_html.unlink()
        print("removed schilders/index.html")

    for obsolete in ("google-en-reviews", "meerwerk-vastleggen", "winterwerk"):
        obsolete_dir = OUT / obsolete
        if obsolete_dir.exists():
            shutil.rmtree(obsolete_dir)
            print(f"removed schilders/{obsolete}/")

    nap = ROOT / ".github" / "scripts" / "nap.py"
    subprocess.run([sys.executable, str(nap)], check=True)
    print("2 schildersfunnels bijgewerkt.")


if __name__ == "__main__":
    main()
