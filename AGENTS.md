# Agent Notes

Read `CONTEXT.md` in full before changing positioning, page copy, project
descriptions, service descriptions, or other user-facing content. Treat it as
the source of truth for how JPWebcreation works and communicates.

This is a static JPWebcreation site. Keep changes simple: edit the HTML, CSS,
JS, and assets directly, then preview with a local static server.

## Local Preview

Use:

```sh
python3 -m http.server 4173
```

Open `http://127.0.0.1:4173/`. If port 4173 is busy, use another port.

The Python server is sufficient for layout and link checks, but it does not run
`contact.php`. Use a PHP-capable local server or the test environment for an
end-to-end form check. Never claim that mail delivery works based only on the
Python preview.

## Homepage

De homepage (sinds 18 november 2026) is kort en gericht op de installateur-
avatar. Volgorde: hero met feitenregel (prijs vanaf, één aanspreekpunt,
reactietijd) en twee knoppen; `.client-proof` met klantnamen en drie reviews;
drie diensten (`#diensten`, met `#websites`, `#onderhoud`, `#tools`); werk
(`#werk`) met vier projectrijen; "Meer werk", "Lees verder" en "Ook: AI en
automatisering" als compacte linklijsten; over mij (`#over-mij`, met
`#aanpak`); prijzen en FAQ (`#kosten`); contact (`#contact`).

Andere pagina's linken naar deze ankers; haal er geen weg zonder de links
mee te veranderen.

De vier projectrijen zijn door Joris gekozen: Haveka Installatie, Mike's
Pianoshow, Supper omzetdashboard en Gratis planten. Alle andere cases staan
onder "Meer werk". Projectrijen blijven editoriale rijen, geen kaartenraster:

- odd rows show the screenshot on the left and even rows on the right;
- the HTML order always remains screenshot first, copy second; CSS handles the
  visual alternation;
- project labels are plain inline text separated by dots, not pill badges;
- rows use horizontal dividers and whitespace instead of outer card borders and
  hover shadows.

Do not turn this section into a uniform card grid without an explicit design
decision from Joris. When swapping a case, copy an existing `.work-item`,
update its number, image, alt text, result-led copy, labels, and case URL,
then test both the alternating desktop layout and the single-column mobile
order.

## Menu

Alle pagina's gebruiken hetzelfde hoofdmenu: Websites (`/#diensten`), Werk
(`/#werk`), Prijzen (`/#kosten`), Over mij (`/#over-mij`), AI (`/ai/`), Blog
(`/blog/`), Contact (`/contact/`, op de homepage `#contact`). Uitzondering:
`/website-installatiebedrijf/` heeft voor Google Ads een eigen menu met
alleen ankers binnen de pagina. AI-vindbaarheid, Digitale Opname en `/website-vernieuwen/` zijn
bereikbaar via de homepage (en `/website-vernieuwen/` ook via Meer werk
en het blogartikel over WordPress verbeteren), niet via het hoofdmenu.

## Project Screenshot Carousels

Project pages use a hero carousel in place of the old mockup image. Each project
should have at least three flat page screenshots in `assets/projects/`:

- `mikes-page-1.png`, `mikes-page-2.png`, `mikes-page-3.png`
- `haveka-page-1.png`, `haveka-page-2.png`, `haveka-page-3.png`
- `supper-services-page-1.png`, `supper-services-page-2.png`, `supper-services-page-3.png`
- `eceens-page-1.png`, `eceens-page-2.png`, `eceens-page-3.png`
- `archipel-page-1.png`, `archipel-page-2.png`, `archipel-page-3.png`
- `wildfloweroffice-page-1.png`, `wildfloweroffice-page-2.png`, `wildfloweroffice-page-3.png`
- `gratis-planten-page-1.png`, `gratis-planten-page-2.png`, `gratis-planten-page-3.png`
- `supper-omzetdashboard-page-1.png`, `supper-omzetdashboard-page-2.png`, `supper-omzetdashboard-page-3.png`
- `nuairco-page-1.png`, `nuairco-page-2.png`, `nuairco-page-3.png`

Maak de pagina-, webp- en rij-afbeeldingen uit drie schermafbeeldingen met
`python3 tools/make_case_images.py <prefix> page1.png page2.png page3.png`.

Supper omzetdashboard screenshots must use voorbeelddata only (never live AFAS
customer hotels or amounts). Gallery assets: `supper-omzetdashboard-overzicht`,
`supper-omzetdashboard-hotels`, `supper-omzetdashboard-hotel-grafiek` (+ `-390`
mobile variants), with webp + jpg fallbacks.

Mike's Pianoshow also keeps `mikes-piano-planner.png` as an extra app panel,
because the app is an important add-on but the website remains the base project.

When replacing screenshots, capture real live pages, not device mockups. For
Supper Services, check for a cookie banner and dismiss it before capturing.

The homepage carousel relies on a preserved 3D context. Never apply `opacity`,
`filter`, `overflow`, `clip-path`, `mask` or another flattening/grouping effect
to `.hero-carousel-track`; that exposes mirrored back faces. Apply visual
opacity to the individual `.hero-carousel-panel` elements instead and verify in
a real browser that only front-facing screenshots are visible.

