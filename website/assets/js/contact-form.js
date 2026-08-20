/**
 * StayRent — Homepage Contact Form
 * Handles client-side validation and submission to /api/contact.php
 */
(function () {
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('contactHomeForm');
    if (!form) return;

    var submitBtn = document.getElementById('contactSubmitBtn');
    var errorDiv = document.getElementById('contactFormError');
    var successDiv = document.getElementById('contactFormSuccess');
    var sendAnotherBtn = document.getElementById('contactSendAnother');
    var sending = false;

    function showError(msg) {
      if (errorDiv) { errorDiv.textContent = msg; errorDiv.style.display = 'block'; }
    }
    function clearError() {
      if (errorDiv) { errorDiv.textContent = ''; errorDiv.style.display = 'none'; }
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      clearError();
      if (sending) return;

      var name = document.getElementById('contactName').value.trim();
      var email = document.getElementById('contactEmail').value.trim();
      var phone = document.getElementById('contactPhone').value.trim();
      var subject = document.getElementById('contactSubject').value;
      var message = document.getElementById('contactMessage').value.trim();

      if (name.length < 2) { showError('Please enter your full name.'); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showError('Please enter a valid email address.'); return; }
      if (!subject) { showError('Please select a subject.'); return; }
      if (message.length < 10) { showError('Message must be at least 10 characters.'); return; }
      if (phone && !/^[0-9+\-\s]{7,20}$/.test(phone)) { showError('Please enter a valid phone number.'); return; }

      sending = true;
      submitBtn.classList.add('btn-loading');
      submitBtn.disabled = true;

      var body = { name: name, email: email, subject: subject, message: message };
      if (phone) body.phone = phone;

      fetch('/api/contact.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body)
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.success) {
          form.style.display = 'none';
          if (successDiv) successDiv.style.display = 'block';
        } else {
          var msg = res.message || 'Failed to send message. Please try again.';
          if (res.errors) {
            var keys = Object.keys(res.errors);
            if (keys.length > 0) msg = res.errors[keys[0]];
          }
          showError(msg);
        }
      })
      .catch(function () {
        showError('Network error. Please check your connection and try again.');
      })
      .finally(function () {
        sending = false;
        submitBtn.classList.remove('btn-loading');
        submitBtn.disabled = false;
      });
    });

    if (sendAnotherBtn) {
      sendAnotherBtn.addEventListener('click', function () {
        form.reset();
        form.style.display = 'block';
        if (successDiv) successDiv.style.display = 'none';
        clearError();
      });
    }
  });
})();
