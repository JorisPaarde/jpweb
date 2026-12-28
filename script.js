const header = document.querySelector(".site-header");
const toggle = document.querySelector(".nav-toggle");
const nav = document.querySelector(".site-nav");
const contactStatus = document.querySelector("#contact-status");

function updateHeader() {
  if (!(header instanceof HTMLElement)) {
    return;
  }

  header.classList.toggle("is-scrolled", window.scrollY > 18);
}

if (toggle instanceof HTMLElement && header instanceof HTMLElement) {
  toggle.addEventListener("click", () => {
    const isOpen = toggle.getAttribute("aria-expanded") === "true";
    toggle.setAttribute("aria-expanded", String(!isOpen));
    toggle.setAttribute("aria-label", isOpen ? "Menu openen" : "Menu sluiten");
    header.classList.toggle("is-open", !isOpen);
  });
}

if (nav instanceof HTMLElement && toggle instanceof HTMLElement && header instanceof HTMLElement) {
  nav.addEventListener("click", (event) => {
    if (event.target instanceof HTMLAnchorElement) {
      toggle.setAttribute("aria-expanded", "false");
      toggle.setAttribute("aria-label", "Menu openen");
      header.classList.remove("is-open");
    }
  });
}

const reduceMotionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

const revealCards = document.querySelectorAll(".reveal-card");

if ("IntersectionObserver" in window) {
  const revealObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          revealObserver.unobserve(entry.target);
        }
      });
    },
    { threshold: 0.16 }
  );

  revealCards.forEach((card) => revealObserver.observe(card));
} else {
  revealCards.forEach((card) => card.classList.add("is-visible"));
}

updateHeader();
window.addEventListener("scroll", updateHeader, { passive: true });

document.querySelectorAll("[data-schilders-time-calculator]").forEach((calculator) => {
  const ranges = {
    opnames: calculator.querySelector('[data-schilders-range="opnames"]'),
    deel: calculator.querySelector('[data-schilders-range="deel"]'),
    minuten: calculator.querySelector('[data-schilders-range="minuten"]'),
  };
  const numbers = {
    opnames: calculator.querySelector('[data-schilders-num="opnames"]'),
    deel: calculator.querySelector('[data-schilders-num="deel"]'),
    minuten: calculator.querySelector('[data-schilders-num="minuten"]'),
  };
  const monthHours = calculator.querySelector("[data-schilders-month-hours]");
  const monthHoursText = calculator.querySelector("[data-schilders-month-hours-text]");
  const yearHours = calculator.querySelector("[data-schilders-year-hours]");
  const formatter = new Intl.NumberFormat("nl-NL", {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
  });

  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

  const snap = (value, min, max, step) => {
    let next = clamp(value, min, max);
    if (step > 0) {
      next = Math.round((next - min) / step) * step + min;
      next = clamp(next, min, max);
    }
    return next;
  };

  // Getypte waarden alleen klemmen, niet op de schuifstap afronden (H3).
  const readPair = (key) => {
    const range = ranges[key];
    const number = numbers[key];
    if (!(range instanceof HTMLInputElement)) {
      return 0;
    }
    const min = Number(range.min);
    const max = Number(range.max);
    const step = Number(range.step) || 1;
    if (number instanceof HTMLInputElement) {
      const raw = number.value.trim();
      if (raw !== "" && raw !== "-" && Number.isFinite(Number(raw))) {
        return clamp(Number(raw), min, max);
      }
    }
    return snap(Number(range.value), min, max, step);
  };

  // Schuifje: klemt/snapt en schrijft beide velden. Getalveld: tijdens typen
  // niet terugschrijven; op blur/change alleen klemmen (geen stap-afronding).
  const syncFromRange = (key) => {
    const range = ranges[key];
    const number = numbers[key];
    if (!(range instanceof HTMLInputElement)) {
      return;
    }
    const value = snap(
      Number(range.value),
      Number(range.min),
      Number(range.max),
      Number(range.step) || 1
    );
    range.value = String(value);
    if (number instanceof HTMLInputElement) {
      number.value = String(value);
    }
  };

  const commitNumber = (key) => {
    const range = ranges[key];
    const number = numbers[key];
    if (!(range instanceof HTMLInputElement) || !(number instanceof HTMLInputElement)) {
      return;
    }
    const min = Number(range.min);
    const max = Number(range.max);
    const step = Number(range.step) || 1;
    const raw = number.value.trim();
    let value = Number(raw);
    if (raw === "" || !Number.isFinite(value)) {
      value = Number(range.value);
    }
    value = clamp(value, min, max);
    number.value = String(value);
    // Schuifje mag op stap blijven; berekening gebruikt het getalveld.
    range.value = String(snap(value, min, max, step));
  };

  const previewFromNumber = (key) => {
    const range = ranges[key];
    const number = numbers[key];
    if (!(range instanceof HTMLInputElement) || !(number instanceof HTMLInputElement)) {
      return;
    }
    const raw = number.value.trim();
    if (raw === "" || raw === "-") {
      return;
    }
    const value = Number(raw);
    if (!Number.isFinite(value)) {
      return;
    }
    const min = Number(range.min);
    const max = Number(range.max);
    const step = Number(range.step) || 1;
    range.value = String(snap(clamp(value, min, max), min, max, step));
  };

  const update = () => {
    const opnames = readPair("opnames");
    const deel = readPair("deel");
    const minuten = readPair("minuten");
    const hoursPerMonth = (opnames * (deel / 100) * minuten) / 60;
    const hoursPerYear = hoursPerMonth * 12;
    const monthLabel = formatter.format(hoursPerMonth);
    if (monthHours) monthHours.textContent = monthLabel;
    if (monthHoursText) monthHoursText.textContent = monthLabel;
    if (yearHours) yearHours.textContent = formatter.format(hoursPerYear);
  };

  Object.keys(ranges).forEach((key) => {
    const range = ranges[key];
    const number = numbers[key];
    if (range instanceof HTMLInputElement) {
      range.addEventListener("input", () => {
        syncFromRange(key);
        update();
      });
    }
    if (number instanceof HTMLInputElement) {
      number.addEventListener("input", () => {
        previewFromNumber(key);
        update();
      });
      number.addEventListener("change", () => {
        commitNumber(key);
        update();
      });
      number.addEventListener("blur", () => {
        commitNumber(key);
        update();
      });
    }
    syncFromRange(key);
  });
  update();
});

document.querySelectorAll("[data-opname-calculator]").forEach((calculator) => {
  const input = calculator.querySelector('input[type="range"]');
  const requestCount = calculator.querySelector("[data-request-count]");
  const monthlyHours = calculator.querySelector("[data-monthly-hours]");
  const yearlyHours = calculator.querySelector("[data-yearly-hours]");
  const yearlyDays = calculator.querySelector("[data-yearly-days]");
  const monthlyValue = calculator.querySelector("[data-monthly-value]");
  const yearlyValue = calculator.querySelector("[data-yearly-value]");

  if (!(input instanceof HTMLInputElement)) {
    return;
  }

  const avoidableShare = Number(calculator.dataset.avoidableShare) || 0.9;
  const travelMinutes = Number(calculator.dataset.travelMinutes) || 60;
  const hourlyRate = Number(calculator.dataset.hourlyRate) || 85;
  const numberFormatter = new Intl.NumberFormat("nl-NL", { maximumFractionDigits: 1 });
  const currencyFormatter = new Intl.NumberFormat("nl-NL", {
    style: "currency",
    currency: "EUR",
    maximumFractionDigits: 0,
  });

  const updateCalculator = () => {
    const requests = Number(input.value);
    const hoursPerMonth = (requests * avoidableShare * travelMinutes) / 60;
    const hoursPerYear = hoursPerMonth * 12;
    const daysPerYear = hoursPerYear / 8;
    const range = Number(input.max) - Number(input.min);
    const progress = range > 0 ? ((requests - Number(input.min)) / range) * 100 : 0;

    if (requestCount instanceof HTMLOutputElement) {
      requestCount.value = numberFormatter.format(requests);
    }

    input.style.setProperty("--range-progress", `${progress}%`);

    if (monthlyHours) monthlyHours.textContent = numberFormatter.format(hoursPerMonth);
    if (yearlyHours) yearlyHours.textContent = numberFormatter.format(hoursPerYear);
    if (yearlyDays) yearlyDays.textContent = numberFormatter.format(daysPerYear);
    if (monthlyValue) monthlyValue.textContent = currencyFormatter.format(hoursPerMonth * hourlyRate);
    if (yearlyValue) yearlyValue.textContent = currencyFormatter.format(hoursPerYear * hourlyRate);
  };

  input.addEventListener("input", updateCalculator);
  updateCalculator();
});

const openWaitlist = (options = {}) => {
  const panel = document.querySelector("#voorrang");
  const triggers = document.querySelectorAll("[data-open-waitlist]");

  if (!(panel instanceof HTMLElement)) {
    return;
  }

  panel.hidden = false;
  panel.classList.add("is-open");
  triggers.forEach((trigger) => {
    if (trigger instanceof HTMLElement) {
      trigger.setAttribute("aria-expanded", "true");
    }
  });

  if (options.scroll === false) {
    return;
  }

  window.requestAnimationFrame(() => {
    panel.scrollIntoView({
      block: "start",
      behavior: reduceMotionQuery.matches ? "auto" : "smooth",
    });
  });
};

document.querySelectorAll("[data-open-waitlist]").forEach((trigger) => {
  if (!(trigger instanceof HTMLElement)) {
    return;
  }

  trigger.addEventListener("click", () => {
    openWaitlist();
    const twoStepForm = document.querySelector(
      '#voorrang form[data-form="schilders-voorrang"][data-two-step="1"]'
    );
    if (twoStepForm instanceof HTMLFormElement) {
      const step1 = twoStepForm.querySelector('[data-step="1"]');
      const step2 = twoStepForm.querySelector('[data-step="2"]');
      if (step1 instanceof HTMLElement) {
        step1.hidden = false;
      }
      if (step2 instanceof HTMLElement) {
        step2.hidden = true;
      }
    }
    const firstField = document.querySelector(
      '#voorrang [data-step="1"] #contact-name, #voorrang input[type="radio"], #voorrang input:not([type="hidden"]):not([type="radio"]), #voorrang textarea'
    );
    if (
      firstField instanceof HTMLInputElement
      || firstField instanceof HTMLTextAreaElement
    ) {
      window.requestAnimationFrame(() => {
        firstField.focus({ preventScroll: true });
      });
    }
  });
});

const SCHILDERS_UTM_KEYS = [
  "utm_source",
  "utm_medium",
  "utm_campaign",
  "utm_content",
  "utm_term",
];
const SCHILDERS_CLICK_KEYS = ["gclid", "gbraid", "wbraid", "fbclid"];
const SCHILDERS_DEMO_CLICK_PARAMS = {
  gclid: "jpwc_demo_gclid",
  gbraid: "jpwc_demo_gbraid",
  wbraid: "jpwc_demo_wbraid",
  fbclid: "jpwc_demo_fbclid",
  click_ts: "jpwc_demo_click_ts",
};
const SCHILDERS_UTM_STORAGE = "jpwc_schilders_utm";
const SCHILDERS_CLICK_STORAGE = "jpwc_schilders_click";
/** Legacy key uit eerdere poging; nooit meer lezen — alleen opruimen. */
const SCHILDERS_CLICK_PENDING_LEGACY = "jpwc_schilders_click_pending";
/** Alleen voor 'cleared' bij weigeren/intrekken — géén click-ID delen tussen tabs. */
const SCHILDERS_CLICK_CHANNEL = "jpwc_schilders_click_v1";
const SCHILDERS_LEAD_REF_STORAGE = "jpwc_schilders_lead_ref";
/** Alleen de zojuist verzonden lead_ref voor late click-ID attach (niet alle revoke-paren). */
const SCHILDERS_ATTACH_PENDING = "jpwc_schilders_attach_pending";
const SCHILDERS_ATTACH_PENDING_MAX_AGE_MS = 10 * 60 * 1000;
/**
 * Click-ID's in form-action-fragment bij inzending zonder cookiekieze.
 * Fragment gaat niet naar de server; bij 303 zonder Location-fragment
 * neemt de browser het over (RFC 9110) naar de bevestigings-URL.
 */
