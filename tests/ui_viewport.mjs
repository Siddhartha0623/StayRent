/**
 * StayRent — Phase 7: Responsive / viewport UI check (headless Chrome via CDP).
 *
 * Verifies no horizontal overflow on the key public/auth/portal/admin pages at
 * 1440 / 1024 / 768 / 390 widths, plus mobile nav toggle, modal fit, browser
 * back, refresh persistence, and dark-mode persistence.
 *
 * Run:  node tests/ui_viewport.mjs
 * Requires: dev server up, admin@stayrent.com/Admin@123 + rahul@gmail.com/Secret@123
 *           + priya.homekitchen@demo.stayrent/Secret@123 seed accounts.
 */
import { spawn } from "node:child_process";
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const BASE = "http://localhost:8000";
const CHROME = "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe";
const DEBUG_PORT = 9334;

const results = [];
const consoleErrors = [];

function pass(label) { results.push(["PASS", label]); console.log("PASS  " + label); }
function fail(label, detail = "") { results.push(["FAIL", label, detail]); console.log("FAIL  " + label + (detail ? "  — " + detail : "")); }
function info(label) { console.log("info  " + label); }
function wait(ms) { return new Promise((r) => setTimeout(r, ms)); }

/* ── Minimal CDP client ─────────────────────────────────────────── */
function cdp() {
  let id = 0;
  const pending = new Map();
  const listeners = [];
  const sock = new WebSocket(wsUrl);
  const opened = new Promise((res, rej) => { sock.onopen = res; sock.onerror = () => rej(new Error("ws error")); });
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

async function evalJs(expression) {
  const r = await c.send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
  return r.result ? r.result.value : undefined;
}
async function waitFor(expression, timeout = 12000, label = "condition") {
  const start = Date.now();
  while (Date.now() - start < timeout) {
    try { if (await evalJs(expression)) return true; } catch (e) { /* poll */ }
    await wait(150);
  }
  return false;
}
async function navigate(url, settle = 600) {
  await c.send("Page.navigate", { url });
  await waitFor("document.readyState === 'complete'", 15000, "load " + url);
  await wait(settle);
}
async function reload(settle = 600) {
  await c.send("Page.reload", { ignoreCache: true });
  await waitFor("document.readyState === 'complete'", 15000, "reload");
  await wait(settle);
}
async function setViewport(w, h = 900) {
  await c.send("Emulation.setDeviceMetricsOverride", { width: w, height: h, deviceScaleFactor: 1, mobile: false });
}
async function click(selector) {
  return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.click(); return true; })()`);
}
async function type(selector, text) {
  return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.focus(); const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set; setter.call(el, ${JSON.stringify(text)}); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return true; })()`);
}
async function has(selector) { return evalJs(`!!document.querySelector(${JSON.stringify(selector)})`); }
async function pathname() { return evalJs("location.pathname"); }
async function textOf(selector) { return evalJs(`(document.querySelector(${JSON.stringify(selector)})||{}).textContent || ''`); }

async function dismissIntro() {
  await evalJs(`(function(){ var p=document.getElementById('pageIntro'); if(p){ p.classList.add('done'); document.body.style.overflow=''; } })()`);
}

function checkNoJsErrors(page) {
  const errs = consoleErrors.splice(0);
  const real = errs.filter((e) => !/favicon|Failed to load resource|net::ERR|406 Not Acceptable|404/i.test(e));
  if (real.length) fail(`${page}: no JS errors`, real.join(" | "));
  else pass(`${page}: no JS errors`);
}

async function noOverflow(page, width) {
  const v = await evalJs("({ sw: document.documentElement.scrollWidth, iw: window.innerWidth })");
  const ok = v.sw <= v.iw + 4;
  if (ok) pass(`${page} @${width}px: no horizontal overflow`);
  else fail(`${page} @${width}px: no horizontal overflow`, `scrollWidth=${v.sw} innerWidth=${v.iw}`);
}

