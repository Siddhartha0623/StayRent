/**
 * StayRent — Light/Dark theme check (headless Chrome via CDP)
 *
 * Requirement: the PUBLIC StayRent website / home page MUST always open in
 * Light Mode on first load AND on every refresh — even when a dark preference
 * is saved (localStorage/sessionStorage) or the OS is dark. No dark flash
 * before Light renders. The user may still toggle Light<->Dark after load.
 * Non-home public pages (which are authored dark) keep their dark look.
 *
 * Verifies on the landing page:
 *  - first visit defaults to LIGHT (no data-theme, light computed styles)
 *  - toggle switches to DARK, but a reload comes back LIGHT (never restored)
 *  - a saved 'dark' preference is IGNORED on load (only clicks switch to dark)
 *  - toggle switches back to LIGHT
 *  - mobile nav toggle works too
 *  - representative sections (navbar, headings, cards, footer, search modal) render light
 *  - hero device mockup renders LIGHT (white phone, light cards, teal verified badge)
 *    and stays DARK (navy phone) when the user toggles Dark Mode
 *  - services.php stays dark (authored dark, pinned) — not affected by the light change
 *  - Contact Us subject custom dropdown options are readable in BOTH Light and Dark themes
 *  - served home HTML contains no localStorage-theme init and no prefers-color-scheme
 *
 * Run:  node tests/ui_theme.mjs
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
function fail(label, detail = "") {
  results.push(["FAIL", label, detail]);
  console.log("FAIL  " + label + (detail ? "  — " + detail : ""));
}
function info(label) { console.log("info  " + label); }
function wait(ms) { return new Promise((r) => setTimeout(r, ms)); }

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
async function waitFor(expression, timeout = 12000) {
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
async function click(selector) {
  return evalJs(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (!el) return false; el.click(); return true; })()`);
}
async function themeState() {
  return evalJs(`(() => {
    const s = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : null; };
    return {
      attr: document.documentElement.getAttribute('data-theme'),
      stored: localStorage.getItem('theme'),
      sess: sessionStorage.getItem('theme'),
      bodyBg: s('body', 'backgroundColor'),
      bodyColor: s('body', 'color'),
      headingColor: s('.sec-head h2', 'color'),
      cardBg: s('.prop-card', 'backgroundColor'),
      footerHeadingColor: s('.footer-brand h3', 'color'),
      sunVisible: s('.nav-actions-wrap .theme-toggle .icon-sun', 'display') !== 'none',
      moonVisible: s('.nav-actions-wrap .theme-toggle .icon-moon', 'display') !== 'none',
      toggleCount: document.querySelectorAll('[data-theme-toggle]').length
    };
  })()`);
}

info("── Boot headless Chrome (fresh profile) ──");
const profileDir = mkdtempSync(join(tmpdir(), "sr-theme-"));
const chrome = spawn(CHROME, [
  "--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check",
  "--force-dark-mode=false",
  "--remote-debugging-port=" + DEBUG_PORT,
  "--user-data-dir=" + profileDir,
  "about:blank",
], { stdio: "ignore" });

let pageTarget;
for (let i = 0; i < 60; i++) {
  try {
    const list = await (await fetch("http://127.0.0.1:" + DEBUG_PORT + "/json/list")).json();
    pageTarget = list.find((t) => t.type === "page");
    if (pageTarget) break;
  } catch (e) { /* retry */ }
  await wait(300);
}
if (!pageTarget) { console.error("Chrome CDP did not come up"); process.exit(2); }
const wsUrl = pageTarget.webSocketDebuggerUrl;
const c = cdp();
await c.send("Runtime.enable");
await c.send("Page.enable");

