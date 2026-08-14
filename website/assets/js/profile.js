/* StayRent — Profile / Edit Profile page
 * Loads profile data, saves edits, and handles photo upload with
 * Cropper.js (drag & drop, camera capture, preview, 5MB JPG/PNG/WEBP).
 * Conventions: var / plain functions.
 */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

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

  /* ─── Auth guard ─── */
  var token = localStorage.getItem("stayrent_token");
  var authUser = null;
  try { authUser = JSON.parse(localStorage.getItem("stayrent_user") || "null"); } catch (e) { /* ignore */ }
  if (!window.StayRentRoute || !StayRentRoute.guard(null)) return;

  var profile = null;
  var cropper = null;

  /* ─── Element refs ─── */
  var avatarEl = q("#profileAvatar");
  var nameEl = q("#profileName");
  var emailEl = q("#profileEmail");
  var phoneEl = q("#profilePhone");
  var roleEl = q("#profileRole");

  var form = q("#profileForm");
  var pfName = q("#pfName");
  var pfDob = q("#pfDob");
  var pfGender = q("#pfGender");
  var pfCity = q("#pfCity");
  var pfState = q("#pfState");
  var pfCollege = q("#pfCollege");
  var pfBusiness = q("#pfBusiness");
  var pfAadhaarNote = q("#pfAadhaarNote");

  var openPhotoBtn = q("#openPhotoModal");
  var photoModal = q("#photoModal");
  var closePhotoBtn = q("#closePhotoModal");
  var dropzone = q("#photoDropzone");
  var cropStage = q("#cropStage");
  var cropImage = q("#cropImage");
  var fileInput = q("#photoFileInput");
  var camInput = q("#photoCameraInput");
  var savePhotoBtn = q("#savePhotoBtn");
  var cancelCropBtn = q("#cancelCropBtn");
  var browseBtn = q("#browseBtn");
  var cameraBtn = q("#cameraBtn");

  /* College autocomplete (shared module in college-autocomplete.js) */
  var collegeCtrl = null;
  var pfCollegeInput = q("#pfCollege");
  var pfCollegeWrap = q("#pfCollegeWrap");
  if (pfCollegeInput && pfCollegeWrap && window.StayRentCollege) {
    collegeCtrl = StayRentCollege.init({
      input: pfCollegeInput,
      wrap: pfCollegeWrap,
      suggest: q("#pfCollegeSuggest"),
      mapsLink: q("#pfCollegeMapLink"),
      hidden: {
        placeId: q("#pfCollegePlaceId"),
        lat: q("#pfCollegeLat"),
        lng: q("#pfCollegeLng"),
        address: q("#pfCollegeAddress"),
        city: q("#pfCollegeCity"),
        state: q("#pfCollegeState"),
        country: q("#pfCollegeCountry"),
      },
    });
  }

  function refreshAvatar() {
    if (avatarEl && window.renderAvatar) renderAvatar(authUser, avatarEl, 96);
  }
  function refreshNav() {
    if (window.renderNavUser) renderNavUser();
  }
  function refreshCompletion() {
    if (window.initProfileCard) initProfileCard();
  }

  function persistUser(changes) {
    for (var k in changes) { if (Object.prototype.hasOwnProperty.call(changes, k)) authUser[k] = changes[k]; }
    try { localStorage.setItem("stayrent_user", JSON.stringify(authUser)); } catch (e) { /* ignore */ }
  }

  /* ─── Load profile ─── */
  function loadProfile() {
    fetch("/api/users/profile.php", { headers: { Authorization: "Bearer " + token } })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (!res.body.success) {
          if (res.status === 401) { localStorage.removeItem("stayrent_token"); localStorage.removeItem("stayrent_user"); window.location.href = "/?login=1"; }
          return;
        }
        profile = res.body.data.profile || {};
        var u = res.body.data.user || authUser;
        var extra = res.body.data.extra || {};

        if (nameEl) nameEl.textContent = u.full_name;
        if (emailEl) emailEl.textContent = u.email;
        if (phoneEl) phoneEl.textContent = u.phone || "—";
        if (roleEl) roleEl.textContent = String(u.role || "student").replace("_", " ").replace(/\b\w/g, function (c) { return c.toUpperCase(); });

        pfName.value = u.full_name || "";
        pfDob.value = profile.date_of_birth || "";
        pfGender.value = profile.gender || "";
        pfCity.value = u.city || "";
        pfState.value = u.state || "";
        pfCollege.value = profile.college_name || "";
        if (collegeCtrl) {
          var setH = function (id, val) { var el = q(id); if (el) el.value = val == null ? "" : val; };
          setH("#pfCollegePlaceId", profile.college_place_id);
          setH("#pfCollegeLat", profile.college_latitude);
          setH("#pfCollegeLng", profile.college_longitude);
          setH("#pfCollegeAddress", profile.college_address);
          setH("#pfCollegeCity", profile.college_city);
          setH("#pfCollegeState", profile.college_state);
          setH("#pfCollegeCountry", profile.college_country);
          collegeCtrl.refresh();
        }
        pfBusiness.value = extra.business_name || "";

        if (pfAadhaarNote) {
          if (extra.police_verification_status === "verified") {
            pfAadhaarNote.innerHTML = '✅ <b>Verified</b> — your Aadhaar is confirmed.';
          } else if (extra.government_id_number) {
            pfAadhaarNote.innerHTML = "⏳ <b>Pending review</b> — your Aadhaar was submitted at signup and is being verified.";
          } else {
            pfAadhaarNote.innerHTML = "Your Aadhaar was collected at signup. If missing, it is pending review.";
          }
        }

        applyRoleVisibility(u.role);
        refreshAvatar();
        refreshCompletion();
      })
      .catch(function () { showToast("Could not load your profile. Please try again.", "error"); });
  }

  function applyRoleVisibility(role) {
    qa(".pf-role").forEach(function (el) { el.classList.remove("pf-show"); });
    if (role === "student" || role === "citizen") { var s = q(".pf-student"); if (s) s.classList.add("pf-show"); }
    else if (role === "owner") { var o = q(".pf-owner"); if (o) o.classList.add("pf-show"); }
    else if (role === "service_provider") { var p = q(".pf-provider"); if (p) p.classList.add("pf-show"); }
  }

  /* ─── Save profile ─── */
  if (form) {
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var saveBtn = q("#pfSave");
      if (saveBtn.disabled) return;

      var body = { full_name: pfName.value.trim() };
      if (pfDob.value) body.date_of_birth = pfDob.value;
      if (pfGender.value) body.gender = pfGender.value;
      if (pfCity.value.trim()) body.city = pfCity.value.trim();
      if (pfState.value.trim()) body.state = pfState.value.trim();
      if (authUser.role === "student" || authUser.role === "citizen") {
        body.college_name = pfCollegeInput.value.trim() || null;
        if (pfCollegeInput.value.trim()) {
          if (collegeCtrl) {
            var sel = collegeCtrl.selection();
            if (sel && sel.placeId) {
              body.college_place_id = sel.placeId;
              if (sel.latitude != null) body.college_latitude = sel.latitude;
              if (sel.longitude != null) body.college_longitude = sel.longitude;
              if (sel.address) body.college_address = sel.address;
              if (sel.city) body.college_city = sel.city;
              if (sel.state) body.college_state = sel.state;
              if (sel.country) body.college_country = sel.country;
            }
          }
        } else {
          body.college_place_id = null;
          body.college_latitude = null;
          body.college_longitude = null;
          body.college_address = null;
          body.college_city = null;
          body.college_state = null;
          body.college_country = null;
        }
      }
      if (authUser.role === "service_provider" && pfBusiness.value.trim()) body.business_name = pfBusiness.value.trim();

      saveBtn.disabled = true;
      var orig = saveBtn.innerHTML;
      saveBtn.innerHTML = '<span class="spinner"></span> Saving...';

      fetch("/api/users/profile.php", {
        method: "PUT",
        headers: { Authorization: "Bearer " + token, "Content-Type": "application/json" },
        body: JSON.stringify(body),
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          saveBtn.disabled = false;
          saveBtn.innerHTML = orig;
          if (res.body.success) {
            persistUser({ full_name: body.full_name, city: body.city, state: body.state });
            if (nameEl) nameEl.textContent = body.full_name;
            if (window.initProfileCard) initProfileCard();
            showToast("Profile updated successfully!", "success");
          } else {
            showToast(res.body.message || "Failed to save changes.", "error");
          }
        })
        .catch(function () {
          saveBtn.disabled = false;
          saveBtn.innerHTML = orig;
          showToast("Connection error while saving.", "error");
        });
    });
  }

  /* ─── Logout ─── */
  var logoutBtn = q("#pfLogout");
  if (logoutBtn) {
    logoutBtn.addEventListener("click", function () {
      localStorage.removeItem("stayrent_token");
      localStorage.removeItem("stayrent_user");
      window.location.href = "/";
    });
  }

  /* ═══════════════ Photo upload + crop ═══════════════ */
  var MAX_BYTES = 5 * 1024 * 1024;
  var TYPES = /^image\/(jpe?g|png|webp)$/;

  function openModal() { if (photoModal) photoModal.classList.add("active"); }
  function closeModal() {
    if (cropper) { cropper.destroy(); cropper = null; }
    if (photoModal) photoModal.classList.remove("active");
    if (cropStage) cropStage.classList.remove("has-image");
    if (savePhotoBtn) savePhotoBtn.style.display = "none";
    if (cancelCropBtn) cancelCropBtn.style.display = "none";
    if (dropzone) dropzone.style.display = "";
  }

  if (openPhotoBtn) openPhotoBtn.addEventListener("click", openModal);
  if (closePhotoBtn) closePhotoBtn.addEventListener("click", closeModal);
  if (cancelCropBtn) cancelCropBtn.addEventListener("click", closeModal);
  if (photoModal) {
    photoModal.addEventListener("click", function (e) { if (e.target === photoModal) closeModal(); });
  }

  function handleFile(file) {
    if (!file) return;
    if (!TYPES.test(file.type)) { showToast("Only JPEG, PNG or WEBP images are allowed.", "error"); return; }
    if (file.size > MAX_BYTES) { showToast("Image must be under 5MB.", "error"); return; }
    var url = URL.createObjectURL(file);
    if (cropper) { cropper.destroy(); cropper = null; }
    cropImage.src = url;
    cropImage.onload = function () {
      cropStage.classList.add("has-image");
      if (dropzone) dropzone.style.display = "none";
      if (savePhotoBtn) savePhotoBtn.style.display = "";
      if (cancelCropBtn) cancelCropBtn.style.display = "";
      cropper = new Cropper(cropImage, {
        aspectRatio: 1,
        viewMode: 1,
        dragMode: "move",
        autoCropArea: 0.85,
        background: false,
        responsive: true,
        guides: true,
        center: true,
        highlight: false,
        cropBoxMovable: true,
        cropBoxResizable: true,
        toggleDragModeOnDblclick: false,
      });
    };
  }

  if (fileInput) fileInput.addEventListener("change", function () { handleFile(this.files && this.files[0]); });
  if (camInput) camInput.addEventListener("change", function () { handleFile(this.files && this.files[0]); });
  if (browseBtn) browseBtn.addEventListener("click", function () { if (fileInput) fileInput.click(); });
  if (cameraBtn) cameraBtn.addEventListener("click", function () { if (camInput) camInput.click(); });

  if (dropzone) {
    ["dragover", "dragenter"].forEach(function (ev) {
      dropzone.addEventListener(ev, function (e) { e.preventDefault(); dropzone.classList.add("drag"); });
    });
    ["dragleave", "drop"].forEach(function (ev) {
      dropzone.addEventListener(ev, function (e) { e.preventDefault(); dropzone.classList.remove("drag"); });
    });
    dropzone.addEventListener("drop", function (e) {
      var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) handleFile(f);
    });
  }

  if (savePhotoBtn) {
    savePhotoBtn.addEventListener("click", function () {
      if (!cropper) return;
      savePhotoBtn.disabled = true;
      var orig = savePhotoBtn.innerHTML;
      savePhotoBtn.innerHTML = '<span class="spinner"></span> Uploading...';

      var canvas = cropper.getCroppedCanvas({ width: 400, height: 400 });
      canvas.toBlob(function (blob) {
        var fd = new FormData();
        fd.append("file", blob, "profile.jpg");

        fetch("/api/users/profile-photo.php", {
          method: "POST",
          headers: { Authorization: "Bearer " + token },
          body: fd,
        })
          .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
          .then(function (res) {
            savePhotoBtn.disabled = false;
            savePhotoBtn.innerHTML = orig;
            if (res.body.success) {
              persistUser({ profile_photo: res.body.data.photo_url });
              refreshAvatar();
              refreshNav();
              refreshCompletion();
              closeModal();
              showToast("Profile photo updated!", "success");
            } else {
              showToast(res.body.message || "Upload failed.", "error");
            }
          })
          .catch(function () {
            savePhotoBtn.disabled = false;
            savePhotoBtn.innerHTML = orig;
            showToast("Connection error while uploading.", "error");
          });
      }, "image/jpeg", 0.92);
    });
  }

  /* ─── Init ─── */
  loadProfile();
})();