/* ── Boot headless Chrome ───────────────────────────────────────── */
const profileDir = mkdtempSync(join(tmpdir(), "sr-vp-"));
const chrome = spawn(CHROME, [
  "--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check",
  "--remote-debugging-port=" + DEBUG_PORT, "--user-data-dir=" + profileDir, "about:blank",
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
await c.send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

const WIDTHS = [1440, 1024, 768, 390];
const PUBLIC = [
  ["/", "landing"],
  ["/services.php", "services"],
  ["/register.php", "register"],
  ["/pages/about.php", "about"],
  ["/pages/contact.php", "contact"],
  ["/pages/terms.php", "terms"],
  ["/pages/privacy.php", "privacy"],
  ["/student/dashboard", "student dash (anon shell)"],
  ["/owner/dashboard", "owner dash (anon shell)"],
  ["/service/dashboard", "service dash (anon shell)"],
];

try {
  /* ═══════════════ 1. Public + anon-shell pages at all widths ═══════════════ */
  info("── Responsive matrix: public pages ──");
  for (const [path, label] of PUBLIC) {
    for (const w of WIDTHS) {
      await setViewport(w);
      await navigate(BASE + path);
      await dismissIntro();
      await noOverflow(label, w);
    }
  }

  /* ═══════════════ 2. Anonymous dashboard guard ═══════════════ */
  info("── Anonymous dashboard guard ──");
  await setViewport(390);
  await navigate(BASE + "/student/dashboard");
  await dismissIntro();
  const anonPath = await pathname();
  if (anonPath === "/" || anonPath === "/index.php") pass("anonymous /student/dashboard redirects to landing");
  else fail("anonymous /student/dashboard redirects to landing", "path=" + anonPath);

  /* ═══════════════ 3. Modal fit at 390px ═══════════════ */
  info("── Modal fit (mobile) ──");
  await navigate(BASE + "/");
  await dismissIntro();
  await click('[data-modal="login"]');
  await wait(500);
  const modalFit = await evalJs("(() => { const b = document.querySelector('#modalLogin .modal-box'); if (!b) return null; const r = b.getBoundingClientRect(); return { left: r.left, right: r.right, iw: window.innerWidth }; })()");
  if (modalFit && modalFit.left >= 0 && modalFit.right <= modalFit.iw + 2) pass("login modal fits viewport at 390px");
  else fail("login modal fits viewport at 390px", JSON.stringify(modalFit));
  checkNoJsErrors("modal");

  /* ═══════════════ 4. Browser back navigation ═══════════════ */
  info("── Browser back ──");
  await navigate(BASE + "/");
  await dismissIntro();
  await navigate(BASE + "/services.php");
  await evalJs("history.back()");
  const backOk = await waitFor("location.pathname === '/'", 8000, "back to landing");
  if (backOk) pass("browser back returns to landing from /services.php");
  else fail("browser back returns to landing from /services.php", "path=" + (await pathname()));

  /* ═══════════════ 5. Student login → dashboard refresh persistence ═══════════════ */
  info("── Refresh persistence (student) ──");
  await setViewport(1440);
  await navigate(BASE + "/");
  await dismissIntro();
  await click('[data-modal="login"]');
  await wait(500);
  await type("#loginEmail", "rahul@gmail.com");
  await type("#loginPassword", "Secret@123");
  await click("#formLogin button[type=submit], #loginBtn");
  const dash = await waitFor("location.pathname === '/student/dashboard'", 15000, "student dashboard");
  if (dash) pass("student login → /student/dashboard");
  else fail("student login → /student/dashboard", "path=" + (await pathname()) + " err=" + (await textOf("#loginError")));
  const tokBefore = await evalJs("localStorage.getItem('stayrent_user') || ''");
  await reload();
  const stillDash = await waitFor("location.pathname === '/student/dashboard'", 10000, "dashboard after refresh");
  const tokAfter = await evalJs("localStorage.getItem('stayrent_user') || ''");
  if (stillDash && tokAfter === tokBefore && tokAfter !== "") pass("refresh keeps student auth (user + dashboard)");
  else fail("refresh keeps student auth (user + dashboard)", `path=${await pathname()} tok=${tokAfter ? "set" : "gone"}`);
  // Student dashboard at mobile width (authenticated)
  await setViewport(390);
  await reload();
  await noOverflow("student dash (auth)", 390);
  checkNoJsErrors("student dashboard");
  // Mobile nav toggle on the authenticated dashboard
  if (await has("#navToggle")) {
    if (await evalJs("(() => { const b = document.getElementById('navToggle'); return getComputedStyle(b).display !== 'none'; })()")) {
      await click("#navToggle");
      await wait(400);
      const opened = await evalJs("document.getElementById('navMenuMobile').classList.contains('open')");
      if (opened) pass("mobile nav toggle opens menu at 390px");
      else fail("mobile nav toggle opens menu at 390px");
      await click("#navToggle");
      await wait(400);
      const closed = !(await evalJs("document.getElementById('navMenuMobile').classList.contains('open')"));
      if (closed) pass("mobile nav toggle closes menu at 390px");
      else fail("mobile nav toggle closes menu at 390px");
    } else fail("mobile nav toggle visible at 390px", "display:none");
  } else fail("mobile nav toggle present on authenticated dashboard", "toggle missing");
  // Logout
  await setViewport(1440);
  await navigate(BASE + "/student/dashboard");
  if (await click("[data-logout]")) {
    const lo = await waitFor("location.pathname === '/' || location.pathname === '/index.php'", 10000, "logout");
    if (lo) pass("student logout returns to landing");
    else fail("student logout returns to landing", "path=" + (await pathname()));
  } else fail("student logout button found");

  /* ═══════════════ 6. Provider portal ═══════════════ */
  info("── Provider portal responsive ──");
  await navigate(BASE + "/services/auth/login.php");
  await noOverflow("provider login", 390);
  await setViewport(1440);
  await type("#svcEmail, input[name=email], input[type=email]", "priya.homekitchen@demo.stayrent");
  await type("#svcPassword, input[name=password], input[type=password]", "Secret@123");
  await evalJs(`(() => { const f = document.querySelector('form'); if (f) { f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); } return !!f; })()`);
  const prov = await waitFor("location.pathname === '/service/dashboard'", 15000, "provider dashboard");
  if (prov) pass("provider portal login → /service/dashboard");
  else fail("provider portal login → /service/dashboard", "path=" + (await pathname()));
  await setViewport(390);
  await navigate(BASE + "/service/dashboard");
  await noOverflow("service dash (auth)", 390);
  await navigate(BASE + "/services/food.php");
  await noOverflow("provider food page", 390);
  checkNoJsErrors("provider portal");

  /* ═══════════════ 7. Admin portal + dark mode ═══════════════ */
  info("── Admin portal + dark mode ──");
  await setViewport(1440);
  await navigate(BASE + "/admin/auth/login.php");
  // Dark mode toggle on admin login page
  if (await has(".theme-toggle")) {
    await click(".theme-toggle");
    await wait(400);
    const dark = await evalJs("document.documentElement.getAttribute('data-theme') === 'dark'");
    if (dark) pass("admin dark mode toggle sets data-theme=dark");
    else fail("admin dark mode toggle sets data-theme=dark");
    await reload();
    const persisted = await evalJs("document.documentElement.getAttribute('data-theme') === 'dark'");
    if (persisted) pass("admin dark mode persists across reload");
    else fail("admin dark mode persists across reload");
    // Reset to light for other checks
    await click(".theme-toggle");
  } else fail("admin theme toggle present");
  await type("#adminEmail, input[name=email], input[type=email]", "admin@stayrent.com");
  await type("#adminPassword, input[name=password], input[type=password]", "Admin@123");
  await evalJs(`(() => { const f = document.querySelector('form'); if (f) { f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); } return !!f; })()`);
  const adm = await waitFor("location.pathname === '/admin/dashboard'", 15000, "admin dashboard");
  if (adm) pass("admin login → /admin/dashboard");
  else fail("admin login → /admin/dashboard", "path=" + (await pathname()));
  for (const w of [1440, 390]) {
    await setViewport(w);
    await navigate(BASE + "/admin/pages/users");
    await noOverflow("admin users", w);
    await navigate(BASE + "/admin/pages/properties");
    await noOverflow("admin properties", w);
  }
  checkNoJsErrors("admin");
} catch (e) {
  fail("harness error", e.message);
}

/* ── Summary ── */
const passed = results.filter((r) => r[0] === "PASS").length;
const failed = results.filter((r) => r[0] === "FAIL").length;
console.log("\n=== UI VIEWPORT: " + passed + " passed, " + failed + " failed ===");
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
