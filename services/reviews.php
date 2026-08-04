<?php
/**
 * StayRent Service Provider Portal - Reviews
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Reviews';
$pageSub   = 'What customers say about your work';
include __DIR__ . '/includes/header.php';
?>

<div class="card fade-up">
    <div class="rating-big">
        <div class="rb-num" id="revAvg">--</div>
        <div>
            <div class="stars" id="revStars"></div>
            <div class="sc-lbl" id="revTotal" style="margin-top:6px;">-- reviews</div>
        </div>
    </div>
    <div style="margin-top:18px;">
        <div class="rating-bar-row"><span style="width:28px;">5 ★</span><div class="rating-bar"><span id="bar5"></span></div><span id="cnt5">0</span></div>
        <div class="rating-bar-row"><span style="width:28px;">4 ★</span><div class="rating-bar"><span id="bar4"></span></div><span id="cnt4">0</span></div>
        <div class="rating-bar-row"><span style="width:28px;">3 ★</span><div class="rating-bar"><span id="bar3"></span></div><span id="cnt3">0</span></div>
        <div class="rating-bar-row"><span style="width:28px;">2 ★</span><div class="rating-bar"><span id="bar2"></span></div><span id="cnt2">0</span></div>
        <div class="rating-bar-row"><span style="width:28px;">1 ★</span><div class="rating-bar"><span id="bar1"></span></div><span id="cnt1">0</span></div>
    </div>
</div>

<div class="card fade-up fade-up-1" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-comment"></i> Customer Reviews</h3>
    </div>
    <div id="reviewsList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
