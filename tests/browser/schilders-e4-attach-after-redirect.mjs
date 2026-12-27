/**
 * E4 browser-tests: click-ID overleeft echte 303; fragment is weg vóór GTM.
 * - Synchroon head-script stript #jpwc_sclk vóór GTM
 * - GTM-stub + vertraagd script.js: stub mag fragment/click-ID's nooit zien
 * - Beide schilderspagina's; geen echte meetverzoeken
 *
 * Run: node tests/browser/schilders-e4-attach-after-redirect.mjs
 */

import { readFile, writeFile, mkdir, rm, readdir, unlink } from "node:fs/promises";
import { spawn } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { tmpdir } from "node:os";
import { randomBytes } from "node:crypto";
import { openSync } from "node:fs";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, "../..");
const GCLID = "Cj0KCQjw_e4_redirect_gclid_A";
const PAGES = [
  {
    path: "/schilders/eigen-aanvragen/",
    fill: async (page) => {
      await page.fill("#contact-company", "E4 Test Schilders BV");
      await page.fill("#contact-postcode_plaats", "2037 GR Haarlem");
      await page.fill("#contact-email", `e4-eigen-${Date.now()}@example.com`);
      await page.fill("#contact-profiel_of_telefoon", "https://maps.google.com/?cid=1");
      await page.check("#contact-privacy");
    },
  },
  {
    path: "/schilders/voor-niets-rijden/",
    fill: async (page) => {
      await page.fill("#contact-name", "E4 Tester");
      await page.fill("#contact-company", "E4 Test Schilders BV");
      await page.fill("#contact-email", `e4-voorstel-${Date.now()}@example.com`);
      await page.check("#contact-privacy");
    },
  },
];

