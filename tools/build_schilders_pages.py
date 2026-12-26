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
        "title": "Minder offertes in de avonduren | JP Web Creation",
        "description": (
            "Veel tijd kwijt aan offertes en aanvragen die niets opleveren? "
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in heel Nederland. Gratis aanmelden."
        ),
        "og_alt": "JP Web Creation: voorrangslijst voor schilders in heel Nederland",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Minder offertes in de avonduren, meer klussen die bij je passen",
        "lead": (
            "Je staat de hele dag op de steiger of binnen te schilderen, en 's avonds zit je nog "
            "achter offertes voor klanten die later niets laten horen. Ik kijk met je waar de uren "
            "blijven hangen en pak één ding aan dat je bij de eerstvolgende aanvraag al merkt. "
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "Je weet hoe het gaat. Overdag werk je, 's avonds zit je aan de keukentafel een "
                "offerte uit te werken voor een klant die ook bij andere schilders een prijs heeft "
                "gevraagd. Soms hoor je er nooit meer iets van. Soms hoor je pas aan de deur dat "
                "het werk volgend jaar speelt."
            ),
            "Die uren krijg je niet terug, en ze gaan van je eigen avond af.",
        ],
        "aanpak": [
            (
                "Je vult vijf korte vragen in. Ik bel of mail je binnen één werkdag en vraag naar "
                "een recente klus waar het stroef liep. Daarna kies ik één verbetering die ik voor "
                "je uitwerk, bijvoorbeeld klanten die vooraf foto's sturen of meerwerk dat je "
                "vanaf de klus vastlegt."
            ),
            (
                "Ik begin bij wat je nu al gebruikt, dus je hoeft geen nieuw programma te leren. "
                "Jij vertelt hoe het gaat, ik werk het uit en leg je uit hoe het werkt. Je hoort "
                "eerst wat ik ga maken en wat het kost, en daarna beslis jij. Wat het uiteindelijk "
                "oplevert hangt af van jouw bedrijf, dus dat beloof ik niet vooraf."
            ),
        ],
        "card": [
            "5 plekken, begin 2027. Voor schildersbedrijven in heel Nederland, voor mijn hele aanbod samen.",
            "Je praat rechtstreeks met mij. Geen verkoper en geen bureau.",
            "Ik begin bij wat je nu al hebt. Is dat genoeg, dan hoor je dat van mij.",
            "Eerst mijn voorstel, dan jouw beslissing. Aanmelden kost niets en reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Past het niet bij jouw bedrijf, of kun je het met wat je nu "
            "hebt prima oplossen, dan zeg ik dat eerlijk en laat ik het daarbij."
        ),
        "form_h2": "Vertel me waar je tijd blijft hangen",
        "form_intro": (
            "Vijf korte vragen over je laatste weken. De eerste gaat over de offertes en bezoeken "
            "van de afgelopen vier weken. Een schatting is genoeg en bij elke vraag mag je "
            '"weet ik niet" kiezen. Ik lees je antwoorden zelf.'
        ),
    },
    {
        "slug": "voor-niets-rijden",
        "dir": "voor-niets-rijden",
        "path": "/schilders/voor-niets-rijden/",
        "title": "Weet vóór je instapt of de rit loont | JP Web Creation",
        "description": (
            "Rijd je vaak naar een opname waar geen klus uit komt? Laat klanten vooraf foto's en "
            "planning sturen. 5 plekken begin 2027 in heel Nederland."
        ),
        "og_alt": "JP Web Creation: weet vóór je instapt of de rit loont",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Weet vóór je instapt of de rit de moeite waard is",
        "lead": (
            "Een klant vraagt een offerte voor de kozijnen. Je rijdt erheen en hoort aan de deur "
            "dat het werk pas volgend jaar speelt. Ik laat de klant vooraf foto's en de gewenste "
            "planning doorgeven, zodat jij dat ziet vóór je de auto start. Begin 2027 open ik "
            "5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "Je rijdt naar een opname, loopt het huis rond, neemt de maten op en maakt 's avonds "
                "de offerte. Daarna hoor je niets meer. Of de klant blijkt al andere schilders te "
                "hebben laten komen en wil vooral weten wat jij kost."
            ),
            (
                "Dat is een stuk van je dag en van je avond, weg voor iets wat een paar foto's en "
                "één vraag vooraf je hadden kunnen vertellen."
            ),
        ],
        "aanpak": [
            (
                "Ik zet een korte aanvraag voor je klaar. De klant geeft aan welk werk het is en "
                "wanneer het moet gebeuren, en stuurt foto's mee van het kozijn, de verflaag en de "
                "plek eromheen. Jij krijgt dat binnen en ziet meteen of je door wilt vragen of een "
                "bezoek inplant."
            ),
            (
                "Jij hoeft geen formulier te bouwen en niets te leren. Ik richt de vragen in op "
                "jouw soort werk en leg uit hoe je het gebruikt. Een foto laat natuurlijk niet "
                "alles zien, houtrot achter de verf bijvoorbeeld. Twijfel je, dan ga je gewoon "
                "langs. Je beslist alleen met meer informatie dan nu."
            ),
        ],
        "card": [
            "Foto's en planning vóór je rijdt. De klant levert ze aan voordat jij een afspraak maakt.",
            "Jij beslist of je langsgaat. Bij twijfel kijk je ter plaatse, zoals altijd.",
            "Ik richt het in. Jij bouwt niets en leert geen nieuw programma.",
            "5 plekken, begin 2027. Voor mijn hele aanbod samen. Aanmelden reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Ik kijk eerst of dit bij jouw aanvragen helpt. Past het niet, "
            "dan zeg ik dat eerlijk. Wat ik maak en wat het kost, hoor je vooraf."
        ),
        "form_h2": "Hoeveel ritjes leverden niets op?",
        "form_intro": (
            "De eerste vraag gaat over je offertes en bezoeken van de afgelopen vier weken, ook "
            "die zonder opdracht. Een schatting is prima, en nul mag ook. Ik lees je antwoorden zelf."
        ),
    },
    {
        "slug": "eigen-aanvragen",
        "dir": "eigen-aanvragen",
        "path": "/schilders/eigen-aanvragen/",
        "title": "Eigen aanvragen voor je schildersbedrijf | JP Web Creation",
        "description": (
            "Betaald voor een aanvraag en daarna niets gehoord? Ik richt een eigen route in voor "
            "directe aanvragen. 5 plekken begin 2027 in heel Nederland."
        ),
        "og_alt": "JP Web Creation: eigen aanvragen voor je schildersbedrijf",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Aanvragen die rechtstreeks bij jou binnenkomen",
        "lead": (
            "Je betaalt voor een aanvraag, belt terug en krijgt niemand te pakken. Of je hoort "
            "dat dezelfde aanvraag ook bij andere schilders ligt. Ik richt een eigen route in "
            "waarlangs klanten zelf bij jou aankloppen, nadat ze je werk hebben gezien. Begin 2027 "
            "open ik 5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "Je koopt een aanvraag en belt terug, en niemand neemt op. Of er neemt wel iemand "
                "op en die blijkt ook bij vier andere schilders een prijs te vragen. Dan zit je te "
                "bieden tegen anderen voor een prijsjager die alleen naar het laagste bedrag kijkt. "
                "Dat kost geld en het kost je avond."
            ),
            (
                "Een klant die jouw eigen werk heeft gezien voordat die belt, voert een ander "
                "gesprek. Prijzen vergelijken kan die klant nog steeds, en dat kan ik niet "
                "voorkomen. Wel belt die klant jou op basis van wat die van je heeft gezien."
            ),
        ],
        "aanpak": [
            (
                "Eerst kijk ik hoe klanten je nu vinden en welk werk je eigenlijk wilt doen. "
                "Daarna werk ik je website en je vermelding op Google bij met foto's van je "
                "eigen werk, en zet ik een duidelijke aanvraag klaar waarmee een klant jou "
                "rechtstreeks bereikt."
            ),
            (
                "Jij vertelt welke klussen je wilt en controleert je gegevens. Ik schrijf de "
                "teksten en je hoeft niets te posten. Hoe snel de eerste aanvragen komen hangt "
                "af van de vraag naar jouw werk en van hoe goed je nu al vindbaar bent. Een "
                "aantal opdrachten beloof ik niet."
            ),
        ],
        "card": [
            "Jij kiest je werk en je werkgebied. Mijn aanbod is beschikbaar in heel Nederland.",
            "De aanvraag komt rechtstreeks bij jou binnen. Er zit geen platform tussen.",
            "Ik schrijf, jij controleert. Zelf posten hoeft niet.",
            "5 plekken, begin 2027. Voor mijn hele aanbod samen. Aanmelden reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Ik kijk eerst of een eigen aanvraagroute bij jouw bedrijf "
            "past. Zo niet, dan zeg ik dat eerlijk. Mijn voorstel met kosten krijg je vooraf."
        ),
        "form_h2": "Wat kosten je aanvragen nu eigenlijk?",
        "form_intro": (
            "De derde vraag gaat over hoe je klanten de afgelopen maanden bij je kwamen en wat "
            'je aan platforms betaalde. Een schatting is genoeg, en "niets betaald" mag ook. '
            "Ik lees je antwoorden zelf."
        ),
    },
    {
        "slug": "meerwerk-vastleggen",
        "dir": "meerwerk-vastleggen",
        "path": "/schilders/meerwerk-vastleggen/",
        "title": "Houtrot en meerwerk vastleggen op de klus | JP Web Creation",
        "description": (
            "Houtrot gevonden terwijl de klant weg is? Leg foto, prijs en akkoord vanaf de klus "
            "op één plek vast. 5 plekken begin 2027 in heel Nederland."
        ),
        "og_alt": "JP Web Creation: houtrot en meerwerk vastleggen op de klus",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Houtrot gevonden? Leg het vast voordat het discussie wordt",
        "lead": (
            "Je krabt het kozijn open en de hoek is verrot. De klant is aan het werk. Jij belt, "
            'stuurt een foto en gaat door op een mondeling "doe maar". Ik zorg dat je dat vanaf '
            "de klus vastlegt, zodat je bij de rekening kunt laten zien wat is afgesproken. "
            "Begin 2027 open ik 5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "Na afloop staat er een extra bedrag op de rekening en vraagt de klant waar dat "
                "vandaan komt. Jij weet dat je erover hebt gebeld. Alleen staat die foto ergens "
                "tussen honderd appjes, en het akkoord was één zin aan de telefoon."
            ),
            (
                "Dan sta je aan de deur te praten over geld voor werk dat je gewoon hebt gedaan. "
                "Dat gesprek wil niemand."
            ),
        ],
        "aanpak": [
            (
                "Eerst kijk ik hoe je meerwerk nu doorgeeft. Ontbreekt er iets, dan richt ik een "
                "eenvoudige manier in om vanaf je telefoon een foto met korte omschrijving en "
                "prijs naar de klant te sturen. De klant reageert op dezelfde plek. Dan staat "
                "alles bij elkaar: wat je vond, wat het kost en wat de klant zei."
            ),
            (
                "Ik begin bij wat je al gebruikt en leg uit hoe je het terugvindt. Jij beoordeelt "
                "de schade en bepaalt de prijs. Vastleggen geeft je een helder spoor, maar het "
                "garandeert geen betaling en het vervangt je vakoordeel niet."
            ),
        ],
        "card": [
            "Foto en prijs bij elkaar. Je hoeft bij de rekening niets terug te zoeken.",
            "Je ziet wat de klant bevestigde. Pas daarna ga je verder.",
            "Jij blijft de vakman. Ik help alleen met het vastleggen.",
            "5 plekken, begin 2027. Voor mijn hele aanbod samen. Aanmelden reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Werkt je huidige manier al goed, dan zeg ik dat eerlijk. "
            "Voor een aanpassing krijg je eerst mijn voorstel met kosten."
        ),
        "form_h2": "Waar blijven afspraken liggen?",
        "form_intro": (
            "De laatste vraag gaat over waar je de afgelopen maand de meeste tijd of het meeste "
            "werk aan verloor. Meerwerk dat achteraf discussie gaf, mag je daar gerust noemen. "
            "Alle vragen zijn kort en een schatting is genoeg."
        ),
    },
    {
        "slug": "winterwerk",
        "dir": "winterwerk",
        "path": "/schilders/winterwerk/",
        "title": "Binnenwerk plannen als buiten stilvalt | JP Web Creation",
        "description": (
            "Schuift buitenwerk op door regen of vorst? Laat vaste klanten op tijd weten dat je "
            "ruimte hebt voor binnenwerk. 5 plekken begin 2027 in heel Nederland."
        ),
        "og_alt": "JP Web Creation: binnenwerk plannen als buiten stilvalt",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Als het buitenwerk stilvalt, wil je binnenwerk al in je agenda hebben",
        "lead": (
            "Regen en vorst laten de buitenklus opschuiven en je agenda krijgt gaten, terwijl je "
            "kosten doorlopen. Ik zorg dat je vaste klanten op tijd weten wanneer je ruimte hebt "
            "voor binnenwerk. Begin 2027 open ik 5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "De buitenklus schuift weer door en je kijkt naar de planning. Er zijn dagen vrij. "
                "Ergens woont een vaste klant die al een tijd de trap of de woonkamer wil laten "
                "doen, en die weet niet dat jij ruimte hebt."
            ),
            (
                "Wie pas gaat bellen als de agenda leeg is, is te laat. Een dag zonder werk is een "
                "dag zonder omzet, terwijl de kosten gewoon doorgaan."
            ),
        ],
        "aanpak": [
            (
                "Eerst kijk ik met je in welke maanden je echt minder werk had en welk binnenwerk "
                "je graag doet. Daarna schrijf ik een kort, persoonlijk bericht voor je vaste "
                "klanten, zodat ze weten wanneer je ruimte hebt. Jij kiest wie het krijgt."
            ),
            (
                "Dat bericht kun je al gebruiken voordat er iets op je website verandert. Waar "
                "nodig maak ik daarna een duidelijke pagina voor binnenwerk. Of klanten dan werk "
                "hebben kan ik niet beloven, en een volle winter ook niet. Een klant die toch al "
                "aan je dacht, krijgt wel een reden om nu te bellen."
            ),
        ],
        "card": [
            "Jouw eigen maanden zijn het uitgangspunt. Ik kijk eerst waar bij jou de gaten vallen.",
            "Vaste klanten krijgen het eerst. Zij kennen je werk al.",
            "Ik schrijf, jij kiest wie het bericht krijgt.",
            "5 plekken, begin 2027. Voor mijn hele aanbod samen. Aanmelden reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Zit je agenda al goed vol, of past dit niet bij je bedrijf, "
            "dan zeg ik dat eerlijk. Wat ik maak en wat het kost, hoor je vooraf."
        ),
        "form_h2": "In welke maanden zat je zonder werk?",
        "form_intro": (
            "De vierde vraag laat je per maand aanklikken wanneer je minder werk had dan je "
            "aankon. Daar begin ik mee. Had je geen enkele maand een gat, dan mag je dat ook "
            "aangeven."
        ),
    },
    {
        "slug": "google-en-reviews",
        "dir": "google-en-reviews",
        "path": "/schilders/google-en-reviews/",
        "title": "Je schilderwerk zichtbaar op Google | JP Web Creation",
        "description": (
            "Blije klant bij de oplevering, maar geen review op Google? Ik houd je profiel bij "
            "en zet je reviewverzoek klaar. 5 plekken begin 2027 in heel Nederland."
        ),
        "og_alt": "JP Web Creation: je schilderwerk zichtbaar op Google",
        "eyebrow": "Voor schilders in heel Nederland",
        "h1": "Laat de volgende klant op Google zien wat je klanten al weten",
        "lead": (
            "Bij de oplevering krijg je een compliment, daarna rij je door naar de volgende "
            "klus. Een nieuwe klant die je opzoekt, ziet dat gesprek niet. Ik zorg dat je "
            "Google-profiel klopt en dat je reviewverzoek klaarstaat voor de volgende "
            "oplevering. Begin 2027 open ik 5 plekken voor schildersbedrijven in heel Nederland."
        ),
        "misgaat": [
            (
                "Je levert goed werk en de klant zegt dat ook. Dat blijft aan de deur hangen. "
                "Een nieuwe klant die je bedrijfsnaam intikt, ziet alleen wat er op Google staat: "
                "misschien oude foto's, misschien een paar reviews van lang geleden. Die klant "
                "kiest dan de schilder die er actueel uitziet."
            ),
            (
                "Je weet dat je een review moet vragen. Maar na het opruimen en het inladen staat "
                "dat onderaan je lijstje."
            ),
        ],
        "aanpak": [
            (
                "Ik controleer je bedrijfsgegevens op Google en kijk of je profiel laat zien "
                "welk schilderwerk je doet. Jij stuurt foto's van je eigen werk, ik zet ze erop "
                "en werk het profiel bij."
            ),
            (
                "Daarnaast schrijf ik een kort reviewverzoek met jouw eigen link, dat je na de "
                "oplevering in één keer kunt versturen. Zelf posten hoeft niet. De klant beslist "
                "of die een review achterlaat, dus een aantal beloof ik niet. Een hogere plek "
                "op Google ook niet."
            ),
        ],
        "card": [
            "Echte foto's van jouw werk. Geen nepfoto's.",
            "Het reviewverzoek staat klaar. Je hoeft niet na elke klus een bericht te bedenken.",
            "Ik verzorg het profiel, jij kijkt het na.",
            "5 plekken, begin 2027. Voor mijn hele aanbod samen. Aanmelden reserveert nog geen plek.",
        ],
        "card_note": (
            "Gratis en vrijblijvend. Ik kijk eerst wat er aan je profiel ontbreekt. Past mijn "
            "hulp niet bij je bedrijf, dan zeg ik dat eerlijk. Mijn voorstel met kosten krijg "
            "je vooraf."
        ),
        "form_h2": "Hoe vinden klanten je nu?",
        "form_intro": (
            "De derde vraag gaat over hoe je klanten de afgelopen maanden bij je kwamen. "
            "Daaraan zie ik hoeveel Google nu al voor je doet. Een schatting is genoeg. "
            "Ik lees je antwoorden zelf."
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


def paragraphs(texts: list[str], indent: str = "            ") -> str:
    return "\n".join(f"{indent}<p>{text}</p>" for text in texts)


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

            <button class="button primary" type="submit">Zet me op de lijst</button>
            <p class="form-after-submit">Gratis. Ik reageer zelf binnen één werkdag.</p>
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
    css_page = f"{'../' if page['dir'] else ''}schilders.css?v=8"
    js = f"{root}script.js?v=27"
    brand = root
    card_items = "\n".join(
        f"            <li><span>{i:02d}</span><strong>{text}</strong></li>"
        for i, text in enumerate(page["card"], start=1)
    )
    misgaat = paragraphs(page["misgaat"], "            ")
    aanpak = paragraphs(page["aanpak"], "            ")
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
              Zet me op de lijst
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

      <section class="schilders-story" aria-labelledby="schilders-misgaat-title">
        <div class="section-heading">
          <h2 id="schilders-misgaat-title">Waar het misgaat</h2>
        </div>
        <div class="schilders-story-copy">
{misgaat}
        </div>
      </section>

      <section class="schilders-story" aria-labelledby="schilders-aanpak-title">
        <div class="section-heading">
          <h2 id="schilders-aanpak-title">Zo pak ik het aan</h2>
        </div>
        <div class="schilders-story-copy">
{aanpak}
        </div>
      </section>

      <section
        id="voorrang"
        class="contact-section schilders-waitlist"
        aria-labelledby="schilders-waitlist-title"
        hidden
      >
        <div>
          <p class="eyebrow">Voorrangslijst</p>
          <h2 id="schilders-waitlist-title">{page['form_h2']}</h2>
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