try {
  /* ── 1. Fresh visit defaults to light ── */
  info("── Default = Light ──");
  await navigate(BASE + "/");
  let t = await themeState();
  if (t.attr === null) pass("no data-theme on first visit (default light)");
  else fail("no data-theme on first visit", "attr=" + t.attr);
  if (t.bodyBg === "rgb(241, 244, 249)") pass("body background is light (F1F4F9)");
  else fail("body background is light", "got " + t.bodyBg);
  if (t.bodyColor === "rgb(30, 41, 59)") pass("body text is dark (#1E293B)");
  else fail("body text is dark", "got " + t.bodyColor);
  if (t.headingColor === "rgb(15, 23, 42)") pass("section heading is dark (#0F172A)");
  else fail("section heading is dark", "got " + t.headingColor);
  if (t.cardBg === "rgb(255, 255, 255)") pass("property card is white");
  else fail("property card is white", "got " + t.cardBg);
  if (t.footerHeadingColor === "rgb(15, 23, 42)") pass("footer heading is dark");
  else fail("footer heading is dark", "got " + t.footerHeadingColor);
  if (t.moonVisible === true && t.sunVisible === false) pass("toggle shows moon in light mode");
  else fail("toggle shows moon in light mode", `sun=${t.sunVisible} moon=${t.moonVisible}`);
  if (t.toggleCount === 2) pass("toggle present in desktop + mobile nav");
  else fail("toggle present in desktop + mobile nav", "count=" + t.toggleCount);
  if (consoleErrors.length === 0) pass("no JS errors on light page");
  else fail("no JS errors on light page", consoleErrors.join(" | "));

  /* ── 2. Toggle -> dark (user click only source of dark) ── */
  info("── Toggle to Dark ──");
  await click("[data-theme-toggle]");
  await wait(300);
  t = await themeState();
  if (t.attr === "dark") pass("clicking toggle sets data-theme=dark");
  else fail("clicking toggle sets data-theme=dark", "attr=" + t.attr);
  if (t.stored === "dark") pass("dark preference persisted to localStorage");
  else fail("dark preference persisted", "stored=" + t.stored);
  if (t.sess === "dark") pass("dark preference persisted to sessionStorage");
  else fail("dark preference persisted to sessionStorage", "sess=" + t.sess);
  if (t.bodyBg === "rgb(15, 23, 42)") pass("body background is dark (#0F172A)");
  else fail("body background is dark", "got " + t.bodyBg);
  if (t.bodyColor === "rgb(226, 232, 240)") pass("body text is light (#e2e8f0)");
  else fail("body text is light", "got " + t.bodyColor);
  if (t.headingColor === "rgb(255, 255, 255)") pass("section heading is white");
  else fail("section heading is white", "got " + t.headingColor);
  if (t.sunVisible === true && t.moonVisible === false) pass("toggle shows sun in dark mode");
  else fail("toggle shows sun in dark mode", `sun=${t.sunVisible} moon=${t.moonVisible}`);
  const darkHero = await evalJs(`(() => {
    const s = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : null; };
    return {
      mockBg: s('.phone-mock', 'backgroundImage'),
      cardBg: s('.ps-card', 'backgroundColor'),
      bookingStrong: s('.ps-booking strong', 'color')
    };
  })()`);
  if (darkHero.mockBg && darkHero.mockBg.includes("rgba(30, 41, 59")) pass("dark mode keeps navy phone body");
  else fail("dark mode keeps navy phone body", "got " + darkHero.mockBg);
  if (darkHero.cardBg === "rgba(255, 255, 255, 0.04)") pass("dark mode keeps dark phone cards");
  else fail("dark mode keeps dark phone cards", "got " + darkHero.cardBg);
  if (darkHero.bookingStrong === "rgb(255, 255, 255)") pass("dark mode keeps white booking title");
  else fail("dark mode keeps white booking title", "got " + darkHero.bookingStrong);

  /* ── 3. Reload comes back LIGHT (dark must NOT be restored) ── */
  info("── Home always reloads Light ──");
  await navigate(BASE + "/");
  t = await themeState();
  if (t.attr === null || t.attr !== "dark") pass("reload does NOT restore saved dark (home always light)");
  else fail("reload does NOT restore saved dark", "attr=" + t.attr);
  if (t.bodyBg === "rgb(241, 244, 249)") pass("light background applied after reload");
  else fail("light background applied after reload", "got " + t.bodyBg);
  if (t.stored === "dark") pass("saved dark preference remains stored but is ignored on load");
  else fail("saved dark preference remains stored", "stored=" + t.stored);

  /* ── 4. Toggle still works after reload-to-light ── */
  info("── Toggle after reload (light) ──");
  await click("[data-theme-toggle]");
  await wait(300);
  t = await themeState();
  if (t.attr === "dark" && t.stored === "dark") pass("toggle re-applies dark after reload (user action)");
  else fail("toggle re-applies dark after reload", JSON.stringify({ a: t.attr, s: t.stored }));
  await click("[data-theme-toggle]");
  await wait(300);
  t = await themeState();
  if (t.attr === null && t.stored === "light") pass("toggle returns to light + saves preference");
  else fail("toggle returns to light + saves preference", JSON.stringify({ a: t.attr, s: t.stored }));
  await navigate(BASE + "/");
  t = await themeState();
  if (t.attr === null && t.bodyBg === "rgb(241, 244, 249)") pass("light persists through reload");
  else fail("light persists through reload", "attr=" + t.attr + " bg=" + t.bodyBg);

  /* ── 5. Explicit 'dark' preference is IGNORED on home load ── */
  info("── Saved dark preference ignored on load ──");
  await evalJs("localStorage.setItem('theme', 'dark'); sessionStorage.setItem('theme', 'dark')");
  await navigate(BASE + "/");
  t = await themeState();
  if (t.attr !== "dark" && t.bodyBg === "rgb(241, 244, 249)")
    pass("saved dark (localStorage+session) does NOT apply on load — home stays light");
  else fail("saved dark does NOT apply on load", "attr=" + t.attr + " bg=" + t.bodyBg);
  await evalJs("localStorage.removeItem('theme'); sessionStorage.removeItem('theme')");
  await navigate(BASE + "/");
  t = await themeState();
  if (t.attr === null && t.bodyBg === "rgb(241, 244, 249)") pass("clearing preference returns to light");
  else fail("clearing preference returns to light", "attr=" + t.attr + " bg=" + t.bodyBg);

  /* ── 6. Mobile toggle ── */
  info("── Mobile nav toggle ──");
  await click(".nav-actions-mobile > .theme-toggle");
  await wait(200);
  t = await themeState();
  if (t.attr === "dark") pass("mobile toggle switches to dark");
  else fail("mobile toggle switches to dark", "attr=" + t.attr);
  await click(".nav-actions-mobile > .theme-toggle");
  await wait(200);
  t = await themeState();
  if (t.attr === null && t.stored === "light") pass("mobile toggle switches back to light");
  else fail("mobile toggle switches back to light", "attr=" + t.attr + " stored=" + t.stored);

  /* ── 7. Search modal renders with light surfaces ── */
  info("── Search modal in light ──");
  await click("[data-modal=search]");
  await wait(700);
  const srchBg = await evalJs(`(() => { const el = document.querySelector('.srch-city-input'); return el ? getComputedStyle(el).backgroundColor : null; })()`);
  const modalCheck = await evalJs(`!!document.querySelector('.srch-city-input')`);
  if (modalCheck && srchBg === "rgb(248, 250, 252)") pass("search input renders light (F8FAFC)");
  else fail("search input renders light", "bg=" + srchBg);
  const chipColor = await evalJs(`(() => { const el = document.querySelector('.srch-chip'); return el ? getComputedStyle(el).color : null; })()`);
  if (chipColor === "rgb(71, 85, 105)") pass("search chips render dark-on-light");
  else fail("search chips render dark-on-light", "color=" + chipColor);

  /* ── 8. Extended light-mode audit (contrast surfaces) ── */
  info("── Extended light audit ──");
  const audit = await evalJs(`(() => {
    const pick = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : null; };
    return {
      navbar: pick('.navbar', 'backgroundColor'),
      navLink: pick('.nav-links a:not(.active)', 'color'),
      btnGlass: pick('.btn-glass', 'color'),
      heroLine: pick('.hero-line', 'color'),
      trustedLogo: pick('.trusted-group span', 'color'),
      stepH: pick('.step h3', 'color'),
      fCard: pick('.f-card', 'backgroundColor'),
      sCardH: pick('.s-card h3', 'color'),
      aboutTitle: pick('.about-title', 'color'),
      contactCard: pick('.contact-info-card', 'backgroundColor'),
      footerLink: pick('.footer-col ul li a', 'color'),
      footerSocial: pick('.footer-social a', 'color'),
      reviewText: pick('.r-card p', 'color')
    };
  })()`);
  if (audit.navbar === "rgba(255, 255, 255, 0.72)") pass("navbar translucent white in light");
  else fail("navbar translucent white in light", "got " + audit.navbar);
  if (audit.navLink === "rgb(71, 85, 105)") pass("nav links readable slate");
  else fail("nav links readable slate", "got " + audit.navLink);
  if (audit.btnGlass === "rgb(31, 41, 55)") pass("glass button dark text");
  else fail("glass button dark text", "got " + audit.btnGlass);
  if (audit.heroLine === "rgb(15, 23, 42)") pass("hero headline dark");
  else fail("hero headline dark", "got " + audit.heroLine);
  if (audit.stepH === "rgb(15, 23, 42)") pass("how-it-works heading dark");
  else fail("how-it-works heading dark", "got " + audit.stepH);
  if (audit.fCard === "rgb(255, 255, 255)") pass("feature card white");
  else fail("feature card white", "got " + audit.fCard);
  if (audit.aboutTitle === "rgb(15, 23, 42)") pass("about title dark");
  else fail("about title dark", "got " + audit.aboutTitle);
  if (audit.contactCard === "rgb(255, 255, 255)") pass("contact card white");
  else fail("contact card white", "got " + audit.contactCard);
  if (audit.reviewText === "rgb(91, 107, 132)") pass("review text readable slate");
  else fail("review text readable slate", "got " + audit.reviewText);
  if (audit.footerLink === "rgb(100, 116, 139)") pass("footer links readable slate");
  else fail("footer links readable slate", "got " + audit.footerLink);
  if (audit.heroLine !== "rgb(255, 255, 255)" && audit.trustedLogo && /rgba\(15, 23, 42/.test(audit.trustedLogo))
    pass("trusted marquee text darkened");
  else fail("trusted marquee text darkened", "got " + audit.trustedLogo);

  /* ── 9. Hero illustration renders LIGHT (device mockup) ── */
  info("── Hero mockup in Light ──");
  const hero = await evalJs(`(() => {
    const s = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : null; };
    return {
      mockBg: s('.phone-mock', 'backgroundImage'),
      searchBg: s('.ps-search', 'backgroundColor'),
      psCardBg: s('.ps-card', 'backgroundColor'),
      psName: s('.ps-card-info strong', 'color'),
      bookingBg: s('.ps-booking', 'backgroundColor'),
      bookingStrong: s('.ps-booking strong', 'color'),
      bookingIcon: s('.ps-booking i', 'color'),
      floatBg: s('.float-card', 'backgroundColor'),
      fcName: s('.fc-info strong', 'color'),
      fcPrice: s('.fc-price', 'color'),
      badgeColor: s('.float-badge', 'color'),
      navColor: s('.ps-nav', 'color')
    };
  })()`);
  if (hero.mockBg && hero.mockBg.includes("rgb(255, 255, 255)")) pass("phone body is light gradient");
  else fail("phone body is light gradient", "got " + hero.mockBg);
  if (hero.searchBg === "rgb(241, 244, 249)") pass("in-phone search bar light gray");
  else fail("in-phone search bar light gray", "got " + hero.searchBg);
  if (hero.psCardBg === "rgb(255, 255, 255)") pass("in-phone property cards white");
  else fail("in-phone property cards white", "got " + hero.psCardBg);
  if (hero.psName === "rgb(15, 23, 42)") pass("in-phone property name dark (readable)");
  else fail("in-phone property name dark", "got " + hero.psName);
  if (hero.bookingBg === "rgb(255, 255, 255)") pass("booking confirmation surface is white card");
  else fail("booking confirmation surface is white card", "got " + hero.bookingBg);
  if (hero.bookingStrong === "rgb(15, 23, 42)") pass("booking title dark on light card");
  else fail("booking title dark on light card", "got " + hero.bookingStrong);
  if (hero.bookingIcon === "rgb(13, 148, 136)") pass("booking check turquoise/green retained (#0D9488)");
  else fail("booking check turquoise/green retained", "got " + hero.bookingIcon);
  if (hero.floatBg === "rgba(255, 255, 255, 0.96)") pass("floating cards are white glass");
  else fail("floating cards are white glass", "got " + hero.floatBg);
  if (hero.fcName === "rgb(15, 23, 42)") pass("floating card title dark (readable)");
  else fail("floating card title dark", "got " + hero.fcName);
  if (hero.fcPrice === "rgb(15, 23, 42)") pass("floating card price dark (readable)");
  else fail("floating card price dark", "got " + hero.fcPrice);
  if (hero.navColor === "rgb(71, 85, 105)") pass("in-phone nav icons clearly visible (slate)");
  else fail("in-phone nav icons clearly visible", "got " + hero.navColor);
  if (hero.badgeColor === "rgb(13, 148, 136)") pass("100% Verified badge uses turquoise in light");
  else fail("100% Verified badge uses turquoise in light", "got " + hero.badgeColor);

  /* ── 10. Non-home premium page stays DARK (authored look) ── */
  info("── services.php stays Dark ──");
  await navigate(BASE + "/services");
  const srv = await evalJs(`(() => {
    const el = document.querySelector('body');
    return {
      attr: document.documentElement.getAttribute('data-theme'),
      bodyBg: el ? getComputedStyle(el).backgroundColor : null,
      navbar: (() => { const n = document.querySelector('.navbar'); return n ? getComputedStyle(n).backgroundColor : null; })()
    };
  })()`);
  if (srv.attr === "dark") pass("services page pinned dark (data-theme=dark)");
  else fail("services page pinned dark", "attr=" + srv.attr);
  if (srv.bodyBg && srv.bodyBg !== "rgb(241, 244, 249)") pass("services body is NOT light (authored dark retained)");
  else fail("services body is NOT light", "bg=" + srv.bodyBg);
  if (srv.navbar && srv.navbar !== "rgba(255, 255, 255, 0.72)") pass("services navbar retains dark look");
  else fail("services navbar retains dark look", "got " + srv.navbar);

  /* ── 11. Served-Home HTML guards (no dark-forcing sources) ── */
  info("── Static HTML theme guards ──");
  const homeHtml = await (await fetch(BASE + "/")).text();
  if (!/localStorage\.getItem\(['"]theme['"]\)/.test(homeHtml))
    pass("home HTML has no localStorage theme-restore init script");
  else fail("home HTML has no localStorage theme-restore init script");
  if (!/prefers-color-scheme/.test(homeHtml))
    pass("home HTML has no prefers-color-scheme forcing");
  else fail("home HTML has no prefers-color-scheme forcing");
  if (homeHtml.includes("data-theme-toggle"))
    pass("home HTML still ships the theme toggle buttons");
  else fail("home HTML still ships the theme toggle buttons");
  if (homeHtml.includes("#F1F4F9"))
    pass("home critical fallback style is light (no dark first paint)");
  else fail("home critical fallback style is light (no dark first paint)");
  const srvHtml = await (await fetch(BASE + "/services")).text();
  if (srvHtml.includes("setAttribute('data-theme','dark')"))
    pass("services HTML pin dark init present");
  else fail("services HTML pin dark init present");

  /* ── 12. Contact Us subject custom dropdown readable in BOTH themes ── */
  info("── Contact select (Dark + Light) ──");
  await navigate(BASE + "/contact");
  const selCtlDark = await evalJs(`(() => {
    const s = document.querySelector('#subject');
    const trig = document.querySelector('#subjectTrigger');
    const box = document.querySelector('#subjectOptions');
    const opts = box ? box.querySelectorAll('.cd-option') : [];
    const get = (el, prop) => el ? getComputedStyle(el)[prop] : null;
    return {
      attr: document.documentElement.getAttribute('data-theme'),
      selectHidden: !!s && s.disabled === true && get(s, 'display') === 'none',
      hasTrigger: !!trig,
      triggerText: trig ? trig.querySelector('.cd-trigger-text').textContent : null,
      optionCount: opts.length,
      boxBg: get(box, 'backgroundColor'),
      boxColor: get(box, 'color'),
      firstOptColor: get(opts[0], 'color'),
      lastOptColor: get(opts[opts.length - 1], 'color'),
      selOptBg: get(opts[0], 'backgroundColor')
    };
  })()`);
  if (selCtlDark && selCtlDark.attr === "dark") pass("contact page is in dark mode");
  else fail("contact page is in dark mode", JSON.stringify(selCtlDark));
  if (selCtlDark && selCtlDark.selectHidden) pass("native #subject select is visually hidden (sr-only, value source only)");
  else fail("native #subject select is visually hidden", JSON.stringify(selCtlDark));
  if (selCtlDark && selCtlDark.hasTrigger) pass("custom dropdown trigger present");
  else fail("custom dropdown trigger present", JSON.stringify(selCtlDark));
  if (selCtlDark && selCtlDark.triggerText === "Select a subject") pass("trigger shows placeholder before a choice");
  else fail("trigger shows placeholder before a choice", "text=" + (selCtlDark && selCtlDark.triggerText));
  if (selCtlDark && selCtlDark.optionCount >= 7) pass("all 7 subject options present");
  else fail("all 7 subject options present", "count=" + (selCtlDark && selCtlDark.optionCount));
  if (selCtlDark && selCtlDark.boxBg === "rgb(11, 16, 32)" && selCtlDark.lastOptColor === "rgb(226, 232, 240)")
    pass("dropdown panel dark + options light text (readable in dark)");
  else fail("dropdown panel dark + options light text", JSON.stringify(selCtlDark));
  if (selCtlDark && selCtlDark.lastOptColor === "rgb(226, 232, 240)")
    pass("unselected options (incl. 'Report an Issue') readable in dark");
  else fail("unselected options readable in dark", "color=" + (selCtlDark && selCtlDark.lastOptColor));
  if (selCtlDark && selCtlDark.selOptBg === "rgba(79, 70, 229, 0.2)") pass("selected option indigo highlight in dark");
  else fail("selected option indigo highlight in dark", "bg=" + (selCtlDark && selCtlDark.selOptBg));
  if (selCtlDark && selCtlDark.boxBg === "rgb(11, 16, 32)" && selCtlDark.boxColor === "rgb(226, 232, 240)")
    pass("dropdown panel inherits readable text color in dark");
  else fail("dropdown panel text readable in dark", JSON.stringify(selCtlDark));
  const selCtlLight = await evalJs(`(() => {
    document.documentElement.removeAttribute('data-theme');
    const trig = document.querySelector('#subjectTrigger');
    const box = document.querySelector('#subjectOptions');
    const opts = box ? box.querySelectorAll('.cd-option') : [];
    const get = (el, prop) => el ? getComputedStyle(el)[prop] : null;
    return {
      trigBg: get(trig, 'backgroundColor'),
      trigColor: get(trig, 'color'),
      boxBg: get(box, 'backgroundColor'),
      firstOptColor: get(opts[0], 'color'),
      lastOptColor: get(opts[opts.length - 1], 'color'),
      selOptBg: get(opts[0], 'backgroundColor')
    };
  })()`);
  if (selCtlLight && selCtlLight.trigBg === "rgb(255, 255, 255)" && selCtlLight.trigColor === "rgb(31, 41, 55)")
    pass("trigger white + dark text in LIGHT mode");
  else fail("trigger white + dark text in LIGHT mode", JSON.stringify(selCtlLight));
  if (selCtlLight && selCtlLight.boxBg === "rgb(255, 255, 255)" && selCtlLight.lastOptColor === "rgb(31, 41, 55)")
    pass("options white bg + dark text (readable in LIGHT mode)");
  else fail("options white bg + dark text", JSON.stringify(selCtlLight));
  if (selCtlLight && selCtlLight.lastOptColor === "rgb(31, 41, 55)")
    pass("unselected options readable in LIGHT mode");
  else fail("unselected options readable in LIGHT", "color=" + (selCtlLight && selCtlLight.lastOptColor));
  if (selCtlLight && selCtlLight.selOptBg === "rgba(79, 70, 229, 0.1)") pass("selected option indigo tint in light");
  else fail("selected option indigo tint in light", "bg=" + (selCtlLight && selCtlLight.selOptBg));
  const selCtlPick = await evalJs(`(() => {
    const trig = document.querySelector('#subjectTrigger');
    const box = document.querySelector('#subjectOptions');
    trig.click();
    const opened = box.classList.contains('open') && trig.getAttribute('aria-expanded') === 'true';
    const boxOpts = box.querySelectorAll('.cd-option');
    boxOpts[3].click(); // Billing Question
    const s = document.querySelector('#subject');
    return {
      opened,
      closedAfterPick: !box.classList.contains('open'),
      value: s.value,
      triggerText: trig.querySelector('.cd-trigger-text').textContent,
      selMarked: boxOpts[3].classList.contains('sel'),
      invalid: trig.getAttribute('aria-invalid')
    };
  })()`);
  if (selCtlPick && selCtlPick.opened) pass("dropdown opens on trigger click");
  else fail("dropdown opens on trigger click", JSON.stringify(selCtlPick));
  if (selCtlPick && selCtlPick.value === "billing" && selCtlPick.triggerText === "Billing Question")
    pass("option pick updates real #subject value + trigger text");
  else fail("option pick updates value + trigger text", JSON.stringify(selCtlPick));
  if (selCtlPick && selCtlPick.closedAfterPick && selCtlPick.selMarked) pass("dropdown closes + option marked selected");
  else fail("dropdown closes + option marked selected", JSON.stringify(selCtlPick));
  if (selCtlPick && selCtlPick.invalid === "false") pass("aria-invalid flips after a valid pick");
  else fail("aria-invalid flips after a valid pick", "invalid=" + (selCtlPick && selCtlPick.invalid));
  await navigate(BASE + "/contact");
  const selCtlEsc = await evalJs(`(() => {
    const trig = document.querySelector('#subjectTrigger');
    const box = document.querySelector('#subjectOptions');
    trig.click();
    trig.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    document.querySelector('#subject').value = '';
    return { closed: !box.classList.contains('open') && trig.getAttribute('aria-expanded') === 'false' };
  })()`);
  if (selCtlEsc && selCtlEsc.closed) pass("Escape closes dropdown");
  else fail("Escape closes dropdown", JSON.stringify(selCtlEsc));
  await navigate(BASE + "/contact");
  if (consoleErrors.length === 0) pass("contact page has no JS/console errors");
  else fail("contact page has no JS/console errors", consoleErrors.join(" | "));

} finally {
  chrome.kill();
  for (let i = 0; i < 5; i++) {
    try { rmSync(profileDir, { recursive: true, force: true }); break; }
    catch (e) { await wait(300); }
  }
}

let failed = 0;
for (const [status] of results) if (status === "FAIL") failed++;
console.log(`\n=== UI THEME: ${results.length} checks, ${failed} failed ===`);
process.exit(failed ? 1 : 0);