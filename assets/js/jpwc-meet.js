/* Cookieloze first-party meting: geen cookies, geen storage, geen IP, geen PII. */
(function () {
  'use strict';
  if (location.protocol !== 'https:' || location.hostname !== 'jpwebcreation.nl') return;

  var script = document.currentScript;
  var pagina = script && script.getAttribute('data-pagina');
  if (pagina !== 'profielbeheer' && pagina !== 'profielcheck') return;

  var URL_MEET = 'https://weekboard.jpwebcreation.nl/meet';
  var params = new URLSearchParams(location.search);

  function schoon(waarde) {
    return String(waarde || '').toLowerCase().replace(/[^a-z0-9_.-]/g, '').slice(0, 60);
  }

  function bronCategorie() {
    var host = '';
    try { host = new URL(document.referrer).hostname.toLowerCase(); } catch (e) {}
    if (!host) return 'direct';
    if (/(^|\.)(facebook|fb)\.com$|(^|\.)fb\.me$/.test(host)) return 'facebook';
    if (/(^|\.)linkedin\.com$|(^|\.)lnkd\.in$/.test(host)) return 'linkedin';
    if (/(^|\.)google\.[a-z.]+$/.test(host)) return 'google';
    if (host === 'jpwebcreation.nl' || /\.jpwebcreation\.nl$/.test(host)) return 'direct';
    return 'overig';
  }

  var bron = schoon(params.get('utm_source')) || bronCategorie();
  var medium = schoon(params.get('utm_medium'));
  var campagne = schoon(params.get('utm_campaign'));

  function stuur(event) {
    var payload = {
      event: event,
      pagina: pagina,
      utm_source: bron,
      utm_medium: medium,
      utm_campaign: campagne
    };
    var body = JSON.stringify(payload);
    try {
      if (navigator.sendBeacon &&
          navigator.sendBeacon(URL_MEET, new Blob([body], { type: 'text/plain;charset=UTF-8' }))) {
        return;
      }
    } catch (e) {}
    try {
      fetch(URL_MEET, {
        method: 'POST',
        mode: 'cors',
        credentials: 'omit',
        keepalive: true,
        headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
        body: body
      }).catch(function () {});
    } catch (e) {}
  }

  var ontvangen = params.get('status') === 'ontvangen';
  stuur(ontvangen ? 'formulier_verzonden' : 'bezoek');
  if (ontvangen) return;

  document.addEventListener('click', function (e) {
    var el = e.target instanceof Element ? e.target.closest('a.button, button.primary, [data-meet-cta]') : null;
    if (!el) return;
    if (el.matches('button[type="submit"], input[type="submit"]')) return;
    stuur('aanvraag_klik');
  });
})();