const SCHILDERS_CLICK_FRAGMENT_FLAG = "jpwc_sclk";
const SCHILDERS_REVOKE_STORAGE = "jpwc_schilders_revoke";
const SCHILDERS_CLICK_MAX_AGE_MS = 90 * 24 * 60 * 60 * 1000;
const SCHILDERS_REVOKE_MAX_AGE_MS = 180 * 24 * 60 * 60 * 1000;
const JPWC_CONSENT_STORAGE = "jpwc_consent";
const JPWC_CONSENT_MAX_AGE_MS = 365 * 24 * 60 * 60 * 1000;

const readJpwcConsentChoice = () => {
  try {
    const choice = JSON.parse(window.localStorage.getItem(JPWC_CONSENT_STORAGE) || "null");
    if (
      choice
      && choice.v === 1
      && Date.now() - choice.ts < JPWC_CONSENT_MAX_AGE_MS
    ) {
      return choice;
    }
  } catch {
    // Geen bruikbare cookiekeuze.
  }
  return null;
};

/** Meten of advertenties: nodig voor UTM-sessie, demoklik en (via consent.js) leadconversie. */
const hasJpwcMeasurementConsent = () => {
  const choice = readJpwcConsentChoice();
  return !!(choice && (choice.analytics || choice.ads));
};

const hasJpwcAdsConsent = () => {
  const choice = readJpwcConsentChoice();
  return !!(choice && choice.ads);
};

/** Expliciete weigering of alleen-meten: geen ads-toestemming vastgelegd als false. */
const hasJpwcAdsRefusal = () => {
  const choice = readJpwcConsentChoice();
  return !!(choice && !choice.ads);
};

const sanitizeSchildersClickId = (value) => {
  if (typeof value !== "string") {
    return "";
  }
  const trimmed = value.trim().slice(0, 200);
  return /^[A-Za-z0-9._-]+$/.test(trimmed) ? trimmed : "";
};

const readCookieValue = (name) => {
  try {
    const parts = (`; ${document.cookie}`).split(`; ${name}=`);
    if (parts.length < 2) {
      return "";
    }
    return decodeURIComponent(parts.pop().split(";").shift() || "");
  } catch {
    return "";
  }
};

/**
 * Click-ID's: landings-URL blijft staan (Ads/GA4/Meta).
 * Zonder ads-consent: géén localStorage/sessionStorage; landings-gclid mag in tab-geheugen.
 * Demo-rondje: jpwc_demo_* alleen mét advertentietoestemming op de demolink
 * (anders bewaart intake-engine ze in de demosessie — strijdig met de privacyverklaring).
 * Terugkomst: jpwc_demo_* alleen verwerken bij bestaande ads-consent.
 * BroadcastChannel alleen voor 'cleared' bij weigeren (geen ID-deling tussen tabs).
 */
let schildersClickMemory = null;
let schildersClickChannel = null;

const scrubLegacySchildersClickPending = () => {
  try {
    window.localStorage.removeItem(SCHILDERS_CLICK_PENDING_LEGACY);
  } catch {
    // negeren
  }
  try {
    window.sessionStorage.removeItem(SCHILDERS_CLICK_PENDING_LEGACY);
  } catch {
    // negeren
  }
};

const isValidSchildersClickTs = (value) => {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}T/.test(value)) {
    return false;
  }
  const ms = Date.parse(value);
  if (Number.isNaN(ms)) {
    return false;
  }
  const now = Date.now();
  if (ms > now + 60_000) {
    return false;
  }
  if (now - ms > SCHILDERS_CLICK_MAX_AGE_MS) {
    return false;
  }
  return true;
};

const readSchildersClickFromUrl = () => {
  const params = new URLSearchParams(window.location.search);
  const fromUrl = {};
  let hasUrl = false;
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    const value = sanitizeSchildersClickId(params.get(key) || "");
    if (value) {
      fromUrl[key] = value;
      hasUrl = true;
    }
  });
  if (!hasUrl) {
    return null;
  }
  fromUrl.click_ts = new Date().toISOString();
  return fromUrl;
};

/** Terugkomst van de demo: jpwc_demo_* (alleen schilderspagina's). */
const readSchildersClickFromDemoReturn = () => {
  const params = new URLSearchParams(window.location.search);
  const fromDemo = {};
  let hasAny = false;
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    const value = sanitizeSchildersClickId(params.get(SCHILDERS_DEMO_CLICK_PARAMS[key]) || "");
    if (value) {
      fromDemo[key] = value;
      hasAny = true;
    }
  });
  if (!hasAny) {
    return null;
  }
  const rawTs = params.get(SCHILDERS_DEMO_CLICK_PARAMS.click_ts) || "";
  if (isValidSchildersClickTs(rawTs)) {
    fromDemo.click_ts = rawTs;
  } else {
    fromDemo.click_ts = new Date().toISOString();
  }
  return fromDemo;
};

const stripSchildersDemoClickParamsFromUrl = () => {
  try {
    const url = new URL(window.location.href);
    let changed = false;
    Object.values(SCHILDERS_DEMO_CLICK_PARAMS).forEach((param) => {
      if (url.searchParams.has(param)) {
        url.searchParams.delete(param);
        changed = true;
      }
    });
    if (!changed) {
      return;
    }
    // Oorspronkelijke gclid/fbclid in de landings-URL blijven staan.
    window.history.replaceState({}, "", `${url.pathname}${url.search}${url.hash}`);
  } catch {
    // negeren
  }
};

/**
 * Bouw #jpwc_sclk=1&gclid=… — alleen client-side; niet in POST-body of serverlogs.
 */
const buildSchildersClickFragment = (ids) => {
  const normalized = normalizeSchildersClickIds(ids);
  if (!normalized) {
    return "";
  }
  const params = new URLSearchParams();
  params.set(SCHILDERS_CLICK_FRAGMENT_FLAG, "1");
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    if (normalized[key]) {
      params.set(key, normalized[key]);
    }
  });
  const ts = typeof normalized.click_ts === "string" && isValidSchildersClickTs(normalized.click_ts)
    ? normalized.click_ts
    : new Date().toISOString();
  params.set("click_ts", ts);
  return `#${params.toString()}`;
};

/**
 * Neem click-ID's over die het synchrone head-script al uit #jpwc_sclk haalde.
 * Fallback: strip fragment hier (als head-script ontbreekt); bij mislukte
 * replaceState gegevens weggooien. Nooit dataLayer/cookies/storage vóór ads.
 */
const adoptSchildersClickFragmentIntoMemory = () => {
  // Eenmalige handoff uit synchroon head-script (vóór GTM).
  try {
    const early = window.__jpwc_sclk_mem;
    if (early && typeof early === "object") {
      try {
        delete window.__jpwc_sclk_mem;
      } catch {
        window.__jpwc_sclk_mem = undefined;
      }
      if (!hasJpwcAdsRefusal()) {
        const normalized = normalizeSchildersClickIds(early);
        if (normalized) {
          if (
            typeof early.click_ts === "string"
            && isValidSchildersClickTs(early.click_ts)
          ) {
            normalized.click_ts = early.click_ts;
          } else {
            normalized.click_ts = new Date().toISOString();
          }
          schildersClickMemory = normalized;
        }
      }
    }
  } catch {
    try {
      delete window.__jpwc_sclk_mem;
    } catch {
      // negeren
    }
  }

  // Fallback / opruimen als het fragment nog in de URL staat.
  try {
    const raw = window.location.hash.replace(/^#/, "");
    if (!raw || !raw.includes(SCHILDERS_CLICK_FRAGMENT_FLAG)) {
      return;
    }
    const params = new URLSearchParams(raw);
    const flagOk = params.get(SCHILDERS_CLICK_FRAGMENT_FLAG) === "1";

    const fromFrag = {};
    SCHILDERS_CLICK_KEYS.forEach((key) => {
      const value = sanitizeSchildersClickId(params.get(key) || "");
      if (value) {
        fromFrag[key] = value;
      }
    });
    const rawTs = params.get("click_ts") || "";
    if (isValidSchildersClickTs(rawTs)) {
      fromFrag.click_ts = rawTs;
    } else if (schildersClickBagHasId(fromFrag)) {
      fromFrag.click_ts = new Date().toISOString();
    }

    params.delete(SCHILDERS_CLICK_FRAGMENT_FLAG);
    SCHILDERS_CLICK_KEYS.forEach((key) => {
      params.delete(key);
    });
    params.delete("click_ts");
    const left = params.toString();
    const nextHash = left ? `#${left}` : "";
    try {
      window.history.replaceState(
        {},
        "",
        `${window.location.pathname}${window.location.search}${nextHash}`
      );
    } catch {
      // Strip mislukt → niets bewaren.
      return;
    }

    if (!flagOk || hasJpwcAdsRefusal() || !schildersClickBagHasId(fromFrag)) {
      return;
    }
    if (!schildersClickMemory) {
      schildersClickMemory = fromFrag;
    }
  } catch {
    // negeren
  }
};

/**
 * Zonder cookiekieze: click-ID's in form-action-fragment (niet naar server).
 * Met toestemming gaan ze via verborgen velden; bij weigering niets.
 */
const applySchildersClickFragmentToFormAction = (form) => {
  if (!(form instanceof HTMLFormElement)) {
    return;
  }
  if (!form.dataset.schildersActionBase) {
    form.dataset.schildersActionBase = form.getAttribute("action") || "/contact.php";
  }
  const base = String(form.dataset.schildersActionBase).split("#")[0] || "/contact.php";

  // Al een keuze (toestemming of weigering): geen fragment.
  if (readJpwcConsentChoice() !== null) {
    form.setAttribute("action", base);
    return;
  }

  const clicks = readSchildersClickBag();
  if (!schildersClickBagHasId(clicks)) {
    form.setAttribute("action", base);
    return;
  }

  form.setAttribute("action", `${base}${buildSchildersClickFragment(clicks)}`);
};

const buildSchildersClickPayload = (ids) => {
  if (!ids || typeof ids !== "object") {
    return null;
  }
  const payload = {
    v: 1,
    ts: Date.now(),
    click_ts: typeof ids.click_ts === "string" && isValidSchildersClickTs(ids.click_ts)
      ? ids.click_ts
      : new Date().toISOString(),
  };
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    const value = sanitizeSchildersClickId(ids[key] || "");
    if (value) {
      payload[key] = value;
    }
  });
  if (!SCHILDERS_CLICK_KEYS.some((key) => payload[key])) {
    return null;
  }
  return payload;
};

const normalizeSchildersClickIds = (ids) => {
  if (!ids || typeof ids !== "object") {
    return null;
  }
  const out = {};
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    const value = sanitizeSchildersClickId(ids[key] || "");
    if (value) {
      out[key] = value;
    }
  });
  if (!SCHILDERS_CLICK_KEYS.some((key) => out[key])) {
    return null;
  }
  if (typeof ids.click_ts === "string" && isValidSchildersClickTs(ids.click_ts)) {
    out.click_ts = ids.click_ts;
  }
  return out;
};

