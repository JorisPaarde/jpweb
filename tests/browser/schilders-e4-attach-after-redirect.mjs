/**
 * E4 browser-tests: click-ID overleeft echte 303 zonder cookiekieze.
 * Land → verstuur → redirect ?contact=success → pas daarna toestemming.
 * Fragment (jpwc_sclk) gaat niet naar de server; geen storage vóór ads-consent.
 *
 * Run: node tests/browser/schilders-e4-attach-after-redirect.mjs
 */

import { readFile, writeFile, mkdir, rm, readdir, unlink } from "node:fs/promises";
import { spawn } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { tmpdir } from "node:os";
import { randomBytes } from "node:crypto";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, "../..");
const PAGE = "/schilders/eigen-aanvragen/";
const GCLID = "Cj0KCQjw_e4_redirect_gclid_A";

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
        readfile($index);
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
    const stderr = await import("node:fs").then((fs) =>
      fs.openSync(stderrPath, "a")
    );
    proc = spawn(
      "php",
      ["-d", "display_errors=0", "-d", "sendmail_path=/bin/true", "-S", `127.0.0.1:${port}`, routerPath],
      {
        cwd: ROOT,
        stdio: ["ignore", "ignore", stderr],
        env: process.env,
      }
    );
    const ready = await waitForPort(port, PAGE);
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
    leadsDir,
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
      formAction: document.querySelector('form[data-form="schilders-voorrang"]')?.getAttribute("action") || "",
      hashAtStart: typeof window.__jpwcE4HashAtStart === "string" ? window.__jpwcE4HashAtStart : "",
    };
  });
}

async function fillAndSubmit(page) {
  await page.fill("#contact-company", "E4 Test Schilders BV");
  await page.fill("#contact-postcode_plaats", "2037 GR Haarlem");
  await page.fill("#contact-email", `e4-redirect-${Date.now()}@example.com`);
  await page.fill("#contact-profiel_of_telefoon", "https://maps.google.com/?cid=1");
  await page.check("#contact-privacy");
  await Promise.all([
    page.waitForURL(/contact=success/, { timeout: 15000 }),
    page.click('button[type="submit"], input[type="submit"]'),
  ]);
}

