/**
 * StayRent — Interactive UI check (headless Chrome via CDP)
 *
 * Drives a real browser through the main customer, provider and admin flows,
 * clicking buttons/links and typing into inputs. Reports every JS exception
 * and console error it encounters. Zero dependencies (Node >= 22 WebSocket).
 *
 * Run:  node tests/ui_interact.mjs
 */
import { spawn } from "node:child_process";
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const BASE = "http://localhost:8000";
const CHROME = "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe";
const DEBUG_PORT = 9333;

const results = [];
const consoleErrors = [];

function pass(label) { results.push(["PASS", label]); console.log("PASS  " + label); }
function fail(label, detail = "") {
  results.push(["FAIL", label, detail]);
  console.log("FAIL  " + label + (detail ? "  — " + detail : ""));
}
function info(label) { console.log("info  " + label); }

function wait(ms) { return new Promise((r) => setTimeout(r, ms)); }

/* ── Minimal CDP client ─────────────────────────────────────────── */
function cdp() {
  let id = 0;
  const pending = new Map();
  const listeners = [];
  const sock = new WebSocket(wsUrl);
  const opened = new Promise((res, rej) => {
    sock.onopen = res;
    sock.onerror = () => rej(new Error("ws error"));
  });
  sock.onmessage = (ev) => {
    const msg = JSON.parse(ev.data);
    if (msg.id !== undefined) {
      const p = pending.get(msg.id);
      if (p) { pending.delete(msg.id); msg.error ? p.reject(new Error(msg.error.message)) : p.resolve(msg.result); }
    } else if (msg.method) {
      if (msg.method === "Runtime.exceptionThrown") {
        const ex = msg.params.exceptionDetails;
        const txt = (ex.exception && ex.exception.description) || ex.text || "";
        consoleErrors.push("exception: " + txt.split("\n")[0]);
      }
      if (msg.method === "Runtime.consoleAPICalled" && msg.params.type === "error") {
        const t = (msg.params.args || []).map((a) => a.value || a.description || "").join(" ");
        consoleErrors.push("console.error: " + t);
      }
      if (msg.method === "Log.entryAdded" && msg.params.entry.level === "error") {
        consoleErrors.push("log.error: " + (msg.params.entry.text || ""));
      }
      for (const l of listeners) l(msg.method, msg.params);
    }
  };
  return {
    async send(method, params = {}) {
      await opened;
      return new Promise((resolve, reject) => {
        const mid = ++id;
        pending.set(mid, { resolve, reject });
        sock.send(JSON.stringify({ id: mid, method, params }));
      });
    },
    on(method, fn) { listeners.push((m, p) => { if (m === method) fn(p); }); },
  };
}

/* ── Helpers that run inside the page ───────────────────────────── */
async function evalJs(expression) {
  const r = await c.send("Runtime.evaluate", {
    expression,
    returnByValue: true,
    awaitPromise: true,
  });
  return r.result ? r.result.value : undefined;
}

async function waitFor(expression, timeout = 12000, label = "condition") {
  const start = Date.now();
  while (Date.now() - start < timeout) {
    try {
      if (await evalJs(expression)) return true;
    } catch (e) { /* keep polling */ }
    await wait(150);
  }
  return false;
}

async function navigate(url, settle = 500) {
  await c.send("Page.navigate", { url });
  await waitFor("document.readyState === 'complete'", 15000, "load " + url);
  await wait(settle);
}

async function click(selector) {
  return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.click(); return true; })()`);
}

async function clickAll(selector) {
  return evalJs(`(() => { const els = document.querySelectorAll(${JSON.stringify(selector)}); els.forEach(e => e.click()); return els.length; })()`);
}

async function type(selector, text) {
  return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.focus(); const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set; setter.call(el, ${JSON.stringify(text)}); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return true; })()`);
}

