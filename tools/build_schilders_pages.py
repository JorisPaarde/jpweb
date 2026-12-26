#!/usr/bin/env python3
"""Genereer de 3 schildersproductpagina's: keuze, Profielbeheer, Digitale Opname."""

from __future__ import annotations

import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "schilders"

STYLES_V = "102"
SCHILDERS_CSS_V = "13"
SCRIPT_V = "30"
CONSENT_V = "2"

PERSONAL_LINE = "Ik ben Joris Paardekooper Overman. Je praat rechtstreeks met mij."
PERSONAL_META = "Bernadottelaan 273, 2037 GR Haarlem · KvK 90397320"
HERO_NOTE = (
    "Gratis en vrijblijvend. Eerst je gegevens, daarna vijf korte vragen. "
    "Ik reageer binnen één werkdag."
)
FORM_MICRO = "Gratis en vrijblijvend. Na je antwoorden reageer ik binnen één werkdag."
PRIVACY_LABEL = (
    "Ik ga ermee akkoord dat mijn gegevens worden gebruikt om contact met mij op te nemen. "
    'Lees de <a href="{privacy}">privacyverklaring</a>.'
)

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

PAGES = [
    {
        "slug": "algemeen",
        "dir": "",
        "path": "/schilders/",
        "title": "Voor je schildersbedrijf | JP Web Creation",
        "description": (
            "Eigen aanvragen via Google of minder voor niets rijden? Bekijk Profielbeheer "
            "en Digitale Opname voor je schildersbedrijf. Je praat rechtstreeks met mij."
        ),
        "og_alt": "JP Web Creation: Profielbeheer en Digitale Opname voor schilders",
        "h1": "Eigen aanvragen of minder voor niets rijden?",
        "lead": (
            "Wil je klanten die je rechtstreeks bellen? Of wil je vóór een rit weten wat er "
            "moet gebeuren? Bekijk welk product past bij jouw schilderwerk."
        ),
        "form_h2": "Vertel me wat er speelt",
        "form_intro": (
            "Meld je gratis en vrijblijvend aan. Ik bekijk je antwoorden en neem contact "
            "met je op."
        ),
        "layout": "keuze",
    },
    {
        "slug": "eigen-aanvragen",
        "dir": "eigen-aanvragen",
        "path": "/schilders/eigen-aanvragen/",
        "title": "Eigen aanvragen via Google | JP Web Creation",
        "description": (
            "Eigen aanvragen als schilder via Google? Ik houd je bedrijfsprofiel bij voor "
            "€79/mnd excl. btw. Geen opstartkosten, maandelijks opzegbaar."
        ),
        "og_alt": "JP Web Creation: Profielbeheer voor schilders",
        "h1": "Liever rechtstreeks gebeld voor schilderwerk?",
        "lead": (
            "Betaal je voor gedeelde leads op Werkspot, Trustoo of Homedeal? Met "
            "Profielbeheer houd ik je Google-bedrijfsprofiel verzorgd en actueel. Voor "
            "klanten die jouw schilderwerk zoeken en rechtstreeks contact willen opnemen."
        ),
        "form_h2": "Wil je je Google-bedrijfsprofiel laten bijhouden?",
        "form_intro": (
            "Meld je gratis en vrijblijvend aan. Ik bekijk je antwoorden en neem contact "
            "met je op over Profielbeheer."
        ),
        "layout": "profielbeheer",
    },
    {
        "slug": "voor-niets-rijden",
        "dir": "voor-niets-rijden",
        "path": "/schilders/voor-niets-rijden/",
        "title": "Digitale Opname voor schilders | JP Web Creation",
        "description": (
            "Vóór je instapt weten of de rit loont? Met Digitale Opname bekijk je foto's, "
            "type schilderwerk en gewenste periode. Jij beslist over de volgende stap."
        ),
        "og_alt": "JP Web Creation: Digitale Opname voor schilders",
        "h1": "Weet vóór je instapt of de rit en offerte lonen",
        "lead": (
            "Je rijdt voor een opname naar een klant en hoort daar dat het werk pas volgend "
            "jaar speelt. Met Digitale Opname krijg je vooraf informatie over het "
            "schilderwerk. Jij beoordeelt of je genoeg weet voor een offerte of een bezoek "
            "nodig hebt."
        ),
        "form_h2": "Wil je aanvragen vooraf kunnen beoordelen?",
        "form_intro": (
            "Meld je gratis en vrijblijvend aan. Ik bekijk je antwoorden en neem contact "
            "met je op over Digitale Opname voor jouw schilderwerk."
        ),
        "layout": "digitale-opname",
    },
]