const parseSchildersClickPayload = (raw, maxAgeMs) => {
  if (!raw) {
    return null;
  }
  try {
    const parsed = JSON.parse(raw);
    if (
      !parsed
      || parsed.v !== 1
      || typeof parsed.ts !== "number"
      || Date.now() - parsed.ts > maxAgeMs
    ) {
      return null;
    }
    return normalizeSchildersClickIds(parsed);
  } catch {
    return null;
  }
};

const clearSchildersClickStorage = () => {
  scrubLegacySchildersClickPending();
  try {
    window.localStorage.removeItem(SCHILDERS_CLICK_STORAGE);
  } catch {
    // localStorage kan geblokkeerd zijn.
  }
  try {
    delete window.__jpwc_sclk_mem;
  } catch {
    window.__jpwc_sclk_mem = undefined;
  }
  schildersClickMemory = null;
};

const persistSchildersClickIds = (ids) => {
  if (!hasJpwcAdsConsent()) {
    return;
  }
  const payload = buildSchildersClickPayload(ids);
  if (!payload) {
    return;
  }
  try {
    window.localStorage.setItem(SCHILDERS_CLICK_STORAGE, JSON.stringify(payload));
  } catch {
    // localStorage kan geblokkeerd zijn.
  }
};

const schildersClickBagHasId = (bag) => !!(bag && SCHILDERS_CLICK_KEYS.some((key) => bag[key]));

const refillSchildersAttributionForms = () => {
  document.querySelectorAll('form[data-form="schilders-voorrang"]').forEach((form) => {
    if (form instanceof HTMLFormElement) {
      fillSchildersAttributionFields(form);
    }
  });
};

const readSchildersClickBag = () => {
  scrubLegacySchildersClickPending();

  // Na weigering: niets bewaren of doorgeven (ook jpwc_demo_* negeren).
  if (hasJpwcAdsRefusal()) {
    schildersClickMemory = null;
    try {
      window.localStorage.removeItem(SCHILDERS_CLICK_STORAGE);
    } catch {
      // negeren
    }
    // Fragment wél strippen (geen click-ID in de adresbalk laten staan).
    adoptSchildersClickFragmentIntoMemory();
    stripSchildersDemoClickParamsFromUrl();
    return {};
  }

  // Na 303: fragment → paginageheugen (niet naar server/storage vóór toestemming).
  adoptSchildersClickFragmentIntoMemory();

  // Directe click-ID's in de URL gaan vóór jpwc_demo_*-terugkomst.
  const fromUrl = readSchildersClickFromUrl();
  if (fromUrl) {
    schildersClickMemory = fromUrl;
    if (hasJpwcAdsConsent()) {
      persistSchildersClickIds(fromUrl);
    }
    stripSchildersDemoClickParamsFromUrl();
    return fromUrl;
  }

  // Teruggegeven demo-params: met toestemming opslaan; zonder alleen tab-geheugen.
  // L-2: jpwc_demo_* altijd uit de adresbalk (UTM/anker blijven).
  const fromDemo = readSchildersClickFromDemoReturn();
  if (fromDemo) {
    schildersClickMemory = fromDemo;
    if (hasJpwcAdsConsent()) {
      persistSchildersClickIds(fromDemo);
    }
    stripSchildersDemoClickParamsFromUrl();
    if (hasJpwcAdsConsent()) {
      return fromDemo;
    }
  } else {
    stripSchildersDemoClickParamsFromUrl();
  }

  if (schildersClickMemory && hasJpwcAdsConsent()) {
    persistSchildersClickIds(schildersClickMemory);
  }

  if (!hasJpwcAdsConsent()) {
    return schildersClickMemory || {};
  }

  try {
    const stored = parseSchildersClickPayload(
      window.localStorage.getItem(SCHILDERS_CLICK_STORAGE),
      SCHILDERS_CLICK_MAX_AGE_MS
    );
    if (stored) {
      schildersClickMemory = stored;
      return stored;
    }
    window.localStorage.removeItem(SCHILDERS_CLICK_STORAGE);
  } catch {
    // negeren
  }

  return schildersClickMemory || {};
};

const applySchildersDemoClickParams = (url, clicks) => {
  try {
    const next = new URL(url, window.location.origin);
    Object.values(SCHILDERS_DEMO_CLICK_PARAMS).forEach((param) => {
      next.searchParams.delete(param);
    });
    // Alleen mét advertentietoestemming doorgeven (geen keuze / weigering → kale demolink).
    if (clicks && hasJpwcAdsConsent()) {
      SCHILDERS_CLICK_KEYS.forEach((key) => {
        const value = sanitizeSchildersClickId(clicks[key] || "");
        if (value) {
          next.searchParams.set(SCHILDERS_DEMO_CLICK_PARAMS[key], value);
        }
      });
      if (schildersClickBagHasId(clicks)) {
        const ts = typeof clicks.click_ts === "string" && isValidSchildersClickTs(clicks.click_ts)
          ? clicks.click_ts
          : new Date().toISOString();
        next.searchParams.set(SCHILDERS_DEMO_CLICK_PARAMS.click_ts, ts);
      }
    }
    return next.toString();
  } catch {
    return url;
  }
};

const syncSchildersDemoLinks = () => {
  if (!document.body.classList.contains("landing-schilders")) {
    return;
  }
  const utm = readSchildersUtmBag();
  const clicks = hasJpwcAdsConsent() ? readSchildersClickBag() : {};
  document.querySelectorAll("[data-schilders-demo-link]").forEach((link) => {
    if (!(link instanceof HTMLAnchorElement)) {
      return;
    }
    if (!link.dataset.schildersDemoBase) {
      link.dataset.schildersDemoBase = link.getAttribute("href") || link.href;
    }
    let href = link.dataset.schildersDemoBase;
    href = appendSchildersUtm(href, utm);
    href = applySchildersDemoClickParams(href, clicks);
    link.href = href;
  });
};

const getSchildersClickChannel = () => {
  if (schildersClickChannel) {
    return schildersClickChannel;
  }
  try {
    if (typeof window.BroadcastChannel !== "function") {
      return null;
    }
    schildersClickChannel = new window.BroadcastChannel(SCHILDERS_CLICK_CHANNEL);
  } catch {
    return null;
  }
  return schildersClickChannel;
};

/** Alleen 'cleared' — geen click-ID's delen tussen tabbladen. */
const wireSchildersClickClearChannel = () => {
  const channel = getSchildersClickChannel();
  if (!channel) {
    return;
  }
  channel.addEventListener("message", (event) => {
    const data = event && event.data ? event.data : null;
    if (!data || data.type !== "cleared") {
      return;
    }
    clearSchildersClickStorage();
    stripSchildersDemoClickParamsFromUrl();
    refillSchildersAttributionForms();
    syncSchildersDemoLinks();
  });
};

const broadcastSchildersClickCleared = () => {
  const channel = getSchildersClickChannel();
  if (!channel) {
    return;
  }
  try {
    channel.postMessage({ type: "cleared" });
  } catch {
    // negeren
  }
};

const buildSchildersFbc = (fbclid, clickTs) => {
  const existing = sanitizeSchildersClickId(readCookieValue("_fbc"));
  if (existing) {
    return existing;
  }
  const id = sanitizeSchildersClickId(fbclid || "");
  if (!id || !hasJpwcAdsConsent()) {
    return "";
  }
  let ms = Date.now();
  if (typeof clickTs === "string" && clickTs) {
    const parsed = Date.parse(clickTs);
    if (!Number.isNaN(parsed)) {
      ms = parsed;
    }
  }
  return `fb.1.${ms}.${id}`;
};

const readSchildersFbp = () => sanitizeSchildersClickId(readCookieValue("_fbp"));

const schildersRandomHex = (byteLength) => {
  const bytes = new Uint8Array(byteLength);
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < bytes.length; i += 1) {
      bytes[i] = Math.floor(Math.random() * 256);
    }
  }
  return Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
};

const rememberSchildersRevokePair = (leadId, revokeToken) => {
  if (!leadId || !revokeToken) {
    return;
  }
  try {
    const raw = window.localStorage.getItem(SCHILDERS_REVOKE_STORAGE);
    const list = raw ? JSON.parse(raw) : [];
    const next = Array.isArray(list) ? list.filter((row) => {
      if (!row || typeof row !== "object") {
        return false;
      }
      if (typeof row.ts !== "number" || Date.now() - row.ts > SCHILDERS_REVOKE_MAX_AGE_MS) {
        return false;
      }
      return row.lead_id !== leadId;
    }) : [];
    next.push({ lead_id: leadId, revoke_token: revokeToken, ts: Date.now() });
    window.localStorage.setItem(SCHILDERS_REVOKE_STORAGE, JSON.stringify(next.slice(-20)));
  } catch {
    // localStorage kan geblokkeerd zijn.
  }
};

/**
 * Onthoud welke lead zojuist is verzonden (per pad), voor late ads-attach.
 * sessionStorage: zelfde tab/bevestiging; niet alle eerdere revoke-paren.
 */
const rememberSchildersAttachPending = (leadId, revokeToken) => {
  if (!leadId || !revokeToken) {
    return;
  }
  if (!/^[a-z0-9]{8,32}$/.test(leadId) || !/^[a-z0-9]{16,64}$/.test(revokeToken)) {
    return;
  }
  try {
    window.sessionStorage.setItem(SCHILDERS_ATTACH_PENDING, JSON.stringify({
      lead_id: leadId,
      revoke_token: revokeToken,
      path: window.location.pathname,
      ts: Date.now(),
    }));
  } catch {
    // sessionStorage kan geblokkeerd zijn.
  }
};

const readSchildersAttachPending = () => {
  try {
    const raw = window.sessionStorage.getItem(SCHILDERS_ATTACH_PENDING);
    if (!raw) {
      return null;
    }
    const parsed = JSON.parse(raw);
    if (!parsed || typeof parsed !== "object") {
      return null;
    }
    if (typeof parsed.path !== "string" || parsed.path !== window.location.pathname) {
      return null;
    }
    if (typeof parsed.ts !== "number" || Date.now() - parsed.ts > SCHILDERS_ATTACH_PENDING_MAX_AGE_MS) {
      window.sessionStorage.removeItem(SCHILDERS_ATTACH_PENDING);
      return null;
    }
    const leadId = typeof parsed.lead_id === "string" ? parsed.lead_id : "";
    const token = typeof parsed.revoke_token === "string" ? parsed.revoke_token : "";
    if (!/^[a-z0-9]{8,32}$/.test(leadId) || !/^[a-z0-9]{16,64}$/.test(token)) {
      return null;
    }
    return { lead_id: leadId, revoke_token: token };
  } catch {
    return null;
  }
};

const clearSchildersAttachPending = () => {
  try {
    window.sessionStorage.removeItem(SCHILDERS_ATTACH_PENDING);
  } catch {
    // negeren
  }
};

const revokeSchildersServerLeadsFromBrowser = () => {
  let list = [];
  try {
    const raw = window.localStorage.getItem(SCHILDERS_REVOKE_STORAGE);
    list = raw ? JSON.parse(raw) : [];
  } catch {
    list = [];
  }
  if (!Array.isArray(list) || list.length === 0) {
    return;
  }
  const keep = [];
  list.forEach((row) => {
    if (!row || typeof row !== "object") {
      return;
    }
    const leadId = typeof row.lead_id === "string" ? row.lead_id : "";
    const token = typeof row.revoke_token === "string" ? row.revoke_token : "";
    if (!/^[a-z0-9]{8,32}$/.test(leadId) || !/^[a-z0-9]{16,64}$/.test(token)) {
      return;
    }
    if (typeof row.ts === "number" && Date.now() - row.ts > SCHILDERS_REVOKE_MAX_AGE_MS) {
      return;
    }
    keep.push(row);
    try {
      window.fetch("/api/schilders-offline.php?action=browser_revoke", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ lead_id: leadId, revoke_token: token }),
        credentials: "same-origin",
        keepalive: true,
      }).catch(() => {});
    } catch {
      // fetch kan falen; localStorage blijft voor een volgende poging.
    }
  });
  try {
    if (keep.length === 0) {
      window.localStorage.removeItem(SCHILDERS_REVOKE_STORAGE);
    } else {
      window.localStorage.setItem(SCHILDERS_REVOKE_STORAGE, JSON.stringify(keep));
    }
  } catch {
    // negeren
  }
};

