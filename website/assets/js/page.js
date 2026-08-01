/* StayRent — Subpage interactivity (mobile nav, back-to-top, contact + newsletter forms).
   Uses var / plain functions for maximum browser compatibility. */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  /* ─── Mobile nav toggle ─── */
  var toggle = q("#navToggle");
  var menu = q("#navMenuMobile");
  if (toggle && menu) {
    toggle.addEventListener("click", function () {
      var open = menu.classList.toggle("open");
      toggle.innerHTML = open ? '<i class="fas fa-times"></i>' : '<i class="fas fa-bars"></i>';
    });
    menu.addEventListener("click", function (e) {
      if (e.target.closest("a")) {
        menu.classList.remove("open");
        toggle.innerHTML = '<i class="fas fa-bars"></i>';
      }
    });
  }

  /* ─── Back to top ─── */
  var backBtn = q("#backToTop");
  if (backBtn) {
    var ticking = false;
    function onScroll() {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(function () {
        var sy = window.pageYOffset || document.documentElement.scrollTop;
        if (sy > 400) backBtn.classList.add("show");
        else backBtn.classList.remove("show");
        ticking = false;
      });
    }
    window.addEventListener("scroll", onScroll);
    backBtn.addEventListener("click", function () {
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
  }

  /* ─── Contact form ─── */
  var contactForm = q("#contactForm");
  if (contactForm) {
    function fieldError(field, message) {
      var wrap = field.closest(".form-group") || field.parentNode;
      var el = wrap.querySelector(".field-error");
      if (el) el.remove();
      if (!message) { field.style.borderColor = ""; return; }
      field.style.borderColor = "#EF4444";
      var err = document.createElement("span");
      err.className = "field-error";
      err.style.color = "#EF4444";
      err.style.fontSize = "0.8rem";
      err.style.marginTop = "5px";
      err.style.display = "block";
      err.textContent = message;
      wrap.appendChild(err);
    }

    contactForm.addEventListener("submit", function (e) {
      e.preventDefault();
      var submitBtn = contactForm.querySelector('button[type="submit"]');
      if (submitBtn.disabled) return;

      var nameEl = q("#name", contactForm);
      var emailEl = q("#email", contactForm);
      var phoneEl = q("#phone", contactForm);
      var subjectEl = q("#subject", contactForm);
      var messageEl = q("#message", contactForm);
      var submitError = contactForm.querySelector(".form-submit-error");

      fieldError(nameEl); fieldError(emailEl); fieldError(phoneEl); fieldError(subjectEl); fieldError(messageEl);
      if (submitError) submitError.remove();

      var valid = true;
      if (!nameEl || !nameEl.value.trim()) { if (nameEl) fieldError(nameEl, "Please enter your full name"); valid = false; }
      if (!emailEl || !emailEl.value.trim()) { if (emailEl) fieldError(emailEl, "Email is required"); valid = false; }
      else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value.trim())) { fieldError(emailEl, "Please enter a valid email"); valid = false; }
      if (!subjectEl || !subjectEl.value) { if (subjectEl) fieldError(subjectEl, "Please select a subject"); valid = false; }
      if (!messageEl || !messageEl.value.trim()) { if (messageEl) fieldError(messageEl, "Please enter your message"); valid = false; }
      else if (messageEl.value.trim().length < 10) { fieldError(messageEl, "Message must be at least 10 characters"); valid = false; }
      if (phoneEl && phoneEl.value.trim() && !/^[0-9+\-\s]{7,20}$/.test(phoneEl.value.trim())) { fieldError(phoneEl, "Please enter a valid phone number"); valid = false; }
      if (!valid) return;

      var originalHTML = submitBtn.innerHTML;
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
      submitBtn.disabled = true;

      fetch("/api/contact.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: nameEl.value.trim(),
          email: emailEl.value.trim(),
          phone: phoneEl ? phoneEl.value.trim() : "",
          subject: subjectEl.value,
          message: messageEl.value.trim()
        })
      }).then(function (res) {
        return res.json().then(function (data) { return { ok: res.ok, body: data }; });
      }).then(function (result) {
        if (result.ok) {
          submitBtn.innerHTML = '<i class="fas fa-check"></i> Message Sent!';
          submitBtn.style.background = "linear-gradient(135deg, #10B981, #059669)";
          contactForm.reset();
        } else {
          submitBtn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Try Again';
          submitBtn.style.background = "linear-gradient(135deg, #EF4444, #DC2626)";
          var msg = result.body && result.body.message ? result.body.message : "Something went wrong. Please try again.";
          var err = document.createElement("p");
          err.className = "form-submit-error";
          err.textContent = msg;
          contactForm.appendChild(err);
        }
        setTimeout(function () {
          submitBtn.innerHTML = originalHTML;
          submitBtn.style.background = "";
          submitBtn.disabled = false;
        }, 3000);
      }).catch(function () {
        submitBtn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Try Again';
        submitBtn.style.background = "linear-gradient(135deg, #EF4444, #DC2626)";
        setTimeout(function () {
          submitBtn.innerHTML = originalHTML;
          submitBtn.style.background = "";
          submitBtn.disabled = false;
        }, 3000);
      });
    });
  }

  /* ─── Newsletter form ─── */
  var newsletterForm = q(".newsletter-form");
  if (newsletterForm) {
    newsletterForm.addEventListener("submit", function (e) {
      e.preventDefault();
      var input = newsletterForm.querySelector("input");
      var btn = newsletterForm.querySelector("button");
      if (!input || !btn || btn.disabled) return;

      var email = input.value.trim();
      if (!email) { input.style.borderColor = "#EF4444"; return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        input.style.borderColor = "#EF4444";
        input.setAttribute("title", "Please enter a valid email");
        return;
      }
      input.style.borderColor = "";

      var originalHTML = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
      btn.disabled = true;

      fetch("/api/newsletter.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email: email })
      }).then(function (res) { return res.json(); }).then(function (data) {
        var ok = data && data.success;
        btn.innerHTML = ok ? '<i class="fas fa-check"></i>' : '<i class="fas fa-exclamation-triangle"></i>';
        btn.style.background = ok ? "linear-gradient(135deg, #10B981, #059669)" : "linear-gradient(135deg, #EF4444, #DC2626)";
        if (ok) input.value = "";
        setTimeout(function () {
          btn.innerHTML = originalHTML;
          btn.style.background = "";
          btn.disabled = false;
        }, 2500);
      }).catch(function () {
        btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
        btn.style.background = "linear-gradient(135deg, #EF4444, #DC2626)";
        setTimeout(function () {
          btn.innerHTML = originalHTML;
          btn.style.background = "";
          btn.disabled = false;
        }, 2500);
      });
    });
  }
})();
