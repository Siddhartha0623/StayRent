<?php
/**
 * StayRent Service Provider Portal - Sidebar
 * Expects: $activeNav (page key) set by the page before including header.php
 */
$svcUserSide = svc_user();
$svcProvSide = svc_provider();
$unreadSide  = svc_notifications_count((int) ($svcUserSide['id'] ?? 0));
$activeNav   = $activeNav ?? basename($_SERVER['SCRIPT_NAME'], '.php');
$isMine      = isset($_GET['view']) && $_GET['view'] === 'mine';

// Food module nav (only for providers in the Home Cook / Home Kitchen categories)
require_once __DIR__ . '/food.php';
$isFoodNav = svc_is_food_provider();

$navGroups = [
    [
        'label' => 'Menu',
        'items' => [
            ['key' => 'dashboard', 'href' => '/service/dashboard', 'icon' => 'fa-gauge-high', 'label' => 'Dashboard'],
            ['key' => 'jobs',      'href' => '/services/jobs.php',      'icon' => 'fa-inbox',       'label' => 'Job Requests'],
            ['key' => 'myjobs',    'href' => '/services/jobs.php?view=mine', 'icon' => 'fa-briefcase', 'label' => 'My Jobs'],
            ['key' => 'map',       'href' => '/services/map.php',       'icon' => 'fa-map-location-dot', 'label' => 'Map'],
            ['key' => 'wallet',    'href' => '/services/wallet.php',    'icon' => 'fa-wallet',      'label' => 'Wallet'],
            ['key' => 'reviews',   'href' => '/services/reviews.php',   'icon' => 'fa-star',        'label' => 'Reviews'],
            ['key' => 'profile',   'href' => '/services/profile.php',   'icon' => 'fa-id-card',     'label' => 'Profile'],
            ['key' => 'notifications', 'href' => '/services/notifications.php', 'icon' => 'fa-bell', 'label' => 'Notifications'],
        ],
    ],
];

if ($isFoodNav) {
    $navGroups[] = [
        'label' => 'Food Service',
        'items' => [
            ['key' => 'food', 'href' => '/services/food.php', 'icon' => 'fa-utensils', 'label' => 'Food & Meals'],
        ],
    ];
}

function svc_nav_active(array $item): bool
{
    global $activeNav, $isMine;
    $key = $item['key'];
    if ($key === 'myjobs') {
        return $activeNav === 'jobs' && $isMine;
    }
    if ($key === 'jobs') {
        return $activeNav === 'jobs' && !$isMine;
    }
    return $activeNav === $key;
}

$provName = $svcUserSide['full_name'] ?? 'Provider';
$provInitial = strtoupper(mb_substr($provName, 0, 1));
$provPhoto = $svcUserSide['profile_photo'] ?? '';
$online = !empty($svcProvSide['is_available']);
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-head">
        <div class="lg-ic"><i class="fa-solid fa-wrench"></i></div>
        <div>
            <div class="lg-txt">Stay<em>Rent</em></div>
            <div class="lg-sub">Provider Portal</div>
        </div>
    </div>

    <nav class="sidebar-nav" id="sidebarNav">
        <?php foreach ($navGroups as $group): ?>
            <div class="nav-sec"><?= $group['label'] ?></div>
            <?php foreach ($group['items'] as $item): ?>
                <a href="<?= $item['href'] ?>" class="<?= svc_nav_active($item) ? 'active' : '' ?>">
                    <i class="fa-solid <?= $item['icon'] ?>"></i>
                    <span><?= $item['label'] ?></span>
                    <?php if ($item['key'] === 'notifications' && $unreadSide > 0): ?>
                        <span class="nav-badge"><?= $unreadSide ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
        <div class="provider-mini">
            <div class="pm-avatar">
                <?php if ($provPhoto): ?>
                    <img src="<?= htmlspecialchars($provPhoto) ?>" alt="">
                <?php else: ?>
                    <span><?= $provInitial ?></span>
                <?php endif; ?>
            </div>
            <div>
                <div class="pm-name"><?= htmlspecialchars($provName) ?></div>
                <div class="pm-role"><?= htmlspecialchars($svcProvSide['business_name'] ?? 'Service Provider') ?></div>
            </div>
            <span class="pm-status badge <?= $online ? 'badge-verified' : 'badge-pending' ?>">
                <?= $online ? 'Online' : 'Offline' ?>
            </span>
        </div>
    </div>
</aside>
