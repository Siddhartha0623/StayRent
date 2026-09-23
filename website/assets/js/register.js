/* StayRent — Premium Registration
 * var / plain functions to match codebase conventions.
 */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  var state = {
    countryCode: "+91",
    role: "",
    serviceCategory: "",
    moreServices: [],
    govIdType: "",
    otpPhone: "",
    otpVerified: false,
    otpCode: "",
    devOtp: null,
    resendTimer: null,
    resendLeft: 0,
  };

  var API = "/api";

  function apiUrl(p) { return API + p; }

  /* ─── Helpers ─── */
  function showErr(field, message) {
    if (!field) return;
    field.classList.add("err");
    var note = field.closest(".field") ? field.closest(".field").querySelector(".field-note") : null;
    if (note) note.textContent = message;
  }
  function clearErr(field) {
    if (!field) return;
    field.classList.remove("err");
    var note = field.closest(".field") ? field.closest(".field").querySelector(".field-note") : null;
    if (note && note.getAttribute("data-static") === null) note.textContent = "";
  }

  function fullPhone() {
    var num = q("#regPhone").value.replace(/\D/g, "");
    return state.countryCode + num;
  }

  /* ═══════════════ Custom dropdown component ═══════════════ */
  function initDropdown(cfg) {
    var dd = {
      trigger: cfg.trigger,
      menu: cfg.menu,
      items: cfg.items,
      value: cfg.initialValue || "",
      label: cfg.initialLabel || "",
      index: -1,
      onChange: cfg.onChange || function () {},
    };

    var selectedEl = q(".cdd-value .cdd-label", dd.trigger);
    if (!selectedEl) selectedEl = q(".cdd-value", dd.trigger);

    function setLabel(label, isPlaceholder) {
      if (isPlaceholder) {
        selectedEl.innerHTML = '<span class="ph">' + label + "</span>";
      } else {
        selectedEl.textContent = label;
      }
    }

    function renderItems() {
      var html = "";
      for (var i = 0; i < dd.items.length; i++) {
        var it = dd.items[i];
        html +=
          '<div class="cdd-item" data-index="' + i + '" role="option">' +
          (it.icon ? '<span class="cdd-ic"><i class="fas ' + it.icon + '"></i></span>' : (it.flag ? '<span class="flag">' + it.flag + "</span>" : '<span class="cdd-ic"></span>')) +
          "<span>" + it.label + "</span>" +
          '<i class="fas fa-check cdd-check"></i>' +
          "</div>";
      }
      dd.menu.innerHTML = html;
      var els = qa(".cdd-item", dd.menu);
      for (var j = 0; j < els.length; j++) {
        els[j].addEventListener("mousedown", function (ev) {
          ev.preventDefault();
          var idx = parseInt(this.getAttribute("data-index"), 10);
          select(idx);
        });
        els[j].addEventListener("mouseenter", function () {
          setHover(parseInt(this.getAttribute("data-index"), 10));
        });
      }
    }

    function setHover(idx) {
      dd.index = idx;
      var els = qa(".cdd-item", dd.menu);
      for (var i = 0; i < els.length; i++) {
        els[i].classList.toggle("hover", i === idx);
      }
    }

    function refreshSelected() {
      var els = qa(".cdd-item", dd.menu);
      for (var i = 0; i < els.length; i++) {
        var it = els[i];
        if (dd.value && dd.items[i] && dd.items[i].value === dd.value) {
          it.classList.add("selected");
          els[i].scrollIntoView({ block: "nearest" });
        } else {
          it.classList.remove("selected");
        }
      }
    }

    function select(idx) {
      var it = dd.items[idx];
      if (!it) return;
      dd.value = it.value;
      dd.label = it.label;
      setLabel(it.label, false);
      refreshSelected();
      close();
      dd.onChange(it.value, it);
    }

    function open() {
      if (dd.menu.querySelectorAll(".cdd-item").length === 0) renderItems();
      dd.trigger.parentNode.classList.add("open");
      dd.trigger.setAttribute("aria-expanded", "true");
      refreshSelected();
      if (dd.index < 0) {
        var selIdx = 0;
        for (var i = 0; i < dd.items.length; i++) {
          if (dd.items[i].value === dd.value) { selIdx = i; break; }
        }
        setHover(selIdx);
      } else {
        setHover(dd.index);
      }
    }

    function close() {
      dd.trigger.parentNode.classList.remove("open");
      dd.trigger.setAttribute("aria-expanded", "false");
    }

    dd.trigger.addEventListener("click", function (e) {
      e.stopPropagation();
      var wasOpen = dd.trigger.parentNode.classList.contains("open");
      document.querySelectorAll(".cdd.open").forEach(function (el) { el.classList.remove("open"); });
      if (!wasOpen) open();
    });

    dd.trigger.addEventListener("keydown", function (e) {
      if (e.key === "Enter" || e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        open();
      } else if (e.key === "Escape") {
        close();
      }
    });

    dd.menu.addEventListener("keydown", function (e) {
      e.preventDefault();
      if (e.key === "ArrowDown") setHover(Math.min(dd.index + 1, dd.items.length - 1));
      else if (e.key === "ArrowUp") setHover(Math.max(dd.index - 1, 0));
      else if (e.key === "Enter") select(dd.index >= 0 ? dd.index : 0);
      else if (e.key === "Escape") close();
    });

    // Init
    renderItems();
    if (dd.value) {
      var init = dd.items.filter(function (x) { return x.value === dd.value; })[0];
      if (init) setLabel(init.label, false);
    } else {
      setLabel(cfg.placeholder || "Select", true);
    }

    dd.select = select;
    dd.close = close;
    dd.open = open;
    dd.setItems = function (newItems) {
      dd.items = newItems;
      dd.value = "";
      dd.label = "";
      dd.index = -1;
      setLabel(cfg.placeholder || "Select", true);
      renderItems();
    };

    return dd;
  }

  /* Close all dropdowns on outside click */
  document.addEventListener("click", function (e) {
    if (!e.target.closest(".cdd")) {
      qa(".cdd.open").forEach(function (el) { el.classList.remove("open"); });
    }
  });

  /* ═══════════════ Role dropdown ═══════════════ */
  var roleTrigger = q("#roleTrigger");
  var roleMenu = q("#roleMenu");
  var roleDD = null;

  /* Smoothly reveal one role-specific field block (or hide all).
   * Uses .show/.hide classes so CSS drives the animation. */
  function showRoleField(cls) {
    var fields = q("#roleFields");
    var blocks = fields ? fields.querySelectorAll(".rf") : [];
    for (var i = 0; i < blocks.length; i++) {
      var el = blocks[i];
      if (el.classList.contains("show")) {
        el.classList.remove("show");
        el.classList.add("hide");
        (function (e) {
          setTimeout(function () {
            if (!e.classList.contains("show")) {
              e.style.display = "none";
              e.classList.remove("hide");
            }
          }, 200);
        })(el);
      } else {
        el.style.display = "none";
      }
    }
    if (fields) fields.classList.add("show");
    if (cls) {
      var target = q(cls);
      if (target) {
        target.style.display = "grid";
        void target.offsetWidth; /* force reflow so the entrance animation plays */
        target.classList.add("show");
      }
    }
  }

  if (roleTrigger && roleMenu) {
    roleDD = initDropdown({
      trigger: roleTrigger,
      menu: roleMenu,
      placeholder: "I am a...",
      items: [
        { value: "student", label: "Student", icon: "fa-graduation-cap" },
        { value: "citizen", label: "Citizen", icon: "fa-user-tie" },
        { value: "owner", label: "Property Owner", icon: "fa-building" },
        { value: "service_provider", label: "Service Provider", icon: "fa-tools" },
      ],
      onChange: function (value) {
        state.role = value;
        q("#regRoleHidden").value = value;
        if (value === "student" || value === "citizen") showRoleField(".rf-student");
        else if (value === "owner") showRoleField(".rf-owner");
        else if (value === "service_provider") showRoleField(".rf-provider");
        else showRoleField(null);
        checkCreateEligibility();
      },
    });
  }

  /* ═══════════════ Country code dropdown ═══════════════ */
  var ccTrigger = q("#ccTrigger");
  var ccMenu = q("#ccMenu");
  if (ccTrigger && ccMenu) {
    initDropdown({
      trigger: ccTrigger,
      menu: ccMenu,
      initialValue: "+91",
      initialLabel: "🇮🇳 +91",
      items: [
        { value: "+91", label: "+91 India", flag: "🇮🇳" },
        { value: "+1", label: "+1 USA", flag: "🇺🇸" },
        { value: "+44", label: "+44 UK", flag: "🇬🇧" },
        { value: "+971", label: "+971 UAE", flag: "🇦🇪" },
        { value: "+65", label: "+65 Singapore", flag: "🇸🇬" },
        { value: "+61", label: "+61 Australia", flag: "🇦🇺" },
        { value: "+81", label: "+81 Japan", flag: "🇯🇵" },
        { value: "+94", label: "+94 Sri Lanka", flag: "🇱🇰" },
      ],
      onChange: function (value) { state.countryCode = value; },
    });
  }

  /* ═══════════════ Service category dropdown ═══════════════ */
  /* Categories load from the API so the form always matches the
   * database (Water Supplier, Laundry, Gas Delivery, ...). */
  var catTrigger = q("#catTrigger");
  var catMenu = q("#catMenu");
  var FA_CAT_ICONS = {
    electrician: "fa-bolt", plumber: "fa-shower", carpenter: "fa-hammer",
    "ac-repair": "fa-snowflake", "water-supplier": "fa-tint",
    "house-cleaning": "fa-broom", "tv-repair": "fa-tv", "home-cook": "fa-utensils",
    "home-kitchen": "fa-kitchen-set",
    "ro-repair": "fa-glass-water", cleaning: "fa-broom",
    "pest-control": "fa-bug", painting: "fa-paint-roller", moving: "fa-truck",
    internet: "fa-wifi", laundry: "fa-shirt",
    "gas-cylinder": "fa-fire", appliance: "fa-plug",
  };
  if (catTrigger && catMenu) {
    var catDD = initDropdown({
      trigger: catTrigger,
      menu: catMenu,
      placeholder: "Select service type",
      items: [{ value: "", label: "Loading categories...", icon: "fa-circle-notch fa-spin" }],
      onChange: function (value) {
        state.serviceCategory = value;
        q("#regServiceCategory").value = value;
        // If the primary changes to a category already added as additional,
        // drop it from the additional set to avoid a duplicate.
        if (value) {
          var n = parseInt(value, 10);
          if (state.moreServices.indexOf(n) !== -1) {
            state.moreServices = state.moreServices.filter(function (id) { return id !== n; });
            renderRegChips();
            refreshRegMoreItems();
          }
        }
        checkCreateEligibility();
      },
    });

    fetch(apiUrl("/services/categories.php"))
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.success && res.data && res.data.length) {
          CATS = res.data;
          catDD.setItems(res.data.map(function (c) {
            return {
              value: String(c.id),
              label: c.name,
              icon: FA_CAT_ICONS[c.slug] || "fa-tools",
            };
          }));
        } else {
          catDD.setItems([]);
        }
        initRegMoreDropdown();
      })
      .catch(function () {
        catDD.setItems([]);
        initRegMoreDropdown();
      });
  }

  /* ═══════════════ Additional services (More Services) ═══════════════ */
  var CATS = [];
  var moreDD = null;

  function regCatName(id) {
    for (var i = 0; i < CATS.length; i++) {
      if (CATS[i].id === id) return CATS[i].name;
    }
    return null;
  }

  function regCatItems() {
    var primaryId = state.serviceCategory ? parseInt(state.serviceCategory, 10) : 0;
    return CATS.filter(function (c) {
      return c.id !== primaryId && state.moreServices.indexOf(c.id) === -1;
    }).map(function (c) {
      return {
        value: String(c.id),
        label: c.name,
        icon: FA_CAT_ICONS[c.slug] || "fa-tools",
      };
    });
  }

  function refreshRegMoreItems() {
    if (!moreDD) return;
    var items = regCatItems();
    moreDD.setItems(items);
    if (items.length === 0) {
      moreDD.trigger.querySelector(".cdd-value .cdd-label").innerHTML = '<span class="ph">No more services to add</span>';
    }
  }

  function renderRegChips() {
    var wrap = q("#regMoreChips");
    if (!wrap) return;
    var html = "";
    for (var i = 0; i < state.moreServices.length; i++) {
      var id = state.moreServices[i];
      var name = regCatName(id) || ("Service " + id);
      html +=
        '<span class="reg-chip" data-id="' + id + '">' +
          "<span>" + name + "</span>" +
          '<button type="button" class="reg-chip-x" data-remove="' + id + '" aria-label="Remove ' + name + '"><i class="fas fa-times"></i></button>' +
        "</span>";
    }
    wrap.innerHTML = html;
    q("#regAdditionalServices").value = state.moreServices.join(",");
    wrap.classList.toggle("has-chips", state.moreServices.length > 0);

    var xs = qa(".reg-chip-x", wrap);
    for (var j = 0; j < xs.length; j++) {
      xs[j].addEventListener("click", function () {
        var rid = parseInt(this.getAttribute("data-remove"), 10);
        state.moreServices = state.moreServices.filter(function (x) { return x !== rid; });
        renderRegChips();
        refreshRegMoreItems();
      });
    }
  }

  function initRegMoreDropdown() {
    var moreTrigger = q("#regMoreTrigger");
    var moreMenu = q("#regMoreMenu");
    if (!moreTrigger || !moreMenu) return;
    var items = regCatItems();
    moreDD = initDropdown({
      trigger: moreTrigger,
      menu: moreMenu,
      placeholder: "+ Add another service",
      items: items,
      onChange: function (value) {
        var id = parseInt(value, 10);
        if (!id || state.moreServices.indexOf(id) !== -1) return;
        state.moreServices.push(id);
        renderRegChips();
        refreshRegMoreItems();
      },
    });
    renderRegChips();
    refreshRegMoreItems();
  }

  /* ═══════════════ Government ID (required for service providers) ═══════════════ */
  var GOV_ID_TYPES = [
    { value: "aadhaar", label: "Aadhaar" },
    { value: "pan", label: "PAN Card" },
    { value: "passport", label: "Passport" },
    { value: "voter_id", label: "Voter ID" },
    { value: "driving_license", label: "Driving Licence" },
    { value: "other", label: "Other Government ID" },
  ];

  var govTypeTrigger = q("#govTypeTrigger");
  var govTypeMenu = q("#govTypeMenu");
  if (govTypeTrigger && govTypeMenu) {
    initDropdown({
      trigger: govTypeTrigger,
      menu: govTypeMenu,
      placeholder: "Select ID type",
      items: GOV_ID_TYPES,
      onChange: function (value) {
        state.govIdType = value;
        q("#regGovIdType").value = value;
        checkCreateEligibility();
      },
    });
  }

  /* ═══════════════ Password strength ═══════════════ */
  var pwInput = q("#regPassword");
  var pwBars = qa(".pw-bars i");
  var pwLabel = q("#pwStrengthLabel");
  var pwChecks = qa(".pw-checks .ck");

  function calcStrength(pw) {
    var checks = [
      pw.length >= 8,
      /[A-Z]/.test(pw),
      /[a-z]/.test(pw),
      /\d/.test(pw),
      /[^A-Za-z0-9]/.test(pw),
    ];
    var score = 0;
    for (var i = 0; i < checks.length; i++) if (checks[i]) score++;
    return { score: score, checks: checks };
  }

  function updateStrength() {
    var pw = pwInput ? pwInput.value : "";
    if (!pw) {
      for (var z = 0; z < pwBars.length; z++) { pwBars[z].className = ""; }
      if (pwLabel) { pwLabel.textContent = ""; pwLabel.className = ""; }
      for (var c = 0; c < pwChecks.length; c++) pwChecks[c].classList.remove("ok");
      return;
    }
    var r = calcStrength(pw);
    var label = "";
    var cls = "";
    var fills = [0, 0, 0, 0];
    if (r.score === 0 || r.score === 1) { label = "Weak"; cls = "weak"; fills = [1, 0, 0, 0]; }
    else if (r.score === 2) { label = "Fair"; cls = "fair"; fills = [1, 1, 0, 0]; }
    else if (r.score === 3) { label = "Good"; cls = "good"; fills = [1, 1, 1, 0]; }
    else if (r.score >= 4) { label = "Strong"; cls = "strong"; fills = [1, 1, 1, 1]; }

    for (var i = 0; i < pwBars.length; i++) {
      var on = fills[i] === 1;
      pwBars[i].className = "fill-" + r.score + (on ? " on" : "");
    }
    if (pwLabel) { pwLabel.textContent = label; pwLabel.className = cls; }
    var labels = ["8+ characters", "Uppercase letter", "Lowercase letter", "Number", "Special character"];
    for (var j = 0; j < pwChecks.length; j++) {
      pwChecks[j].classList.toggle("ok", r.checks[j]);
      var ic = pwChecks[j].querySelector("i");
      if (ic) ic.className = r.checks[j] ? "fas fa-check" : "fas fa-circle";
      pwChecks[j].childNodes[1].textContent = " " + labels[j];
    }
  }
  if (pwInput) pwInput.addEventListener("input", updateStrength);

  /* Show / hide password */
  var pwToggle = q("#pwToggle");
  if (pwToggle && pwInput) {
    pwToggle.addEventListener("click", function () {
      var show = pwInput.type === "password";
      pwInput.type = show ? "text" : "password";
      pwToggle.innerHTML = show ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
    });
  }

  /* ═══════════════ College autocomplete ═══════════════ */
  /* Google Places-style (place_id + coords + address) when a Maps key is
   * configured, otherwise the bundled offline list. Shared module lives in
   * college-autocomplete.js. */
  var collegeInput = q("#regCollege");
  var collegeWrap = q("#collegeWrap");
  var collegeList = q("#collegeSuggest");
  var collegeCtrl = null;

  if (collegeInput && collegeWrap && collegeList && window.StayRentCollege) {
    collegeCtrl = StayRentCollege.init({
      input: collegeInput,
      wrap: collegeWrap,
      suggest: collegeList,
      mapsLink: q("#regCollegeMapLink"),
      hidden: {
        placeId: q("#regCollegePlaceId"),
        lat: q("#regCollegeLat"),
        lng: q("#regCollegeLng"),
        address: q("#regCollegeAddress"),
        city: q("#regCollegeCity"),
        state: q("#regCollegeState"),
        country: q("#regCollegeCountry"),
      },
    });
  }

  /* ═══════════════ OTP boxes ═══════════════ */
  var otpBoxes = qa(".otp-box");
  var verifyBtn = q("#verifyOtpBtn");
  var createBtn = q("#createAccountBtn");
  var otpStatus = q("#otpStatus");
  var verifiedChip = q("#verifiedChip");

  function otpCode() {
    var s = "";
    for (var i = 0; i < otpBoxes.length; i++) s += otpBoxes[i].value || "";
    return s;
  }
  function allFilled() { return otpCode().length === otpBoxes.length; }

  function focusBox(i) { if (otpBoxes[i]) otpBoxes[i].focus(); }

  if (otpBoxes.length) {
    for (var b = 0; b < otpBoxes.length; b++) {
      (function (box, idx) {
        box.addEventListener("input", function (e) {
          var val = e.target.value.replace(/\D/g, "").slice(-1);
          box.value = val;
          box.classList.toggle("filled", !!val);
          if (val && idx < otpBoxes.length - 1) focusBox(idx + 1);
          box.classList.remove("err");
          state.otpCode = otpCode();
          updateOtpButtons();
          if (allFilled() && !state.otpVerified && q("#otpPhoneHolder").textContent) {
            verifyOtp();
          }
        });
        box.addEventListener("keydown", function (e) {
          if (e.key === "Backspace" && !box.value && idx > 0) { focusBox(idx - 1); }
          if (e.key === "ArrowLeft" && idx > 0) { e.preventDefault(); focusBox(idx - 1); }
          if (e.key === "ArrowRight" && idx < otpBoxes.length - 1) { e.preventDefault(); focusBox(idx + 1); }
        });
        box.addEventListener("paste", function (e) {
          e.preventDefault();
          var text = (e.clipboardData || window.clipboardData).getData("text").replace(/\D/g, "").slice(0, otpBoxes.length);
          for (var i = 0; i < text.length; i++) {
            if (otpBoxes[i]) { otpBoxes[i].value = text.charAt(i); otpBoxes[i].classList.add("filled"); }
          }
          if (text.length) focusBox(Math.min(idx + text.length, otpBoxes.length - 1));
          state.otpCode = otpCode();
          updateOtpButtons();
        });
      })(otpBoxes[b], b);
    }
  }

  function updateOtpButtons() {
    var filled = allFilled();
    if (verifyBtn) verifyBtn.disabled = !filled;
    if (state.otpVerified && createBtn) createBtn.disabled = false;
  }

  /* ─── Send OTP ─── */
  var resendBtn = q("#resendOtpBtn");
  var resendLabel = q("#resendLabel");

  function startResendTimer(secs) {
    if (state.resendTimer) clearInterval(state.resendTimer);
    state.resendLeft = secs;
    if (resendBtn) resendBtn.disabled = true;
    if (resendLabel) resendLabel.textContent = "(" + secs + ")";
    state.resendTimer = setInterval(function () {
      state.resendLeft--;
      if (resendLabel) resendLabel.textContent = "(" + state.resendLeft + ")";
      if (state.resendLeft <= 0) {
        clearInterval(state.resendTimer);
        if (resendBtn) { resendBtn.disabled = false; }
        if (resendLabel) resendLabel.textContent = "";
      }
    }, 1000);
  }

  function sendOtp(button, idleHtml) {
    idleHtml = idleHtml || '<i class="fas fa-paper-plane"></i> Send OTP';
    var num = q("#regPhone").value.replace(/\D/g, "");
    if (!/^\d{10}$/.test(num)) {
      setOtpStatus("Enter a valid 10-digit mobile number first.", "err");
      return;
    }
    var phone = fullPhone();
    if (button) {
      button.disabled = true;
      button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
    }
    fetch(apiUrl("/auth/send-otp.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ phone: phone }),
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (button) { button.disabled = false; button.innerHTML = idleHtml; }
        if (res.body.success) {
          state.otpPhone = res.body.data.phone;
          q("#otpPhoneHolder").textContent = res.body.data.phone;
          if (res.body.data.dev_otp && location.hostname === "localhost") {
            state.devOtp = res.body.data.dev_otp;
            var hint = q("#devOtpHint");
            if (hint) {
              hint.style.display = "";
              hint.setAttribute("data-otp", res.body.data.dev_otp);
            }
          }
          setOtpStatus("OTP sent to " + res.body.data.phone, "ok");
          startResendTimer(res.body.data.resend_in || 30);
          clearOtpBoxes();
          focusBox(0);
        } else {
          setOtpStatus(res.body.message || "Could not send OTP.", "err");
        }
      })
      .catch(function () {
        if (button) { button.disabled = false; button.innerHTML = idleHtml; }
        setOtpStatus("Connection error. Please check your network.", "err");
      });
  }

  function clearOtpBoxes() {
    for (var i = 0; i < otpBoxes.length; i++) { otpBoxes[i].value = ""; otpBoxes[i].classList.remove("filled", "err"); }
    state.otpCode = "";
    updateOtpButtons();
  }

  function setOtpStatus(msg, type) {
    if (!otpStatus) return;
    otpStatus.textContent = msg || "";
    otpStatus.className = "otp-status " + (type || "");
  }

  /* ─── Verify OTP ─── */
  function verifyOtp() {
    if (state.otpVerified) return;
    var code = otpCode();
    if (code.length !== otpBoxes.length) { setOtpStatus("Enter the full 6-digit code.", "err"); return; }
    if (!state.otpPhone) { setOtpStatus("Request an OTP first.", "err"); return; }
    if (verifyBtn) { verifyBtn.disabled = true; verifyBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verifying...'; }

    fetch(apiUrl("/auth/verify-otp.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ phone: state.otpPhone, otp: code }),
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (verifyBtn) { verifyBtn.disabled = false; verifyBtn.innerHTML = '<i class="fas fa-check-circle"></i> Verify OTP'; }
        if (res.body.success && res.body.data.verified) {
          state.otpVerified = true;
          state.otpCode = code;
          setOtpStatus("", "");
          if (verifiedChip) verifiedChip.classList.add("show");
          updateOtpButtons();
          showToast("Phone verified successfully!", "success");
          var createWrap = q("#createAccountWrap");
          if (createWrap) createWrap.scrollIntoView({ behavior: "smooth", block: "center" });
        } else {
          setOtpStatus(res.body.message || "Verification failed. Try again.", "err");
          for (var i = 0; i < otpBoxes.length; i++) otpBoxes[i].classList.add("err");
        }
      })
      .catch(function () {
        if (verifyBtn) { verifyBtn.disabled = false; verifyBtn.innerHTML = '<i class="fas fa-check-circle"></i> Verify OTP'; }
        setOtpStatus("Connection error while verifying.", "err");
      });
  }

  if (verifyBtn) verifyBtn.addEventListener("click", verifyOtp);
  if (resendBtn) resendBtn.addEventListener("click", function () {
    if (state.resendLeft > 0) return;
    setOtpStatus("", "");
    if (verifiedChip) verifiedChip.classList.remove("show");
    state.otpVerified = false;
    updateOtpButtons();
    sendOtp(resendBtn, '<i class="fas fa-sync-alt"></i> Resend OTP');
  });

  /* Dev OTP helper (development builds only — auto-filled from dev_otp) */
  var devFill = q("#devFill");
  if (devFill) {
    devFill.addEventListener("click", function () {
      var hint = q("#devOtpHint");
      if (!hint) return;
      var code = hint.getAttribute("data-otp") || "";
      for (var i = 0; i < otpBoxes.length && i < code.length; i++) {
        otpBoxes[i].value = code.charAt(i);
        otpBoxes[i].classList.add("filled");
      }
      state.otpCode = otpCode();
      updateOtpButtons();
      verifyOtp();
    });
  }

  /* ═══════════════ Step navigation ═══════════════ */
  function showPanel(n) {
    var panels = qa(".reg-panel");
    for (var i = 0; i < panels.length; i++) panels[i].classList.remove("active");
    var target = q('[data-panel="' + n + '"]');
    if (target) target.classList.add("active");

    var steps = qa(".reg-step");
    for (var j = 0; j < steps.length; j++) {
      var s = parseInt(steps[j].getAttribute("data-step"), 10);
      steps[j].classList.toggle("active", s === n);
      steps[j].classList.toggle("done", s < n);
    }
    var lines = qa(".reg-step-line");
    for (var k = 0; k < lines.length; k++) lines[k].classList.toggle("done", k < n - 1);
  }

  /* ─── Continue (Step 1 → Step 2) ─── */
  var continueBtn = q("#continueBtn");
  var formError = q("#formError");

  function checkCreateEligibility() {}

  function validateStep1() {
    var ok = true;
    var errBox = formError;
    if (errBox) errBox.textContent = "";

    var name = q("#regName");
    if (!name.value.trim() || name.value.trim().length < 2) { showErr(name, "Please enter your full name"); ok = false; } else clearErr(name);

    var email = q("#regEmail");
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) { showErr(email, "Please enter a valid email"); ok = false; } else clearErr(email);

    var phone = q("#regPhone");
    if (!/^\d{10}$/.test(phone.value.replace(/\D/g, ""))) { showErr(phone, "Enter a 10-digit mobile number"); ok = false; } else clearErr(phone);

    var pw = pwInput.value;
    var pwR = calcStrength(pw);
    if (pwR.score < 3) { showErr(pwInput, "Use a stronger password (8+ chars, upper, lower, number)"); ok = false; } else clearErr(pwInput);

    if (!state.role) { showErr(roleTrigger, "Select your role"); ok = false; } else clearErr(roleTrigger);

    // Role-specific
    if (state.role === "owner") {
      var aadhaar = q("#regAadhaar");
      if (!/^\d{12}$/.test(aadhaar.value.replace(/\s/g, ""))) { showErr(aadhaar, "Aadhaar must be 12 digits"); ok = false; } else clearErr(aadhaar);
      var pan = q("#regPan");
      if (pan.value.trim() && !/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(pan.value.trim().toUpperCase())) { showErr(pan, "Invalid PAN format"); ok = false; } else clearErr(pan);
    }
    if (state.role === "service_provider") {
      if (!state.serviceCategory) { showErr(catTrigger, "Select a service type"); ok = false; } else clearErr(catTrigger);
      var govType = q("#regGovIdType");
      var govNum = q("#regGovIdNumber");
      if (!state.govIdType) { showErr(govTypeTrigger, "Select a government ID type"); ok = false; } else clearErr(govTypeTrigger);
      if (!govNum.value.trim()) { showErr(govNum, "Enter your government ID number"); ok = false; } else clearErr(govNum);
    }

    var terms = q("#regTerms");
    if (!terms.checked) { if (errBox) errBox.textContent = "Please agree to the Terms & Privacy Policy to continue."; ok = false; }

    return ok;
  }

  if (continueBtn) {
    continueBtn.addEventListener("click", function () {
      if (!validateStep1()) return;
      showPanel(2);
      // Preload phone into OTP panel and auto-send
      q("#otpPhoneHolder").textContent = fullPhone();
      state.otpPhone = fullPhone();
      clearOtpBoxes();
      setOtpStatus("", "");
      if (verifiedChip) verifiedChip.classList.remove("show");
      state.otpVerified = false;
      updateOtpButtons();
      sendOtp(null);
    });
  }

  /* Back to edit */
  var backBtn = q("#backToEdit");
  if (backBtn) {
    backBtn.addEventListener("click", function () {
      showPanel(1);
      if (state.resendTimer) clearInterval(state.resendTimer);
      if (resendBtn) resendBtn.disabled = false;
      if (resendLabel) resendLabel.textContent = "";
    });
  }

  /* ═══════════════ Create account ═══════════════ */
  var registerForm = q("#registerForm");

  function redirectByRole(role) {
    if (window.StayRentRoute && StayRentRoute.redirectByRole(role)) return;
    window.location.href = "/";
  }

  function showSuccess(user) {
    showPanel(3);
    var avEl = q("#successAvatar");
    if (avEl && window.renderAvatar) renderAvatar(user, avEl, 84);
    var count = 2.6;
    var interval = setInterval(function () {
      count -= 0.1;
      if (count <= 0) {
        clearInterval(interval);
        redirectByRole(user.role);
      }
    }, 100);
  }

  if (registerForm) {
    registerForm.addEventListener("submit", function (e) {
      e.preventDefault();
      if (createBtn.disabled) return;
      if (!state.otpVerified) { showToast("Please verify your mobile OTP first.", "error"); return; }

      var fd = new FormData();
      fd.append("full_name", q("#regName").value.trim());
      fd.append("email", q("#regEmail").value.trim());
      fd.append("phone", fullPhone());
      fd.append("password", pwInput.value);
      fd.append("role", state.role);
      fd.append("otp", state.otpCode);

      if (state.role === "student" || state.role === "citizen") {
        var college = q("#regCollege");
        if (college && college.value.trim()) fd.append("college_name", college.value.trim());
        if (collegeCtrl && collegeCtrl.selection()) {
          var sel = collegeCtrl.selection();
          if (sel.placeId) fd.append("college_place_id", sel.placeId);
          if (sel.latitude != null) fd.append("college_latitude", sel.latitude);
          if (sel.longitude != null) fd.append("college_longitude", sel.longitude);
          if (sel.address) fd.append("college_address", sel.address);
          if (sel.city) fd.append("college_city", sel.city);
          if (sel.state) fd.append("college_state", sel.state);
          if (sel.country) fd.append("college_country", sel.country);
        }
      }
      if (state.role === "owner") {
        fd.append("aadhaar_number", q("#regAadhaar").value.replace(/\s/g, ""));
        var pan = q("#regPan").value.trim().toUpperCase();
        if (pan) fd.append("pan_number", pan);
        if (q("#regPropertyVerify").checked) fd.append("property_verification", "1");
      }
      if (state.role === "service_provider") {
        fd.append("service_category_id", state.serviceCategory);
        fd.append("government_id_type", state.govIdType);
        fd.append("government_id_number", q("#regGovIdNumber").value.trim());
        if (state.moreServices.length) {
          fd.append("additional_service_ids", state.moreServices.join(","));
        }
      }

      // Loading state
      var original = createBtn.innerHTML;
      createBtn.disabled = true;
      createBtn.innerHTML = '<span class="spinner"></span> Creating Account...';

      fetch(apiUrl("/auth/register.php"), {
        method: "POST",
        body: fd,
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          if (res.body.success && res.body.data) {
            var data = res.body.data;
            try {
              localStorage.setItem("stayrent_user", JSON.stringify(data.user));
            } catch (err) { /* storage full / private mode */ }
            showSuccess(data.user);
          } else {
            createBtn.disabled = false;
            createBtn.innerHTML = original;
            var errs = res.body.errors;
            var msg = "";
            if (errs) {
              var keys = Object.keys(errs);
              for (var i = 0; i < keys.length; i++) msg += (msg ? " " : "") + errs[keys[i]];
            } else {
              msg = res.body.message || "Registration failed. Please try again.";
            }
            if (formError) formError.textContent = msg;
            showToast(msg, "error");
            showPanel(1);
          }
        })
        .catch(function () {
          createBtn.disabled = false;
          createBtn.innerHTML = original;
          if (formError) formError.textContent = "Connection error. Please check your network.";
          showToast("Connection error. Please try again.", "error");
        });
    });
  }

  /* ═══════════════ Toast ═══════════════ */
  var toastContainer = q("#toastContainer");
  if (!toastContainer) {
    toastContainer = document.createElement("div");
    toastContainer.className = "toast-container";
    toastContainer.id = "toastContainer";
    document.body.appendChild(toastContainer);
  }

  function showToast(message, type) {
    type = type || "info";
    var icons = { success: "fa-check-circle", error: "fa-exclamation-circle", info: "fa-info-circle" };
    var el = document.createElement("div");
    el.className = "toast toast-" + type;
    el.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i> ' + message;
    toastContainer.appendChild(el);
    requestAnimationFrame(function () { el.classList.add("show"); });
    setTimeout(function () {
      el.classList.remove("show");
      setTimeout(function () { el.remove(); }, 400);
    }, 3500);
  }

  /* ═══════════════ Init ───────────────────────────── */
  // Preselect owner when ?role=owner (from "Register as Owner" flow)
  try {
    var params = new URLSearchParams(window.location.search);
    var preselectRole = params.get("role");
    if (preselectRole && roleDD) {
      for (var ri = 0; ri < roleDD.items.length; ri++) {
        if (roleDD.items[ri].value === preselectRole) {
          roleDD.select(ri);
          break;
        }
      }
    }
  } catch (e) { /* ignore */ }
})();