function assert(cond, msg) {
  if (!cond) {
    throw new Error(msg);
  }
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

async function clearContactRateFiles() {
  const dir = tmpdir();
  const names = await readdir(dir);
  await Promise.all(
    names
      .filter((name) => name.startsWith("jpweb-contact-"))
      .map((name) => unlink(path.join(dir, name)).catch(() => {}))
  );
}

async function waitForPort(port, pathname) {
  for (let i = 0; i < 50; i++) {
    try {
      const res = await fetch(`http://127.0.0.1:${port}${pathname}`, { redirect: "manual" });
      if (res.status > 0) {
        return true;
      }
    } catch {
      // wachten
    }
    await new Promise((r) => setTimeout(r, 50));
  }
  return false;
}

async function startPhpServer() {
  const id = randomBytes(4).toString("hex");
  const workDir = path.join(tmpdir(), `jpweb-e4-${id}`);
  await mkdir(workDir, { recursive: true });
  const leadsDir = path.join(workDir, "leads");
  await mkdir(leadsDir, { recursive: true });
  const configPath = path.join(workDir, "schilders-ads-config.php");
  const routerPath = path.join(workDir, "router.php");
  const stderrPath = path.join(workDir, "php-stderr.log");

  await writeFile(
    configPath,
    `<?php
return [
  'enabled' => true,
  'dry_run' => true,
  'leads_dir' => ${JSON.stringify(leadsDir)},
  'retention_days' => 180,
  'rompslomp' => [
    'base_url' => 'https://rompslomp.test',
    'company_id' => '42',
    'api_token' => 'test-token',
    'product_keywords' => ['profielbeheer', 'digitale opname'],
  ],
  'google' => [
    'developer_token' => 'dev',
    'oauth_client_id' => 'cid',
    'oauth_client_secret' => 'sec',
    'oauth_refresh_token' => 'ref',
    'api_version' => 'v26',
    'external' => false,
  ],
  'meta' => [
    'pixel_id' => '999',
    'access_token' => 'meta-token',
    'event_name' => 'Purchase',
  ],
];
`,
    "utf8"
  );

  await writeFile(
    routerPath,
    `<?php
declare(strict_types=1);
putenv(${JSON.stringify(`JPWEB_SCHILDERS_ADS_CONFIG=${configPath}`)});
$_SERVER['HTTP_HOST'] = 'jpwebcreation.nl';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$root = ${JSON.stringify(ROOT)};
if ($uri === '/contact.php') {
    require $root . '/contact.php';
    return true;
}
$file = $root . $uri;
if ($uri !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}
if (str_ends_with($uri, '/')) {
    $index = $root . $uri . 'index.html';
    if (is_file($index)) {
        header('Content-Type: text/html; charset=utf-8');
        $html = (string) file_get_contents($index);
        // Test-stub op GTM-positie: ziet location ná synchroon jpwc_sclk-boot.
        $stub = '<script>window.__gtmStubSaw={hash:location.hash,href:location.href,readyState:document.readyState,gclid:(new URLSearchParams(location.search)).get("gclid")||""};</script>';
        $html = str_replace('<!-- Google Tag Manager -->', $stub . '<!-- Google Tag Manager -->', $html);
        echo $html;
        return true;
    }
}
http_response_code(404);
echo 'Not found';
return true;
`,
    "utf8"
  );

  let port = 0;
  let proc = null;
  for (let attempt = 0; attempt < 10; attempt++) {
    await clearContactRateFiles();
    port = 19000 + Math.floor(Math.random() * 1000);
    const stderr = openSync(stderrPath, "a");
    proc = spawn(
      "php",
      ["-d", "display_errors=0", "-d", "sendmail_path=/bin/true", "-S", `127.0.0.1:${port}`, routerPath],
      {
        cwd: ROOT,
        stdio: ["ignore", "ignore", stderr],
        env: process.env,
      }
    );
    const ready = await waitForPort(port, PAGES[0].path);
    if (ready && proc.exitCode === null) {
      break;
    }
    try {
      proc.kill("SIGTERM");
    } catch {
      // negeren
    }
    proc = null;
  }

  if (!proc || !port) {
    const err = await readFile(stderrPath, "utf8").catch(() => "");
    throw new Error(`PHP server failed on E4 test\n${err}`);
  }

  return {
    base: `http://127.0.0.1:${port}`,
    async close() {
      try {
        proc.kill("SIGTERM");
      } catch {
        // negeren
      }
      await rm(workDir, { recursive: true, force: true }).catch(() => {});
      await clearContactRateFiles();
    },
  };
}

async function armPage(page, { delayScriptMs = 0 } = {}) {
  const attachBodies = [];

  await page.route("**/*", async (route) => {
    const req = route.request();
    const url = req.url();

    if (
      /googletagmanager\.com|google-analytics\.com|googletagservices\.com|doubleclick\.net|facebook\.net|facebook\.com\/tr|connect\.facebook\.net/i.test(
        url
      )
    ) {
      await route.abort();
      return;
    }

    if (delayScriptMs > 0 && /\/script\.js(\?|$)/.test(url)) {
      await new Promise((r) => setTimeout(r, delayScriptMs));
      await route.continue();
      return;
    }

    if (url.includes("/api/schilders-offline.php")) {
      const bodyText = req.postData() || "";
      if (url.includes("browser_ads_attach") || bodyText.includes("ads_consent")) {
        attachBodies.push(bodyText);
      }
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ ok: true }),
      });
      return;
    }

    await route.continue();
  });

  return attachBodies;
}

async function setConsent(page, analytics, ads) {
  await page.evaluate(
    ({ analytics, ads }) => {
      const choice = { v: 1, analytics: !!analytics, ads: !!ads, ts: Date.now() };
      window.localStorage.setItem("jpwc_consent", JSON.stringify(choice));
      window.dispatchEvent(new CustomEvent("jpwc:consent", { detail: choice }));
    },
    { analytics, ads }
  );
}

async function snapshot(page) {
  return page.evaluate(() => {
    const params = new URLSearchParams(window.location.search);
    const stub = window.__gtmStubSaw || null;
    return {
      href: window.location.href,
      search: window.location.search,
      hash: window.location.hash,
      gclidInUrl: params.get("gclid") || "",
      contact: params.get("contact") || "",
      clickStorage: window.localStorage.getItem("jpwc_schilders_click"),
      attachPending: window.sessionStorage.getItem("jpwc_schilders_attach_pending"),
      consentChoice: window.localStorage.getItem("jpwc_consent"),
      formGclid: document.querySelector('[data-schilders-click="gclid"]')?.value || "",
      hashAtStart: typeof window.__jpwcE4HashAtStart === "string" ? window.__jpwcE4HashAtStart : "",
      earlyMem: window.__jpwc_sclk_mem || null,
      stub,
    };
  });
}

