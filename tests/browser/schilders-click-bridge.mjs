/**
 * Browser-tests: schilders click-ID via jpwc_demo_* alleen mét advertentietoestemming.
 * Zichtbaar gedrag: formuliervelden, opslag, demolinks. Geen testhaak, geen echte ads/mail.
 *
 * Run: node tests/browser/schilders-click-bridge.mjs
 */

import { createServer } from "node:http";
import { readFile } from "node:fs/promises";
import { spawn } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, "../..");
const PORT = 4177;
const BASE = `http://127.0.0.1:${PORT}`;
const PAGE = "/schilders/voor-niets-rijden/";
const GCLID_A = "Cj0KCQjw_browser_gclid_A";
const GCLID_B = "Cj0KCQjw_browser_gclid_B";

const MIME = {
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".svg": "image/svg+xml",
  ".webp": "image/webp",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".ico": "image/x-icon",
  ".woff2": "font/woff2",
};

function contentType(filePath) {
  return MIME[path.extname(filePath)] || "application/octet-stream";
}

async function startStaticServer() {
  const server = createServer(async (req, res) => {
    try {
      const url = new URL(req.url || "/", BASE);
      let pathname = decodeURIComponent(url.pathname);
      if (pathname.endsWith("/")) {
        pathname += "index.html";
      }
      const filePath = path.join(ROOT, pathname.replace(/^\//, ""));
      if (!filePath.startsWith(ROOT)) {
        res.writeHead(403);
        res.end("forbidden");
        return;
      }
      const body = await readFile(filePath);
      res.writeHead(200, { "Content-Type": contentType(filePath) });
      res.end(body);
    } catch {
      res.writeHead(404);
      res.end("not found");
    }
  });
  await new Promise((resolve) => server.listen(PORT, "127.0.0.1", resolve));
  return server;
}

function runCmd(command, args) {
  return new Promise((resolve, reject) => {
    const child = spawn(command, args, { stdio: "inherit", shell: false, cwd: ROOT });
    child.on("exit", (code) => {
      if (code === 0) {
        resolve();
      } else {
        reject(new Error(`${command} ${args.join(" ")} exited ${code}`));
      }
    });
  });
}

async function loadPlaywright() {
  try {
    return await import("playwright");
  } catch {
    await runCmd("npm", ["install", "--no-save", "--no-package-lock", "playwright@1.49.1"]);
    await runCmd("npx", ["playwright", "install", "chromium"]);
    return import("playwright");
  }
}

async function storageSnapshot(page) {
  return page.evaluate(() => {
    const params = new URLSearchParams(window.location.search);
    const demo = document.querySelector("[data-schilders-demo-link]");
    let demoGclid = "";
    let demoTs = "";
    let demoTarget = "";
    let demoRel = "";
    if (demo instanceof HTMLAnchorElement) {
      try {
        const u = new URL(demo.href);
        demoGclid = u.searchParams.get("jpwc_demo_gclid") || "";
        demoTs = u.searchParams.get("jpwc_demo_click_ts") || "";
      } catch {
        // negeren
      }
      demoTarget = demo.getAttribute("target") || "";
      demoRel = demo.getAttribute("rel") || "";
    }
    return {
      gclidInUrl: params.get("gclid") || "",
      demoGclidInUrl: params.get("jpwc_demo_gclid") || "",
      consentStorage: window.localStorage.getItem("jpwc_schilders_click"),
      pendingLegacy: window.localStorage.getItem("jpwc_schilders_click_pending"),
      pendingSession: window.sessionStorage.getItem("jpwc_schilders_click_pending"),
      consentChoice: window.localStorage.getItem("jpwc_consent"),
      formGclid: document.querySelector('[data-schilders-click="gclid"]')?.value || "",
      formClickTs: document.querySelector('[data-schilders-click="click_ts"]')?.value || "",
      demoHref: demo instanceof HTMLAnchorElement ? demo.href : "",
      demoGclid,
      demoTs,
      demoTarget,
      demoRel,
      hasHook: typeof window.__jpwcSchildersClick !== "undefined",
    };
  });
}

async function setConsent(page, analytics, ads) {
  await page.evaluate(({ analytics, ads }) => {
    const choice = { v: 1, analytics: !!analytics, ads: !!ads, ts: Date.now() };
    window.localStorage.setItem("jpwc_consent", JSON.stringify(choice));
    window.dispatchEvent(new CustomEvent("jpwc:consent", { detail: choice }));
  }, { analytics, ads });
}

async function blockMeasurement(contextOrPage) {
  await contextOrPage.route("**/*", async (route) => {
    const url = route.request().url();
    if (
      /googletagmanager\.com|google-analytics\.com|googletagservices\.com|doubleclick\.net|facebook\.net|facebook\.com\/tr|connect\.facebook\.net/i.test(
        url
      )
    ) {
      await route.abort();
      return;
    }
    await route.continue();
  });
}

async function freshContext(browser) {
  const context = await browser.newContext();
  await blockMeasurement(context);
  await clearSiteData(context);
  return context;
}

async function clearSiteData(context) {
  await context.clearCookies();
  const page = await context.newPage();
  await page.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
  await page.evaluate(() => {
    window.localStorage.clear();
    window.sessionStorage.clear();
  });
  await page.close();
}

function assert(cond, msg) {
  if (!cond) {
    throw new Error(msg);
  }
}

async function waitForFormGclid(page, expected, timeoutMs = 2500) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    const snap = await storageSnapshot(page);
    if (snap.formGclid === expected) {
      return snap;
    }
    await page.waitForTimeout(100);
  }
  return storageSnapshot(page);
}