const schildersLeadRefStorageKey = () => `${SCHILDERS_LEAD_REF_STORAGE}:${window.location.pathname}`;

const schildersRevokeSessionKey = () => `${SCHILDERS_REVOKE_STORAGE}:${window.location.pathname}`;

const ensureSchildersLeadRef = (form) => {
  if (!(form instanceof HTMLFormElement)) {
    return "";
  }
  const input = form.querySelector("[data-schilders-lead-ref]");
  if (!(input instanceof HTMLInputElement)) {
    return "";
  }
  if (input.value && /^[a-z0-9]{8,32}$/.test(input.value)) {
    return input.value;
  }
  const storageKey = schildersLeadRefStorageKey();
  try {
    const existing = window.sessionStorage.getItem(storageKey);
    if (existing && /^[a-z0-9]{8,32}$/.test(existing)) {
      input.value = existing;
      return existing;
    }
  } catch {
    // sessionStorage kan geblokkeerd zijn.
  }
  const leadRef = schildersRandomHex(8);
  input.value = leadRef;
  try {
    window.sessionStorage.setItem(storageKey, leadRef);
  } catch {
    // negeren
  }
  return leadRef;
};

/**
 * E12: na geslaagde inzending een nieuwe lead_ref, zodat een 2e aanvraag
 * in hetzelfde tabblad niet met de eerste wordt samengevoegd.
 */
const renewSchildersLeadRefAfterSuccess = () => {
  try {
    if (new URLSearchParams(window.location.search).get("contact") !== "success") {
      return;
    }
  } catch {
    return;
  }
  try {
    window.sessionStorage.removeItem(schildersLeadRefStorageKey());
    window.sessionStorage.removeItem(schildersRevokeSessionKey());
  } catch {
    // sessionStorage kan geblokkeerd zijn.
  }
  document.querySelectorAll('form[data-form="schilders-voorrang"]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
      return;
    }
    const leadInput = form.querySelector("[data-schilders-lead-ref]");
    if (leadInput instanceof HTMLInputElement) {
      leadInput.value = "";
    }
    const revokeInput = form.querySelector("[data-schilders-revoke-token]");
    if (revokeInput instanceof HTMLInputElement) {
      revokeInput.value = "";
    }
    ensureSchildersLeadRef(form);
    ensureSchildersRevokeToken(form, leadInput instanceof HTMLInputElement ? leadInput.value : "");
  });
};

/**
 * E4: na latere advertentietoestemming click-ID's koppelen aan de serverlead
 * van deze aanvraag (session pending), niet aan eerdere leads in localStorage.
 * Alleen met revoke_token. Geen opslag vóór toestemming.
 */
const attachSchildersClickIdsAfterConsent = () => {
  if (!hasJpwcAdsConsent()) {
    return;
  }
  const clicks = readSchildersClickBag();
  if (!schildersClickBagHasId(clicks)) {
    return;
  }
  const pending = readSchildersAttachPending();
  if (!pending) {
    return;
  }
  const clickTs = typeof clicks.click_ts === "string" && isValidSchildersClickTs(clicks.click_ts)
    ? clicks.click_ts
    : new Date().toISOString();
  const choice = readJpwcConsentChoice();
  const adsConsentTs = choice && typeof choice.ts === "number"
    ? new Date(choice.ts).toISOString()
    : new Date().toISOString();
  const body = {
    lead_id: pending.lead_id,
    revoke_token: pending.revoke_token,
    ads_consent: "granted",
    ads_consent_ts: adsConsentTs,
    click_ts: clickTs,
  };
  SCHILDERS_CLICK_KEYS.forEach((key) => {
    const value = sanitizeSchildersClickId(clicks[key] || "");
    if (value) {
      body[key] = value;
    }
  });
  if (clicks.fbclid) {
    body.fbc = buildSchildersFbc(clicks.fbclid, clickTs);
  }
  const fbp = readSchildersFbp();
  if (fbp) {
    body.fbp = fbp;
  }
  try {
    window.fetch("/api/schilders-offline.php?action=browser_ads_attach", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body),
      credentials: "same-origin",
      keepalive: true,
    }).then((res) => {
      if (res && res.ok) {
        clearSchildersAttachPending();
      }
    }).catch(() => {
      // pending blijft voor een volgende toestemmingswijziging.
    });
  } catch {
    // fetch kan falen; pending blijft staan.
  }
};

const ensureSchildersRevokeToken = (form, leadRef) => {
  if (!(form instanceof HTMLFormElement)) {
    return "";
  }
  const input = form.querySelector("[data-schilders-revoke-token]");
  if (!(input instanceof HTMLInputElement)) {
    return "";
  }
  // E15: token in form/session; localStorage (jpwc_schilders_revoke) pas bij verzenden.
  if (input.value && /^[a-z0-9]{16,64}$/.test(input.value)) {
    return input.value;
  }
  const storageKey = schildersRevokeSessionKey();
  try {
    const existing = window.sessionStorage.getItem(storageKey);
    if (existing && /^[a-z0-9]{16,64}$/.test(existing)) {
      input.value = existing;
      return existing;
    }
  } catch {
    // sessionStorage kan geblokkeerd zijn.
  }
  const token = schildersRandomHex(16);
  input.value = token;
  try {
    window.sessionStorage.setItem(storageKey, token);
  } catch {
    // negeren
  }
  return token;
};

const fillSchildersAttributionFields = (form) => {
  if (!(form instanceof HTMLFormElement)) {
    return;
  }

  const utm = readSchildersUtmBag();
  form.querySelectorAll("[data-utm]").forEach((input) => {
    if (!(input instanceof HTMLInputElement)) {
      return;
    }
    const key = input.dataset.utm;
    if (!key) {
      return;
    }
    const value = utm[key];
    if (typeof value === "string" && value !== "") {
      input.value = value;
    }
  });

  const leadRef = ensureSchildersLeadRef(form);
  ensureSchildersRevokeToken(form, leadRef);

  const choice = readJpwcConsentChoice();
  const adsConsentInput = form.querySelector("[data-schilders-ads-consent]");
  const adsConsentTsInput = form.querySelector("[data-schilders-ads-consent-ts]");
  if (adsConsentInput instanceof HTMLInputElement) {
    adsConsentInput.value = choice ? (choice.ads ? "granted" : "denied") : "unknown";
  }
  if (adsConsentTsInput instanceof HTMLInputElement) {
    adsConsentTsInput.value = choice && typeof choice.ts === "number"
      ? new Date(choice.ts).toISOString()
      : "";
  }

  const clicks = readSchildersClickBag();
  const granted = hasJpwcAdsConsent();
  form.querySelectorAll("[data-schilders-click]").forEach((input) => {
    if (!(input instanceof HTMLInputElement)) {
      return;
    }
    const key = input.dataset.schildersClick;
    if (!key) {
      return;
    }
    if (!granted) {
      input.value = "";
      return;
    }
    if (key === "fbc") {
      input.value = buildSchildersFbc(clicks.fbclid || "", clicks.click_ts || "");
      return;
    }
    if (key === "fbp") {
      input.value = readSchildersFbp();
      return;
    }
    const value = clicks[key];
    input.value = typeof value === "string" ? value : "";
  });
};

const fillSchildersUtmFields = (form) => {
  fillSchildersAttributionFields(form);
};

const readSchildersUtmBag = () => {
  const fromUrl = {};
  const params = new URLSearchParams(window.location.search);
  let hasUrl = false;
  SCHILDERS_UTM_KEYS.forEach((key) => {
    const value = params.get(key);
    if (typeof value === "string" && value.trim() !== "") {
      fromUrl[key] = value.trim().slice(0, 120);
      hasUrl = true;
    }
  });

  // UTM via de URL altijd behouden (links, demo, formuliervelden).
  // sessionStorage alleen met meet- of advertentietoestemming (geen PII).
  if (hasUrl) {
    if (hasJpwcMeasurementConsent()) {
      try {
        window.sessionStorage.setItem(SCHILDERS_UTM_STORAGE, JSON.stringify(fromUrl));
      } catch {
        // sessionStorage kan geblokkeerd zijn; URL blijft de bron.
      }
    }
    return fromUrl;
  }

  if (!hasJpwcMeasurementConsent()) {
    return {};
  }

  try {
    const raw = window.sessionStorage.getItem(SCHILDERS_UTM_STORAGE);
    if (!raw) {
      return {};
    }
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === "object" ? parsed : {};
  } catch {
    return {};
  }
};

const appendSchildersUtm = (url, utm) => {
  try {
    const next = new URL(url, window.location.origin);
    SCHILDERS_UTM_KEYS.forEach((key) => {
      const value = utm[key];
      if (typeof value === "string" && value !== "") {
        next.searchParams.set(key, value);
      }
    });
    if (next.origin === window.location.origin) {
      return `${next.pathname}${next.search}${next.hash}`;
    }
    return next.toString();
  } catch {
    return url;
  }
};

const wireSchildersUtmLinks = () => {
  if (!document.body.classList.contains("landing-schilders")) {
    return;
  }

  // Click-ID's: URL / jpwc_demo_* / geheugen. localStorage alleen met advertentietoestemming.
  // Demo-rondje via jpwc_demo_* op de demolink (geen BroadcastChannel-deling).
  scrubLegacySchildersClickPending();
  wireSchildersClickClearChannel();
  readSchildersClickBag();
  syncSchildersDemoLinks();

  const utm = readSchildersUtmBag();

  document.querySelectorAll(".schilders-crosslink a[href]").forEach((link) => {
    if (!(link instanceof HTMLAnchorElement)) {
      return;
    }
    link.href = appendSchildersUtm(link.getAttribute("href") || link.href, utm);
  });

  document.querySelectorAll("[data-schilders-demo-link]").forEach((link) => {
    if (!(link instanceof HTMLAnchorElement)) {
      return;
    }
    // Refresh jpwc_demo_* vlak voor openen (middelklik / nieuw tabblad / contextmenu).
    const refreshDemoHref = () => {
      syncSchildersDemoLinks();
    };
    link.addEventListener("click", refreshDemoHref);
    link.addEventListener("auxclick", refreshDemoHref);
    link.addEventListener("contextmenu", refreshDemoHref);
    link.addEventListener("click", () => {
      if (!hasJpwcMeasurementConsent()) {
        return;
      }
      window.dataLayer = window.dataLayer || [];
      window.dataLayer.push({
        event: "schilders_demo_click",
        positie: link.dataset.demoPos || "onbekend",
        form_page: window.location.pathname,
        pijnpunt: document.body.dataset.pijnpunt || "",
      });
    });
  });

  document.querySelectorAll('form[data-form="schilders-voorrang"]').forEach((form) => {
    if (form instanceof HTMLFormElement) {
      fillSchildersAttributionFields(form);
      form.addEventListener("submit", () => {
        fillSchildersAttributionFields(form);
        // Zonder cookiekieze: click-ID's meenemen in action-fragment (niet in POST).
        applySchildersClickFragmentToFormAction(form);
        const leadInput = form.querySelector("[data-schilders-lead-ref]");
        const revokeInput = form.querySelector("[data-schilders-revoke-token]");
        if (leadInput instanceof HTMLInputElement && revokeInput instanceof HTMLInputElement) {
          // E15: revoke-paar pas bij verzenden in localStorage (Weigeren zonder inzending → geen browser_revoke).
          rememberSchildersRevokePair(leadInput.value, revokeInput.value);
          // Alleen deze inzending mag later click-ID's krijgen (niet eerdere localStorage-paren).
          rememberSchildersAttachPending(leadInput.value, revokeInput.value);
        }
      });
    }
  });

  // E13: secundaire dataLayer-events voor WhatsApp/e-mail, alleen mét toestemming, zonder PII.
  document.addEventListener("click", (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }
    const link = event.target.closest("a[href]");
    if (!(link instanceof HTMLAnchorElement)) {
      return;
    }
    const href = (link.getAttribute("href") || "").trim().toLowerCase();
    let eventName = "";
    if (href.startsWith("https://wa.me/") || href.startsWith("http://wa.me/")) {
      eventName = "whatsapp_click";
    } else if (href.startsWith("mailto:")) {
      eventName = "email_click";
    } else {
      return;
    }
    if (!hasJpwcMeasurementConsent()) {
      return;
    }
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
      event: eventName,
      form_page: window.location.pathname,
      pijnpunt: document.body.dataset.pijnpunt || "",
    });
  }, true);
};

