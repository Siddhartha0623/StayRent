<?php
/**
 * StayRent Service Provider Portal - Dashboard
 * Open to all: the page renders for any visitor; provider data only
 * loads for an authenticated, active service provider.
 */
require_once __DIR__ . '/includes/init.php';

$svcAuthUser = svc_user();
$svcIsProvider = false;
if ($svcAuthUser && in_array($svcAuthUser['role'], ['service_provider', 'service'], true)) {
    $svcProvRow = svc_provider();
    if ($svcProvRow && (int) $svcProvRow['is_suspended'] !== 1) {
        $svcIsProvider = true;
    }
}

$pageTitle = 'Dashboard';
$pageSub   = $svcIsProvider ? 'Overview of your service business' : 'Open preview';
include __DIR__ . '/includes/header.php';

if (!$svcIsProvider):
?>
<div class="card" style="margin-bottom:20px;">
    <div class="empty-state">
        <i class="fa-solid fa-user-lock"></i>
        <h4>Service Provider Dashboard</h4>
        <p>This dashboard is open for preview. Sign in with a service provider account to see your earnings, jobs, wallet and nearby requests.</p>
        <p style="margin-top:16px;">
            <a class="btn btn-primary" href="/services/auth/login.php">Sign in to the Provider Portal</a>
        </p>
    </div>
</div>
<?php else: ?>

<div class="stats-grid fade-up" id="statsGrid">
    <div class="stat-card">
        <div class="sc-ic tone-teal"><i class="fa-solid fa-indian-rupee-sign"></i></div>
        <div class="sc-val" id="statToday">--</div>
        <div class="sc-lbl">Today's Earnings</div>
        <div class="sc-trend up" id="statMonth">This month: --</div>
        <div class="sc-glow" style="background:#2DD4BF;"></div>
    </div>
    <div class="stat-card">
        <div class="sc-ic tone-indigo"><i class="fa-solid fa-briefcase"></i></div>
        <div class="sc-val" id="statActive">--</div>
        <div class="sc-lbl">Active Jobs</div>
        <div class="sc-trend" id="statCompleted">-- completed</div>
        <div class="sc-glow" style="background:#4F46E5;"></div>
    </div>
    <div class="stat-card">
        <div class="sc-ic tone-amber"><i class="fa-solid fa-inbox"></i></div>
        <div class="sc-val" id="statPending">--</div>
        <div class="sc-lbl">New Requests</div>
        <div class="sc-trend" id="statCancelled">-- cancelled</div>
        <div class="sc-glow" style="background:#FBBF24;"></div>
    </div>
    <div class="stat-card">
        <div class="sc-ic tone-violet"><i class="fa-solid fa-star"></i></div>
        <div class="sc-val" id="statRating">--</div>
        <div class="sc-lbl">Rating</div>
        <div class="sc-trend" id="statReviews">-- reviews</div>
        <div class="sc-glow" style="background:#7C3AED;"></div>
    </div>
</div>

<div class="card fade-up fade-up-1" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-bolt"></i> Recent Activity</h3>
        <a href="/services/jobs.php?view=mine" class="btn btn-sm btn-ghost">View all <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div id="recentList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<div class="card fade-up fade-up-2" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-inbox"></i> New Nearby Requests</h3>
        <a href="/services/jobs.php" class="btn btn-sm btn-ghost">Browse requests <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div id="nearbyList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
