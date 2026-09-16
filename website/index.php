<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StayRent — Find Your Perfect Stay Near Campus</title>
  <meta name="description" content="StayRent helps students find verified PGs, hostels, and apartments near their college. Safe, affordable, broker-free.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <style>
    /* Critical inline styles - guarantees base look even if external CSS fails */
    html { scroll-behavior: smooth; }
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      overflow-x: hidden;
    }
    :root:not([data-theme="dark"]) body { background: #F7F8FB; color: #1E293B; }
    a { text-decoration: none; color: inherit; }
    ul { list-style: none; }
    .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
    .section { padding: 96px 0; }

    /* Nav - floating glass pill over hero, solid after scroll */
    .navbar {
      position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
      height: var(--nav-h, 76px); display: flex; align-items: center;
      transition: background 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease, top 0.3s ease;
    }
    .navbar.hero-nav {
      top: 18px; left: 50%; right: auto; transform: translateX(-50%);
      width: calc(100% - 48px); max-width: 1180px; height: 64px;
      border-radius: 999px;
      background: rgba(9,12,24,0.34);
      border: 1px solid rgba(255,255,255,0.22);
      box-shadow: 0 14px 40px -20px rgba(2,6,23,0.5);
      backdrop-filter: blur(18px) saturate(160%);
      -webkit-backdrop-filter: blur(18px) saturate(160%);
    }
    .navbar.hero-nav.scrolled {
      top: 12px;
      background: rgba(13,17,30,0.84);
      border-color: rgba(255,255,255,0.1);
      box-shadow: 0 18px 44px -22px rgba(2,6,23,0.55);
    }
    :root:not([data-theme="dark"]) .navbar.hero-nav.scrolled {
      background: rgba(255,255,255,0.94);
      border-color: rgba(15,23,42,0.08);
    }
    .nav-inner {
      width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 24px;
      display: flex; align-items: center; justify-content: space-between;
    }
    .nav-brand { display: flex; align-items: center; gap: 9px; font-size: 1.25rem; font-weight: 700; color: #fff; text-shadow: 0 1px 8px rgba(2,6,23,0.35); }
    .nav-icon { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: linear-gradient(135deg,#4F46E5,#7C3AED); color: #fff; font-size: 0.95rem; box-shadow: 0 6px 16px -6px rgba(79,70,229,0.65); }
    .brand-accent { color: #A5B4FC; }
    .nav-links { display: flex; gap: 30px; }
    .nav-links a { font-size: 0.875rem; font-weight: 500; color: rgba(255,255,255,0.85); text-shadow: 0 1px 6px rgba(2,6,23,0.4); }
    .nav-links a:hover, .nav-links a.active { color: #fff; }
    .nav-actions { display: flex; gap: 12px; }
    .nav-actions-wrap { display: flex; align-items: center; gap: 12px; }

    /* Hero - real photographic backdrop */
    .hero-photo { position: relative; height: clamp(620px, 70vh, 680px); border-radius: 0 0 40px 40px; overflow: hidden; display: flex; align-items: center; }
    .hero-photo-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center 38%; filter: brightness(1.04) saturate(1.06); }
    .hero-photo-scrim { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(2,6,23,0.34) 0%, rgba(2,6,23,0.08) 26%, rgba(2,6,23,0.10) 58%, rgba(2,6,23,0.42) 100%); }
    .hero-inner { position: relative; z-index: 2; width: 100%; max-width: 1280px; margin: 0 auto; padding: 132px 40px 60px; color: #fff; }
    .hero-title { font-size: clamp(2.5rem, 5.6vw, 4.25rem); font-weight: 800; line-height: 1.06; letter-spacing: -0.03em; color: #fff; margin-bottom: 18px; text-shadow: 0 2px 30px rgba(2,6,23,0.45); }
    .hero-accent { background: linear-gradient(90deg, #C7D2FE 0%, #A5B4FC 100%); -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent; }
    .hero-sub { font-size: clamp(1rem, 1.6vw, 1.2rem); color: rgba(255,255,255,0.92); max-width: 600px; margin-bottom: 30px; line-height: 1.55; text-shadow: 0 1px 12px rgba(2,6,23,0.5); }
    .hero-search { display: flex; align-items: center; background: #fff; border-radius: 34px; padding: 8px 8px 8px 26px; height: 64px; max-width: 680px; box-shadow: 0 26px 60px -24px rgba(2,6,23,0.55); }
    .hero-search-icon { color: #64748B; font-size: 1rem; margin-right: 14px; }
    .hero-search input { flex: 1; border: none; outline: none; font: inherit; font-size: 1.05rem; color: #0F172A; background: transparent; padding: 12px 0; min-width: 0; }
    .hero-search input::placeholder { color: #94A3B8; }
    .hero-search-btn { display: inline-flex; align-items: center; justify-content: center; width: 48px; height: 48px; border: none; border-radius: 999px; background: linear-gradient(135deg,#4F46E5,#7C3AED); color: #fff; font-size: 1.05rem; cursor: pointer; box-shadow: 0 10px 24px -8px rgba(79,70,229,0.6); transition: filter .2s ease, transform .2s ease; }
    .hero-search-btn:hover { filter: brightness(1.08); transform: translateY(-1px); }
    .hero-cta { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-top: 22px; }
    .hero-btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; height: 52px; padding: 0 28px; border-radius: 14px; font-family: inherit; font-size: 1rem; font-weight: 600; line-height: 1; cursor: pointer; transition: transform .2s ease, box-shadow .2s ease, filter .2s ease; }
    .hero-btn-search { background: linear-gradient(135deg,#4F46E5,#7C3AED); color: #fff; border: none; box-shadow: 0 16px 40px -14px rgba(79,70,229,0.75); }
    .hero-btn-search:hover { transform: translateY(-2px); filter: brightness(1.07); box-shadow: 0 22px 48px -16px rgba(79,70,229,0.8); }
    .hero-btn-owner { background: #fff; color: #0F172A; border: 1px solid rgba(255,255,255,0.85); box-shadow: 0 16px 40px -18px rgba(2,6,23,0.55); }
    .hero-btn-owner:hover { transform: translateY(-2px); box-shadow: 0 20px 44px -18px rgba(2,6,23,0.6); }
    .hero-btn-owner i { color: #4F46E5; }
    .hero-cta-note { margin-top: 14px; color: rgba(255,255,255,0.9); font-size: 0.85rem; display: flex; align-items: center; gap: 8px; text-shadow: 0 1px 8px rgba(2,6,23,0.5); }
    .hero-cta-note i { color: #A5B4FC; }
    .hero-stats-line { margin-top: 34px; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 40px; }
    .stat-item { display: flex; align-items: center; gap: 11px; color: #fff; font-size: 1rem; line-height: 1.25; text-shadow: 0 1px 8px rgba(2,6,23,0.5); }
    .stat-item strong { font-weight: 700; }
    .stat-ic { width: 36px; height: 36px; flex: none; display: inline-flex; align-items: center; justify-content: center; border-radius: 11px; background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.24); color: #fff; font-size: 0.85rem; backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); }
    .stat-l { display: block; font-size: 0.78rem; color: rgba(255,255,255,0.82); letter-spacing: 0.02em; }
    @media (max-width: 640px) {
      .navbar.hero-nav { top: 10px; width: calc(100% - 20px); height: 60px; border-radius: 18px; }
      .navbar.hero-nav.scrolled { top: 8px; }
      .hero-photo { height: auto; min-height: 0; }
      .hero-inner { padding: 118px 20px 42px; }
      .hero-stats-line { gap: 12px 22px; }
      .stat-item { font-size: 0.9rem; }
      .stat-ic { width: 32px; height: 32px; }
      .hero-search { border-radius: 28px; height: 58px; padding-left: 20px; }
      .hero-search input { font-size: 1rem; padding: 11px 0; }
      .hero-search-btn { width: 46px; height: 46px; }
      .hero-cta { flex-direction: column; align-items: stretch; }
      .hero-btn { width: 100%; }
      .hero-cta-note { justify-content: center; text-align: center; font-size: 0.78rem; }
      .stat-l { font-size: 0.72rem; }
    }
  </style>
</head>
<body>

<nav class="navbar hero-nav" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="#home" class="active">Home</a></li>
      <li><a href="#features">Features</a></li>
      <li><a href="/browse.php">Properties</a></li>
      <li><a href="/services.php">Services</a></li>
      <li><a href="#how-it-works">How It Works</a></li>
      <li><a href="#reviews">Reviews</a></li>
      <li><a href="#about">About</a></li>
      <li><a href="#contact">Contact</a></li>
    </ul>
    <div class="nav-actions-wrap">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle dark mode" title="Toggle dark mode">
        <i class="fas fa-sun icon-sun"></i>
        <i class="fas fa-moon icon-moon"></i>
      </button>
      <div class="nav-actions">
        <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
        <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
      </div>
    </div>
    <button class="nav-toggle" id="navToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
  </div>
  <div class="nav-menu-mobile" id="navMenuMobile">
    <a href="#home" class="active">Home</a>
    <a href="#features">Features</a>
    <a href="/browse.php">Properties</a>
    <a href="/services.php">Services</a>
    <a href="#how-it-works">How It Works</a>
    <a href="#reviews">Reviews</a>
    <a href="#about">About</a>
    <a href="#contact">Contact</a>
    <div class="nav-actions-mobile">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle dark mode" title="Toggle dark mode">
        <i class="fas fa-sun icon-sun"></i>
        <i class="fas fa-moon icon-moon"></i>
      </button>
      <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
      <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
    </div>
  </div>
</nav>

<div class="profile-card-host" id="profileCardHome"></div>

<section class="hero-photo" id="home">
  <img class="hero-photo-img" src="/api/uploads/properties/showcase_metronest.jpg"
       alt="Bright student apartment bedroom in Pune, listed on StayRent"
       fetchpriority="high">
  <div class="hero-photo-scrim"></div>
  <div class="hero-inner">
    <h1 class="hero-title">Find your <span class="hero-accent">perfect</span><br>place to call home.</h1>
    <p class="hero-sub">Discover verified rooms, PGs, hostels and apartments near your college.</p>
    <form class="hero-search" id="heroSearch" action="/browse.php" method="GET" role="search">
      <i class="fas fa-search hero-search-icon" aria-hidden="true"></i>
      <input type="search" name="q" placeholder="Search by city, university or property" aria-label="Search properties" autocomplete="off">
      <button type="submit" class="hero-search-btn" aria-label="Search properties"><i class="fas fa-arrow-right"></i></button>
    </form>
    <div class="hero-cta">
      <button type="submit" form="heroSearch" class="hero-btn hero-btn-search" aria-label="Search properties"><i class="fas fa-search" aria-hidden="true"></i> Search Properties</button>
      <a href="/register.php?role=owner" class="hero-btn hero-btn-owner" id="ctaListProperty" aria-label="List your property as an owner"><i class="fas fa-building" aria-hidden="true"></i> List Your Property</a>
    </div>
    <p class="hero-cta-note"><i class="fas fa-shield-halved" aria-hidden="true"></i> For property owners — zero brokerage, students reach you directly.</p>
    <div class="hero-stats-line">
      <div class="stat-item">
        <span class="stat-ic"><i class="fas fa-building"></i></span>
        <span><strong id="liveListings">&mdash;</strong> <span class="stat-l">Verified Listings</span></span>
      </div>
      <div class="stat-item">
        <span class="stat-ic"><i class="fas fa-tag"></i></span>
        <span><strong>&#x20B9;0</strong> <span class="stat-l">Brokerage</span></span>
      </div>
      <div class="stat-item">
        <span class="stat-ic"><i class="fas fa-comments"></i></span>
        <span><strong>Direct</strong> <span class="stat-l">Owner Chat</span></span>
      </div>
      <div class="stat-item">
        <span class="stat-ic"><i class="fas fa-map-pin"></i></span>
        <span><strong id="liveCities">&mdash;</strong> <span class="stat-l">Cities Served</span></span>
      </div>
    </div>
  </div>
</section>

<section class="section rentals" id="properties">
  <div class="container">
    <div class="sec-head sec-head-row">
      <div>
        <span class="sec-badge">Live Rentals</span>
        <h2>Student accommodation students love</h2>
        <p>Real listings from real owners — filter by city and explore.</p>
      </div>
      <a href="/browse.php" class="btn-primary btn-lg">Explore All <i class="fas fa-arrow-right"></i></a>
    </div>
    <div class="city-pills" role="tablist" aria-label="Filter properties by city">
      <button type="button" class="pill active" data-city="" role="tab" aria-selected="true">All Cities</button>
      <button type="button" class="pill" data-city="Bengaluru" role="tab" aria-selected="false">Bengaluru</button>
      <button type="button" class="pill" data-city="Kolkata" role="tab" aria-selected="false">Kolkata</button>
      <button type="button" class="pill" data-city="Pune" role="tab" aria-selected="false">Pune</button>
      <button type="button" class="pill" data-city="Barasat" role="tab" aria-selected="false">Barasat</button>
    </div>
    <div class="property-grid" id="propertyGrid" aria-live="polite">
      <div class="m-card sk-card"><div class="m-media"></div><div class="m-body"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span></div></div>
      <div class="m-card sk-card"><div class="m-media"></div><div class="m-body"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span></div></div>
      <div class="m-card sk-card"><div class="m-media"></div><div class="m-body"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span></div></div>
    </div>
    <div class="grid-empty" id="gridEmpty" style="display:none;">
      <i class="fas fa-box-open"></i>
      <p>No properties found in this city yet. Try exploring all cities.</p>
    </div>
  </div>
</section>

<section class="trusted section">
  <div class="trusted-inner">
    <p class="trusted-label">Trusted by students at</p>
    <div class="trusted-logos">
      <div class="trusted-track">
        <div class="trusted-group">
          <span>IIT Delhi</span><span>DU</span><span>RVCE</span><span>Pune Uni</span><span>VIT</span>
          <span>NIT</span><span>BITS</span><span>Christ</span><span>SRM</span><span>LPU</span>
          <span>IIT Delhi</span><span>DU</span><span>RVCE</span><span>Pune Uni</span><span>VIT</span>
          <span>NIT</span><span>BITS</span><span>Christ</span><span>SRM</span><span>LPU</span>
        </div>
        <div class="trusted-group" aria-hidden="true">
          <span>IIT Delhi</span><span>DU</span><span>RVCE</span><span>Pune Uni</span><span>VIT</span>
          <span>NIT</span><span>BITS</span><span>Christ</span><span>SRM</span><span>LPU</span>
          <span>IIT Delhi</span><span>DU</span><span>RVCE</span><span>Pune Uni</span><span>VIT</span>
          <span>NIT</span><span>BITS</span><span>Christ</span><span>SRM</span><span>LPU</span>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section" id="features">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Why Students Stay</span>
      <h2>Everything you need, nothing you don't</h2>
      <p>Search, compare, and book - all in one place. No brokers, no hassle.</p>
    </div>
    <div class="features-grid">
      <div class="f-card">
        <div class="f-icon" style="background:rgba(79,70,229,0.12);color:#4F46E5"><i class="fas fa-search"></i></div>
        <h3>Smart Search</h3>
        <p>Find rooms near your college with intelligent filters. Price, type, amenities, distance.</p>
      </div>
      <div class="f-card">
        <div class="f-icon" style="background:rgba(45,212,191,0.12);color:#2DD4BF"><i class="fas fa-shield-halved"></i></div>
        <h3>Safe and Verified</h3>
        <p>Every property and owner is verified. Browse with complete confidence.</p>
      </div>
      <div class="f-card">
        <div class="f-icon" style="background:rgba(255,107,107,0.12);color:#FF6B6B"><i class="fas fa-bolt"></i></div>
        <h3>Instant Booking</h3>
        <p>Book in minutes. Transparent pricing, digital agreements, no hidden fees.</p>
      </div>
      <div class="f-card">
        <div class="f-icon" style="background:rgba(255,176,32,0.12);color:#FFB020"><i class="fas fa-phone"></i></div>
        <h3>Friendly Support</h3>
        <p>Real support for booking help, agreements, and listing questions.</p>
      </div>
    </div>
  </div>
</section>

<section class="section" id="how-it-works">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Simple Process</span>
      <h2>How It Works</h2>
      <p>Four steps to your perfect home. No middlemen, no paperwork.</p>
    </div>
    <div class="steps-grid">
      <div class="step"><div class="step-num">01</div><div class="step-icon" style="background:rgba(79,70,229,0.12);color:#4F46E5"><i class="fas fa-search"></i></div><h3>Search</h3><p>Browse verified properties near your college.</p></div>
      <div class="step"><div class="step-num">02</div><div class="step-icon" style="background:rgba(45,212,191,0.12);color:#2DD4BF"><i class="fas fa-comment"></i></div><h3>Connect</h3><p>Chat with owners directly. No third-party interference.</p></div>
      <div class="step"><div class="step-num">03</div><div class="step-icon" style="background:rgba(255,107,107,0.12);color:#FF6B6B"><i class="fas fa-file-signature"></i></div><h3>Book</h3><p>Secure your stay with a digital agreement in minutes.</p></div>
      <div class="step"><div class="step-num">04</div><div class="step-icon" style="background:rgba(255,176,32,0.12);color:#FFB020"><i class="fas fa-box-open"></i></div><h3>Move In</h3><p>Confirm and start your new chapter. Zero brokerage.</p></div>
    </div>
  </div>
</section>

<section class="section" id="safety">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Safety First</span>
      <h2>Built on Trust</h2>
      <p>Every listing, owner, and interaction is verified and secured.</p>
    </div>
    <div class="safety-grid">
      <div class="s-card"><div class="s-icon"><i class="fas fa-id-card"></i></div><h3>Verified Owners</h3><p>Identity and document verification for every owner.</p></div>
      <div class="s-card"><div class="s-icon"><i class="fas fa-clipboard-check"></i></div><h3>Property Verification</h3><p>On-ground team verifies every listing before publishing.</p></div>
      <div class="s-card"><div class="s-icon"><i class="fas fa-lock"></i></div><h3>Secure Payments</h3><p>Transactions are encrypted and processed through trusted gateways.</p></div>
      <div class="s-card"><div class="s-icon"><i class="fas fa-headset"></i></div><h3>Responsive Support</h3><p>Quick help with booking and your stay, whenever you need it.</p></div>
    </div>
  </div>
</section>

<section class="section" id="why">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">The StayRent Standard</span>
      <h2>Move in with confidence</h2>
      <p>Every listing, owner, and interaction is vetted — the way renting should be.</p>
    </div>
    <div class="reviews-wrap" id="reviews">
      <div class="reviews-grid">
      <div class="r-card"><div class="r-stars"><i class="fas fa-shield-halved"></i></div><p>Every owner is identity-checked and every listing is verified on-ground before it goes live.</p><div class="r-auth"><div class="r-avatar" style="background:#4F46E5"><i class="fas fa-id-card"></i></div><div><strong>Vetted Owners</strong><span>Identity + document checks</span></div></div></div>
      <div class="r-card"><div class="r-stars"><i class="fas fa-money-bill-wave"></i></div><p>No brokerage, no hidden fees. The price you see is the price you pay — always.</p><div class="r-auth"><div class="r-avatar" style="background:#FF6B6B"><i class="fas fa-tag"></i></div><div><strong>Transparent Pricing</strong><span>Zero hidden charges</span></div></div></div>
      <div class="r-card"><div class="r-stars"><i class="fas fa-headset"></i></div><p>Chat directly with owners, and our support team is here whenever you need us.</p><div class="r-auth"><div class="r-avatar" style="background:#2DD4BF"><i class="fas fa-comment"></i></div><div><strong>Student-First Support</strong><span>Fast, helpful support</span></div></div></div>
      </div>
    </div>
  </div>
</section>

<!-- ABOUT STAYRENT -->
<section class="section" id="about">
  <div class="container">
    <div class="about-layout">
      <div class="about-left">
        <span class="sec-badge">About Us</span>
        <h2 class="about-title">India's Trusted Rental Platform for Students &amp; Young Professionals</h2>
        <p class="about-text">StayRent is a student-first rental platform designed to make finding safe, affordable, and verified accommodation effortless. Whether you need a PG, hostel room, shared apartment, or a full flat near your college or workplace, StayRent connects you directly with verified owners — no brokers, no hidden fees.</p>
        <p class="about-text">We believe every student deserves a home they can trust. That's why every property on StayRent goes through a rigorous verification process, and every owner is identity-checked before listing. Our transparent pricing model ensures you always know what you're paying for, with no brokerage on listings.</p>
        <div class="about-highlights">
          <div class="about-hl"><i class="fas fa-shield-halved"></i> Verified Properties</div>
          <div class="about-hl"><i class="fas fa-money-bill-wave"></i> Zero Brokerage</div>
          <div class="about-hl"><i class="fas fa-lock"></i> Secure Payments</div>
          <div class="about-hl"><i class="fas fa-headset"></i> Responsive Support</div>
        </div>
        <div class="about-btns">
          <a href="/pages/about.php" class="btn-primary btn-lg"><i class="fas fa-arrow-right"></i> Learn More</a>
        </div>
      </div>
      <div class="about-right">
        <div class="about-stat-grid">
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(79,70,229,0.12);color:#4F46E5"><i class="fas fa-building"></i></div>
            <div class="about-stat-num" id="aboutListings">&mdash;</div>
            <div class="about-stat-lbl">Live Verified Listings</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(45,212,191,0.12);color:#2DD4BF"><i class="fas fa-city"></i></div>
            <div class="about-stat-num" id="aboutCities">&mdash;</div>
            <div class="about-stat-lbl">Cities Served</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(255,176,32,0.12);color:#FFB020"><i class="fas fa-handshake"></i></div>
            <div class="about-stat-num">&#x20B9;0</div>
            <div class="about-stat-lbl">Brokerage, Always</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(255,107,107,0.12);color:#FF6B6B"><i class="fas fa-headset"></i></div>
            <div class="about-stat-num">Direct</div>
            <div class="about-stat-lbl">Owner Chat</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- CONTACT US -->
<section class="section" id="contact">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Get in Touch</span>
      <h2>Contact Us</h2>
      <p>Have a question or need help finding your next home? We're here to help.</p>
    </div>
    <div class="contact-layout">
      <div class="contact-info-col">
        <div class="contact-info-card">
          <div class="contact-info-icon"><i class="fas fa-envelope"></i></div>
          <h4>Email Us</h4>
          <p id="contactInfoEmail">support@stayrent.com</p>
          <a href="mailto:support@stayrent.com" class="contact-quick-link"><i class="fas fa-paper-plane"></i> Send Email</a>
        </div>
        <div class="contact-info-card">
          <div class="contact-info-icon"><i class="fas fa-phone-alt"></i></div>
          <h4>Call Us</h4>
          <p id="contactInfoPhone">+91-9999999999</p>
          <a href="tel:+919999999999" class="contact-quick-link"><i class="fas fa-phone"></i> Call Now</a>
        </div>
        <div class="contact-info-card">
          <div class="contact-info-icon"><i class="fas fa-map-marker-alt"></i></div>
          <h4>Visit Us</h4>
          <p>StayRent Technologies Pvt. Ltd.</p>
          <p>Koramangala, Bangalore 560034, India</p>
        </div>
        <div class="contact-info-card">
          <div class="contact-info-icon"><i class="fas fa-clock"></i></div>
          <h4>Support Availability</h4>
          <p>Mon - Fri: 9 AM - 7 PM</p>
          <p>Sat: 10 AM - 5 PM</p>
          <p style="color:#2DD4BF;font-weight:600;">Emergency Helpline</p>
        </div>
        <div class="contact-social-row" id="contactSocialLinks"></div>
      </div>
      <div class="contact-form-col">
        <div class="contact-form-card">
          <h3><i class="fas fa-headset" style="color:#818CF8"></i> Send Us a Message</h3>
          <form id="contactHomeForm" autocomplete="off">
            <div class="contact-form-row">
              <div class="form-group">
                <label for="contactName">Full Name *</label>
                <input type="text" id="contactName" class="form-input" placeholder="Your full name" required minlength="2">
              </div>
              <div class="form-group">
                <label for="contactEmail">Email Address *</label>
                <input type="email" id="contactEmail" class="form-input" placeholder="you@example.com" required>
              </div>
            </div>
            <div class="contact-form-row">
              <div class="form-group">
                <label for="contactPhone">Phone (Optional)</label>
                <input type="tel" id="contactPhone" class="form-input" placeholder="+91 98765 43210">
              </div>
              <div class="form-group">
                <label for="contactSubject">Subject *</label>
                <select id="contactSubject" class="form-input cdHP-sr" style="display:none!important" tabindex="-1" aria-hidden="true" disabled required>
                  <option value="">Select a subject</option>
                  <option value="general">General Inquiry</option>
                  <option value="support">Technical Support</option>
                  <option value="billing">Billing Question</option>
                  <option value="partnership">Partnership</option>
                  <option value="feedback">Feedback</option>
                  <option value="report">Report an Issue</option>
                </select>
                <input type="hidden" id="contactSubjectHidden" name="subject">
                <div class="cdHP" id="contactSubjectSelect">
                  <button type="button" class="cdHP-trigger" id="contactSubjectTrigger" aria-haspopup="listbox" aria-expanded="false" aria-label="Subject">
                    <span class="cdHP-trigger-text">Select a subject</span>
                    <i class="fas fa-chevron-down cdHP-chevron" aria-hidden="true"></i>
                  </button>
                  <div class="cdHP-options" id="contactSubjectOptions" role="listbox" aria-label="Subject">
                    <div class="cdHP-list">
                      <button type="button" class="cdHP-option sel" role="option" aria-selected="true" data-value=""><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Select a subject</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="general"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>General Inquiry</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="support"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Technical Support</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="billing"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Billing Question</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="partnership"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Partnership</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="feedback"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Feedback</button>
                      <button type="button" class="cdHP-option" role="option" aria-selected="false" data-value="report"><i class="fas fa-check cdHP-check" aria-hidden="true"></i>Report an Issue</button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="form-group">
              <label for="contactMessage">Your Message *</label>
              <textarea id="contactMessage" class="form-input contact-textarea" placeholder="Tell us how we can help..." required minlength="10" rows="5"></textarea>
            </div>
            <div class="form-error" id="contactFormError"></div>
            <button type="submit" class="btn-primary btn-full" id="contactSubmitBtn">
              <i class="fas fa-paper-plane"></i> Send Message
            </button>
          </form>
          <div class="contact-form-success" id="contactFormSuccess" style="display:none;">
            <i class="fas fa-check-circle"></i>
            <h4>Message Sent!</h4>
            <p>Thank you for reaching out. We'll get back to you within 24 hours.</p>
            <button type="button" class="btn-glass" id="contactSendAnother">Send Another Message</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <h3><i class="fas fa-house-chimney" style="color:#4F46E5"></i> Stay<span style="color:#4F46E5">Rent</span></h3>
        <p>India's most trusted rental platform for students. Verified properties, zero brokerage.</p>
      </div>
      <div class="footer-col"><h4>Product</h4><ul><li><a href="#" data-modal="search">Search</a></li><li><a href="#features">Features</a></li><li><a href="#about">About</a></li><li><a href="#contact">Contact Us</a></li></ul></div>
      <div class="footer-col"><h4>Company</h4><ul><li><a href="/pages/about.php">About</a></li><li><a href="/pages/about.php">Blog</a></li><li><a href="/pages/contact.php">Careers</a></li><li><a href="/pages/contact.php">Contact</a></li></ul></div>
      <div class="footer-col"><h4>Legal</h4><ul><li><a href="/pages/privacy.php">Privacy</a></li><li><a href="/pages/terms.php">Terms</a></li><li><a href="/pages/contact.php">Refund</a></li><li><a href="/pages/privacy.php">Cookie Policy</a></li></ul></div>
    </div>
    <div class="footer-bottom">
      <span>&copy; 2026 StayRent Technologies. All rights reserved.</span>
      <div class="footer-social" id="footerSocial"></div>
    </div>
  </div>
</footer>

<div class="modal-overlay" id="modalLogin">
  <div class="modal-box">
    <button class="modal-close" data-close="modalLogin">&times;</button>
    <div class="modal-header">
      <div class="modal-icon"><i class="fas fa-house-chimney"></i></div>
      <h3>Welcome Back</h3>
      <p>Sign in to your StayRent account</p>
    </div>
    <form id="formLogin" autocomplete="off">
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" class="form-input" id="loginEmail" placeholder="you@college.edu" required>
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

<div class="modal-overlay" id="modalSearch"></div>

<div class="modal-overlay" id="modalListProperty">
  <div class="modal-box modal-box-wide">
    <button class="modal-close" data-close="modalListProperty">&times;</button>
    <div class="modal-header">
      <div class="modal-icon"><i class="fas fa-building"></i></div>
      <h3>List Your Property</h3>
      <p>Sign in as a property owner to list your property and reach students near you.</p>
    </div>
    <div id="listPropertyContent">
      <p style="color:#64748b;text-align:center;margin:18px 0 4px;font-size:0.85rem;">Owners keep full control — zero brokerage, direct chat, digital agreements.</p>
      <button class="btn-primary btn-full" data-modal="login" data-login-context="owner" style="margin-top:14px;"><i class="fas fa-sign-in-alt" style="margin-right:8px;"></i>Owner Sign In</button>
      <p style="color:#64748b;text-align:center;margin:16px 0 0;font-size:0.85rem;">Don't have an owner account? <a href="/register.php?role=owner" data-switch="register" data-role="owner" style="color:#818CF8;">Register as Owner</a></p>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/route.js?v=1"></script>
<script src="/assets/js/premium.js?v=4"></script>
<script src="/assets/js/profile-card.js?v=1"></script>
<script src="/assets/js/social-links.js?v=2"></script>
<script src="/assets/js/contact-form.js?v=1"></script>
  <script>
  (function () {
    function q(s, p) { return (p || document).querySelector(s); }
    var select = q("#contactSubject");
    var hidden = q("#contactSubjectHidden");
    var root = q("#contactSubjectSelect");
    var trigger = q("#contactSubjectTrigger");
    var box = q("#contactSubjectOptions");
    var tText = trigger ? q(".cdHP-trigger-text", trigger) : null;
    var options = box ? Array.prototype.slice.call(box.querySelectorAll(".cdHP-option")) : [];
    var selIndex = 0;
    if (!select || !root || !trigger || !box || !tText || !options.length) return;

    function sync() {
      var v = select.value;
      if (hidden) hidden.value = v;
      var changed = false;
      for (var i = 0; i < options.length; i++) {
        var on = options[i].getAttribute("data-value") === v;
        if (on) { selIndex = i; tText.textContent = options[i].textContent; changed = true; }
        options[i].classList.toggle("sel", on);
        options[i].setAttribute("aria-selected", on ? "true" : "false");
        var c = q(".cdHP-check", options[i]);
        if (c) c.style.visibility = on ? "visible" : "hidden";
      }
      if (!changed) { tText.textContent = options[0].textContent; selIndex = 0; }
      trigger.setAttribute("aria-invalid", v ? "false" : "true");
      root.classList.toggle("error", !v);
    }
    function open() {
      box.classList.add("open");
      root.classList.add("open");
      trigger.setAttribute("aria-expanded", "true");
      options.forEach(function (o) { o.classList.remove("hover"); });
      options[selIndex].classList.add("hover");
      try { options[selIndex].scrollIntoView({ block: "nearest" }); } catch (e) {}
    }
    function close() {
      box.classList.remove("open");
      root.classList.remove("open");
      trigger.setAttribute("aria-expanded", "false");
    }
    function toggle() { if (root.classList.contains("open")) close(); else open(); }
    function pick(opt, refocus) {
      select.disabled = false;
      select.value = opt.getAttribute("data-value");
      select.disabled = true;
      sync();
      close();
      if (refocus === false) return;
      select.dispatchEvent(new Event("change", { bubbles: true }));
      trigger.focus();
    }
    trigger.addEventListener("click", function (e) { e.stopPropagation(); toggle(); });
    trigger.addEventListener("keydown", function (e) {
      if (root.classList.contains("open")) {
        if (e.key === "ArrowDown") { e.preventDefault(); if (selIndex < options.length - 1) selIndex++; options.forEach(function (x) { x.classList.remove("hover"); }); options[selIndex].classList.add("hover"); try { options[selIndex].scrollIntoView({ block: "nearest" }); } catch (err) {} }
        else if (e.key === "ArrowUp") { e.preventDefault(); if (selIndex > 0) selIndex--; options.forEach(function (x) { x.classList.remove("hover"); }); options[selIndex].classList.add("hover"); try { options[selIndex].scrollIntoView({ block: "nearest" }); } catch (err) {} }
        else if (e.key === "Escape") { e.preventDefault(); close(); }
        else if (e.key === "Tab") { close(); }
      } else if (e.key === "ArrowDown" || e.key === "ArrowUp") { e.preventDefault(); open(); }
    });
    options.forEach(function (opt) {
      opt.addEventListener("click", function (e) { e.stopPropagation(); pick(opt, true); });
      opt.addEventListener("pointerover", function () { options.forEach(function (x) { x.classList.remove("hover"); }); opt.classList.add("hover"); });
      opt.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); pick(opt, true); }
        else if (e.key === "Escape") { close(); trigger.focus(); }
        else if (e.key === "Tab") { pick(opt, false); }
      });
    });
    document.addEventListener("pointerdown", function (e) { if (!root.contains(e.target)) close(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") close(); });
    var form = select.form;
    if (form) {
      form.addEventListener("reset", function () {
        select.disabled = false;
        setTimeout(function () { select.disabled = true; sync(); }, 0);
      });
    }
    sync();
  })();
  </script>
  <script>(function(){var s=document.getElementById('contactSendAnother');if(s)s.addEventListener('click',function(){(function(){var sl=document.getElementById('contactSubject');sl.disabled=false;setTimeout(function(){sl.disabled=true;var i=document.getElementById('contactSubjectHidden');if(i)i.value='';var t=document.querySelector('#contactSubjectTrigger .cdHP-trigger-text');var r=document.getElementById('contactSubjectSelect');var b=document.getElementById('contactSubjectOptions');if(t)t.textContent='Select a subject';if(r)r.classList.remove('error');var tr=document.getElementById('contactSubjectTrigger');if(tr)tr.setAttribute('aria-invalid','true');if(b)Array.prototype.forEach.call(b.querySelectorAll('.cdHP-option'),function(o){o.classList.toggle('sel',o.getAttribute('data-value')==='');o.setAttribute('aria-selected',o.getAttribute('data-value')===''?'true':'false');var c=o.querySelector('.cdHP-check');if(c)c.style.visibility=o.getAttribute('data-value')===''?'visible':'hidden';});},0);})();});})();</script>
<script>
(function(){
  var btn=document.getElementById('navToggle'),menu=document.getElementById('navMenuMobile');
  if(btn&&menu){
    btn.addEventListener('click',function(){
      var open=menu.classList.toggle('open');
      btn.innerHTML=open?'<i class="fas fa-times"></i>':'<i class="fas fa-bars"></i>';
    });
    menu.querySelectorAll('a').forEach(function(a){
      a.addEventListener('click',function(){
        menu.classList.remove('open');
        btn.innerHTML='<i class="fas fa-bars"></i>';
      });
    });
  }

  var themeButtons=document.querySelectorAll('[data-theme-toggle]');
  themeButtons.forEach(function(b){
    b.addEventListener('click',function(){
      var htmlEl=document.documentElement;
      var dark=htmlEl.getAttribute('data-theme')==='dark';
      if(dark){htmlEl.removeAttribute('data-theme');localStorage.setItem('theme','light');sessionStorage.setItem('theme','light');}
      else{htmlEl.setAttribute('data-theme','dark');localStorage.setItem('theme','dark');sessionStorage.setItem('theme','dark');}
    });
  });

  var sections=document.querySelectorAll('section[id]');
  var navLinks=document.querySelectorAll('.nav-links a[href^="#"]');
  var mobileLinks=document.querySelectorAll('.nav-menu-mobile a[href^="#"]');
  if(!sections.length||!navLinks.length)return;

  function setActive(id){
    var map={};navLinks.forEach(function(a){var h=a.getAttribute('href').substring(1);map[h]=a;});
    var mmap={};mobileLinks.forEach(function(a){var h=a.getAttribute('href').substring(1);mmap[h]=a;});
    navLinks.forEach(function(a){a.classList.remove('active');});
    mobileLinks.forEach(function(a){a.classList.remove('active');});
    if(map[id])map[id].classList.add('active');
    if(mmap[id])mmap[id].classList.add('active');
  }

  var observer=new IntersectionObserver(function(entries){
    entries.forEach(function(entry){
      if(entry.isIntersecting){
        setActive(entry.target.id);
      }
    });
  },{rootMargin:'-50% 0px -50% 0px',threshold:0});

  sections.forEach(function(s){observer.observe(s);});
})();
</script>
<script>
(function(){
  function apply(id, val) {
    var els = document.querySelectorAll('#' + id);
    for (var i = 0; i < els.length; i++) els[i].textContent = val;
  }
  function q(id) { return document.getElementById(id); }
  var lb = q('liveListings') || q('aboutListings');
  var cb = q('liveCities') || q('aboutCities');
  if (!lb && !cb) return;
  fetch('/api/properties/search.php?per_page=1')
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d && d.success && d.data && d.data.pagination) {
        var t = d.data.pagination.total_items || 0;
        apply('liveListings', t.toLocaleString('en-IN'));
        apply('aboutListings', t.toLocaleString('en-IN'));
      }
    }).catch(function () {});
  fetch('/api/locations/cities.php?limit=50')
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d && d.success && Array.isArray(d.data) && cb) {
        apply('liveCities', d.data.length);
        apply('aboutCities', d.data.length);
      }
    }).catch(function () {});
})();
</script>
<script>
(function(){
  "use strict";
  var grid = document.getElementById('propertyGrid');
  var empty = document.getElementById('gridEmpty');
  var pills = Array.prototype.slice.call(document.querySelectorAll('.city-pills .pill'));
  var REN = 12, cur = '';
  if (!grid || !pills.length) return;

  function esc(v) {
    return String(v == null ? "" : v).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function money(n) { return "\u20B9" + Math.round(Number(n || 0)).toLocaleString("en-IN"); }
  function authUser() { try { return JSON.parse(localStorage.getItem("stayrent_user") || "null"); } catch (e) { return null; } }

  function iconFor(t) {
    t = String(t || "").toLowerCase();
    if (t.indexOf("hostel") !== -1 || t === "pg") return "fa-bed";
    if (t.indexOf("apartment") !== -1 || t.indexOf("flat") !== -1) return "fa-building";
    return "fa-bed";
  }

  function cardHtml(p) {
    var img = p.primary_image;
    var media;
    if (img) {
      media = '<img src="' + esc(img) + '" alt="' + esc(p.title || "Property") + '" loading="lazy" onerror="this.style.display=\'none\'">' +
              '<i class="fas ' + iconFor(p.property_type) + ' m-fallback" aria-hidden="true"></i>';
    } else {
      media = '<i class="fas ' + iconFor(p.property_type) + '" aria-hidden="true"></i>';
    }
    var amens = (p.amenities || []).slice(0, 3).map(function (n) { return '<span class="m-amen">' + esc(n) + "</span>"; }).join("");
    var avail = p.available_from && p.is_available === false
      ? '<span class="m-badge m-badge-muted">Available ' + esc(p.available_from) + "</span>"
      : '<span class="m-badge m-badge-ok">Available Now</span>';
    var typeLine = [p.property_type, p.room_type].filter(Boolean).join(" &middot; ");
    return (
      '<article class="m-card">' +
        '<a class="m-overlay" href="/property.php?id=' + esc(p.id) + '" aria-label="View ' + esc(p.title || 'property') + '"></a>' +
        '<button type="button" class="m-fav" data-fav="' + esc(p.id) + '" aria-label="Save to wishlist"><i class="far fa-heart" aria-hidden="true"></i></button>' +
        '<div class="m-media">' + media + avail + '</div>' +
        '<div class="m-body">' +
          '<div class="m-top">' +
            '<h3>' + esc(p.title || "Property") + '</h3>' +
            '<div class="m-loc"><i class="fas fa-location-dot"></i> ' + esc(p.city || "") + (p.state ? ", " + esc(p.state) : "") + '</div>' +
          '</div>' +
          '<div class="m-meta">' + esc(typeLine) + '</div>' +
          (amens ? '<div class="m-amens">' + amens + "</div>" : "") +
          '<div class="m-foot">' +
            '<span class="m-price">' + money(p.rent_amount) + '<em>/mo</em></span>' +
            '<span class="m-cta">View Details <i class="fas fa-arrow-right"></i></span>' +
          '</div>' +
        '</div>' +
      '</article>'
    );
  }

  function skeletonHtml() {
    var s = "";
    for (var i = 0; i < 4; i++) {
      s += '<div class="m-card sk-card"><div class="m-media"></div><div class="m-body"><span class="sk-l sk-w60"></span><span class="sk-l sk-w40"></span><span class="sk-l sk-w80"></span></div></div>';
    }
    return s;
  }

  var JUNK = /e2e|test residence|dummy|unapproved|pending/i;

  function usable(p) {
    return !JUNK.test(String(p.title || ""));
  }

  function load() {
    var qs = "sort_by=rating&per_page=50";
    if (cur) qs += "&city=" + encodeURIComponent(cur);
    grid.innerHTML = skeletonHtml();
    if (empty) empty.style.display = "none";
    fetch("/api/properties/search.php?" + qs)
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        var all = res.body.data && res.body.data.items ? res.body.data.items : [];
        if (!res.body.success || all.length === 0) {
          grid.innerHTML = "";
          if (empty) empty.style.display = "block";
          return;
        }
        var clean = all.filter(usable);
        var withImg = clean.filter(function (p) { return !!p.primary_image; });
        var ordered = [], seen = {};
        withImg.concat(clean).forEach(function (p) {
          if (!seen[p.id]) { seen[p.id] = true; ordered.push(p); }
        });
        var items = (ordered.length ? ordered : clean).slice(0, REN);
        var html = "";
        for (var i = 0; i < items.length; i++) html += cardHtml(items[i]);
        grid.innerHTML = html;
        bindFavs();
      })
      .catch(function () {
        grid.innerHTML = '<div class="grid-empty"><i class="fas fa-wifi"></i><p>Could not load properties. Please try again.</p></div>';
      });
  }

  function bindFavs() {
    var btns = Array.prototype.slice.call(grid.querySelectorAll(".m-fav"));
    btns.forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        var pid = btn.getAttribute("data-fav");
        var user = authUser();
        if (!user) {
          btn.setAttribute("data-modal", "login");
          btn.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }));
          return;
        }
        fetch("/api/favorites/toggle.php", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ property_id: Number(pid) })
        })
          .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
          .then(function (res) {
            if (res.body.success) {
              btn.classList.toggle("liked", !!res.body.data.favorited);
              var icon = btn.querySelector("i");
              if (icon) {
                icon.className = res.body.data.favorited ? "fas fa-heart" : "far fa-heart";
              }
            } else if (res.status === 401) {
              btn.setAttribute("data-modal", "login");
              btn.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }));
            }
          })
          .catch(function () {});
      });
    });
  }

  pills.forEach(function (p) {
    p.addEventListener("click", function () {
      pills.forEach(function (x) { x.classList.remove("active"); x.setAttribute("aria-selected", "false"); });
      p.classList.add("active");
      p.setAttribute("aria-selected", "true");
      cur = p.getAttribute("data-city") || "";
      load();
    });
  });

  load();
})();
</script>
</body>
</html>