const clearSchildersUtmStorage = () => {
  try {
    window.sessionStorage.removeItem(SCHILDERS_UTM_STORAGE);
  } catch {
    // sessionStorage kan geblokkeerd zijn.
  }
};

window.addEventListener("jpwc:consent", (event) => {
  const detail = event && event.detail ? event.detail : null;
  // URG6-2: schilders-UTM wissen alleen zonder meten én zonder ads (alleen-meten/ads behoudt).
  if (!(detail && (detail.analytics || detail.ads))) {
    clearSchildersUtmStorage();
  }
  if (detail && detail.ads) {
    // Na akkoord: tab-geheugen → localStorage; formuliervelden; demolinks bijwerken.
    // E4: click-ID's pas nu naar de serverlead (revoke_token vereist).
    readSchildersClickBag();
    attachSchildersClickIdsAfterConsent();
    refillSchildersAttributionForms();
    syncSchildersDemoLinks();
    return;
  }
  // Weigeren of intrekken: geheugen + localStorage + pending attach; jpwc_demo_* uit URL.
  clearSchildersAttachPending();
  clearSchildersClickStorage();
  stripSchildersDemoClickParamsFromUrl();
  broadcastSchildersClickCleared();
  revokeSchildersServerLeadsFromBrowser();
  refillSchildersAttributionForms();
  syncSchildersDemoLinks();
});

wireSchildersUtmLinks();

/**
 * Houd gefocuste velden vrij van cookiebanner én sticky header (schilders):
 * contactformulier én rekenvelden. Alleen bij focusin — geen
 * IntersectionObserver (die vocht met handmatig scrollen). Corrigeert na
 * de native focus-scroll (scrollend / korte fallback), één keer per focus.
 */
const wireSchildersFormBannerClearance = () => {
  if (!document.body.classList.contains("landing-schilders")) {
    return;
  }

  let clearanceToken = 0;

  const clearanceBox = (el) => {
    // Contactvelden zitten in <label>…<input>; rekenvelden hebben label[for].
    // Neem label mee als die + veld in de vrije zone passen.
    const fieldRect = el.getBoundingClientRect();
    let top = fieldRect.top;
    let bottom = fieldRect.bottom;
    let labelEl = el.closest("label");
    if (!(labelEl instanceof HTMLElement) && el.id) {
      const byFor = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
      if (byFor instanceof HTMLElement) {
        labelEl = byFor;
      }
    }
    if (labelEl instanceof HTMLElement) {
      const labelRect = labelEl.getBoundingClientRect();
      const head = el.closest(".schilders-time-field")?.querySelector(".schilders-time-field-head");
      const headRect = head instanceof HTMLElement ? head.getBoundingClientRect() : labelRect;
      top = Math.min(top, headRect.top, labelRect.top);
      bottom = Math.max(bottom, fieldRect.bottom);
    }
    return { top, bottom, height: bottom - top, fieldTop: fieldRect.top, fieldBottom: fieldRect.bottom };
  };

  const clearOfBanner = (el) => {
    const banner = document.querySelector(".cookie-banner");
    if (!(banner instanceof HTMLElement) || banner.hidden) {
      return;
    }
    const headerEl = document.querySelector(".site-header");
    const headerBottom = headerEl instanceof HTMLElement
      ? headerEl.getBoundingClientRect().bottom
      : 0;
    const bannerTop = banner.getBoundingClientRect().top;
    const gap = 12;
    const minTop = headerBottom + gap;
    const maxBottom = bannerTop - gap;
    const available = maxBottom - minTop;
    const box = clearanceBox(el);
    // Als label+veld niet passen: houd het veld zelf vrij (label mag inkorten).
    const useBox = box.height <= available + 0.5
      ? box
      : { top: box.fieldTop, bottom: box.fieldBottom };
    let delta = 0;
    if (useBox.bottom > maxBottom) {
      delta = useBox.bottom - maxBottom;
    }
    if (useBox.top - delta < minTop) {
      // Ook omhoog (negatief) als label/veld onder de header ligt.
      delta = useBox.top - minTop;
    }
    if (Math.abs(delta) < 0.5) {
      return;
    }
    window.scrollBy({
      top: delta > 0 ? Math.ceil(delta) : Math.floor(delta),
      behavior: reduceMotionQuery.matches ? "auto" : "smooth",
    });
  };

  const stillFocused = (el) => {
    const active = document.activeElement;
    return active instanceof Node && (el === active || el.contains(active));
  };

  const scheduleClear = (el) => {
    const token = ++clearanceToken;
    const run = () => {
      if (token !== clearanceToken || !stillFocused(el)) {
        return;
      }
      clearOfBanner(el);
    };

    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(run);
    });

    // Native Tab/Shift+Tab-scroll kan ná de eerste rAF landen; één herstel.
    const onScrollEnd = () => {
      window.clearTimeout(fallback);
      run();
    };
    window.addEventListener("scrollend", onScrollEnd, { once: true });
    const fallback = window.setTimeout(() => {
      window.removeEventListener("scrollend", onScrollEnd);
      run();
    }, 450);
  };

  const clearanceTarget = (target) => {
    if (!(target instanceof HTMLElement)) {
      return null;
    }
    // Banner-eigen focus (Meten/Advertenties) mag de pagina niet scrollen.
    if (target.closest(".cookie-banner")) {
      return null;
    }
    const consent = target.closest(".form-consent");
    if (consent instanceof HTMLElement) {
      return consent;
    }
    if (target.matches('button[type="submit"]')) {
      return target;
    }
    if (
      target instanceof HTMLInputElement
      || target instanceof HTMLSelectElement
      || target instanceof HTMLTextAreaElement
    ) {
      if (target instanceof HTMLInputElement && target.type === "hidden") {
        return null;
      }
      if (target.closest(".form-honeypot")) {
        return null;
      }
      return target;
    }
    return null;
  };

  document.addEventListener("focusin", (event) => {
    const wrap = clearanceTarget(event.target);
    if (wrap instanceof HTMLElement) {
      scheduleClear(wrap);
    }
  });
};

wireSchildersFormBannerClearance();

/**
 * FV193-O1: op schilderspagina's kan Chromium een touch op een deels zichtbaar
 * formulierveld (vlak boven de cookiebanner) toewijzen aan .cookie-banner, terwijl
 * elementFromPoint op het tikpunt wél het veld ziet; de click landt dan op de
 * bannerrand en focus blijft op BODY. Bewaar touch-coördinaten en focust het
 * veld alleen bij zo'n misdirigerede click. Geen pointer-events:none (padding
 * moet de banner blijven vangen). Geen focus bij swipe/scroll, multitouch,
 * pointercancel of toetsenbord; coördinaten wissen na gebruik.
 */
const wireSchildersBannerFieldTapRescue = () => {
  if (!document.body.classList.contains("landing-schilders")) {
    return;
  }

  /** @type {{ x: number, y: number, id: number } | null} */
  let savedTap = null;
  let clearTimer = 0;

  const clearSavedTap = () => {
    savedTap = null;
    if (clearTimer) {
      window.clearTimeout(clearTimer);
      clearTimer = 0;
    }
  };

  const formControlFromPoint = (x, y) => {
    const hit = document.elementFromPoint(x, y);
    if (!(hit instanceof Element) || hit.closest(".cookie-banner")) {
      return null;
    }
    let el = hit;
    if (
      !(el instanceof HTMLInputElement)
      && !(el instanceof HTMLSelectElement)
      && !(el instanceof HTMLTextAreaElement)
    ) {
      el = hit.closest("input, select, textarea");
    }
    if (
      !(el instanceof HTMLInputElement)
      && !(el instanceof HTMLSelectElement)
      && !(el instanceof HTMLTextAreaElement)
    ) {
      return null;
    }
    if (el.closest(".cookie-banner") || el.closest(".form-honeypot")) {
      return null;
    }
    if (el.disabled) {
      return null;
    }
    if (el instanceof HTMLInputElement && el.type === "hidden") {
      return null;
    }
    return el;
  };

  document.addEventListener(
    "pointerdown",
    (event) => {
      if (event.pointerType !== "touch" || event.isPrimary === false) {
        clearSavedTap();
        return;
      }
      savedTap = { x: event.clientX, y: event.clientY, id: event.pointerId };
    },
    true
  );

  document.addEventListener(
    "pointermove",
    (event) => {
      if (!savedTap || event.pointerId !== savedTap.id) {
        return;
      }
      const dx = event.clientX - savedTap.x;
      const dy = event.clientY - savedTap.y;
      // ~10px: onderscheid tik van scroll/swipe.
      if (dx * dx + dy * dy > 100) {
        clearSavedTap();
      }
    },
    true
  );

  document.addEventListener(
    "pointercancel",
    (event) => {
      if (savedTap && event.pointerId === savedTap.id) {
        clearSavedTap();
      }
    },
    true
  );

  document.addEventListener(
    "pointerup",
    (event) => {
      if (!savedTap || event.pointerId !== savedTap.id) {
        return;
      }
      // Click volgt synchroon ná pointerup; wis restant kort daarna.
      if (clearTimer) {
        window.clearTimeout(clearTimer);
      }
      clearTimer = window.setTimeout(() => {
        clearSavedTap();
      }, 50);
    },
    true
  );

  document.addEventListener(
    "click",
    (event) => {
      if (!savedTap) {
        return;
      }
      const coords = savedTap;
      clearSavedTap();

      const target = event.target;
      if (!(target instanceof Element) || !target.closest(".cookie-banner")) {
        return;
      }

      // Echte banner-tik (incl. padding/knoppen): niet herstellen.
      const hitAtTap = document.elementFromPoint(coords.x, coords.y);
      if (hitAtTap instanceof Element && hitAtTap.closest(".cookie-banner")) {
        return;
      }

      const field = formControlFromPoint(coords.x, coords.y);
      if (!(field instanceof HTMLElement)) {
        return;
      }

      event.preventDefault();
      event.stopPropagation();
      field.focus({ preventScroll: true });
    },
    true
  );
};

wireSchildersBannerFieldTapRescue();
renewSchildersLeadRefAfterSuccess();

