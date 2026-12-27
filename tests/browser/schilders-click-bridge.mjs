/**
 * Browser-tests: schilders click-ID bridge (BroadcastChannel) + toestemming.
 * Geen echte ads, geen mail, geen intake-engine.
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
const GCLID = "Cj0KCQjw_browser_gclid_test";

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
    const hook = window.__jpwcSchildersClick;
    return {
      gclidInUrl: new URLSearchParams(window.location.search).get("gclid") || "",
      memoryGclid: hook && hook.getMemory() ? hook.getMemory().gclid || "" : "",
      consentStorage: window.localStorage.getItem("jpwc_schilders_click"),
      pendingLegacy: window.localStorage.getItem("jpwc_schilders_click_pending"),
      pendingSession: window.sessionStorage.getItem("jpwc_schilders_click_pending"),
      consentChoice: window.localStorage.getItem("jpwc_consent"),
      formGclid: document.querySelector('[data-schilders-click="gclid"]')?.value || "",
      hasAdsConsent: hook ? hook.hasAdsConsent() : false,
      hasAdsRefusal: hook ? hook.hasAdsRefusal() : false,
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

async function waitForMemoryGclid(page, expected, timeoutMs = 2500) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    const snap = await storageSnapshot(page);
    if (snap.memoryGclid === expected) {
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
    // 1) Geen toestemming → geen device-opslag; URL blijft; geheugen wel.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const tab = await context.newPage();
      await tab.goto(`${BASE}${PAGE}?gclid=${GCLID}&utm_source=google`, {
        waitUntil: "domcontentloaded",
      });
      await tab.waitForFunction(() => !!window.__jpwcSchildersClick);
      const snap = await storageSnapshot(tab);
      assert(snap.gclidInUrl === GCLID, "1: gclid blijft in landings-URL");
      assert(snap.memoryGclid === GCLID, "1: gclid in tab-geheugen");
      assert(snap.consentStorage === null, "1: geen localStorage click vóór consent");
      assert(snap.pendingLegacy === null, "1: geen pending localStorage");
      assert(snap.pendingSession === null, "1: geen pending sessionStorage");
      assert(snap.formGclid === "", "1: formulierveld leeg zonder ads-consent");
      results.push("OK  no consent: memory only, URL kept, no storage");
      await context.close();
    }

    // 2) Geen consent → demotab-simulatie (2e tab) → BroadcastChannel → daarna consent.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await origin.waitForFunction(() => !!window.__jpwcSchildersClick);
      const before = await storageSnapshot(origin);
      assert(before.consentStorage === null, "2a: origin geen storage");
      assert(before.memoryGclid === GCLID, "2a: origin geheugen");

      const returning = await context.newPage();
      await returning.goto(`${BASE}${PAGE}?utm_source=google#voorstel`, {
        waitUntil: "domcontentloaded",
      });
      await returning.waitForFunction(() => !!window.__jpwcSchildersClick);
      const bridged = await waitForMemoryGclid(returning, GCLID);
      assert(bridged.memoryGclid === GCLID, "2b: return-tab kreeg gclid via BroadcastChannel");
      assert(bridged.consentStorage === null, "2b: nog steeds geen localStorage vóór consent");
      assert(bridged.pendingLegacy === null, "2b: geen pending");
      assert(bridged.formGclid === "", "2b: form leeg vóór consent");

      await setConsent(returning, true, true);
      await returning.waitForTimeout(150);
      const after = await storageSnapshot(returning);
      assert(after.hasAdsConsent === true, "2c: ads consent");
      assert(typeof after.consentStorage === "string" && after.consentStorage.includes(GCLID), "2c: localStorage na consent");
      assert(after.formGclid === GCLID, "2c: formulierveld gevuld na consent");
      results.push("OK  no consent → demo return → consent: bridge + then storage");
      await context.close();
    }

    // 3) Weigering vóór landings-URL met gclid: geen geheugen/opslag/form.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const prep = await context.newPage();
      await prep.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await setConsent(prep, false, false);
      await prep.close();

      const tab = await context.newPage();
      await tab.goto(`${BASE}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await tab.waitForFunction(() => !!window.__jpwcSchildersClick);
      const snap = await storageSnapshot(tab);
      assert(snap.hasAdsRefusal === true, "3: refusal recognized");
      assert(snap.memoryGclid === "", "3: geen geheugen na weigering");
      assert(snap.consentStorage === null, "3: geen click-storage");
      assert(snap.formGclid === "", "3: form leeg");
      assert(snap.gclidInUrl === GCLID, "3: URL niet gestript");
      results.push("OK  refusal before landing: no memory/storage");
      await context.close();
    }

    // 4) Weigering ná geheugen: wist geheugen/storage; andere tab krijgt cleared.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await origin.waitForFunction(() => !!window.__jpwcSchildersClick);
      assert((await storageSnapshot(origin)).memoryGclid === GCLID, "4a: geheugen aanwezig");

      const other = await context.newPage();
      await other.goto(`${BASE}${PAGE}`, { waitUntil: "domcontentloaded" });
      await other.waitForFunction(() => !!window.__jpwcSchildersClick);
      await waitForMemoryGclid(other, GCLID);
      assert((await storageSnapshot(other)).memoryGclid === GCLID, "4b: andere tab had bridge");

      await setConsent(origin, false, false);
      await origin.waitForTimeout(200);
      const originAfter = await storageSnapshot(origin);
      const otherAfter = await storageSnapshot(other);
      assert(originAfter.memoryGclid === "", "4c: origin geheugen gewist");
      assert(originAfter.consentStorage === null, "4c: origin storage leeg");
      assert(otherAfter.memoryGclid === "", "4c: andere tab cleared via BroadcastChannel");
      results.push("OK  refusal after memory: clears self and other tabs");
      await context.close();
    }

    // 5) Toestemming vóór demo: localStorage; return-tab kan via storage of channel.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const origin = await context.newPage();
      await origin.goto(`${BASE}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await origin.waitForFunction(() => !!window.__jpwcSchildersClick);
      await setConsent(origin, true, true);
      await origin.waitForTimeout(100);
      const originSnap = await storageSnapshot(origin);
      assert(originSnap.consentStorage && originSnap.consentStorage.includes(GCLID), "5a: storage na consent");
      assert(originSnap.formGclid === GCLID, "5a: form gevuld");

      const returning = await context.newPage();
      await returning.goto(`${BASE}${PAGE}#voorstel`, { waitUntil: "domcontentloaded" });
      await returning.waitForFunction(() => !!window.__jpwcSchildersClick);
      // Zelfde origin localStorage is direct beschikbaar; channel is backup.
      const ret = await storageSnapshot(returning);
      assert(ret.consentStorage && ret.consentStorage.includes(GCLID), "5b: return-tab ziet storage");
      assert(ret.formGclid === GCLID, "5b: form op return-tab gevuld");
      results.push("OK  consent before demo: storage shared with return tab");
      await context.close();
    }

    // 6) Expliciet: geen pending keys ooit gezet tijdens happy path zonder consent.
    {
      const context = await browser.newContext();
      await clearSiteData(context);
      const tab = await context.newPage();
      await tab.goto(`${BASE}${PAGE}?gclid=${GCLID}&gbraid=BrowserGbraidTest1&fbclid=IwAR0browserfb`, {
        waitUntil: "domcontentloaded",
      });
      await tab.waitForFunction(() => !!window.__jpwcSchildersClick);
      const keys = await tab.evaluate(() => ({
        local: Object.keys(window.localStorage),
        session: Object.keys(window.sessionStorage),
      }));
      assert(!keys.local.includes("jpwc_schilders_click"), "6: geen click localStorage");
      assert(!keys.local.includes("jpwc_schilders_click_pending"), "6: geen pending local");
      assert(!keys.session.includes("jpwc_schilders_click_pending"), "6: geen pending session");
      results.push("OK  no storage keys before consent");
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
