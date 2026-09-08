<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>StayRent � Find Your Perfect Stay Near Campus</title>
  <meta name="description" content="StayRent helps students find verified PGs, hostels, and apartments near their college. Safe, affordable, broker-free.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=15">
  <style>
    /* Critical inline styles - guarantees base look even if external CSS fails */
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      overflow-x: hidden;
    }
    :root:not([data-theme="dark"]) body {
      background: #F1F4F9;
      color: #1E293B;
    }
    a { text-decoration: none; color: inherit; }
    ul { list-style: none; }
    .navbar {
      position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
      height: 76px; display: flex; align-items: center;
      backdrop-filter: blur(18px) saturate(150%);
      -webkit-backdrop-filter: blur(18px) saturate(150%);
    }
    :root:not([data-theme="dark"]) .navbar {
      background: rgba(255,255,255,0.72);
      border-bottom: 1px solid rgba(15,23,42,0.08);
    }
    .nav-inner {
      width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 24px;
      display: flex; align-items: center; justify-content: space-between;
    }
    .nav-brand { display: flex; align-items: center; gap: 8px; font-size: 1.25rem; font-weight: 700; }
    :root:not([data-theme="dark"]) .nav-brand { color: #0F172A; }
    .nav-icon { color: #4F46E5; font-size: 1.1rem; }
    .brand-accent { color: #4F46E5; }
    .nav-links { display: flex; gap: 32px; }
    .nav-links a { font-size: 0.875rem; font-weight: 500; }
    :root:not([data-theme="dark"]) .nav-links a { color: #475569; }
    .nav-actions { display: flex; gap: 12px; }
    .nav-actions-wrap { display: flex; align-items: center; gap: 12px; }
    .hero {
      min-height: 100vh; display: flex; align-items: center;
      padding: 120px 40px 80px; position: relative; overflow: hidden;
    }
    .hero-layout {
      position: relative; z-index: 1;
      max-width: 1200px; margin: 0 auto;
      display: grid; grid-template-columns: 1fr 1fr; gap: 40px; align-items: center; width: 100%;
    }
    @media (max-width: 1024px) { .hero-layout { grid-template-columns: 1fr; } }
    .hero-left { position: relative; z-index: 2; }
    .hero-line { display: block; font-size: 4.5rem; font-weight: 800; line-height: 1.05; }
    :root:not([data-theme="dark"]) .hero-line { color: #0F172A; }
    @media (max-width: 1024px) { .hero-line { font-size: 3rem; } }
    @media (max-width: 640px) { .hero-line { font-size: 2.25rem; } }
    .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
    .section { padding: 96px 0; }
  </style>
</head>
<body>

<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/" class="active">Home</a></li>
      <li><a href="#features">Features</a></li>
      <li><a href="#properties">Properties</a></li>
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
    <a href="/" class="active">Home</a>
    <a href="#features">Features</a>
    <a href="#properties">Properties</a>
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

<section class="hero" id="home">
  <div class="hero-bg">
    <div class="mesh-layer"></div>
    <div class="aurora-layer">
      <div class="aurora-blob"></div>
      <div class="aurora-blob"></div>
      <div class="aurora-blob"></div>
    </div>
    <div class="blob-layer">
      <div class="glass-blob"></div>
      <div class="glass-blob"></div>
    </div>
    <div class="canvas-layer" id="hero-canvas"></div>
  </div>
  <div class="hero-layout">
    <div class="hero-left">
      <div class="hero-badge">Trusted by 10,000+ students across India</div>
      <h1 class="hero-title">
        <span class="hero-line">Find Your</span>
        <span class="hero-line hero-gradient">Perfect Stay.</span>
      </h1>
      <p class="hero-sub">Discover verified PGs, hostels and apartments near your college in seconds.</p>
      <div class="hero-btns">
        <a href="#" class="btn-primary btn-lg btn-glow" data-modal="search">Search Properties</a>
        <a href="#" class="btn-glass btn-lg" data-modal="list-property">List Your Property</a>
      </div>
      <div class="hero-stats">
        <div class="stat">
          <span class="stat-num" data-to="10000">0</span><span class="stat-suf">+</span>
          <span class="stat-lbl">Properties</span>
        </div>
        <div class="stat">
          <span class="stat-num" data-to="5000">0</span><span class="stat-suf">+</span>
          <span class="stat-lbl">Students</span>
        </div>
        <div class="stat">
          <span class="stat-num" data-to="2000">0</span><span class="stat-suf">+</span>
          <span class="stat-lbl">Owners</span>
        </div>
        <div class="stat">
          <span class="stat-num">4.9</span>
          <span class="stat-lbl"><i class="fas fa-star"></i> Rating</span>
        </div>
      </div>
    </div>
    <div class="hero-right">
      <div class="phone-glow"></div>
      <div class="phone-float">
        <div class="phone-mock" id="phoneMock">
          <div class="phone-notch"></div>
          <div class="phone-screen" id="phoneScreen">
            <div class="ps-header">
              <div class="ps-icon"><i class="fas fa-house-chimney"></i></div>
              <span>StayRent</span>
            </div>
            <div class="ps-search"><i class="fas fa-search"></i> Search rooms, PGs...</div>
            <div class="ps-feed" id="phoneFeed">
              <div class="ps-card">
                <div class="ps-card-img" style="background:linear-gradient(135deg,#4F46E5,#7C3AED)"><i class="fas fa-bed"></i></div>
                <div class="ps-card-info"><strong>PG near IIT Delhi</strong><span>&#x20B9;8,500/mo - 2.3 km</span></div>
              </div>
              <div class="ps-card">
                <div class="ps-card-img" style="background:linear-gradient(135deg,#2DD4BF,#0D9488)"><i class="fas fa-building"></i></div>
                <div class="ps-card-info"><strong>1 BHK Koramangala</strong><span>&#x20B9;12,000/mo - 1.1 km</span></div>
              </div>
              <div class="ps-card">
                <div class="ps-card-img" style="background:linear-gradient(135deg,#FF6B6B,#DC2626)"><i class="fas fa-hotel"></i></div>
                <div class="ps-card-info"><strong>Hostel near Pune Uni</strong><span>&#x20B9;5,200/mo - 0.8 km</span></div>
              </div>
            </div>
            <div class="ps-nav"><i class="fas fa-house active"></i><i class="fas fa-heart"></i><i class="fas fa-comment"></i><i class="fas fa-user"></i></div>
          </div>
          <div class="ps-screens" id="phoneScreens">
            <div class="ps-overlay" data-screen="map">
              <div class="ps-map-bg"><div class="ps-map-pin" style="top:30%;left:40%"><i class="fas fa-location-dot"></i></div><div class="ps-map-pin" style="top:55%;left:60%"><i class="fas fa-location-dot"></i></div><div class="ps-map-pin" style="top:40%;left:25%"><i class="fas fa-location-dot"></i></div></div>
            </div>
            <div class="ps-overlay" data-screen="booking">
              <div class="ps-booking"><i class="fas fa-check-circle"></i><strong>Booking Confirmed!</strong><span>PG near Christ University</span><span class="ps-meta">Move-in: Aug 15</span></div>
            </div>
            <div class="ps-overlay" data-screen="heart">
              <div class="ps-heart"><i class="fas fa-heart" style="font-size:2.5rem;color:#FF6B6B"></i><strong>Saved to Favorites</strong><span>3 properties shortlisted</span></div>
            </div>
            <div class="ps-overlay" data-screen="profile">
              <div class="ps-profile"><div class="ps-avatar">AP</div><strong>Ananya Patel</strong><span>Student - B.Tech CSE</span><div class="ps-badge"><i class="fas fa-shield-halved"></i> Verified Account</div></div>
            </div>
          </div>
        </div>
        <div class="phone-shadow"></div>
      </div>
      <div class="float-card fc-tl">
        <div class="fc-img" style="background:linear-gradient(135deg,#4F46E5,#7C3AED)"><i class="fas fa-bed"></i></div>
        <div class="fc-info">
          <strong>PG near IIT Delhi</strong>
          <div class="fc-meta"><span class="fc-price">&#x20B9;8,500<span>/mo</span></span><span class="fc-rating"><i class="fas fa-star"></i> 4.8</span></div>
          <span class="fc-dist"><i class="fas fa-location-dot"></i> 2.3 km away</span>
        </div>
        <span class="fc-verify"><i class="fas fa-shield-halved"></i></span>
      </div>
      <div class="float-card fc-bl">
        <div class="fc-img" style="background:linear-gradient(135deg,#2DD4BF,#0D9488)"><i class="fas fa-building"></i></div>
        <div class="fc-info">
          <strong>1 BHK Koramangala</strong>
          <div class="fc-meta"><span class="fc-price">&#x20B9;12,000<span>/mo</span></span><span class="fc-rating"><i class="fas fa-star"></i> 4.6</span></div>
          <span class="fc-dist"><i class="fas fa-location-dot"></i> 1.1 km away</span>
        </div>
        <span class="fc-verify"><i class="fas fa-shield-halved"></i></span>
      </div>
      <div class="float-card fc-tr">
        <div class="fc-img" style="background:linear-gradient(135deg,#FF6B6B,#DC2626)"><i class="fas fa-hotel"></i></div>
        <div class="fc-info">
          <strong>Hostel near Pune Uni</strong>
          <div class="fc-meta"><span class="fc-price">&#x20B9;5,200<span>/mo</span></span><span class="fc-rating"><i class="fas fa-star"></i> 4.9</span></div>
          <span class="fc-dist"><i class="fas fa-location-dot"></i> 0.8 km away</span>
        </div>
        <span class="fc-verify"><i class="fas fa-shield-halved"></i></span>
      </div>
      <div class="float-badge fc-br"><i class="fas fa-shield-halved"></i> 100% Verified</div>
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
      <span class="sec-badge">Why StayRent</span>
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
        <h3>24/7 Support</h3>
        <p>Dedicated support team available round the clock for any issues.</p>
      </div>
    </div>
  </div>
</section>

<section class="section" id="properties">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Popular Rentals</span>
      <h2>Featured Properties</h2>
      <p>Hand-picked listings near top colleges across India.</p>
    </div>
  </div>
  <div class="carousel-wrap">
    <div class="carousel" id="propCarousel">
      <div class="carousel-track" id="carouselTrack">
        <div class="prop-card featured-empty" id="featuredEmpty">
          <div class="featured-empty-inner">
            <i class="fas fa-home"></i>
            <h4>No featured properties yet</h4>
            <p>Be the first to list a property and it will appear here.</p>
          </div>
        </div>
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
      <div class="step"><div class="step-num">01</div><div class="step-icon" style="background:rgba(79,70,229,0.12);color:#4F46E5"><i class="fas fa-search"></i></div><h3>Search</h3><p>Browse thousands of verified properties near your college.</p></div>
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
      <div class="s-card"><div class="s-icon"><i class="fas fa-lock"></i></div><h3>Secure Payments</h3><p>All transactions encrypted and PCI-DSS compliant.</p></div>
      <div class="s-card"><div class="s-icon"><i class="fas fa-headset"></i></div><h3>24/7 Support</h3><p>Round-the-clock assistance for any issue.</p></div>
    </div>
  </div>
</section>

<section class="section" id="reviews">
  <div class="container">
    <div class="sec-head">
      <span class="sec-badge">Testimonials</span>
      <h2>What Students Say</h2>
      <p>Join thousands of students who found their perfect home.</p>
    </div>
    <div class="reviews-grid">
      <div class="r-card"><div class="r-stars"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i></div><p>"Found a verified PG 5 minutes from college in 2 days. Seamless experience."</p><div class="r-auth"><div class="r-avatar" style="background:#4F46E5">AP</div><div><strong>Ananya Patel</strong><span>RVCE, Bangalore</span></div></div></div>
      <div class="r-card"><div class="r-stars"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i></div><p>"Occupancy went from 60% to 95% after listing on StayRent. Game-changer for owners."</p><div class="r-auth"><div class="r-avatar" style="background:#FF6B6B">VK</div><div><strong>Vikram Kumar</strong><span>Owner, Pune</span></div></div></div>
      <div class="r-card"><div class="r-stars"><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star-half-alt"></i></div><p>"Found a shared room near my coaching center. No broker, no commission, felt safe."</p><div class="r-auth"><div class="r-avatar" style="background:#2DD4BF">RM</div><div><strong>Riya Mehta</strong><span>DU, Delhi</span></div></div></div>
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
        <p class="about-text">StayRent is a student-first rental platform designed to make finding safe, affordable, and verified accommodation effortless. Whether you need a PG, hostel room, shared apartment, or a full flat near your college or workplace, StayRent connects you directly with verified owners � no brokers, no hidden fees.</p>
        <p class="about-text">We believe every student deserves a home they can trust. That's why every property on StayRent goes through a rigorous verification process, and every owner is identity-checked before listing. Our transparent pricing model ensures you always know what you're paying for, with zero or low brokerage depending on the listing.</p>
        <div class="about-highlights">
          <div class="about-hl"><i class="fas fa-shield-halved"></i> 100% Verified Properties</div>
          <div class="about-hl"><i class="fas fa-money-bill-wave"></i> Zero Brokerage</div>
          <div class="about-hl"><i class="fas fa-lock"></i> Secure Payments</div>
          <div class="about-hl"><i class="fas fa-headset"></i> 24/7 Support</div>
        </div>
        <div class="about-btns">
          <a href="/pages/about.php" class="btn-primary btn-lg"><i class="fas fa-arrow-right"></i> Learn More</a>
        </div>
      </div>
      <div class="about-right">
        <div class="about-stat-grid">
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(79,70,229,0.12);color:#4F46E5"><i class="fas fa-building"></i></div>
            <div class="about-stat-num">10,000+</div>
            <div class="about-stat-lbl">Verified Properties</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(45,212,191,0.12);color:#2DD4BF"><i class="fas fa-user-graduate"></i></div>
            <div class="about-stat-num">5,000+</div>
            <div class="about-stat-lbl">Happy Students</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(255,176,32,0.12);color:#FFB020"><i class="fas fa-city"></i></div>
            <div class="about-stat-num">50+</div>
            <div class="about-stat-lbl">Cities Covered</div>
          </div>
          <div class="about-stat-card">
            <div class="about-stat-icon" style="background:rgba(255,107,107,0.12);color:#FF6B6B"><i class="fas fa-star"></i></div>
            <div class="about-stat-num">4.9</div>
            <div class="about-stat-lbl">Average Rating</div>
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
          <p style="color:#2DD4BF;font-weight:600;">Emergency: 24/7</p>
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
      <div class="modal-icon"><i class="fas fa-plus-circle"></i></div>
      <h3>List Your Property</h3>
      <p>Reach thousands of students looking for rentals</p>
    </div>
    <div id="listPropertyContent">
      <p style="color:#94a3b8;text-align:center;margin:20px 0;">Please sign in as a Property Owner to list your property.</p>
      <button class="btn-primary btn-full" data-modal="login" style="margin-top:8px;">Sign In as Owner</button>
      <p style="color:#64748b;text-align:center;margin:16px 0 0;font-size:0.85rem;">Don't have an owner account? <a href="/register.php?role=owner" data-switch="register" data-role="owner" style="color:#818CF8;">Register as Owner</a></p>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/route.js?v=1"></script>
<script src="/assets/js/premium.js?v=3"></script>
<script src="/assets/js/profile-card.js?v=1"></script>
<script src="/assets/js/bg-animation.js"></script>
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
</body>
</html>
