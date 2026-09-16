<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Dashboard — StayRent</title>
  <meta name="description" content="Track your StayRent property bookings, service requests, food subscriptions and more.">
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/page.css?v=1">
  <link rel="stylesheet" href="/assets/css/dashboard.css?v=3">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background: #0B1020;
      color: #e2e8f0;
      overflow-x: hidden;
    }
    a { text-decoration: none; color: inherit; }
    .stat-sub.hidden { display: none; }
    .sd-empty {
      padding: 18px 20px;
      color: #94a3b8;
      font-size: 0.875rem;
      text-align: center;
    }
    .sd-list { list-style: none; }
    .sd-list li {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 0;
      border-bottom: 1px solid rgba(255,255,255,0.05);
    }
    .sd-list li:last-child { border-bottom: none; }
    .sd-list-ic {
      width: 40px; height: 40px; flex: 0 0 40px;
      display: flex; align-items: center; justify-content: center;
      border-radius: 12px;
      background: rgba(79,70,229,0.12);
      color: #818cf8;
      font-size: 1rem;
    }
    .sd-list-main { flex: 1; min-width: 0; }
    .sd-list-title { font-weight: 600; font-size: 0.9rem; color: #e2e8f0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sd-list-sub { font-size: 0.78rem; color: #64748b; margin-top: 2px; }
    .sd-badge {
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 0.7rem;
      font-weight: 600;
      text-transform: capitalize;
      white-space: nowrap;
      background: rgba(100,116,139,0.15);
      color: #94a3b8;
    }
    .sd-badge.ok { background: rgba(16,185,129,0.15); color: #34d399; }
    .sd-badge.warn { background: rgba(245,158,11,0.15); color: #fbbf24; }
    .sd-badge.info { background: rgba(99,102,241,0.15); color: #a5b4fc; }
    .sd-badge.danger { background: rgba(244,63,94,0.15); color: #fb7185; }
    .sd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 24px; }
    @media (max-width: 900px) { .sd-grid { grid-template-columns: 1fr; } }
    .dash-panel h3 { display: flex; align-items: center; gap: 10px; }
    .fav-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; padding: 6px 0; }
    .fav-tile {
      border: 1px solid rgba(255,255,255,0.07);
      border-radius: 14px;
      overflow: hidden;
      background: rgba(255,255,255,0.03);
      transition: transform 0.2s ease, border-color 0.2s ease;
    }
    .fav-tile:hover { transform: translateY(-2px); border-color: rgba(99,102,241,0.5); }
    .fav-tile-img { height: 110px; background: linear-gradient(135deg, #1e1b4b, #312e81); }
    .fav-tile-img img { width: 100%; height: 100%; object-fit: cover; }
    .fav-tile-body { padding: 12px; }
    .fav-tile-title { font-size: 0.85rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fav-tile-sub { font-size: 0.75rem; color: #64748b; margin-top: 3px; }
    .fav-tile-price { font-size: 0.85rem; font-weight: 700; color: #34d399; margin-top: 6px; }
    .sd-quick { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-top: 24px; }
    .sd-quick a {
      display: flex; align-items: center; gap: 14px;
      padding: 18px 20px;
      border: 1px solid rgba(255,255,255,0.07);
      border-radius: 16px;
      background: rgba(255,255,255,0.03);
      transition: border-color 0.2s ease, transform 0.2s ease;
    }
    .sd-quick a:hover { border-color: rgba(99,102,241,0.5); transform: translateY(-2px); }
    .sd-quick .sq-ic {
      width: 46px; height: 46px; flex: 0 0 46px;
      border-radius: 14px;
      display: flex; align-items: center; justify-content: center;
      font-size: 1.15rem;
      background: rgba(79,70,229,0.14); color: #818cf8;
    }
    .sd-quick .sq-t { font-weight: 600; font-size: 0.92rem; }
    .sd-quick .sq-s { font-size: 0.78rem; color: #64748b; margin-top: 2px; }
  </style>
</head>
<body>

<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/student/dashboard" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/student/dashboard">Home</a></li>
      <li><a href="#" data-modal="search">Search Properties</a></li>
      <li><a href="/services.php">Services</a></li>
    </ul>
    <div class="nav-actions">
      <span class="user-chip"><span class="chip-avatar" id="userChipAvatar"></span><span id="userChipName"></span></span>
      <a href="/profile.php" class="btn-glass btn-sm"><i class="fas fa-user-pen"></i> Profile</a>
      <a href="#" class="btn-primary btn-sm" data-modal="search"><i class="fas fa-search"></i> Find a Home</a>
      <a href="#" class="btn-glass btn-sm" data-logout>Logout</a>
    </div>
  </div>
  <button class="nav-toggle" id="navToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
  <div class="nav-menu-mobile" id="navMenuMobile">
    <a href="/student/dashboard">Home</a>
    <a href="#" data-modal="search">Search Properties</a>
    <a href="/services.php">Services</a>
    <div class="nav-actions-mobile">
      <a href="#" class="btn-glass btn-sm" data-modal="search">Find a Home</a>
      <a href="/profile.php" class="btn-glass btn-sm">Profile</a>
      <a href="#" class="btn-primary btn-sm" data-logout>Logout</a>
    </div>
  </div>
</nav>

<main class="dash-main">
  <div class="dash-shell">
    <div class="dash-head">
      <div class="dash-greet">
        <h1>Welcome back, <span class="dash-name" id="greetName">there</span></h1>
        <p id="greetSub">Here's what's happening with your account today.</p>
      </div>
      <div class="dash-actions">
        <a href="/services.php" class="btn-primary"><i class="fas fa-tools"></i> Book Services</a>
        <a href="#" class="btn-glass" data-modal="search"><i class="fas fa-search"></i> Browse Properties</a>
      </div>
    </div>

    <div class="dash-alert" id="dashAlert"></div>

    <div class="profile-card-host" id="profileCardDash"></div>

    <div class="dash-loading" id="dashLoading">
      <div class="spinner"></div>
      <div>Loading your dashboard...</div>
    </div>

    <div id="dashContent" style="display:none;">
      <div class="dash-stats">
        <div class="stat-card">
          <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
          <div class="stat-label">Property Bookings</div>
          <div class="stat-value" id="statBookings">—</div>
          <div class="stat-sub" id="statSubBookings">All time</div>
        </div>
        <div class="stat-card teal">
          <div class="stat-icon"><i class="fas fa-wrench"></i></div>
          <div class="stat-label">Service Requests</div>
          <div class="stat-value" id="statServiceReq">—</div>
          <div class="stat-sub">All time</div>
        </div>
        <div class="stat-card amber">
          <div class="stat-icon"><i class="fas fa-utensils"></i></div>
          <div class="stat-label">Food Subscriptions</div>
          <div class="stat-value" id="statFoodSub">—</div>
          <div class="stat-sub" id="statSubFood"></div>
        </div>
        <div class="stat-card violet">
          <div class="stat-icon"><i class="fas fa-bowl-food"></i></div>
          <div class="stat-label">Food Orders</div>
          <div class="stat-value" id="statFoodOrders">—</div>
          <div class="stat-sub">All time</div>
        </div>
        <div class="stat-card rose">
          <div class="stat-icon"><i class="fas fa-heart"></i></div>
          <div class="stat-label">Saved Homes</div>
          <div class="stat-value" id="statFav">—</div>
          <div class="stat-sub">Favourites</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon"><i class="fas fa-bell"></i></div>
          <div class="stat-label">Unread Alerts</div>
          <div class="stat-value" id="statNotif">—</div>
          <div class="stat-sub">Notifications</div>
        </div>
      </div>

      <div class="sd-quick">
        <a href="#" data-modal="search">
          <span class="sq-ic"><i class="fas fa-house-chimney"></i></span>
          <span><span class="sq-t">Find a Home</span><br><span class="sq-s">Browse verified properties near you</span></span>
        </a>
        <a href="/services.php">
          <span class="sq-ic"><i class="fas fa-tools"></i></span>
          <span><span class="sq-t">Book Services</span><br><span class="sq-s">Electrician, plumber, cleaning &amp; more</span></span>
        </a>
        <a href="/services.php?tab=food">
          <span class="sq-ic"><i class="fas fa-utensils"></i></span>
          <span><span class="sq-t">Order Food</span><br><span class="sq-s">Subscriptions &amp; on-demand meals</span></span>
        </a>
        <a href="/profile.php">
          <span class="sq-ic"><i class="fas fa-user-pen"></i></span>
          <span><span class="sq-t">Edit Profile</span><br><span class="sq-s">Update details, photo &amp; preferences</span></span>
        </a>
      </div>

      <div class="sd-grid">
        <div class="dash-panel" id="bookingsPanel">
          <h3><i class="fas fa-calendar-alt"></i> Recent Bookings</h3>
          <ul class="sd-list" id="bookingsList"></ul>
          <a href="/services.php" class="btn-glass btn-sm" style="margin-top:12px;display:inline-flex;"><i class="fas fa-arrow-right"></i> Explore properties</a>
        </div>

        <div class="dash-panel" id="servicePanel">
          <h3><i class="fas fa-wrench"></i> Service Requests</h3>
          <ul class="sd-list" id="serviceList"></ul>
          <a href="/services.php" class="btn-glass btn-sm" style="margin-top:12px;display:inline-flex;"><i class="fas fa-tools"></i> Request a service</a>
        </div>

        <div class="dash-panel" id="foodPanel">
          <h3><i class="fas fa-utensils"></i> My Food</h3>
          <ul class="sd-list" id="foodList"></ul>
          <a href="/services.php?tab=food" class="btn-glass btn-sm" style="margin-top:12px;display:inline-flex;"><i class="fas fa-bowl-food"></i> Order food</a>
        </div>

        <div class="dash-panel" id="favPanel">
          <h3><i class="fas fa-heart"></i> Saved Homes</h3>
          <div class="fav-tiles" id="favTiles"></div>
          <a href="#" class="btn-glass btn-sm" data-modal="search" style="margin-top:12px;display:inline-flex;"><i class="fas fa-search"></i> Discover more</a>
        </div>
      </div>

      <div class="dash-grid" style="margin-top:24px;">
        <div class="dash-panel" id="notifPanel">
          <h3><i class="fas fa-bell"></i> Notifications</h3>
          <ul class="sd-list" id="notifList"></ul>
        </div>
      </div>
    </div>
  </div>
</main>

<div class="modal-overlay" id="modalSearch"></div>

<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/page.js?v=1"></script>
<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/route.js?v=1"></script>
<script src="/assets/js/premium.js?v=3"></script>
<script src="/assets/js/profile-card.js?v=1"></script>
<script src="/assets/js/student-dashboard.js?v=1"></script>
</body>
</html>