def paragraphs(texts: list[str], indent: str = "            ") -> str:
    return "\n".join(f"{indent}<p>{text}</p>" for text in texts)


def channel_checks() -> str:
    return "\n".join(
        f'                <label class="form-check"><input type="checkbox" name="kanalen[]" value="{value}"> <span>{label}</span></label>'
        for value, label in CHANNELS
    )


def month_checks() -> str:
    return "\n".join(
        f'                <label class="form-check"><input type="checkbox" name="maanden[]" value="{value}"> <span>{label}</span></label>'
        for value, label in MONTHS
    )


def personal_block() -> str:
    return f"""          <div class="schilders-personal">
            <img
              class="schilders-personal-photo"
              src="/assets/joris-paardekooper.webp"
              alt="Joris Paardekooper Overman van JP Web Creation"
              width="64"
              height="64"
              loading="lazy"
              decoding="async"
            >
            <div class="schilders-personal-copy">
              <strong>Joris Paardekooper Overman</strong>
              <p>{PERSONAL_LINE}</p>
              <p class="schilders-personal-meta">{PERSONAL_META}</p>
            </div>
          </div>"""


def voorbeeld_profielbeheer() -> str:
    return """          <aside class="schilders-voorbeeld schilders-voorbeeld-compare" aria-label="Voorbeeld, geen echte klant">
            <p class="schilders-voorbeeld-label">Voorbeeld, geen echte klant</p>
            <p class="schilders-voorbeeld-title">Jouw schildersbedrijf</p>
            <div class="schilders-voorbeeld-panels">
              <div class="schilders-voorbeeld-panel">
                <p class="schilders-voorbeeld-panel-label">Profiel dat stilstaat</p>
                <span class="schilders-voorbeeld-photo" aria-hidden="true">Oude werkfoto's</span>
                <p class="schilders-voorbeeld-value">Oud bericht: van vorig jaar</p>
              </div>
              <div class="schilders-voorbeeld-panel">
                <p class="schilders-voorbeeld-panel-label">Bijgehouden profiel</p>
                <div class="schilders-voorbeeld-photos">
                  <span class="schilders-voorbeeld-photo" aria-hidden="true">Actuele foto van kozijnwerk</span>
                  <span class="schilders-voorbeeld-photo" aria-hidden="true">Actuele foto van binnenwerk</span>
                </div>
                <p>Diensten: binnen- en buitenschilderwerk</p>
                <p>Recent bericht: Deze maand schilderwerk aan buitenkozijnen</p>
                <button class="button primary schilders-voorbeeld-button" type="button" disabled tabindex="-1">Bel Jouw schildersbedrijf</button>
              </div>
            </div>
          </aside>"""


