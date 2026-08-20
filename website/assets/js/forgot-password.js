/**
 * StayRent — Forgot Password page logic
 * POSTs to /api/auth/forgot-password.php
 */
(function () {
  var API = '/api';
  function apiUrl(p) { return API + p; }

  var form = document.getElementById('forgotForm');
  var errorMsg = document.getElementById('errorMsg');
  var submitBtn = document.getElementById('submitBtn');
  var btnText = document.getElementById('btnText');
  var formState = document.getElementById('formState');
  var successState = document.getElementById('successState');
  var devTokenBox = document.getElementById('devTokenBox');

  if (!form) return;

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorMsg.style.display = 'none';

    var email = (document.getElementById('email').value || '').trim();
    if (!email) {
      errorMsg.textContent = 'Please enter your email address.';
      errorMsg.style.display = 'block';
      return;
    }

    var original = btnText.textContent;
    submitBtn.disabled = true;
    btnText.innerHTML = '<span class="spinner"></span> Sending...';

    fetch(apiUrl('/auth/forgot-password.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: email })
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.body.success) {
          formState.style.display = 'none';
          successState.style.display = 'block';

          // Show dev reset token if present (dev mode only)
          var data = res.body.data;
          if (data && data.dev_reset_token && location.hostname === "localhost") {
            devTokenBox.style.display = 'block';
            devTokenBox.innerHTML =
              '<strong>DEV MODE:</strong> Reset token: <code>' + data.dev_reset_token + '</code><br>' +
              '<a href="' + (data.dev_reset_url || '#') + '">Open reset page with this token</a>';
          }
        } else {
          // Generic message — still show success to prevent enumeration
          formState.style.display = 'none';
          successState.style.display = 'block';
        }
      })
      .catch(function () {
        submitBtn.disabled = false;
        btnText.textContent = original;
        errorMsg.textContent = 'Connection error. Please check your network and try again.';
        errorMsg.style.display = 'block';
      });
  });
})();