async function waitForDemoGclid(page, expected, timeoutMs = 2500) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    const snap = await storageSnapshot(page);
    if (snap.demoGclid === expected) {
      return snap;
    }
    await page.waitForTimeout(100);
  }
  return storageSnapshot(page);
}

async function main() {
  const server = await startStaticServer();
  const { chromium } = await loadPlaywright();
  const browser = await chromium.launch({ headless: true });
  const results = [];

  try {
    // 1) Geen cookiekeuze → kale demolink (geen jpwc_demo_*); landings-URL blijft; geen opslag.
    {
      const context = await freshContext(browser);
      const tab = await context.newPage();
      await tab.goto(`${BASE}${PAGE}?gclid=${GCLID_A}&utm_source=google`, {
        waitUntil: "domcontentloaded",
      });
      await tab.waitForSelector("[data-schilders-demo-link]");
      const snap = await storageSnapshot(tab);
      assert(snap.hasHook === false, "1: geen __jpwcSchildersClick in productie");
      assert(snap.gclidInUrl === GCLID_A, "1: gclid blijft in landings-URL");
      assert(snap.consentStorage === null, "1: geen localStorage click vóór consent");
      assert(snap.pendingLegacy === null, "1: geen pending localStorage");
      assert(snap.pendingSession === null, "1: geen pending sessionStorage");
      assert(snap.formGclid === "", "1: formulierveld leeg zonder ads-consent");
      assert(snap.demoGclid === "", "1: demolink zonder jpwc_demo_gclid zonder toestemming");
      assert(snap.demoTs === "", "1: demolink zonder jpwc_demo_click_ts");
      assert(snap.demoTarget === "_blank", "1: target=_blank");
      assert(snap.demoRel.includes("noopener") && snap.demoRel.includes("noreferrer"), "1: noopener noreferrer");
      results.push("OK  no consent: plain demo link, URL kept, no storage");
      await context.close();
    }

    // 2) Met ads-consent → demolink krijgt params; terugkomst met bestaande toestemming (tab dicht).
    {
      const context = await freshContext(browser);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await origin.waitForSelector("[data-schilders-demo-link]");
      assert((await storageSnapshot(origin)).demoGclid === "", "2a: vóór consent geen demo-params");
      await setConsent(origin, true, true);
      const originSnap = await waitForDemoGclid(origin, GCLID_A);
      assert(originSnap.demoGclid === GCLID_A, "2b: na consent demolink met jpwc_demo_gclid");
      assert(originSnap.demoTs !== "", "2b: click_ts op demolink");
      assert(originSnap.formGclid === GCLID_A, "2b: form gevuld");
      const clickTs = originSnap.demoTs;
      await origin.close();

      const returning = await context.newPage();
      const returnUrl =
        `${BASE}${PAGE}?utm_source=google`
        + `&jpwc_demo_gclid=${encodeURIComponent(GCLID_A)}`
        + `&jpwc_demo_click_ts=${encodeURIComponent(clickTs)}`
        + `#voorstel`;
      await returning.goto(returnUrl, { waitUntil: "domcontentloaded" });
      await returning.waitForSelector("[data-schilders-demo-link]");
      // Zelfde context: jpwc_consent + click-storage al aanwezig.
      const after = await waitForFormGclid(returning, GCLID_A);
      assert(after.formGclid === GCLID_A, "2c: return met bestaande toestemming vult form");
      assert(typeof after.consentStorage === "string" && after.consentStorage.includes(GCLID_A), "2c: storage");
      assert(after.demoGclid === GCLID_A, "2c: demolink blijft parametrisch met consent");
      results.push("OK  ads consent → demo params; return with existing consent fills form");
      await context.close();
    }

    // 3) Terugkomst zonder toestemming: niets opslaan; na latere toestemming wel uit URL.
    {
      const context = await freshContext(browser);
      const clickTs = new Date().toISOString();
      const returning = await context.newPage();
      await returning.goto(
        `${BASE}${PAGE}?utm_source=google`
        + `&jpwc_demo_gclid=${encodeURIComponent(GCLID_A)}`
        + `&jpwc_demo_click_ts=${encodeURIComponent(clickTs)}`
        + `#voorstel`,
        { waitUntil: "domcontentloaded" }
      );
      await returning.waitForSelector("[data-schilders-demo-link]");
      const before = await storageSnapshot(returning);
      assert(before.formGclid === "", "3a: form leeg zonder toestemming");
      assert(before.consentStorage === null, "3a: geen click-storage");
      assert(before.demoGclid === "", "3a: demolink blijft kaal zonder toestemming");
      // L-2: jpwc_demo_* meteen uit de adresbalk, ook zonder toestemming (UTM/anker blijven).
      assert(before.demoGclidInUrl === "", "3a: jpwc_demo_* uit adresbalk zonder toestemming");
      const utmLeft = await returning.evaluate(() => new URLSearchParams(window.location.search).get("utm_source") || "");
      const hashLeft = await returning.evaluate(() => window.location.hash);
      assert(utmLeft === "google", "3a: UTM blijft");
      assert(hashLeft === "#voorstel", "3a: anker blijft");

      await setConsent(returning, true, true);
      const after = await waitForFormGclid(returning, GCLID_A);
      assert(after.formGclid === GCLID_A, "3b: na toestemming form uit tab-geheugen");
      assert(typeof after.consentStorage === "string" && after.consentStorage.includes(GCLID_A), "3b: storage na toestemming");
      results.push("OK  return without consent: strip URL, memory; after consent adopt");
      await context.close();
    }

    // 4) Twee tabbladen met ads-consent en verschillende klikken: geen kruisbesmetting.
    {
      const context = await freshContext(browser);
      const prep = await context.newPage();
      await prep.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await setConsent(prep, true, true);
      await prep.close();

      const tabA = await context.newPage();
      await tabA.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await tabA.waitForSelector("[data-schilders-demo-link]");
      const tabB = await context.newPage();
      await tabB.goto(`${BASE}${PAGE}?gclid=${GCLID_B}`, { waitUntil: "domcontentloaded" });
      await tabB.waitForSelector("[data-schilders-demo-link]");
      await tabA.waitForTimeout(300);
      const snapA = await storageSnapshot(tabA);
      const snapB = await storageSnapshot(tabB);
      assert(snapA.demoGclid === GCLID_A, "4a: tab A eigen gclid op demolink");
      assert(snapB.demoGclid === GCLID_B, "4b: tab B eigen gclid op demolink");
      results.push("OK  two consented ad tabs: no cross-tab click ID sharing");
      await context.close();
    }

    // 5) Organisch bezoek naast advertentietabblad: organisch blijft schoon.
    {
      const context = await freshContext(browser);
      const ad = await context.newPage();
      await ad.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await ad.waitForSelector("[data-schilders-demo-link]");
      await setConsent(ad, true, true);
      await waitForDemoGclid(ad, GCLID_A);

      const organic = await context.newPage();
      await organic.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await organic.waitForSelector("[data-schilders-demo-link]");
      await organic.waitForTimeout(400);
      const org = await storageSnapshot(organic);
      // L-1: assertions voor organisch tabblad naast advertentietabblad.
      // Zelfde context deelt localStorage na consent (geen BroadcastChannel-brug).
      assert(org.gclidInUrl === "", "5same: organische URL zonder gclid");
      assert(org.hasHook === false, "5same: geen __jpwcSchildersClick");
      assert(org.pendingLegacy === null, "5same: geen pending localStorage");
      assert(org.pendingSession === null, "5same: geen pending sessionStorage");
      assert(org.formGclid === GCLID_A, "5same: form uit shared localStorage (A), geen andere ID");
      assert(org.demoGclid === GCLID_A, "5same: demolink volgt shared storage (A)");
      assert(org.demoGclid !== GCLID_B, "5same: geen kruisbesmetting met andere klik");
      results.push("OK  organic beside ad: shared storage only, no BroadcastChannel bridge");
      await context.close();

      const fresh = await freshContext(browser);
      const org2 = await fresh.newPage();
      await org2.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await org2.waitForSelector("[data-schilders-demo-link]");
      await setConsent(org2, true, true);
      await org2.waitForTimeout(150);
      const orgAfter = await storageSnapshot(org2);
      assert(orgAfter.demoGclid === "", "5a: organisch zonder click-ID → kale demolink");
      assert(orgAfter.formGclid === "", "5b: organisch form leeg");
      assert(orgAfter.consentStorage === null, "5c: geen click-storage zonder ID");
      results.push("OK  organic visit: plain demo link even with ads consent");
      await fresh.close();
    }

    // 6) Weigering: geen demo-params; landings-gclid blijft; jpwc_demo_* genegeerd.
    {
      const context = await freshContext(browser);
      const prep = await context.newPage();
      await prep.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await setConsent(prep, false, false);
      await prep.close();

      const tab = await context.newPage();
      await tab.goto(
        `${BASE}${PAGE}?gclid=${GCLID_A}&jpwc_demo_gclid=${GCLID_A}&jpwc_demo_click_ts=${encodeURIComponent(new Date().toISOString())}`,
        { waitUntil: "domcontentloaded" }
      );
      await tab.waitForSelector("[data-schilders-demo-link]");
      const snap = await storageSnapshot(tab);
      assert(snap.formGclid === "", "6a: form leeg na weigering");
      assert(snap.consentStorage === null, "6b: geen click-storage");
      assert(snap.demoGclid === "", "6c: demolink zonder params na weigering");
      assert(snap.gclidInUrl === GCLID_A, "6d: landings-gclid blijft");
      results.push("OK  refusal: ignore demo params, keep landing gclid");
      await context.close();
    }

    // 7) Intrekken wist form/storage/demo-params; landings-gclid intact.
    {
      const context = await freshContext(browser);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await origin.waitForSelector("[data-schilders-demo-link]");
      await setConsent(origin, true, true);
      await waitForFormGclid(origin, GCLID_A);
      assert((await storageSnapshot(origin)).demoGclid === GCLID_A, "7a: demo-params na consent");

      const other = await context.newPage();
      await other.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await other.waitForSelector("[data-schilders-demo-link]");
      await other.waitForTimeout(100);

      await setConsent(origin, false, false);
      await origin.waitForTimeout(250);
      const originAfter = await storageSnapshot(origin);
      const otherAfter = await storageSnapshot(other);
      assert(originAfter.formGclid === "", "7b: origin form geleegd");
      assert(originAfter.consentStorage === null, "7c: origin storage leeg");
      assert(originAfter.demoGclid === "", "7d: demolink weer kaal");
      assert(originAfter.gclidInUrl === GCLID_A, "7e: landings-gclid intact");
      assert(otherAfter.formGclid === "", "7f: andere tab form geleegd via cleared");
      results.push("OK  revoke: clears forms/tabs/demo params, keeps landing gclid");
      await context.close();
    }

    // 8) Directe gclid wint van jpwc_demo_* (mét consent).
    {
      const context = await freshContext(browser);
      const tab = await context.newPage();
      await tab.goto(
        `${BASE}${PAGE}?gclid=${GCLID_A}&jpwc_demo_gclid=${GCLID_B}&jpwc_demo_click_ts=${encodeURIComponent(new Date().toISOString())}`,
        { waitUntil: "domcontentloaded" }
      );
      await tab.waitForSelector("[data-schilders-demo-link]");
      await setConsent(tab, true, true);
      const after = await waitForFormGclid(tab, GCLID_A);
      assert(after.formGclid === GCLID_A, "8: directe gclid heeft voorrang");
      assert(after.demoGclid === GCLID_A, "8: demolink volgt directe gclid");
      results.push("OK  direct gclid wins over jpwc_demo_*");
      await context.close();
    }

    console.log(results.join("\n"));
    console.log(`\n${results.length} browser tests passed`);
  } finally {
    await browser.close();
    server.close();
  }
}

main().catch((err) => {
  console.error("FAIL", err);
  process.exit(1);
});
