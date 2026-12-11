(function () {
  "use strict";

  var points = {
    "0-0": {
      rank: 14,
      place: "Noordwest Heemstede",
      rivals: [
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" }
      ]
    },
    "0-1": {
      rank: 9,
      place: "Noord Heemstede",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" }
      ]
    },
    "0-2": {
      rank: 7,
      place: "Noord-centrum",
      rivals: [
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" }
      ]
    },
    "0-3": {
      rank: 11,
      place: "Noordoost Heemstede",
      rivals: [
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" }
      ]
    },
    "0-4": {
      rank: 16,
      place: "Rand noordoost",
      rivals: [
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "1-0": {
      rank: 8,
      place: "West Heemstede",
      rivals: [
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" }
      ]
    },
    "1-1": {
      rank: 4,
      place: "Dichtbij centrum",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" }
      ]
    },
    "1-2": {
      rank: 3,
      place: "Net boven jouw adres",
      rivals: [
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "1-3": {
      rank: 5,
      place: "Oostelijk centrum",
      rivals: [
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "1-4": {
      rank: 12,
      place: "Oost Heemstede",
      rivals: [
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" }
      ]
    },
    "2-0": {
      rank: 6,
      place: "West-centrum",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" }
      ]
    },
    "2-1": {
      rank: 2,
      place: "Naast jouw adres",
      rivals: [
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" }
      ]
    },
    "2-2": {
      rank: null,
      place: "Jouw adres",
      center: true,
      rivals: []
    },
    "2-3": {
      rank: 2,
      place: "Naast jouw adres",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "2-4": {
      rank: 10,
      place: "Oostelijk rand",
      rivals: [
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" }
      ]
    },
    "3-0": {
      rank: 9,
      place: "Zuidwest Heemstede",
      rivals: [
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "3-1": {
      rank: 4,
      place: "Zuidelijk centrum",
      rivals: [
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" }
      ]
    },
    "3-2": {
      rank: 3,
      place: "Net onder jouw adres",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" }
      ]
    },
    "3-3": {
      rank: 5,
      place: "Zuidoost centrum",
      rivals: [
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" }
      ]
    },
    "3-4": {
      rank: 13,
      place: "Zuidoost Heemstede",
      rivals: [
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" }
      ]
    },
    "4-0": {
      rank: 17,
      place: "Rand zuidwest",
      rivals: [
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" }
      ]
    },
    "4-1": {
      rank: 11,
      place: "Zuid Heemstede",
      rivals: [
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Schilderwerk Kennemerland", reviews: 31, rating: "4,8" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" }
      ]
    },
    "4-2": {
      rank: 8,
      place: "Zuid-centrum",
      rivals: [
        { name: "Atelier de Kwast", reviews: 41, rating: "4,8" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" }
      ]
    },
    "4-3": {
      rank: 15,
      place: "Zuidelijk oost",
      rivals: [
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" },
        { name: "Schildersbedrijf Noord", reviews: 54, rating: "4,9" }
      ]
    },
    "4-4": {
      rank: 18,
      place: "Rand zuidoost",
      rivals: [
        { name: "Lak & Lijn Heemstede", reviews: 19, rating: "4,6" },
        { name: "Pensel & Muur", reviews: 27, rating: "4,7" },
        { name: "Voorbeeldschilder Zuid", reviews: 22, rating: "4,7" }
      ]
    }
  };

  function rankClass(rank) {
    if (rank == null) return "is-center";
    if (rank <= 3) return "is-good";
    if (rank <= 10) return "is-mid";
    return "is-low";
  }

  function rankLabel(rank) {
    if (rank == null) return "Jouw adres";
    return "Plek " + rank;
  }

  function renderDetail(key) {
    var data = points[key];
    var panel = document.getElementById("map-detail");
    if (!data || !panel) return;

    var rivalsHtml;
    if (data.center) {
      rivalsHtml =
        "<p class=\"gbp-map-detail-note\">Dit is het middelpunt van het voorbeeld: het adres van Voorbeeldschilder in Heemstede. Klik op een gekleurd bolletje om te zien wie daar hoger staat.</p>";
    } else if (!data.rivals.length) {
      rivalsHtml = "<p class=\"gbp-map-detail-note\">Op dit meetpunt staat Voorbeeldschilder bovenaan in dit voorbeeld.</p>";
    } else {
      rivalsHtml =
        "<p class=\"gbp-map-detail-lead\">Op dit meetpunt staan boven Voorbeeldschilder:</p><ul class=\"gbp-map-rivals\">" +
        data.rivals
          .map(function (r) {
            return (
              "<li><strong>" +
              r.name +
              "</strong> — " +
              r.reviews +
              " reviews (" +
              r.rating +
              ")</li>"
            );
          })
          .join("") +
        "</ul><p class=\"gbp-map-detail-note\">Alle namen hierboven zijn verzonnen voorbeelden.</p>";
    }

    panel.innerHTML =
      "<p class=\"gbp-map-detail-kicker\">Voorbeeld · " +
      data.place +
      "</p>" +
      "<h3 class=\"gbp-map-detail-title\">" +
      rankLabel(data.rank) +
      "</h3>" +
      rivalsHtml;
  }

  function setActive(button) {
    var buttons = document.querySelectorAll("[data-map-point]");
    buttons.forEach(function (btn) {
      var active = btn === button;
      btn.classList.toggle("is-active", active);
      btn.setAttribute("aria-pressed", active ? "true" : "false");
    });
  }

  function initMap() {
    var grid = document.getElementById("gbp-map-grid");
    if (!grid) return;

    var row;
    var col;
    var frag = document.createDocumentFragment();

    for (row = 0; row < 5; row += 1) {
      for (col = 0; col < 5; col += 1) {
        var key = row + "-" + col;
        var data = points[key];
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "gbp-map-point " + rankClass(data.rank);
        btn.setAttribute("data-map-point", key);
        btn.setAttribute("aria-pressed", "false");
        btn.setAttribute(
          "aria-label",
          data.center
            ? "Jouw adres in het voorbeeld"
            : "Meetpunt " + data.place + ", " + rankLabel(data.rank)
        );

        var dot = document.createElement("span");
        dot.className = "gbp-map-dot";
        dot.setAttribute("aria-hidden", "true");
        btn.appendChild(dot);

        if (data.center) {
          var label = document.createElement("span");
          label.className = "gbp-map-center-label";
          label.textContent = "Jouw adres";
          btn.appendChild(label);
        }

        frag.appendChild(btn);
      }
    }

    grid.appendChild(frag);

    grid.addEventListener("click", function (event) {
      var button = event.target.closest("[data-map-point]");
      if (!button || !grid.contains(button)) return;
      setActive(button);
      renderDetail(button.getAttribute("data-map-point"));
    });

    var first = grid.querySelector('[data-map-point="1-2"]') || grid.querySelector("[data-map-point]");
    if (first) {
      setActive(first);
      renderDetail(first.getAttribute("data-map-point"));
    }
  }

  function initCopyLink() {
    var button = document.querySelector("[data-copy-review-link]");
    var input = document.getElementById("review-link-example");
    var status = document.getElementById("review-link-status");
    if (!button || !input) return;

    button.addEventListener("click", function () {
      var value = input.value;
      var done = function () {
        if (status) {
          status.hidden = false;
          status.textContent = "Voorbeeldlink gekopieerd.";
        }
        button.focus();
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(value).then(done).catch(function () {
          input.select();
          document.execCommand("copy");
          done();
        });
      } else {
        input.select();
        document.execCommand("copy");
        done();
      }
    });
  }

  function initFloatingCta() {
    var bar = document.querySelector(".gbp-float-cta");
    if (!bar) return;

    var heroCta = document.querySelector(".ai-hero-actions .button.primary");
    var syncHeight = function () {
      var h = Math.ceil(bar.getBoundingClientRect().height);
      document.documentElement.style.setProperty("--gbp-float-h", Math.max(h, 64) + "px");
    };

    var setVisible = function (visible) {
      bar.classList.toggle("is-visible", !!visible);
      bar.setAttribute("aria-hidden", visible ? "false" : "true");
    };

    setVisible(false);
    syncHeight();
    window.addEventListener("resize", syncHeight);
    if (typeof ResizeObserver !== "undefined") {
      new ResizeObserver(syncHeight).observe(bar);
    }

    if (!heroCta || typeof IntersectionObserver === "undefined") {
      setVisible(true);
      return;
    }

    var observer = new IntersectionObserver(
      function (entries) {
        var entry = entries[0];
        setVisible(!(entry && entry.isIntersecting));
      },
      { threshold: 0, rootMargin: "0px" }
    );
    observer.observe(heroCta);
  }

  document.addEventListener("DOMContentLoaded", function () {
    initMap();
    initCopyLink();
    initFloatingCta();
  });
})();
