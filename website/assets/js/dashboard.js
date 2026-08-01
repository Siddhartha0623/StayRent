/* Owner Dashboard - StayRent
 * Uses var + plain functions to match premium.js conventions.
 */
(function () {
  "use strict";

  function q(s) { return document.querySelector(s); }
  function qa(s) { return document.querySelectorAll(s); }

  /* ─── Toast (reuse premium.js container if present) ─── */
  function showToast(message, type) {
    type = type || "info";
    var container = q("#toastContainer");
    if (!container) {
      container = document.createElement("div");
      container.className = "toast-container";
      container.id = "toastContainer";
      document.body.appendChild(container);
    }
    var icons = { success: "fa-check-circle", error: "fa-exclamation-circle", info: "fa-info-circle" };
    var el = document.createElement("div");
    el.className = "toast toast-" + type;
    el.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i> ' + message;
    container.appendChild(el);
    requestAnimationFrame(function () { el.classList.add("show"); });
    setTimeout(function () {
      el.classList.remove("show");
      setTimeout(function () { el.remove(); }, 400);
    }, 4000);
  }

  /* ─── Auth guard ─── */
  var token = localStorage.getItem("stayrent_token");
  var user = null;
  try {
    var storedUser = localStorage.getItem("stayrent_user");
    if (storedUser) user = JSON.parse(storedUser);
  } catch (e) { /* ignore */ }

  var alertEl = q("#dashAlert");

  function showAlert(message, type) {
    if (!alertEl) return;
    alertEl.className = "dash-alert show " + (type || "error");
    alertEl.innerHTML = '<i class="fas fa-exclamation-circle"></i><div>' + message + "</div>";
  }

  function hideAlert() {
    if (!alertEl) return;
    alertEl.className = "dash-alert";
    alertEl.innerHTML = "";
  }

  if (!token || !user || user.role !== "owner") {
    window.location.href = "/?login=1";
    return;
  }

  /* ─── Fill user info ─── */
  var chipName = q("#userChipName");
  var chipAvatar = q("#userChipAvatar");
  var greetName = q("#greetName");
  if (chipName) chipName.textContent = user.full_name || user.email || "";
  if (chipAvatar && window.renderAvatar) renderAvatar(user, chipAvatar, 34);
  if (greetName) greetName.textContent = (user.full_name || "").split(/\s+/)[0] || "Owner";

  /* ─── Helpers ─── */
  function money(n) {
    return "&#x20B9;" + Number(n || 0).toLocaleString("en-IN");
  }

  function fmtDate(d) {
    if (!d) return "—";
    var parts = String(d).split(" ")[0].split("-");
    if (parts.length !== 3) return d;
    return parts[2] + " " + ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"][parseInt(parts[1], 10) - 1] + " " + parts[0];
  }

  /* ─── Load dashboard data ─── */
  function renderStats(stats) {
    var props = stats.properties || {};
    var bookings = stats.bookings || {};
    var reviews = stats.reviews || {};

    q("#statPropsTotal").textContent = props.total || 0;
    q("#statPropsActive").textContent = props.active || 0;
    q("#statPropsPending").textContent = props.pending || 0;
    q("#statRevenue").textContent = money(bookings.total_revenue || 0);
    q("#statBookings").textContent = bookings.total || 0;
    q("#statRating").textContent = reviews.average_rating || "0.0";
    q("#statNotif").textContent = stats.unread_notifications || 0;
    q("#statSubProps").textContent = (props.total || 0) + " listed";
    q("#statSubBookings").textContent = (bookings.pending || 0) + " pending";
  }

  function renderSubscription(sub) {
    var panel = q("#subPanel");
    if (!panel) return;
    if (!sub) {
      panel.innerHTML =
        '<div class="dash-empty"><i class="fas fa-id-card"></i><p>No active subscription. Please contact support to activate one so you can list properties.</p></div>';
      return;
    }
    panel.innerHTML =
      '<div class="sub-plan">' +
      '<div><div class="plan-name">' + (sub.plan || "Plan") + "</div>" +
      '<span class="plan-badge ' + (sub.status === "active" ? "active" : "inactive") + '">' + (sub.status || "unknown") + "</span></div>" +
      '<div class="sub-row"><span class="k">Renews on</span><span class="v">' + fmtDate(sub.end_date) + "</span></div>" +
      '<p class="sub-note">Your plan limits how many properties you can list. Reach out to StayRent support to upgrade.</p>' +
      "</div>";
  }

  function renderBookings(list) {
    var wrap = q("#bookingsBody");
    if (!wrap) return;
    if (!list || list.length === 0) {
      q("#bookingsPanel").innerHTML =
        '<div class="dash-empty"><i class="fas fa-calendar-check"></i><p>No bookings yet. When students book your properties, they will show up here.</p></div>';
      return;
    }
    var html = "";
    for (var i = 0; i < list.length; i++) {
      var b = list[i];
      html +=
        "<tr>" +
        "<td>" + (b.property || "—") + "</td>" +
        "<td>" + (b.student || "—") + "</td>" +
        "<td>" + money(b.amount) + "</td>" +
        '<td><span class="status-pill ' + (b.status || "pending") + '">' + (b.status || "pending") + "</span></td>" +
        "<td>" + fmtDate(b.start_date) + "</td>" +
        "</tr>";
    }
    wrap.innerHTML = html;
  }

  function loadDashboard() {
    hideAlert();
    var loading = q("#dashLoading");
    var content = q("#dashContent");
    if (loading) loading.classList.remove("hide");
    if (content) content.style.display = "none";

    fetch("/api/owner/dashboard.php", { headers: { Authorization: "Bearer " + token } })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (loading) loading.classList.add("hide");
        if (content) content.style.display = "";
        if (res.body.success && res.body.data) {
          var data = res.body.data;
          renderStats(data);
          renderSubscription(data.subscription);
          renderBookings(data.recent_bookings);
        } else if (res.status === 401 || res.status === 403) {
          localStorage.removeItem("stayrent_token");
          localStorage.removeItem("stayrent_user");
          window.location.href = "/?login=1";
        } else {
          showAlert(res.body.message || "Failed to load dashboard.", "error");
          if (content) content.style.display = "none";
        }
      })
      .catch(function (err) {
        if (loading) loading.classList.add("hide");
        showAlert("Could not reach the server. Check your connection and refresh.", "error");
        console.error("[StayRent] Dashboard load error:", err);
      });
  }

  loadDashboard();

  /* ─── Open/close create modal ─── */
  function openCreateModal() {
    var el = q("#modalCreateProperty");
    var others = qa(".modal-overlay.active");
    for (var i = 0; i < others.length; i++) others[i].classList.remove("active");
    if (el) el.classList.add("active");
  }

  function closeCreateModal() {
    var el = q("#modalCreateProperty");
    if (el) el.classList.remove("active");
  }

  document.addEventListener("click", function (e) {
    var trigger = e.target.closest("[data-open-create]");
    if (trigger) { e.preventDefault(); openCreateModal(); }
  });

  document.addEventListener("click", function (e) {
    var close = e.target.closest("[data-close]");
    if (close) { e.preventDefault(); closeCreateModal(); }
  });

  document.addEventListener("click", function (e) {
    if (e.target.classList.contains("modal-overlay")) closeCreateModal();
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") closeCreateModal();
  });

  /* ─── Auto-open create from ?create=1 ─── */
  try {
    var params = new URLSearchParams(window.location.search);
    if (params.get("create") === "1") openCreateModal();
  } catch (e) { /* ignore */ }

  /* ─── Create property form ─── */
  var createForm = q("#formCreateProperty");
  if (createForm) {
    var createBtn = q("#createPropertyBtn");
    var createError = q("#createError");

    createForm.addEventListener("submit", function (e) {
      e.preventDefault();
      if (createBtn.disabled) return;
      createError.textContent = "";

      var title = (q("#pTitle").value || "").trim();
      var address = (q("#pAddress").value || "").trim();
      var city = (q("#pCity").value || "").trim();
      var rent = (q("#pRent").value || "").trim();

      if (!title || !address || !city || !rent) {
        createError.textContent = "Title, address, city and rent are required.";
        return;
      }
      if (isNaN(parseFloat(rent)) || parseFloat(rent) <= 0) {
        createError.textContent = "Rent must be a positive number.";
        return;
      }

      var amenityIds = [];
      var checks = qa('input[name="amenity_ids"]:checked');
      for (var i = 0; i < checks.length; i++) amenityIds.push(parseInt(checks[i].value, 10));

      var payload = {
        title: title,
        description: (q("#pDescription").value || "").trim() || null,
        property_type_id: parseInt(q("#pType").value, 10) || null,
        room_type_id: parseInt(q("#pRoomType").value, 10) || null,
        address: address,
        city: city,
        state: (q("#pState").value || "").trim() || null,
        rent_amount: parseFloat(rent),
        deposit_amount: parseFloat(q("#pDeposit").value) || 0,
        available_from: q("#pAvailable").value || null,
        total_rooms: parseInt(q("#pRooms").value, 10) || 1,
        total_bathrooms: parseInt(q("#pBathrooms").value, 10) || 1,
        floor_number: parseInt(q("#pFloor").value, 10) || null,
        total_floors: parseInt(q("#pTotalFloors").value, 10) || null,
        furnishing_status: q("#pFurnishing").value || "unfurnished",
        amenity_ids: amenityIds,
      };

      createBtn._origText = createBtn.innerHTML;
      createBtn.disabled = true;
      createBtn.classList.add("btn-loading");

      fetch("/api/properties/create.php", {
        method: "POST",
        headers: { "Content-Type": "application/json", Authorization: "Bearer " + token },
        body: JSON.stringify(payload),
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          createBtn.disabled = false;
          createBtn.classList.remove("btn-loading");
          if (createBtn._origText) createBtn.innerHTML = createBtn._origText;

          if (res.body.success) {
            showToast(res.body.message || "Property listed for review.", "success");
            createForm.reset();
            closeCreateModal();
            loadDashboard();
          } else if (res.status === 403) {
            createError.textContent = res.body.message || "You need an active subscription to list properties.";
          } else if (res.status === 401) {
            localStorage.removeItem("stayrent_token");
            localStorage.removeItem("stayrent_user");
            window.location.href = "/?login=1";
          } else {
            var errs = res.body.errors;
            if (errs) {
              createError.textContent = Object.keys(errs).map(function (k) { return errs[k]; }).join(" ");
            } else {
              createError.textContent = res.body.message || "Failed to create property.";
            }
          }
        })
        .catch(function (err) {
          createBtn.disabled = false;
          createBtn.classList.remove("btn-loading");
          if (createBtn._origText) createBtn.innerHTML = createBtn._origText;
          createError.textContent = "Connection error. Please check your network.";
          console.error("[StayRent] Create property error:", err);
        });
    });
  }

  /* ─── Logout ─── */
  document.addEventListener("click", function (e) {
    var logout = e.target.closest("[data-logout]");
    if (!logout) return;
    e.preventDefault();
    localStorage.removeItem("stayrent_token");
    localStorage.removeItem("stayrent_user");
    showToast("You have been signed out.", "info");
    setTimeout(function () { window.location.href = "/"; }, 600);
  });
})();
