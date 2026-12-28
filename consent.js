/* Cookiekeuze (Consent Mode v2) en conversie-events voor Google Tag Manager.
   De standaardkeuze (alles geweigerd) en het terugzetten van een eerdere keuze
   staan inline in de <head>, vóór het GTM-fragment. Dit bestand toont de banner,
   bewaart de keuze en duwt alleen echte acties naar de dataLayer. */
(function () {
  "use strict";

  var STORAGE_KEY = "jpwc_consent";
  var MAX_AGE_MS = 365 * 24 * 60 * 60 * 1000;
  var UTM_KEYS = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"];
  var SCHILDERS_UTM_STORAGE = "jpwc_schilders_utm";
  var CLAIM_MAX_ATTEMPTS = 4;

  window.dataLayer = window.dataLayer || [];
  var gtag = window.gtag || function () { window.dataLayer.push(arguments); };

  function readChoice() {
    try {
      var c = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || "null");
      if (c && c.v === 1 && Date.now() - c.ts < MAX_AGE_MS) {
        return c;
      }
    } catch (e) {}
    return null;
  }

  function hasMeasurementConsent(choice) {
    return !!(choice && (choice.analytics || choice.ads));
  }

  function consentState(choice) {
    var ads = choice.ads ? "granted" : "denied";
    return {
      analytics_storage: choice.analytics ? "granted" : "denied",
      ad_storage: ads,
      ad_user_data: ads,
      ad_personalization: ads
    };
  }

  /* Ingelogde en app-pagina's zetten data-no-conversion-events op <html>: daar alleen de cookiekeuze. */
  var conversionEvents = !document.documentElement.hasAttribute("data-no-conversion-events");

  /* Uitgestelde conversie: bewijs van /contact.php?action=conversion, nog geen toestemming. */
  var pendingConversion = null;
  var conversionFiredIds = {};
  var conversionCompleteSent = {};
  var claimInFlight = false;
  var claimRetryTimer = null;

  function conversionDedupeKey(claimId) {
    return "jpwc_contact_success:" + claimId;
  }

  function alreadyFired(claimId) {
    if (!claimId) {
      return false;
    }
    if (conversionFiredIds[claimId]) {
      return true;
    }
    try {
      return window.sessionStorage.getItem(conversionDedupeKey(claimId)) === "1";
    } catch (e) {
      return false;
    }
  }

  function markFired(claimId) {
    if (!claimId) {
      return;
    }
    conversionFiredIds[claimId] = true;
    try {
      window.sessionStorage.setItem(conversionDedupeKey(claimId), "1");
    } catch (e) {}
  }

  function stripContactQuery() {
    try {
      var cleanContact = new URL(window.location.href);
      if (cleanContact.searchParams.has("contact")) {
        cleanContact.searchParams.delete("contact");
        window.history.replaceState(
          {},
          "",
          cleanContact.pathname + cleanContact.search + cleanContact.hash
        );
      }
    } catch (e) {}
  }

  function completeConversionClaim(claimId) {
    if (claimId && conversionCompleteSent[claimId]) {
      return;
    }
    if (claimId) {
      conversionCompleteSent[claimId] = true;
    }
    try {
      window.fetch("/contact.php?action=conversion&complete=1", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
        cache: "no-store"
      }).catch(function () {});
    } catch (e) {}
  }

  function utmFromLocation() {
    var out = {};
    try {
      var params = new URLSearchParams(window.location.search);
      for (var i = 0; i < UTM_KEYS.length; i++) {
        var key = UTM_KEYS[i];
        var value = params.get(key);
        if (typeof value === "string" && value.trim() !== "") {
          out[key] = value.trim().slice(0, 120);
        }
      }
    } catch (e) {}
    return out;
  }

  function utmFromSchildersSession() {
    var out = {};
    if (!hasMeasurementConsent(readChoice())) {
      return out;
    }
    try {
      var raw = window.sessionStorage.getItem(SCHILDERS_UTM_STORAGE);
      if (!raw) {
        return out;
      }
      var parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== "object") {
        return out;
      }
      for (var i = 0; i < UTM_KEYS.length; i++) {
        var key = UTM_KEYS[i];
        if (typeof parsed[key] === "string" && parsed[key].trim() !== "") {
          out[key] = parsed[key].trim().slice(0, 120);
        }
      }
    } catch (e) {}
    return out;
  }

  function utmFromPayload(payload) {
    var out = {};
    if (!payload || typeof payload !== "object") {
      return out;
    }
    for (var i = 0; i < UTM_KEYS.length; i++) {
      var key = UTM_KEYS[i];
      if (typeof payload[key] === "string" && payload[key].trim() !== "") {
        out[key] = payload[key].trim().slice(0, 120);
      }
    }
    return out;
  }

  function mergeUtm() {
    var sources = [];
    for (var i = 0; i < arguments.length; i++) {
      sources.push(arguments[i]);
    }
    var out = {};
    for (var s = 0; s < sources.length; s++) {
      var bag = sources[s] || {};
      for (var i = 0; i < UTM_KEYS.length; i++) {
        var key = UTM_KEYS[i];
        if (!out[key] && bag[key]) {
          out[key] = bag[key];
        }
      }
    }
    return out;
  }

  function rememberSchildersUtm(utm) {
    if (!hasMeasurementConsent(readChoice()) || !utm) {
      return;
    }
    var hasAny = false;
    for (var i = 0; i < UTM_KEYS.length; i++) {
      if (utm[UTM_KEYS[i]]) {
        hasAny = true;
        break;
      }
    }
    if (!hasAny) {
      return;
    }
    try {
      window.sessionStorage.setItem(SCHILDERS_UTM_STORAGE, JSON.stringify(utm));
    } catch (e) {}
  }

  /* URG6-2: schilders-UTM-sleutel wissen bij weigeren/opslaan zonder meten én zonder ads.
     Alleen-meten of alleen-ads behoudt de sleutel. Key wordt alleen op /schilders/ gezet. */
  function clearSchildersUtmStorage() {
    try {
      window.sessionStorage.removeItem(SCHILDERS_UTM_STORAGE);
    } catch (e) {}
  }

  function pushContactSuccess(payload) {
    if (!conversionEvents) {
      return false;
    }
    var claimId = payload && payload.id ? String(payload.id) : "";
    if (!claimId) {
      return false;
    }
    if (alreadyFired(claimId)) {
      completeConversionClaim(claimId);
      return false;
    }
    markFired(claimId);

    var formPage = payload.form_page || window.location.pathname;
    var event = {
      event: "contact_form_success",
      form_page: formPage
    };
    if (payload.pijnpunt) {
      event.pijnpunt = payload.pijnpunt;
    }

    var utm = mergeUtm(utmFromPayload(payload), utmFromLocation(), utmFromSchildersSession());
    for (var i = 0; i < UTM_KEYS.length; i++) {
      var key = UTM_KEYS[i];
      if (utm[key]) {
        event[key] = utm[key];
      }
    }
    rememberSchildersUtm(utm);

    window.dataLayer.push(event);
    completeConversionClaim(claimId);
    return true;
  }

  function tryFirePending() {
    if (!pendingConversion) {
      return;
    }
    if (!hasMeasurementConsent(readChoice())) {
      return;
    }
    pushContactSuccess(pendingConversion);
    pendingConversion = null;
    stripContactQuery();
  }

  function abandonPendingConversion() {
    if (!pendingConversion && new URLSearchParams(window.location.search).get("contact") !== "success") {
      return;
    }
    var claimId = pendingConversion && pendingConversion.id ? String(pendingConversion.id) : "";
    pendingConversion = null;
    completeConversionClaim(claimId);
    stripContactQuery();
  }

  function saveChoice(analytics, ads) {
    var choice = { v: 1, analytics: !!analytics, ads: !!ads, ts: Date.now() };
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(choice));
    } catch (e) {}
    gtag("consent", "update", consentState(choice));
    window.dataLayer.push({
      event: "consent_update",
      consent_analytics: choice.analytics ? "granted" : "denied",
      consent_ads: choice.ads ? "granted" : "denied"
    });
    try {
      window.dispatchEvent(new CustomEvent("jpwc:consent", { detail: choice }));
    } catch (e) {}
    if (choice.analytics || choice.ads) {
      loadMaps();
      tryFirePending();
    } else {
      clearSchildersUtmStorage();
      abandonPendingConversion();
    }
    return choice;
  }

  /* Google Maps (contactpagina): de iframe komt pas na een klik op "Kaart tonen"
     of zodra meten of advertenties zijn toegestaan. */
  function loadMap(holder) {
    if (holder.querySelector("iframe")) {
      return;
    }
    var frame = document.createElement("iframe");
    frame.className = "contact-map-frame";
    frame.title = holder.getAttribute("data-map-title") || "Kaart";
    frame.src = holder.getAttribute("data-map-src");
    frame.loading = "lazy";
    frame.referrerPolicy = "no-referrer-when-downgrade";
    frame.allowFullscreen = true;
    holder.replaceChildren(frame);
  }

  function loadMaps() {
    var holders = document.querySelectorAll("[data-map-src]");
    for (var i = 0; i < holders.length; i++) {
      loadMap(holders[i]);
    }
  }

  document.addEventListener("click", function (event) {
    var button = event.target instanceof Element ? event.target.closest("[data-map-load]") : null;
    var holder = button ? button.closest("[data-map-src]") : null;
    if (holder) {
      loadMap(holder);
    }
  });

  var stored = readChoice();
  if (stored && (stored.analytics || stored.ads)) {
    loadMaps();
  }

  function scheduleClaimRetry(delayMs) {
    if (claimRetryTimer) {
      return;
    }
    claimRetryTimer = window.setTimeout(function () {
      claimRetryTimer = null;
      claimAndMaybeFire(0);
    }, delayMs);
  }

  function fetchConversionClaim(attempt) {
    return window.fetch("/contact.php?action=conversion", {
      credentials: "same-origin",
      headers: { Accept: "application/json" },
      cache: "no-store"
    }).then(function (response) {
      if (response.ok) {
        return response.json();
      }
      // 5xx / netwerkachtige serverfout: claim behouden, opnieuw proberen.
      if (response.status >= 500) {
        var err = new Error("conversion claim retryable");
        err.retryable = true;
        throw err;
      }
      // Andere HTTP-fout zonder bruikbare JSON: geen conversie forceren.
      return { ok: false };
    }, function () {
      var err = new Error("conversion claim network");
      err.retryable = true;
      throw err;
    }).catch(function (err) {
      if (err && err.retryable && attempt + 1 < CLAIM_MAX_ATTEMPTS) {
        return new Promise(function (resolve, reject) {
          window.setTimeout(function () {
            fetchConversionClaim(attempt + 1).then(resolve, reject);
          }, 350 * Math.pow(2, attempt));
        });
      }
      throw err;
    });
  }

  /* Conversie: alleen na een geslaagde verzending via /contact.php (303 naar ?contact=success)
     én een one-time sessiebewijs (action=conversion). Honeypot → ?contact=received telt niet.
     Meten of advertenties: één event per claim-id. Uitgestelde toestemming op de bevestigingspagina mag nog. */
  function claimAndMaybeFire(attempt) {
    if (!conversionEvents) {
      return;
    }
    if (new URLSearchParams(window.location.search).get("contact") !== "success") {
      return;
    }
    if (claimInFlight) {
      return;
    }
    if (pendingConversion) {
      return;
    }

    var path = window.location.pathname;
    claimInFlight = true;

    fetchConversionClaim(attempt || 0).then(function (data) {
      claimInFlight = false;
      if (!data || data.ok !== true || data.form_page !== path || !data.id) {
        // Geldig antwoord zonder claim: geen conversie (directe success-URL of al afgerond).
        stripContactQuery();
        return;
      }

      var payload = {
        id: String(data.id),
        form_page: data.form_page
      };
      if (typeof data.pijnpunt === "string" && data.pijnpunt !== "") {
        payload.pijnpunt = data.pijnpunt;
      } else if (document.body && document.body.dataset && document.body.dataset.pijnpunt) {
        payload.pijnpunt = document.body.dataset.pijnpunt;
      }
      var claimUtm = utmFromPayload(data);
      for (var i = 0; i < UTM_KEYS.length; i++) {
        var key = UTM_KEYS[i];
        if (claimUtm[key]) {
          payload[key] = claimUtm[key];
        }
      }

      if (alreadyFired(payload.id)) {
        completeConversionClaim(payload.id);
        stripContactQuery();
        return;
      }

      if (hasMeasurementConsent(readChoice())) {
        pushContactSuccess(payload);
        stripContactQuery();
        return;
      }

      // Bewijs bewaren tot toestemming of weigering; URL blijft staan als zichtbaar bewijs.
      pendingConversion = payload;
    }).catch(function () {
      claimInFlight = false;
      // Technische fout: claim op de server blijft staan; later opnieuw (visibility / timeout).
      scheduleClaimRetry(4000);
    });
  }

  claimAndMaybeFire(0);

  document.addEventListener("visibilitychange", function () {
    if (document.visibilityState === "visible") {
      claimAndMaybeFire(0);
    }
  });

  /* Conversie: klik op een tel:-link. Het bellen zelf gaat gewoon door. */
  document.addEventListener("click", function (event) {
    var link = conversionEvents && event.target instanceof Element ? event.target.closest('a[href^="tel:"]') : null;
    if (link) {
      window.dataLayer.push({ event: "phone_click", link_url: link.getAttribute("href") });
    }
  }, true);

  var banner = null;

  function buildBanner() {
    var el = document.createElement("section");
    el.className = "cookie-banner";
    el.setAttribute("aria-label", "Cookie-instellingen");
    // UX-7 restpunt: op schilderspagina's Meten/Advertenties eerst, Noodzakelijk eronder.
    var schildersPage = document.body.classList.contains("landing-schilders");
    var optionNoodzakelijk =
      '<label class="cookie-option"><input type="checkbox" checked disabled>' +
        '<span><strong>Noodzakelijk</strong> Onthoudt je keuze en laat de site werken. Staat altijd aan.</span></label>';
    var optionMeten =
      '<label class="cookie-option"><input type="checkbox" name="analytics">' +
        '<span><strong>Meten</strong> Ik zie welke pagina\'s bezocht worden en waar bezoekers afhaken (Google Analytics).</span></label>';
    var optionAds =
      '<label class="cookie-option"><input type="checkbox" name="ads">' +
        '<span><strong>Advertenties</strong> Google Ads en Meta (Facebook/Instagram) mogen meten of iemand na een advertentie contact opneemt en advertenties daarop afstemmen.</span></label>';
    var optionsHtml = schildersPage
      ? (optionMeten + optionAds + optionNoodzakelijk)
      : (optionNoodzakelijk + optionMeten + optionAds);
    el.innerHTML =
      '<div class="cookie-banner-body">' +
        '<p class="cookie-banner-text">Mag ik meten hoe je deze site gebruikt en mijn advertenties daarop afstemmen? ' +
        'Noodzakelijke cookies staan altijd aan. Meer in de <a href="/privacyverklaring/#cookies">privacyverklaring</a>.</p>' +
        '<div class="cookie-banner-options" hidden>' +
          optionsHtml +
        '</div>' +
      '</div>' +
      // Hint buiten de scrollende body, vast boven de knoppen — anders verdwijnt
      // hij mee in de snap-max-height.
      (schildersPage
        ? '<p class="cookie-banner-more-hint" hidden>Scroll voor meer keuzes</p>'
        : '') +
      '<div class="cookie-banner-actions">' +
        '<button type="button" class="cookie-button" data-consent="accept">Akkoord</button>' +
        '<button type="button" class="cookie-button" data-consent="reject">Weigeren</button>' +
        '<button type="button" class="cookie-button cookie-button-save" data-consent="save" hidden>Keuze opslaan</button>' +
        '<button type="button" class="cookie-link" data-consent="customize" aria-expanded="false">Zelf kiezen</button>' +
      '</div>';

    el.addEventListener("click", function (event) {
      var button = event.target instanceof Element ? event.target.closest("[data-consent]") : null;
      if (!button) {
        return;
      }
      var action = button.getAttribute("data-consent");
      if (action === "accept") {
        saveChoice(true, true);
        hideBanner();
      } else if (action === "reject") {
        saveChoice(false, false);
        hideBanner();
      } else if (action === "save") {
        saveChoice(el.querySelector('input[name="analytics"]').checked, el.querySelector('input[name="ads"]').checked);
        hideBanner();
      } else if (action === "customize") {
        showOptions(true);
        // Na Enter/klik op «Zelf kiezen» verdwijnt die knop; focus naar eerste keuze.
        if (schildersPage) {
          var analytics = el.querySelector('input[name="analytics"]');
          if (analytics) {
            analytics.focus();
          }
        }
      }
    });
    document.body.appendChild(el);
    return el;
  }

  function clearSchildersBannerSnap() {
    if (!banner) {
      return;
    }
    var body = banner.querySelector(".cookie-banner-body");
    if (body) {
      body.style.maxHeight = "";
    }
  }

  /**
   * UX-7: voorkom dat de vaste knoppenrij een optieregel midden doorsnijdt.
   * Zet de bodyhoogte op de onderkant van de laatste volledig zichtbare optie
   * (knip tussen twee opties). Rest blijft bereikbaar via scroll in de body.
   * Bij overflow: knip schoon tussen twee opties (geen midden-door-tekst) en
   * zet has-more-below voor de fade-scrollhint.
   */
  function updateSchildersBannerScrollHint() {
    if (!banner || !document.body.classList.contains("landing-schilders")) {
      return;
    }
    var body = banner.querySelector(".cookie-banner-body");
    if (!body) {
      return;
    }
    var moreBelow = body.scrollHeight > body.clientHeight + 1
      && body.scrollTop + body.clientHeight < body.scrollHeight - 2;
    body.classList.toggle("has-more-below", moreBelow);
    banner.classList.toggle("has-more-below", moreBelow);
    var hint = banner.querySelector(".cookie-banner-more-hint");
    if (hint) {
      hint.hidden = !moreBelow;
    }
  }

  function snapSchildersBannerBody() {
    if (!banner || banner.hidden || !banner.classList.contains("is-expanded")) {
      return;
    }
    if (!document.body.classList.contains("landing-schilders")) {
      return;
    }
    var body = banner.querySelector(".cookie-banner-body");
    if (!body) {
      return;
    }
    var hint = banner.querySelector(".cookie-banner-more-hint");
    // Hint tijdelijk weg: anders steelt hij hoogte en knipt de laatste volle optie.
    if (hint) {
      hint.hidden = true;
    }
    body.classList.remove("has-more-below");
    banner.classList.remove("has-more-below");
    body.style.maxHeight = "";
    void body.offsetHeight;
    var available = body.clientHeight;
    if (body.scrollHeight <= available + 1) {
      var doneHint = banner.querySelector(".cookie-banner-more-hint");
      if (doneHint) {
        doneHint.hidden = true;
      }
      return;
    }
    // Reserveer hint-hoogte zodat de onderrand op een hele optie blijft
    // nadat «Scroll voor meer keuzes» zichtbaar wordt.
    var hintReserve = 0;
    if (hint) {
      hint.hidden = false;
      banner.classList.add("has-more-below");
      hintReserve = Math.ceil(hint.getBoundingClientRect().height);
      hint.hidden = true;
      banner.classList.remove("has-more-below");
      void body.offsetHeight;
      available = body.clientHeight;
    }
    var fitBudget = available - hintReserve;
    if (fitBudget < 8) {
      fitBudget = available;
    }
    var options = body.querySelectorAll(".cookie-option");
    if (!options.length) {
      updateSchildersBannerScrollHint();
      return;
    }
    var bodyTop = body.getBoundingClientRect().top;
    var lastFullBottom = 0;
    var i;
    for (i = 0; i < options.length; i++) {
      var rect = options[i].getBoundingClientRect();
      var top = rect.top - bodyTop + body.scrollTop;
      var bottom = top + rect.height;
      // +1 px tolerantie: subpixels (bijv. 183.875 vs fitBudget 183) mogen
      // een hele optie niet laten afkappen.
      if (bottom <= fitBudget + 1) {
        lastFullBottom = bottom;
      } else if (top < fitBudget - 1) {
        // Knip schoon tussen opties (geen midden-door-tekst). Hint + scrollbar
        // maken duidelijk dat er meer is — geen onzichtbare fade in lege ruimte.
        var snapTo = lastFullBottom > 0 ? lastFullBottom : top;
        if (snapTo > 8) {
          body.style.maxHeight = Math.ceil(Math.min(fitBudget + 1, snapTo)) + "px";
        }
        updateSchildersBannerScrollHint();
        return;
      } else {
        break;
      }
    }
    updateSchildersBannerScrollHint();
  }

  function scheduleSchildersBannerSnap() {
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(snapSchildersBannerBody);
    });
  }

  function showOptions(open) {
    banner.querySelector(".cookie-banner-options").hidden = !open;
    banner.querySelector('[data-consent="save"]').hidden = !open;
    var customize = banner.querySelector('[data-consent="customize"]');
    customize.hidden = open;
    customize.setAttribute("aria-expanded", String(open));
    banner.classList.toggle("is-expanded", open);
    if (document.body.classList.contains("landing-schilders")) {
      var text = banner.querySelector(".cookie-banner-text");
      if (text) {
        text.innerHTML = open
          ? 'Kies wat ik mag meten. Meer in de <a href="/privacyverklaring/#cookies">privacyverklaring</a>.'
          : 'Mag ik meten hoe je deze site gebruikt en mijn advertenties daarop afstemmen? '
            + 'Noodzakelijke cookies staan altijd aan. Meer in de <a href="/privacyverklaring/#cookies">privacyverklaring</a>.';
      }
      if (open) {
        scheduleSchildersBannerSnap();
        var bodyEl = banner.querySelector(".cookie-banner-body");
        if (bodyEl && !bodyEl.dataset.scrollHintBound) {
          bodyEl.dataset.scrollHintBound = "1";
          bodyEl.addEventListener("scroll", updateSchildersBannerScrollHint, { passive: true });
        }
      } else {
        clearSchildersBannerSnap();
        var closedBody = banner.querySelector(".cookie-banner-body");
        if (closedBody) {
          closedBody.classList.remove("has-more-below");
        }
        banner.classList.remove("has-more-below");
        var closedHint = banner.querySelector(".cookie-banner-more-hint");
        if (closedHint) {
          closedHint.hidden = true;
        }
      }
    }
  }

  window.addEventListener("resize", function () {
    if (banner && !banner.hidden && banner.classList.contains("is-expanded")) {
      scheduleSchildersBannerSnap();
    }
  });

  function showBanner(withOptions) {
    if (!banner) {
      banner = buildBanner();
    }
    var current = readChoice();
    banner.querySelector('input[name="analytics"]').checked = !!(current && current.analytics);
    banner.querySelector('input[name="ads"]').checked = !!(current && current.ads);
    showOptions(!!withOptions);
    banner.hidden = false;
    if (withOptions) {
      banner.querySelector('input[name="analytics"]').focus();
    }
  }

  function hideBanner() {
    if (banner) {
      banner.hidden = true;
    }
  }

  document.addEventListener("click", function (event) {
    var trigger = event.target instanceof Element ? event.target.closest("[data-cookie-settings]") : null;
    if (trigger) {
      event.preventDefault();
      showBanner(true);
    }
  });

  if (!readChoice()) {
    showBanner(false);
  }
})();
