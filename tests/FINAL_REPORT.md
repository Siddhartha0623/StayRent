# StayRent — Final QA Test Report (Phases 1–9)

**Date:** August 14, 2026
**Commit tested:** `06caf4b` (working tree includes the Phase 7 responsive fixes below; uncommitted by design)
**Environment:** Windows · PHP 8.3.21 built-in server (`localhost:8000`, `router.php`) · MariaDB 11.4.7 (db `stayrent`)
**Method:** Automated end-to-end harness + headless-Chrome (CDP) responsive/UI suites + baseline regression reruns
**Constraint honored:** No commits, no feature additions; only genuine bug fixes, each re-verified by rerunning the affected suite.

---

## Verdict

**READY** — all 9 phases green. Every automated suite passed on the final run:

| Suite | Result |
|-------|--------|
| `tests/e2e_full.php` (Phases 1–6 + 8) | 111 passed / 0 failed |
| `tests/ui_viewport.mjs` (Phase 7, CDP) | 64 passed / 0 failed |
| `tests/ui_interact.mjs` (CDP) | 37 passed / 0 failed |
| `tests/ui_smoke.php` | 171 passed / 0 failed |
| `tests/test_food_e2e.php` | 29 passed / 0 failed |
| `tests/test_services_flow.php` | 13 passed / 0 failed |
| `tests/test_college_geodata.php` | 49 passed / 0 failed |
| `tests/test_home_kitchen.php` | 24 passed / 0 failed |
| `tests/test_admin.php` | 31 passed / 0 failed |
| `tests/test_route.js` | All passed |

No P0 (critical/blocking) findings. One P1 (financial correctness) and one P2 (data/spec mismatch) remain open, plus production caveats inherited from the earlier Phase 24 security audit — all below.

---

## Results by phase

| Phase | Scope | Result |
|-------|-------|--------|
| 1 | Student auth — OTP register, login, logout, token lifecycle | PASS |
| 2 | Owner property listing — create/edit with per-category photo rules (1 cover, 1–3 per section, max 22, 300KB–1MB, MIME) | PASS |
| 3 | Booking lifecycle — student create → owner approve (owner-of-property check) → student pay (confirmed only) → active | PASS |
| 4 | Food marketplace — plan/menu CRUD, subscribe, order; wallet/commission gap flagged (see P1) | PASS (with finding) |
| 5 | Admin — users, provider verify (session+CSRF), subscriptions, payments, bookings, complaints, alerts | PASS |
| 6 | Authorization matrix — cross-role API + direct-URL access control | PASS |
| 7 | Responsive UI — 1440/1024/768/390 matrix, mobile nav, modals, back nav, auth persistence, dark mode | PASS (5 real bugs found & fixed) |
| 8 | Security — SQLi login/filter probes, malformed JWT, no-auth, malformed JSON, upload type/size, `.htaccess` static check | PASS |
| 9 | Regression — all baseline suites + e2e rerun | PASS |

---

## Findings

### P1 — Food provider commission / payout gap (open)
**Severity:** High (financial correctness)
**Affected:** `api/food/order.php`, `api/food/subscribe.php` (vs `services/api/jobs/status.php`)
**Detail:** The services job payout path credits `provider_wallets` (`provider_payout` 300 → 270 after 10%) and writes `commissions`. The food order/subscribe endpoints do **not** write `commissions` rows or credit `provider_wallets`. Verified by harness on every run: food provider wallet stays `balance=0 earned=0` after meal-plan creation, orders, and subscriptions.
**Impact:** Food providers never receive earnings; admin commission ledger is incomplete for the food marketplace.
**Recommendation:** Mirror the services-job payout logic in food order/subscription completion (write `commissions`, credit `provider_wallets`).

### P2 — Category commission rate mismatch (open)
**Severity:** Medium
**Detail:** All 16 service categories have `commission_rate = 10.00` in the DB, while the documented spec is 5%. Confirm the intended rate and either update the DB seed or the docs.

### P2 — Responsive / mobile-nav bugs (fixed in this campaign)
Found by Phase 7, fixed, and re-verified (viewport suite 64/0):

1. **Student dashboard panels overflow at 390px** — `.sd-grid` / `.dash-grid` `1fr` tracks refused to shrink below panel min-content (400px) inside the 336px shell (scrollWidth 424).
   Fix: `website/assets/css/dashboard.css` — `.sd-grid > .dash-panel, .dash-grid > .dash-panel { min-width: 0; }`
2. **Mobile nav toggle off-screen at 390px** — `.nav-inner { width: 100% }` pushed the sibling `#navToggle` past the viewport edge (left=384, shrunk to 17px).
   Fix: `website/assets/css/premium.css` — `.nav-inner { flex: 1 1 auto; width: auto; min-width: 0; }` and `website/assets/css/page.css` — `.nav-toggle { flex: none; }`
3. **Mobile nav menu never opened** — `student/dashboard.php` was the only `#navToggle` page not loading `page.js` (which binds the open/close handler).
   Fix: `website/student/dashboard.php` — added `<script src="/assets/js/page.js">`.
4. **Services portal overflow at 390px** — account dropdown `.tb-menu-head` text column kept `min-width: auto` (~259px) inside the 240px dropdown, overflowing the viewport on dashboard and food pages.
   Fix: `services/assets/css/style.css` — `.tb-menu-head { min-width: 0 }`, `.tb-menu-head > div { min-width: 0; overflow: hidden }`, ellipsis on `.pm-name`/`.pm-role`.
5. **Admin tables overflow at 1440px and 390px** — `.main-content` flex item `min-width: auto` held it at content min-content (1240px at 1440vp, 1047px at 390vp) instead of letting `.table-responsive` scroll internally.
   Fix: `admin/assets/css/style.css` — `.main-content { min-width: 0 }`.

**Test note:** `tests/ui_viewport.mjs` now asserts the anonymous `/student/dashboard` guard (client-side redirect to landing) and runs the mobile nav-toggle check on the authenticated dashboard, where the toggle exists.

---

## Production-readiness note (inherited, out of scope)

The earlier `tests/PHASE24_SECURITY_AUDIT.md` audit (July 2026) still lists CRITICAL/HIGH items — hardcoded JWT secret, public government-document uploads (`.htaccess` deny rule is now present and verified, but still web-accessible in the dev server), no rate limiting, and DB root/no-password. These were not part of the Phase 1–9 campaign scope but should be addressed before public launch.
