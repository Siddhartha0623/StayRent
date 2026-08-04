<?php
/**
 * StayRent Service Provider Portal - Login
 */
require_once __DIR__ . '/../includes/init.php';

// Already logged in as a provider? Go to dashboard.
if (svc_user() && svc_provider()) {
    header('Location: /services/dashboard.php');
    exit;
}

$notice = '';
$noticeType = 'info';
if (isset($_GET['timeout'])) {
    $notice = 'Your session expired. Please login again.';
    $noticeType = 'warn';
} elseif (isset($_GET['setup'])) {
    $notice = 'Please complete your provider profile to continue.';
    $noticeType = 'warn';
} elseif (isset($_GET['suspended'])) {
    $notice = 'Your account has been suspended. Contact support.';
    $noticeType = 'error';
} elseif (isset($_GET['logged_out'])) {
    $notice = 'You have been logged out successfully.';
    $noticeType = 'ok';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛠️</text></svg>">
    <title>Provider Login - StayRent</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="/services/assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-brand">
            <div class="lg-ic"><i class="fa-solid fa-wrench"></i></div>
            <span>Stay<em>Rent</em> Services</span>
        </div>
        <p class="login-sub">Service Provider Portal - sign in to start earning</p>

        <?php if ($notice): ?>
            <div class="login-error show" id="noticeBox">
                <i class="fa-solid fa-circle-info"></i>
                <span><?= htmlspecialchars($notice) ?></span>
            </div>
        <?php endif; ?>

        <div class="login-error" id="errorBox">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span id="errorText"></span>
        </div>

        <form id="loginForm" novalidate>
            <div class="form-group" style="margin-bottom: 14px;">
                <label for="email">Email <span class="req">*</span></label>
                <input class="input" type="email" id="email" name="email" placeholder="you@example.com" autocomplete="username" required>
            </div>
            <div class="form-group" style="margin-bottom: 18px;">
                <label for="password">Password <span class="req">*</span></label>
                <input class="input" type="password" id="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary btn-lg btn-block" type="submit" id="loginBtn">
                <span class="btn-label">Sign In</span>
                <span class="spinner" style="display:none;"></span>
            </button>
        </form>

        <p class="login-note">
            Service providers only. <a href="/">← Back to StayRent home</a><br>
            Don't have a provider account? <a href="/register.php">Register as provider</a>
        </p>
    </div>
    <script src="/services/assets/js/app.js"></script>
</body>
</html>
