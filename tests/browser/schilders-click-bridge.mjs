/**
 * Browser-tests: schilders click-ID via jpwc_demo_* (geen BroadcastChannel-deling).
 * Zichtbaar gedrag: formuliervelden, opslag, demolinks. Geen testhaak, geen echte ads/mail.
 *
 * Run: node tests/browser/schilders-click-bridge.mjs
 * Vereist: npx playwright (chromium) + lokale static server.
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

async function main() {
  const server = await startStaticServer();
  const { chromium } = await loadPlaywright();
  const browser = await chromium.launch({ headless: true });
  const results = [];

  try {
    // 1) Geen toestemming → geen device-opslag; URL blijft; demolink draagt jpwc_demo_*.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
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
      assert(snap.demoGclid === GCLID_A, "1: demolink heeft jpwc_demo_gclid");
      assert(snap.demoTs !== "", "1: demolink heeft jpwc_demo_click_ts");
      assert(snap.demoTarget === "_blank", "1: target=_blank");
      assert(snap.demoRel.includes("noopener") && snap.demoRel.includes("noreferrer"), "1: noopener noreferrer");
      results.push("OK  no consent: demo link params, URL kept, no storage");
      await context.close();
    }

    // 2) Terugkomst via jpwc_demo_* nadat oorspronkelijk tabblad gesloten is.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await origin.waitForSelector("[data-schilders-demo-link]");
      const originSnap = await storageSnapshot(origin);
      const clickTs = originSnap.demoTs;
      assert(originSnap.demoGclid === GCLID_A, "2a: origin demolink");
      await origin.close();

      const returning = await context.newPage();
      const returnUrl =
        `${BASE}${PAGE}?utm_source=google`
        + `&jpwc_demo_gclid=${encodeURIComponent(GCLID_A)}`
        + `&jpwc_demo_click_ts=${encodeURIComponent(clickTs)}`
        + `#voorstel`;
      await returning.goto(returnUrl, { waitUntil: "domcontentloaded" });
      await returning.waitForSelector("[data-schilders-demo-link]");
      const before = await storageSnapshot(returning);
      assert(before.formGclid === "", "2b: form leeg vóór consent");
      assert(before.consentStorage === null, "2b: geen localStorage vóór consent");
      assert(before.demoGclid === GCLID_A, "2b: demolink hersteld uit jpwc_demo_*");

      await setConsent(returning, true, true);
      await returning.waitForTimeout(150);
      const after = await waitForFormGclid(returning, GCLID_A);
      assert(after.formGclid === GCLID_A, "2c: formulierveld na consent");
      assert(typeof after.consentStorage === "string" && after.consentStorage.includes(GCLID_A), "2c: localStorage na consent");
      results.push("OK  demo return after origin closed: jpwc_demo_* → consent → form");
      await context.close();
    }

    // 3) Twee tabbladen met verschillende advertentieklikken: geen kruisbesmetting.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const tabA = await context.newPage();
      await tabA.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await tabA.waitForSelector("[data-schilders-demo-link]");
      const tabB = await context.newPage();
      await tabB.goto(`${BASE}${PAGE}?gclid=${GCLID_B}`, { waitUntil: "domcontentloaded" });
      await tabB.waitForSelector("[data-schilders-demo-link]");
      await tabA.waitForTimeout(400);
      const snapA = await storageSnapshot(tabA);
      const snapB = await storageSnapshot(tabB);
      assert(snapA.demoGclid === GCLID_A, "3a: tab A houdt eigen gclid");
      assert(snapB.demoGclid === GCLID_B, "3b: tab B houdt eigen gclid");
      assert(snapA.formGclid === "" && snapB.formGclid === "", "3c: forms leeg zonder consent");
      results.push("OK  two ad tabs: no cross-tab click ID sharing");
      await context.close();
    }

    // 4) Organisch bezoek naast advertentietabblad: organisch blijft schoon.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const ad = await context.newPage();
      await ad.goto(`${BASE}${PAGE}?gclid=${GCLID_A}`, { waitUntil: "domcontentloaded" });
      await ad.waitForSelector("[data-schilders-demo-link]");
      const organic = await context.newPage();
      await organic.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await organic.waitForSelector("[data-schilders-demo-link]");
      await organic.waitForTimeout(500);
      const org = await storageSnapshot(organic);
      assert(org.demoGclid === "", "4a: organische demolink zonder click-ID");
      assert(org.formGclid === "", "4b: organisch form leeg");
      await setConsent(organic, true, true);
      await organic.waitForTimeout(150);
      const orgAfter = await storageSnapshot(organic);
      assert(orgAfter.formGclid === "", "4c: organisch blijft leeg na consent");
      assert(orgAfter.consentStorage === null, "4d: geen click-storage zonder ID");
      results.push("OK  organic beside ad tab: no adopted gclid");
      await context.close();
    }

    // 5) Weigering: geen geheugen/opslag/form; jpwc_demo_* uit URL; landings-gclid blijft.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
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
      assert(snap.formGclid === "", "5a: form leeg na weigering");
      assert(snap.consentStorage === null, "5b: geen click-storage");
      assert(snap.demoGclid === "", "5c: demolink zonder params na weigering");
      assert(snap.gclidInUrl === GCLID_A, "5d: landings-gclid blijft");
      results.push("OK  refusal: ignore demo params, keep landing gclid");
      await context.close();
    }

    // 6) Intrekken wist form in alle tabs; jpwc_demo_* uit URL; gclid-URL intact.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const origin = await context.newPage();
      await origin.goto(
        `${BASE}${PAGE}?gclid=${GCLID_A}&jpwc_demo_gclid=${GCLID_A}&jpwc_demo_click_ts=${encodeURIComponent(new Date().toISOString())}`,
        { waitUntil: "domcontentloaded" }
      );
      await origin.waitForSelector("[data-schilders-demo-link]");
      await setConsent(origin, true, true);
      await waitForFormGclid(origin, GCLID_A);

      const other = await context.newPage();
      await other.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await other.waitForSelector("[data-schilders-demo-link]");
      await setConsent(other, true, true);
      await other.waitForTimeout(100);

      await setConsent(origin, false, false);
      await origin.waitForTimeout(250);
      const originAfter = await storageSnapshot(origin);
      const otherAfter = await storageSnapshot(other);
      assert(originAfter.formGclid === "", "6a: origin form geleegd");
      assert(originAfter.consentStorage === null, "6b: origin storage leeg");
      assert(originAfter.demoGclidInUrl === "", "6c: jpwc_demo_* uit URL");
      assert(originAfter.gclidInUrl === GCLID_A, "6d: landings-gclid intact");
      assert(otherAfter.formGclid === "", "6e: andere tab form geleegd via cleared");
      results.push("OK  revoke: clears forms/tabs/demo params, keeps landing gclid");
      await context.close();
    }

    // 7) Directe gclid wint van jpwc_demo_* op dezelfde URL.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const tab = await context.newPage();
      await tab.goto(
        `${BASE}${PAGE}?gclid=${GCLID_A}&jpwc_demo_gclid=${GCLID_B}&jpwc_demo_click_ts=${encodeURIComponent(new Date().toISOString())}`,
        { waitUntil: "domcontentloaded" }
      );
      await tab.waitForSelector("[data-schilders-demo-link]");
      await setConsent(tab, true, true);
      const after = await waitForFormGclid(tab, GCLID_A);
      assert(after.formGclid === GCLID_A, "7: directe gclid heeft voorrang");
      assert(after.demoGclid === GCLID_A, "7: demolink volgt directe gclid");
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
