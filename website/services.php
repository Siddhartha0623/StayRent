<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Services — StayRent</title>
  <meta name="description" content="Book verified home services near you — electrician, plumber, cleaning, AC repair, water supply, TV repair and more. One-tap booking on StayRent.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=6">
  <link rel="stylesheet" href="/assets/css/services.css?v=2">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #0F172A; color: #e2e8f0; overflow-x: hidden; }
    a { text-decoration: none; color: inherit; }
    ul { list-style: none; }
    .navbar { position: fixed; top: 0; left: 0; right: 0; z-index: 1000; height: 76px; display: flex; align-items: center; background: rgba(15,23,42,0.55); backdrop-filter: blur(18px) saturate(150%); -webkit-backdrop-filter: blur(18px) saturate(150%); border-bottom: 1px solid rgba(255,255,255,0.05); }
    .nav-inner { width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 24px; display: flex; align-items: center; justify-content: space-between; }
    .nav-brand { display: flex; align-items: center; gap: 8px; font-size: 1.25rem; font-weight: 700; color: #fff; }
    .nav-icon { color: #4F46E5; font-size: 1.1rem; }
    .brand-accent { color: #4F46E5; }
    .nav-links { display: flex; gap: 32px; }
    .nav-links a { font-size: 0.875rem; font-weight: 500; color: #94a3b8; }
    .nav-links a.active { color: #fff; }
    .nav-actions { display: flex; gap: 12px; }
  </style>
</head>
<body class="svc-page">

<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/" data-home>Home</a></li>
      <li><a href="/" data-rentals>Rentals</a></li>
      <li><a href="#" data-modal="search">Search Properties</a></li>
      <li><a href="/services.php" class="active">Services</a></li>
    </ul>
    <div class="nav-actions">
      <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
      <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
    </div>
  </div>
</nav>

<script>
  (function () {
    var home = window.StayRentRoute ? StayRentRoute.homeHref() : "/";
    var rentals = window.StayRentRoute ? StayRentRoute.rentalsHref() : "/";
    var brand = document.querySelector(".nav-brand");
    var links = document.querySelectorAll("[data-home]");
    var rentalsLinks = document.querySelectorAll("[data-rentals]");
    if (brand) brand.setAttribute("href", home);
    for (var i = 0; i < links.length; i++) links[i].setAttribute("href", home);
    for (var j = 0; j < rentalsLinks.length; j++) {
      if (rentals === null) { rentalsLinks[j].style.display = "none"; }
      else { rentalsLinks[j].setAttribute("href", rentals); }
    }
  })();
</script>

<!-- ─── Hero + location ─── -->
<header class="svc-hero">
  <div class="svc-hero-inner">
    <span class="svc-hero-eyebrow"><i class="fas fa-bolt"></i> URBAN SERVICES, INTEGRATED</span>
    <h1>Home Services,<br><span class="svc-grad">Right At Your Doorstep.</span></h1>
    <p class="svc-hero-sub">Book verified electricians, plumbers, cleaners, AC technicians, water suppliers, TV repair, home cooks and home kitchens near you — sorted by distance, with live booking updates.</p>

    <div class="svc-loc-bar">
      <button type="button" class="svc-loc-detect" id="svcLocDetect"><i class="fas fa-location-crosshairs"></i> Use My Location</button>
      <div class="svc-loc-field">
        <i class="fas fa-map-marker-alt"></i>
        <input type="text" id="svcLocInput" placeholder="Enter area, city or pincode…" autocomplete="off">
      </div>
      <div class="svc-loc-status" id="svcLocStatus">Enter a location or use GPS to find nearby providers</div>
    </div>
  </div>
</header>

<main class="svc-section">
  <!-- Location prompt for logged-in users without a saved location -->
  <div class="svc-loc-prompt" id="svcLocPrompt" style="display:none">
    <p><i class="fas fa-location-dot"></i> We noticed you haven't set your location yet. Set it once to auto-show nearby services every time.</p>
    <button type="button" class="svc-btn svc-btn-book" style="flex:0 0 auto;padding:10px 18px" id="svcLocPromptBtn"><i class="fas fa-location-crosshairs"></i> Set My Location</button>
  </div>

  <!-- Tabs -->
  <div class="svc-tabs">
    <button type="button" class="svc-tab active" data-svc-tab="browse"><i class="fas fa-compass"></i> Browse Services</button>
    <button type="button" class="svc-tab" data-svc-tab="bookings"><i class="fas fa-list-check"></i> My Bookings</button>
    <button type="button" class="svc-tab" data-svc-tab="food"><i class="fas fa-utensils"></i> My Food</button>
  </div>

  <!-- ─── Browse ─── -->
  <div id="svcBrowse">
    <div class="svc-cats" id="svcCats"></div>

    <!-- Food-only filters (shown when Home Cook or Home Kitchen category is selected) -->
    <div class="svc-food-filters" id="svcFoodFilters" style="display:none">
      <div class="svc-food-filter-group">
        <span class="svc-food-filter-label">Kitchen type</span>
        <div class="svc-food-chip-row" id="svcFoodTypeChips">
          <button type="button" class="svc-chip active" data-food-type=""><i class="fas fa-th-large"></i> All</button>
          <button type="button" class="svc-chip" data-food-type="home_cook"><i class="fas fa-house-chimney"></i> Home Cook</button>
          <button type="button" class="svc-chip" data-food-type="home_kitchen"><i class="fas fa-kitchen-set"></i> Home Kitchen</button>
          <button type="button" class="svc-chip" data-food-type="restaurant"><i class="fas fa-utensils"></i> Restaurant</button>
          <button type="button" class="svc-chip" data-food-type="hotel"><i class="fas fa-hotel"></i> Hotel</button>
          <button type="button" class="svc-chip" data-food-type="mess"><i class="fas fa-bowl-rice"></i> Mess / Tiffin</button>
        </div>
      </div>
      <div class="svc-food-filter-group">
        <span class="svc-food-filter-label">Preference</span>
        <div class="svc-food-chip-row" id="svcFoodPrefChips">
          <button type="button" class="svc-chip active" data-food-pref=""><i class="fas fa-th-large"></i> All</button>
          <button type="button" class="svc-chip" data-food-pref="veg"><i class="fas fa-leaf"></i> Veg</button>
          <button type="button" class="svc-chip" data-food-pref="non_veg"><i class="fas fa-drumstick-bite"></i> Non-Veg</button>
          <button type="button" class="svc-chip" data-food-pref="both">Veg &amp; Non-Veg</button>
        </div>
      </div>
    </div>

    <div class="svc-toolbar">
      <div class="svc-search">
        <i class="fas fa-search"></i>
        <input type="text" id="svcSearch" placeholder="Search by business, service or area…">
      </div>
      <select class="svc-select" id="svcSort">
        <option value="distance">Sort: Nearest</option>
        <option value="rating">Sort: Highest Rated</option>
        <option value="price">Sort: Lowest Price</option>
      </select>
      <select class="svc-select" id="svcRadius">
        <option value="5">Within 5 km</option>
        <option value="10" selected>Within 10 km</option>
        <option value="20">Within 20 km</option>
        <option value="50">Within 50 km</option>
      </select>
      <select class="svc-select" id="svcMinRating">
        <option value="0">Any rating</option>
        <option value="4">4★ and above</option>
        <option value="4.5">4.5★ and above</option>
      </select>
      <div class="svc-toggle" id="svcVerifiedTgl">
        <span class="svc-tg-box"><i class="fas fa-check"></i></span>
        <span>Verified only</span>
      </div>
    </div>

    <div id="svcResults"><div class="svc-loading"><div class="svc-spinner"></div> Finding providers near you…</div></div>
  </div>

  <!-- ─── My Bookings ─── -->
  <div id="svcBookings" style="display:none">
    <div id="svcBookingsContent"></div>
  </div>

  <!-- ─── My Food (subscriptions + orders) ─── -->
  <div id="svcFood" style="display:none">
    <div id="svcFoodContent"></div>
  </div>
</main>

<footer style="border-top:1px solid rgba(255,255,255,0.06);margin-top:40px;padding:48px 0 28px">
  <div class="container">
    <div class="footer-bottom" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">
      <span style="color:#64748b;font-size:0.85rem">&copy; 2026 StayRent Technologies. All rights reserved.</span>
      <div class="footer-social" style="display:flex;gap:14px">
        <a href="#" style="color:#64748b"><i class="fab fa-twitter"></i></a>
        <a href="#" style="color:#64748b"><i class="fab fa-instagram"></i></a>
        <a href="#" style="color:#64748b"><i class="fab fa-linkedin-in"></i></a>
      </div>
    </div>
  </div>
</footer>

<div class="modal-overlay" id="modalSearch"></div>

<!-- Login modal (reused by premium.js) -->
<div class="modal-overlay" id="modalLogin">
  <div class="modal-box">
    <button class="modal-close" data-close="modalLogin">&times;</button>
    <div class="modal-header">
      <div class="modal-icon"><i class="fas fa-house-chimney"></i></div>
      <h3>Welcome Back</h3>
      <p>Sign in to book services and track bookings</p>
    </div>
    <form id="formLogin" autocomplete="off">
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" class="form-input" id="loginEmail" placeholder="you@example.com" required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" class="form-input" id="loginPassword" placeholder="Enter your password" required>
      </div>
      <div class="form-error" id="loginError"></div>
      <button type="submit" class="btn-primary btn-full" id="loginBtn">Sign In</button>
    </form>
    <div class="modal-footer-text">
      Don't have an account? <a href="/register.php">Get Started</a>
    </div>
  </div>
</div>

<!-- Provider detail modal -->
<div class="svc-modal" id="svcProviderModal">
  <div class="svc-modal-box wide">
    <div class="svc-modal-head">
      <div class="svc-prov-head" id="svcProviderHead"></div>
      <button type="button" class="svc-modal-close" data-svc-close="svcProviderModal">&times;</button>
    </div>
    <div id="svcProviderBody"></div>
    <div id="svcProviderReviews"></div>
    <div style="display:flex;gap:10px;margin-top:20px">
      <button type="button" class="svc-btn svc-btn-book" id="svcBookFromDetail"><i class="fas fa-calendar-plus"></i> Book Now</button>
      <button type="button" class="svc-btn svc-btn-call" style="flex:0 0 auto;width:auto;padding:11px 16px" id="svcCallProvider"><i class="fas fa-phone"></i> Call</button>
    </div>
  </div>
</div>

<!-- Booking modal -->
<div class="svc-modal" id="svcBookModal">
  <div class="svc-modal-box">
    <div class="svc-modal-head">
      <h3 style="color:#fff;font-weight:700" id="svcBookTitle">Book Service</h3>
      <button type="button" class="svc-modal-close" data-svc-close="svcBookModal">&times;</button>
    </div>
    <form id="svcBookForm">
      <div class="svc-field svc-form-row">
        <div>
          <label>Date</label>
          <input type="date" id="svcBookDate" required>
        </div>
        <div>
          <label>Time</label>
          <select id="svcBookTime" required></select>
        </div>
      </div>
      <div class="svc-field">
        <label>Service Address</label>
        <input type="text" id="svcBookAddress" placeholder="Flat / house no, street, area, city" required>
      </div>
      <div class="svc-field">
        <label>Instructions (optional)</label>
        <textarea id="svcBookNote" placeholder="Tell the provider what needs to be done…"></textarea>
      </div>
      <div class="svc-price-preview">
        <span>Starting price</span><b id="svcBookPrice">₹0</b>
      </div>
      <div class="svc-err" id="svcBookErr"></div>
      <button type="submit" class="svc-btn svc-btn-book" id="svcBookSubmit"><i class="fas fa-paper-plane"></i> Confirm Booking</button>
    </form>
  </div>
</div>

<!-- Food booking modal (subscribe to plan / one-time order) -->
<div class="svc-modal" id="svcFoodModal">
  <div class="svc-modal-box">
    <div class="svc-modal-head">
      <h3 style="color:#fff;font-weight:700" id="svcFoodTitle">Order Food</h3>
      <button type="button" class="svc-modal-close" data-svc-close="svcFoodModal">&times;</button>
    </div>
    <div class="svc-seg" id="svcFoodSeg">
      <button type="button" class="svc-seg-btn" data-svc-food-mode="order"><i class="fas fa-bowl-food"></i> One-time Order</button>
      <button type="button" class="svc-seg-btn active" data-svc-food-mode="subscribe"><i class="fas fa-calendar-week"></i> Subscribe</button>
    </div>
    <form id="svcFoodForm" autocomplete="off">
      <div class="svc-field" id="svcFoodPlanField">
        <label>Meal Plan</label>
        <select id="svcFoodPlan" required></select>
      </div>
      <div class="svc-field svc-form-row" id="svcFoodOrderRow" style="display:none">
        <div>
          <label>Meal</label>
          <select id="svcFoodMeal" required></select>
        </div>
        <div>
          <label>Quantity</label>
          <div class="svc-qty">
            <button type="button" class="svc-qty-btn" data-svc-qty="-1">&minus;</button>
            <input type="number" id="svcFoodQty" value="1" min="1" max="50" readonly>
            <button type="button" class="svc-qty-btn" data-svc-qty="1">+</button>
          </div>
        </div>
      </div>
      <div class="svc-field" id="svcFoodItemField" style="display:none">
        <label>Item (optional)</label>
        <input type="text" id="svcFoodItem" placeholder="e.g. Special thali">
      </div>
      <div class="svc-field svc-form-row">
        <div>
          <label>Date</label>
          <input type="date" id="svcFoodDate" required>
        </div>
        <div id="svcFoodTimeWrap">
          <label>Time (optional)</label>
          <input type="time" id="svcFoodTime">
        </div>
      </div>
      <div class="svc-field">
        <label>Delivery Address</label>
        <input type="text" id="svcFoodAddress" placeholder="Room / flat no, street, area, city" required>
      </div>
      <div class="svc-price-preview">
        <span>Estimated total</span><b id="svcFoodPrice">₹0</b>
      </div>
      <div class="svc-err" id="svcFoodErr"></div>
      <button type="submit" class="svc-btn svc-btn-book" id="svcFoodSubmit"><i class="fas fa-utensils"></i> Confirm</button>
    </form>
  </div>
</div>

<!-- Review modal -->
<div class="svc-modal" id="svcReviewModal">
  <div class="svc-modal-box">
    <div class="svc-modal-head">
      <h3 style="color:#fff;font-weight:700">Rate This Service</h3>
      <button type="button" class="svc-modal-close" data-svc-close="svcReviewModal">&times;</button>
    </div>
    <div class="svc-rating" id="svcRatingStars">
      <i class="fas fa-star" data-v="1"></i>
      <i class="fas fa-star" data-v="2"></i>
      <i class="fas fa-star" data-v="3"></i>
      <i class="fas fa-star" data-v="4"></i>
      <i class="fas fa-star" data-v="5"></i>
    </div>
    <div class="svc-field" style="margin-top:14px">
      <label>Your review</label>
      <textarea id="svcReviewComment" placeholder="How was the service?"></textarea>
    </div>
    <div class="svc-err" id="svcReviewErr"></div>
    <button type="button" class="svc-btn svc-btn-book" id="svcReviewSubmit"><i class="fas fa-star"></i> Submit Review</button>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/route.js?v=1"></script>
<script src="/assets/js/premium.js"></script>
<script src="/assets/js/services.js?v=2"></script>
</body>
</html>
