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
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/page.css?v=3">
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
                <select id="subject" name="subject" required class="cd-sr" style="display:none!important" tabindex="-1" aria-hidden="true" disabled>
                  <option value="">Select a subject</option>
                  <option value="general">General Inquiry</option>
                  <option value="support">Technical Support</option>
                  <option value="billing">Billing Question</option>
                  <option value="partnership">Partnership</option>
                  <option value="feedback">Feedback</option>
                  <option value="report">Report an Issue</option>
                </select>
                <input type="hidden" id="subjectHidden" name="subject">
                <div class="cd-select" id="subjectSelect">
                  <button type="button" class="cd-trigger" id="subjectTrigger" aria-haspopup="listbox" aria-expanded="false" aria-label="Subject">
                    <span class="cd-trigger-text">Select a subject</span>
                    <i class="fas fa-chevron-down cd-chevron" aria-hidden="true"></i>
                  </button>
                  <div class="cd-options" id="subjectOptions" role="listbox" aria-label="Subject">
                    <div class="cd-list">
                      <button type="button" class="cd-option sel" role="option" aria-selected="true" data-value=""><i class="fas fa-check cd-check" aria-hidden="true"></i>Select a subject</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="general"><i class="fas fa-check cd-check" aria-hidden="true"></i>General Inquiry</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="support"><i class="fas fa-check cd-check" aria-hidden="true"></i>Technical Support</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="billing"><i class="fas fa-check cd-check" aria-hidden="true"></i>Billing Question</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="partnership"><i class="fas fa-check cd-check" aria-hidden="true"></i>Partnership</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="feedback"><i class="fas fa-check cd-check" aria-hidden="true"></i>Feedback</button>
                      <button type="button" class="cd-option" role="option" aria-selected="false" data-value="report"><i class="fas fa-check cd-check" aria-hidden="true"></i>Report an Issue</button>
                    </div>
                  </div>
                </div>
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
            <li><span>Emergency Helpline</span><span style="color:#2DD4BF;font-weight:600;">Priority Support</span></li>
          </ul>
        </div>

        <div id="pageSocialLinks" class="social-links reveal" data-delay="400" style="margin-top:25px;display:flex;gap:14px"></div>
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
  <script>
  /* ─── Custom accessible subject dropdown (Contact Us) ─── */
  (function () {
    function q(s, p) { return (p || document).querySelector(s); }

    var select = q("#subject");
    var hidden = q("#subjectHidden");
    var root = q("#subjectSelect");
    var trigger = q("#subjectTrigger");
    var optionsBox = q("#subjectOptions");
    var triggerText = q(".cd-trigger-text", trigger);
    var options = optionsBox ? Array.prototype.slice.call(optionsBox.querySelectorAll(".cd-option")) : [];
    var selIndex = 0;

    if (!select || !root || !trigger || !optionsBox || !options.length) return;

    function syncVisual() {
      var v = select.value;
      var changed = false;
      for (var i = 0; i < options.length; i++) {
        var on = options[i].getAttribute("data-value") === v;
        if (on) selIndex = i;
        options[i].classList.toggle("sel", on);
        options[i].setAttribute("aria-selected", on ? "true" : "false");
        var checked = q(".cd-check", options[i]);
        if (checked) checked.style.visibility = on ? "visible" : "hidden";
        if (on) { triggerText.textContent = options[i].textContent; changed = true; }
      }
      if (!changed) { triggerText.textContent = options[0].textContent; selIndex = 0; }
      trigger.setAttribute("aria-invalid", v ? "false" : "true");
      root.classList.toggle("error", !v);
    }

    function open() {
      optionsBox.classList.add("open");
      root.classList.add("open");
      trigger.setAttribute("aria-expanded", "true");
      var active = options[selIndex];
      options.forEach(function (o) { o.classList.remove("hover"); });
      active.classList.add("hover");
      if (active.scrollIntoView && active.scrollIntoView instanceof Function) {
        active.scrollIntoView({ block: "nearest" });
      }
    }

    function close() {
      optionsBox.classList.remove("open");
      root.classList.remove("open");
      trigger.setAttribute("aria-expanded", "false");
    }

    function toggle() {
      if (root.classList.contains("open")) close();
      else open();
    }

    function pick(opt, focus) {
      select.disabled = false;
      select.value = opt.getAttribute("data-value");
      select.disabled = true;
      syncVisual();
      close();
      if (focus === false) return;
      select.dispatchEvent(new Event("change", { bubbles: true }));
      trigger.focus();
    }

    trigger.addEventListener("click", function (e) {
      e.stopPropagation();
      toggle();
    });
    trigger.addEventListener("keydown", function (e) {
      if (root.classList.contains("open")) {
        if (e.key === "ArrowDown") {
          e.preventDefault();
          if (selIndex < options.length - 1) { selIndex++; }
          var o = options[selIndex];
          options.forEach(function (x) { x.classList.remove("hover"); });
          o.classList.add("hover");
          o.scrollIntoView({ block: "nearest" });
        } else if (e.key === "ArrowUp") {
          e.preventDefault();
          if (selIndex > 0) { selIndex--; }
          var p = options[selIndex];
          options.forEach(function (x) { x.classList.remove("hover"); });
          p.classList.add("hover");
          p.scrollIntoView({ block: "nearest" });
        } else if (e.key === "Escape") {
          e.preventDefault();
          close();
        } else if (e.key === "Tab") {
          close();
        }
      } else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        open();
      }
    });

    options.forEach(function (opt) {
      opt.addEventListener("click", function (e) {
        e.stopPropagation();
        pick(opt, true);
      });
      opt.addEventListener("pointerover", function () {
        options.forEach(function (x) { x.classList.remove("hover"); });
        opt.classList.add("hover");
      });
      opt.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); pick(opt, true); }
        else if (e.key === "Escape") { close(); trigger.focus(); }
        else if (e.key === "Tab") { pick(opt, false); }
      });
    });

    document.addEventListener("pointerdown", function (e) {
      if (root.contains(e.target)) return;
      close();
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") close();
    });

    var form = select.form;
    if (form) {
      form.addEventListener("reset", function () {
        select.disabled = false;
        setTimeout(function () {
          select.disabled = true;
          syncVisual();
        }, 0);
      });
    }

    syncVisual();
  })();
  </script>
</body>
</html>