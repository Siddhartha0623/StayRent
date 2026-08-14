<?php
/**
 * StayRent Admin - Login
 *
 * Session security:
 * - HttpOnly, SameSite=Strict cookies
 * - session_regenerate_id() after successful login (prevents session fixation)
 * - Brute-force: max 5 attempts per 15 minutes per email
 */

// Configure session security BEFORE session_start()
require_once __DIR__ . '/../config/database.php';
require_once dirname(__DIR__, 2) . '/api/helpers/env.php';

ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');
if (env('APP_ENV', 'development') === 'production') {
    ini_set('session.cookie_secure', 1);
}
ini_set('session.use_strict_mode', 1);
session_start();

if (isset($_SESSION['admin_id']) && $_SESSION['admin_role'] === 'admin') {
    header('Location: /admin/dashboard');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        try {
            $pdo = db();

            // Brute-force protection: max 5 attempts per 15 min per email
            $attemptsKey = 'login_attempts_' . md5(strtolower($email));
            if (!isset($_SESSION[$attemptsKey])) {
                $_SESSION[$attemptsKey] = ['count' => 0, 'first_at' => time()];
            }
            $attempts = &$_SESSION[$attemptsKey];

            // Reset counter after 15 minutes
            if (time() - $attempts['first_at'] > 900) {
                $attempts = ['count' => 0, 'first_at' => time()];
            }

            if ($attempts['count'] >= 5) {
                $error = 'Too many failed attempts. Please try again in 15 minutes.';
            } else {
                $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = :email AND role = 'admin' LIMIT 1");
                $stmt->execute([':email' => $email]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password_hash'])) {
                    // Reset attempts on success
                    unset($_SESSION[$attemptsKey]);

                    if (!$admin['is_active']) {
                        $error = 'Your account is inactive.';
                    } else {
                        // Regenerate session ID to prevent session fixation
                        session_regenerate_id(true);

                        $_SESSION['admin_id'] = $admin['id'];
                        $_SESSION['admin_name'] = $admin['full_name'];
                        $_SESSION['admin_email'] = $admin['email'];
                        $_SESSION['admin_role'] = $admin['role'];
                        $_SESSION['login_time'] = time();

                        $logStmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (:admin_id, 'login', 'auth', 0, :details, :ip, NOW())");
                        $logStmt->execute([':admin_id' => $admin['id'], ':details' => json_encode(['message' => 'Admin logged in']), ':ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);

                        header('Location: /admin/dashboard');
                        exit;
                    }
                } else {
                    $attempts['count']++;
                    $error = 'Invalid email or password.';
                }
            }
        } catch (PDOException $e) {
            $error = 'Database error. Please try again.';
        } catch (Exception $e) {
            $error = 'An error occurred. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StayRent Admin - Login</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏠</text></svg>">
    <script>
        (function(){
            var t=localStorage.getItem('theme');
            if(t==='dark'){document.documentElement.setAttribute('data-theme','dark');}
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="/admin/assets/css/style.css" rel="stylesheet">
</head>
<body class="login-page">
  <div class="login-wrapper">
    <div class="login-card">
      <div class="login-header">
        <div class="login-logo">
          <i class="fas fa-house-chimney"></i>
        </div>
        <h3>Welcome Back</h3>
        <p>Sign in to your admin dashboard</p>
        <button class="theme-toggle" onclick="toggleTheme()" title="Toggle dark mode" style="position:absolute;top:20px;right:20px;">
          <i class="fas fa-sun icon-sun"></i>
          <i class="fas fa-moon icon-moon"></i>
        </button>
      </div>
      
      <?php if (!empty($error)): ?>
      <div class="alert alert-danger" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
      </div>
      <?php endif; ?>
      
      <form method="POST" action="">
        <div class="form-group mb-3">
          <label class="form-label">Email Address</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
            <input type="email" class="form-control" name="email" placeholder="admin@stayrent.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
          </div>
        </div>
        
        <div class="form-group mb-3">
          <label class="form-label">Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-lock"></i></span>
            <input type="password" class="form-control" name="password" id="password" placeholder="Enter your password" required>
            <button class="input-group-text" type="button" onclick="togglePassword()" style="cursor:pointer;">
              <i class="fas fa-eye" id="toggleIcon"></i>
            </button>
          </div>
        </div>
        
        <button type="submit" class="btn btn-primary w-100" style="padding: 12px; border-radius: var(--radius, 10px); font-weight: 600;">
          <i class="fas fa-sign-in-alt me-2"></i>Sign In
        </button>
      </form>
    </div>
  </div>
  
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function togglePassword() {
      var p = document.getElementById('password');
      var i = document.getElementById('toggleIcon');
      if (p.type === 'password') { p.type = 'text'; i.classList.replace('fa-eye','fa-eye-slash'); }
      else { p.type = 'password'; i.classList.replace('fa-eye-slash','fa-eye'); }
    }
    function toggleTheme() {
      var h = document.documentElement;
      var c = h.getAttribute('data-theme');
      var n = c === 'dark' ? 'light' : 'dark';
      if (n === 'light') { h.removeAttribute('data-theme'); } else { h.setAttribute('data-theme', n); }
      localStorage.setItem('theme', n);
    }
    document.addEventListener('DOMContentLoaded', function() { document.body.classList.add('theme-loaded'); });
  </script>
</body>
</html>
