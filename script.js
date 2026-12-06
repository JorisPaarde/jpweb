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

if (contactStatus) {
  const contactResult = new URLSearchParams(window.location.search).get("contact");
  const contactForm = contactStatus.closest(".contact-form");
  const isInstallatieVoorbeeld = contactForm instanceof HTMLFormElement
    && contactForm.dataset.form === "installatie-voorbeeld";
  const messages = {
    invalid: "Controleer de ingevulde gegevens en probeer het opnieuw.",
    wait: "Wacht even voordat je het formulier opnieuw verstuurt.",
    error: "Verzenden is niet gelukt. Mail je vraag naar info@jpwebcreation.nl.",
  };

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

  if (contactForm instanceof HTMLFormElement && isInstallatieVoorbeeld) {
    contactForm.addEventListener("change", (event) => {
      if (!(event.target instanceof HTMLInputElement)) {
        return;
      }

      if (event.target.name === "has_website" || event.target.name === "delivery_method") {
        syncInstallatieFormUi();
      }
    });
    syncInstallatieFormUi();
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
        if (name === "services" && Array.isArray(value)) {
          value.forEach((service) => {
            const checkbox = contactForm.querySelector(
              `input[name="services[]"][value="${CSS.escape(String(service))}"]`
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
    } catch {
      // De algemene foutmelding blijft zichtbaar als herstel niet beschikbaar is.
    }
  };

  if (contactResult === "success") {
    contactStatus.innerHTML = isInstallatieVoorbeeld
      ? `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Voorbeeld aangevraagd</span>
      <strong>Bedankt, ik heb je aanvraag ontvangen.</strong>
      <span>Ik controleer eerst of ik in jouw regio, waar in Nederland ook, al voor een concurrent werk. Daarna maak ik een werkende voorbeeld-homepage en stuur ik je de link binnen één werkdag, per e-mail of WhatsApp. Wil je iets laten weten? Bel of app me op 06 21 22 88 84.</span>
    `
      : `
      <span class="form-status-icon" aria-hidden="true">✓</span>
      <span class="form-status-kicker">Bericht verzonden</span>
      <strong>Bedankt, ik heb je bericht ontvangen.</strong>
      <span>Ik reageer binnen één werkdag. Je hoeft niets meer te doen.</span>
    `;
    contactStatus.classList.add("is-success");
    contactStatus.setAttribute("tabindex", "-1");
    contactStatus.hidden = false;
    contactForm?.classList.add("has-success");

    window.requestAnimationFrame(() => {
      const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

      contactStatus.scrollIntoView({
        block: "center",
        behavior: reduceMotion ? "auto" : "smooth",
      });
      contactStatus.focus({ preventScroll: true });
    });
  } else if (contactResult && messages[contactResult]) {
    contactStatus.textContent = messages[contactResult];
    contactStatus.classList.add("is-error");
    contactStatus.hidden = false;

    window.requestAnimationFrame(() => {
      contactStatus.scrollIntoView({
        block: "center",
        behavior: reduceMotionQuery.matches ? "auto" : "smooth",
      });
    });

    if (contactResult === "invalid") {
      void restoreContactState();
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
