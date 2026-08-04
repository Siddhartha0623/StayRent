<?php
/**
 * StayRent Service Provider Portal - Shared Header
 * Page sets $pageTitle (and optional $pageSub) before including this file.
 * Also sets $activeNav (defaults to current script basename).
 */
$svcUser = svc_user();
$svcProv = svc_provider();
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSub   = $pageSub ?? '';
$activeNav = $activeNav ?? basename($_SERVER['SCRIPT_NAME'], '.php');
$unread    = svc_notifications_count((int) ($svcUser['id'] ?? 0));
$provPhoto = $svcUser['profile_photo'] ?? '';
$provName  = $svcUser['full_name'] ?? 'Provider';
$provInitial = strtoupper(mb_substr($provName, 0, 1));
$online    = !empty($svcProv['is_available']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛠️</text></svg>">
    <title><?= htmlspecialchars($pageTitle) ?> - StayRent Provider Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="/services/assets/css/style.css" rel="stylesheet">
</head>
<body>
    <div class="shell">
        <?php include __DIR__ . '/sidebar.php'; ?>
        <div class="main">
            <header class="topbar">
                <button class="hamburger" id="hamburger" type="button" aria-label="Toggle menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div>
                    <h1><?= htmlspecialchars($pageTitle) ?></h1>
                    <?php if ($pageSub): ?><div class="tb-sub"><?= htmlspecialchars($pageSub) ?></div><?php endif; ?>
                </div>
                <div class="tb-spacer"></div>
                <div class="tb-online">
                    <span class="tb-online-txt">Available</span>
                    <label class="switch" title="Toggle online / offline">
                        <input type="checkbox" id="availabilityToggle" <?= $online ? 'checked' : '' ?>>
                        <span class="trk"></span>
                    </label>
                </div>
                <a class="tb-icon" href="/services/notifications.php" title="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <span class="tb-dot <?= $unread > 0 ? 'has' : '' ?>" id="tbNotifDot"><?= $unread ?></span>
                </a>
                <button class="tb-avatar" id="tbMenuBtn" type="button" aria-label="Account menu">
                    <?php if ($provPhoto): ?>
                        <img src="<?= htmlspecialchars($provPhoto) ?>" alt="">
                    <?php else: ?>
                        <span><?= $provInitial ?></span>
                    <?php endif; ?>
                </button>
                <div class="tb-menu" id="tbMenu">
                    <div class="tb-menu-head">
                        <div class="pm-avatar"><?= $provInitial ?></div>
                        <div>
                            <div class="pm-name"><?= htmlspecialchars($provName) ?></div>
                            <div class="pm-role"><?= htmlspecialchars($svcUser['email'] ?? '') ?></div>
                        </div>
                    </div>
                    <a href="/services/profile.php"><i class="fa-solid fa-id-card"></i>My Profile</a>
                    <a href="/services/wallet.php"><i class="fa-solid fa-wallet"></i>Wallet</a>
                    <div class="tb-menu-sep"></div>
                    <a href="/services/auth/login.php" data-logout><i class="fa-solid fa-arrow-right-from-bracket"></i>Logout</a>
                </div>
            </header>
            <div class="content" data-page="<?= htmlspecialchars($activeNav) ?>">
