/* ------------------------------------------------------------
   StayRent · Rental discovery pages (Browse + Property detail)
   Self-contained helpers + real-API rendering. No mock data.
   ------------------------------------------------------------ */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return Array.prototype.slice.call((p || document).querySelectorAll(s)); }
  function money(n) { return "\u20B9" + Math.round(Number(n || 0)).toLocaleString("en-IN"); }
  function esc(v) {
    return String(v == null ? "" : v).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function apiUrl(path) { return "/api" + path; }

  function toast(msg, type) {
    type = type || "info";
    var host = q("#toastContainer");
    if (!host) return;
    var icons = { success: "fa-check-circle", error: "fa-exclamation-circle", info: "fa-info-circle" };
    var el = document.createElement("div");
    el.className = "toast toast-" + type + " show";
    el.setAttribute("role", "status");
    el.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i><span>' + esc(msg) + "</span>";
    host.appendChild(el);
    setTimeout(function () { el.classList.remove("show"); setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 350); }, 4000);
  }

  function authUser() {
    try { return JSON.parse(localStorage.getItem("stayrent_user") || "null"); } catch (e) { return null; }
  }

  function accountInitials(name) {
    return (name || "?").trim().split(/\s+/).map(function (w) { return w[0]; }).slice(0, 2).join("").toUpperCase();
  }

  function stars(rating, out) {
    rating = Number(rating) || 0;
    out = out || "rental-stars";
    var html = '<span class="' + out + '" aria-label="' + rating.toFixed(1) + ' out of 5">';
    for (var i = 1; i <= 5; i++) {
      html += '<i class="fas fa-star' + (i <= Math.round(rating) ? "" : " off") + '"></i>';
    }
    html += "</span>";
    return html;
  }

  /* ════════════════════════ BROWSE PAGE ════════════════════════ */
  function initBrowse() {
    var wrap = q("#browseApp");
    if (!wrap) return;
    var sel = { city: "", types: [], min: "", max: "", availability: "", sort: "newest", near: false, q: "" };
    var page = 1, loading = false;
    var perPage = 12;

    var grid = q("#rentalGrid"), head = q("#resultsHead"), pag = q("#paginationBar"), emptyBox = q("#emptyState"), errBox = q("#errorState");
    var keywordInput = q("#rentalKeyword"), cityInput = q("#rentalCity");

    function chipState() {
      var changed = {};
      qa(".type-chip", wrap).forEach(function (c) { if (c.classList.contains("active")) (changed[c.dataset.v] = true); });
      sel.types = Object.keys(changed);
    }

    function collect() {
      sel.q = keywordInput ? keywordInput.value.trim() : "";
      sel.min = q("#budgetMin") ? q("#budgetMin").value : "";
      sel.max = q("#budgetMax") ? q("#budgetMax").value : "";
      sel.availability = q("#availSel") ? q("#availSel").value : "";
      sel.sort = q("#sortSel") ? q("#sortSel").value : "newest";
      sel.near = q("#nearToggle") ? q("#nearToggle").checked : false;
      sel.city = cityInput ? cityInput.value.trim() : "";
      chipState();
    }

    function buildQuery() {
      var p = [];
      if (sel.q) p.push("q=" + encodeURIComponent(sel.q));
      if (sel.city) p.push("city=" + encodeURIComponent(sel.city));
      sel.types.forEach(function (t) { p.push("types[]=" + encodeURIComponent(t)); });
      if (sel.min) p.push("min_rent=" + encodeURIComponent(sel.min));
      if (sel.max) p.push("max_rent=" + encodeURIComponent(sel.max));
      if (sel.availability) p.push("availability=" + encodeURIComponent(sel.availability));
      if (sel.near) p.push("near_college=1&radius_km=5");
      p.push("sort_by=" + encodeURIComponent(sel.sort));
      p.push("page=" + page + "&per_page=" + perPage);
      return p.join("&");
    }

    function cardHtml(p) {
      var img = p.primary_image;
      var media;
      if (img) {
        media = '<img src="' + esc(img) + '" alt="' + esc(p.title || "Property") + '" loading="lazy" onerror="this.style.display=\'none\'">' +
                '<i class="fas fa-bed rent-fallback" aria-hidden="true"></i>';
      } else {
        media = '<i class="fas fa-bed" aria-hidden="true"></i>';
      }
      var typeRow = [];
      if (p.property_type) typeRow.push(p.property_type);
      if (p.room_type) typeRow.push(p.room_type);
      var dist = [];
      if (p.college_distance != null) dist.push('<span><i class="fas fa-graduation-cap"></i> ' + p.college_distance + " km from college</span>");
      if (p.distance_km != null && p.college_distance == null) dist.push('<span><i class="fas fa-map-marker-alt"></i> ' + p.distance_km + " km away</span>");
      var amens = (p.amenities || []).slice(0, 3).map(function (n) { return '<span class="rent-amen">' + esc(n) + "</span>"; }).join("");
      return (
        '<a class="rental-card" href="/property.php?id=' + p.id + '">' +
          '<div class="rent-photo">' + media +
            (p.is_verified ? '<span class="rent-verified"><i class="fas fa-check-circle"></i> Verified</span>' : "") +
            (p.average_rating > 0 ? '<span class="rent-rating"><i class="fas fa-star"></i> ' + Number(p.average_rating).toFixed(1) + "</span>" : "") +
          "</div>" +
          '<div class="rent-body">' +
            '<h3>' + esc(p.title || "Property") + "</h3>" +
            '<div class="rent-loc"><i class="fas fa-location-dot"></i> ' + esc(p.city || "") + (p.state ? ", " + esc(p.state) : "") + "</div>" +
            '<div class="rent-meta">' + esc(typeRow.join(" · ")) + "</div>" +
            (amens ? '<div class="rent-amens">' + amens + "</div>" : "") +
            '<div class="rent-foot">' +
              '<span class="rent-price">' + money(p.rent_amount) + '<em>/mo</em></span>' +
              '<span class="rent-view">View <i class="fas fa-arrow-right"></i></span>' +
            "</div>" +
          "</div>" +
        "</a>"
      );
    }

    function skeleton(n) {
      var html = "";
      for (var i = 0; i < n; i++) {
        html += '<div class="rental-card skeleton-card"><div class="rent-photo"></div><div class="rent-body"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span><span class="sk-row"><span class="sk-l sk-w30"></span></span></div></div>';
      }
      return html;
    }

    function setLoadingUI(on) {
      loading = on;
      if (on) {
        if (grid) grid.innerHTML = skeleton(perPage);
        if (head) head.innerHTML = '<span class="rent-head-note"><i class="fas fa-spinner fa-spin"></i> Searching verified listings…</span>';
      }
      if (pag) pag.innerHTML = "";
    }

    function showEmpty() {
      if (grid) grid.innerHTML = "";
      if (emptyBox) emptyBox.classList.add("show");
      if (errBox) errBox.classList.remove("show");
      if (head) head.innerHTML = '<span class="rent-head-note">No stays match those filters.</span>';
    }

    function showError() {
      if (grid) grid.innerHTML = "";
      if (errBox) errBox.classList.add("show");
      if (emptyBox) emptyBox.classList.remove("show");
      if (head) head.innerHTML = "";
    }

    function fillGrid() { if (emptyBox) emptyBox.classList.remove("show"); if (errBox) errBox.classList.remove("show"); }

    function render(items, pagination) {
      fillGrid();
      if (!items || !items.length) { showEmpty(); return; }
      if (grid) {
        grid.innerHTML = "";
        items.forEach(function (p, i) {
          var el = document.createElement("div");
          el.innerHTML = cardHtml(p);
          var card = el.firstChild;
          card.style.animationDelay = (i * 50) + "ms";
          card.classList.add("rent-reveal");
          grid.appendChild(card);
        });
      }
      if (head) {
        head.innerHTML = '<span class="rent-head-count"><i class="fas fa-fire"></i> <b>' + (pagination && pagination.total_items ? pagination.total_items.toLocaleString("en-IN") : items.length) + "</b> verified stays found</span>";
      }
      if (pag && pagination) renderPagination(pagination);
    }

    function renderPagination(p) {
      var html = "";
      if (p.has_prev) html += '<button class="rent-page" data-page="' + (p.current_page - 1) + '"><i class="fas fa-chevron-left"></i> Prev</button>';
      var start = Math.max(1, p.current_page - 2), end = Math.min(p.total_pages, start + 4);
      for (var i = start; i <= end; i++) {
        html += '<button class="rent-page' + (i === p.current_page ? " active" : "") + '" data-page="' + i + '">' + i + "</button>";
      }
      if (p.has_next) html += '<button class="rent-page" data-page="' + (p.current_page + 1) + '">Next <i class="fas fa-chevron-right"></i></button>';
      pag.innerHTML = html;
    }

    function load() {
      if (loading) return;
      collect();
      setLoadingUI(true);
      fetch(apiUrl("/properties/search.php?" + buildQuery()))
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          loading = false;
          if (!res.body.success) { showError(); return; }
          render(res.body.data.items, res.body.data.pagination);
        })
        .catch(function (err) { loading = false; console.error("[StayRent] Browse error:", err); showError(); });
    }

    /* type chips */
    qa(".type-chip", wrap).forEach(function (c) {
      c.addEventListener("click", function () { c.classList.toggle("active"); page = 1; load(); });
    });

    /* selects + keyword */
    ["#budgetMin", "#budgetMax", "#availSel", "#sortSel"].forEach(function (id) {
      var el = q(id);
      if (el) el.addEventListener("change", function () { page = 1; load(); });
    });
    var nearT = q("#nearToggle");
    if (nearT) nearT.addEventListener("change", function () { page = 1; load(); });
    if (keywordInput) keywordInput.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); page = 1; load(); } });

    /* city autocomplete from real /api/locations/cities.php */
    if (cityInput) {
      var cityList = q("#cityList");
      var ci = null;
      cityInput.addEventListener("input", function () {
        clearTimeout(ci);
        ci = setTimeout(function () {
          var v = cityInput.value.trim();
          if (!cityList) return;
          if (v.length < 1) { cityList.innerHTML = ""; cityList.classList.remove("open"); return; }
          fetch(apiUrl("/locations/cities.php?q=" + encodeURIComponent(v) + "&limit=8"))
            .then(function (r) { return r.json(); })
            .then(function (d) {
              if (!d.success || !d.data.length) { cityList.innerHTML = ""; cityList.classList.remove("open"); return; }
              cityList.innerHTML = d.data.map(function (ct) {
                return '<button type="button" class="city-opt" data-city="' + esc(ct.name) + '">' + esc(ct.name) + (ct.state ? ', ' + esc(ct.state) : "") + "</button>";
              }).join("");
              cityList.classList.add("open");
            })
            .catch(function () {});
        }, 200);
      });
      cityList.addEventListener("click", function (e) {
        var opt = e.target.closest(".city-opt");
        if (!opt) return;
        cityInput.value = opt.getAttribute("data-city");
        cityList.innerHTML = ""; cityList.classList.remove("open");
        page = 1; load();
      });
    }

    /* pagination delegation */
    if (pag) pag.addEventListener("click", function (e) {
      var b = e.target.closest(".rent-page");
      if (!b) return;
      page = parseInt(b.getAttribute("data-page"), 10) || 1;
      load();
      if (wrap.scrollIntoView) wrap.scrollIntoView({ behavior: "smooth", block: "start" });
    });

    /* retry buttons */
    qa(".retry-btn").forEach(function (b) { b.addEventListener("click", function () { page = 1; load(); }); });
    qa(".reset-btn").forEach(function (b) { b.addEventListener("click", function () {
      qa(".type-chip", wrap).forEach(function (c) { c.classList.remove("active"); });
      if (keywordInput) keywordInput.value = "";
      if (cityInput) cityInput.value = "";
      ["#budgetMin", "#budgetMax", "#availSel", "#sortSel"].forEach(function (id) { var el = q(id); if (el) el.value = ""; });
      if (nearT) nearT.checked = false;
      page = 1; load();
    }); });

    /* initial load (honours ?city= deep link) */
    var params = new URLSearchParams(window.location.search);
    if (params.get("city") && cityInput) cityInput.value = params.get("city");
    if (params.get("q") && keywordInput) keywordInput.value = params.get("q");
    if (params.get("type")) {
      var want = params.get("type");
      qa(".type-chip", wrap).forEach(function (c) { if (c.dataset.v === want) c.classList.add("active"); });
    }
    load();
  }

  /* ════════════════════════ PROPERTY PAGE ════════════════════════ */
  function initProperty() {
    var wrap = q("#propertyApp");
    if (!wrap) return;
    var pid = parseInt((new URLSearchParams(window.location.search)).get("id") || "0", 10);
    if (!pid) { renderPropError("Missing property ID."); return; }

    var main = q("#propMain"), side = q("#propSide"), gallery = q("#propGallery"), reviewsBox = q("#propReviews");
    var loadBox = q("#propShell");

    if (main) {
      main.addEventListener("click", function (e) {
        var t = e.target.closest(".rent-thumb");
        if (!t) return;
        var mi = q("#rentGMain");
        if (mi && t.getAttribute("data-url")) mi.style.backgroundImage = "url(" + t.getAttribute("data-url") + ")";
      });
    }

    function renderPropError(msg) {
      if (loadBox) loadBox.innerHTML = '<div class="rent-empty"><i class="fas fa-plug"></i><h3>Something went wrong</h3><p>' + esc(msg) + ' <a class="rent-link" href="/browse.php">Back to all stays &rarr;</a></p></div>';
    }

    function initialsFor(name) { return accountInitials(name); }

    function factsHtml(p) {
      var items = [];
      items.push(["fa-bed", p.total_rooms ? p.total_rooms + " room" + (p.total_rooms > 1 ? "s" : "") : "—", "Rooms"]);
      items.push(["fa-bath", p.total_bathrooms ? p.total_bathrooms + " bathroom" + (p.total_bathrooms > 1 ? "s" : "") : "—", "Bathrooms"]);
      items.push(["fa-layer-group", p.floor_number != null ? (p.floor_number === 0 ? "Ground" : p.floor_number) : "—", "Floor"]);
      items.push(["fa-couch", p.furnishing_status || "—", "Furnishing"]);
      if (p.available_from) items.push(["fa-calendar", fmtDate(p.available_from), "Available from"]);
      return items.map(function (it) {
        return '<div class="rent-spec"><i class="fas ' + it[0] + '"></i><div><span>' + esc(it[2]) + "</span><b>" + esc(it[1]) + "</b></div></div>";
      }).join("");
    }

    function fmtDate(s) {
      if (!s) return "—";
      var d = new Date(s);
      if (isNaN(d)) return s;
      return d.toLocaleDateString("en-IN", { day: "numeric", month: "short", year: "numeric" });
    }

    function galleryHtml(p) {
      var imgs = (p.images || []).filter(function (im) { return im && im.url; });
      if (!imgs.length) {
        return '<div class="rent-gallery rent-gallery-single"><div class="rent-g-media"><i class="fas fa-bed"></i></div></div>';
      }
      var thumbs = imgs.slice(0, 6).map(function (im) {
        return '<button type="button" class="rent-thumb" style="background-image:url(' + esc(im.url) + ')" data-url="' + esc(im.url) + '" aria-label="View image"></button>';
      }).join("");
      return (
        '<div class="rent-gallery">' +
          '<div class="rent-g-main" id="rentGMain" style="background-image:url(' + esc(imgs[0].url) + ')"><span class="rent-g-count"><i class="fas fa-camera"></i> ' + imgs.length + (imgs.length === 1 ? " photo" : " photos") + "</span></div>" +
          (thumbs ? '<div class="rent-g-thumbs">' + thumbs + "</div>" : "") +
        "</div>"
      );
    }

    function amenityHtml(amens) {
      if (!amens || !amens.length) return '<p class="rent-muted">No amenities listed yet. Contact the owner for details.</p>';
      return amens.map(function (a) {
        return '<span class="rent-amen-tile"><i class="fas ' + (a.icon ? esc(a.icon) : "fa-circle-check") + '"></i>' + esc(a.name) + "</span>";
      }).join("");
    }

    function reviewHtml(r) {
      return (
        '<div class="rent-review">' +
          '<div class="rent-rv-head">' +
            (r.user && r.user.photo ? '<img src="' + esc(r.user.photo) + '" alt="" class="rent-rv-avatar">' : '<span class="rent-rv-avatar rent-rv-initials">' + initialsFor(r.user && r.user.name) + "</span>") +
            '<div><strong>' + esc(r.user ? r.user.name : "Student") + "</strong>" + stars(r.rating) + "</div>" +
            '<span class="rent-rv-date">' + fmtDate(r.created_at) + "</span>" +
          "</div>" +
          (r.comment ? '<p class="rent-rv-comment">' + esc(r.comment) + "</p>" : "") +
          (r.owner_reply ? '<div class="rent-rv-reply"><i class="fas fa-reply"></i><div><strong>Owner reply</strong><p>' + esc(r.owner_reply) + "</p></div></div>" : "") +
        "</div>"
      );
    }

    function renderReviews(p) {
      if (!reviewsBox) return;
      var list = (p.reviews || []).slice(0, 5);
      if (!list.length) {
        reviewsBox.innerHTML = '<div class="rent-empty rent-empty-sm"><i class="fas fa-star"></i><h4>No reviews yet</h4><p>Be the first student to review this stay after move-in.</p></div>';
        return;
      }
      reviewsBox.innerHTML = list.map(reviewHtml).join("");
      if (p.total_reviews > list.length) {
        var more = Math.max(0, p.total_reviews - list.length);
        reviewsBox.innerHTML += '<button type="button" class="btn-glass rent-load-more" id="loadMoreReviews"><i class="fas fa-angle-down"></i> Load ' + more + " more review" + (more > 1 ? "s" : "") + "</button>";
        var b = q("#loadMoreReviews");
        if (b) b.addEventListener("click", function () { loadAllReviews(p.id, list.length); });
      }
    }

    function loadAllReviews(pid, offset) {
      fetch(apiUrl("/reviews/list.php?property_id=" + pid + "&page=1&per_page=50"))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success || !d.data || !d.data.items) return;
          var items = d.data.items.slice(offset);
          if (items.length) reviewsBox.innerHTML += items.map(reviewHtml).join("");
          var b = q("#loadMoreReviews"); if (b) b.remove();
        })
        .catch(function () { toast("Could not load more reviews.", "error"); });
    }

    function similarHtml(p, selfId) {
      var box = q("#similarGrid");
      if (!box) return;
      fetch(apiUrl("/properties/search.php?city=" + encodeURIComponent(p.city || "") + "&per_page=6&sort_by=rating"))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success || !d.data || !d.data.items) return;
          var others = d.data.items.filter(function (it) { return it.id !== selfId; }).slice(0, 3);
          if (!others.length) { box.innerHTML = '<p class="rent-muted">No similar stays listed yet.</p>'; return; }
          box.innerHTML = others.map(function (it) {
            var media = it.primary_image ? '<img src="' + esc(it.primary_image) + '" alt="" loading="lazy" onerror="this.style.display=\'none\'"><i class="fas fa-bed rent-fallback" aria-hidden="true"></i>' : '<i class="fas fa-bed" aria-hidden="true"></i>';
            return (
              '<a class="rental-card" href="/property.php?id=' + it.id + '">' +
                '<div class="rent-photo">' + media + (it.is_verified ? '<span class="rent-verified"><i class="fas fa-check-circle"></i> Verified</span>' : "") + "</div>" +
                '<div class="rent-body"><h3>' + esc(it.title || "Property") + "</h3>" +
                '<div class="rent-meta">' + esc(it.property_type || "") + (it.room_type ? " · " + esc(it.room_type) : "") + "</div>" +
                '<div class="rent-foot"><span class="rent-price">' + money(it.rent_amount) + "<em>/mo</em></span>" +
                (it.average_rating > 0 ? '<span class="rent-rating"><i class="fas fa-star"></i> ' + Number(it.average_rating).toFixed(1) + "</span>" : "") + "</div></div>" +
              "</a>"
            );
          }).join("");
        })
        .catch(function () { box.innerHTML = ""; });
    }

    function ownerHtml(owner) {
      if (!owner) return "";
      var initials = initialsFor(owner.name);
      return (
        '<div class="rent-owner">' +
          (owner.photo ? '<img src="' + esc(owner.photo) + '" alt="" class="rent-owner-pic">' : '<span class="rent-owner-pic">' + initials + "</span>") +
          '<div class="rent-owner-info"><strong>' + esc(owner.name) + "</strong>" +
          '<span class="rent-owner-flag">' + (owner.verified ? '<i class="fas fa-badge-check"></i> Verified owner' : '<i class="fas fa-clock"></i> Verification in progress') + "</span>" +
          (owner.phone ? '<span class="rent-owner-tel"><i class="fas fa-phone"></i> ' + esc(owner.phone) + "</span>" : "") +
          "</div>" +
        "</div>"
      );
    }

    function setSideBookState(p, user) {
      var bookBtn = q("#bookBtn");
      if (!bookBtn) return;
      if (user) {
        bookBtn.classList.remove("btn-glass");
        bookBtn.classList.add("btn-primary");
        bookBtn.innerHTML = '<i class="fas fa-calendar-check"></i> Request Booking';
        bookBtn.setAttribute("data-role-ok", "1");
      } else {
        bookBtn.classList.add("btn-glass");
        bookBtn.classList.remove("btn-primary");
        bookBtn.innerHTML = '<i class="fas fa-clock"></i> Request Booking';
        bookBtn.setAttribute("data-modal", "login");
        bookBtn.removeAttribute("data-role-ok");
      }
    }

    function render(p) {
      if (loadBox) loadBox.innerHTML = "";
      document.title = (p.title || "Property") + " · StayRent";

      if (main) {
        main.innerHTML =
          (gallery ? galleryHtml(p) : "") +
          '<div class="rent-section"><span class="rent-kicker">Overview</span><h2>' + esc(p.title) + "</h2>" +
          '<div class="rent-loc big"><i class="fas fa-location-dot"></i> ' + esc(p.address || "") + (p.address ? ", " : "") + esc(p.city || "") + (p.state ? ", " + esc(p.state) : "") + "</div>" +
          (p.description ? '<p class="rent-desc">' + esc(p.description) + "</p>" : '<p class="rent-muted">The owner hasn\'t added a description yet. Reach out to learn more.</p>') +
          "</div>" +
          '<div class="rent-section"><span class="rent-kicker">Key details</span><div class="rent-specs">' + factsHtml(p) + "</div></div>" +
          '<div class="rent-section"><span class="rent-kicker">Amenities</span><div class="rent-amen-grid">' + amenityHtml(p.amenities) + "</div></div>";

        if (gallery) gallery.removeAttribute("id");
      }

      if (side) {
        side.innerHTML =
          '<div class="rent-price-card">' +
            '<div class="rent-price-row"><span class="rent-price big">' + money(p.rent_amount) + '</span><em>/month</em></div>' +
            '<span class="rent-price-sub">Security deposit ' + money(p.deposit_amount) + "</span>" +
            '<div class="rent-avail ' + (p.is_available ? "ok" : "no") + '"><i class="fas ' + (p.is_available ? "fa-circle-check" : "fa-circle-xmark") + '"></i> ' + (p.is_available ? "Available now" : "Currently unavailable") + "</div>" +
            '<div id="sideBook"></div>' +
            '<button type="button" id="favBtn" class="btn-glass btn-full" style="margin-top:10px;"><i class="fas fa-heart"></i> Save to wishlist</button>' +
          "</div>" +
          (ownerHtml(p.owner) ? '<div class="rent-owner-wrap"><span class="rent-kicker">Listed by</span>' + ownerHtml(p.owner) + "</div>" : "") +
          '<div class="rent-side-note"><i class="fas fa-shield-halved"></i> Payments are secured and owners are verified before listing.</div>';

        var sideBook = q("#sideBook");
        if (sideBook) {
          var user = authUser();
          sideBook.innerHTML = '<button type="button" id="bookBtn" class="btn-lg btn-full"><i class="fas fa-calendar-check"></i> Request Booking</button>';
        }
      }

      if (reviewsBox) {
        reviewsBox.innerHTML = "";
        renderReviews(p);
      }

      similarHtml(p, p.id);

      var user = authUser();
      setSideBookState(p, user);

      var favBtn = q("#favBtn");
      if (favBtn) {
        if (p.is_favorited) favBtn.classList.add("liked");
        favBtn.addEventListener("click", function (e) { e.preventDefault(); toggleFav(p.id, favBtn); });
      }

      var bookBtn = q("#bookBtn");
      if (bookBtn) bookBtn.addEventListener("click", function (e) { if (bookBtn.getAttribute("data-role-ok")) doBook(p, e); });
    }

    function doBook(p, e) {
      var btn = e.currentTarget;
      if (btn.disabled) return;
      btn.disabled = true;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending request…';
      var today = new Date().toISOString().slice(0, 10);
      fetch(apiUrl("/bookings/create.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ property_id: p.id, start_date: today, notes: "Requested from website listing" }),
      })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
        .then(function (res) {
          if (res.body.success) {
            btn.innerHTML = '<i class="fas fa-check"></i> Requested';
            btn.classList.add("done");
            toast("Booking request sent! The owner will confirm shortly.", "success");
          } else {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-calendar-check"></i> Request Booking';
            toast(res.body.message || "Could not book this stay.", "error");
          }
        })
        .catch(function () {
          btn.disabled = false;
          btn.innerHTML = '<i class="fas fa-calendar-check"></i> Request Booking';
          toast("Could not book this stay. Please try again.", "error");
        });
    }

    function toggleFav(pid, btn) {
      var user = authUser();
      if (!user) {
        btn.setAttribute("data-modal", "login");
        var ev = new MouseEvent("click", { bubbles: true, cancelable: true });
        btn.dispatchEvent(ev);
        return;
      }
      fetch(apiUrl("/favorites/toggle.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ property_id: pid }),
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.success) {
            btn.classList.toggle("liked", !!d.data.favorited);
            toast(d.data.favorited ? "Saved to your wishlist." : "Removed from your wishlist.", d.data.favorited ? "success" : "info");
          } else {
            toast(d.message || "Could not update wishlist.", "error");
          }
        })
        .catch(function () { toast("Could not update wishlist.", "error"); });
    }

    if (loadBox) {
      loadBox.innerHTML =
        '<div class="rent-shell-skeleton">' +
          '<div class="sk-block sk-tall"></div>' +
          '<div class="sk-block"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span></div>' +
        "</div>";
    }

    fetch(apiUrl("/properties/detail.php?id=" + pid))
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (!res.body.success) { renderPropError(res.body.message || "Property not found."); return; }
        render(res.body.data);
      })
      .catch(function (err) { console.error("[StayRent] Detail error:", err); renderPropError("Property could not be loaded."); });
  }

  /* ════════════════════════ BOOT ════════════════════════ */
  document.addEventListener("DOMContentLoaded", function () {
    initBrowse();
    initProperty();
  });

  /* Expose hooks used by the page (login-return refresh) */
  window.onStayPageLogin = function (user) {
    var wrap = q("#propertyApp");
    if (wrap) {
      var btn = q("#bookBtn");
      if (btn) setSideBookStateFromUser(user, btn);
    }
  };

  function setSideBookStateFromUser(user, btn) {
    if (user) {
      btn.classList.remove("btn-glass");
      btn.classList.add("btn-primary");
      btn.innerHTML = '<i class="fas fa-calendar-check"></i> Request Booking';
      btn.setAttribute("data-role-ok", "1");
      btn.removeAttribute("data-modal");
    }
  }

})();