function assertStubClean(stub, label) {
  assert(stub && typeof stub === "object", `${label}: GTM-stub moet gelopen hebben`);
  const hash = String(stub.hash || "");
  const href = String(stub.href || "");
  assert(!hash.includes("jpwc_sclk"), `${label}: stub zag jpwc_sclk in hash`);
  assert(!href.includes("jpwc_sclk"), `${label}: stub zag jpwc_sclk in href`);
  assert(!hash.includes(GCLID), `${label}: stub zag gclid in hash/fragment`);
}

async function fillAndSubmit(page, pageSpec) {
  await pageSpec.fill(page);
  await Promise.all([
    page.waitForURL(/contact=success/, { timeout: 15000 }),
    page.click('button[type="submit"]'),
  ]);
}

async function main() {
  const server = await startPhpServer();
  const { chromium } = await loadPlaywright();
  const browser = await chromium.launch({ headless: true });
  const results = [];

  try {
    for (const pageSpec of PAGES) {
      const tag = pageSpec.path;

      // A) GTM-stub + delayed script: fragment nooit zichtbaar voor stub (geen keuze).
      {
        await clearContactRateFiles();
        const context = await browser.newContext();
        await context.addInitScript(() => {
          window.__jpwcE4HashAtStart = window.location.hash;
        });
        const page = await context.newPage();
        const attachBodies = await armPage(page, { delayScriptMs: 800 });

        await page.goto(`${server.base}${pageSpec.path}?gclid=${GCLID}`, {
          waitUntil: "domcontentloaded",
        });
        await fillAndSubmit(page, pageSpec);
        // Stub draait in head vóór delayed script.js.
        await page.waitForFunction(() => !!window.__gtmStubSaw, { timeout: 5000 });
        const mid = await snapshot(page);
        assertStubClean(mid.stub, `${tag} A mid`);
        assert(mid.contact === "success", `${tag} A: success`);
        assert(
          mid.hashAtStart.includes("jpwc_sclk") && mid.hashAtStart.includes(GCLID),
          `${tag} A: 303 behield fragment tot head-script`
        );
        assert(!mid.hash.includes("jpwc_sclk"), `${tag} A: fragment weg na head-script`);
        assert(mid.clickStorage === null, `${tag} A: geen click-storage vóór consent`);
        assert(mid.formGclid === "", `${tag} A: form leeg vóór script/consent`);
        assert(attachBodies.length === 0, `${tag} A: geen attach vóór toestemming`);

        await page.waitForTimeout(900);
        await setConsent(page, true, true);
        await page.waitForTimeout(400);
        const after = await snapshot(page);
        assert(after.formGclid === GCLID, `${tag} A: form na ads-consent`);
        assert(attachBodies.some((b) => b.includes(GCLID)), `${tag} A: attach met gclid`);
        assert(attachBodies.every((b) => b.includes("revoke_token")), `${tag} A: revoke_token`);
        results.push(`OK  ${tag} delayed script: stub blind; later ads attaches same lead`);
        await context.close();
      }

      // B) Weigering: stub blind; pending/storage gewist; geen attach.
      {
        await clearContactRateFiles();
        const context = await browser.newContext();
        await context.addInitScript(() => {
          window.__jpwcE4HashAtStart = window.location.hash;
        });
        const page = await context.newPage();
        const attachBodies = await armPage(page, { delayScriptMs: 800 });

        await page.goto(`${server.base}${pageSpec.path}?gclid=${GCLID}`, {
          waitUntil: "domcontentloaded",
        });
        await fillAndSubmit(page, pageSpec);
        await page.waitForFunction(() => !!window.__gtmStubSaw, { timeout: 5000 });
        assertStubClean((await snapshot(page)).stub, `${tag} B stub`);
        await page.waitForTimeout(900);
        const beforeRefuse = await snapshot(page);
        assert(typeof beforeRefuse.attachPending === "string", `${tag} B: pending vóór weigering`);

        await setConsent(page, false, false);
        await page.waitForTimeout(250);
        const afterRefuse = await snapshot(page);
        assert(afterRefuse.attachPending === null, `${tag} B: pending gewist`);
        assert(afterRefuse.clickStorage === null, `${tag} B: geen storage`);
        assert(afterRefuse.formGclid === "", `${tag} B: form leeg`);
        assert(afterRefuse.earlyMem === null || afterRefuse.earlyMem === undefined, `${tag} B: early mem weg`);
        assert(attachBodies.length === 0, `${tag} B: geen attach`);
        results.push(`OK  ${tag} refuse: stub blind; clears pending/storage`);
        await context.close();
      }

      // C) Alleen analytics bij load met fragment: strip + niets bewaren; stub blind.
      {
        const context = await browser.newContext();
        await context.addInitScript(() => {
          window.localStorage.setItem(
            "jpwc_consent",
            JSON.stringify({ v: 1, analytics: true, ads: false, ts: Date.now() })
          );
          window.__jpwcE4HashAtStart = window.location.hash;
        });
        const page = await context.newPage();
        await armPage(page, { delayScriptMs: 800 });
        const ts = encodeURIComponent(new Date().toISOString());
        await page.goto(
          `${server.base}${pageSpec.path}?contact=success#jpwc_sclk=1&gclid=${GCLID}&click_ts=${ts}`,
          { waitUntil: "domcontentloaded" }
        );
        await page.waitForFunction(() => !!window.__gtmStubSaw, { timeout: 5000 });
        const snap = await snapshot(page);
        assertStubClean(snap.stub, `${tag} C stub`);
        assert(!snap.hash.includes("jpwc_sclk"), `${tag} C: fragment weg`);
        assert(snap.earlyMem === null || snap.earlyMem === undefined, `${tag} C: geen early mem bij ads-weigering`);
        assert(snap.clickStorage === null, `${tag} C: geen click-storage`);
        await page.waitForTimeout(900);
        const after = await snapshot(page);
        assert(after.formGclid === "", `${tag} C: form leeg bij alleen analytics`);
        results.push(`OK  ${tag} analytics-only: stub blind; discard fragment`);
        await context.close();
      }

      // D) Geen keuze (zonder delay): memory-only tot ads-consent; zelfde aanvraag.
      {
        await clearContactRateFiles();
        const context = await browser.newContext();
        await context.addInitScript(() => {
          window.__jpwcE4HashAtStart = window.location.hash;
        });
        const page = await context.newPage();
        const attachBodies = await armPage(page, { delayScriptMs: 0 });
        const postBodies = [];
        page.on("request", (req) => {
          if (req.method() === "POST" && req.url().includes("/contact.php")) {
            postBodies.push({ url: req.url(), data: req.postData() || "" });
          }
        });

        await page.goto(`${server.base}${pageSpec.path}?gclid=${GCLID}`, {
          waitUntil: "domcontentloaded",
        });
        await fillAndSubmit(page, pageSpec);
        await page.waitForTimeout(200);
        const afterRedirect = await snapshot(page);
        assertStubClean(afterRedirect.stub, `${tag} D stub`);
        assert(afterRedirect.contact === "success", `${tag} D: success`);
        assert(afterRedirect.clickStorage === null, `${tag} D: geen storage`);
        assert(postBodies.length >= 1 && !postBodies[0].data.includes(GCLID), `${tag} D: gclid niet in POST`);
        assert(typeof afterRedirect.attachPending === "string", `${tag} D: pending`);

        await setConsent(page, true, true);
        await page.waitForTimeout(400);
        const afterConsent = await snapshot(page);
        assert(afterConsent.formGclid === GCLID, `${tag} D: form na consent`);
        assert(attachBodies.some((b) => b.includes(GCLID)), `${tag} D: attach`);
        results.push(`OK  ${tag} no choice → later ads attaches same lead`);
        await context.close();
      }
    }

    // E) #voorstel blijft staan zonder jpwc_sclk.
    {
      const context = await browser.newContext();
      const page = await context.newPage();
      await armPage(page, { delayScriptMs: 0 });
      await page.goto(`${server.base}${PAGES[0].path}#voorstel`, { waitUntil: "domcontentloaded" });
      const snap = await snapshot(page);
      assert(snap.hash === "#voorstel" || snap.hash.includes("voorstel"), "E: #voorstel behouden");
      results.push("OK  #voorstel anchor preserved without jpwc_sclk");
      await context.close();
    }

    console.log(results.join("\n"));
    console.log(`\n${results.length} E4 redirect browser tests passed`);
  } finally {
    await browser.close();
    await server.close();
  }
}

main().catch((err) => {
  console.error("FAIL", err);
  process.exit(1);
});
