<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>About Us - StayRent</title>
  <meta name="description" content="Learn about StayRent's mission to make rental housing transparent, affordable, and accessible for every student in India.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/page.css?v=1">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #0B1020; color: #e2e8f0; overflow-x: hidden; }
    a { text-decoration: none; color: inherit; }
    ul { list-style: none; }
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/" data-home>Home</a></li>
      <li><a href="/" data-rentals>Rentals</a></li>
      <li><a href="/#features">Features</a></li>
      <li><a href="/services.php">Services</a></li>
      <li><a href="about.php" style="color:#fff;">About</a></li>
      <li><a href="contact.php">Contact</a></li>
    </ul>
    <div class="nav-actions">
      <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
      <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
    </div>
    <button class="nav-toggle" id="navToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
  </div>
  <div class="nav-menu-mobile" id="navMenuMobile">
    <a href="/" data-home>Home</a>
    <a href="/" data-rentals>Rentals</a>
    <a href="/#features">Features</a>
    <a href="about.php">About</a>
    <a href="contact.php">Contact</a>
    <div class="nav-actions-mobile">
      <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
      <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
    </div>
  </div>
</nav>

<script>
  (function () {
    function applyRoutes() {
      var home = window.StayRentRoute ? StayRentRoute.homeHref() : "/";
      var rentals = window.StayRentRoute ? StayRentRoute.rentalsHref() : "/browse.php";
      var brand = document.querySelector(".nav-brand");
      var links = document.querySelectorAll("[data-home]");
      var rentalsLinks = document.querySelectorAll("[data-rentals]");
      if (brand) brand.setAttribute("href", home);
      for (var i = 0; i < links.length; i++) links[i].setAttribute("href", home);
      for (var j = 0; j < rentalsLinks.length; j++) {
        if (rentals === null) { rentalsLinks[j].style.display = "none"; }
        else { rentalsLinks[j].setAttribute("href", rentals); }
      }
    }
    if (window.StayRentRoute) applyRoutes();
    else document.addEventListener("DOMContentLoaded", applyRoutes);
  })();
</script>

<!-- PAGE HEADER -->
<div class="page-header">
  <div class="container">
    <h1>About StayRent</h1>
    <p>We are on a mission to make rental housing transparent, affordable, and accessible for every student in India.</p>
  </div>
</div>

<!-- ABOUT INTRO -->
<section class="section">
  <div class="container">
    <div class="about-intro">
      <div class="about-intro-text reveal">
        <h3>Our Story</h3>
        <p>StayRent was born out of a real problem. When our founders moved to new cities for college, they experienced the nightmare of finding a decent place to live. Brokerage fees were exorbitant, listings were unreliable, and there was no way to verify if a property was genuine before visiting.</p>
        <p>We built StayRent to solve this. Our platform connects students directly with verified property owners, eliminating middlemen and their hidden commissions. Every listing goes through a rigorous verification process, so what you see is exactly what you get.</p>
        <p>Today, StayRent serves over 5,000 students and 500 property owners across 8 major Indian cities. We have helped thousands of students find their perfect home near their college, and we are just getting started.</p>
      </div>
      <div class="about-image reveal" data-delay="100">
        <i class="fas fa-house-chimney"></i>
      </div>
    </div>
  </div>
</section>

<!-- MISSION & VISION -->
<section class="section">
  <div class="container">
    <div class="section-header reveal">
      <span class="section-badge">Our Purpose</span>
      <h2>Mission &amp; Vision</h2>
    </div>
    <div class="mission-vision">
      <div class="mv-card reveal" data-delay="0">
        <i class="fas fa-bullseye"></i>
        <h3>Our Mission</h3>
        <p>To empower every student and tenant with a transparent, affordable, and hassle-free rental experience. We want to eliminate the stress of house-hunting by providing verified listings, direct owner communication, and a seamless booking process that puts you in control.</p>
      </div>
      <div class="mv-card reveal" data-delay="100">
        <i class="fas fa-eye"></i>
        <h3>Our Vision</h3>
        <p>To become India's most trusted rental platform where every student can find a safe, comfortable, and affordable home near their college. We envision a future where no student has to settle for a bad rental experience because of broken systems and opaque processes.</p>
      </div>
    </div>
  </div>
</section>