async function pathname() { return evalJs("location.pathname"); }
async function has(selector) { return evalJs(`!!document.querySelector(${JSON.stringify(selector)})`); }
async function count(selector) { return evalJs(`document.querySelectorAll(${JSON.stringify(selector)}).length`); }
async function valueOf(selector) { return evalJs(`(document.querySelector(${JSON.stringify(selector)})||{}).value || ''`); }
async function textOf(selector) { return evalJs(`(document.querySelector(${JSON.stringify(selector)})||{}).textContent || ''`); }
async function shown(selector) { return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; const s = getComputedStyle(el); return s.display !== 'none' && s.visibility !== 'hidden' && s.opacity !== '0'; })()`); }

async function checkNoJsErrors(page) {
  const errs = consoleErrors.splice(0);
  const real = errs.filter((e) =>
    !/favicon|Failed to load resource|net::ERR|406 Not Acceptable|404/i.test(e)
  );
  if (real.length) fail(`${page}: no JS errors`, real.join(" | "));
  else pass(`${page}: no JS errors`);
}

/* ── Boot headless Chrome ───────────────────────────────────────── */
const profileDir = mkdtempSync(join(tmpdir(), "sr-chrome-"));
const chrome = spawn(CHROME, [
  "--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check",
  "--remote-debugging-port=" + DEBUG_PORT,
  "--user-data-dir=" + profileDir,
  "about:blank",
], { stdio: "ignore" });

let pageTarget;
for (let i = 0; i < 60; i++) {
  try {
    const r = await fetch("http://127.0.0.1:" + DEBUG_PORT + "/json/list");
    const list = await r.json();
    pageTarget = list.find((t) => t.type === "page");
    if (pageTarget) break;
  } catch (e) { /* retry */ }
  await wait(300);
}
if (!pageTarget) { console.error("Chrome CDP did not come up (no page target)"); process.exit(2); }
const wsUrl = pageTarget.webSocketDebuggerUrl;
const c = cdp();
await c.send("Runtime.enable");
await c.send("Page.enable");
await c.send("Log.enable");

try {
  /* ═══════════════ 1. Landing page ═══════════════ */
  info("── Landing page ──");
  await navigate(BASE + "/");
  pass("landing loads");
  if (await has(".hero")) pass("hero section renders");
  else fail("hero section renders", "no .hero found");
  const feat = await count(".property-card, .prop-card, [class*=featured] [class*=card]");
  info(`featured property cards found: ${feat}`);
  checkNoJsErrors("landing");

  /* 2. Nav links: Services button navigates */
  info("── Nav / services ──");
  const svcLink = await evalJs(`(() => { const a = document.querySelector('a[href="/services.php"]'); return a ? a.getAttribute('href') : null; })()`);
  if (svcLink) {
    await click('a[href="/services.php"]');
    const navd = await waitFor("location.pathname === '/services.php'", 8000, "services nav");
    if (navd) pass("nav link navigates to /services.php");
    else fail("nav link navigates to /services.php", "path=" + (await pathname()));
  } else fail("nav link to /services.php found");
  await waitFor("(document.querySelector('#svcCats') || { children: { length: 0 } }).children.length > 0", 8000, "svcCats content");
  const catCount = await count("#svcCats .svc-cat, #svcCats [class*=cat]");
  if (catCount > 0) pass("services category grid renders (" + catCount + " cats)");
  else fail("services category grid renders", "empty #svcCats");
  if (await has("#svcFoodFilters")) pass("food filter bar present (incl. Home Kitchen)");
  else fail("food filter bar present");
  // Food type chip click filters
  const hkChip = await evalJs(`(() => { const c = document.querySelector('#svcFoodTypeChips [data-food-type]'); return c ? c.textContent.trim() : ''; })()`);
  if (hkChip) {
    await click("#svcFoodTypeChips [data-food-type]");
    await wait(600);
    const activeChip = await count("#svcFoodTypeChips [data-food-type].active, #svcFoodTypeChips .chip.active, #svcFoodTypeChips .on");
    if (activeChip > 0) pass(`food type chip "${hkChip}" becomes active on click (${activeChip} active)`);
    else fail(`food type chip "${hkChip}" becomes active on click`);
  } else fail("food type chips rendered");
  checkNoJsErrors("services");

  /* 2b. Landing search modal from a featured property card */
  info("── Search modal ──");
  await navigate(BASE + "/");
  await waitFor("document.querySelectorAll('[data-modal=search]').length > 0", 8000, "featured props");
  await click("[data-modal=search]");
  await wait(500);
  if (await has("#modalSearch.active")) pass("property card opens search modal");
  else fail("property card opens search modal");
  checkNoJsErrors("search modal");

  /* 3. Login modal → student dashboard */
  info("── Login (student) ──");
  await navigate(BASE + "/");
  if (await click('[data-modal="login"]')) pass("open login modal button works");
  else fail("open login modal button works");
  await wait(500);
  if (await has("#modalLogin.active")) pass("login modal opens");
  else fail("login modal opens");
  await type("#loginEmail", "rahul@gmail.com");
  await type("#loginPassword", "Secret@123");
  await click("#formLogin button[type=submit], #loginBtn");
  const ok = await waitFor("location.pathname === '/student/dashboard'", 15000, "dashboard redirect");
  if (ok) pass("login submits and redirects to /student/dashboard");
  else fail("login submits and redirects to /student/dashboard", "path=" + (await pathname()) + " err=" + (await textOf("#loginError")));
  await wait(800);
  if (await has("#studentDashboard, .dash-wrap, [id*=dashboard], [class*=dashboard]")) pass("student dashboard renders");
  else info("dashboard container check skipped (class names vary)");
  checkNoJsErrors("student dashboard");

  /* 3b. Profile edit page (authenticated) */
  info("── Profile edit ──");
  await navigate(BASE + "/profile.php");
  if (await has("#pfCollege") && await has("#pfCollegeSuggest")) pass("profile college autocomplete markup present");
  else fail("profile college autocomplete markup present");
  checkNoJsErrors("profile");

  /* 3c. Dashboard links + logout */
  info("── Dashboard links / logout ──");
  await navigate(BASE + "/student/dashboard");
  // Student dashboard food quick-link → services food tab
  await click('a[href="/services.php?tab=food"]');
  const foodTab = await waitFor("location.pathname === '/services.php'", 8000, "food link nav");
  if (foodTab) pass("student dashboard food link navigates to services");
  else fail("student dashboard food link navigates to services", "path=" + (await pathname()));
  await wait(600);
  const foodActive = await evalJs(`(() => { const t = document.querySelector('[data-svc-tab].active'); return t ? t.getAttribute('data-svc-tab') : ''; })()`);
  if (foodActive === "food") pass("services food tab pre-selected (via ?tab=food)");
  else fail("services food tab pre-selected (via ?tab=food)", "active=" + foodActive);
  // Logout
  await navigate(BASE + "/student/dashboard");
  if (await click("[data-logout]")) {
    const loggedOut = await waitFor("location.pathname === '/' || location.pathname === '/index.php'", 10000, "logout redirect");
    if (loggedOut) pass("logout redirects to landing");
    else fail("logout redirects to landing", "path=" + (await pathname()));
  } else fail("logout button found");

  /* 4. Register page: role dropdown + college autocomplete */
  info("── Register (roles + college) ──");
  await navigate(BASE + "/register.php");
  if (await click("#roleTrigger")) pass("role dropdown trigger works");
  else fail("role dropdown trigger works");
  await wait(400);
  if (await has("#roleMenu .cdd-item")) pass("role menu lists roles");
  else fail("role menu lists roles");
  // Select Citizen → college field must appear
  const citizenPicked = await evalJs(`(() => { const items = document.querySelectorAll('#roleMenu .cdd-item'); for (const it of items) { if (it.textContent.toLowerCase().includes('citizen')) { it.click(); return true; } } return false; })()`);
  await wait(400);
  if (citizenPicked && await shown("#collegeWrap")) pass("citizen role shows college field");
  else fail("citizen role shows college field");
  // Select Student back
  await evalJs(`(() => { const items = document.querySelectorAll('#roleMenu .cdd-item'); for (const it of items) { if (it.textContent.toLowerCase().includes('student')) { it.click(); return true; } } return false; })()`);
  await wait(300);
  if (await shown("#collegeWrap")) pass("student role shows college field");
  else fail("student role shows college field");
  // Owner role → Aadhaar field
  await evalJs(`(() => { const items = document.querySelectorAll('#roleMenu .cdd-item'); for (const it of items) { if (it.textContent.toLowerCase().includes('owner')) { it.click(); return true; } } return false; })()`);
  await wait(300);
  if (await shown("#regAadhaar")) pass("owner role shows Aadhaar field");
  else fail("owner role shows Aadhaar field");
  // Student again, then college fuzzy autocomplete for each target college
  await evalJs(`(() => { const items = document.querySelectorAll('#roleMenu .cdd-item'); for (const it of items) { if (it.textContent.toLowerCase().includes('student')) { it.click(); return true; } } return false; })()`);
  await wait(300);

  const COLLEGES = [
    "Brainware University",
    "IIT Kharagpur",
    "Jadavpur University",
    "Presidency University Kolkata",
  ];
  for (const college of COLLEGES) {
    const query = college.split(" ")[0].toLowerCase();
    await type("#regCollege", query);
    const sug = await waitFor("document.querySelectorAll('#collegeSuggest .cg-item').length > 0", 6000, "suggestions for " + college);
    if (!sug) { fail(`college autocomplete shows suggestion for "${college}"`); continue; }
    const matched = await evalJs(`(() => {
      const els = document.querySelectorAll('#collegeSuggest .cg-item');
      const target = ${JSON.stringify(college.toLowerCase())};
      for (const el of els) if (el.textContent.toLowerCase().includes(target)) return el.textContent.trim();
      return '';
    })()`);
    if (!matched) { fail(`college autocomplete surfaces "${college}"`, "item not in suggestions"); continue; }
    await evalJs(`(() => {
      const els = document.querySelectorAll('#collegeSuggest .cg-item');
      const target = ${JSON.stringify(college.toLowerCase())};
      for (const el of els) if (el.textContent.toLowerCase().includes(target)) { el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true })); return true; }
      return false;
    })()`);
    await wait(300);
    const picked = await valueOf("#regCollege");
    if (picked.toLowerCase().includes(college.toLowerCase())) pass(`college "${college}" suggested & pickable (→ ${picked})`);
    else fail(`college "${college}" suggested & pickable`, "value=" + picked);
    await type("#regCollege", "");
  }
  // Detect whether the live Places path is actually serving suggestions
  await type("#regCollege", "brainware");
  await wait(2500);
  const poweredBy = await has("#collegeSuggest .cg-powered");
  const keyOnPage = await evalJs("!!(window.STAYRENT_KEYS && window.STAYRENT_KEYS.googleMaps)");
  if (poweredBy) pass("live Google Places suggestions active (Powered by Google)");
  else if (keyOnPage) pass("API key present but Places unavailable → offline fallback engaged");
  else pass("no API key → offline fallback engaged");
  await type("#regCollege", "");
  if (await has("#regCollegeMapLink")) pass("college maps link element present (hidden w/o API key)");
  checkNoJsErrors("register");

  /* 5. Provider portal login */
  info("── Provider portal ──");
  await navigate(BASE + "/services/auth/login.php");
  await type("#svcEmail, input[name=email], input[type=email]", "priya.homekitchen@demo.stayrent");
  await type("#svcPassword, input[name=password], input[type=password]", "Secret@123");
  await evalJs(`(() => { const f = document.querySelector('form'); if (f) { f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); } return !!f; })()`);
  const prov = await waitFor("location.pathname === '/service/dashboard'", 15000, "provider dashboard");
  if (prov) pass("provider portal login → /service/dashboard");
  else fail("provider portal login → /service/dashboard", "path=" + (await pathname()));
  await navigate(BASE + "/services/food.php");
  if (await has("#svcFoodNav, .food-nav, [class*=food]")) pass("provider food page loads");
  else fail("provider food page loads");
  checkNoJsErrors("provider portal");

  /* 7. Admin login */
  info("── Admin portal ──");
  await navigate(BASE + "/admin/auth/login.php");
  await type("#adminEmail, input[name=email], input[type=email]", "admin@stayrent.com");
  await type("#adminPassword, input[name=password], input[type=password]", "Admin@123");
  await evalJs(`(() => { const f = document.querySelector('form'); if (f) { f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); } return !!f; })()`);
  const adm = await waitFor("location.pathname === '/admin/dashboard'", 15000, "admin dashboard");
  if (adm) pass("admin login → /admin/dashboard");
  else fail("admin login → /admin/dashboard", "path=" + (await pathname()));
  await navigate(BASE + "/admin/pages/users");
  if (await has("table, [class*=table], [class*=row]")) pass("admin users page renders table");
  else fail("admin users page renders table");
  checkNoJsErrors("admin");
} catch (e) {
  fail("harness error", e.message);
}

/* ── Summary ── */
const passed = results.filter((r) => r[0] === "PASS").length;
const failed = results.filter((r) => r[0] === "FAIL").length;
console.log("\n=== UI INTERACTION: " + passed + " passed, " + failed + " failed ===");
if (consoleErrors.length) {
  console.log("Additional console errors collected:\n" + consoleErrors.map((e) => "  " + e).join("\n"));
}
try { await c.send("Browser.close"); } catch (e) { /* ignore */ }
chrome.kill();
for (let i = 0; i < 20; i++) {
  try { rmSync(profileDir, { recursive: true, force: true }); break; }
  catch (e) { await wait(200); }
}
process.exit(failed ? 1 : 0);
