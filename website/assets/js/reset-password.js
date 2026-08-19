/**
 * StayRent — Reset Password page logic
 * Reads token from URL, POSTs to /api/auth/reset-password.php
 */
(function () {
  var API = '/api';
  function apiUrl(p) { return API + p; }

  var params = new URLSearchParams(window.location.search);
  var token = params.get('token') || '';

  var form = document.getElementById('resetForm');
  var errorMsg = document.getElementById('errorMsg');
  var submitBtn = document.getElementById('submitBtn');
  var btnText = document.getElementById('btnText');
  var formState = document.getElementById('formState');
  var successState = document.getElementById('successState');
  var errorState = document.getElementById('errorState');
  var errorTitle = document.getElementById('errorTitle');
  var errorDesc = document.getElementById('errorDesc');

  // If no token in URL, show error immediately
  if (!token || token.length !== 64 || !/^[a-f0-9]+$/.test(token)) {
    formState.style.display = 'none';
    errorState.style.display = 'block';
    errorTitle.textContent = 'Invalid Link';
    errorDesc.textContent = 'This password reset link is invalid. Please request a new one from the forgot password page.';
    return;
  }

  if (!form) return;

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorMsg.style.display = 'none';

    var password = document.getElementById('password').value;
    var passwordConfirm = document.getElementById('password_confirm').value;

    if (!password || password.length < 8) {
      errorMsg.textContent = 'Password must be at least 8 characters.';
      errorMsg.style.display = 'block';
      return;
    }
    if (password !== passwordConfirm) {
      errorMsg.textContent = 'Passwords do not match.';
      errorMsg.style.display = 'block';
      return;
    }

    var original = btnText.textContent;
    submitBtn.disabled = true;
    btnText.innerHTML = '<span class="spinner"></span> Resetting...';

    fetch(apiUrl('/auth/reset-password.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        token: token,
        password: password,
        password_confirm: passwordConfirm
      })
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.status === 200 && res.body.success) {
          formState.style.display = 'none';
          successState.style.display = 'block';
        } else {
          // Map error codes to user-friendly messages
          var msg = res.body.message || 'Failed to reset password.';
          if (res.status === 404) {
            formState.style.display = 'none';
            errorState.style.display = 'block';
            errorTitle.textContent = 'Invalid Token';
            errorDesc.textContent = msg;
          } else if (res.status === 410) {
            formState.style.display = 'none';
            errorState.style.display = 'block';
            errorTitle.textContent = 'Token Expired';
            errorDesc.textContent = msg;
          } else if (res.status === 429) {
            errorMsg.textContent = 'Too many attempts. Please wait a few minutes and try again.';
            errorMsg.style.display = 'block';
            submitBtn.disabled = false;
            btnText.textContent = original;
          } else if (res.body.errors) {
            var keys = Object.keys(res.body.errors);
            var errMsg = '';
            for (var i = 0; i < keys.length; i++) errMsg += (errMsg ? ' ' : '') + res.body.errors[keys[i]];
            errorMsg.textContent = errMsg;
            errorMsg.style.display = 'block';
            submitBtn.disabled = false;
            btnText.textContent = original;
          } else {
            errorMsg.textContent = msg;
            errorMsg.style.display = 'block';
            submitBtn.disabled = false;
            btnText.textContent = original;
          }
        }
      })
      .catch(function () {
        submitBtn.disabled = false;
        btnText.textContent = original;
        errorMsg.textContent = 'Connection error. Please check your network and try again.';
        errorMsg.style.display = 'block';
      });
  });

  // Password visibility toggle
  window.togglePw = function (id, el) {
    var input = document.getElementById(id);
    if (!input) return;
    var icon = el.querySelector('i');
    if (input.type === 'password') {
      input.type = 'text';
      icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
      input.type = 'password';
      icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
  };
})();
