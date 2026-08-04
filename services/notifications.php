<?php
/**
 * StayRent Service Provider Portal - Notifications
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Notifications';
$pageSub   = 'Booking updates, payments and alerts';
$activeNav = 'notifications';
include __DIR__ . '/includes/header.php';
?>

<div class="card fade-up">
    <div class="card-head">
        <h3><i class="fa-solid fa-bell"></i> Inbox</h3>
        <button class="btn btn-sm btn-ghost" type="button" id="markAllRead">
            <i class="fa-solid fa-check-double"></i> Mark all as read
        </button>
    </div>
    <div id="notifList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
