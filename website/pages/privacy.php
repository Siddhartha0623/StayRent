<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Privacy Policy - StayRent</title>
  <meta name="description" content="Learn how StayRent collects, uses, protects, and shares your personal information. Your privacy is our priority.">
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
    <h1>Privacy Policy</h1>
    <p>Your privacy matters to us. Learn how we handle your data with care and transparency.</p>
  </div>
</div>

<!-- PRIVACY CONTENT -->
<section class="section">
  <div class="container">
    <div class="legal-content">
      <p style="color:#94a3b8;margin-bottom:15px;"><strong>Last Updated:</strong> January 1, 2026</p>
      <p>StayRent Technologies Pvt. Ltd. ("StayRent," "we," "us," or "our") is committed to protecting your privacy. This Privacy Policy explains how we collect, use, disclose, and safeguard your information when you use our Platform. Please read this policy carefully. By using StayRent, you consent to the practices described herein.</p>

      <h2>1. Information We Collect</h2>
      <h3>1.1 Information You Provide</h3>
      <p>We collect information that you voluntarily provide when using the Platform, including:</p>
      <ul>
        <li><strong>Account Information:</strong> Full name, email address, phone number, password, and profile photo when you create an account.</li>
        <li><strong>Property Listings:</strong> Property details, photos, pricing, location, amenities, and availability when you list a property.</li>
        <li><strong>Booking Information:</strong> Rental preferences, booking requests, and payment details when you make or receive bookings.</li>
        <li><strong>Communications:</strong> Messages sent through our in-app chat, contact form submissions, customer support interactions, and reviews or ratings.</li>
        <li><strong>Identity Verification:</strong> Government-issued ID documents, proof of ownership, and address verification documents submitted for the verification process.</li>
      </ul>
      <h3>1.2 Information Collected Automatically</h3>
      <p>When you access or use the Platform, we automatically collect:</p>
      <ul>
        <li><strong>Device Information:</strong> Device type, operating system, unique device identifiers, browser type, and mobile network information.</li>
        <li><strong>Usage Data:</strong> Pages viewed, features used, search queries, booking history, session duration, and interaction patterns.</li>
        <li><strong>Location Data:</strong> Approximate location derived from your IP address and, with your permission, precise GPS location for location-based search features.</li>
        <li><strong>Cookies and Tracking:</strong> We use cookies, web beacons, and similar technologies to maintain session state, remember preferences, and analyze usage patterns.</li>
      </ul>
      <h3>1.3 Information from Third Parties</h3>
      <p>We may receive information from third-party services you connect to StayRent, such as social login providers (Google, Facebook), payment processors, and analytics partners. This may include your name, email, and profile information from social accounts.</p>

      <h2>2. How We Use Your Information</h2>
      <p>We use the information we collect for the following purposes:</p>
      <ul>
        <li><strong>Service Delivery:</strong> To operate, maintain, and improve the Platform, including property search, listing management, booking processing, and payment handling.</li>
        <li><strong>Account Management:</strong> To create and manage your account, verify your identity, and authenticate your access.</li>
        <li><strong>Communication:</strong> To send booking confirmations, respond to inquiries, provide customer support, and deliver important account notifications.</li>
        <li><strong>Personalization:</strong> To tailor your experience, provide relevant property recommendations, and customize search results based on your preferences and location.</li>
        <li><strong>Analytics and Improvement:</strong> To analyze usage patterns, diagnose technical issues, conduct A/B testing, and develop new features and services.</li>
        <li><strong>Marketing:</strong> To send promotional materials, newsletters, and special offers. You can opt out of marketing communications at any time from your account settings.</li>
        <li><strong>Safety and Security:</strong> To detect and prevent fraud, enforce our Terms of Service, protect the safety of our users, and comply with legal obligations.</li>
        <li><strong>Legal Compliance:</strong> To comply with applicable laws, regulations, legal processes, and government requests.</li>
      </ul>

      <h2>3. How We Share Your Information</h2>
      <p>We do not sell your personal information. We may share your information in the following circumstances:</p>
      <ul>
        <li><strong>Between Users:</strong> When a student initiates a booking request, the property owner receives the student's name, contact information, and booking details. Similarly, students receive the owner's name and property details.</li>
        <li><strong>Service Providers:</strong> We share information with third-party vendors who perform services on our behalf, including payment processing, cloud hosting, analytics, email delivery, and customer support tools. These providers are contractually obligated to protect your data and use it only for the services we request.</li>
        <li><strong>Legal Requirements:</strong> We may disclose your information if required by law, court order, or government regulation, or if we believe disclosure is necessary to protect our rights, your safety, or the safety of others.</li>
        <li><strong>Business Transfers:</strong> In the event of a merger, acquisition, reorganization, or sale of assets, your information may be transferred as part of that transaction. We will notify you of any such change and any choices you may have regarding your information.</li>
        <li><strong>With Your Consent:</strong> We may share your information for any other purpose with your explicit consent.</li>
      </ul>

      <h2>4. Data Security</h2>
      <p>We implement industry-standard security measures to protect your personal information, including:</p>
      <ul>
        <li>256-bit SSL/TLS encryption for all data in transit</li>
        <li>AES-256 encryption for sensitive data at rest</li>
        <li>Regular security audits and penetration testing</li>
        <li>Role-based access controls for internal data access</li>
        <li>PCI-DSS compliant payment processing through certified partners</li>
        <li>Automated threat detection and fraud monitoring systems</li>
      </ul>
      <p>While we strive to use commercially acceptable means to protect your data, no method of transmission over the Internet or electronic storage is 100% secure. We cannot guarantee absolute security.</p>

      <h2>5. Data Retention</h2>
      <p>We retain your personal information for as long as your account is active or as needed to provide services. Specific retention periods include:</p>
      <ul>
        <li><strong>Account Data:</strong> Retained until you delete your account, plus 30 days for backup recovery purposes.</li>
        <li><strong>Property Listings:</strong> Retained for 90 days after deactivation for potential reactivation, then permanently deleted.</li>
        <li><strong>Transaction Records:</strong> Retained for 7 years as required by Indian tax and financial regulations.</li>
        <li><strong>Communications:</strong> Chat messages and support tickets are retained for 2 years after the last interaction.</li>
        <li><strong>Usage Analytics:</strong> Anonymized usage data may be retained indefinitely for analytical purposes.</li>
      </ul>

      <h2>6. Your Rights</h2>
      <p>Under applicable data protection laws, you have the following rights regarding your personal information:</p>
      <ul>
        <li><strong>Access:</strong> You can request a copy of the personal data we hold about you.</li>
        <li><strong>Correction:</strong> You can request correction of inaccurate or incomplete data through your account settings or by contacting us.</li>
        <li><strong>Deletion:</strong> You can request deletion of your personal data, subject to our legal retention obligations.</li>
        <li><strong>Portability:</strong> You can request your data in a structured, commonly used, machine-readable format.</li>
        <li><strong>Objection:</strong> You can object to processing of your data for marketing purposes at any time.</li>
        <li><strong>Withdrawal of Consent:</strong> You can withdraw consent for data processing where consent was the legal basis.</li>
      </ul>
      <p>To exercise any of these rights, contact our Data Protection Officer at privacy@stayrent.com. We will respond to your request within 30 days.</p>

      <h2>7. Cookies Policy</h2>
      <p>We use the following types of cookies:</p>
      <ul>
        <li><strong>Essential Cookies:</strong> Required for the Platform to function, including session management and authentication. These cannot be disabled.</li>
        <li><strong>Functional Cookies:</strong> Remember your preferences, language settings, and search history to personalize your experience.</li>
        <li><strong>Analytics Cookies:</strong> Help us understand how users interact with the Platform, which features are most used, and where we can improve.</li>
        <li><strong>Marketing Cookies:</strong> Used to deliver relevant advertisements and track campaign effectiveness. These are only set with your consent.</li>
      </ul>
      <p>You can manage cookie preferences through your browser settings. Disabling essential cookies may affect Platform functionality.</p>

      <h2>8. Children's Privacy</h2>
      <p>StayRent is not intended for users under the age of 18. We do not knowingly collect personal information from children under 18. If we learn that we have collected data from a child under 18, we will delete it promptly. If you believe a child has provided us with personal information, please contact us immediately.</p>

      <h2>9. Third-Party Links</h2>
      <p>The Platform may contain links to third-party websites or services. We are not responsible for the privacy practices or content of these third parties. We encourage you to review the privacy policies of any third-party sites you visit.</p>

      <h2>10. Changes to This Policy</h2>
      <p>We may update this Privacy Policy from time to time. Material changes will be communicated via email or in-platform notification at least 15 days before the effective date. The "Last Updated" date at the top of this page indicates the most recent revision. Your continued use of the Platform after the effective date constitutes acceptance of the updated policy.</p>

      <h2>11. Contact Us</h2>
      <p>For questions about this Privacy Policy or our data practices, contact us at:</p>
      <p><strong>Data Protection Officer</strong><br>
      StayRent Technologies Pvt. Ltd.<br>
      Email: privacy@stayrent.com<br>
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