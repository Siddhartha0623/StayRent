/* StayRent — Single source of truth for role → canonical route mapping.
 * Every page that decides where a user lands after login/registration or
 * guard redirect must use this module instead of hardcoding URLs.
 * Conventions: var / plain functions (matches premium.js / dashboard.js).
 */
(function () {
  "use strict";

  var ROLE_DASHBOARDS = {
    student: "/student/dashboard",
    citizen: "/student/dashboard",
    owner: "/owner/dashboard",
    service_provider: "/service/dashboard",
    service: "/service/dashboard",
    admin: "/admin/dashboard",
  };

  /* Portal roles that never browse the public site: portal-only users are
   * redirected by the server, and these roles have no rentals URL. */
  var PORTAL_ROLES = {
    service_provider: true,
    service: true,
    admin: true,
  };

  function getAuth() {
    var token = localStorage.getItem("stayrent_token");
    var user = null;
    try {
      user = JSON.parse(localStorage.getItem("stayrent_user") || "null");
    } catch (e) { user = null; }
    return { token: token, user: user };
  }

  /* Real role from the stored auth. Never guesses a default role. */
  function roleOf() {
    var a = getAuth();
    if (a.token && a.user && typeof a.user.role === "string") {
      return a.user.role;
    }
    return null;
  }

  function dashboardFor(role) {
    return (role && ROLE_DASHBOARDS[role]) || null;
  }

  /* Redirect to the canonical dashboard for a role. Returns true if a
   * redirect was issued, false if the role has no known dashboard. */
  function redirectByRole(role) {
    var url = dashboardFor(role);
    if (url) {
      window.location.href = url;
      return true;
    }
    return false;
  }

  /* The "Home" target: a signed-in user's own dashboard, the public landing
   * for guests. Falls back to "/" when the role is missing/invalid. */
  function homeHref() {
    return dashboardFor(roleOf()) || "/";
  }

  /* The "Rentals" target:
   * - Guest / Student / Citizen -> public rental search page ("/")
   * - Owner                     -> owner property management (/owner/dashboard)
   * - Portal roles (provider/admin) -> null (hide the link: not relevant) */
  function rentalsHref() {
    var role = roleOf();
    if (!role) return "/";
    if (role === "owner") return "/owner/dashboard";
    if (PORTAL_ROLES[role]) return null;
    return "/";
  }

  /* Root URL guard: signed-in users at "/" are sent to their own dashboard.
   * Only a KNOWN role triggers a redirect — missing/invalid roles stay on
   * the public landing instead of being dumped into a portal. */
  function landingGuard() {
    var role = roleOf();
    if (!role) return;
    var url = dashboardFor(role);
    if (url && window.location.pathname === "/") {
      window.location.replace(url);
    }
  }

  /* Role page guard. allowedRoles = null means "any signed-in user".
   * - Not signed in  -> public landing with the login modal open.
   * - Wrong role     -> bounce to the user's own canonical dashboard.
   * Returns true when the page may render, false when a redirect fired. */
  function guard(allowedRoles) {
    var a = getAuth();
    if (!a.token || !a.user || !a.user.role) {
      window.location.href = "/?login=1";
      return false;
    }
    if (allowedRoles && allowedRoles.indexOf(a.user.role) === -1) {
      var url = dashboardFor(a.user.role);
      window.location.href = url || "/";
      return false;
    }
    return true;
  }

  window.StayRentRoute = {
    ROLE_DASHBOARDS: ROLE_DASHBOARDS,
    getAuth: getAuth,
    roleOf: roleOf,
    dashboardFor: dashboardFor,
    redirectByRole: redirectByRole,
    homeHref: homeHref,
    rentalsHref: rentalsHref,
    landingGuard: landingGuard,
    guard: guard,
  };
})();
