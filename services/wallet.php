<?php
/**
 * StayRent Service Provider Portal - Wallet
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Wallet';
$pageSub   = 'Earnings and withdrawals';
include __DIR__ . '/includes/header.php';
?>

<div class="wallet-hero fade-up">
    <div>
        <div class="wh-lbl"><i class="fa-solid fa-wallet"></i> Available Balance</div>
        <div class="wh-val" id="walletBalance">₹0.00</div>
        <div class="wh-sub">Next payout processed by the StayRent team</div>
    </div>
    <button class="btn btn-accent" type="button" id="scrollToWithdraw"><i class="fa-solid fa-right-to-bracket"></i> Withdraw Funds</button>
</div>

<div class="wallet-stats fade-up fade-up-1">
    <div class="stat-card">
        <div class="sc-ic tone-teal"><i class="fa-solid fa-arrow-trend-up"></i></div>
        <div class="sc-val" id="wTotalEarned">--</div>
        <div class="sc-lbl">Total Earned</div>
    </div>
    <div class="stat-card">
        <div class="sc-ic tone-indigo"><i class="fa-solid fa-right-to-bracket"></i></div>
        <div class="sc-val" id="wTotalWithdrawn">--</div>
        <div class="sc-lbl">Total Withdrawn</div>
    </div>
    <div class="stat-card">
        <div class="sc-ic tone-amber"><i class="fa-solid fa-hourglass-half"></i></div>
        <div class="sc-val" id="wPending">--</div>
        <div class="sc-lbl">Pending Withdrawal</div>
    </div>
</div>

<div class="card fade-up fade-up-2">
    <div class="card-head">
        <h3><i class="fa-solid fa-building-columns"></i> Request Withdrawal</h3>
    </div>
    <div class="form-grid">
        <div class="form-group">
            <label>Amount (min ₹100) <span class="req">*</span></label>
            <input class="input" type="number" id="wdAmount" min="100" step="1" placeholder="1000">
        </div>
        <div class="form-group">
            <label>Bank Name <span class="req">*</span></label>
            <input class="input" type="text" id="wdBank" placeholder="HDFC Bank">
        </div>
        <div class="form-group">
            <label>Account Holder Name <span class="req">*</span></label>
            <input class="input" type="text" id="wdHolder" placeholder="Vikram Singh">
        </div>
        <div class="form-group">
            <label>Account Number <span class="req">*</span></label>
            <input class="input" type="text" id="wdAccount" placeholder="0000111122223333">
        </div>
        <div class="form-group span-2">
            <label>IFSC Code <span class="req">*</span></label>
            <input class="input" type="text" id="wdIfsc" placeholder="HDFC0001234" style="text-transform:uppercase;">
        </div>
    </div>
    <button class="btn btn-primary" type="button" id="wdSubmit" style="margin-top:16px;">
        <i class="fa-solid fa-paper-plane"></i> Submit Withdrawal Request
    </button>
    <p class="form-hint" style="margin-top:8px;">Withdrawals are reviewed within 24–48 hours. Amount is held until approval.</p>
</div>

<div class="card fade-up fade-up-3">
    <div class="card-head">
        <h3><i class="fa-solid fa-clock-rotate-left"></i> Transaction History</h3>
    </div>
    <div id="walletTimeline" class="timeline">
        <div class="skeleton" style="height:56px;"></div>
        <div class="skeleton" style="height:56px; margin-top:10px;"></div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