const syncSchildersToggleBlocks = (form) => {
  if (!(form instanceof HTMLFormElement)) {
    return;
  }

  const setDisabled = (selector, disabled) => {
    form.querySelectorAll(selector).forEach((field) => {
      if (
        field instanceof HTMLInputElement
        || field instanceof HTMLTextAreaElement
      ) {
        field.disabled = disabled;
        if (disabled && field.type !== "checkbox" && field.type !== "radio") {
          field.value = "";
        }
        if (disabled && (field.type === "checkbox" || field.type === "radio")) {
          field.checked = false;
        }
      }
    });
  };

  const offertesUnknown = form.querySelector('input[name="offertes_weet_niet"]');
  setDisabled(
    "[data-offertes-block] input",
    offertesUnknown instanceof HTMLInputElement && offertesUnknown.checked
  );

  const urenUnknown = form.querySelector('input[name="uren_weet_niet"]');
  setDisabled(
    "[data-uren-block] input",
    urenUnknown instanceof HTMLInputElement && urenUnknown.checked
  );

  const leadNone = form.querySelector('input[name="leadkosten_niets"]');
  const leadUnknown = form.querySelector('input[name="leadkosten_weet_niet"]');
  const leadSkip =
    (leadNone instanceof HTMLInputElement && leadNone.checked)
    || (leadUnknown instanceof HTMLInputElement && leadUnknown.checked);
  setDisabled("[data-leads-block] input", leadSkip);

  if (leadNone instanceof HTMLInputElement && leadNone.checked && leadUnknown instanceof HTMLInputElement) {
    leadUnknown.checked = false;
  }
  if (leadUnknown instanceof HTMLInputElement && leadUnknown.checked && leadNone instanceof HTMLInputElement) {
    leadNone.checked = false;
  }

  const noMonths = form.querySelector('input[name="geen_rustige_maand"]');
  setDisabled(
    "[data-months-block] input",
    noMonths instanceof HTMLInputElement && noMonths.checked
  );
};