## Kopgroottes

De site gebruikt één kopschaal (besluit Joris, 18 november 2026), via de
variabelen in `:root` van `styles.css`:

- landings- en overzichtspagina's: h1 `--type-hero`, h2 `--type-section`;
- inhoudspagina's (cases met body-klasse `case-page`, blogartikelen,
  juridische pagina's en contact): h1 `--type-page-title`, h2
  `--type-page-section`;
- titels in projectrijen (`.work-item h3`) gebruiken `--type-feature` en blijven
  kleiner dan de h2 van de sectie.

Itemkoppen (diensten, projectrijen, linklijsten) gebruiken allemaal
`--type-feature`. Op schermen breder dan 900px plakken de koppen in de linkerkolom van
tweekoloms secties (`position: sticky; top: 100px`), op alle pagina's
hetzelfde (besluit Joris, 18 november 2026). Op smallere schermen plakt niets.

Tweekoloms secties (kop links, inhoud rechts) gebruiken allemaal
`--split-columns` en `--split-gap`, zodat de linker- en rechterkolom op elke
schermbreedte op dezelfde lijn beginnen. Projectrijen en het contactblok zijn
even breed (max. 1530px). Controleer bij lay-outwijzigingen op 1920, 1440,
1280, 1024, 820 en 390 px.

Geef koppen geen eigen `font-size` buiten deze variabelen. Een h2 of h3 is
nooit groter dan de h1 op dezelfde pagina.

## CSS Cache Busting

HTML files reference `styles.css` with a `?v=` cache-busting query. When
changing layout/CSS, bump the version in every HTML file so browser previews do
not show stale CSS.

HTML files also reference `script.js` with one shared `?v=` value. When changing
JavaScript, increase that value in every HTML file without changing relative
path depth.

## Contact Form Error Recovery

Validation failures are restored through a short-lived PHP session. Keep form
values out of URLs, analytics, and browser storage. The server-side state must:

- contain only name, company, email, phone, message, and field errors;
- never contain the honeypot or a restored privacy acceptance;
- expire after at most ten minutes and be deleted after the first read;
- be returned only by the same-origin `/contact.php?action=state` endpoint.

Keep each field error connected with `aria-describedby` and focus the first
invalid field after restoration.

## Reveal Motion

Use the existing `.reveal-card` class for repeated, non-interactive content
items where a subtle entrance helps scanning. It currently applies to:

- the three recognizable-problem items;
- the four process principles;
- the primary project rows;
- the three review blocks;
- the three service items.

Keep section headings, long-form about copy, FAQ controls, and the contact form
immediately visible. Do not add a different entrance animation per section.
New reveal items should use the same opacity plus vertical movement, stay within
the existing 70 ms stagger, and become immediately visible without animation
under `prefers-reduced-motion: reduce`.

## GitHub Push

The remote is:

```sh
origin https://github.com/JorisPaarde/jpweb.git
```

Plain `git push origin main` may fail with:

```text
fatal: could not read Username for 'https://github.com': Device not configured
```

The working fix was:

```sh
gh auth setup-git
git push origin main
```

## Deploy

`.github/workflows/deploy.yml` is the canonical deploy route:

- every push to `main` deploys the exact commit to
  `https://test.jpwebcreation.nl/` with `rsync --delete`;
- when the test deploy and its smoke checks succeed, the same run deploys that
  commit to production (`/home/jpwebcreation/public_html`) without approval
  (decision Joris, 2 October 2026); a failed test check stops production;
- a merge or push to `main` therefore goes live: show Joris the change
  (screenshots or a description) before pushing to `main`;
- `workflow_dispatch` reruns the same test-then-production route, for example
  to redeploy the current `main`;
- deploys run one at a time and are never cancelled halfway;
- the workflow excludes `.git/`, `.github/`, `.DS_Store`, and Markdown files;
- both jobs require the `JPWEB_DEPLOY_SSH_KEY` repository secret.
- both jobs run HTTP smoke checks after `rsync`; keep critical routes, custom
  404 behavior, the contact-state endpoint, and the environment-specific robots
  header covered when the route structure changes.

After a push, check the GitHub Actions run before describing test or
production as deployed; both jobs must be green. After a production deploy,
test the production homepage, all project routes, the form, redirects, sitemap,
robots headers, and the custom 404. Do not use the manual server sync below as
the normal deploy path.

## SSH Access (manual recovery only)

An SSH alias named `jpweb` may be configured on Joris's Mac:

```sshconfig
Host jpweb
  HostName test.jpwebcreation.nl
  User jpwebcreation
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes
  ServerAliveInterval 30
```

Before relying on it, run:

```sh
ssh jpweb 'pwd && whoami'
```

If the alias or key is unavailable in the current environment, stop instead of
guessing credentials or server paths. SSH is for diagnosis and recovery; normal
deploys go through GitHub Actions.
