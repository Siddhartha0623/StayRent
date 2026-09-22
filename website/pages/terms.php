<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Terms of Service - StayRent</title>
  <meta name="description" content="Read the Terms of Service governing your use of the StayRent platform, including user responsibilities, property listing rules, and payment terms.">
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
      <li><a href="about.php">About</a></li>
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
    <h1>Terms of Service</h1>
    <p>Please read these terms carefully before using the StayRent platform.</p>
  </div>
</div>

<!-- TERMS CONTENT -->
<section class="section">
  <div class="container">
    <div class="legal-content">
      <p style="color:#94a3b8;margin-bottom:15px;"><strong>Last Updated:</strong> January 1, 2026</p>
      <p>Welcome to StayRent. These Terms of Service ("Terms") govern your access to and use of the StayRent platform, including our website, mobile applications, and related services (collectively, the "Platform"). By accessing or using the Platform, you agree to be bound by these Terms. If you do not agree, please do not use the Platform.</p>

      <h2>1. Acceptance of Terms</h2>
      <p>By creating an account, browsing listings, or using any feature of StayRent, you acknowledge that you have read, understood, and agree to comply with these Terms and our Privacy Policy. These Terms apply to all users, including students, tenants, property owners, and visitors.</p>

      <h2>2. Eligibility</h2>
      <p>To use StayRent, you must be at least 18 years of age and capable of entering into a legally binding agreement. If you are under 18, you may only use the Platform with the involvement and consent of a parent or legal guardian. Property owners must be the legal owners or authorized representatives of the properties they list.</p>

      <h2>3. Account Registration</h2>
      <h3>3.1 Account Creation</h3>
      <p>To access certain features, you must create an account by providing accurate, current, and complete information. You are responsible for maintaining the confidentiality of your account credentials and for all activities that occur under your account.</p>
      <h3>3.2 Account Security</h3>
      <p>You must immediately notify StayRent of any unauthorized use of your account. We are not liable for any loss or damage arising from unauthorized access to your account resulting from your failure to secure your credentials.</p>
      <h3>3.3 Account Termination</h3>
      <p>StayRent reserves the right to suspend or terminate accounts that violate these Terms, engage in fraudulent activity, or harm other users. You may also deactivate your account at any time from your account settings.</p>

      <h2>4. Property Listings</h2>
      <h3>4.1 Listing Accuracy</h3>
      <p>Property owners are solely responsible for the accuracy of their listings. All information including rent, location, amenities, photos, and availability must be truthful and up to date. Misleading or fraudulent listings will result in immediate removal and potential account termination.</p>
      <h3>4.2 Verification</h3>
      <p>StayRent conducts verification of property listings through document review and physical inspection. However, verification does not constitute an endorsement or guarantee of the property. Users are encouraged to personally inspect properties before making any payment commitments.</p>
      <h3>4.3 Prohibited Listings</h3>
      <p>The following are strictly prohibited on StayRent: properties involved in illegal activities, listings with discriminatory terms, properties that do not comply with local housing regulations, and listings that infringe on intellectual property rights.</p>

      <h2>5. Bookings and Payments</h2>
      <h3>5.1 Booking Process</h3>
      <p>When a student submits a booking request, the property owner receives a notification and can accept or reject the request within the specified timeframe. A booking is only confirmed when the owner accepts and the student completes the payment.</p>
      <h3>5.2 Service Fee</h3>
      <p>StayRent charges a one-time service fee of 5% on the first month's rent upon successful booking completion. This fee covers platform usage, verification, payment processing, and customer support. There are no recurring commissions or hidden charges for tenants.</p>
      <h3>5.3 Payment Processing</h3>
      <p>All payments are processed through our secure, PCI-DSS compliant payment gateway. StayRent does not store your card details. Rental deposits are held in escrow until the tenant confirms successful move-in.</p>
      <h3>5.4 Refund Policy</h3>
      <p>If a booking is cancelled by the property owner before move-in, a full refund including the service fee is processed within 7 business days. If a tenant cancels before move-in, the service fee is non-refundable but the rental deposit is returned in full.</p>

      <h2>6. User Conduct</h2>
      <p>Users agree to: (a) provide truthful information at all times, (b) treat other users with respect and professionalism, (c) not engage in harassment, discrimination, or intimidation, (d) not use the Platform for any illegal purpose, (e) not attempt to circumvent the Platform's payment system, and (f) comply with all applicable local, state, and national laws.</p>

      <h2>7. Intellectual Property</h2>
      <p>All content on the StayRent Platform, including text, graphics, logos, icons, software, and design elements, is the property of StayRent Technologies Pvt. Ltd. and is protected by copyright, trademark, and other intellectual property laws. You may not reproduce, distribute, or create derivative works without our express written permission.</p>

      <h2>8. Limitation of Liability</h2>
      <p>StayRent acts as an intermediary connecting property owners and tenants. We are not a party to any rental agreement between users. StayRent is not liable for: disputes between users, the condition or legality of listed properties, any loss or damage arising from transactions between users, or indirect, incidental, or consequential damages.</p>

      <h2>9. Indemnification</h2>
      <p>You agree to indemnify and hold harmless StayRent, its directors, employees, and agents from any claims, losses, damages, liabilities, and expenses arising out of your use of the Platform, violation of these Terms, or violation of any rights of third parties.</p>

      <h2>10. Dispute Resolution</h2>
      <p>Any disputes arising from these Terms or your use of the Platform shall first be attempted to be resolved through good-faith negotiation. If unresolved within 30 days, disputes shall be submitted to binding arbitration under the Arbitration and Conciliation Act, 1996, with proceedings held in Bangalore, India.</p>

      <h2>11. Modifications to Terms</h2>
      <p>StayRent reserves the right to modify these Terms at any time. Material changes will be communicated via email or in-platform notification at least 15 days before they take effect. Your continued use of the Platform after the effective date constitutes acceptance of the modified Terms.</p>

      <h2>12. Contact Information</h2>
      <p>For questions about these Terms, please contact us at:</p>
      <p><strong>StayRent Technologies Pvt. Ltd.</strong><br>
      Email: legal@stayrent.com<br>
      Phone: +91 1800-123-4567<br>
      Address: 4th Floor, Koramangala 80 Feet Road, Bangalore 560034, India</p>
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