<?php
require_once __DIR__ . '/csrf.php';
$adminName = $_SESSION['admin_name'] ?? 'Admin';
$csrfToken = getCsrfToken();
$currentPage = 'Dashboard';
$scriptName = basename($_SERVER['SCRIPT_NAME'], '.php');
if ($scriptName === 'index') {
    $currentPage = 'Dashboard';
} else {
    $currentPage = ucwords(str_replace('_', ' ', $scriptName));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏠</text></svg>">
    <title>StayRent Admin - <?= $pageTitle ?? ucfirst(str_replace('.php','',basename($_SERVER['SCRIPT_NAME']))) ?></title>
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
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/sidebar.php'; ?>
        <div class="main-content" id="mainContent">
            <nav class="top-navbar">
                <div class="d-flex align-items-center">
                    <button class="btn btn-link sidebar-toggle d-lg-none" onclick="toggleSidebar()">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h5 class="mb-0 page-title d-none d-md-block"><?= $currentPage ?></h5>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <button class="theme-toggle" id="themeToggle" onclick="toggleTheme()" title="Toggle dark/light mode">
                        <i class="fas fa-sun icon-sun"></i>
                        <i class="fas fa-moon icon-moon"></i>
                    </button>
                    <div class="dropdown">
                        <button class="btn btn-link position-relative notification-btn" id="notifBtn"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="fas fa-bell"></i>
                            <span class="notification-badge" id="notifBadge">0</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown" id="notifDropdown">
                            <li><h6 class="dropdown-header">Notifications</h6></li>
                            <li><span class="dropdown-item-text text-muted small">No notifications</span></li>
                        </ul>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-link dropdown-toggle admin-dropdown" data-bs-toggle="dropdown">
                            <div class="admin-avatar-sm">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <span class="d-none d-md-inline"><?= htmlspecialchars($adminName) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item-text text-muted small"><?= htmlspecialchars($adminName) ?></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="/admin/pages/settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                            <li><a class="dropdown-item text-danger" href="/admin/auth/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </div>
                </div>
            </nav>
            <div class="content-wrapper">
                <div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3"></div>
