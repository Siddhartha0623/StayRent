/* StayRent role-aware routing test (run with: node tests/test_route.js)
 * Verifies the single-source-of-truth route module in website/assets/js/route.js:
 *   - homeHref() / rentalsHref() for every role
 *   - landingGuard() root routing at "/"
 *   - guard() cross-role protection (a student can never land on a portal)
 *   - safety: missing/invalid roles never default to the service provider portal
 */
const fs = require("fs");
const path = require("path");
const vm = require("vm");

const code = fs.readFileSync(path.join(__dirname, "..", "website", "assets", "js", "route.js"), "utf8");

let replaced = null;
let href = null;

function run(storage, pathname) {
  replaced = null;
  href = null;
  const store = new Map(Object.entries(storage));
  const localStorage = {
    getItem: (k) => (store.has(k) ? store.get(k) : null),
    setItem: (k, v) => store.set(k, String(v)),
    removeItem: (k) => store.delete(k),
  };
  const location = { pathname };
  Object.defineProperty(location, "href", {
    get: () => "http://localhost:8000" + pathname,
    set: (u) => { href = u; },
  });
  location.replace = (u) => { replaced = u; };
  const window = { localStorage, location };
  const sandbox = { window, localStorage, console, Object, JSON };
  vm.createContext(sandbox);
  vm.runInContext(code, sandbox);
  return window.StayRentRoute;
}

const cases = [
  ["guest (no auth)", {}, "/", { home: "/", rentals: "/browse.php", bounce: null }],
  ["student", { stayrent_token: "t", stayrent_user: '{"id":2,"role":"student"}' }, "/", { home: "/student/dashboard", rentals: "/browse.php", bounce: "/student/dashboard" }],
  ["citizen", { stayrent_token: "t", stayrent_user: '{"id":2,"role":"citizen"}' }, "/", { home: "/student/dashboard", rentals: "/browse.php", bounce: "/student/dashboard" }],
  ["owner", { stayrent_token: "t", stayrent_user: '{"id":3,"role":"owner"}' }, "/", { home: "/owner/dashboard", rentals: "/owner/dashboard", bounce: "/owner/dashboard" }],
  ["service_provider", { stayrent_token: "t", stayrent_user: '{"id":17,"role":"service_provider"}' }, "/", { home: "/service/dashboard", rentals: null, bounce: "/service/dashboard" }],
  ["admin", { stayrent_token: "t", stayrent_user: '{"id":1,"role":"admin"}' }, "/", { home: "/admin/dashboard", rentals: null, bounce: "/admin/dashboard" }],
  ["invalid role (missing)", { stayrent_token: "t", stayrent_user: '{"id":9}' }, "/", { home: "/", rentals: "/browse.php", bounce: null }],
  ["invalid role (unknown)", { stayrent_token: "t", stayrent_user: '{"id":9,"role":"mystery"}' }, "/", { home: "/", rentals: "/browse.php", bounce: null }],
];

let failed = 0;

for (const [name, storage, pathname, exp] of cases) {
  const R = run(storage, pathname);
  const home = R.homeHref();
  const rentals = R.rentalsHref();
  R.landingGuard();
  const bounce = replaced;
  const ok = home === exp.home && rentals === exp.rentals && bounce === exp.bounce;
  if (!ok) failed++;
  console.log((ok ? "PASS" : "FAIL"), name, `| home=${home}`, `| rentals=${rentals}`, `| /bounce=${bounce}`);
}

// guard(): a student must render on their own dashboard, and an owner on the
// student page must be bounced to the owner dashboard — never a portal.
{
  const R = run({ stayrent_token: "t", stayrent_user: '{"role":"student"}' }, "/student/dashboard");
  const allowed = R.guard(["student", "citizen"]);
  if (!allowed) failed++;
  console.log(allowed ? "PASS" : "FAIL", "student renders on /student/dashboard");
}
{
  const R = run({ stayrent_token: "t", stayrent_user: '{"role":"owner"}' }, "/student/dashboard");
  R.guard(["student"]);
  if (!(replaced === null && href === "/owner/dashboard")) failed++;
  console.log(replaced === null && href === "/owner/dashboard" ? "PASS" : "FAIL", "owner on student page bounces to /owner/dashboard");
}
{
  const R = run({ stayrent_token: "t", stayrent_user: '{"role":"student"}' }, "/service/dashboard");
  R.guard(["service_provider", "service"]);
  if (href !== "/student/dashboard") failed++;
  console.log(href === "/student/dashboard" ? "PASS" : "FAIL", "student on provider portal bounces to /student/dashboard");
}

console.log(failed === 0 ? "\nALL ROUTE TESTS PASSED" : `\n${failed} ROUTE TEST(S) FAILED`);
process.exit(failed === 0 ? 0 : 1);
