/* Owner Dashboard - StayRent
 * Uses var + plain functions to match premium.js conventions.
 */
(function () {
  "use strict";

  function q(s) { return document.querySelector(s); }
  function qa(s) { return document.querySelectorAll(s); }

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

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

  /* ─── Auth guard (JWT rides in the HttpOnly cookie) ─── */
  var auth = (window.StayRentRoute && StayRentRoute.getAuth()) || { token: null, user: null };
  var user = auth.user;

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

  /* Guard: any signed-in user may view this dashboard. Owner data loads
   * only for owners; other roles see a friendly notice instead. */
  if (!window.StayRentRoute || !StayRentRoute.guard(null)) return;

  /* Owner-only actions (List Property) — hide for other roles. */
  if (user && user.role !== "owner") {
    var createBtns = qa("[data-open-create]");
    for (var ci = 0; ci < createBtns.length; ci++) createBtns[ci].style.display = "none";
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
    return "\u20B9" + Number(n || 0).toLocaleString("en-IN");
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
      '<div><div class="plan-name">' + escapeHtml(sub.plan || "Plan") + "</div>" +
      '<span class="plan-badge ' + (sub.status === "active" ? "active" : "inactive") + '">' + escapeHtml(sub.status || "unknown") + "</span></div>" +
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
        "<td>" + escapeHtml(b.property || "—") + "</td>" +
        "<td>" + escapeHtml(b.student || "—") + "</td>" +
        "<td>" + money(b.amount) + "</td>" +
        '<td><span class="status-pill ' + (b.status || "pending") + '">' + escapeHtml(b.status || "pending") + "</span></td>" +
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

    fetch("/api/owner/dashboard.php")
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (loading) loading.classList.add("hide");
        if (content) content.style.display = "";
        if (res.body.success && res.body.data) {
          var data = res.body.data;
          renderStats(data);
          renderSubscription(data.subscription);
          renderBookings(data.recent_bookings);
        } else if (res.status === 401) {
          localStorage.removeItem("stayrent_user");
          window.location.href = "/?login=1";
        } else if (res.status === 403) {
          showAlert("Owner data is only available to verified owner accounts.", "error");
          if (content) content.style.display = "none";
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

  /* ─── Property photo uploader (per-category sections) ─── */
  var PHOTO_CATEGORIES = [
    { key: "building",    icon: "fa-building",       title: "Building Front View", helper: "The front facade — helps students recognize the place",          min: 1, max: 1, req: true,  messOnly: false, accent1: "#6366f1", accent2: "#8b5cf6" },
    { key: "bedroom",     icon: "fa-bed",            title: "Room / Bedroom",      helper: "Show the room exactly as it is",                             min: 1, max: 3, req: true,  messOnly: false, accent1: "#06b6d4", accent2: "#3b82f6" },
    { key: "bathroom",    icon: "fa-shower",         title: "Bathroom",            helper: "Clean, well-lit bathroom shots",                             min: 1, max: 3, req: true,  messOnly: false, accent1: "#22c55e", accent2: "#14b8a6" },
    { key: "kitchen",     icon: "fa-kitchen-set",    title: "Kitchen",             helper: "Counters, sink, cooking area and storage",                   min: 1, max: 3, req: true,  messOnly: false, accent1: "#f59e0b", accent2: "#ef4444" },
    { key: "food",        icon: "fa-utensils",       title: "Food / Mess",         helper: "Meals, menu or the mess hall",                               min: 1, max: 3, req: true,  messOnly: true,  accent1: "#f97316", accent2: "#f43f5e" },
    { key: "common_area", icon: "fa-couch",          title: "Common Area",         helper: "Lounge, lobby or shared space (optional)",                   min: 0, max: 3, req: false, messOnly: false, accent1: "#a855f7", accent2: "#d946ef" },
    { key: "parking",     icon: "fa-square-parking", title: "Parking",             helper: "Parking slot or garage (optional)",                         min: 0, max: 3, req: false, messOnly: false, accent1: "#64748b", accent2: "#475569" },
    { key: "balcony",     icon: "fa-tree",           title: "Balcony / Garden",    helper: "Balcony or outdoor space (optional)",                       min: 0, max: 3, req: false, messOnly: false, accent1: "#10b981", accent2: "#84cc16" }
  ];
  var PHOTO_MIN_SIZE = 300 * 1024;
  var PHOTO_MAX_SIZE = 1024 * 1024;
  var PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"];

  var catPhotos = {};
  for (var ci = 0; ci < PHOTO_CATEGORIES.length; ci++) catPhotos[PHOTO_CATEGORIES[ci].key] = [];
  var pendingReplace = {};

  function catMeta(key) {
    for (var i = 0; i < PHOTO_CATEGORIES.length; i++) {
      if (PHOTO_CATEGORIES[i].key === key) return PHOTO_CATEGORIES[i];
    }
    return PHOTO_CATEGORIES[0];
  }

  function messEnabled() {
    return q("#amenityMess") ? q("#amenityMess").checked : false;
  }

  function catVisible(c) {
    return !c.messOnly || messEnabled();
  }

  function fmtSize(bytes) {
    return (bytes / 1024).toFixed(0) + "KB";
  }

  function photoErrorMessage(file) {
    var ext = (file.name || "").split(".").pop().toLowerCase();
    if (PHOTO_TYPES.indexOf(file.type) === -1 && ["jpg", "jpeg", "png", "webp"].indexOf(ext) === -1) {
      return "Photo must be JPG, PNG or WEBP";
    }
    if (file.size < PHOTO_MIN_SIZE) {
      return "Photo must be at least 300KB (" + file.name + " is " + fmtSize(file.size) + ")";
    }
    if (file.size > PHOTO_MAX_SIZE) {
      return "Photo must not exceed 1MB — it will be compressed automatically (" + file.name + " is " + fmtSize(file.size) + ")";
    }
    return "";
  }

  function setCatError(key, msg) {
    var el = q('.ps-err[data-cat="' + key + '"]');
    if (el) el.textContent = msg || "";
  }

  function setCatProgress(key, frac) {
    var bar = q('.ps-progress[data-cat="' + key + '"]');
    if (!bar) return;
    var span = bar.querySelector("span");
    if (!span) return;
    if (!frac || frac <= 0) { bar.classList.remove("show"); span.style.width = "0%"; return; }
    bar.classList.add("show");
    span.style.width = Math.round(frac * 100) + "%";
  }

  function dataURLtoBlob(dataUrl) {
    var parts = dataUrl.split(",");
    var mime = parts[0].match(/:(.*?);/)[1];
    var bstr = atob(parts[1]);
    var n = bstr.length;
    var u8 = new Uint8Array(n);
    for (var i = 0; i < n; i++) u8[i] = bstr.charCodeAt(i);
    return new Blob([u8], { type: mime });
  }

  /* Downscale + re-encode images that exceed 1MB so they pass the
   * server's 300KB–1MB rule while staying sharp. */
  function compressImage(file) {
    return new Promise(function (resolve) {
      var alreadyOk = file.size >= PHOTO_MIN_SIZE && file.size <= PHOTO_MAX_SIZE;
      if (alreadyOk) { resolve(file); return; }

      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        var maxDim = 1600;
        var w = img.width, h = img.height;
        if (w > maxDim || h > maxDim) {
          var ratio = Math.min(maxDim / w, maxDim / h);
          w = Math.round(w * ratio);
          h = Math.round(h * ratio);
        }
        var canvas = document.createElement("canvas");
        canvas.width = w; canvas.height = h;
        var ctx = canvas.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(img, 0, 0, w, h);

        var chosen = null;
        for (var quality = 1.0; quality >= 0.4; quality -= 0.04) {
          var dataUrl = canvas.toDataURL("image/jpeg", quality);
          var bytes = Math.round(dataUrl.length * 0.75);
          if (bytes <= PHOTO_MAX_SIZE) {
            chosen = dataUrl;
            if (bytes >= PHOTO_MIN_SIZE) break;
          }
        }
        if (!chosen) chosen = canvas.toDataURL("image/jpeg", 0.4);
        var blob = dataURLtoBlob(chosen);
        blob.name = (file.name || "photo").replace(/\.[^.]+$/, "") + ".jpg";
        resolve(blob);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  function renderCategory(key) {
    var grid = q('.ps-grid[data-cat="' + key + '"]');
    var countEl = q('.ps-count[data-cat="' + key + '"]');
    var list = catPhotos[key] || [];
    var meta = catMeta(key);

    if (countEl) {
      var satisfied = list.length >= meta.min;
      countEl.innerHTML = list.length + "/" + meta.max + (satisfied && list.length > 0 ? ' <i class="fas fa-check"></i>' : "");
      countEl.classList.toggle("ok", satisfied && list.length > 0);
      countEl.classList.toggle("warn", meta.req && !satisfied);
    }

    if (grid) {
      if (list.length === 0) {
        grid.innerHTML = "";
      } else {
        var html = "";
        for (var i = 0; i < list.length; i++) {
          var isCover = key === "building";
          html +=
            '<div class="ps-thumb" data-cat="' + key + '" data-idx="' + i + '">' +
            '<img src="' + list[i].url + '" alt="' + meta.title + " " + (i + 1) + '">' +
            (isCover ? '<span class="ps-cover"><i class="fas fa-crown"></i> Cover</span>' : "") +
            '<div class="ps-thumb-actions">' +
            '<button type="button" class="ps-tbtn" data-act="replace" data-cat="' + key + '" data-idx="' + i + '" title="Replace photo"><i class="fas fa-rotate-right"></i></button>' +
            '<button type="button" class="ps-tbtn danger" data-act="remove" data-cat="' + key + '" data-idx="' + i + '" title="Remove photo"><i class="fas fa-trash-alt"></i></button>' +
            "</div>" +
            "</div>";
        }
        grid.innerHTML = html;
      }
    }

    updateSectionState(key);
    updatePublishGate();
  }

  function renderAllCategories() {
    for (var i = 0; i < PHOTO_CATEGORIES.length; i++) renderCategory(PHOTO_CATEGORIES[i].key);
  }

  function updateSectionState(key) {
    var card = q('.ps-card[data-cat="' + key + '"]');
    if (!card) return;
    var list = catPhotos[key] || [];
    var meta = catMeta(key);
    if (!catVisible(meta)) { card.classList.add("hidden"); return; }
    card.classList.remove("hidden");
    card.classList.toggle("complete", list.length >= meta.min);
    card.classList.toggle("incomplete", meta.req && list.length < meta.min);
  }

  function updatePublishGate() {
    var el = q("#photoSummary");
    if (!el) return;
    var required = [];
    var done = 0;
    for (var i = 0; i < PHOTO_CATEGORIES.length; i++) {
      var cat = PHOTO_CATEGORIES[i];
      if (!cat.req || !catVisible(cat)) continue;
      required.push(cat);
      if (catPhotos[cat.key].length >= cat.min) done++;
    }
    var ready = required.length > 0 && done === required.length;
    el.className = "ps-summary " + (ready ? "ready" : "pending");
    el.innerHTML = ready
      ? '<i class="fas fa-check-circle"></i> All required photo sections are complete — ready to publish'
      : '<i class="fas fa-exclamation-circle"></i> ' + done + " of " + required.length + " required photo sections complete";
  }

  function buildSections() {
    var host = q("#photoSections");
    if (!host) return;
    var html = "";
    for (var i = 0; i < PHOTO_CATEGORIES.length; i++) {
      var c = PHOTO_CATEGORIES[i];
      var badge = c.req
        ? '<span class="ps-badge req"><i class="fas fa-asterisk"></i> Required</span>'
        : '<span class="ps-badge opt">Optional</span>';
      var hidden = c.messOnly && !messEnabled() ? " hidden" : "";
      html +=
        '<section class="ps-card' + hidden + '" data-cat="' + c.key + '" style="--ps-a1:' + c.accent1 + ";--ps-a2:" + c.accent2 + '">' +
        '<header class="ps-head">' +
        '<div class="ps-icon"><i class="fas ' + c.icon + '"></i></div>' +
        '<div class="ps-title"><h4>' + c.title + " " + badge + "</h4>" +
        "<p>" + c.helper + "</p></div>" +
        '<div class="ps-count" data-cat="' + c.key + '">0/' + c.max + "</div>" +
        "</header>" +
        '<div class="ps-drop" data-cat="' + c.key + '" tabindex="0">' +
        '<input type="file" class="ps-input" data-cat="' + c.key + '" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple hidden>' +
        '<div class="ps-drop-inner">' +
        '<i class="fas fa-cloud-arrow-up"></i>' +
        '<p>Drag &amp; drop or <span class="ps-browse">browse files</span></p>' +
        "<small>JPG &middot; PNG &middot; WEBP &middot; 300KB&ndash;1MB &middot; large photos are auto-compressed</small>" +
        "</div>" +
        "</div>" +
        '<div class="ps-progress" data-cat="' + c.key + '"><span></span></div>' +
        '<div class="ps-grid" data-cat="' + c.key + '"></div>' +
        '<div class="ps-err" data-cat="' + c.key + '"></div>' +
        "</section>";
    }
    host.innerHTML = html;
    renderAllCategories();
  }

  function addFiles(catKey, fileList, replaceIdx) {
    if (!fileList || !fileList.length) return;
    var files = Array.prototype.slice.call(fileList);
    var meta = catMeta(catKey);
    var errs = [];
    var notes = [];
    var valid = [];
    for (var i = 0; i < files.length; i++) {
      var f = files[i];
      var err = photoErrorMessage(f);
      if (f.size > PHOTO_MAX_SIZE) {
        /* Oversized photos are accepted and auto-compressed. */
        if (err) notes.push(err);
      } else if (err) {
        errs.push(err);
        continue;
      }
      if (replaceIdx == null && catPhotos[catKey].length >= meta.max) {
        errs.push(meta.title + " accepts at most " + meta.max + " photo" + (meta.max === 1 ? "" : "s") + ". Use the replace button to swap an existing photo.");
        break;
      }
      valid.push(f);
    }
    if (errs.length) setCatError(catKey, errs.join(" "));
    else if (notes.length) setCatError(catKey, notes.join(" "));
    else setCatError(catKey, "");

    if (!valid.length) return;
    var drop = q('.ps-drop[data-cat="' + catKey + '"]');
    if (drop) drop.classList.add("busy");

    var jobs = valid.map(function (f) { return compressImage(f); });
    Promise.all(jobs).then(function (compressed) {
      for (var i = 0; i < compressed.length; i++) {
        var item = { file: compressed[i], url: URL.createObjectURL(compressed[i]) };
        if (replaceIdx != null && catPhotos[catKey][replaceIdx]) {
          URL.revokeObjectURL(catPhotos[catKey][replaceIdx].url);
          catPhotos[catKey][replaceIdx] = item;
        } else {
          catPhotos[catKey].push(item);
        }
      }
      if (drop) drop.classList.remove("busy");
      renderCategory(catKey);
    });
  }

  function removePhoto(catKey, idx) {
    var item = catPhotos[catKey][idx];
    if (item && item.url) URL.revokeObjectURL(item.url);
    catPhotos[catKey].splice(idx, 1);
    setCatError(catKey, "");
    renderCategory(catKey);
  }

  function resetPhotos() {
    var keys = Object.keys(catPhotos);
    for (var i = 0; i < keys.length; i++) {
      var list = catPhotos[keys[i]];
      for (var j = 0; j < list.length; j++) {
        if (list[j].url) URL.revokeObjectURL(list[j].url);
      }
      catPhotos[keys[i]] = [];
      setCatProgress(keys[i], 0);
    }
    pendingReplace = {};
    renderAllCategories();
    setCatError("building", "");
  }

  /* Wire the per-category sections (build + delegation) */
  var sectionsHost = q("#photoSections");
  if (sectionsHost) {
    buildSections();

    sectionsHost.addEventListener("click", function (e) {
      var drop = e.target.closest(".ps-drop");
      if (drop) {
        var inp = drop.querySelector(".ps-input");
        if (inp) inp.click();
        return;
      }
      var btn = e.target.closest(".ps-tbtn");
      if (!btn) return;
      var key = btn.getAttribute("data-cat");
      var idx = parseInt(btn.getAttribute("data-idx"), 10);
      if (btn.getAttribute("data-act") === "remove") { removePhoto(key, idx); return; }
      if (btn.getAttribute("data-act") === "replace") {
        pendingReplace[key] = idx;
        var inp = sectionsHost.querySelector('.ps-input[data-cat="' + key + '"]');
        if (inp) inp.click();
      }
    });

    sectionsHost.addEventListener("change", function (e) {
      var inp = e.target.closest(".ps-input");
      if (!inp) return;
      var key = inp.getAttribute("data-cat");
      var repIdx = (pendingReplace[key] != null) ? pendingReplace[key] : null;
      pendingReplace[key] = null;
      addFiles(key, inp.files, repIdx);
      inp.value = "";
    });

    ["dragenter", "dragover"].forEach(function (ev) {
      sectionsHost.addEventListener(ev, function (e) {
        var drop = e.target.closest(".ps-drop");
        if (!drop) return;
        e.preventDefault();
        e.stopPropagation();
        drop.classList.add("dragover");
      });
    });

    ["dragleave", "drop"].forEach(function (ev) {
      sectionsHost.addEventListener(ev, function (e) {
        var drop = e.target.closest(".ps-drop");
        if (!drop) return;
        e.preventDefault();
        e.stopPropagation();
        drop.classList.remove("dragover");
      });
    });

    sectionsHost.addEventListener("drop", function (e) {
      var drop = e.target.closest(".ps-drop");
      if (!drop || !e.dataTransfer) return;
      e.preventDefault();
      drop.classList.remove("dragover");
      var key = drop.getAttribute("data-cat");
      var repIdx = (pendingReplace[key] != null) ? pendingReplace[key] : null;
      pendingReplace[key] = null;
      addFiles(key, e.dataTransfer.files, repIdx);
    });
  }

  /* Food/Mess section only when the Mess amenity is enabled */
  var messChk = q("#amenityMess");
  if (messChk) {
    messChk.addEventListener("change", function () {
      if (!messChk.checked && catPhotos["food"] && catPhotos["food"].length) {
        var food = catPhotos["food"];
        for (var i = 0; i < food.length; i++) {
          if (food[i].url) URL.revokeObjectURL(food[i].url);
        }
        catPhotos["food"] = [];
        renderCategory("food");
        showToast("Food / Mess photos cleared — the Mess amenity is off.", "info");
      }
      updateSectionState("food");
      updatePublishGate();
    });
  }

  /* ─── Create property form ─── */
  var createForm = q("#formCreateProperty");
  if (createForm) {
    var createBtn = q("#createPropertyBtn");
    var createError = q("#createError");

    createForm.addEventListener("submit", function (e) {
      e.preventDefault();
      if (createBtn.disabled) return;
      createError.textContent = "";
      setCatError("building", "");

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

      /* Publish gate: every required photo section must be complete. */
      var missing = [];
      for (var c = 0; c < PHOTO_CATEGORIES.length; c++) {
        var cat = PHOTO_CATEGORIES[c];
        if (!catVisible(cat)) continue;
        if (cat.req && catPhotos[cat.key].length < cat.min) missing.push(cat);
      }
      if (missing.length) {
        var names = [];
        for (var m = 0; m < missing.length; m++) names.push(missing[m].title);
        createError.textContent = "Publishing is blocked until these required photo sections are complete: " + names.join(", ") + ".";
        var first = q('.ps-card[data-cat="' + missing[0].key + '"]');
        if (first) {
          first.scrollIntoView({ behavior: "smooth", block: "center" });
          first.classList.add("flash");
          setTimeout(function () { first.classList.remove("flash"); }, 1600);
        }
        return;
      }

      var amenityIds = [];
      var checks = qa('input[name="amenity_ids"]:checked');
      for (var i = 0; i < checks.length; i++) amenityIds.push(parseInt(checks[i].value, 10));

      var fd = new FormData();
      fd.append("title", title);
      fd.append("description", (q("#pDescription").value || "").trim() || "");
      fd.append("property_type_id", q("#pType").value || "");
      fd.append("room_type_id", q("#pRoomType").value || "");
      fd.append("address", address);
      fd.append("city", city);
      fd.append("state", (q("#pState").value || "").trim() || "");
      fd.append("rent_amount", parseFloat(rent));
      fd.append("deposit_amount", parseFloat(q("#pDeposit").value) || 0);
      fd.append("available_from", q("#pAvailable").value || "");
      fd.append("total_rooms", parseInt(q("#pRooms").value, 10) || 1);
      fd.append("total_bathrooms", parseInt(q("#pBathrooms").value, 10) || 1);
      fd.append("floor_number", q("#pFloor").value || "");
      fd.append("total_floors", q("#pTotalFloors").value || "");
      fd.append("furnishing_status", q("#pFurnishing").value || "unfurnished");
      for (var a = 0; a < amenityIds.length; a++) fd.append("amenity_ids[]", amenityIds[a]);

      /* Photos are appended grouped by category: categories[] + images[] are parallel.
       * The server picks Building Front View as the cover automatically. */
      var uploadOrder = [];  // per-category byte ranges for progress
      var uploadTotal = 0;
      for (var c2 = 0; c2 < PHOTO_CATEGORIES.length; c2++) {
        var cat2 = PHOTO_CATEGORIES[c2];
        if (!catVisible(cat2)) continue;
        var list = catPhotos[cat2.key];
        for (var k = 0; k < list.length; k++) {
          fd.append("categories[]", cat2.key);
          fd.append("images[]", list[k].file, list[k].file.name || ("photo-" + cat2.key + "-" + (k + 1) + ".jpg"));
          uploadOrder.push({ cat: cat2.key, bytes: list[k].file.size || 0 });
          uploadTotal += list[k].file.size || 0;
        }
      }

      createBtn._origText = createBtn.innerHTML;
      createBtn.disabled = true;
      createBtn.classList.add("btn-loading");

      var xhr = new XMLHttpRequest();
      xhr.open("POST", "/api/properties/create.php");

      xhr.upload.addEventListener("progress", function (ev) {
        if (!ev.lengthComputable) return;
        var loaded = ev.loaded;
        var pctAll = uploadTotal > 0 ? loaded / uploadTotal : 0;
        var cum = 0;
        for (var u = 0; u < uploadOrder.length; u++) {
          cum += uploadOrder[u].bytes;
          if (loaded >= cum) {
            setCatProgress(uploadOrder[u].cat, 1);
          } else {
            var segStart = uploadTotal > 0 ? (cum - uploadOrder[u].bytes) / uploadTotal : 0;
            var segEnd = uploadTotal > 0 ? cum / uploadTotal : 1;
            var frac = (segEnd > segStart) ? (pctAll - segStart) / (segEnd - segStart) : 1;
            setCatProgress(uploadOrder[u].cat, Math.max(0, Math.min(1, frac)));
            break;
          }
        }
        createBtn.innerHTML = '<i class="fas fa-cloud-arrow-up"></i> Uploading photos ' + Math.round(pctAll * 100) + "%";
      });

      xhr.addEventListener("load", function () {
        createBtn.disabled = false;
        createBtn.classList.remove("btn-loading");
        if (createBtn._origText) createBtn.innerHTML = createBtn._origText;

        var res;
        try { res = JSON.parse(xhr.responseText); } catch (err) { res = null; }

        if (xhr.status >= 200 && xhr.status < 300 && res && res.success) {
          showToast(res.message || "Property listed for review.", "success");
          createForm.reset();
          resetPhotos();
          closeCreateModal();
          loadDashboard();
        } else if (xhr.status === 403) {
          createError.textContent = (res && res.message) || "You need an active subscription to list properties.";
        } else if (xhr.status === 401) {
          localStorage.removeItem("stayrent_user");
          window.location.href = "/?login=1";
        } else {
          var errs = res && res.errors;
          if (errs) {
            var msgs = Object.keys(errs).map(function (key) { return errs[key]; });
            createError.textContent = msgs.join(" ");
            /* Highlight the category card responsible, if any */
            var catKey = null;
            var categories = PHOTO_CATEGORIES.map(function (x) { return x.key; });
            for (var key in errs) {
              if (categories.indexOf(key) !== -1) { catKey = key; break; }
            }
            if (catKey) {
              var card = q('.ps-card[data-cat="' + catKey + '"]');
              if (card) {
                card.scrollIntoView({ behavior: "smooth", block: "center" });
                card.classList.add("flash");
                setTimeout(function () { card.classList.remove("flash"); }, 1600);
              }
            }
          } else {
            createError.textContent = (res && res.message) || "Failed to create property.";
          }
        }
      });

      xhr.addEventListener("error", function () {
        createBtn.disabled = false;
        createBtn.classList.remove("btn-loading");
        if (createBtn._origText) createBtn.innerHTML = createBtn._origText;
        createError.textContent = "Connection error. Please check your network.";
      });

      xhr.send(fd);
    });
  }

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
