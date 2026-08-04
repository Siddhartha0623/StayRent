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

  /* ─── Property photo uploader ─── */
  var PHOTO_LABELS = [
    { value: "building",    text: "Building Front View", req: true },
    { value: "room",        text: "Room / Bedroom",      req: true },
    { value: "bathroom",    text: "Bathroom",            req: true },
    { value: "kitchen",     text: "Kitchen",             req: true },
    { value: "food",        text: "Food / Mess",         req: true, messOnly: true },
    { value: "common_area", text: "Common Area",         req: false },
    { value: "parking",     text: "Parking",             req: false },
    { value: "balcony",     text: "Balcony / Garden",    req: false }
  ];
  var PHOTO_MAX = 3;
  var PHOTO_MIN_SIZE = 300 * 1024;
  var PHOTO_MAX_SIZE = 1024 * 1024;
  var PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"];

  var selectedPhotos = []; // {file, url, label, isCover}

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
      return "Photo must not exceed 1MB (" + file.name + " is " + fmtSize(file.size) + ")";
    }
    return "";
  }

  function showPhotoError(msg) {
    var el = q("#photoError");
    if (!el) return;
    el.textContent = msg || "";
  }

  function buildLabelOptions(selected) {
    var messOn = q("#amenityMess") ? q("#amenityMess").checked : false;
    var req = '<optgroup label="Required photo">';
    var opt = '<optgroup label="Optional photo">';
    for (var i = 0; i < PHOTO_LABELS.length; i++) {
      var L = PHOTO_LABELS[i];
      if (L.messOnly && !messOn) continue;
      var html = '<option value="' + L.value + '"' + (selected === L.value ? " selected" : "") + ">" + L.text + "</option>";
      if (L.req) req += html; else opt += html;
    }
    req += "</optgroup>";
    opt += "</optgroup>";
    return req + opt;
  }

  function renderPhotoGrid() {
    var grid = q("#photoGrid");
    if (!grid) return;
    if (selectedPhotos.length === 0) {
      grid.innerHTML = "";
      return;
    }
    var html = "";
    for (var i = 0; i < selectedPhotos.length; i++) {
      var p = selectedPhotos[i];
      var badge = p.isCover ? ' <span class="photo-cover-badge"><i class="fas fa-crown"></i> Cover</span>' : "";
      html +=
        '<div class="photo-tile" data-idx="' + i + '">' +
        '<div class="photo-prev"><img src="' + p.url + '" alt="Photo ' + (i + 1) + '">' + badge + "</div>" +
        '<div class="photo-controls">' +
        '<select class="photo-label" data-idx="' + i + '">' + buildLabelOptions(p.label) + "</select>" +
        '<div class="photo-actions">' +
        '<button type="button" class="photo-btn photo-btn-cover' + (p.isCover ? " active" : "") + '" data-act="cover" data-idx="' + i + '" title="Make cover photo"><i class="fas fa-crown"></i></button>' +
        '<button type="button" class="photo-btn photo-btn-remove" data-act="remove" data-idx="' + i + '" title="Remove photo"><i class="fas fa-trash-alt"></i></button>' +
        "</div>" +
        "</div>" +
        "</div>";
    }
    grid.innerHTML = html;
  }

  function setCover(idx) {
    for (var i = 0; i < selectedPhotos.length; i++) selectedPhotos[i].isCover = (i === idx);
    renderPhotoGrid();
  }

  function addPhotos(fileList) {
    if (!fileList) return;
    var errors = [];
    var added = 0;
    for (var i = 0; i < fileList.length; i++) {
      var f = fileList[i];
      if (selectedPhotos.length >= PHOTO_MAX) {
        errors.push("Maximum " + PHOTO_MAX + " photos per property.");
        break;
      }
      var err = photoErrorMessage(f);
      if (err) {
        errors.push(err);
        continue;
      }
      selectedPhotos.push({ file: f, url: URL.createObjectURL(f), label: "room", isCover: selectedPhotos.length === 0 });
      added++;
    }
    if (errors.length) showPhotoError(errors.join(" "));
    else showPhotoError("");
    if (added) renderPhotoGrid();
  }

  function removePhoto(idx) {
    var p = selectedPhotos[idx];
    if (p && p.url) URL.revokeObjectURL(p.url);
    selectedPhotos.splice(idx, 1);
    if (selectedPhotos.length > 0 && !selectedPhotos.some(function (x) { return x.isCover; })) {
      selectedPhotos[0].isCover = true;
    }
    showPhotoError("");
    renderPhotoGrid();
  }

  function resetPhotos() {
    for (var i = 0; i < selectedPhotos.length; i++) {
      if (selectedPhotos[i].url) URL.revokeObjectURL(selectedPhotos[i].url);
    }
    selectedPhotos = [];
    var grid = q("#photoGrid");
    if (grid) grid.innerHTML = "";
    showPhotoError("");
    var input = q("#photoInput");
    if (input) input.value = "";
  }

  /* Wire drop zone + file input */
  var drop = q("#photoDrop");
  var fileInput = q("#photoInput");
  if (drop && fileInput) {
    drop.addEventListener("click", function () { fileInput.click(); });
    fileInput.addEventListener("change", function () { addPhotos(fileInput.files); });
    ["dragenter", "dragover"].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        e.preventDefault();
        e.stopPropagation();
        drop.classList.add("dragover");
      });
    });
    ["dragleave", "drop"].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        e.preventDefault();
        e.stopPropagation();
        drop.classList.remove("dragover");
      });
    });
    drop.addEventListener("drop", function (e) {
      if (e.dataTransfer && e.dataTransfer.files) addPhotos(e.dataTransfer.files);
    });
  }

  var photoGridEl = q("#photoGrid");
  if (photoGridEl) {
    photoGridEl.addEventListener("click", function (e) {
      var btn = e.target.closest(".photo-btn");
      if (!btn) return;
      var idx = parseInt(btn.getAttribute("data-idx"), 10);
      if (btn.getAttribute("data-act") === "cover") setCover(idx);
      else if (btn.getAttribute("data-act") === "remove") removePhoto(idx);
    });
    photoGridEl.addEventListener("change", function (e) {
      var sel = e.target.closest(".photo-label");
      if (!sel) return;
      var idx = parseInt(sel.getAttribute("data-idx"), 10);
      if (selectedPhotos[idx]) selectedPhotos[idx].label = sel.value;
    });
  }

  /* Food/Mess label only when the Mess amenity is enabled */
  var messChk = q("#amenityMess");
  if (messChk) {
    messChk.addEventListener("change", function () {
      var sels = qa(".photo-label");
      for (var i = 0; i < sels.length; i++) {
        var keep = sels[i].value;
        if (keep === "food" && !messChk.checked) keep = "room";
        sels[i].innerHTML = buildLabelOptions(keep);
      }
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
      showPhotoError("");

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
      if (selectedPhotos.length === 0) {
        createError.textContent = "Please upload at least one photo before submitting.";
        showPhotoError("Publishing is blocked until at least one photo is uploaded.");
        return;
      }

      var coverIndex = 0;
      for (var c = 0; c < selectedPhotos.length; c++) {
        if (selectedPhotos[c].isCover) { coverIndex = c; break; }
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
      for (var l = 0; l < selectedPhotos.length; l++) fd.append("labels[]", selectedPhotos[l].label);
      fd.append("cover_index", coverIndex);
      for (var f = 0; f < selectedPhotos.length; f++) fd.append("images[]", selectedPhotos[f].file);

      createBtn._origText = createBtn.innerHTML;
      createBtn.disabled = true;
      createBtn.classList.add("btn-loading");

      var xhr = new XMLHttpRequest();
      xhr.open("POST", "/api/properties/create.php");
      xhr.setRequestHeader("Authorization", "Bearer " + token);

      xhr.upload.addEventListener("progress", function (ev) {
        if (!ev.lengthComputable) return;
        var pct = Math.round((ev.loaded / ev.total) * 100);
        createBtn.innerHTML = '<i class="fas fa-cloud-arrow-up"></i> Uploading photos ' + pct + "%";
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
          localStorage.removeItem("stayrent_token");
          localStorage.removeItem("stayrent_user");
          window.location.href = "/?login=1";
        } else {
          var errs = res && res.errors;
          if (errs) {
            createError.textContent = Object.keys(errs).map(function (k) { return errs[k]; }).join(" ");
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
    localStorage.removeItem("stayrent_token");
    localStorage.removeItem("stayrent_user");
    showToast("You have been signed out.", "info");
    setTimeout(function () { window.location.href = "/"; }, 600);
  });
})();