def voorbeeld_digitale_opname() -> str:
    return """          <aside class="schilders-voorbeeld" aria-label="Voorbeeld, geen echte klant">
            <p class="schilders-voorbeeld-label">Voorbeeld, geen echte klant</p>
            <p class="schilders-voorbeeld-title">Digitale Opname bij Jouw schildersbedrijf</p>
            <div class="schilders-voorbeeld-fields">
              <div class="schilders-voorbeeld-field">
                <span class="schilders-voorbeeld-key">Type werk</span>
                <span class="schilders-voorbeeld-value">Buitenkozijnen schilderen</span>
              </div>
              <div class="schilders-voorbeeld-field">
                <span class="schilders-voorbeeld-key">Foto's</span>
                <div class="schilders-voorbeeld-uploads">
                  <span class="schilders-voorbeeld-upload" aria-hidden="true">Foto van het kozijn</span>
                  <span class="schilders-voorbeeld-upload" aria-hidden="true">Detailfoto van de verflaag</span>
                </div>
              </div>
              <div class="schilders-voorbeeld-field">
                <span class="schilders-voorbeeld-key">Gewenste periode</span>
                <span class="schilders-voorbeeld-value">In overleg</span>
              </div>
            </div>
            <p class="schilders-voorbeeld-key">Jouw volgende stap</p>
            <div class="schilders-voorbeeld-actions">
              <button class="button ghost schilders-voorbeeld-button" type="button" disabled tabindex="-1">Offerte voorbereiden</button>
              <button class="button ghost schilders-voorbeeld-button" type="button" disabled tabindex="-1">Aanvullen vragen</button>
              <button class="button ghost schilders-voorbeeld-button" type="button" disabled tabindex="-1">Langsgaan</button>
            </div>
          </aside>"""


def product_cards() -> str:
    return """      <section class="schilders-story schilders-product-section" aria-labelledby="schilders-keuze-title">
        <div class="section-heading">
          <h2 id="schilders-keuze-title">Kies wat bij je speelt</h2>
        </div>
        <div class="schilders-product-cards">
          <article class="schilders-product-card">
            <h3>Profielbeheer</h3>
            <p>
              Voor eigen aanvragen via Google in plaats van gedeelde leads op Werkspot,
              Trustoo of Homedeal. Ik houd je Google-bedrijfsprofiel verzorgd en actueel.
              Ik beloof geen aantal aanvragen of positie.
            </p>
            <p class="schilders-product-price">
              €79/mnd excl. btw, all-in. Geen opstartkosten. Maandelijks opzegbaar.
            </p>
            <a class="button primary" href="/schilders/eigen-aanvragen/">Bekijk Profielbeheer</a>
          </article>
          <article class="schilders-product-card">
            <h3>Digitale Opname</h3>
            <p>
              Tegen voor niets rijden. Bekijk vooraf het type schilderwerk, foto's en de
              gewenste periode in één dossier per aanvraag. Jij beslist of je kunt offreren,
              aanvulling vraagt of langsgaat.
            </p>
            <p class="schilders-product-price">
              Je krijgt vooraf een voorstel met kosten.
            </p>
            <a class="button primary" href="/schilders/voor-niets-rijden/">Bekijk Digitale Opname</a>
          </article>
        </div>
      </section>"""


def content_profielbeheer() -> str:
    bullets = "\n".join(
        f"            <li>{text}</li>"
        for text in [
            "Ik schrijf en plaats 4 lokale berichten per maand over jouw werk of aanbod.",
            "Ik zorg dat je categorieën en diensten kloppen, met een korte uitleg bij je diensten.",
            "Ik houd je foto's op orde. Stuur je nieuwe werkfoto's, dan zet ik ze erbij.",
            "Je krijgt elke maand een korte mail met wat ik gedaan heb en hoe je profiel ervoor staat.",
        ]
    )
    return f"""      <section class="schilders-story" aria-labelledby="schilders-misgaat-title">
        <div class="section-heading">
          <h2 id="schilders-misgaat-title">Eigen aanvragen via Google</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Je wilt dat klanten jou rechtstreeks benaderen. Op je Google-bedrijfsprofiel
            kunnen ze zien welk schilderwerk je doet en je bellen. Ik houd dat profiel bij,
            zodat je recente werk zichtbaar is.
          </p>
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-aanpak-title">
        <div class="section-heading">
          <h2 id="schilders-aanpak-title">Dit doe ik met Profielbeheer</h2>
        </div>
        <div class="schilders-story-copy">
          <ul class="schilders-bullet-list">
{bullets}
          </ul>
          <p>Je blijft zelf eigenaar van je profiel. Ik regel samen met jou dat ik erbij kan.</p>
        </div>
      </section>

      <section class="schilders-voorbeeld-section" aria-label="Voorbeeld">
{voorbeeld_profielbeheer()}
      </section>

      <section class="schilders-story" aria-labelledby="schilders-kosten-title">
        <div class="section-heading">
          <h2 id="schilders-kosten-title">Wat het kost en wat je kunt verwachten</h2>
        </div>
        <div class="schilders-story-copy">
          <p>Profielbeheer kost €79 per maand excl. btw, all-in. Geen opstartkosten. Maandelijks opzegbaar.</p>
          <p>Ik beloof geen plek bovenaan Google en geen aantal aanvragen. Wel een profiel dat er verzorgd en actueel uitziet.</p>
        </div>
      </section>
"""