<!-- VALUES -->
<section class="section">
  <div class="container">
    <div class="section-header reveal">
      <span class="section-badge">What Drives Us</span>
      <h2>Our Core Values</h2>
      <p>These principles guide every decision we make and every feature we build.</p>
    </div>
    <div class="values-grid">
      <div class="value-card reveal" data-delay="0">
        <i class="fas fa-shield-alt"></i>
        <h4>Trust &amp; Safety</h4>
        <p>Every property, every owner, and every tenant is verified. We never compromise on the safety of our users.</p>
      </div>
      <div class="value-card reveal" data-delay="80">
        <i class="fas fa-hand-holding-heart"></i>
        <h4>Student First</h4>
        <p>We build every feature with students in mind. Our platform is free for tenants because education costs enough already.</p>
      </div>
      <div class="value-card reveal" data-delay="160">
        <i class="fas fa-search-dollar"></i>
        <h4>Transparency</h4>
        <p>No hidden fees, no surprise charges. What you see on the listing is what you get when you visit the property.</p>
      </div>
      <div class="value-card reveal" data-delay="240">
        <i class="fas fa-rocket"></i>
        <h4>Relentless Innovation</h4>
        <p>We continuously improve our platform based on user feedback, market trends, and technology advancements.</p>
      </div>
    </div>
  </div>
</section>

<!-- TEAM -->
<section class="section">
  <div class="container">
    <div class="section-header reveal">
      <span class="section-badge">Our Team</span>
      <h2>Meet the People Behind StayRent</h2>
      <p>A passionate team of technologists, designers, and real estate enthusiasts building the future of student rentals.</p>
    </div>
    <div class="team-grid">
      <div class="team-card reveal" data-delay="0">
        <div class="team-avatar">AK</div>
        <h4>Arjun Khanna</h4>
        <p class="role">Co-Founder &amp; CEO</p>
        <p>IIT Delhi alumnus who experienced the rental struggle firsthand. Arjun leads product strategy and company vision.</p>
      </div>
      <div class="team-card reveal" data-delay="100">
        <div class="team-avatar">NS</div>
        <h4>Nisha Sharma</h4>
        <p class="role">Co-Founder &amp; CTO</p>
        <p>Full-stack engineer with a passion for building scalable platforms. Nisha architects the technology behind StayRent.</p>
      </div>
      <div class="team-card reveal" data-delay="200">
        <div class="team-avatar">RP</div>
        <h4>Rohan Patel</h4>
        <p class="role">Head of Operations</p>
        <p>Former real estate consultant who oversees property verification, owner relations, and city expansion.</p>
      </div>
      <div class="team-card reveal" data-delay="300">
        <div class="team-avatar">SL</div>
        <h4>Sneha Lakshmi</h4>
        <p class="role">Head of Design</p>
        <p>UX specialist focused on making StayRent intuitive and delightful for every user regardless of tech familiarity.</p>
      </div>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="app-download section">
  <div class="container">
    <div class="app-content reveal" style="max-width:100%;text-align:center;">
      <h2>Ready to find your perfect home?</h2>
      <p style="margin:0 auto 35px;">Join thousands of students who have found their ideal living space through StayRent.</p>
      <div style="display:flex;gap:15px;justify-content:center;flex-wrap:wrap;">
        <a href="../index.php" class="btn btn-primary btn-lg"><i class="fas fa-search"></i> Get Started</a>
        <a href="../index.php?list=1" class="btn btn-outline-white btn-lg" style="border-color:rgba(255,255,255,0.3);color:#fff;"><i class="fas fa-home"></i> List Your Property</a>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <h3><i class="fas fa-house-chimney" style="color:#4F46E5"></i> Stay<span style="color:#4F46E5">Rent</span></h3>
        <p>India's most trusted rental platform for students. Verified properties, zero brokerage.</p>
      </div>
      <div class="footer-col">
        <h4>Product</h4>
        <ul>
          <li><a href="/" data-modal="search">Search</a></li>
          <li><a href="/#features">Features</a></li>
          <li><a href="/#pricing">Pricing</a></li>
          <li><a href="/#how-it-works">How It Works</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h4>Company</h4>
        <ul>
          <li><a href="about.php">About</a></li>
          <li><a href="contact.php">Contact</a></li>
          <li><a href="/#reviews">Reviews</a></li>
          <li><a href="contact.php">Careers</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h4>Legal</h4>
        <ul>
          <li><a href="privacy.php">Privacy</a></li>
          <li><a href="terms.php">Terms</a></li>
          <li><a href="contact.php">Refund</a></li>
          <li><a href="privacy.php">Cookie Policy</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; 2026 StayRent Technologies. All rights reserved.</span>
      <div class="footer-social" id="footerSocial"></div>
    </div>
  </div>
</footer>

<button class="back-to-top" id="backToTop" aria-label="Back to top"><i class="fas fa-arrow-up"></i></button>

<!-- MODALS -->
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

  <script src="/assets/js/route.js?v=2"></script>
  <script src="/assets/js/premium.js"></script>
  <script src="/assets/js/page.js"></script>
  <script src="/assets/js/social-links.js?v=2"></script>
</body>
</html>