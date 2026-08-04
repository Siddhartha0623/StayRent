<?php
/**
 * StayRent Service Provider Portal - Jobs (Requests + My Jobs)
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Jobs';
$pageSub   = 'Find new work and manage your jobs';
$activeNav = 'jobs';
$isMine    = isset($_GET['view']) && $_GET['view'] === 'mine';
include __DIR__ . '/includes/header.php';
?>

<div class="tabs fade-up">
    <button type="button" data-jobs-tab="nearby" class="<?= $isMine ? '' : 'active' ?>">
        <i class="fa-solid fa-inbox"></i> Nearby Requests
    </button>
    <button type="button" data-jobs-tab="mine" class="<?= $isMine ? 'active' : '' ?>">
        <i class="fa-solid fa-briefcase"></i> My Jobs
    </button>
</div>

<!-- Nearby marketplace requests -->
<div id="jobsNearbyPanel" class="card fade-up fade-up-1" style="margin-top:16px;" <?= $isMine ? 'hidden' : '' ?>>
    <div class="card-head">
        <h3><i class="fa-solid fa-location-dot"></i> Open Requests Near You</h3>
        <span class="badge badge-pending" id="nearbyCount">--</span>
    </div>
    <p class="form-hint" style="margin-bottom:14px;">Requests from customers in your service category. Accept the ones you can handle.</p>
    <div id="nearbyJobsList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<!-- My jobs -->
<div id="jobsMinePanel" class="card fade-up fade-up-1" style="margin-top:16px;" <?= $isMine ? '' : 'hidden' ?>>
    <div class="card-head">
        <h3><i class="fa-solid fa-briefcase"></i> My Jobs</h3>
    </div>
    <div class="tabs" style="margin-bottom:16px;" id="mineStatusTabs">
        <button type="button" data-status="all" class="active">All</button>
        <button type="button" data-status="accepted">Accepted</button>
        <button type="button" data-status="in_progress">In Progress</button>
        <button type="button" data-status="completed">Completed</button>
        <button type="button" data-status="cancelled">Cancelled</button>
    </div>
    <div id="myJobsList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
