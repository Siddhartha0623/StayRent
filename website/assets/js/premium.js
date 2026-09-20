(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  /* ─── Toast system ─── */
  var toastContainer = q("#toastContainer");
  if (!toastContainer) {
    var tc = document.createElement("div");
    tc.className = "toast-container";
    tc.id = "toastContainer";
    document.body.appendChild(tc);
    toastContainer = tc;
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
    }, 4000);
  }

  /* ─── API config ─── */
  var API_BASE = "/api";

  function apiUrl(path) {
    return API_BASE + path;
  }

  /* ─── Auth state ───
   * The JWT lives in an HttpOnly cookie set by the server on login/register,
   * so it is never readable from JS. "Logged in" for the UI is indicated by
   * the non-sensitive stayrent_user profile object in localStorage; the
   * cookie (sent automatically with same-origin requests) is what actually
   * authenticates API calls. */
  var authUser = null;

  try {
    var stored = localStorage.getItem("stayrent_user");
    if (stored) authUser = JSON.parse(stored);
  } catch (e) { /* ignore */ }

  function getToken() { return null; }

  function setAuth(token, user) {
    authUser = user;
    if (user) { localStorage.setItem("stayrent_user", JSON.stringify(user)); } else { localStorage.removeItem("stayrent_user"); }
  }

  /* Shared logout: revoke the server-side token (which also clears the
   * HttpOnly cookie), then clear local UI state and redirect. */
  function stayRentLogout(redirect) {
    fetch("/api/auth/logout.php", { method: "POST" })
      .catch(function () { /* cookie cleared server-side even if the reply fails */ })
      .finally(function () {
        localStorage.removeItem("stayrent_token");
        localStorage.removeItem("stayrent_user");
        window.location.href = redirect || "/";
      });
  }

  function redirectByRole(role) {
    if (window.StayRentRoute && StayRentRoute.redirectByRole(role)) return;
    showToast("Welcome, " + (authUser ? authUser.full_name : "") + "! You are signed in as " + role.replace("_", " ") + ".", "success");
    closeAllModals();
  }

  /* Homepage is always a public landing page — never auto-redirect logged-in
   * users away from it.  Dashboards have their own guard for auth. */

  /* ─── Logged-in nav chip (avatar + profile link + logout) ─── */
  function renderNavUser() {
    // Re-read fresh auth so the chip always reflects the latest stored user
    if (!authUser) return;
    var authUser = null;
    try { var stored = localStorage.getItem("stayrent_user"); if (stored) authUser = JSON.parse(stored); } catch (e) { /* ignore */ }
    if (!authUser) return;
    var actions = document.querySelectorAll(".nav-actions");
    for (var i = 0; i < actions.length; i++) {
      var el = actions[i];
      // Leave dashboard nav (owns its own chip + logout buttons) untouched
      if (el.querySelector('[data-logout], #userChipName')) continue;
      if (el.getAttribute("data-nav-user") !== "done") {
        el.setAttribute("data-nav-user", "done");
        el.innerHTML = "";

        var wrap = document.createElement("div");
        wrap.className = "nav-user-wrap";

        var chip = document.createElement("a");
        chip.href = "/profile.php";
        chip.className = "nav-user";
        chip.title = "My Profile";
        var av = document.createElement("span");
        av.className = "nav-user-avatar";
        chip.appendChild(av);
        var nm = document.createElement("span");
        nm.className = "nav-user-name";
        nm.textContent = authUser.full_name || authUser.email || "";
        chip.appendChild(nm);
        wrap.appendChild(chip);

        var menu = document.createElement("div");
        menu.className = "nav-user-menu";
        var link = document.createElement("a");
        link.href = "/profile.php";
        link.innerHTML = '<i class="fas fa-user-pen"></i> Edit Profile';
        menu.appendChild(link);
        var out = document.createElement("button");
        out.type = "button";
        out.setAttribute("data-nav-logout", "");
        out.innerHTML = '<i class="fas fa-sign-out-alt"></i> Logout';
        menu.appendChild(out);
        wrap.appendChild(menu);

        el.appendChild(wrap);
      }
      // Always refresh the chip avatar (keeps it in sync after photo upload)
      var avEl = el.querySelector(".nav-user-avatar") || el.querySelector(".nav-user .avatar");
      if (avEl && window.renderAvatar) renderAvatar(authUser, avEl, 34);
    }
  }
  window.renderNavUser = renderNavUser;

  /* ─── Nav user dropdown toggle + logout ─── */
  document.addEventListener("click", function (e) {
    var chip = e.target.closest(".nav-user");
    if (chip) {
      e.preventDefault();
      var wrap = chip.closest(".nav-user-wrap");
      if (wrap) {
        var menus = document.querySelectorAll(".nav-user-menu.open");
        for (var i = 0; i < menus.length; i++) {
          if (menus[i] !== wrap.querySelector(".nav-user-menu")) menus[i].classList.remove("open");
        }
        var m = wrap.querySelector(".nav-user-menu");
        if (m) m.classList.toggle("open");
      }
      return;
    }
    if (e.target.closest("[data-nav-logout]")) {
      e.preventDefault();
      stayRentLogout();
      return;
    }
    var openMenus = document.querySelectorAll(".nav-user-menu.open");
    for (var j = 0; j < openMenus.length; j++) openMenus[j].classList.remove("open");
  });

  /* ─── Modal system ─── */
  function openModal(id) {
    closeAllModals();
    var el = q("#" + id);
    if (el) el.classList.add("active");
  }

  function closeModal(id) {
    var el = q("#" + id);
    if (el) el.classList.remove("active");
  }

  function closeAllModals() {
    qa(".modal-overlay.active").forEach(function (m) { m.classList.remove("active"); });
  }

  /* Brand the shared login modal for a specific intent (e.g. owner flow) */
  function brandLoginOwner(isOwner) {
    var box = q("#modalLogin");
    if (!box) return;
    var h3 = q(".modal-header h3", box);
    var p = q(".modal-header p", box);
    var footA = q(".modal-footer-text a", box);
    if (isOwner) {
      if (h3) h3.textContent = "Owner Sign In";
      if (p) p.textContent = "Sign in to list and manage your property on StayRent.";
      if (footA) { footA.textContent = "Register as Owner"; footA.href = "/register.php?role=owner"; }
    } else {
      if (h3) h3.textContent = "Welcome Back";
      if (p) p.textContent = "Sign in to your StayRent account";
      if (footA) { footA.textContent = "Get Started"; footA.href = "/register.php"; }
    }
  }

  /* ─── Button loading state ─── */
  function setLoading(btn, loading) {
    if (loading) {
      btn._origText = btn.innerHTML;
      btn.disabled = true;
      btn.classList.add("btn-loading");
    } else {
      btn.disabled = false;
      btn.classList.remove("btn-loading");
      if (btn._origText) btn.innerHTML = btn._origText;
    }
  }

  /* ─── Featured properties carousel (real data from API) ─── */
  var carouselTrack = q("#carouselTrack");
  var propertyTypeIcon = {
    hostel: "fa-bed", pg: "fa-bed", apartment: "fa-building", flat: "fa-building",
    studio: "fa-city", independent_house: "fa-home", room: "fa-door-open"
  };

  function escapeAttr(val) {
    return String(val).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
  }

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  window.__srPropImgFail = function (img) {
    var icon = img.getAttribute && img.getAttribute("data-fallback-icon") || "fa-bed";
    var el = document.createElement("i");
    el.className = "fas " + icon;
    el.setAttribute("aria-hidden", "true");
    if (img.replaceWith) { img.replaceWith(el); }
    else { img.parentNode.replaceChild(el, img); }
  };

  function renderPropertyCard(p) {
    var imgColor = "#4F46E5";
    var key = (p.property_type || "").toLowerCase().replace(/\s+/g, "_");
    if (key === "hostel" || key === "pg") imgColor = "#7C3AED";
    else if (key === "apartment" || key === "flat") imgColor = "#2DD4BF";
    else if (key === "studio") imgColor = "#FFB020";
    else if (key === "independent_house") imgColor = "#8B5CF6";

    var iconCls = propertyTypeIcon[key] || "fa-bed";
    var media;
    if (p.primary_image) {
      media = '<img src="' + escapeAttr(p.primary_image) + '" alt="' + escapeAttr(p.title || "Property") +
        '" loading="eager" draggable="false" data-fallback-icon="' + iconCls + '"' +
        ' onerror="window.__srPropImgFail && window.__srPropImgFail(this)">';
    } else {
      media = '<i class="fas ' + iconCls + '"></i>';
    }

    var rating = p.average_rating || 0;
    var badge = "";
    if (rating > 0) {
      badge = '<span class="prop-badge"><i class="fas fa-star"></i> ' + rating.toFixed(1) + '</span>';
    } else {
      badge = '<span class="prop-badge"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(p.city || "Available") + '</span>';
    }

    var details = [];
    if (p.city) details.push(escapeHtml(p.city));
    if (p.room_type) details.push(escapeHtml(p.room_type));
    if (p.total_rooms) details.push(p.total_rooms + " room" + (p.total_rooms > 1 ? "s" : ""));
    var detailLine = details.join(" - ");

    return (
      '<a class="prop-card" href="/property.php?id=' + (p.id || "") + '">' +
      '<div class="prop-img" style="background:linear-gradient(135deg,' + imgColor + ',' + imgColor + '88);color:#fff">' + media + "</div>" +
      '<div class="prop-body">' +
      "<h4>" + escapeHtml(p.title || "Property") + "</h4>" +
      '<p>&#x20B9;' + (p.rent_amount ? Number(p.rent_amount).toLocaleString("en-IN") : "N/A") + "/mo" + (detailLine ? " - " + detailLine : "") + "</p>" +
      badge +
      "</div>" +
      "</a>"
    );
  }

  if (carouselTrack) {
    fetch(apiUrl("/properties/featured.php?limit=9"))
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (!res.body.success || !res.body.data || res.body.data.length === 0) {
          // No real (non-demo) featured properties yet - keep the empty state.
          return;
        }
        var items = res.body.data;
        var html = "";
        for (var i = 0; i < items.length; i++) html += renderPropertyCard(items[i]);
        // Two identical copies wrapped in .prop-set for the exact -50% seamless loop
        carouselTrack.innerHTML = '<div class="prop-set">' + html + '</div><div class="prop-set" aria-hidden="true">' + html + "</div>";
      })
      .catch(function (err) {
        console.warn("[StayRent] Featured carousel fetch failed; keeping static cards.", err);
      });
  }

  /* ─── Draggable marquee / carousel (pointer drag + touch swipe) ─── */
  function installDraggableMarquee(container, track, dur) {
    if (!container || !track) return;
    var OPEN = "is-dragging";
    var REDUCED = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    var pressed = false, moved = false, suppressClick = false;
    var startX = 0, baseX = 0, seam = 0;

    function getSeam() {
      seam = track.scrollWidth / 2;
      if (!isFinite(seam) || seam <= 0) seam = track.getBoundingClientRect().width * 2;
      return seam;
    }

    function getX() {
      var t = getComputedStyle(track).transform;
      if (!t || t === "none") return 0;
      var m = t.match(/matrix\(([^)]+)\)/);
      if (!m) return 0;
      var parts = m[1].split(",");
      return parseFloat(parts[4]) || 0;
    }

    function applyX(x) { track.style.transform = "translate3d(" + x + "px,0,0)"; }

    function inRange(x) {
      if (!(seam > 0)) return x;
      while (x < -seam) x += seam;
      while (x > 0) x -= seam;
      return x;
    }

    container.addEventListener("pointerdown", function (e) {
      if (pressed) return;
      if (e.pointerType === "mouse" && e.button !== 0) return;
      if (e.pointerType === "touch" && e.isPrimary === false) return;
      getSeam();
      pressed = true; moved = false; suppressClick = false;
      startX = e.clientX;
      baseX = getX();
      track.style.animation = "none";   // freeze CSS animation; manual transform takes over
      track.style.animationDelay = "";
      applyX(baseX);
      container.classList.add(OPEN);
      track.classList.add(OPEN);
    });

    window.addEventListener("pointermove", function (e) {
      if (!pressed) return;
      var dx = e.clientX - startX;
      if (Math.abs(dx) > 8) moved = true;
      applyX(inRange(baseX + dx));
    });

    function finish() {
      if (!pressed) return;
      pressed = false;
      container.classList.remove(OPEN);
      track.classList.remove(OPEN);
      if (moved) suppressClick = true;
      if (!moved) {
        track.style.animation = "";
        track.style.animationDelay = "";
        track.style.transform = "";
        return;
      }
      var x = getX();
      if (REDUCED || !(seam > 0)) {
        track.style.animation = "";
        track.style.animationDelay = "";
        applyX(x);
        return;
      }
      var p = -x / seam;               // 0..1 into the loop
      if (p > 1) p = 1; if (p < 0) p = 0;
      track.style.transform = "";
      track.style.animation = "";
      track.style.animationDelay = (-(dur * p)).toFixed(4) + "s";
    }

    window.addEventListener("pointerup", finish);
    window.addEventListener("pointercancel", finish);

    container.addEventListener("click", function (e) {
      if (suppressClick) {
        suppressClick = false;
        e.stopImmediatePropagation();
        if (e.cancelable) e.preventDefault();
      }
    }, true);
  }

  installDraggableMarquee(q(".carousel-wrap"), carouselTrack, 25);
  installDraggableMarquee(q(".trusted-logos"), q(".trusted-track"), 20);

  /* ─── Stats counter ─── */
  var statNums = qa(".stat-num[data-to]");
  for (var i = 0; i < statNums.length; i++) {
    (function (el) {
      var target = parseInt(el.getAttribute("data-to"));
      if (isNaN(target)) return;
      var current = 0;
      var step = Math.ceil(target / 50);
      var interval = setInterval(function () {
        current += step;
        if (current >= target) { current = target; clearInterval(interval); }
        el.textContent = current.toLocaleString();
      }, 20);
    })(statNums[i]);
  }

  /* ─── Phone screen rotation ─── */
  var screens = qa(".ps-overlay");
  var phoneFeed = q("#phoneFeed");
  var screenIdx = 0;
  var screenOrder = ["feed", "map", "booking", "heart", "profile"];

  function showScreen(idx) {
    var name = screenOrder[idx];
    for (var i = 0; i < screens.length; i++) { screens[i].classList.remove("active"); }
    if (name === "feed") {
      if (phoneFeed) phoneFeed.style.display = "flex";
    } else {
      if (phoneFeed) phoneFeed.style.display = "none";
      for (var i = 0; i < screens.length; i++) {
        if (screens[i].getAttribute("data-screen") === name) screens[i].classList.add("active");
      }
    }
  }
  showScreen(0);
  setInterval(function () {
    screenIdx = (screenIdx + 1) % screenOrder.length;
    showScreen(screenIdx);
  }, 2500);

  /* ─── Phone mouse tilt ─── */
  var phoneMock = q(".phone-mock");
  var heroRight = q(".hero-right");
  if (phoneMock && heroRight) {
    heroRight.addEventListener("mousemove", function (e) {
      var rect = heroRight.getBoundingClientRect();
      var x = (e.clientX - rect.left) / rect.width;
      var y = (e.clientY - rect.top) / rect.height;
      var rotX = (y - 0.5) * 6;
      var rotY = (x - 0.5) * -6;
      phoneMock.style.transition = "transform 0.15s ease-out";
      phoneMock.style.transform = "perspective(800px) rotateX(" + rotX + "deg) rotateY(" + rotY + "deg)";
    });
    heroRight.addEventListener("mouseleave", function () {
      phoneMock.style.transition = "transform 0.4s ease";
      phoneMock.style.transform = "perspective(800px) rotateX(0deg) rotateY(0deg)";
    });
  }

  /* ─── Hero mouse parallax (max 6px, rAF-throttled) ─── */
  if (heroRight) {
    var mpPending = false;
    heroRight.style.willChange = "transform";
    document.addEventListener("mousemove", function (e) {
      if (mpPending) return;
      mpPending = true;
      requestAnimationFrame(function () {
        mpPending = false;
        var nx = (e.clientX / window.innerWidth) - 0.5;
        var ny = (e.clientY / window.innerHeight) - 0.5;
        heroRight.style.transform = "translate3d(" + (nx * 6).toFixed(2) + "px," + (ny * 6).toFixed(2) + "px,0)";
      });
    }, { passive: true });
    document.addEventListener("mouseleave", function () {
      heroRight.style.transition = "transform 0.5s ease";
      heroRight.style.transform = "translate3d(0,0,0)";
      setTimeout(function () { heroRight.style.transition = ""; }, 520);
    });
  }

  /* ─── Cursor glow ─── */
  var cursor = document.createElement("div");
  cursor.className = "cursor-glow";
  document.body.appendChild(cursor);
  cursor.style.opacity = "0";
  document.addEventListener("mousemove", function (e) {
    cursor.style.opacity = "1";
    cursor.style.transform = "translate(" + e.clientX + "px, " + e.clientY + "px) translate(-50%,-50%)";
  });
  document.addEventListener("mouseleave", function () { cursor.style.opacity = "0"; });

  /* ─── Navbar scroll (passive listener, rAF-throttled) ─── */
  var navbar = q("#navbar");
  if (navbar) {
    var navPending = false;
    var lastNavY = -1;
    function updateNavbar() {
      navPending = false;
      var sy = window.pageYOffset || document.documentElement.scrollTop;
      if (sy === lastNavY) return;
      lastNavY = sy;
      if (sy > 40) navbar.classList.add("scrolled");
      else navbar.classList.remove("scrolled");
    }
    window.addEventListener("scroll", function () {
      if (!navPending) {
        navPending = true;
        requestAnimationFrame(updateNavbar);
      }
    }, { passive: true });
    updateNavbar();
  }

  /* ─── Subtle hero parallax (max 6px) ─── */
  var heroBg = q(".hero-bg");
  if (heroBg) {
    var paraxPending = false;
    window.addEventListener("scroll", function () {
      if (paraxPending) return;
      paraxPending = true;
      requestAnimationFrame(function () {
        paraxPending = false;
        var y = window.pageYOffset || document.documentElement.scrollTop;
        var ty = Math.max(-6, Math.min(6, y * 0.06));
        heroBg.style.transform = "translate3d(0," + ty.toFixed(2) + "px,0)";
      });
    }, { passive: true });
  }

  /* ─── Smooth anchor scroll ─── */
  var anchors = qa("a[href^='#']");
  for (var i = 0; i < anchors.length; i++) {
    anchors[i].addEventListener("click", function (e) {
      var href = this.getAttribute("href");
      if (href === "#") return;
      var target = q(href);
      if (target) {
        e.preventDefault();
        target.scrollIntoView({ behavior: "smooth", block: "start" });
        closeAllModals();
      }
    });
  }

  /* ─── Button ripple (primary + glass) ─── */
  document.addEventListener("pointerdown", function (e) {
    var btn = e.target.closest(".btn-primary, .btn-glass");
    if (!btn) return;
    var rect = btn.getBoundingClientRect();
    var size = Math.max(rect.width, rect.height);
    var ripple = document.createElement("span");
    ripple.className = "btn-ripple";
    ripple.style.width = size + "px";
    ripple.style.height = size + "px";
    ripple.style.left = (e.clientX - rect.left - size / 2) + "px";
    ripple.style.top = (e.clientY - rect.top - size / 2) + "px";
    btn.appendChild(ripple);
    setTimeout(function () { if (ripple.parentNode) ripple.parentNode.removeChild(ripple); }, 700);
  });

  /* ================================================================ */
  /*  NEW INTERACTIVE LOGIC                                           */
  /* ================================================================ */

  /* ─── Data-modal button wiring ─── */
  document.addEventListener("click", function (e) {
    var cta = e.target.closest("#ctaListProperty");
    if (cta) {
      if (authUser && authUser.role === "owner") {
        e.preventDefault();
        window.location.href = "/owner/dashboard?create=1";
      }
      return;
    }
    var target = e.target.closest("[data-modal]");
    if (!target) return;
    e.preventDefault();
    var modal = target.getAttribute("data-modal");
    if (modal === "list-property") {
      if (authUser && authUser.role === "owner") {
        window.location.href = "/owner/dashboard?create=1";
      } else {
        openModal("modalListProperty");
      }
    } else if (modal === "login") {
      brandLoginOwner(target.getAttribute("data-login-context") === "owner");
      openModal("modalLogin");
    } else if (modal === "register") {
      window.location.href = "/register.php";
    } else if (modal === "search") {
      openModal("modalSearch");
      fetchFeaturedProperties();
    }
  });

  /* ─── Modal close buttons ─── */
  document.addEventListener("click", function (e) {
    var close = e.target.closest("[data-close]");
    if (close) { e.preventDefault(); closeModal(close.getAttribute("data-close")); }
  });

  /* ─── Close modal on overlay click ─── */
  document.addEventListener("click", function (e) {
    if (e.target.classList.contains("modal-overlay")) closeAllModals();
  });

  /* ─── Switch between login/register ─── */
  document.addEventListener("click", function (e) {
    var sw = e.target.closest("[data-switch]");
    if (!sw) return;
    e.preventDefault();
    var target = sw.getAttribute("data-switch");
    closeAllModals();
    if (target === "login") openModal("modalLogin");
    else if (target === "register") {
      if (sw.getAttribute("data-role") === "owner") {
        window.location.href = "/register.php?role=owner";
      } else {
        window.location.href = "/register.php";
      }
    }
  });

  /* ─── ESC to close modals ─── */
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") closeAllModals();
  });

  /* ─── Login form ─── */
  var formLogin = q("#formLogin");
  if (formLogin) {
    var loginBtn = q("#loginBtn");
    var loginError = q("#loginError");
    var loginEmail = q("#loginEmail");
    var loginPass = q("#loginPassword");

    formLogin.addEventListener("submit", function (e) {
      e.preventDefault();
      if (loginBtn.disabled) return;
      loginError.textContent = "";

      var email = loginEmail.value.trim();
      var password = loginPass.value;

      if (!email || !password) {
        loginError.textContent = "Please fill in all fields.";
        return;
      }

      setLoading(loginBtn, true);

      fetch(apiUrl("/auth/login.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email: email, password: password }),
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          setLoading(loginBtn, false);
          if (res.body.success) {
            var data = res.body.data;
            setAuth(data.token, data.user);
            showToast("Login successful! Welcome back, " + data.user.full_name + ".", "success");
            formLogin.reset();
            closeAllModals();
            renderNavUser();
            if (window.initProfileCard) initProfileCard();
            if (document.body.getAttribute("data-return-flow") !== null) {
              if (window.onStayPageLogin) window.onStayPageLogin(data.user);
            } else {
              redirectByRole(data.user.role);
            }
          } else {
            loginError.textContent = res.body.message || "Login failed. Please try again.";
            console.error("[StayRent] Login error:", res.body);
          }
        })
        .catch(function (err) {
          setLoading(loginBtn, false);
          loginError.textContent = "Connection error. Please check your network.";
          console.error("[StayRent] Login fetch error:", err);
        });
    });
  }

  /* ─── Register form ─── */
  var formRegister = q("#formRegister");
  if (formRegister) {
    var regBtn = q("#registerBtn");
    var regError = q("#registerError");
    var regName = q("#regName");
    var regEmail = q("#regEmail");
    var regPhone = q("#regPhone");
    var regPass = q("#regPassword");
    var regRole = q("#regRole");

    formRegister.addEventListener("submit", function (e) {
      e.preventDefault();
      if (regBtn.disabled) return;
      regError.textContent = "";

      var name = regName.value.trim();
      var email = regEmail.value.trim();
      var phone = regPhone.value.trim();
      var password = regPass.value;
      var role = regRole.value;

      if (!name || !email || !phone || !password) {
        regError.textContent = "Please fill in all fields.";
        return;
      }
      if (password.length < 6) {
        regError.textContent = "Password must be at least 6 characters.";
        return;
      }
      if (phone.length < 10) {
        regError.textContent = "Please enter a valid phone number.";
        return;
      }

      setLoading(regBtn, true);

      fetch(apiUrl("/auth/register.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          full_name: name,
          email: email,
          phone: phone,
          password: password,
          role: role,
        }),
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          setLoading(regBtn, false);
          if (res.body.success) {
            var data = res.body.data;
            setAuth(data.token, data.user);
            showToast("Account created! Welcome to StayRent, " + data.user.full_name + ".", "success");
            formRegister.reset();
            closeAllModals();
            redirectByRole(data.user.role);
          } else {
            regError.textContent = res.body.message || "Registration failed. Please try again.";
            console.error("[StayRent] Register error:", res.body);
          }
        })
        .catch(function (err) {
          setLoading(regBtn, false);
          regError.textContent = "Connection error. Please check your network.";
          console.error("[StayRent] Register fetch error:", err);
        });
    });
  }

  /* ================================================================ */
  /*  PREMIUM SEARCH MODAL                                             */
  /* ================================================================ */

  var SEARCH_TYPES = [
    { label: "PG", value: "pg" },
    { label: "Hostel", value: "hostel" },
    { label: "Apartment", value: "apartment" },
    { label: "Flat", value: "flat" },
    { label: "Shared Room", value: "shared_room" },
    { label: "Private Room", value: "private_room" },
    { label: "1BHK", value: "1bhk" },
    { label: "2BHK", value: "2bhk" },
    { label: "3BHK", value: "3bhk" },
    { label: "Villa", value: "villa" },
    { label: "Independent House", value: "house" },
  ];

  // Spec amenity chips mapped to DB amenity ids (null = no DB mapping yet)
  var SEARCH_AMENITIES = [
    { label: "WiFi", value: "1" },
    { label: "AC", value: "2" },
    { label: "Parking", value: "4" },
    { label: "Attached Bathroom", value: "0" },
    { label: "Food Included", value: "17" },
    { label: "Laundry", value: "16" },
    { label: "Lift", value: "12" },
    { label: "Power Backup", value: "9" },
    { label: "Gym", value: "5" },
    { label: "CCTV", value: "8" },
    { label: "Girls Only", value: "0" },
    { label: "Boys Only", value: "0" },
    { label: "Family", value: "0" },
    { label: "Pet Friendly", value: "0" },
  ];

  var SEARCH_MIN_BUDGET = [500, 1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 12000, 15000, 20000, 25000, 30000];
  var SEARCH_MAX_BUDGET = [1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 12000, 15000, 18000, 20000, 25000, 30000, 40000, 50000];
  var SEARCH_RADIUS = [2, 5, 10, 20];
  var SEARCH_AVAILABILITY = [
    { label: "Available Today", value: "today" },
    { label: "Available This Week", value: "this_week" },
    { label: "Available Next Month", value: "next_month" },
  ];
  var SEARCH_SORTS = [
    { label: "Lowest Price", value: "price_low" },
    { label: "Highest Price", value: "price_high" },
    { label: "Nearest", value: "nearest" },
    { label: "Highest Rated", value: "rating" },
    { label: "Newest", value: "newest" },
    { label: "Most Popular", value: "popular" },
  ];

  var srchModal = q("#modalSearch");
  var srchState = {
    city: "",
    min: 0,
    max: 0,
    near: false,
    radius: 5,
    availability: "",
    sort: "newest",
    lat: 0,
    lng: 0,
    locating: false,
  };

  function money(n) {
    if (!n) return "0";
    return Number(n).toLocaleString("en-IN");
  }

  function srchBuildChips(containerId, items) {
    var el = q(containerId);
    if (!el) return;
    var html = "";
    for (var i = 0; i < items.length; i++) {
      html += '<button type="button" class="srch-chip" data-value="' + items[i].value + '">' + items[i].label + "</button>";
    }
    el.innerHTML = html;
  }

  function srchSelectedValues(containerId) {
    var els = qa(containerId + " .srch-chip.selected");
    var out = [];
    for (var i = 0; i < els.length; i++) out.push(els[i].getAttribute("data-value"));
    return out;
  }

  function srchClearChips(containerId) {
    var els = qa(containerId + " .srch-chip.selected");
    for (var i = 0; i < els.length; i++) els[i].classList.remove("selected");
  }

  /* ─── Dropdowns (searchable) ─── */
  var srchDropdowns = {};

  function srchBuildDropdown(containerId, opts, label, placeholder, onPick) {
    var el = q(containerId);
    if (!el) return;
    el.innerHTML =
      '<button type="button" class="srch-dd-btn" data-dd-toggle>' +
      '<span class="srch-dd-value">' + label + "</span>" +
      '<i class="fas fa-chevron-down"></i></button>' +
      '<div class="srch-dd-panel">' +
      '<input type="text" class="srch-dd-search" placeholder="' + placeholder + '">' +
      '<div class="srch-dd-list">' +
      opts.map(function (o) {
        return '<button type="button" class="srch-dd-opt" data-dd-val="' + o + '">₹' + money(o) + "+</button>";
      }).join("") +
      "</div></div>";
    srchDropdowns[containerId] = { opts: opts, label: label, onPick: onPick || null };
    q(containerId + " .srch-dd-search").addEventListener("input", function () {
      var f = this.value.toLowerCase();
      var items = qa(containerId + " .srch-dd-opt");
      for (var i = 0; i < items.length; i++) {
        items[i].style.display = items[i].textContent.toLowerCase().indexOf(f) === -1 ? "none" : "";
      }
    });
  }

  function srchSetDropdownValue(containerId, val) {
    var el = q(containerId);
    if (!el) return;
    var btn = q(containerId + " .srch-dd-value");
    var opt = qa(containerId + " .srch-dd-opt");
    for (var i = 0; i < opt.length; i++) {
      var on = opt[i].getAttribute("data-dd-val") === String(val);
      opt[i].classList.toggle("selected", on);
      if (on && btn) btn.innerHTML = "₹" + money(val) + "+";
    }
  }

  /* ─── Modal shell ─── */
  function renderSearchModal() {
    if (!srchModal) return;

    srchModal.innerHTML =
      '<div class="modal-box srch-modal">' +
      '<button class="modal-close" data-close="modalSearch">&times;</button>' +
      '<div class="modal-header">' +
      '<div class="modal-icon"><i class="fas fa-search"></i></div>' +
      "<h3>Search Properties</h3>" +
      "<p>Find your perfect stay near campus</p>" +
      "</div>" +
      '<div class="srch-body">' +

      // 1. Location
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-map-marker-alt"></i> Location</div>' +
      '<div class="srch-gps-row">' +
      '<button type="button" class="srch-gps" id="srchUseLoc">' +
      '<i class="fas fa-location-crosshairs"></i> Use Current Location</button>' +
      '<span class="srch-gps-status" id="srchLocStatus"></span>' +
      "</div>" +
      '<div class="srch-city-wrap">' +
      '<i class="fas fa-city srch-city-ic"></i>' +
      '<input type="text" id="srchCityInput" class="srch-city-input" placeholder="Search city — Kolkata, Bangalore, Delhi..." autocomplete="off">' +
      '<div class="srch-city-drop" id="srchCityDrop"></div>' +
      "</div>" +
      "</div>" +

      // 2. Property type
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-building"></i> Property Type</div>' +
      '<div class="srch-chips" id="srchTypes"></div>' +
      "</div>" +

      // 3. Budget
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-tag"></i> Budget (Monthly Rent)</div>' +
      '<div class="srch-budget-row">' +
      '<div class="srch-dd" id="srchMinDd"></div>' +
      '<div class="srch-dd" id="srchMaxDd"></div>' +
      "</div>" +
      "</div>" +

      // 4. Nearby
      '<div class="srch-section">' +
      '<div class="srch-near-row">' +
      '<div class="srch-near-left">' +
      '<div class="srch-switch" id="srchNearSwitch" role="switch" aria-checked="false">' +
      '<span class="srch-switch-track"><span class="srch-switch-thumb"></span></span>' +
      "</div>" +
      '<div class="srch-near-label">' +
      '<span class="srch-near-title">Near College</span>' +
      '<span class="srch-near-sub">Only show stays close to campuses</span>' +
      "</div>" +
      "</div>" +
      '<div class="srch-radius" id="srchRadiusWrap" style="display:none">' +
      '<span class="srch-radius-label">Radius</span>' +
      '<div class="srch-radius-opts" id="srchRadius"></div>' +
      "</div>" +
      "</div>" +
      "</div>" +

      // 5. Amenities
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-wifi"></i> Amenities</div>' +
      '<div class="srch-chips srch-chips-amen" id="srchAmenities"></div>' +
      "</div>" +

      // 6. Availability
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-calendar-check"></i> Availability</div>' +
      '<div class="srch-chips srch-chips-avail" data-single="1" id="srchAvail"></div>' +
      "</div>" +

      // 7. Sort
      '<div class="srch-section">' +
      '<div class="srch-label"><i class="fas fa-sort-amount-down-alt"></i> Sort By</div>' +
      '<div class="srch-dd" id="srchSortDd"></div>' +
      "</div>" +

      // 8. Search button
      '<button type="button" class="srch-btn" id="srchBtn"><i class="fas fa-search"></i> Search Properties</button>' +
      '<div class="srch-error" id="srchError"></div>' +
      '<div class="srch-results" id="srchResults"></div>' +

      "</div></div>";

    srchBuildChips("#srchTypes", SEARCH_TYPES);
    srchBuildChips("#srchAmenities", SEARCH_AMENITIES);
    srchBuildChips("#srchAvail", SEARCH_AVAILABILITY);

    // Radius options
    var radHtml = "";
    for (var r = 0; r < SEARCH_RADIUS.length; r++) {
      var rv = SEARCH_RADIUS[r];
      radHtml += '<button type="button" class="srch-radius-opt' + (rv === 5 ? " selected" : "") + '" data-value="' + rv + '">' + rv + " km</button>";
    }
    q("#srchRadius").innerHTML = radHtml;

    srchBuildDropdown("#srchMinDd", SEARCH_MIN_BUDGET, "Minimum Rent", "Search minimum rent…", function (v) {
      srchState.min = v;
      if (srchState.max && v > srchState.max) { srchState.max = 0; srchSetDropdownValue("#srchMaxDd", 0); srchResetDropdownLabel("#srchMaxDd", "Maximum Rent"); }
    });
    srchBuildDropdown("#srchMaxDd", SEARCH_MAX_BUDGET, "Maximum Rent", "Search maximum rent…", function (v) {
      srchState.max = v;
      if (srchState.min && v < srchState.min) { srchState.min = 0; srchSetDropdownValue("#srchMinDd", 0); srchResetDropdownLabel("#srchMinDd", "Minimum Rent"); }
    });
    srchBuildDropdown("#srchSortDd", [], "Newest", "Search…", function (v) {
      srchState.sort = v;
    });
    // Sort dropdown uses custom option set (labels differ)
    var sortOpts = "";
    for (var s = 0; s < SEARCH_SORTS.length; s++) {
      sortOpts += '<button type="button" class="srch-dd-opt' + (SEARCH_SORTS[s].value === "newest" ? " selected" : "") + '" data-dd-val="' + SEARCH_SORTS[s].value + '">' + SEARCH_SORTS[s].label + "</button>";
    }
    q("#srchSortDd .srch-dd-list").innerHTML = sortOpts;
    q("#srchSortDd .srch-dd-search").addEventListener("input", function () {
      var f = this.value.toLowerCase();
      var items = qa("#srchSortDd .srch-dd-opt");
      for (var i = 0; i < items.length; i++) {
        items[i].style.display = items[i].textContent.toLowerCase().indexOf(f) === -1 ? "none" : "";
      }
    });
    q("#srchSortDd .srch-dd-value").textContent = "Newest";

    // Replace sort dropdown picker
    srchDropdowns["#srchSortDd"].onPick = function (v) {
      srchState.sort = v;
    };
  }

  function srchResetDropdownLabel(containerId, label) {
    var v = q(containerId + " .srch-dd-value");
    if (v) v.textContent = label;
  }

  /* ─── Dropdown open/close (delegated) ─── */
  document.addEventListener("click", function (e) {
    var toggle = e.target.closest("[data-dd-toggle]");
    if (toggle) {
      e.stopPropagation();
      var wrap = toggle.closest(".srch-dd");
      var wasOpen = wrap.classList.contains("open");
      qa(".srch-dd.open").forEach(function (d) { d.classList.remove("open"); });
      if (!wasOpen) wrap.classList.add("open");
      return;
    }
    var opt = e.target.closest(".srch-dd-opt");
    if (opt) {
      e.stopPropagation();
      var wrap2 = opt.closest(".srch-dd");
      var ddId = "#" + wrap2.id;
      var val = opt.getAttribute("data-dd-val");
      var dd = srchDropdowns[ddId];
      if (dd) {
        qa(ddId + " .srch-dd-opt").forEach(function (o) { o.classList.remove("selected"); });
        opt.classList.add("selected");
        var vEl = q(ddId + " .srch-dd-value");
        var isMoney = dd.opts.length > 0;
        if (vEl) vEl.textContent = isMoney ? "₹" + money(val) + "+" : opt.textContent;
        if (dd.onPick) dd.onPick(val);
      }
      wrap2.classList.remove("open");
      return;
    }
    qa(".srch-dd.open").forEach(function (d) { d.classList.remove("open"); });
  });

  /* ─── City autocomplete ─── */
  var srchCityInput, srchCityDrop, srchLocStatus, srchError, srchResults, srchBtn;
  var cityDebounce = null;
  var cityActiveIndex = -1;

  function setSrchCity(city, state) {
    srchState.city = city;
    if (srchCityInput) srchCityInput.value = city;
    if (srchCityDrop) srchCityDrop.innerHTML = "";
    srchState.lat = 0;
    srchState.lng = 0;
    if (srchLocStatus) {
      srchLocStatus.textContent = "📍 " + city + (state ? ", " + state : "");
      srchLocStatus.classList.add("ok");
    }
  }

  function hideCityDrop() {
    if (srchCityDrop) { srchCityDrop.innerHTML = ""; srchCityDrop.classList.remove("open"); }
    cityActiveIndex = -1;
  }

  function selectCitySuggestion(city, state) {
    setSrchCity(city, state);
    hideCityDrop();
  }

  function renderCityDrop(items) {
    if (!srchCityDrop) return;
    if (!items.length) { hideCityDrop(); return; }
    var html = "";
    for (var i = 0; i < items.length; i++) {
      html += '<button type="button" class="srch-city-opt" data-idx="' + i + '">' +
        '<span class="srch-city-opt-name">' + items[i].name + "</span>" +
        '<span class="srch-city-opt-state">' + (items[i].state || "") + "</span>" +
        "</button>";
    }
    srchCityDrop.innerHTML = html;
    srchCityDrop.classList.add("open");
  }

  function setupSearchModal() {
    srchCityInput = q("#srchCityInput");
    srchCityDrop = q("#srchCityDrop");
    srchLocStatus = q("#srchLocStatus");
    srchError = q("#srchError");
    srchResults = q("#srchResults");
    srchBtn = q("#srchBtn");

    if (srchCityInput) {
      srchCityInput.addEventListener("input", function () {
        var v = this.value.trim();
        clearTimeout(cityDebounce);
        if (v.length < 1) { hideCityDrop(); srchState.city = ""; return; }
        cityDebounce = setTimeout(function () {
          fetch(apiUrl("/locations/cities.php?q=" + encodeURIComponent(v)))
            .then(function (r) { return r.json(); })
            .then(function (res) {
              if (res.success && res.data && res.data.length) renderCityDrop(res.data);
              else hideCityDrop();
            })
            .catch(function () { hideCityDrop(); });
        }, 180);
      });
      srchCityInput.addEventListener("keydown", function (e) {
        if (!srchCityDrop || !srchCityDrop.classList.contains("open")) return;
        var opts = qa(".srch-city-opt");
        if (e.key === "ArrowDown") { e.preventDefault(); cityActiveIndex = Math.min(cityActiveIndex + 1, opts.length - 1); }
        else if (e.key === "ArrowUp") { e.preventDefault(); cityActiveIndex = Math.max(cityActiveIndex - 1, 0); }
        else if (e.key === "Enter") { e.preventDefault(); if (cityActiveIndex >= 0 && opts[cityActiveIndex]) opts[cityActiveIndex].click(); return; }
        else if (e.key === "Escape") { hideCityDrop(); return; }
        else return;
        for (var i = 0; i < opts.length; i++) opts[i].classList.toggle("active", i === cityActiveIndex);
      });
      srchCityInput.addEventListener("blur", function () {
        setTimeout(hideCityDrop, 150);
      });
    }

    if (srchCityDrop) {
      srchCityDrop.addEventListener("click", function (e) {
        var opt = e.target.closest(".srch-city-opt");
        if (!opt) return;
        var name = opt.querySelector(".srch-city-opt-name");
        var state = opt.querySelector(".srch-city-opt-state");
        selectCitySuggestion(name ? name.textContent : "", state ? state.textContent : "");
      });
    }

    var gpsBtn = q("#srchUseLoc");
    if (gpsBtn) gpsBtn.addEventListener("click", useCurrentLocation);

    var nearSwitch = q("#srchNearSwitch");
    if (nearSwitch) {
      nearSwitch.addEventListener("click", function () {
        srchState.near = !srchState.near;
        nearSwitch.classList.toggle("on", srchState.near);
        nearSwitch.setAttribute("aria-checked", srchState.near ? "true" : "false");
        var wrap = q("#srchRadiusWrap");
        if (wrap) wrap.style.display = srchState.near ? "" : "none";
      });
    }

    var srchRadiusEl = q("#srchRadius");
    if (srchRadiusEl) srchRadiusEl.addEventListener("click", function (e) {
      var opt = e.target.closest(".srch-radius-opt");
      if (!opt) return;
      qa("#srchRadius .srch-radius-opt").forEach(function (o) { o.classList.remove("selected"); });
      opt.classList.add("selected");
      srchState.radius = parseInt(opt.getAttribute("data-value"), 10) || 5;
    });

    // Chips (multi + single)
    var srchTypesEl = q("#srchTypes");
    if (srchTypesEl) srchTypesEl.addEventListener("click", function (e) {
      var chip = e.target.closest(".srch-chip");
      if (chip) chip.classList.toggle("selected");
    });
    var srchAmenitiesEl = q("#srchAmenities");
    if (srchAmenitiesEl) srchAmenitiesEl.addEventListener("click", function (e) {
      var chip = e.target.closest(".srch-chip");
      if (chip) chip.classList.toggle("selected");
    });
    var srchAvailEl = q("#srchAvail");
    if (srchAvailEl) srchAvailEl.addEventListener("click", function (e) {
      var chip = e.target.closest(".srch-chip");
      if (!chip) return;
      var was = chip.classList.contains("selected");
      srchClearChips("#srchAvail");
      if (!was) chip.classList.add("selected");
      srchState.availability = was ? "" : chip.getAttribute("data-value");
    });

    if (srchBtn) {
      srchBtn.addEventListener("click", function (e) {
        e.preventDefault();
        srchRipple(e);
        runSearch();
      });
    }
  }

  /* ─── "Use Current Location" ─── */
  function useCurrentLocation() {
    if (srchState.locating) return;
    if (!("geolocation" in navigator)) {
      if (srchLocStatus) srchLocStatus.textContent = "Geolocation is not supported by your browser.";
      showToast("Geolocation is not supported by your browser.", "error");
      return;
    }
    srchState.locating = true;
    if (srchLocStatus) {
      srchLocStatus.textContent = "Detecting your location…";
      srchLocStatus.classList.remove("ok");
    }
    navigator.geolocation.getCurrentPosition(
      function (pos) {
        var lat = pos.coords.latitude;
        var lng = pos.coords.longitude;
        srchState.lat = lat;
        srchState.lng = lng;
        if (srchLocStatus) srchLocStatus.textContent = "Finding your city…";
        fetch(apiUrl("/locations/reverse-geocode.php?lat=" + lat + "&lng=" + lng))
          .then(function (r) { return r.json(); })
          .then(function (res) {
            srchState.locating = false;
            if (res.success && res.data && res.data.city) {
              setSrchCity(res.data.city, res.data.state);
              showToast("Location set to " + res.data.city + ".", "success");
            } else {
              if (srchLocStatus) { srchLocStatus.textContent = ""; srchLocStatus.classList.remove("ok"); }
              showToast(res.message || "Could not detect your city.", "error");
            }
          })
          .catch(function () {
            srchState.locating = false;
            if (srchLocStatus) { srchLocStatus.textContent = ""; srchLocStatus.classList.remove("ok"); }
            showToast("Could not detect your city. Please search manually.", "error");
          });
      },
      function (err) {
        srchState.locating = false;
        if (srchLocStatus) { srchLocStatus.textContent = ""; srchLocStatus.classList.remove("ok"); }
        showToast(err.code === 1 ? "Location permission denied. You can search a city manually." : "Could not get your location.", "error");
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
    );
  }

  /* ─── Ripple ─── */
  function srchRipple(e) {
    var btn = e.currentTarget;
    if (!btn) return;
    var rect = btn.getBoundingClientRect();
    var d = Math.max(rect.width, rect.height);
    var span = document.createElement("span");
    span.className = "srch-ripple";
    span.style.width = span.style.height = d + "px";
    span.style.left = (e.clientX - rect.left - d / 2) + "px";
    span.style.top = (e.clientY - rect.top - d / 2) + "px";
    btn.appendChild(span);
    setTimeout(function () { if (span.parentNode) span.parentNode.removeChild(span); }, 650);
  }

  /* ─── Collect filters ─── */
  function srchParams() {
    var p = [];
    var typedCity = srchCityInput ? srchCityInput.value.trim() : "";
    var city = srchState.city || typedCity;
    if (city) p.push("city=" + encodeURIComponent(city));

    var types = srchSelectedValues("#srchTypes");
    for (var t = 0; t < types.length; t++) p.push("types[]=" + encodeURIComponent(types[t]));

    var ams = srchSelectedValues("#srchAmenities");
    for (var a = 0; a < ams.length; a++) if (ams[a] !== "0") p.push("amenities[]=" + ams[a]);

    if (srchState.min > 0) p.push("min_rent=" + srchState.min);
    if (srchState.max > 0) p.push("max_rent=" + srchState.max);

    if (srchState.near) {
      p.push("near_college=1");
      p.push("radius_km=" + srchState.radius);
    }
    if (srchState.availability) p.push("availability=" + srchState.availability);
    p.push("sort_by=" + srchState.sort);
    if (srchState.lat && srchState.lng) {
      p.push("lat=" + srchState.lat);
      p.push("lng=" + srchState.lng);
    }
    p.push("per_page=20");
    return p;
  }

  /* ─── Search execution ─── */
  var searchInProgress = false;

  function fetchFeaturedProperties() {
    if (!srchResults) return;
    if (searchInProgress) return;
    searchInProgress = true;
    if (srchError) srchError.textContent = "";
    srchResults.innerHTML = '<div class="srch-loading"><div class="spinner"></div> Loading stays…</div>';

    fetch(apiUrl("/properties/featured.php?limit=9"))
      .then(function (r) { return r.json(); })
      .then(function (res) {
        searchInProgress = false;
        if (res && res.success && res.data && res.data.length > 0) {
          renderSearchResults(res.data, "featured");
        } else {
          srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-box-open"></i><h4>No featured stays yet</h4><p>Be the first — search above to explore available properties.</p></div>';
        }
      })
      .catch(function (err) {
        searchInProgress = false;
        srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-plug"></i><h4>Connection error</h4><p>Could not load properties. Check your connection.</p></div>';
        console.error("[StayRent] Featured fetch error:", err);
      });
  }

  function runSearch() {
    if (!srchResults || searchInProgress) return;
    searchInProgress = true;
    if (srchError) srchError.textContent = "";
    srchResults.innerHTML = '<div class="srch-loading"><div class="spinner"></div> Searching properties…</div>';

    var qs = srchParams();
    fetch(apiUrl("/properties/search.php?" + qs.join("&")))
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        searchInProgress = false;
        if (!res.body.success) {
          srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-exclamation-circle"></i><h4>Search failed</h4><p>' + (res.body.message || "Please try again.") + "</p></div>";
          return;
        }
        var items = (res.body.data && res.body.data.items) || [];
        if (items.length > 0) {
          renderSearchResults(items, "search", res.body.data.pagination);
        } else {
          srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-search-location"></i><h4>No matches</h4><p>Try widening your filters or choosing a different city.</p></div>';
        }
      })
      .catch(function (err) {
        searchInProgress = false;
        srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-plug"></i><h4>Connection error</h4><p>Something went wrong while searching.</p></div>';
        console.error("[StayRent] Search fetch error:", err);
      });
  }

  /* ─── Result cards ─── */
  var SRCH_COLORS = [
    "linear-gradient(135deg,#4F46E5,#7C3AED)",
    "linear-gradient(135deg,#0EA5E9,#2563EB)",
    "linear-gradient(135deg,#DB2777,#9333EA)",
    "linear-gradient(135deg,#059669,#0D9488)",
    "linear-gradient(135deg,#F59E0B,#EF4444)",
    "linear-gradient(135deg,#6366F1,#EC4899)",
  ];

  function srchCardHtml(p, i) {
    var img = p.primary_image || null;
    var color = SRCH_COLORS[(p.id || 0) % SRCH_COLORS.length];
    var rating = Number(p.average_rating) || 0;
    var reviews = Number(p.total_reviews) || 0;
    var stars = "";
    for (var s = 0; s < 5; s++) {
      stars += '<i class="fas fa-star' + (s < Math.round(rating) ? "" : " srch-star-off") + '"></i>';
    }
    var distParts = [];
    if (p.college_distance !== null && p.college_distance !== undefined) {
      distParts.push('<span class="srch-card-dist"><i class="fas fa-graduation-cap"></i> ' + escapeHtml(p.college_distance) + " km from college</span>");
    } else if (p.distance_km !== null && p.distance_km !== undefined) {
      distParts.push('<span class="srch-card-dist"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(p.distance_km) + " km away</span>");
    }
    var amens = (p.amenities || []).slice(0, 4).map(function (n) { return '<span class="srch-card-amen-chip">' + escapeHtml(n) + "</span>"; }).join("");

    return (
      '<div class="srch-card" style="animation-delay:' + (i * 50) + 'ms">' +
      '<div class="srch-card-media" style="background:' + color + '">' +
      (img ? '<img src="' + escapeAttr(img) + '" alt="' + escapeAttr(p.title || "") + '" loading="lazy" onerror="this.style.display=\'none\'">' : "") +
      '<div class="srch-card-ph"><i class="fas fa-bed"></i></div>' +
      (p.is_verified ? '<span class="srch-badge-verified"><i class="fas fa-check-circle"></i> Verified</span>' : "") +
      '<button type="button" class="srch-wish' + (p.is_favorited ? " liked" : "") + '" data-wish="' + escapeAttr(p.id) + '" title="Save"><i class="fas fa-heart"></i></button>' +
      "</div>" +
      '<div class="srch-card-body">' +
      '<div class="srch-card-top">' +
      "<h4>" + escapeHtml(p.title || "Property") + "</h4>" +
      '<span class="srch-card-price">₹' + money(p.rent_amount) + '<em>/mo</em></span>' +
      "</div>" +
      '<div class="srch-card-loc"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(p.city || "") + (p.state ? ", " + escapeHtml(p.state) : "") + (p.room_type ? " · " + escapeHtml(p.room_type) : "") + "</div>" +
      '<div class="srch-card-meta">' +
      '<span class="srch-card-rating"><i class="fas fa-star"></i> ' + (rating ? rating.toFixed(1) : "New") + (reviews ? " (" + reviews + ")" : "") + "</span>" +
      distParts.join("") +
      "</div>" +
      (amens ? '<div class="srch-card-amens">' + amens + "</div>" : "") +
      '<div class="srch-card-actions">' +
      '<button type="button" class="srch-book" data-book="' + escapeAttr(p.id) + '"><i class="fas fa-calendar-plus"></i> Book Now</button>' +
      "</div>" +
      "</div>" +
      "</div>"
    );
  }

  function renderSearchResults(items, mode, pagination) {
    if (!srchResults) return;
    if (!items || items.length === 0) {
      srchResults.innerHTML = '<div class="srch-empty"><i class="fas fa-search-location"></i><h4>No properties found</h4><p>Try different filters or a nearby city.</p></div>';
      return;
    }
    var html = "";
    if (mode === "search") {
      var total = (pagination && pagination.total_items) || items.length;
      html += '<div class="srch-head"><span class="srch-head-title"><i class="fas fa-fire"></i> ' + total + " " + (total === 1 ? "stay" : "stays") + " found</span></div>";
    } else {
      html += '<div class="srch-head"><span class="srch-head-title"><i class="fas fa-star"></i> Trending stays</span></div>';
    }
    for (var i = 0; i < items.length; i++) {
      html += srchCardHtml(items[i], i);
    }
    srchResults.innerHTML = html;
  }

  /* ─── Wishlist toggle ─── */
  document.addEventListener("click", function (e) {
    var w = e.target.closest(".srch-wish");
    if (!w) return;
    e.preventDefault();
    e.stopPropagation();
    if (!authUser) {
      openModal("modalLogin");
      showToast("Sign in as a student to save properties.", "info");
      return;
    }
    var pid = w.getAttribute("data-wish");
    fetch(apiUrl("/favorites/toggle.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ property_id: parseInt(pid, 10) }),
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.body.success) {
          w.classList.toggle("liked", !!res.body.data.favorited);
          showToast(res.body.data.favorited ? "Saved to your wishlist." : "Removed from your wishlist.", res.body.data.favorited ? "success" : "info");
        } else {
          showToast(res.body.message || "Could not update wishlist.", "error");
        }
      })
      .catch(function () { showToast("Could not update wishlist.", "error"); });
  });

  /* ─── Book Now ─── */
  document.addEventListener("click", function (e) {
    var b = e.target.closest(".srch-book");
    if (!b) return;
    e.preventDefault();
    if (!authUser) {
      openModal("modalLogin");
      showToast("Sign in as a student to book a stay.", "info");
      return;
    }
    if (b.disabled) return;
    b.disabled = true;
    b.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending…';
    var pid = b.getAttribute("data-book");
    var today = new Date().toISOString().slice(0, 10);
    fetch(apiUrl("/bookings/create.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ property_id: parseInt(pid, 10), start_date: today, notes: "Booked from search" }),
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.body.success) {
          b.innerHTML = '<i class="fas fa-check"></i> Requested';
          showToast("Booking request sent! Waiting for owner approval.", "success");
        } else {
          b.disabled = false;
          b.innerHTML = '<i class="fas fa-calendar-plus"></i> Book Now';
          showToast(res.body.message || "Could not book this property.", "error");
        }
      })
      .catch(function () {
        b.disabled = false;
        b.innerHTML = '<i class="fas fa-calendar-plus"></i> Book Now';
        showToast("Could not book this property.", "error");
      });
  });

  /* ─── Build the modal once on boot ─── */
  renderSearchModal();
  setupSearchModal();

  /* ─── If user is already logged in on page load ─── */
  if (authUser) {
    console.log("[StayRent] User already signed in:", authUser.full_name, "(", authUser.role, ")");
    renderNavUser();
  }

  /* ─── Auto-open modal from URL param (?login=1, ?register=1, ?list=1, ?search=1) ─── */
  try {
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get("login") === "1") openModal("modalLogin");
    else if (urlParams.get("register") === "1") window.location.href = "/register.php";
    else if (urlParams.get("list") === "1") openModal("modalListProperty");
    else if (urlParams.get("search") === "1") {
      openModal("modalSearch");
      fetchFeaturedProperties();
    }
  } catch (e) {
    console.warn("[StayRent] Could not read URL params:", e);
  }

  window.stayRentLogout = stayRentLogout;
})();