if (contactStatus) {
  const contactResult = new URLSearchParams(window.location.search).get("contact");
  const contactForm = contactStatus.closest(".contact-form");
  const isInstallatieVoorbeeld = contactForm instanceof HTMLFormElement
    && contactForm.dataset.form === "installatie-voorbeeld";
  const isSchildersVoorrang = contactForm instanceof HTMLFormElement
    && contactForm.dataset.form === "schilders-voorrang";
  const messages = {
    invalid: "Controleer de ingevulde gegevens en probeer het opnieuw.",
    wait: "Wacht even voordat je het formulier opnieuw verstuurt.",
    error: "Verzenden is niet gelukt. Mail je vraag naar info@jpwebcreation.nl.",
  };

  if (isSchildersVoorrang && contactResult) {
    openWaitlist({ scroll: false });
  }

  const syncInstallatieFormUi = () => {
    if (!(contactForm instanceof HTMLFormElement) || !isInstallatieVoorbeeld) {
      return;
    }

    const websiteUrl = contactForm.querySelector("[data-website-url]");
    const hasWebsiteYes = contactForm.querySelector('input[name="has_website"][value="yes"]');
    const currentWebsite = contactForm.querySelector("#contact-current-website");
    const deliveryContact = contactForm.querySelector("#contact-delivery-contact");
    const deliveryLabel = contactForm.querySelector("[data-delivery-label]");
    const deliveryMethod = contactForm.querySelector('input[name="delivery_method"]:checked');

    if (websiteUrl instanceof HTMLElement && hasWebsiteYes instanceof HTMLInputElement) {
      const showUrl = hasWebsiteYes.checked;
      websiteUrl.hidden = !showUrl;

      if (currentWebsite instanceof HTMLInputElement) {
        currentWebsite.required = showUrl;
        if (!showUrl) {
          currentWebsite.value = "";
        }
      }
    }

    if (
      deliveryContact instanceof HTMLInputElement
      && deliveryLabel instanceof HTMLElement
      && deliveryMethod instanceof HTMLInputElement
    ) {
      const useWhatsApp = deliveryMethod.value === "whatsapp";
      const labelText = deliveryLabel.querySelector("[data-delivery-label-text]");
      if (labelText instanceof HTMLElement) {
        labelText.textContent = useWhatsApp ? "06-nummer" : "E-mailadres";
      }
      deliveryContact.type = useWhatsApp ? "tel" : "email";
      deliveryContact.autocomplete = useWhatsApp ? "tel" : "email";
      deliveryContact.inputMode = useWhatsApp ? "tel" : "email";
      deliveryContact.maxLength = useWhatsApp ? 40 : 254;
    }
  };

  const clearInstallatieFieldErrors = () => {
    if (!(contactForm instanceof HTMLFormElement)) {
      return;
    }

    contactForm.querySelectorAll(".field-error").forEach((error) => {
      if (error instanceof HTMLElement) {
        error.textContent = "";
        error.hidden = true;
      }
    });

    contactForm.querySelectorAll("[aria-invalid]").forEach((field) => {
      field.removeAttribute("aria-invalid");
      field.removeAttribute("aria-describedby");
    });
  };

  const showInstallatieFieldError = (name, message) => {
    if (!(contactForm instanceof HTMLFormElement)) {
      return null;
    }

    const error = document.querySelector(`#contact-${name}-error`);
    if (!(error instanceof HTMLElement) || typeof message !== "string") {
      return null;
    }

    error.textContent = message;
    error.hidden = false;

    let field = contactForm.elements.namedItem(name);

    if (name === "services") {
      field = contactForm.querySelector('input[name="services[]"]');
    }

    if (field instanceof RadioNodeList) {
      field = field[0] ?? null;
    }

    if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
      field.setAttribute("aria-invalid", "true");
      field.setAttribute("aria-describedby", error.id);
      return field;
    }

    return error;
  };

  const focusInstallatieError = (target) => {
    if (!(target instanceof HTMLElement)) {
      return;
    }

    const scrollTarget = target.closest("label, .form-fieldset") ?? target;

    window.requestAnimationFrame(() => {
      scrollTarget.scrollIntoView({
        block: "start",
        behavior: reduceMotionQuery.matches ? "auto" : "smooth",
      });

      if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) {
        target.focus({ preventScroll: true });
      }
    });
  };

  const looksLikePhone = (value) => {
    const digits = String(value).replace(/\D+/g, "");
    return digits.length >= 9 && digits.length <= 15;
  };

  const validateInstallatieForm = () => {
    if (!(contactForm instanceof HTMLFormElement)) {
      return true;
    }

    clearInstallatieFieldErrors();

    const name = contactForm.elements.namedItem("name");
    const company = contactForm.elements.namedItem("company");
    const area = contactForm.elements.namedItem("area");
    const services = Array.from(
      contactForm.querySelectorAll('input[name="services[]"]:checked')
    );
    const hasWebsite = contactForm.querySelector('input[name="has_website"]:checked');
    const currentWebsite = contactForm.elements.namedItem("current_website");
    const deliveryMethod = contactForm.querySelector('input[name="delivery_method"]:checked');
    const deliveryContact = contactForm.elements.namedItem("delivery_contact");
    const privacy = contactForm.elements.namedItem("privacy");

    let firstInvalid = null;

    const setError = (fieldName, message) => {
      const target = showInstallatieFieldError(fieldName, message);
      firstInvalid ??= target;
    };

    if (!(name instanceof HTMLInputElement) || name.value.trim().length < 2) {
      setError("name", "Vul je naam in.");
    }

    if (!(company instanceof HTMLInputElement) || company.value.trim().length < 2) {
      setError("company", "Vul de naam van je bedrijf in.");
    }

    if (!(area instanceof HTMLInputElement) || area.value.trim().length < 2) {
      setError("area", "Vul je plaats of werkgebied in.");
    }

    if (services.length === 0) {
      setError("services", "Kies minstens één vakgebied.");
    }

    if (!(hasWebsite instanceof HTMLInputElement)) {
      setError("has_website", "Kies of je al een website hebt.");
    } else if (hasWebsite.value === "yes") {
      const urlValue = currentWebsite instanceof HTMLInputElement
        ? currentWebsite.value.trim()
        : "";
      let validUrl = false;

      try {
        validUrl = urlValue !== "" && Boolean(new URL(urlValue));
      } catch {
        validUrl = false;
      }

      if (!validUrl) {
        setError("current_website", "Vul een geldige url in, of kies \"Nee, nog geen site\".");
      }
    }

    if (!(deliveryMethod instanceof HTMLInputElement)) {
      setError("delivery_method", "Kies e-mail of WhatsApp.");
    } else if (!(deliveryContact instanceof HTMLInputElement) || deliveryContact.value.trim() === "") {
      setError(
        "delivery_contact",
        deliveryMethod.value === "whatsapp"
          ? "Vul een geldig 06-nummer in voor WhatsApp."
          : "Vul een geldig e-mailadres in."
      );
    } else if (deliveryMethod.value === "email") {
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(deliveryContact.value.trim())) {
        setError("delivery_contact", "Vul een geldig e-mailadres in.");
      }
    } else if (deliveryMethod.value === "whatsapp") {
      if (!looksLikePhone(deliveryContact.value)) {
        setError("delivery_contact", "Vul een geldig 06-nummer in voor WhatsApp.");
      }
    }

    if (!(privacy instanceof HTMLInputElement) || !privacy.checked) {
      setError("privacy", "Geef toestemming om je voorbeeld te maken en contact op te nemen.");
    }

    if (firstInvalid) {
      focusInstallatieError(firstInvalid);
      return false;
    }

    return true;
  };

  const validateSchildersForm = () => {
    if (!(contactForm instanceof HTMLFormElement) || !isSchildersVoorrang) {
      return true;
    }

    clearInstallatieFieldErrors();

    const pijnpunt = contactForm.dataset.pijnpunt || document.body.dataset.pijnpunt || "";
    const name = contactForm.elements.namedItem("name");
    const company = contactForm.elements.namedItem("company");
    const email = contactForm.elements.namedItem("email");
    const postcodePlaats = contactForm.elements.namedItem("postcode_plaats");
    const privacy = contactForm.elements.namedItem("privacy");

    let firstInvalid = null;

    const setError = (fieldName, message) => {
      const target = showInstallatieFieldError(fieldName, message);
      firstInvalid ??= target;
    };

    if (pijnpunt === "eigen-aanvragen") {
      if (!(company instanceof HTMLInputElement) || company.value.trim().length < 2) {
        setError("company", "Vul de naam van je bedrijf in.");
      }
      if (!(postcodePlaats instanceof HTMLInputElement) || postcodePlaats.value.trim().length < 2) {
        setError("postcode_plaats", "Vul je postcode of plaats in.");
      }
    } else {
      if (!(name instanceof HTMLInputElement) || name.value.trim().length < 2) {
        setError("name", "Vul je naam in.");
      }
      if (!(company instanceof HTMLInputElement) || company.value.trim().length < 2) {
        setError("company", "Vul de naam van je bedrijf in.");
      }
    }

    if (!(email instanceof HTMLInputElement) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
      setError("email", "Vul een geldig e-mailadres in.");
    }

    if (!(privacy instanceof HTMLInputElement) || !privacy.checked) {
      setError("privacy", "Geef toestemming om contact met je op te nemen.");
    }

    if (firstInvalid) {
      focusInstallatieError(firstInvalid);
      return false;
    }

    return true;
  };

  if (contactForm instanceof HTMLFormElement && isInstallatieVoorbeeld) {
    contactForm.addEventListener("change", (event) => {
      if (!(event.target instanceof HTMLInputElement)) {
        return;
      }

      if (event.target.name === "has_website" || event.target.name === "delivery_method") {
        syncInstallatieFormUi();
      }
    });

    contactForm.addEventListener("submit", (event) => {
      if (!validateInstallatieForm()) {
        event.preventDefault();
      }
    });

    syncInstallatieFormUi();
  }

  const validateSchildersStep1 = () => {
    if (!(contactForm instanceof HTMLFormElement) || !isSchildersVoorrang) {
      return true;
    }

    clearInstallatieFieldErrors();

    const name = contactForm.elements.namedItem("name");
    const company = contactForm.elements.namedItem("company");
    const email = contactForm.elements.namedItem("email");
    const privacy = contactForm.elements.namedItem("privacy");
    let firstInvalid = null;

    const setError = (fieldName, message) => {
      const target = showInstallatieFieldError(fieldName, message);
      firstInvalid ??= target;
    };

    if (!(name instanceof HTMLInputElement) || name.value.trim().length < 2) {
      setError("name", "Vul je naam in.");
    }

    if (!(company instanceof HTMLInputElement) || company.value.trim().length < 2) {
      setError("company", "Vul de naam van je bedrijf in.");
    }

    if (!(email instanceof HTMLInputElement) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
      setError("email", "Vul een geldig e-mailadres in.");
    }

    if (!(privacy instanceof HTMLInputElement) || !privacy.checked) {
      setError("privacy", "Geef toestemming om contact met je op te nemen.");
    }

    if (firstInvalid) {
      focusInstallatieError(firstInvalid);
      return false;
    }

    return true;
  };

  const showSchildersStep = (step) => {
    if (!(contactForm instanceof HTMLFormElement)) {
      return;
    }

    const step1 = contactForm.querySelector('[data-step="1"]');
    const step2 = contactForm.querySelector('[data-step="2"]');
    if (!(step1 instanceof HTMLElement) || !(step2 instanceof HTMLElement)) {
      return;
    }

    const goToStep2 = step === 2;
    step1.hidden = goToStep2;
    step2.hidden = !goToStep2;

    if (goToStep2) {
      window.dataLayer = window.dataLayer || [];
      window.dataLayer.push({
        event: "schilders_voorrang_stap2",
        pijnpunt: contactForm.dataset.pijnpunt || document.body.dataset.pijnpunt || "algemeen",
        form_page: window.location.pathname,
      });

      const firstResearch = step2.querySelector(
        'input[type="radio"], input:not([type="hidden"]):not([type="radio"]), textarea'
      );
      if (
        firstResearch instanceof HTMLInputElement
        || firstResearch instanceof HTMLTextAreaElement
      ) {
        window.requestAnimationFrame(() => {
          firstResearch.focus({ preventScroll: true });
        });
      }
    } else {
      const firstContact = step1.querySelector("#contact-name");
      if (firstContact instanceof HTMLInputElement) {
        window.requestAnimationFrame(() => {
          firstContact.focus({ preventScroll: true });
        });
      }
    }
  };

  if (contactForm instanceof HTMLFormElement && isSchildersVoorrang) {
    fillSchildersUtmFields(contactForm);
    syncSchildersToggleBlocks(contactForm);

    const isTwoStep = contactForm.dataset.twoStep === "1";
    if (isTwoStep) {
      contactForm.classList.add("is-two-step");
      const step2 = contactForm.querySelector('[data-step="2"]');
      if (step2 instanceof HTMLElement && !contactResult) {
        step2.hidden = true;
      }

      const nextButton = contactForm.querySelector("[data-schilders-next]");
      const backButton = contactForm.querySelector("[data-schilders-back]");

      if (nextButton instanceof HTMLButtonElement) {
        nextButton.addEventListener("click", () => {
          if (validateSchildersStep1()) {
            showSchildersStep(2);
          }
        });
      }

      if (backButton instanceof HTMLButtonElement) {
        backButton.addEventListener("click", () => {
          clearInstallatieFieldErrors();
          showSchildersStep(1);
        });
      }
    }

    contactForm.addEventListener("change", (event) => {
      if (!(event.target instanceof HTMLInputElement)) {
        return;
      }

      if (event.target.matches("[data-toggle-block]")) {
        if (event.target.name === "leadkosten_niets" && event.target.checked) {
          const other = contactForm.querySelector('input[name="leadkosten_weet_niet"]');
          if (other instanceof HTMLInputElement) {
            other.checked = false;
          }
        }
        if (event.target.name === "leadkosten_weet_niet" && event.target.checked) {
          const other = contactForm.querySelector('input[name="leadkosten_niets"]');
          if (other instanceof HTMLInputElement) {
            other.checked = false;
          }
        }
        syncSchildersToggleBlocks(contactForm);
      }
    });

    contactForm.addEventListener("submit", (event) => {
      if (isTwoStep) {
        const step2 = contactForm.querySelector('[data-step="2"]');
        if (step2 instanceof HTMLElement && step2.hidden) {
          event.preventDefault();
          if (validateSchildersStep1()) {
            showSchildersStep(2);
          }
          return;
        }
      }

      if (!validateSchildersForm()) {
        event.preventDefault();
        if (isTwoStep) {
          const nameError = document.getElementById("contact-name-error");
          const hasContactError =
            (nameError instanceof HTMLElement && !nameError.hidden)
            || document.getElementById("contact-company-error")?.hidden === false
            || document.getElementById("contact-email-error")?.hidden === false
            || document.getElementById("contact-privacy-error")?.hidden === false;
          if (hasContactError) {
            showSchildersStep(1);
          } else {
            showSchildersStep(2);
          }
        }
      }
    });
  }

  const restoreContactState = async () => {
    if (!(contactForm instanceof HTMLFormElement)) {
      return;
    }

    try {
      const response = await fetch("/contact.php?action=state", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });

      if (!response.ok) {
        return;
      }

      const state = await response.json();
      const values = state?.values ?? {};
      const errors = state?.errors ?? {};

      Object.entries(values).forEach(([name, value]) => {
        if ((name === "services" || name === "kanalen" || name === "maanden") && Array.isArray(value)) {
          const inputName = name === "services" ? "services[]" : `${name}[]`;
          value.forEach((item) => {
            const checkbox = contactForm.querySelector(
              `input[name="${inputName}"][value="${CSS.escape(String(item))}"]`
            );
            if (checkbox instanceof HTMLInputElement) {
              checkbox.checked = true;
            }
          });
          return;
        }

        const field = contactForm.elements.namedItem(name);

        if (field instanceof RadioNodeList && typeof value === "string") {
          Array.from(field).forEach((option) => {
            if (option instanceof HTMLInputElement && option.value === value) {
              option.checked = true;
            }
          });
          return;
        }

        if (field instanceof HTMLInputElement && field.type === "checkbox") {
          field.checked = value === "1" || value === true || value === "accepted";
          return;
        }

        if (
          (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement)
          && typeof value === "string"
          && field.type !== "checkbox"
          && field.type !== "radio"
          && field.type !== "file"
        ) {
          field.value = value;
        }
      });

      syncInstallatieFormUi();
      if (isSchildersVoorrang) {
        syncSchildersToggleBlocks(contactForm);
      }

      let firstInvalidField = null;

      Object.entries(errors).forEach(([name, message]) => {
        const error = document.querySelector(`#contact-${name}-error`);
        if (!(error instanceof HTMLElement) || typeof message !== "string") {
          return;
        }

        error.textContent = message;
        error.hidden = false;

        let field = contactForm.elements.namedItem(name);

        if (name === "services") {
          field = contactForm.querySelector('input[name="services[]"]');
        }
        if (name === "kanalen") {
          field = contactForm.querySelector('input[name="kanalen[]"]');
        }
        if (name === "maanden" || name === "offertes" || name === "uren" || name === "leadkosten_keuze") {
          field = contactForm.querySelector(`#contact-${name}-error`) ?? field;
        }

        if (field instanceof RadioNodeList) {
          field = field[0] ?? null;
        }

        if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
          field.setAttribute("aria-invalid", "true");
          field.setAttribute("aria-describedby", error.id);
          firstInvalidField ??= field;
        } else {
          firstInvalidField ??= error;
        }
      });

      if (firstInvalidField instanceof HTMLElement) {
        // FV-6 (schilders): bij ?contact=invalid blijft scroll/focus op #contact-status.
        // restoreContactState herstelt wel waarden en foutmarkeringen.
        if (contactResult === "invalid" && isSchildersVoorrang) {
          return;
        }
        if (isInstallatieVoorbeeld || isSchildersVoorrang) {
          focusInstallatieError(firstInvalidField);
        } else {
          window.requestAnimationFrame(() => {
            firstInvalidField.scrollIntoView({
              block: "center",
              behavior: reduceMotionQuery.matches ? "auto" : "smooth",
            });
            if (
              firstInvalidField instanceof HTMLInputElement
              || firstInvalidField instanceof HTMLTextAreaElement
            ) {
              firstInvalidField.focus({ preventScroll: true });
            }
          });
        }
      }
    } catch {
      // De algemene foutmelding blijft zichtbaar als herstel niet beschikbaar is.
    }
  };

  // "received" is de honeypot-status: zelfde bevestiging, maar consent.js telt die niet als conversie.
  if (contactResult === "success" || contactResult === "received") {
    if (isSchildersVoorrang) {
      const pijnpunt = contactForm?.dataset.pijnpunt || document.body.dataset.pijnpunt || "";
      const successBody = pijnpunt === "eigen-aanvragen"
        ? "Ik controleer je werkgebied en bekijk je Google-bedrijfsprofiel. Ik stuur je mijn bevindingen per mail naar het adres dat je hebt ingevuld. Je hebt niets besteld. Zet info@jpwebcreation.nl in je contacten, dan valt mijn mail minder snel in spam."
        : "Ik neem contact met je op via het e-mailadres of telefoonnummer dat je hebt ingevuld. Ik bespreek kort hoe jij nu opnames doet. Daarna krijg je mijn schriftelijke voorstel met kosten.";
      contactStatus.innerHTML = `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Aanvraag ontvangen</span>
      <strong>Ik heb je aanvraag ontvangen.</strong>
      <span>${successBody}</span>
    `;
      // Leadconversie (contact_form_success) komt uit consent.js: one-time claim
      // via /contact.php?action=conversion + meet- of advertentietoestemming.
    } else if (isInstallatieVoorbeeld) {
      contactStatus.innerHTML = `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Voorbeeld aangevraagd</span>
      <strong>Bedankt, ik heb je aanvraag ontvangen.</strong>
      <span>Ik controleer eerst of ik in jouw regio al voor een concurrent werk. Daarna maak ik een werkende voorbeeld-homepage en stuur ik je de link binnen één werkdag, per e-mail of WhatsApp. Wil je iets laten weten? Bel of app me op 06 21 22 88 84.</span>
    `;
    } else {
      contactStatus.innerHTML = `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Bericht verzonden</span>
      <strong>Bedankt, ik heb je bericht ontvangen.</strong>
      <span>Ik reageer binnen één werkdag. Je hoeft niets meer te doen.</span>
    `;
    }
    contactStatus.classList.add("is-success");
    contactStatus.setAttribute("tabindex", "-1");
    contactStatus.hidden = false;
    contactForm?.classList.add("has-success");

    // contact-query strippen doet consent.js ná claim/toestemming (uitgestelde meting).

    // UX-10 / FV-7: scroll naar sectiekop van de bevestiging (niet half onder de vaste header).
    // Op schilderspagina's met zichtbare cookiebanner: hele bevestigingskaart erboven houden.
    window.requestAnimationFrame(() => {
      const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      const behavior = reduceMotion ? "auto" : "smooth";
      const section = contactStatus.closest("section");
      const heading = section?.querySelector("h2");
      const cookieBanner = document.querySelector(".cookie-banner");
      const bannerVisible = isSchildersVoorrang
        && cookieBanner instanceof HTMLElement
        && !cookieBanner.hidden;

      if (bannerVisible) {
        const header = document.querySelector(".site-header");
        const headerBottom = header instanceof HTMLElement
          ? header.getBoundingClientRect().bottom
          : 74;
        const bannerTop = cookieBanner.getBoundingClientRect().top;
        const available = Math.max(0, bannerTop - Math.max(headerBottom, 90));
        const cardHeight = contactStatus.getBoundingClientRect().height;
        const headingHeight = heading instanceof HTMLElement
          ? heading.getBoundingClientRect().height
          : 0;
        const fitsWithHeading = heading instanceof HTMLElement
          && cardHeight + headingHeight + 24 <= available;

        if (fitsWithHeading) {
          heading.scrollIntoView({ block: "start", behavior });
        } else {
          contactStatus.scrollIntoView({ block: "end", behavior });
        }
      } else {
        const scrollTarget = heading instanceof HTMLElement ? heading : contactStatus;
        scrollTarget.scrollIntoView({ block: "start", behavior });
      }

      contactStatus.focus({ preventScroll: true });
    });
  } else if (contactResult && messages[contactResult]) {
    contactStatus.textContent = messages[contactResult];
    contactStatus.classList.add("is-error");
    contactStatus.setAttribute("tabindex", "-1");
    contactStatus.hidden = false;

    // FV-6: samenvatting onder de vaste header + focus; niet laten overschrijven door veld-scroll.
    const revealContactStatus = () => {
      window.requestAnimationFrame(() => {
        contactStatus.scrollIntoView({
          block: "start",
          behavior: reduceMotionQuery.matches ? "auto" : "smooth",
        });
        contactStatus.focus({ preventScroll: true });
      });
    };

    if (contactResult === "invalid") {
      void restoreContactState().then(() => {
        if (isSchildersVoorrang) {
          revealContactStatus();
        }
      });
      if (!isSchildersVoorrang) {
        revealContactStatus();
      }
    } else {
      revealContactStatus();
    }
  }
}

