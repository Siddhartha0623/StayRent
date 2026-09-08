/* StayRent — Student Dashboard
 * Renders the /student/dashboard page for student & citizen roles by
 * reusing the existing user-facing APIs (bookings, service-requests, food, favorites).
 * Conventions: var / plain functions (matches dashboard.js / premium.js).
 */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  var auth = (window.StayRentRoute && StayRentRoute.getAuth()) || { token: null, user: null };
  var user = auth.user;

  /* Guard: any signed-in user may view this dashboard. Role-specific
   * cards (bookings, favorites) hide gracefully when their API 403s;
   * guests are bounced to the login landing. */
  if (!window.StayRentRoute || !StayRentRoute.guard(null)) return;

  var isStudent = !!user && user.role === "student";

  /* ─── Tiny helpers ─── */
  function showToast(message, type) {
    type = type || "info";
    var c = q("#toastContainer");
    if (!c) { c = document.createElement("div"); c.className = "toast-container"; c.id = "toastContainer"; document.body.appendChild(c); }
    var icons = { success: "fa-check-circle", error: "fa-exclamation-circle", info: "fa-info-circle" };
    var el = document.createElement("div");
    el.className = "toast toast-" + type;
    el.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i> ' + message;
    c.appendChild(el);
    requestAnimationFrame(function () { el.classList.add("show"); });
    setTimeout(function () { el.classList.remove("show"); setTimeout(function () { el.remove(); }, 400); }, 3500);
  }

  function escapeHtml(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }

  function fmtMoney(v) {
    var n = Number(v) || 0;
    return "₹" + n.toLocaleString("en-IN");
  }

  function fmtDate(d) {
    if (!d) return "";
    var dt = new Date(String(d).replace(" ", "T"));
    if (isNaN(dt.getTime())) return String(d);
    return dt.toLocaleDateString("en-IN", { day: "numeric", month: "short", year: "numeric" });
  }

  function badgeClass(status) {
    switch (status) {
      case "pending": return "warn";
      case "confirmed": return "info";
      case "accepted": return "info";
      case "in_progress": return "info";
      case "active": return "ok";
      case "completed": return "ok";
      case "delivered": return "ok";
      case "preparing": return "info";
      case "cancelled": return "danger";
      case "expired": return "danger";
      default: return "";
    }
  }

  function badge(status) {
    var c = badgeClass(status);
    return '<span class="sd-badge ' + c + '">' + escapeHtml(String(status || "").replace(/_/g, " ")) + "</span>";
  }

  function api(path) {
    return fetch("/api" + path);
  }

  function onUnauthorized() {
    localStorage.removeItem("stayrent_token");
    localStorage.removeItem("stayrent_user");
    window.location.href = "/?login=1";
  }

  /* Hide a whole stat card (used when the endpoint 403s for the role). */
  function hideStat(id) {
    var el = q(id);
    if (!el) return;
    var card = el.closest(".stat-card");
    if (card) card.style.display = "none";
  }
  function hidePanel(id) {
    var el = q(id);
    if (el) el.style.display = "none";
  }

  function setValue(id, value) {
    var el = q(id);
    if (el) el.textContent = value;
  }

  /* ─── Greeting + nav chip ─── */
  var greetName = q("#greetName");
  if (greetName && user) greetName.textContent = user.full_name || "there";
  var greetSub = q("#greetSub");
  if (greetSub && user) {
    greetSub.textContent = isStudent
      ? "Here's what's happening with your account today."
      : "Here's your StayRent overview. Browse services and food in one place.";
  }
  var chipName = q("#userChipName");
  if (chipName && user) chipName.textContent = user.full_name || user.email || "";
  var chipAvatar = q("#userChipAvatar");
  if (chipAvatar && user && window.renderAvatar) renderAvatar(user, chipAvatar, 34);

  /* ─── Loaders ─── */
  function loadBookings() {
    return api("/bookings/list.php?per_page=5")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 401) { onUnauthorized(); return; }
        if (res.status === 403) { hideStat("#statBookings"); hidePanel("#bookingsPanel"); return; }
        if (!res.body.success) return;
        var data = res.body.data;
        setValue("#statBookings", data.pagination.total_items);
        var list = q("#bookingsList");
        if (!list) return;
        var items = data.items || [];
        if (!items.length) {
          list.innerHTML = '<li><span class="sd-list-ic"><i class="fas fa-house-chimney"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">No bookings yet</span>' +
            '<span class="sd-list-sub">Explore properties and book your next home.</span></span></li>';
          return;
        }
        var html = "";
        for (var i = 0; i < items.length; i++) {
          var b = items[i];
          html += '<li><span class="sd-list-ic"><i class="fas fa-bed"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">' + escapeHtml(b.property.title) + "</span>" +
            '<span class="sd-list-sub">' + escapeHtml(b.property.city || "") + " · " + fmtDate(b.start_date) + " · " + fmtMoney(b.total_amount) + "</span></span>" +
            badge(b.status) + "</li>";
        }
        list.innerHTML = html;
      })
      .catch(function () { hideStat("#statBookings"); hidePanel("#bookingsPanel"); });
  }

  function loadServiceRequests() {
    return api("/service-requests/list.php?per_page=5")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 401) { onUnauthorized(); return; }
        if (res.status === 403) { hideStat("#statServiceReq"); hidePanel("#servicePanel"); return; }
        if (!res.body.success) return;
        var data = res.body.data;
        setValue("#statServiceReq", data.pagination.total_items);
        var list = q("#serviceList");
        if (!list) return;
        var items = data.items || [];
        if (!items.length) {
          list.innerHTML = '<li><span class="sd-list-ic"><i class="fas fa-tools"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">No service requests yet</span>' +
            '<span class="sd-list-sub">Book a verified electrician, plumber, cleaner &amp; more.</span></span></li>';
          return;
        }
        var html = "";
        for (var i = 0; i < items.length; i++) {
          var s = items[i];
          html += '<li><span class="sd-list-ic"><i class="fas fa-' + (s.category.icon || "wrench") + '"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">' + escapeHtml(s.title || s.category.name) + "</span>" +
            '<span class="sd-list-sub">' + escapeHtml(s.category.name) + " · " + fmtDate(s.scheduled_date) + " · " + fmtMoney(s.service_amount) + "</span></span>" +
            badge(s.status) + "</li>";
        }
        list.innerHTML = html;
      })
      .catch(function () { hideStat("#statServiceReq"); hidePanel("#servicePanel"); });
  }

  function loadFood() {
    return api("/food/my.php")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 401) { onUnauthorized(); return; }
        if (!res.body.success) return;
        var subs = (res.body.data.subscriptions || []).filter(function (s) { return s.status === "active"; });
        var orders = res.body.data.orders || [];
        setValue("#statFoodSub", subs.length);
        setValue("#statSubFood", (orders.length ? orders.length + " order" + (orders.length === 1 ? "" : "s") + " placed" : "No orders yet"));
        setValue("#statFoodOrders", orders.length);
        var list = q("#foodList");
        if (!list) return;
        if (!subs.length && !orders.length) {
          list.innerHTML = '<li><span class="sd-list-ic"><i class="fas fa-utensils"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">No food yet</span>' +
            '<span class="sd-list-sub">Subscribe to a home cook or home kitchen meal plan or order on demand.</span></span></li>';
          return;
        }
        var html = "";
        for (var i = 0; i < subs.length && i < 3; i++) {
          var s = subs[i];
          html += '<li><span class="sd-list-ic"><i class="fas fa-calendar-week"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">' + escapeHtml(s.plan_name) + " · " + escapeHtml(s.provider_name) + "</span>" +
            '<span class="sd-list-sub">' + (s.duration || "") + " · " + fmtDate(s.start_date) + " – " + fmtDate(s.end_date) + "</span></span>" +
            badge(s.status) + "</li>";
        }
        for (var j = 0; j < orders.length && j < 3; j++) {
          var o = orders[j];
          html += '<li><span class="sd-list-ic"><i class="fas fa-bowl-food"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">' + escapeHtml(o.item_name || o.meal || "Meal order") + "</span>" +
            '<span class="sd-list-sub">' + escapeHtml(o.provider_name) + " · " + fmtDate(o.scheduled_date) + " · " + fmtMoney(o.amount) + "</span></span>" +
            badge(o.status) + "</li>";
        }
        list.innerHTML = html;
      })
      .catch(function () {
        setValue("#statFoodSub", "—");
        setValue("#statFoodOrders", "—");
      });
  }

  function loadFavorites() {
    return api("/favorites/list.php?per_page=4")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 401) { onUnauthorized(); return; }
        if (res.status === 403) { hideStat("#statFav"); hidePanel("#favPanel"); return; }
        if (!res.body.success) return;
        var data = res.body.data;
        setValue("#statFav", data.pagination.total_items);
        var wrap = q("#favTiles");
        if (!wrap) return;
        var items = data.items || [];
        if (!items.length) {
          wrap.innerHTML = '<div class="sd-empty">No saved homes yet — tap the heart on any property to save it here.</div>';
          return;
        }
        var html = "";
        for (var i = 0; i < items.length; i++) {
          var f = items[i];
          var img = f.property.primary_image
            ? '<img src="' + escapeHtml(f.property.primary_image) + '" alt="" loading="lazy" onerror="this.style.display=\'none\'">'
            : '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#818cf8;"><i class="fas fa-house-chimney"></i></div>';
          html += '<div class="fav-tile">' +
            '<div class="fav-tile-img">' + img + "</div>" +
            '<div class="fav-tile-body"><div class="fav-tile-title">' + escapeHtml(f.property.title) + "</div>" +
            '<div class="fav-tile-sub">' + escapeHtml(f.property.city || "") + (f.property.room_type ? " · " + escapeHtml(f.property.room_type) : "") + "</div>" +
            '<div class="fav-tile-price">' + fmtMoney(f.property.rent_amount) + "<span style='font-weight:500;font-size:0.7rem;color:#64748b'>/month</span></div>" +
            "</div></div>";
        }
        wrap.innerHTML = html;
      })
      .catch(function () { hideStat("#statFav"); hidePanel("#favPanel"); });
  }

  function loadNotifications() {
    return api("/notifications/list.php?per_page=6")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 401) { onUnauthorized(); return; }
        if (!res.body.success) return;
        var data = res.body.data;
        var items = data.items || [];
        var unread = 0;
        for (var i = 0; i < items.length; i++) if (!items[i].is_read) unread++;
        setValue("#statNotif", unread);
        var list = q("#notifList");
        if (!list) return;
        if (!items.length) {
          list.innerHTML = '<li><span class="sd-list-ic"><i class="fas fa-bell-slash"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">You\'re all caught up</span>' +
            '<span class="sd-list-sub">Updates about bookings and requests appear here.</span></span></li>';
          return;
        }
        var html = "";
        for (var j = 0; j < items.length; j++) {
          var n = items[j];
          html += '<li><span class="sd-list-ic"><i class="fas ' + (n.is_read ? "fa-bell" : "fa-bell-ring") + '"></i></span>' +
            '<span class="sd-list-main"><span class="sd-list-title">' + escapeHtml(n.title) + "</span>" +
            '<span class="sd-list-sub">' + escapeHtml(n.message || "") + " · " + fmtDate(n.created_at) + "</span></span>" +
            (n.is_read ? "" : '<span class="sd-badge info">New</span>') + "</li>";
        }
        list.innerHTML = html;
      })
      .catch(function () { setValue("#statNotif", "—"); });
  }

  /* ─── Finish ─── */
  function allDone() {
    var loading = q("#dashLoading");
    var content = q("#dashContent");
    if (loading) loading.style.display = "none";
    if (content) content.style.display = "";
  }

  Promise.all([loadBookings(), loadServiceRequests(), loadFood(), loadFavorites(), loadNotifications()])
    .then(allDone)
    .catch(allDone);

  /* ─── Logout ─── */
  document.addEventListener("click", function (e) {
    var logout = e.target.closest("[data-logout]");
    if (!logout) return;
    e.preventDefault();
    if (window.stayRentLogout) { window.stayRentLogout(); return; }
    localStorage.removeItem("stayrent_token");
    localStorage.removeItem("stayrent_user");
    showToast("You have been signed out.", "info");
    setTimeout(function () { window.location.href = "/"; }, 600);
  });
})();
