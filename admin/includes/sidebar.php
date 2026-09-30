<?php
$sidebarCurrent = basename($_SERVER['SCRIPT_NAME'], '.php');
$basePath = '/admin';
if (str_contains($_SERVER['SCRIPT_NAME'], '/pages/')) {
    $sidebarCurrent = basename($_SERVER['SCRIPT_NAME'], '.php');
} elseif (basename($_SERVER['SCRIPT_NAME'], '.php') === 'index') {
    $sidebarCurrent = 'index';
}

$navItems = [
    ['page' => 'index', 'label' => 'Dashboard', 'icon' => 'fa-chart-line'],
    ['page' => 'users', 'label' => 'Users', 'icon' => 'fa-users'],
    ['page' => 'properties', 'label' => 'Properties', 'icon' => 'fa-building'],
    ['page' => 'owners', 'label' => 'Owners', 'icon' => 'fa-id-badge'],
    ['page' => 'service_providers', 'label' => 'Service Providers', 'icon' => 'fa-wrench'],
    ['page' => 'service_categories', 'label' => 'Service Categories', 'icon' => 'fa-layer-group'],
    ['page' => 'bookings', 'label' => 'Bookings', 'icon' => 'fa-calendar-check'],
    ['page' => 'services', 'label' => 'Services', 'icon' => 'fa-tools'],
    ['page' => 'commissions', 'label' => 'Commissions', 'icon' => 'fa-dollar-sign'],
    ['page' => 'withdrawals', 'label' => 'Withdrawals', 'icon' => 'fa-money-bill-wave'],
    ['page' => 'owner_withdrawals', 'label' => 'Owner Payouts', 'icon' => 'fa-hand-holding-dollar'],
    ['page' => 'platform_withdrawals', 'label' => 'Platform Commission', 'icon' => 'fa-coins'],
    ['page' => 'subscriptions', 'label' => 'Subscriptions', 'icon' => 'fa-credit-card'],
    ['page' => 'complaints', 'label' => 'Complaints', 'icon' => 'fa-exclamation-triangle'],
    ['page' => 'messages', 'label' => 'Messages', 'icon' => 'fa-envelope'],
    ['page' => 'emergency', 'label' => 'Emergency Alerts', 'icon' => 'fa-bell'],
    ['page' => 'verifications', 'label' => 'Verifications', 'icon' => 'fa-shield-alt'],
    ['page' => 'reviews', 'label' => 'Reviews', 'icon' => 'fa-star'],
    ['page' => 'settings', 'label' => 'Settings', 'icon' => 'fa-cog'],
    ['page' => 'logs', 'label' => 'Logs', 'icon' => 'fa-list'],
];

$adminName = $_SESSION['admin_name'] ?? 'Admin';
$adminEmail = $_SESSION['admin_email'] ?? 'admin@stayrent.com';
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <i class="fas fa-shield-alt"></i>
            <span>StayRent</span>
        </div>
        <button class="sidebar-close d-lg-none" onclick="toggleSidebar()">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <div class="sidebar-user">
        <div class="user-avatar">
            <i class="fas fa-user-shield"></i>
        </div>
        <div class="user-info">
            <span class="user-name"><?= htmlspecialchars($adminName) ?></span>
            <span class="user-role">Administrator</span>
        </div>
    </div>
    <nav class="sidebar-nav">
        <ul class="nav-list">
            <?php
            $unreadMessages = 0;
            if (function_exists('db')) {
                try {
                    $unreadMessages = (int) db()->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
                } catch (Throwable $e) {
                    $unreadMessages = 0;
                }
            }
            ?>
            <?php foreach ($navItems as $item): ?>
                <li class="nav-item">
                    <a href="<?= $item['page'] === 'index' ? $basePath . '/dashboard' : $basePath . '/pages/' . $item['page'] . '.php' ?>"
                       class="nav-link <?= $sidebarCurrent === $item['page'] ? 'active' : '' ?>">
                        <i class="fas <?= $item['icon'] ?> nav-icon"></i>
                        <span><?= $item['label'] ?></span>
                        <?php if ($item['page'] === 'messages' && $unreadMessages > 0): ?>
                            <span class="sidebar-badge"><?= $unreadMessages ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <li class="nav-item">
                <a href="<?= (function_exists('env') ? env('APP_URL', 'http://localhost:8000') : 'http://localhost:8000') ?>/"
                   target="_blank" rel="noopener"
                   class="nav-link">
                    <i class="fas fa-globe nav-icon"></i>
                    <span>Web Page</span>
                </a>
            </li>
        </ul>
    </nav>
    <div class="sidebar-footer">
        <a href="<?= $basePath ?>/auth/logout.php" class="nav-link">
            <i class="fas fa-sign-out-alt nav-icon"></i>
            <span>Logout</span>
        </a>
    </div>
</aside>