def content_digitale_opname() -> str:
    return f"""      <section class="schilders-story" aria-labelledby="schilders-misgaat-title">
        <div class="section-heading">
          <h2 id="schilders-misgaat-title">Zo werkt Digitale Opname voor schilderwerk</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            De klant krijgt een persoonlijke link en beantwoordt vragen over het type werk
            en de gewenste periode. Daarbij levert de klant foto's aan, bijvoorbeeld van het
            kozijn en de verflaag. De klant hoeft niets te installeren.
          </p>
          <p>
            Je kunt de opname ook zelf invullen of samen met de klant doen. Antwoorden en
            foto's komen samen in één dossier per aanvraag. Jij beoordeelt of je een offerte
            kunt voorbereiden, aanvulling nodig hebt of langsgaat.
          </p>
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-aanpak-title">
        <div class="section-heading">
          <h2 id="schilders-aanpak-title">Een bezoek kan nodig blijven</h2>
        </div>
        <div class="schilders-story-copy">
          <p>
            Digitale Opname vervangt niet ieder bezoek. Een onduidelijke foto vraagt om
            aanvulling. Jij bepaalt welke foto of toelichting ontbreekt en of je de situatie
            ter plekke moet bekijken.
          </p>
{voorbeeld_digitale_opname()}
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-kosten-title">
        <div class="section-heading">
          <h2 id="schilders-kosten-title">Eerst een voorstel</h2>
        </div>
        <div class="schilders-story-copy">
          <p>Je krijgt vooraf een voorstel met kosten. Jij beslist of je verder wilt.</p>
        </div>
      </section>
"""


def research_fields_html() -> str:
    return f"""            <fieldset class="form-fieldset">
              <legend>1. Hoeveel offertes heb je de afgelopen 4 weken gemaakt, en bij hoeveel daarvan ben je eerst langs geweest om te kijken? Hoeveel van die bezoeken leverden (nog) geen opdracht op?</legend>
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
              <legend>2. Hoeveel uur was je vorige week kwijt aan offertes uitwerken, administratie en planning, ook 's avonds? Waarmee deed je dat (papier, Excel, app, boekhouder)?</legend>
              <p class="field-hint">Vul uren in en waarmee je dat deed.</p>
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
              <legend>3. Hoe kwamen je klanten de afgelopen 3 maanden bij je, en wat heb je in die tijd betaald aan Werkspot, Trustoo, Homedeal of andere platforms?</legend>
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
              <legend>4. In welke maanden van het afgelopen jaar had je minder werk dan je aankon?</legend>
              <p class="field-hint">Tik aan wat klopt, of kies geen enkele maand.</p>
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
              5. Waar ging bij jou de afgelopen maand de meeste tijd of het meeste werk verloren? Wat gebeurde er?
              <span class="field-hint">Optioneel. 1 tot 3 zinnen is genoeg. "Niets bijzonders" mag ook.</span>
              <textarea id="contact-open_vraag" name="open_vraag" rows="3" maxlength="2000"></textarea>
              <span id="contact-open_vraag-error" class="field-error" hidden></span>
            </label>"""


def contact_fields_html(privacy: str) -> str:
    return f"""            <label>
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
                {PRIVACY_LABEL.format(privacy=privacy)}
              </span>
              <span id="contact-privacy-error" class="field-error form-consent-error" hidden></span>
            </label>"""


