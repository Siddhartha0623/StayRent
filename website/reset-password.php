<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password — StayRent</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/page.css?v=1">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background: #0B1020; color: #e2e8f0; min-height: 100vh;
      display: flex; align-items: center; justify-content: center;
    }
    .auth-card {
      width: 100%; max-width: 440px; margin: 40px 20px;
      background: rgba(30,41,59,0.7); border: 1px solid rgba(255,255,255,0.08);
      border-radius: 16px; padding: 40px 32px;
      backdrop-filter: blur(12px);
    }
    .auth-card h1 { font-size: 1.5rem; font-weight: 700; color: #fff; margin-bottom: 8px; }
    .auth-card .subtitle { color: #94a3b8; font-size: 0.9rem; line-height: 1.5; margin-bottom: 28px; }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; font-size: 0.85rem; font-weight: 500; color: #cbd5e1; margin-bottom: 6px; }
    .form-group input {
      width: 100%; padding: 12px 16px; border-radius: 10px;
      border: 1px solid rgba(255,255,255,0.12); background: rgba(15,23,42,0.6);
      color: #e2e8f0; font-size: 0.95rem; outline: none; transition: border-color 0.2s;
    }
    .form-group input:focus { border-color: #4F46E5; }
    .form-group input::placeholder { color: #64748b; }
    .form-group .hint { font-size: 0.78rem; color: #64748b; margin-top: 4px; }
    .btn-primary {
      width: 100%; padding: 14px; border: none; border-radius: 10px;
      background: #4F46E5; color: #fff; font-size: 1rem; font-weight: 600;
      cursor: pointer; transition: background 0.2s; display: flex; align-items: center; justify-content: center; gap: 8px;
    }
    .btn-primary:hover { background: #4338ca; }
    .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
    .btn-primary .spinner {
      width: 18px; height: 18px; border: 2px solid rgba(255,255,255,0.3);
      border-top-color: #fff; border-radius: 50%; animation: spin 0.6s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    .error-msg { color: #f87171; font-size: 0.85rem; margin-bottom: 16px; display: none; }
    .field-error { color: #f87171; font-size: 0.8rem; margin-top: 4px; display: none; }
    .success-box { text-align: center; display: none; }
    .success-box .icon { font-size: 3rem; color: #34d399; margin-bottom: 16px; }
    .success-box h2 { font-size: 1.25rem; color: #fff; margin-bottom: 12px; }
    .success-box p { color: #94a3b8; font-size: 0.9rem; line-height: 1.6; margin-bottom: 24px; }
    .error-box { text-align: center; display: none; }
    .error-box .icon { font-size: 3rem; color: #f87171; margin-bottom: 16px; }
    .error-box h2 { font-size: 1.25rem; color: #fff; margin-bottom: 12px; }
    .error-box p { color: #94a3b8; font-size: 0.9rem; line-height: 1.6; margin-bottom: 24px; }
    .back-link { color: #4F46E5; font-size: 0.9rem; text-decoration: none; font-weight: 500; }
    .back-link:hover { text-decoration: underline; }
    .password-toggle {
      position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
      color: #64748b; cursor: pointer; font-size: 0.9rem;
    }
    .input-wrap { position: relative; }
  </style>
</head>
<body>
  <div class="auth-card">
    <!-- Form state -->
    <div id="formState">
      <h1>Reset Password</h1>
      <p class="subtitle">Enter your new password below.</p>

      <div class="error-msg" id="errorMsg"></div>

      <form id="resetForm">
        <div class="form-group">
          <label for="password">New Password</label>
          <div class="input-wrap">
            <input type="password" id="password" name="password" placeholder="Enter new password" required minlength="8" autocomplete="new-password">
            <span class="password-toggle" onclick="togglePw('password',this)"><i class="fas fa-eye"></i></span>
          </div>
          <p class="hint">Minimum 8 characters with uppercase, lowercase, and a number.</p>
        </div>
        <div class="form-group">
          <label for="password_confirm">Confirm Password</label>
          <div class="input-wrap">
            <input type="password" id="password_confirm" name="password_confirm" placeholder="Re-enter password" required autocomplete="new-password">
            <span class="password-toggle" onclick="togglePw('password_confirm',this)"><i class="fas fa-eye"></i></span>
          </div>
        </div>
        <button type="submit" class="btn-primary" id="submitBtn">
          <span id="btnText">Reset Password</span>
        </button>
      </form>
    </div>

    <!-- Success state -->
    <div class="success-box" id="successState">
      <div class="icon"><i class="fas fa-check-circle"></i></div>
      <h2>Password Reset!</h2>
      <p>Your password has been successfully reset. You can now login with your new password.</p>
      <a href="/" class="back-link">Go to Login <i class="fas fa-arrow-right"></i></a>
    </div>

    <!-- Error state (expired/invalid token) -->
    <div class="error-box" id="errorState">
      <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
      <h2 id="errorTitle">Invalid Token</h2>
      <p id="errorDesc">This reset link is invalid or has expired. Please request a new one.</p>
      <a href="/forgot-password" class="back-link">Request New Link <i class="fas fa-arrow-right"></i></a>
    </div>
  </div>

  <script src="/assets/js/reset-password.js?v=1"></script>
</body>
</html>
