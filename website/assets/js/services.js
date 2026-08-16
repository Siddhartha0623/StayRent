/* StayRent — Services marketplace (customer side)
 * Location capture, category browsing, provider search & detail,
 * one-tap booking, and My Bookings. Works with services.php markup.
 * Conventions: var / plain functions / svc-* classes.
 */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  function money(n) {
    n = Number(n) || 0;
    return "₹" + n.toLocaleString("en-IN");
  }

  function toast(msg, type) {
    if (window.showToast) { window.showToast(msg, type); return; }
    console.log("[StayRent services]", msg);
  }

  /* ─── Auth (mirrors premium.js storage keys; JWT rides in an HttpOnly cookie) ─── */
  var authUser = null;
  try { authUser = JSON.parse(localStorage.getItem("stayrent_user") || "null"); } catch (e) { authUser = null; }

  function isCustomer() {
    return authUser && ["student", "citizen", "owner"].indexOf(authUser.role) !== -1;
  }
  function apiUrl(p) { return "/api" + p; }
  function authHeaders() {
    return { "Content-Type": "application/json" };
  }
  function post(path, body) {
    return fetch(apiUrl(path), { method: "POST", headers: authHeaders(), body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); });
  }
  function get(path) {
    return fetch(apiUrl(path), { headers: authHeaders() })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); });
  }

  /* ─── Payments (server-side order lifecycle) ─── */
  function loadScript(src) {
    return new Promise(function (resolve, reject) {
      var s = document.createElement("script");
      s.src = src;
      s.onload = resolve;
      s.onerror = function () { reject(new Error("Could not load payment checkout.")); };
      document.head.appendChild(s);
    });
  }

  /* Opens the Razorpay checkout modal. Resolves with the gateway payment id on
   * a successful payment; rejects if cancelled/failed. */
  function razorpayCheckout(opts) {
    return loadScript("https://checkout.razorpay.com/v1/checkout.js").then(function () {
      return new Promise(function (resolve, reject) {
        var closed = false;
        var rzp = new Razorpay({
          key: opts.key,
          order_id: opts.order_id,
          amount: opts.amount_paise,
          currency: opts.currency || "INR",
          name: opts.name || "StayRent",
          description: opts.description || "",
          prefill: opts.prefill || {},
          handler: function (response) { resolve({ status: "success", payment_id: response.razorpay_payment_id }); },
          modal: { ondismiss: function () { reject(new Error("Payment cancelled.")); } },
        });
        rzp.on("payment.failed", function () { reject(new Error("Payment failed. Please try again.")); });
        rzp.open();
      });
    });
  }

  /* Polls /api/payments/status.php until the payment order settles (paid or
   * failed). The server only advances orders via the signed webhook, so this
   * reflects the real lifecycle rather than a client-reported txn id. */
  function pollPaymentOrder(paymentOrderId, kind, id) {
    return new Promise(function (resolve, reject) {
      var attempts = 0;
      var timer = setInterval(function () {
        attempts++;
        get("/payments/status.php?payment_order_id=" + encodeURIComponent(paymentOrderId) + "&kind=" + encodeURIComponent(kind) + "&id=" + encodeURIComponent(id))
          .then(function (res) {
            var st = res.body && res.body.data && res.body.data.status;
            if (st === "paid" || st === "failed") {
              clearInterval(timer);
              if (st === "paid") resolve(true);
              else reject(new Error("Payment could not be completed. Please try again."));
            } else if (attempts >= 10) {
              clearInterval(timer);
              reject(new Error("We could not confirm your payment yet. Check your bookings shortly."));
            }
          }).catch(function () { /* transient network error: keep polling */ });
      }, 3000);
    });
  }

  /* One payment code path for both drivers:
   *  - manual (dev/test): create-order returns a synthetic gateway order, then
   *    the legacy /food/pay.php confirms immediately.
   *  - razorpay (prod): create-order returns a real gateway order; the client
   *    opens checkout and the signed webhook marks the order paid. */
  function payFoodOrder(kind, id) {
    return post("/payments/create-order.php", { kind: kind, id: id }).then(function (res) {
      if (!res.body || !res.body.success) {
        throw new Error((res.body && res.body.message) || "Could not create payment.");
      }
      var data = res.body.data || {};
      if (data.gateway === "manual") {
        return post("/food/pay.php", { kind: kind, id: id, payment_method: "upi", transaction_id: "WEB-" + Date.now() })
          .then(function (r) {
            if (!r.body || !r.body.success) throw new Error((r.body && r.body.message) || "Could not process payment.");
            return true;
          });
      }
      return razorpayCheckout({
        key: data.key_id,
        order_id: data.gateway_order_id,
        amount_paise: Math.round(Number(data.amount || 0) * 100),
        currency: data.currency,
        name: "StayRent " + (kind === "food_subscription" ? "Meal Subscription" : "Food"),
      }).then(function () {
        return pollPaymentOrder(data.payment_order_id, kind, id);
      });
    });
  }

  /* ─── Constants ─── */
  var CAT_ICONS = {
    "water-supplier": "fa-droplet", "electrician": "fa-bolt", "plumber": "fa-shower",
    "house-cleaning": "fa-broom", "carpenter": "fa-hammer", "ac-repair": "fa-snowflake",
    "tv-repair": "fa-tv", "home-cook": "fa-utensils", "home-kitchen": "fa-kitchen-set",
  };
  var CAT_COLORS = {
    "water-supplier": "linear-gradient(135deg,#0EA5E9,#2563EB)",
    "electrician": "linear-gradient(135deg,#F59E0B,#EF4444)",
    "plumber": "linear-gradient(135deg,#38BDF8,#2563EB)",
    "house-cleaning": "linear-gradient(135deg,#34D399,#059669)",
    "carpenter": "linear-gradient(135deg,#F97316,#C2410C)",
    "ac-repair": "linear-gradient(135deg,#2DD4BF,#0D9488)",
    "tv-repair": "linear-gradient(135deg,#A78BFA,#7C3AED)",
    "home-cook": "linear-gradient(135deg,#FB923C,#DB2777)",
    "home-kitchen": "linear-gradient(135deg,#F59E0B,#DB2777)",
  };
  var DEFAULT_CITY_COORDS = {
    "bengaluru": { lat: 12.9716, lng: 77.5946 }, "bangalore": { lat: 12.9716, lng: 77.5946 },
    "mumbai": { lat: 19.076, lng: 72.8777 }, "delhi": { lat: 28.7041, lng: 77.1025 },
    "new delhi": { lat: 28.6139, lng: 77.209 }, "kolkata": { lat: 22.5726, lng: 88.3639 },
    "chennai": { lat: 13.0827, lng: 80.2707 }, "hyderabad": { lat: 17.385, lng: 78.4867 },
    "pune": { lat: 18.5204, lng: 73.8567 }, "ahmedabad": { lat: 23.0225, lng: 72.5714 },
    "jaipur": { lat: 26.9124, lng: 75.7873 }, "lucknow": { lat: 26.8467, lng: 80.9462 },
    "kanpur": { lat: 26.4499, lng: 80.3319 }, "nagpur": { lat: 21.1458, lng: 79.0882 },
    "indore": { lat: 22.7196, lng: 75.8577 }, "bhopal": { lat: 23.2599, lng: 77.4126 },
    "coimbatore": { lat: 11.0168, lng: 76.9558 }, "kochi": { lat: 9.9312, lng: 76.2673 },
    "vadodara": { lat: 22.3072, lng: 73.1812 }, "surat": { lat: 21.1702, lng: 72.8311 },
    "patna": { lat: 25.5941, lng: 85.1376 }, "guwahati": { lat: 26.1445, lng: 91.7362 },
    "chandigarh": { lat: 30.7333, lng: 76.7794 }, "dehradun": { lat: 30.3165, lng: 78.0322 },
    "raipur": { lat: 21.2514, lng: 81.6296 }, "ranchi": { lat: 23.3441, lng: 85.3096 },
    "jodhpur": { lat: 26.2389, lng: 73.0243 }, "visakhapatnam": { lat: 17.6868, lng: 83.2185 },
  };
  var DEFAULT_LOC = { lat: 12.9716, lng: 77.5946, city: "Bengaluru", state: "Karnataka" };

  /* ─── Food constants ─── */
  var FOOD_SLUGS = ["home-cook", "home-kitchen"];
  function isFoodSlug(slug) { return FOOD_SLUGS.indexOf(slug) !== -1; }
  var FOOD_TYPE_NAMES = {
    home_cook: "Home Cook", home_kitchen: "Home Kitchen", restaurant: "Restaurant", hotel: "Hotel", mess: "Mess / Tiffin",
  };
  var FOOD_TYPE_ICONS = {
    home_cook: "fa-house-chimney", home_kitchen: "fa-kitchen-set", restaurant: "fa-utensils", hotel: "fa-hotel", mess: "fa-bowl-rice",
  };
  var FOOD_MEAL_NAMES = {
    breakfast: "Breakfast", lunch: "Lunch", dinner: "Dinner", four_meals: "Four Meals",
  };
  var FOOD_MEAL_KEYS = ["breakfast", "lunch", "dinner", "four_meals"];
  var FOOD_DAY_KEYS = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"];
  var FOOD_DAY_NAMES = {
    mon: "Mon", tue: "Tue", wed: "Wed", thu: "Thu", fri: "Fri", sat: "Sat", sun: "Sun",
  };
  var FOOD_DURATION_NAMES = { weekly: "Weekly", monthly: "Monthly" };
  var FOOD_SUB_STATUS = {
    active: "Active", paused: "Paused", cancelled: "Cancelled", expired: "Expired",
  };
  var FOOD_ORDER_STATUS = {
    pending: "Pending", accepted: "Accepted", completed: "Completed", cancelled: "Cancelled",
  };

  /* ─── State ─── */
  var state = {
    lat: null, lng: null,
    cityLabel: "", area: null, pincode: null, stateName: null,
    categoryId: null, categorySlug: null,
    q: "", sort: "distance", radius: 10, minRating: 0, verified: false,
    foodType: "", foodPref: "",
    categories: [], providers: [],
    locating: false, bookProvider: null, reviewRequest: null,
    foodMode: "subscribe", foodProvider: null,
  };

  /* ─── Location resolution ─── */
  function resolveLocation() {
    var url = new URLSearchParams(window.location.search);
    var uLat = parseFloat(url.get("lat")), uLng = parseFloat(url.get("lng"));
    urlFoodType = url.get("food_type") || "";
    urlFoodPref = url.get("veg") || "";
    if (!isNaN(uLat) && !isNaN(uLng)) {
      state.lat = uLat; state.lng = uLng;
      state.cityLabel = url.get("city") || "Selected area";
      return;
    }
    var saved = null;
    try { saved = JSON.parse(localStorage.getItem("stayrent_svc_loc") || "null"); } catch (e) { saved = null; }
    if (saved && saved.lat) {
      applyLoc(saved.lat, saved.lng, saved.city || "", saved.area, saved.pincode, saved.stateName);
      return;
    }
    if (authUser && authUser.latitude && authUser.longitude) {
      applyLoc(authUser.latitude, authUser.longitude, authUser.city || "", authUser.area, authUser.pincode, authUser.state);
      return;
    }
    applyLoc(DEFAULT_LOC.lat, DEFAULT_LOC.lng, DEFAULT_LOC.city, null, null, DEFAULT_LOC.state);
  }

  function applyLoc(lat, lng, city, area, pincode, stateName) {
    state.lat = Number(lat); state.lng = Number(lng);
    state.cityLabel = city || "";
    state.area = area || null; state.pincode = pincode || null; state.stateName = stateName || null;
    var st = q("#svcLocStatus");
    if (st) {
      var parts = [area, city, pincode].filter(Boolean);
      st.textContent = parts.length ? "📍 " + parts.join(", ") : "📍 Location set";
      st.classList.add("ok");
    }
    localStorage.setItem("stayrent_svc_loc", JSON.stringify({ lat: state.lat, lng: state.lng, city: state.cityLabel, area: state.area, pincode: state.pincode, stateName: state.stateName }));
  }

  function persistLocationToProfile() {
    if (!authUser || !isCustomer()) return Promise.resolve();
    return post("/users/profile.php", {
      latitude: state.lat, longitude: state.lng,
      city: state.cityLabel || null, area: state.area, pincode: state.pincode, state: state.stateName,
    }).then(function (res) {
      if (!res.body.success) throw new Error(res.body.message || "save failed");
    });
  }

  function gpsCapture() {
    if (state.locating) return;
    var btn = q("#svcLocDetect");
    var st = q("#svcLocStatus");
    if (!("geolocation" in navigator)) { toast("Geolocation is not supported by your browser.", "error"); return; }
    state.locating = true;
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Detecting…'; }
    if (st) { st.textContent = "Detecting your location…"; st.classList.remove("ok"); }
    navigator.geolocation.getCurrentPosition(
      function (pos) {
        var lat = pos.coords.latitude, lng = pos.coords.longitude;
        get("/locations/reverse-geocode.php?lat=" + lat + "&lng=" + lng).then(function (res) {
          state.locating = false;
          if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Use My Location'; }
          if (res.body.success && res.body.data) {
            var d = res.body.data;
            applyLoc(lat, lng, d.city || "", d.area, d.pincode, d.state);
            persistLocationToProfile()
              .then(function () { toast("Location set to " + (d.city || "your area") + ".", "success"); })
              .catch(function () { toast("Location set for this session.", "success"); });
            refreshProfileFromCache();
            hideLocPrompt();
            fetchProviders();
          } else {
            if (st) { st.textContent = ""; st.classList.remove("ok"); }
            toast(res.body.message || "Could not detect your location.", "error");
          }
        }).catch(function () {
          state.locating = false;
          if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Use My Location'; }
          if (st) { st.textContent = ""; st.classList.remove("ok"); }
          toast("Could not detect your location. Please enter it manually.", "error");
        });
      },
      function (err) {
        state.locating = false;
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Use My Location'; }
        if (st) { st.textContent = ""; st.classList.remove("ok"); }
        toast(err.code === 1 ? "Location permission denied. Enter your city manually." : "Could not get your location.", "error");
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
    );
  }

  /* ─── Manual location (city autocomplete) ─── */
  var locInput = q("#svcLocInput");
  var locDebounce = null;
  var locDrop = document.createElement("div");
  locDrop.className = "srch-city-drop";
  locDrop.style.position = "absolute";
  locDrop.style.zIndex = "50";
  if (locInput && locInput.parentNode) locInput.parentNode.appendChild(locDrop);

  if (locInput) {
    locInput.addEventListener("input", function () {
      var v = this.value.trim();
      clearTimeout(locDebounce);
      if (v.length < 2) { locDrop.innerHTML = ""; return; }
      locDebounce = setTimeout(function () {
        get("/locations/cities.php?q=" + encodeURIComponent(v)).then(function (res) {
          if (!res.body.success || !res.body.data.length) { locDrop.innerHTML = ""; return; }
          var html = "";
          for (var i = 0; i < res.body.data.length; i++) {
            var c = res.body.data[i];
            html += '<button type="button" class="srch-city-opt" data-city="' + esc(c.name) + '" data-state="' + esc(c.state || "") + '"><span class="srch-city-opt-name">' + esc(c.name) + '</span><span class="srch-city-opt-state">' + esc(c.state || "") + "</span></button>";
          }
          locDrop.innerHTML = html;
        });
      }, 200);
    });
    locDrop.addEventListener("click", function (e) {
      var opt = e.target.closest(".srch-city-opt");
      if (!opt) return;
      locDrop.innerHTML = "";
      locInput.value = opt.getAttribute("data-city");
      setCityLocation(opt.getAttribute("data-city"), opt.getAttribute("data-state"));
    });
    locInput.addEventListener("blur", function () { setTimeout(function () { locDrop.innerHTML = ""; }, 180); });
    locInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") { e.preventDefault(); setCityLocation(locInput.value.trim(), ""); }
    });
  }

  function setCityLocation(city, stateName) {
    var key = String(city || "").toLowerCase().trim();
    var coord = DEFAULT_CITY_COORDS[key];
    if (coord) {
      applyLoc(coord.lat, coord.lng, city, null, null, stateName || null);
      persistLocationToProfile().catch(function () {});
      refreshProfileFromCache();
      hideLocPrompt();
    } else {
      state.cityLabel = city; state.stateName = stateName || null;
      applyLoc(state.lat, state.lng, city, null, null, stateName || null);
      toast("Provider distances use the nearest supported city center.", "info");
    }
    fetchProviders();
  }

  /* ─── Profile refresh + location prompt ─── */
  function refreshProfileFromCache() {
    if (!authUser) return;
    get("/users/profile.php").then(function (res) {
      if (res.body.success && res.body.data && res.body.data.user) {
        var u = res.body.data.user;
        var copy = JSON.parse(JSON.stringify(authUser));
        copy.city = u.city; copy.state = u.state; copy.area = u.area; copy.pincode = u.pincode;
        copy.latitude = u.latitude; copy.longitude = u.longitude;
        localStorage.setItem("stayrent_user", JSON.stringify(copy));
        authUser = copy;
        if (window.renderNavUser) window.renderNavUser();
      }
    }).catch(function () {});
  }

  function maybeShowLocPrompt() {
    var el = q("#svcLocPrompt");
    if (!el) return;
    if (authUser && isCustomer() && !(authUser.latitude && authUser.longitude)) {
      el.style.display = "flex";
    } else {
      el.style.display = "none";
    }
  }

  function hideLocPrompt() {
    var el = q("#svcLocPrompt");
    if (el) el.style.display = "none";
  }

  /* ─── Categories ─── */
  function loadCategories() {
    var wrap = q("#svcCats");
    if (!wrap) return;
    get("/services/categories.php").then(function (res) {
      if (!res.body.success) return;
      state.categories = res.body.data || [];
      var html = '<button type="button" class="svc-cat-chip active" data-cat=""><i class="fas fa-th-large"></i> All Services</button>';
      for (var i = 0; i < state.categories.length; i++) {
        var c = state.categories[i];
        html += '<button type="button" class="svc-cat-chip" data-cat="' + c.id + '" data-slug="' + esc(c.slug) + '"><i class="fas ' + (CAT_ICONS[c.slug] || "fa-wrench") + '"></i> ' + esc(c.name) + "</button>";
      }
      wrap.innerHTML = html;
      var url = new URLSearchParams(window.location.search);
      var catSlug = url.get("cat");
      if (catSlug) {
        var match = qa(".svc-cat-chip[data-slug='" + catSlug + "']");
        if (match.length) match[0].click();
      }
    }).catch(function () {});
  }

  /* ─── Provider search ─── */
  function providerQuery() {
    var p = ["latitude=" + state.lat, "longitude=" + state.lng, "radius=" + state.radius];
    if (state.categoryId) p.push("category_id=" + state.categoryId);
    if (state.q) p.push("q=" + encodeURIComponent(state.q));
    if (state.minRating > 0) p.push("min_rating=" + state.minRating);
    if (state.verified) p.push("verified=1");
    if (isFoodSlug(state.categorySlug)) {
      if (state.foodType) p.push("food_type=" + state.foodType);
      if (state.foodPref) p.push("veg=" + state.foodPref);
    }
    p.push("sort=" + state.sort);
    return p.join("&");
  }

  var fetching = false;
  function fetchProviders() {
    if (fetching) return;
    fetching = true;
    var wrap = q("#svcResults");
    if (!wrap) return;
    wrap.innerHTML = '<div class="svc-loading"><div class="svc-spinner"></div> Finding providers near you…</div>';
    get("/providers/nearby.php?" + providerQuery()).then(function (res) {
      fetching = false;
      if (!res.body.success) {
        wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-exclamation-circle"></i><h4>Something went wrong</h4><p>' + esc(res.body.message || "Please try again.") + "</p></div>";
        return;
      }
      state.providers = res.body.data || [];
      renderProviders();
    }).catch(function () {
      fetching = false;
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-plug"></i><h4>Connection error</h4><p>Could not load providers. Check your connection.</p></div>';
    });
  }

  function starsHtml(rating) {
    var r = Math.round(Number(rating) || 0);
    var s = "";
    for (var i = 1; i <= 5; i++) s += '<i class="fas fa-star' + (i <= r ? "" : " off") + '"></i>';
    return '<span class="svc-stars">' + s + "</span>";
  }

  function catMeta(c) {
    if (!c) return { name: "Service", icon: "fa-wrench", color: "linear-gradient(135deg,#6366F1,#EC4899)" };
    return {
      name: c.name || "Service",
      icon: CAT_ICONS[c.slug] || c.icon || "fa-wrench",
      color: CAT_COLORS[c.slug] || "linear-gradient(135deg,#6366F1,#EC4899)",
    };
  }

  function providerCardHtml(p, i) {
    var cm = catMeta(p.category);
    var media =
      '<div class="svc-card-media" style="background:' + cm.color + '">' +
      '<div class="svc-card-avatar">' +
      (p.profile_photo ? '<img src="' + esc(p.profile_photo) + '" alt="" loading="lazy" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'grid\'"><i class="fas ' + cm.icon + '" style="display:none;color:#fff;font-size:1.6rem;width:100%;height:100%;place-items:center"></i>' : '<i class="fas ' + cm.icon + '" style="color:#fff;font-size:1.6rem;display:grid;place-items:center;width:100%;height:100%"></i>') +
      "</div>" +
      '<div class="svc-card-cat-ic"><i class="fas ' + cm.icon + '"></i></div>' +
      "</div>";
    var rating = Number(p.rating) || 0;
    var reviews = Number(p.total_reviews) || 0;
    var dist = Number(p.distance_km).toFixed(1);
    var foodBadges = "";
    if (p.food && p.food.is_food) {
      var pkgTxt = (p.food.package_types || []).map(function (t) { return FOOD_DURATION_NAMES[t] || t; }).join(" · ");
      foodBadges =
        '<div class="svc-card-food">' +
        '<span class="svc-food-badge"><i class="fas ' + (FOOD_TYPE_ICONS[p.food.food_type] || "fa-utensils") + '"></i> ' + esc(p.food.food_type_name) + "</span>" +
        '<span class="svc-food-badge svc-food-badge-' + esc(p.food.meal_preference) + '">' + (p.food.meal_preference === "veg" ? '<i class="fas fa-leaf"></i> ' : p.food.meal_preference === "non_veg" ? '<i class="fas fa-drumstick-bite"></i> ' : "") + esc(p.food.meal_pref_name) + "</span>" +
        (pkgTxt ? '<span class="svc-food-badge svc-food-badge-plans">' + esc(pkgTxt) + "</span>" : "") +
        "</div>";
    }
    return (
      '<div class="svc-card" style="animation-delay:' + (i * 45) + 'ms">' +
      media +
      '<div class="svc-card-body">' +
      '<div class="svc-card-top">' +
      '<div class="svc-card-name"><h4>' + esc(p.business_name || p.name) + "</h4><p>" + esc(cm.name) + "</p></div>" +
      '<div class="svc-card-price"><b>' + money(p.base_price) + "</b><span>" + esc(p.price_unit || "onwards") + "</span></div>" +
      "</div>" +
      '<div class="svc-card-meta">' +
      '<span>' + starsHtml(rating) + " " + (rating ? rating.toFixed(1) : "New") + (reviews ? " (" + reviews + ")" : "") + "</span>" +
      (p.is_verified ? '<span class="svc-badge-verified"><i class="fas fa-check-circle"></i> Verified</span>' : "") +
      "</div>" +
      '<div class="svc-card-meta">' +
      '<span><i class="fas fa-map-marker-alt"></i>' + dist + " km</span>" +
      '<span><i class="fas fa-clock"></i>' + (p.eta_minutes ? "~" + p.eta_minutes + " min ETA" : "On demand") + "</span>" +
      '<span><i class="fas fa-briefcase"></i>' + (p.total_completed || 0) + " jobs</span>" +
      "</div>" +
      foodBadges +
      (p.description ? '<p class="svc-card-desc">' + esc(p.description) + "</p>" : "") +
      '<div class="svc-card-actions">' +
      (p.food && p.food.is_food
        ? '<button type="button" class="svc-btn svc-btn-book" data-svc-food="' + p.id + '"><i class="fas fa-utensils"></i> Order Food</button>'
        : '<button type="button" class="svc-btn svc-btn-book" data-svc-book="' + p.id + '"><i class="fas fa-calendar-plus"></i> Book Now</button>') +
      '<button type="button" class="svc-btn svc-btn-call" data-svc-call="' + esc(p.phone || "") + '" title="Call"><i class="fas fa-phone"></i></button>' +
      "</div>" +
      "</div>" +
      "</div>"
    );
  }

  function renderProviders() {
    var wrap = q("#svcResults");
    if (!wrap) return;
    if (!state.providers.length) {
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-user-gear"></i><h4>No providers found nearby</h4><p>Try widening the distance, switching category, or moving your location.</p></div>';
      return;
    }
    var html = "";
    for (var i = 0; i < state.providers.length; i++) html += providerCardHtml(state.providers[i], i);
    wrap.innerHTML = '<div class="svc-grid">' + html + "</div>";
  }

  function catMetaForBooking(cat) {
    if (!cat) return catMeta(null);
    if (cat.slug) return catMeta(cat);
    var found = null;
    for (var i = 0; i < state.categories.length; i++) {
      if (String(state.categories[i].id) === String(cat.id)) { found = state.categories[i]; break; }
    }
    return catMeta(found || { id: cat.id, name: cat.name, slug: null });
  }

  /* ─── Food filter toolbar ─── */
  var urlFoodType = "", urlFoodPref = "";
  var urlFoodApplied = false;

  function syncFoodFilters() {
    var wrap = q("#svcFoodFilters");
    if (!wrap) return;
    var isFood = isFoodSlug(state.categorySlug);
    wrap.style.display = isFood ? "" : "none";
    if (isFood && !urlFoodApplied) {
      urlFoodApplied = true;
      applyFoodChip("#svcFoodTypeChips", "[data-food-type]", urlFoodType, function (v) { state.foodType = v; });
      applyFoodChip("#svcFoodPrefChips", "[data-food-pref]", urlFoodPref, function (v) { state.foodPref = v; });
    }
  }

  function applyFoodChip(rowSel, chipSel, value, setState) {
    var row = q(rowSel);
    if (!row || !value) return;
    var chips = qa(chipSel, row);
    for (var i = 0; i < chips.length; i++) {
      if (chips[i].getAttribute(chipSel.replace(/^\[|\]$/g, "")) === value) {
        chips[i].classList.add("active");
        setState(value);
        return;
      }
    }
  }

  function wireFoodChips() {
    var typeRow = q("#svcFoodTypeChips");
    if (typeRow) {
      typeRow.addEventListener("click", function (e) {
        var chip = e.target.closest("[data-food-type]");
        if (!chip) return;
        qa("[data-food-type]", typeRow).forEach(function (c) { c.classList.remove("active"); });
        chip.classList.add("active");
        state.foodType = chip.getAttribute("data-food-type") || "";
        fetchProviders();
      });
    }
    var prefRow = q("#svcFoodPrefChips");
    if (prefRow) {
      prefRow.addEventListener("click", function (e) {
        var chip = e.target.closest("[data-food-pref]");
        if (!chip) return;
        qa("[data-food-pref]", prefRow).forEach(function (c) { c.classList.remove("active"); });
        chip.classList.add("active");
        state.foodPref = chip.getAttribute("data-food-pref") || "";
        fetchProviders();
      });
    }
  }

  function findProvider(id) {
    for (var i = 0; i < state.providers.length; i++) {
      if (String(state.providers[i].id) === String(id)) return state.providers[i];
    }
    if (currentProvider && String(currentProvider.id) === String(id)) return currentProvider;
    return null;
  }

  /* ─── Provider detail modal ─── */
  var detailModal = q("#svcProviderModal");
  var detailHead = q("#svcProviderHead");
  var detailBody = q("#svcProviderBody");
  var detailReviews = q("#svcProviderReviews");
  var bookFromDetail = q("#svcBookFromDetail");
  var callProvider = q("#svcCallProvider");
  var currentProvider = null;

  function openDetail(id) {
    get("/providers/detail.php?id=" + id).then(function (res) {
      if (!res.body.success || !res.body.data) { toast(res.body.message || "Provider not found.", "error"); return; }
      var p = res.body.data;
      currentProvider = p;
      var cm = catMeta(p.category);
      var hours = p.working_hours && typeof p.working_hours === "object" ? p.working_hours : null;
      var hoursHtml = "<p class='svc-detail-none'>Schedule not listed.</p>";
      if (hours) {
        hoursHtml = "";
        var dayKeys = ["monday", "tuesday", "wednesday", "thursday", "friday", "saturday", "sunday"];
        for (var i = 0; i < dayKeys.length; i++) {
          var dk = dayKeys[i];
          var d = hours[dk] || hours[dk.charAt(0).toUpperCase() + dk.slice(1)];
          if (!d) continue;
          var open = d.is_open ? (d.open + " – " + d.close) : "Closed";
          hoursHtml += "<p><span class='svc-hours-day'>" + dk.charAt(0).toUpperCase() + dk.slice(1) + "</span><span class='svc-hours-time'>" + esc(open) + "</span></p>";
        }
      }
      var addr = [p.address, p.city].filter(Boolean).join(", ") || "Location not shared";
      var priceLine = Number(p.base_price) ? "<p class='svc-detail-price'><b>" + money(p.base_price) + "</b><span>" + esc(p.price_unit || "onwards") + "</span></p>" : "";
      var revHtml = "<p class='svc-detail-none'>No reviews yet.</p>";
      if (p.reviews && p.reviews.length) {
        revHtml = "";
        for (var r = 0; r < p.reviews.length; r++) {
          var rv = p.reviews[r];
          revHtml += '<div class="svc-review"><div class="svc-review-head">' + starsHtml(rv.rating) + "<span>" + esc(rv.student_name) + " · " + esc(String(rv.created_at || "").slice(0, 10)) + "</span></div><p>" + esc(rv.comment || "") + "</p></div>";
        }
      }
      var photo = p.profile_photo
        ? '<img src="' + esc(p.profile_photo) + '" alt="" onerror="this.style.display=\'none\';this.parentNode.classList.add(\'svc-avatar-ph\')">'
        : '<div class="svc-avatar-ph"><i class="fas ' + cm.icon + '"></i></div>';
      if (detailHead) detailHead.innerHTML = photo + '<div><h3>' + esc(p.business_name || p.name) + '</h3><p><i class="fas ' + cm.icon + '"></i> ' + esc(cm.name) + (p.is_verified ? ' <i class="fas fa-check-circle" title="Verified"></i>' : "") + "</p></div>";
      var isFood = !!(p.food && p.food.is_food);
      if (detailBody) detailBody.innerHTML =
        '<div class="svc-detail-grid">' +
        "<div>" + starsHtml(p.rating) + '<span class="svc-detail-rt">' + (Number(p.rating) ? Number(p.rating).toFixed(1) : "New") + " (" + (Number(p.total_reviews) || 0) + " reviews)</span></div>" +
        "<div><i class='fas fa-briefcase'></i> " + (Number(p.total_completed) || 0) + " jobs completed</div>" +
        "<div><i class='fas fa-map-marker-alt'></i> " + esc(addr) + "</div>" +
        "<div><i class='fas fa-clock'></i> ~" + (p.eta_minutes || 15) + " min ETA</div>" +
        "</div>" +
        (priceLine) +
        '<div class="svc-detail-section"><h5>About</h5><p>' + esc(p.description || "Professional and reliable service provider.") + "</p></div>" +
        '<div class="svc-detail-section"><h5>Working Hours</h5>' + hoursHtml + "</div>" +
        (isFood ? foodDetailHtml(p.food) : "");
      if (detailReviews) detailReviews.innerHTML = '<div class="svc-detail-section"><h5>Reviews</h5>' + revHtml + "</div>";
      if (bookFromDetail) {
        bookFromDetail.setAttribute("data-provider-id", p.id);
        bookFromDetail.setAttribute("data-provider-food", isFood ? "1" : "");
        bookFromDetail.innerHTML = isFood
          ? '<i class="fas fa-utensils"></i> Order Food'
          : '<i class="fas fa-calendar-plus"></i> Book Now';
        bookFromDetail.style.display = "";
      }
      if (callProvider) {
        if (p.phone) { callProvider.setAttribute("data-phone", p.phone); callProvider.style.display = ""; }
        else callProvider.style.display = "none";
      }
      if (detailModal) detailModal.classList.add("open");
      document.body.classList.add("svc-modal-open");
    }).catch(function () { toast("Could not load provider details.", "error"); });
  }

  /* ─── Food detail sections ─── */
  function foodDetailHtml(food) {
    var html = "";
    if (food.cover_photo) {
      html += '<figure class="svc-food-cover"><img src="' + esc(food.cover_photo) + '" alt="' + esc(food.food_type_name) + '" loading="lazy" onerror="this.parentNode.style.display=\'none\'"></figure>';
    }
    html += '<div class="svc-detail-section svc-food-overview">' +
      '<h5>Kitchen</h5>' +
      '<div class="svc-card-food">' +
      '<span class="svc-food-badge"><i class="fas fa-utensils"></i> ' + esc(food.food_type_name) + "</span>" +
      '<span class="svc-food-badge svc-food-badge-' + esc(food.meal_preference) + '">' + (food.meal_preference === "veg" ? '<i class="fas fa-leaf"></i> ' : food.meal_preference === "non_veg" ? '<i class="fas fa-drumstick-bite"></i> ' : "") + esc(food.meal_pref_name) + "</span>" +
      '<span class="svc-food-badge"><i class="fas fa-truck-fast"></i> ' + (Number(food.delivery_radius_km) ? "Delivers within " + Number(food.delivery_radius_km) + " km" : "Local delivery") + "</span>" +
      "</div></div>";

    var plans = food.plans || [];
    html += '<div class="svc-detail-section"><h5>Meal Plans</h5>';
    if (!plans.length) {
      html += "<p class='svc-detail-none'>No active plans yet.</p>";
    } else {
      html += '<div class="svc-food-plans">';
      for (var i = 0; i < plans.length; i++) {
        var pl = plans[i];
        var meals = (pl.included_meals || []).map(function (m) { return FOOD_MEAL_NAMES[m] || m; }).join(" + ");
        var days = (pl.available_days || []).map(function (d) { return FOOD_DAY_NAMES[d] || d; }).join(", ");
        var perMeal = (pl.included_meals && pl.included_meals.length) ? Math.round(pl.price / pl.included_meals.length) : 0;
        html += '<div class="svc-food-plan">' +
          '<div class="svc-food-plan-top"><b>' + esc(pl.plan_name) + '</b><span class="svc-food-plan-price">' + money(pl.price) + "<small>/" + esc(FOOD_DURATION_NAMES[pl.duration] || pl.duration).toLowerCase() + "</small></span></div>" +
          (pl.description ? '<p class="svc-food-plan-desc">' + esc(pl.description) + "</p>" : "") +
          '<div class="svc-food-plan-meta">' +
          (meals ? "<span><i class='fas fa-utensils'></i> " + esc(meals) + "</span>" : "") +
          (days ? "<span><i class='fas fa-calendar-day'></i> " + esc(days) + "</span>" : "") +
          (pl.delivery_time ? "<span><i class='fas fa-clock'></i> by " + esc(String(pl.delivery_time).slice(0, 5)) + "</span>" : "") +
          (perMeal ? "<span><i class='fas fa-tags'></i> ~" + money(perMeal) + "/meal</span>" : "") +
          "</div>" +
          '<button type="button" class="svc-btn svc-btn-book" data-svc-food-sub="' + pl.id + '"><i class="fas fa-calendar-week"></i> Subscribe · ' + money(pl.price) + "</button>" +
          "</div>";
      }
      html += "</div>";
    }
    html += "</div>";

    var menu = food.menu || {};
    html += '<div class="svc-detail-section"><h5>Weekly Menu</h5>';
    var hasMenu = false;
    for (var d = 0; d < FOOD_DAY_KEYS.length; d++) {
      if (Object.keys(menu[FOOD_DAY_KEYS[d]] || {}).length) { hasMenu = true; break; }
    }
    if (!hasMenu) {
      html += "<p class='svc-detail-none'>Weekly menu not published yet.</p>";
    } else {
      html += '<div class="svc-food-menu-grid"><div class="svc-food-menu-head svc-food-menu-cell"></div>';
      for (var m = 0; m < FOOD_MEAL_KEYS.length; m++) {
        html += '<div class="svc-food-menu-head svc-food-menu-cell">' + esc(FOOD_MEAL_NAMES[FOOD_MEAL_KEYS[m]]) + "</div>";
      }
      for (var dd = 0; dd < FOOD_DAY_KEYS.length; dd++) {
        var dk = FOOD_DAY_KEYS[dd];
        var dayMenu = menu[dk] || {};
        html += '<div class="svc-food-menu-day svc-food-menu-cell"><b>' + esc(FOOD_DAY_NAMES[dk]) + "</b></div>";
        for (var mm = 0; mm < FOOD_MEAL_KEYS.length; mm++) {
          var cell = dayMenu[FOOD_MEAL_KEYS[mm]];
          if (cell) {
            html += '<div class="svc-food-menu-cell"><span class="svc-food-menu-item">' + esc(cell.item_name) + "</span>" +
              (cell.description ? '<span class="svc-food-menu-sub">' + esc(cell.description) + "</span>" : "") + "</div>";
          } else {
            html += '<div class="svc-food-menu-cell svc-food-menu-empty">—</div>';
          }
        }
      }
      html += "</div>";
    }
    html += "</div>";

    var media = food.media || { food_photo: [], menu_image: [], menu_pdf: [] };
    var photos = (media.food_photo || []).concat(media.menu_image || []);
    var pdfs = media.menu_pdf || [];
    if (photos.length || pdfs.length) {
      html += '<div class="svc-detail-section"><h5>Menu &amp; Photos</h5>';
      if (pdfs.length) {
        html += '<div class="svc-food-pdfs">';
        for (var x = 0; x < pdfs.length; x++) {
          html += '<a class="svc-food-pdf" href="' + esc(pdfs[x].file_path) + '" target="_blank" rel="noopener"><i class="fas fa-file-pdf"></i><span>' + esc(pdfs[x].caption || "Download menu") + "</span><i class='fas fa-download'></i></a>";
        }
        html += "</div>";
      }
      if (photos.length) {
        html += '<div class="svc-food-gallery">';
        for (var y = 0; y < photos.length; y++) {
          html += '<figure class="svc-food-photo"><img src="' + esc(photos[y].file_path) + '" alt="' + esc(photos[y].caption || "Food") + '" loading="lazy" onerror="this.style.display=\'none\'"><figcaption>' + esc(photos[y].caption || "") + "</figcaption></figure>";
        }
        html += "</div>";
      }
      html += "</div>";
    }
    return html;
  }

  function closeModal(m) { if (m) m.classList.remove("open"); }
  function closeAllModals() {
    closeModal(detailModal);
    closeModal(q("#svcBookModal"));
    closeModal(q("#svcReviewModal"));
    closeModal(q("#svcFoodModal"));
    document.body.classList.remove("svc-modal-open");
  }
  qa("[data-svc-close]").forEach(function (el) {
    el.addEventListener("click", function (e) { e.preventDefault(); closeAllModals(); });
  });

  /* ─── Booking modal ─── */
  var bookingModal = q("#svcBookModal");
  var bookingTitle = q("#svcBookTitle");
  var bookingForm = q("#svcBookForm");
  var bookingPrice = q("#svcBookPrice");
  var bookingErr = q("#svcBookErr");

  function makeSlots() {
    var slots = ["09:00", "10:00", "11:00", "12:00", "14:00", "15:00", "16:00", "17:00", "18:00", "19:00"];
    var html = "";
    for (var i = 0; i < slots.length; i++) html += '<option value="' + slots[i] + '">' + slots[i] + "</option>";
    return html;
  }

  function todayInput() {
    var d = new Date();
    var m = String(d.getMonth() + 1).padStart(2, "0");
    var day = String(d.getDate()).padStart(2, "0");
    return d.getFullYear() + "-" + m + "-" + day;
  }

  function openBooking(id) {
    if (!isCustomer()) { openLoginModal(); return; }
    var p = null;
    for (var i = 0; i < state.providers.length; i++) if (String(state.providers[i].id) === String(id)) p = state.providers[i];
    if (!p && currentProvider && String(currentProvider.id) === String(id)) p = currentProvider;
    if (!p) { openDetail(id); return; }
    if (p.food && p.food.is_food) { openFoodBooking(p); return; }
    state.bookProvider = p;
    var cm = catMeta(p.category);
    if (bookingTitle) bookingTitle.textContent = "Book " + (p.business_name || p.name) + " · " + cm.name;
    if (bookingPrice) bookingPrice.textContent = money(p.base_price);
    var d = q("#svcBookDate");
    var t = q("#svcBookTime");
    if (d) { d.min = todayInput(); d.value = todayInput(); }
    if (t && !t.options.length) t.innerHTML = makeSlots();
    if (bookingErr) bookingErr.innerHTML = "";
    if (bookingModal) bookingModal.classList.add("open");
    document.body.classList.add("svc-modal-open");
  }

  function openLoginModal() {
    var lm = q("#modalLogin");
    if (lm) lm.classList.add("active");
    else toast("Please sign in to book a service.", "info");
  }

  if (bookingForm) {
    bookingForm.addEventListener("submit", function (e) {
      e.preventDefault();
      if (!isCustomer()) { openLoginModal(); return; }
      if (!state.bookProvider) return;
      var dateVal = q("#svcBookDate").value;
      var timeVal = q("#svcBookTime").value;
      var address = q("#svcBookAddress").value;
      var note = q("#svcBookNote").value;
      var cm = catMeta(state.bookProvider.category);
      if (!dateVal) { if (bookingErr) bookingErr.innerHTML = "Please choose a date."; return; }
      if (!address) { if (bookingErr) bookingErr.innerHTML = "Please add a service address."; return; }
      if (bookingErr) bookingErr.innerHTML = "";
      var submitBtn = q("#svcBookSubmit");
      if (submitBtn) { submitBtn.disabled = true; submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Booking…'; }
      post("/service-requests/create.php", {
        provider_id: state.bookProvider.id,
        category_id: state.bookProvider.category ? state.bookProvider.category.id : null,
        title: cm.name + " service",
        description: note || null,
        address: address,
        latitude: state.lat,
        longitude: state.lng,
        scheduled_date: dateVal,
        scheduled_time: timeVal + ":00",
      }).then(function (res) {
        if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Confirm Booking'; }
        if (res.body.success) {
          var rid = res.body.data && res.body.data.request_id;
          closeAllModals();
          toast("Booking request sent! Track it under My Bookings.", "success");
          switchTab("bookings");
        } else if (res.body && res.body.errors) {
          var msgs = [];
          for (var k in res.body.errors) msgs.push(esc(res.body.errors[k]));
          if (bookingErr) bookingErr.innerHTML = msgs.join("<br>");
          else toast(msgs.join(", "), "error");
        } else {
          if (bookingErr) bookingErr.innerHTML = esc(res.body.message || "Booking failed. Please try again.");
        }
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Confirm Booking'; }
        if (bookingErr) bookingErr.innerHTML = "Connection error while booking.";
      });
    });
  }

  /* ─── Food booking modal (subscribe / one-time) ─── */
  var foodModal = q("#svcFoodModal");
  var foodErr = q("#svcFoodErr");
  var foodPrice = q("#svcFoodPrice");
  var foodPlanSel = q("#svcFoodPlan");
  var foodMealSel = q("#svcFoodMeal");

  function foodProviderData() {
    var p = state.foodProvider;
    if (!p) return null;
    if (p.food && p.food.plans && p.food.is_food) return p;
    return null;
  }

  function populateFoodPlanSelect() {
    if (!foodPlanSel) return;
    var p = foodProviderData();
    var plans = (p && p.food && p.food.plans) || [];
    var html = "";
    for (var i = 0; i < plans.length; i++) {
      var pl = plans[i];
      html += '<option value="' + pl.id + '">' + esc(pl.plan_name) + " · " + money(pl.price) + "/" + esc(FOOD_DURATION_NAMES[pl.duration] || pl.duration) + "</option>";
    }
    foodPlanSel.innerHTML = html || '<option value="">No active plans</option>';
    foodPlanSel.disabled = !plans.length;
  }

  function populateFoodMealSelect() {
    if (!foodMealSel) return;
    var html = "";
    for (var i = 0; i < FOOD_MEAL_KEYS.length; i++) {
      var k = FOOD_MEAL_KEYS[i];
      html += '<option value="' + k + '">' + FOOD_MEAL_NAMES[k] + "</option>";
    }
    foodMealSel.innerHTML = html;
  }

  function updateFoodPrice() {
    if (!foodPrice) return;
    var p = foodProviderData();
    var total = 0;
    var suffix = "";
    if (state.foodMode === "subscribe") {
      var plans = (p && p.food && p.food.plans) || [];
      for (var i = 0; i < plans.length; i++) {
        if (String(plans[i].id) === String(foodPlanSel.value)) {
          total = Number(plans[i].price);
          suffix = " / " + String(FOOD_DURATION_NAMES[plans[i].duration] || plans[i].duration || "").toLowerCase();
          break;
        }
      }
    } else {
      var qtyEl = q("#svcFoodQty");
      var qty = qtyEl ? Number(qtyEl.value) || 1 : 1;
      var perPlate = p ? (Number(p.base_price) || 150) : 150;
      total = perPlate * qty;
    }
    foodPrice.textContent = money(total) + suffix;
  }

  function syncFoodMode() {
    var segBtns = qa("#svcFoodSeg .svc-seg-btn");
    for (var i = 0; i < segBtns.length; i++) {
      segBtns[i].classList.toggle("active", segBtns[i].getAttribute("data-svc-food-mode") === state.foodMode);
    }
    var planField = q("#svcFoodPlanField");
    var orderRow = q("#svcFoodOrderRow");
    var itemField = q("#svcFoodItemField");
    var timeWrap = q("#svcFoodTimeWrap");
    if (planField) planField.style.display = state.foodMode === "subscribe" ? "" : "none";
    if (orderRow) orderRow.style.display = state.foodMode === "order" ? "" : "none";
    if (itemField) itemField.style.display = state.foodMode === "order" ? "" : "none";
    if (timeWrap) timeWrap.style.display = state.foodMode === "order" ? "" : "none";
    updateFoodPrice();
  }

  function openFoodBooking(p, planId) {
    if (!isCustomer()) { openLoginModal(); return; }
    state.foodProvider = p || state.foodProvider || null;
    var pp = foodProviderData();
    if (!pp) { toast("Food details are not available yet.", "error"); return; }
    if (foodErr) foodErr.innerHTML = "";
    state.foodMode = planId ? "subscribe" : "order";
    populateFoodPlanSelect();
    populateFoodMealSelect();
    if (planId && foodPlanSel) foodPlanSel.value = String(planId);
    var d = q("#svcFoodDate");
    if (d) { d.min = todayInput(); d.value = todayInput(); }
    var addr = q("#svcFoodAddress");
    if (addr) addr.value = state.address || "";
    var t = q("#svcFoodTime");
    if (t) t.value = "";
    syncFoodMode();
    if (foodModal) foodModal.classList.add("open");
    document.body.classList.add("svc-modal-open");
  }

  var foodForm = q("#svcFoodForm");
  if (foodForm) {
    foodForm.addEventListener("submit", function (e) {
      e.preventDefault();
      if (!isCustomer()) { openLoginModal(); return; }
      var p = foodProviderData();
      if (!p) { if (foodErr) foodErr.innerHTML = "Provider data missing."; return; }
      var address = q("#svcFoodAddress").value;
      var dateVal = q("#svcFoodDate").value;
      if (!address) { if (foodErr) foodErr.innerHTML = "Please add a delivery address."; return; }
      if (!dateVal) { if (foodErr) foodErr.innerHTML = "Please choose a date."; return; }
      if (foodErr) foodErr.innerHTML = "";
      var submitBtn = q("#svcFoodSubmit");
      var busy = function (txt) {
        if (submitBtn) { submitBtn.disabled = true; submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + txt + "…"; }
      };
      var idle = function () {
        if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = '<i class="fas fa-utensils"></i> Confirm'; }
      };
      var base = {
        address: address,
        latitude: state.lat,
        longitude: state.lng,
      };
      if (state.foodMode === "subscribe") {
        var planId = foodPlanSel && foodPlanSel.value;
        if (!planId) { if (foodErr) foodErr.innerHTML = "Please choose a meal plan."; return; }
        busy("Starting subscription");
        post("/food/subscribe.php", {
          plan_id: planId,
          start_date: dateVal,
          address: address,
          latitude: state.lat,
          longitude: state.lng,
        }).then(function (res) {
          idle();
          if (res.body.success) {
            closeAllModals();
            toast(res.body.message || "Subscription started!", "success");
            switchTab("food");
          } else {
            if (foodErr) foodErr.innerHTML = esc(res.body.message || "Could not start subscription.");
          }
        }).catch(function () {
          idle();
          if (foodErr) foodErr.innerHTML = "Connection error while subscribing.";
        });
      } else {
        var meal = foodMealSel ? foodMealSel.value : "lunch";
        var qtyEl = q("#svcFoodQty");
        var qty = qtyEl ? Number(qtyEl.value) || 1 : 1;
        var item = q("#svcFoodItem").value;
        var time = q("#svcFoodTime").value || null;
        busy("Placing order");
        post("/food/order.php", {
          provider_id: p.id,
          meal: meal,
          item_name: item || null,
          quantity: qty,
          scheduled_date: dateVal,
          scheduled_time: time,
          address: address,
          latitude: state.lat,
          longitude: state.lng,
        }).then(function (res) {
          idle();
          if (res.body.success) {
            closeAllModals();
            toast(res.body.message || "Food order placed!", "success");
            switchTab("food");
          } else if (res.body && res.body.errors) {
            var msgs = [];
            for (var k in res.body.errors) msgs.push(esc(res.body.errors[k]));
            if (foodErr) foodErr.innerHTML = msgs.join("<br>");
          } else {
            if (foodErr) foodErr.innerHTML = esc(res.body.message || "Could not place order.");
          }
        }).catch(function () {
          idle();
          if (foodErr) foodErr.innerHTML = "Connection error while ordering.";
        });
      }
    });
  }

  if (foodPlanSel) foodPlanSel.addEventListener("change", updateFoodPrice);
  if (foodMealSel) foodMealSel.addEventListener("change", updateFoodPrice);

  var qtyWrap = q("#svcFoodOrderRow");
  if (qtyWrap) {
    qtyWrap.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-svc-qty]");
      if (!btn) return;
      var qtyEl = q("#svcFoodQty");
      if (!qtyEl) return;
      var v = Number(qtyEl.value) || 1;
      v += Number(btn.getAttribute("data-svc-qty")) || 0;
      if (v < 1) v = 1;
      if (v > 50) v = 50;
      qtyEl.value = v;
      updateFoodPrice();
    });
  }

  var foodSeg = q("#svcFoodSeg");
  if (foodSeg) {
    foodSeg.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-svc-food-mode]");
      if (!btn) return;
      state.foodMode = btn.getAttribute("data-svc-food-mode");
      syncFoodMode();
    });
  }

  /* ─── My Bookings tab ─── */
  var bookingsCache = [];
  var STATUS_LABEL = {
    pending: "Pending", accepted: "Accepted", in_progress: "In Progress",
    completed: "Completed", cancelled: "Cancelled", rejected: "Rejected",
  };

  function bookingsHtml() {
    if (!bookingsCache.length) {
      return '<div class="svc-empty"><i class="fas fa-calendar-check"></i><h4>No bookings yet</h4><p>Book a service provider and track it here.</p></div>';
    }
    var html = "";
    for (var i = 0; i < bookingsCache.length; i++) {
      var b = bookingsCache[i];
      var cm = catMetaForBooking(b.category);
      var st = b.status || "pending";
      var providerName = b.provider_business || b.provider_name || "Provider";
      var providerPhone = b.provider_phone || "";
      html +=
        '<div class="svc-booking">' +
        '<div class="svc-booking-side" style="background:' + cm.color + '"><i class="fas ' + cm.icon + '"></i><span class="svc-status svc-status-' + esc(st) + '">' + STATUS_LABEL[st] + "</span></div>" +
        '<div class="svc-booking-main">' +
        '<div class="svc-booking-title"><h4>' + esc(b.title || cm.name) + "</h4></div>" +
        '<div class="svc-booking-sub">' +
        "<span><i class='fas fa-user-gear'></i> " + esc(providerName) + (providerPhone ? ' <a href="tel:' + esc(providerPhone) + '" title="Call provider"><i class="fas fa-phone"></i></a>' : "") + "</span>" +
        '<span><i class="fas fa-calendar-day"></i> ' + esc(b.scheduled_date || "") + (b.scheduled_time ? " at " + esc(b.scheduled_time) : "") + "</span>" +
        (b.address ? "<span><i class='fas fa-location-dot'></i> " + esc(b.address) + "</span>" : "") +
        "</div>" +
        (b.description ? '<p class="svc-booking-desc">' + esc(b.description) + "</p>" : "") +
        "</div>" +
        '<div class="svc-booking-side">' +
        '<span class="svc-booking-amount">' + (Number(b.service_amount) ? money(b.service_amount) : "TBD") + "<small>estimated</small></span>" +
        (st === "pending" ? '<button type="button" class="svc-btn svc-btn-ghost svc-btn-xs" data-svc-cancel="' + b.id + '"><i class="fas fa-xmark"></i> Cancel</button>' : "") +
        (st === "completed" ? '<button type="button" class="svc-btn svc-btn-xs" data-svc-review="' + b.id + '"><i class="fas fa-star"></i> Review</button>' : "") +
        "</div>" +
        "</div>";
    }
    return html;
  }

  function refreshBookings() {
    var wrap = q("#svcBookingsContent");
    if (!wrap) return;
    if (!authUser) {
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-user-lock"></i><h4>Sign in required</h4><p>Sign in to view your bookings.</p></div>';
      return;
    }
    wrap.innerHTML = '<div class="svc-loading"><div class="svc-spinner"></div> Loading bookings…</div>';
    get("/service-requests/list.php").then(function (res) {
      if (res.body.success && res.body.data) {
        bookingsCache = res.body.data.items || [];
        wrap.innerHTML = bookingsHtml();
      } else {
        wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-exclamation-circle"></i><h4>Could not load bookings</h4><p>' + esc(res.body.message || "Try again later.") + "</p></div>";
      }
    }).catch(function () {
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-plug"></i><h4>Connection error</h4><p>Could not load your bookings.</p></div>';
    });
  }

  /* ─── My Food tab (subscriptions + orders) ─── */
  var myFoodCache = { subscriptions: [], orders: [] };

  function myFoodHtml() {
    var subs = myFoodCache.subscriptions || [];
    var orders = myFoodCache.orders || [];
    if (!subs.length && !orders.length) {
      return '<div class="svc-empty"><i class="fas fa-utensils"></i><h4>No food orders yet</h4><p>Subscribe to a meal plan or order from a Home Cook or Home Kitchen near you.</p></div>';
    }
    var html = "";
    if (subs.length) {
      html += '<h3 class="svc-food-group-title"><i class="fas fa-calendar-week"></i> Subscriptions</h3>';
      for (var i = 0; i < subs.length; i++) {
        var s = subs[i];
        var st = s.status || "active";
        var sPayBtn = (s.payment_status || "unpaid") === "paid"
          ? ""
          : '<button type="button" class="svc-btn svc-btn-pay" data-food-pay="subscription" data-food-id="' + s.id + '"><i class="fas fa-credit-card"></i> Pay ' + money(s.total_amount) + "</button>";
        html +=
          '<div class="svc-booking">' +
          '<div class="svc-booking-side" style="background:linear-gradient(135deg,#FB923C,#DB2777)"><i class="fas fa-calendar-week"></i><span class="svc-status svc-status-' + esc(st) + '">' + (FOOD_SUB_STATUS[st] || st) + "</span>" + sPayBtn + "</div>" +
          '<div class="svc-booking-main">' +
          '<div class="svc-booking-title"><h4>' + esc(s.plan_name) + "</h4></div>" +
          '<div class="svc-booking-sub">' +
          "<span><i class='fas fa-utensils'></i> " + esc(s.provider_name) + "</span>" +
          "<span><i class='fas fa-clock'></i> " + esc(FOOD_DURATION_NAMES[s.duration] || s.duration) + "</span>" +
          "<span><i class='fas fa-calendar-day'></i> " + esc(s.start_date) + " → " + esc(s.end_date) + "</span>" +
          (s.address ? "<span><i class='fas fa-location-dot'></i> " + esc(s.address) + "</span>" : "") +
          "</div>" +
          "</div>" +
          '<div class="svc-booking-side"><span class="svc-booking-amount">' + money(s.total_amount) + "<small>per " + esc(FOOD_DURATION_NAMES[s.duration] || s.duration).toLowerCase() + "</small></span></div>" +
          "</div>";
      }
    }
    if (orders.length) {
      html += '<h3 class="svc-food-group-title"><i class="fas fa-bowl-food"></i> One-time Orders</h3>';
      for (var j = 0; j < orders.length; j++) {
        var o = orders[j];
        var ost = o.status || "pending";
        var oPayBtn = (o.payment_status || "unpaid") === "paid"
          ? ""
          : '<button type="button" class="svc-btn svc-btn-pay" data-food-pay="order" data-food-id="' + o.id + '"><i class="fas fa-credit-card"></i> Pay ' + money(o.amount) + "</button>";
        html +=
          '<div class="svc-booking">' +
          '<div class="svc-booking-side" style="background:linear-gradient(135deg,#0EA5E9,#2563EB)"><i class="fas fa-bowl-food"></i><span class="svc-status svc-status-' + esc(ost) + '">' + (FOOD_ORDER_STATUS[ost] || ost) + "</span>" + oPayBtn + "</div>" +
          '<div class="svc-booking-main">' +
          '<div class="svc-booking-title"><h4>' + esc(o.item_name || FOOD_MEAL_NAMES[o.meal] || o.meal) + '</h4></div>' +
          '<div class="svc-booking-sub">' +
          "<span><i class='fas fa-utensils'></i> " + esc(o.provider_name) + "</span>" +
          "<span><i class='fas fa-bowl-food'></i> " + esc(FOOD_MEAL_NAMES[o.meal] || o.meal) + " × " + o.quantity + "</span>" +
          "<span><i class='fas fa-calendar-day'></i> " + esc(o.scheduled_date) + (o.scheduled_time ? " at " + esc(String(o.scheduled_time).slice(0, 5)) : "") + "</span>" +
          (o.address ? "<span><i class='fas fa-location-dot'></i> " + esc(o.address) + "</span>" : "") +
          "</div>" +
          "</div>" +
          '<div class="svc-booking-side"><span class="svc-booking-amount">' + money(o.amount) + "<small>total</small></span></div>" +
          "</div>";
      }
    }
    return html;
  }

  function refreshMyFood() {
    var wrap = q("#svcFoodContent");
    if (!wrap) return;
    if (!authUser) {
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-user-lock"></i><h4>Sign in required</h4><p>Sign in to view your food orders and subscriptions.</p></div>';
      return;
    }
    wrap.innerHTML = '<div class="svc-loading"><div class="svc-spinner"></div> Loading your food orders…</div>';
    get("/food/my.php").then(function (res) {
      if (res.body.success && res.body.data) {
        myFoodCache = res.body.data;
        wrap.innerHTML = myFoodHtml();
      } else if (res.status === 401) {
        wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-user-lock"></i><h4>Session expired</h4><p>Sign in again to view your food orders.</p></div>';
      } else {
        wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-exclamation-circle"></i><h4>Could not load your orders</h4><p>' + esc(res.body.message || "Try again later.") + "</p></div>";
      }
    }).catch(function () {
      wrap.innerHTML = '<div class="svc-empty"><i class="fas fa-plug"></i><h4>Connection error</h4><p>Could not load your food orders.</p></div>';
    });
  }

  /* ─── Review modal ─── */
  var reviewModal = q("#svcReviewModal");
  var reviewStarsWrap = q("#svcRatingStars");
  var reviewErr = q("#svcReviewErr");
  var reviewRating = 5;

  function syncStars() {
    if (!reviewStarsWrap) return;
    for (var i = 0; i < reviewStarsWrap.children.length; i++) {
      var star = reviewStarsWrap.children[i];
      var v = Number(star.getAttribute("data-v")) || 0;
      star.classList.toggle("active", v <= reviewRating);
    }
  }
  if (reviewStarsWrap) {
    reviewStarsWrap.addEventListener("click", function (e) {
      var star = e.target.closest("[data-v]");
      if (!star) return;
      reviewRating = Number(star.getAttribute("data-v")) || 5;
      syncStars();
    });
  }
  function openReview(id) {
    state.reviewRequest = id;
    reviewRating = 5;
    syncStars();
    var c = q("#svcReviewComment");
    if (c) c.value = "";
    if (reviewErr) reviewErr.innerHTML = "";
    if (reviewModal) reviewModal.classList.add("open");
    document.body.classList.add("svc-modal-open");
  }
  var reviewSubmit = q("#svcReviewSubmit");
  if (reviewSubmit) {
    reviewSubmit.addEventListener("click", function () {
      if (!state.reviewRequest) return;
      var comment = q("#svcReviewComment").value || "";
      reviewSubmit.disabled = true;
      post("/reviews/service.php", {
        service_request_id: state.reviewRequest,
        rating: reviewRating,
        comment: comment,
      }).then(function (res) {
        reviewSubmit.disabled = false;
        if (res.body.success) {
          closeAllModals();
          toast("Thank you for your review!", "success");
          refreshBookings();
        } else if (res.body && res.body.errors) {
          var msgs = [];
          for (var k in res.body.errors) msgs.push(esc(res.body.errors[k]));
          if (reviewErr) reviewErr.innerHTML = msgs.join("<br>");
          else toast(msgs.join(", "), "error");
        } else {
          if (reviewErr) reviewErr.innerHTML = esc(res.body.message || "Could not submit review.");
        }
      }).catch(function () {
        reviewSubmit.disabled = false;
        if (reviewErr) reviewErr.innerHTML = "Connection error while submitting review.";
      });
    });
  }

  /* ─── Tab switching ─── */
  function switchTab(tab) {
    var tabs = qa(".svc-tab");
    var browse = q("#svcBrowse");
    var bookings = q("#svcBookings");
    var food = q("#svcFood");
    for (var i = 0; i < tabs.length; i++) {
      tabs[i].classList.toggle("active", tabs[i].getAttribute("data-svc-tab") === tab);
    }
    if (browse) browse.style.display = tab === "browse" ? "" : "none";
    if (bookings) bookings.style.display = tab === "bookings" ? "" : "none";
    if (food) food.style.display = tab === "food" ? "" : "none";
    if (tab === "bookings") refreshBookings();
    if (tab === "food") refreshMyFood();
  }

  /* ─── Event wiring ─── */
  function wireEvents() {
    wireFoodChips();
    var detect = q("#svcLocDetect");
    if (detect) detect.addEventListener("click", gpsCapture);

    var usePrompt = q("#svcLocPromptBtn");
    if (usePrompt) usePrompt.addEventListener("click", function () { hideLocPrompt(); gpsCapture(); });

    var cats = q("#svcCats");
    if (cats) {
      cats.addEventListener("click", function (e) {
        var chip = e.target.closest(".svc-cat-chip");
        if (!chip) return;
        qa(".svc-cat-chip", cats).forEach(function (c) { c.classList.remove("active"); });
        chip.classList.add("active");
        var cat = chip.getAttribute("data-cat");
        state.categoryId = cat ? Number(cat) : null;
        state.categorySlug = chip.getAttribute("data-slug") || null;
        syncFoodFilters();
        fetchProviders();
      });
    }

    var search = q("#svcSearch");
    if (search) {
      search.addEventListener("input", function () {
        var v = this.value.trim();
        if (state.q === v) return;
        state.q = v;
        fetchProviders();
      });
    }

    var sort = q("#svcSort");
    if (sort) sort.addEventListener("change", function () { state.sort = this.value; fetchProviders(); });

    var radius = q("#svcRadius");
    if (radius) radius.addEventListener("change", function () { state.radius = Number(this.value) || 10; fetchProviders(); });

    var minRating = q("#svcMinRating");
    if (minRating) minRating.addEventListener("change", function () { state.minRating = Number(this.value) || 0; fetchProviders(); });

    var verifiedTgl = q("#svcVerifiedTgl");
    if (verifiedTgl) verifiedTgl.addEventListener("click", function () {
      state.verified = !state.verified;
      verifiedTgl.classList.toggle("on", state.verified);
      fetchProviders();
    });

    var results = q("#svcResults");
    if (results) {
      results.addEventListener("click", function (e) {
        var book = e.target.closest("[data-svc-book]");
        var food = e.target.closest("[data-svc-food]");
        var call = e.target.closest("[data-svc-call]");
        if (food) { e.preventDefault(); openFoodBooking(findProvider(food.getAttribute("data-svc-food"))); }
        else if (book) { e.preventDefault(); openBooking(book.getAttribute("data-svc-book")); }
        else if (call) { e.preventDefault(); window.location.href = "tel:" + call.getAttribute("data-svc-call"); }
        else {
          var card = e.target.closest(".svc-card");
          if (card) {
            var bid = q("[data-svc-book]", card);
            var fid = q("[data-svc-food]", card);
            if (fid) openDetail(fid.getAttribute("data-svc-food"));
            else if (bid) openDetail(bid.getAttribute("data-svc-book"));
          }
        }
      });
    }

    if (bookFromDetail) {
      bookFromDetail.addEventListener("click", function () {
        var id = this.getAttribute("data-provider-id");
        var isFood = this.getAttribute("data-provider-food") === "1";
        if (isFood) { if (currentProvider) openFoodBooking(currentProvider); }
        else if (id) openBooking(id);
      });
    }
    if (callProvider) {
      callProvider.addEventListener("click", function () {
        var ph = this.getAttribute("data-phone");
        if (ph) window.location.href = "tel:" + ph;
      });
    }

    if (detailBody) {
      detailBody.addEventListener("click", function (e) {
        var sub = e.target.closest("[data-svc-food-sub]");
        if (sub) { e.preventDefault(); openFoodBooking(currentProvider, sub.getAttribute("data-svc-food-sub")); }
      });
    }

    var bookings = q("#svcBookingsContent");
    if (bookings) {
      bookings.addEventListener("click", function (e) {
        var cancel = e.target.closest("[data-svc-cancel]");
        var review = e.target.closest("[data-svc-review]");
        if (cancel) {
          var id = cancel.getAttribute("data-svc-cancel");
          if (confirm("Cancel this booking?")) {
            post("/service-requests/cancel.php", { id: id }).then(function (res) {
              if (res.body.success) { toast("Booking cancelled.", "success"); refreshBookings(); }
              else toast(res.body.message || "Could not cancel.", "error");
            }).catch(function () { toast("Could not cancel booking.", "error"); });
          }
        } else if (review) {
          openReview(review.getAttribute("data-svc-review"));
        }
      });
    }

    var foodWrap = q("#svcFoodContent");
    if (foodWrap) {
      foodWrap.addEventListener("click", function (e) {
        var pay = e.target.closest("[data-food-pay]");
        if (!pay) return;
        var kind = pay.getAttribute("data-food-pay");
        var id = pay.getAttribute("data-food-id");
        pay.disabled = true;
        payFoodOrder(kind, id).then(function () {
          toast("Payment recorded. The provider has been notified.", "success");
          refreshMyFood();
        }).catch(function (err) {
          pay.disabled = false;
          toast(err && err.message ? err.message : "Could not process payment.", "error");
        });
      });
    }

    var tabs = qa(".svc-tab");
    for (var i = 0; i < tabs.length; i++) {
      tabs[i].addEventListener("click", function () { switchTab(this.getAttribute("data-svc-tab") || "browse"); });
    }

    var modals = qa(".svc-modal");
    for (var j = 0; j < modals.length; j++) {
      modals[j].addEventListener("click", function (e) {
        if (e.target === this) closeAllModals();
      });
    }
  }

  /* ─── Init ─── */
  function init() {
    wireEvents();
    resolveLocation();
    loadCategories();
    fetchProviders();
    maybeShowLocPrompt();
    syncStars();
    // Deep links from the student dashboard: /services.php?tab=food|bookings
    try {
      var tabParam = new URLSearchParams(window.location.search).get("tab");
      if (tabParam === "bookings" || tabParam === "food") switchTab(tabParam);
    } catch (e) { /* ignore */ }
  }

  window.servicesPage = {
    openDetail: openDetail, openBooking: openBooking, openFoodBooking: openFoodBooking,
    switchTab: switchTab, refreshBookings: refreshBookings, refreshMyFood: refreshMyFood,
    gpsCapture: gpsCapture,
  };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();