async function main() {
  const server = await startPhpServer();
  const { chromium } = await loadPlaywright();
  const browser = await chromium.launch({ headless: true });
  const results = [];

  try {
    // 1) Geen cookiekieze → 303 → fragment in geheugen → daarna ads-consent → attach met gclid.
    {
      await clearContactRateFiles();
      const context = await browser.newContext();
      await context.addInitScript(() => {
        window.__jpwcE4HashAtStart = window.location.hash;
      });
      const page = await context.newPage();
      const attachBodies = [];
      await page.route("**/api/schilders-offline.php**", async (route) => {
        const req = route.request();
        const url = req.url();
        let bodyText = req.postData() || "";
        if (url.includes("browser_ads_attach") || bodyText.includes("ads_consent")) {
          attachBodies.push(bodyText);
        }
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ ok: true }),
        });
      });

      const postBodies = [];
      page.on("request", (req) => {
        if (req.method() === "POST" && req.url().includes("/contact.php")) {
          postBodies.push({ url: req.url(), data: req.postData() || "" });
        }
      });

      await page.goto(`${server.base}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      const before = await snapshot(page);
      assert(before.gclidInUrl === GCLID, "1a: gclid in landings-URL");
      assert(before.clickStorage === null, "1a: geen click-storage vóór consent");
      assert(before.formGclid === "", "1a: form gclid leeg zonder toestemming");
      assert(before.consentChoice === null, "1a: geen cookiekieze");

      await fillAndSubmit(page);
      await page.waitForTimeout(200);
      const afterRedirect = await snapshot(page);
      assert(afterRedirect.contact === "success", "1b: ?contact=success na 303");
      assert(afterRedirect.gclidInUrl === "", "1b: geen gclid in query na redirect");
      assert(afterRedirect.clickStorage === null, "1b: nog geen localStorage click");
      assert(
        afterRedirect.hashAtStart.includes("jpwc_sclk") && afterRedirect.hashAtStart.includes(GCLID),
        `1b: browser behield fragment over 303 (${afterRedirect.hashAtStart})`
      );
      assert(!afterRedirect.hash.includes("jpwc_sclk"), "1b: fragment uit adresbalk na adopt");
      assert(typeof afterRedirect.attachPending === "string" && afterRedirect.attachPending.includes("lead_id"), "1b: attach pending");
      assert(postBodies.length >= 1, "1b: POST naar contact.php");
      assert(!postBodies[0].url.includes("#"), "1b: fragment niet in HTTP-request-URL");
      assert(
        !postBodies[0].data.includes(GCLID),
        "1b: gclid niet in POST-body zonder toestemming"
      );

      await setConsent(page, true, true);
      await page.waitForTimeout(400);
      const afterConsent = await snapshot(page);
      assert(afterConsent.formGclid === GCLID, "1c: form gclid na toestemming uit geheugen");
      assert(
        typeof afterConsent.clickStorage === "string" && afterConsent.clickStorage.includes(GCLID),
        "1c: localStorage pas na toestemming"
      );
      assert(attachBodies.length >= 1, "1c: browser_ads_attach aangeroepen");
      assert(attachBodies.some((b) => b.includes(GCLID)), "1c: attach bevat gclid");
      assert(attachBodies.every((b) => b.includes("revoke_token")), "1c: attach met revoke_token");
      results.push("OK  no choice → 303 fragment → later ads consent attaches gclid");
      await context.close();
    }

    // 2) Geen cookiekieze na redirect: geen storage, form leeg, fragment gestript.
    {
      await clearContactRateFiles();
      const context = await browser.newContext();
      await context.addInitScript(() => {
        window.__jpwcE4HashAtStart = window.location.hash;
      });
      const page = await context.newPage();
      const attachBodies = [];
      await page.route("**/api/schilders-offline.php**", async (route) => {
        const bodyText = route.request().postData() || "";
        if (bodyText.includes("ads_consent") || route.request().url().includes("browser_ads_attach")) {
          attachBodies.push(bodyText);
        }
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ ok: true }),
        });
      });

      await page.goto(`${server.base}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await fillAndSubmit(page);
      await page.waitForTimeout(200);
      const snap = await snapshot(page);
      assert(snap.contact === "success", "2a: success");
      assert(snap.hashAtStart.includes(GCLID), "2a: fragment overleefde 303");
      assert(snap.clickStorage === null, "2a: geen click localStorage zonder keuze");
      assert(snap.formGclid === "", "2a: form leeg zonder toestemming");
      assert(snap.consentChoice === null, "2a: nog geen keuze");
      assert(attachBodies.length === 0, "2a: geen attach zonder toestemming");
      results.push("OK  no choice after redirect: memory only, no storage/attach");
      await context.close();
    }

    // 3) Weigering op bevestiging: pending attach weg, geen storage, geen attach.
    {
      await clearContactRateFiles();
      const context = await browser.newContext();
      await context.addInitScript(() => {
        window.__jpwcE4HashAtStart = window.location.hash;
      });
      const page = await context.newPage();
      const attachBodies = [];
      await page.route("**/api/schilders-offline.php**", async (route) => {
        const bodyText = route.request().postData() || "";
        if (bodyText.includes("ads_consent") || route.request().url().includes("browser_ads_attach")) {
          attachBodies.push(bodyText);
        }
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ ok: true }),
        });
      });

      await page.goto(`${server.base}${PAGE}?gclid=${GCLID}`, { waitUntil: "domcontentloaded" });
      await fillAndSubmit(page);
      await page.waitForTimeout(150);
      const beforeRefuse = await snapshot(page);
      assert(typeof beforeRefuse.attachPending === "string", "3a: pending vóór weigering");
      assert(beforeRefuse.hashAtStart.includes(GCLID), "3a: fragment was er");

      await setConsent(page, false, false);
      await page.waitForTimeout(250);
      const afterRefuse = await snapshot(page);
      assert(afterRefuse.attachPending === null, "3b: attach pending gewist bij weigering");
      assert(afterRefuse.clickStorage === null, "3b: geen click-storage");
      assert(afterRefuse.formGclid === "", "3b: form leeg");
      assert(attachBodies.length === 0, "3b: geen ads-attach na weigering");
      results.push("OK  refuse after redirect: clears pending, no attach/storage");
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