const scanStatus = document.querySelector("#scan-status");
const scanForm = document.querySelector(".geo-scan-form");

if (scanStatus instanceof HTMLElement && scanForm instanceof HTMLFormElement) {
  const scanMessages = {
    invalid: "Controleer de ingevulde gegevens en probeer het opnieuw.",
    already_scanned: "Voor deze website of dit e-mailadres is al een gratis scan gedaan. Log in met het e-mailadres van die scan.",
    ip_already_scanned: "Vanaf deze internetverbinding is al een gratis scan gedaan. Komt dat niet van jou, bijvoorbeeld op een kantoor- of mobiel netwerk? Mail me op info@jpwebcreation.nl, dan regel ik het.",
    disposable_email: "Gebruik een e-mailadres dat je blijft lezen. Je inloggegevens en uitslag komen daar terecht.",
    daily_limit: "Vandaag zijn alle gratis scans bezet. Bevestig je adres; je scan start dan automatisch op de eerstvolgende dag met ruimte. Je krijgt een mail.",
    blocked_website: "Ik mag deze website niet lezen. Daardoor kan ik geen goede vragen maken. Neem contact op als je denkt dat dit niet klopt.",
    rate_limited: "Je hebt het formulier een paar keer achter elkaar verstuurd. Probeer het later opnieuw.",
    daily_full: "Vandaag zijn alle gratis scans bezet. Ik heb je een mail gestuurd: bevestig je adres, dan start je scan automatisch op de eerstvolgende dag met ruimte.",
    error: "Verzenden is niet gelukt. Mail je vraag naar info@jpwebcreation.nl.",
  };

  const scanWaitPhrase = (seconds) => {
    if (!(seconds > 0)) {
      return "later";
    }
    if (seconds <= 90) {
      return "over een minuut";
    }
    if (seconds < 3600) {
      return `over ${Math.ceil(seconds / 60)} minuten`;
    }
    const hours = Math.ceil(seconds / 3600);
    return hours <= 1 ? "over een uur" : `over ${hours} uur`;
  };

  const clearScanErrors = () => {
    scanForm.querySelectorAll(".field-error").forEach((error) => {
      if (error instanceof HTMLElement) {
        error.textContent = "";
        error.hidden = true;
      }
    });

    scanForm.querySelectorAll("[aria-invalid]").forEach((field) => {
      field.removeAttribute("aria-invalid");
      field.removeAttribute("aria-describedby");
    });
  };

  const applyScanFieldErrors = (errors) => {
    let firstInvalidField = null;

    Object.entries(errors ?? {}).forEach(([name, message]) => {
      const field = scanForm.elements.namedItem(name);
      const error = document.querySelector(`#scan-${name}-error`);

      if (
        !(field instanceof HTMLInputElement)
        || !(error instanceof HTMLElement)
        || typeof message !== "string"
      ) {
        return;
      }

      error.textContent = message;
      error.hidden = false;
      field.setAttribute("aria-invalid", "true");
      field.setAttribute("aria-describedby", error.id);
      firstInvalidField ??= field;
    });

    if (firstInvalidField) {
      window.requestAnimationFrame(() => {
        firstInvalidField.scrollIntoView({
          block: "center",
          behavior: reduceMotionQuery.matches ? "auto" : "smooth",
        });
        firstInvalidField.focus({ preventScroll: true });
      });
    }
  };

  const showScanSuccess = (message) => {
    const emailField = scanForm.elements.namedItem("email");
    const email = emailField instanceof HTMLInputElement ? emailField.value.trim() : "";
    const text = typeof message === "string" && message
      ? message
      : `Check je mail. Ik heb een bevestigingslink gestuurd naar ${email || "je adres"}. Zie je niets? Kijk in je spam of vraag de scan opnieuw aan.`;

    scanStatus.innerHTML = `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Aanvraag ontvangen</span>
      <strong>Check je mail.</strong>
      <span></span>
    `;
    const detail = scanStatus.querySelector("span:last-child");
    if (detail instanceof HTMLElement) {
      detail.textContent = text.replace(/^Check je mail\.\s*/, "");
    }

    scanStatus.classList.remove("is-error");
    scanStatus.classList.add("is-success");
    scanStatus.setAttribute("tabindex", "-1");
    scanStatus.hidden = false;
    scanForm.classList.add("has-success");

    window.requestAnimationFrame(() => {
      scanStatus.scrollIntoView({
        block: "center",
        behavior: reduceMotionQuery.matches ? "auto" : "smooth",
      });
      scanStatus.focus({ preventScroll: true });
    });
  };

  const showScanError = (message) => {
    scanStatus.textContent = message;
    scanStatus.classList.remove("is-success");
    scanStatus.classList.add("is-error");
    scanStatus.hidden = false;

    window.requestAnimationFrame(() => {
      scanStatus.scrollIntoView({
        block: "center",
        behavior: reduceMotionQuery.matches ? "auto" : "smooth",
      });
    });
  };

  const restoreScanState = async () => {
    try {
      const response = await fetch("/ai-scan.php?action=state", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });

      if (!response.ok) {
        return;
      }

      const state = await response.json();
      const values = state?.values ?? {};
      const errors = state?.errors ?? {};

      Object.entries(values).forEach(([name, value]) => {
        const field = scanForm.elements.namedItem(name);

        if (
          field instanceof HTMLInputElement
          && typeof value === "string"
          && field.type !== "checkbox"
        ) {
          field.value = value;
        }
      });

      applyScanFieldErrors(errors);
    } catch {
      // Algemene foutmelding blijft zichtbaar.
    }
  };

  const scanResult = new URLSearchParams(window.location.search).get("scan");

  if (scanResult === "success") {
    showScanSuccess();
  } else if (scanResult && scanMessages[scanResult]) {
    showScanError(scanMessages[scanResult]);

    if (scanResult === "invalid") {
      void restoreScanState();
    }
  }

  const fetchScanCsrf = async () => {
    try {
      const response = await fetch("/ai-scan.php?action=csrf", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });
      if (!response.ok) {
        return "";
      }
      const data = await response.json();
      return typeof data?.csrf === "string" ? data.csrf : "";
    } catch {
      return "";
    }
  };

  const buildScanFormData = async () => {
    const data = new FormData(scanForm);
    data.set("csrf", await fetchScanCsrf());
    return data;
  };

  const validateScanForm = () => {
    const errors = {};
    const emailField = scanForm.elements.namedItem("email");
    const websiteField = scanForm.elements.namedItem("website");
    const privacyField = scanForm.elements.namedItem("privacy");
    const email = emailField instanceof HTMLInputElement ? emailField.value.trim() : "";
    const website = websiteField instanceof HTMLInputElement ? websiteField.value.trim() : "";

    if (email === "") {
      errors.email = "Vul je e-mailadres in.";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/.test(email)) {
      errors.email = "Vul een geldig e-mailadres in, bijvoorbeeld naam@bedrijf.nl.";
    }

    if (website === "") {
      errors.website = "Vul de website van je bedrijf in.";
    } else {
      const host = website.replace(/^https?:\/\//i, "").split(/[/?#]/)[0].replace(/:\d+$/, "");
      if (!/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/i.test(host)) {
        errors.website = "Vul een geldige website in, bijvoorbeeld jouwbedrijf.nl.";
      } else if (!/\.(nl|be|eu|com)$/i.test(host)) {
        errors.website = "Ik scan websites die eindigen op .nl, .be, .eu of .com.";
      }
    }

    if (!(privacyField instanceof HTMLInputElement) || !privacyField.checked) {
      errors.privacy = "Vink aan dat je akkoord gaat, anders kan ik de scan niet starten.";
    }

    return errors;
  };

  scanForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    clearScanErrors();
    scanStatus.hidden = true;
    scanStatus.classList.remove("is-error", "is-success");

    const localErrors = validateScanForm();
    if (Object.keys(localErrors).length > 0) {
      showScanError("Controleer de gemarkeerde velden en probeer het opnieuw.");
      applyScanFieldErrors(localErrors);
      return;
    }

    const submitButton = scanForm.querySelector('button[type="submit"]');
    if (submitButton instanceof HTMLButtonElement) {
      submitButton.disabled = true;
    }

    try {
      const response = await fetch("/ai-scan.php", {
        method: "POST",
        credentials: "same-origin",
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
        body: await buildScanFormData(),
      });

      const payload = await response.json().catch(() => null);

      if (payload?.ok) {
        showScanSuccess(payload.message);
        return;
      }

      if (payload?.errors && Object.keys(payload.errors).length > 0) {
        Object.entries(payload.values ?? {}).forEach(([name, value]) => {
          const field = scanForm.elements.namedItem(name);

          if (
            field instanceof HTMLInputElement
            && typeof value === "string"
            && field.type !== "checkbox"
          ) {
            field.value = value;
          }
        });

        showScanError(payload.message || scanMessages.invalid);
        applyScanFieldErrors(payload.errors);
        return;
      }

      const status = payload?.code ?? payload?.status;
      if (status === "rate_limited") {
        const wait = scanWaitPhrase(Number(payload?.retry_after));
        showScanError(
          payload?.busy
            ? `Het is nu even druk. Probeer het ${wait} opnieuw.`
            : `Je hebt het formulier een paar keer achter elkaar verstuurd. Probeer het ${wait} opnieuw.`
        );
        return;
      }
      showScanError(
        (status && scanMessages[status])
          || payload?.message
          || scanMessages.error
      );
    } catch {
      showScanError(scanMessages.error);
    } finally {
      if (submitButton instanceof HTMLButtonElement) {
        submitButton.disabled = false;
      }
    }
  });
}
