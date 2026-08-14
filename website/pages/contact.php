<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Contact Us - StayRent</title>
  <meta name="description" content="Get in touch with StayRent. Reach out for support, partnerships, feedback, or any questions about our rental platform.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=4">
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
      <li><a href="contact.php" style="color:#fff;">Contact</a></li>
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

<!-- PAGE HEADER -->
<div class="page-header">
  <div class="container">
    <h1>Contact Us</h1>
    <p>We would love to hear from you. Reach out for support, feedback, partnerships, or just to say hello.</p>
  </div>
</div>

<!-- CONTACT SECTION -->
<section class="section">
  <div class="container">
    <div class="map-placeholder reveal">
      <i class="fas fa-map-marked-alt"></i>
      <p>StayRent Headquarters, Koramangala, Bangalore 560034</p>
    </div>
    <div class="contact-full-grid">
      <div>
        <div class="contact-form reveal">
          <h3 style="font-size:1.4rem;font-weight:700;color:#fff;margin-bottom:25px;">Send Us a Message</h3>
          <form id="contactForm">
            <div class="form-row">
              <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name" placeholder="Your full name" required>
              </div>
              <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" placeholder="you@example.com" required>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="tel" id="phone" name="phone" placeholder="+91 98765 43210">
              </div>
              <div class="form-group">
                <label for="subject">Subject</label>
                <select id="subject" name="subject" required>
                  <option value="">Select a subject</option>
                  <option value="general">General Inquiry</option>
                  <option value="support">Technical Support</option>
                  <option value="billing">Billing Question</option>
                  <option value="partnership">Partnership</option>
                  <option value="feedback">Feedback</option>
                  <option value="report">Report an Issue</option>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label for="message">Your Message</label>
              <textarea id="message" name="message" placeholder="Tell us how we can help..." required></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-paper-plane"></i> Send Message</button>
          </form>
        </div>
      </div>
      <div>
        <div class="contact-info-cards">
          <div class="contact-info-card reveal" data-delay="0">
            <div class="contact-info-icon"><i class="fas fa-envelope"></i></div>
            <div>
              <h4>Email Us</h4>
              <p>support@stayrent.com</p>
              <p>partnerships@stayrent.com</p>
            </div>
          </div>
          <div class="contact-info-card reveal" data-delay="100">
            <div class="contact-info-icon"><i class="fas fa-phone-alt"></i></div>
            <div>
              <h4>Call Us</h4>
              <p>+91 1800-123-4567 (Toll Free)</p>
              <p>+91 80 4567 8901</p>
            </div>
          </div>
          <div class="contact-info-card reveal" data-delay="200">
            <div class="contact-info-icon"><i class="fas fa-map-marker-alt"></i></div>
            <div>
              <h4>Visit Us</h4>
              <p>StayRent Technologies Pvt. Ltd.</p>
              <p>4th Floor, Koramangala 80 Feet Road</p>
              <p>Bangalore 560034, India</p>
            </div>
          </div>
        </div>

        <div class="working-hours reveal" data-delay="300">
          <h4><i class="fas fa-clock" style="color:#4F46E5;margin-right:8px;"></i> Working Hours</h4>
          <ul>
            <li><span>Monday - Friday</span><span>9:00 AM - 7:00 PM</span></li>
            <li><span>Saturday</span><span>10:00 AM - 5:00 PM</span></li>
            <li><span>Sunday</span><span>Closed</span></li>
            <li><span>Emergency Helpline</span><span style="color:#2DD4BF;font-weight:600;">24/7 Available</span></li>
          </ul>
        </div>

        <div class="social-links reveal" data-delay="400" style="margin-top:25px;">
          <a href="#" class="social-link" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
          <a href="#" class="social-link" aria-label="Twitter"><i class="fab fa-twitter"></i></a>
          <a href="#" class="social-link" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
          <a href="#" class="social-link" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
          <a href="#" class="social-link" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
        </div>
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
      <div class="footer-social">
        <a href="#"><i class="fab fa-twitter"></i></a>
        <a href="#"><i class="fab fa-instagram"></i></a>
        <a href="#"><i class="fab fa-linkedin-in"></i></a>
        <a href="#"><i class="fab fa-youtube"></i></a>
      </div>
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

  <script src="/assets/js/route.js?v=1"></script>
  <script src="/assets/js/premium.js"></script>
  <script src="/assets/js/page.js"></script>
</body>
</html>