def form_html(page: dict, depth: int) -> str:
    privacy = "../" * depth + "privacyverklaring/"
    return f"""          <form
            class="contact-form"
            action="/contact.php"
            method="post"
            accept-charset="UTF-8"
            data-form="schilders-voorrang"
            data-pijnpunt="{page['slug']}"
            data-two-step="1"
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

            <div class="schilders-form-step" data-step="1">
              <p class="schilders-step-indicator">Stap 1 van 2</p>
{contact_fields_html(privacy)}
              <button class="button primary" type="button" data-schilders-next>Verder naar de vijf vragen</button>
            </div>

            <div class="schilders-form-step" data-step="2">
              <p class="schilders-step-indicator">Stap 2 van 2</p>
{research_fields_html()}
              <div class="schilders-form-step-actions">
                <button class="button ghost" type="button" data-schilders-back>Terug</button>
                <button class="button primary" type="submit">Meld je gratis aan</button>
              </div>
              <p class="form-after-submit">{FORM_MICRO}</p>
            </div>
          </form>"""


def middle_content(page: dict) -> str:
    layout = page["layout"]
    if layout == "keuze":
        return product_cards()
    if layout == "profielbeheer":
        return content_profielbeheer()
    return content_digitale_opname()


def page_html(page: dict) -> str:
    depth = 2 if page["dir"] else 1
    root = "../" * depth
    css_styles = f"{root}styles.css?v={STYLES_V}"
    css_page = f"{'../' if page['dir'] else ''}schilders.css?v={SCHILDERS_CSS_V}"
    js = f"{root}script.js?v={SCRIPT_V}"
    brand = root
    body_class = "project-page ai-page landing-schilders landing-schilders-go"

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
  <body class="{body_class}" data-pijnpunt="{page['slug']}">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-WQ8RDBNK" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <header class="site-header schilders-header">
      <a class="brand" href="{brand}" aria-label="JP Web Creation home">
        <span class="brand-mark" aria-hidden="true">
          <img class="brand-mark-image brand-mark-image-light" src="/assets/logo/logo-mark-diap.svg" alt="" width="38" height="38">
          <img class="brand-mark-image brand-mark-image-dark" src="/assets/logo/logo-mark.svg" alt="" width="38" height="38">
        </span>
        <span>JP Web Creation</span>
      </a>
      <a class="header-phone" href="tel:+31621228884">06 21 22 88 84</a>
    </header>

    <main>
      <section class="ai-hero schilders-hero schilders-hero-single" aria-labelledby="schilders-title">
        <div class="ai-hero-copy">
          <h1 id="schilders-title">{page['h1']}</h1>
          <p>
            {page['lead']}
          </p>
{personal_block()}
          <div class="hero-actions ai-hero-actions">
            <button
              class="button primary"
              type="button"
              data-open-waitlist
              aria-controls="voorrang"
              aria-expanded="false"
            >
              Meld je gratis aan
            </button>
            <a class="button ghost" href="tel:+31621228884">Bel 06 21 22 88 84</a>
          </div>
          <p class="landing-hero-note">{HERO_NOTE}</p>
        </div>
      </section>

{middle_content(page)}

      <section
        id="voorrang"
        class="contact-section schilders-waitlist"
        aria-labelledby="schilders-waitlist-title"
        hidden
      >
        <div>
          <h2 id="schilders-waitlist-title">{page['form_h2']}</h2>
          <p class="schilders-waitlist-intro">
            {page['form_intro']}
          </p>

{form_html(page, depth)}
        </div>
        <div class="contact-panel">
          <p class="landing-contact-eyebrow"><strong>Liever direct?</strong></p>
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
    <script src="/consent.js?v={CONSENT_V}" defer></script>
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

    for obsolete in ("google-en-reviews", "meerwerk-vastleggen", "winterwerk"):
        obsolete_dir = OUT / obsolete
        if obsolete_dir.exists():
            for child in obsolete_dir.rglob("*"):
                if child.is_file():
                    child.unlink()
            for child in sorted(obsolete_dir.rglob("*"), reverse=True):
                if child.is_dir():
                    child.rmdir()
            obsolete_dir.rmdir()
            print(f"removed schilders/{obsolete}/")

    nap = ROOT / ".github" / "scripts" / "nap.py"
    subprocess.run([sys.executable, str(nap)], check=True)


if __name__ == "__main__":
    main()
