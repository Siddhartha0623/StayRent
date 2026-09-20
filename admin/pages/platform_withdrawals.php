<?php
/**
 * StayRent Admin - Platform Commission Withdrawal
 *
 * Single source of truth for all data is the backend API:
 *   GET  /api/admin/platform-withdrawals.php  -> balance summary + ledger + history
 *   POST /api/admin/platform-withdrawals.php  -> request | approve | complete | fail | cancel
 *
 * No duplicate API logic lives here; this page only renders what the API returns
 * and drives the API from the Admin Portal's established AJAX/fetch conventions.
 */

require_once __DIR__ . '/../auth/check_auth.php';

include __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-wallet"></i></div>
            <div class="stat-value" id="statBalance">&#8377;0.00</div>
            <div class="stat-label">Available Balance</div>
            <div class="stat-detail" id="statBalanceDetail">Loading...</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-info"><i class="fas fa-hourglass-half"></i></div>
            <div class="stat-value" id="statHold">&#8377;0.00</div>
            <div class="stat-label">Pending Holds</div>
            <div class="stat-detail">In review or processing</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple"><i class="fas fa-coins"></i></div>
            <div class="stat-value" id="statEarned">&#8377;0.00</div>
            <div class="stat-label">Total Commission Earned</div>
            <div class="stat-detail">All-time platform income</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-paper-plane"></i></div>
            <div class="stat-value" id="statWithdrawn">&#8377;0.00</div>
            <div class="stat-label">Total Withdrawn</div>
            <div class="stat-detail">Completed payouts</div>
        </div>
    </div>
</div>

<div class="alert alert-danger d-none" id="loadError" role="alert">
    <i class="fas fa-exclamation-triangle me-2"></i><span id="loadErrorMsg">Failed to load platform balance.</span>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-receipt me-2 text-info"></i>Commission Ledger</h6>
        <span class="text-muted small">Recent 20 transactions</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Balance After</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody id="ledgerBody">
                <tr><td colspan="6" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm me-2"></div>Loading ledger...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-money-bill-wave me-2 text-primary"></i>Withdrawal History</h6>
        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2">
            <button class="btn btn-sm btn-outline-secondary text-nowrap" onclick="loadData()" title="Refresh balance and history"><i class="fas fa-sync-alt me-1"></i>Refresh</button>
            <button class="btn btn-sm btn-primary text-nowrap" onclick="openRequestModal()"><i class="fas fa-plus me-1"></i>Request Withdrawal</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Account</th>
                    <th>Status</th>
                    <th>Ref ID</th>
                    <th>Requested</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="withdrawalBody">
                <tr><td colspan="8" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm me-2"></div>Loading history...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Request Withdrawal Modal -->
<div class="modal fade" id="requestModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Request Platform Withdrawal</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold">Amount (&#8377;) *</label>
                    <input type="number" class="form-control" id="reqAmount" min="100" max="1000000" step="0.01" placeholder="Min ₹100, max ₹1,000,000">
                    <div class="form-text" id="reqAvailableHint">Available balance: &#8377;0.00</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Payout Method</label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reqMethod" id="reqMethodBank" value="bank" checked onchange="toggleReqMethod()">
                            <label class="form-check-label" for="reqMethodBank">Bank Transfer</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reqMethod" id="reqMethodUpi" value="upi" onchange="toggleReqMethod()">
                            <label class="form-check-label" for="reqMethodUpi">UPI</label>
                        </div>
                    </div>
                </div>
                <div id="reqBankFields">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Bank Name *</label>
                        <input type="text" class="form-control" id="reqBankName" placeholder="e.g. HDFC Bank">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Account Holder Name *</label>
                        <input type="text" class="form-control" id="reqHolder" placeholder="Name as on bank account">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Account Number *</label>
                        <input type="text" class="form-control" id="reqAccNo" placeholder="Bank account number" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">IFSC Code *</label>
                        <input type="text" class="form-control" id="reqIfsc" placeholder="e.g. HDFC0001234" maxlength="11" style="text-transform:uppercase">
                    </div>
                </div>
                <div id="reqUpiFields" class="d-none">
                    <div class="mb-3">
                        <label class="form-label fw-bold">UPI VPA *</label>
                        <input type="text" class="form-control" id="reqUpiId" placeholder="e.g. name@bank">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Account Holder Name *</label>
                        <input type="text" class="form-control" id="reqUpiHolder" placeholder="Name linked to the UPI ID">
                    </div>
                </div>
                <div class="text-muted small"><i class="fas fa-shield-alt me-1"></i>Amount is held from the available balance on request and returned if the request is failed or cancelled.</div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="submitRequest()" id="reqSubmitBtn"><i class="fas fa-paper-plane me-1"></i>Submit Request</button>
            </div>
        </div>
    </div>
</div>

<!-- Complete Withdrawal Modal -->
<div class="modal fade" id="completeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Complete Withdrawal</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="completeWdId">
                <div class="mb-3">
                    <label class="form-label fw-bold">Reference / Transaction ID *</label>
                    <input type="text" class="form-control" id="completeRefId" placeholder="e.g. UPI-REF-12345 or NEFT-67890">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Remark *</label>
                    <textarea class="form-control" id="completeRemark" rows="2" placeholder="Payout note (required)"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success" onclick="submitComplete()">Mark Completed</button>
            </div>
        </div>
    </div>
</div>

<!-- Remark Modal (cancel / fail) -->
<div class="modal fade" id="remarkModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold" id="remarkModalTitle">Remark</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="remarkWdId">
                <input type="hidden" id="remarkAction">
                <div class="mb-3">
                    <label class="form-label fw-bold">Remark *</label>
                    <textarea class="form-control" id="remarkText" rows="3" placeholder="Reason for this action"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger" onclick="submitRemark()" id="remarkSubmitBtn">Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
const PLT_API = '/api/admin/platform-withdrawals.php';
let pltCurrentBalance = 0;

function pltRequest(url, options) {
    return fetch(url, options).then(r => r.json().catch(() => ({ success: false, message: 'Unexpected server response.' })));
}

function pltFetch(path, payload, method) {
    const csrf = window.CSRF_TOKEN || '';
    const opts = { method: method, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf } };
    if (method === 'POST') {
        opts.body = JSON.stringify(Object.assign({}, payload, { csrf_token: csrf }));
    }
    return pltRequest(path, opts);
}

function updateStats(data) {
    pltCurrentBalance = data.available_balance;
    document.getElementById('statBalance').textContent = inr(data.balance);
    document.getElementById('statHold').textContent = inr(data.pending_hold);
    document.getElementById('statEarned').textContent = inr(data.total_earned);
    document.getElementById('statWithdrawn').textContent = inr(data.total_withdrawn);
    document.getElementById('statBalanceDetail').textContent = 'Available for withdrawal';
}

document.addEventListener('DOMContentLoaded', loadData);

function loadData() {
    const errBox = document.getElementById('loadError');
    errBox.classList.add('d-none');
    pltFetch(PLT_API, {}, 'GET')
        .then(data => {
            if (!data.success) {
                showDataError(data.message || 'Failed to load platform balance.');
                return;
            }
            updateStats(data);
            renderLedger(data.recent_transactions || []);
            renderWithdrawals(data.withdrawals || []);
        })
        .catch(() => showDataError('Could not reach the server. Please try again.'));
}

function showDataError(message) {
    document.getElementById('loadErrorMsg').textContent = message;
    document.getElementById('loadError').classList.remove('d-none');
}

function inr(v) {
    return '₹' + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtDate(iso) {
    if (!iso) return '-';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return iso;
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' +
           d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
}

function kindBadge(kind) {
    const map = {
        credit:   { cls: 'badge-active',    label: 'Commission Credit' },
        hold:     { cls: 'badge-pending',   label: 'Hold' },
        debit:    { cls: 'badge-processing',label: 'Withdrawal' },
        release:  { cls: 'badge-info',      label: 'Released' },
    };
    const k = map[kind] || { cls: 'badge-cat', label: kind };
    return '<span class="badge-status ' + k.cls + '">' + escapeHtml(k.label) + '</span>';
}

function renderLedger(rows) {
    const tbody = document.getElementById('ledgerBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No platform transactions yet</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(t => {
        const isCredit = t.kind === 'credit' || t.kind === 'release';
        const sign = isCredit ? '+' : '-';
        const signCls = isCredit ? 'text-success' : 'text-danger';
        return '<tr>' +
            '<td>#' + (t.id || '-') + '</td>' +
            '<td><small>' + fmtDate(t.created_at) + '</small></td>' +
            '<td>' + kindBadge(t.kind) + '</td>' +
            '<td class="fw-bold ' + signCls + '">' + sign + ' ' + inr(t.amount) + '</td>' +
            '<td>' + inr(t.balance_after) + '</td>' +
            '<td><small>' + escapeHtml(t.description || '') + '</small></td>' +
        '</tr>';
    }).join('');
}

function maskVpa(vpa) {
    const at = vpa.indexOf('@');
    if (at <= 0) return vpa;
    const user = vpa.slice(0, at);
    const domain = vpa.slice(at);
    return user.length > 2 ? user.slice(0, 1) + '***' + domain : user.slice(0, 1) + '***' + domain;
}

function renderWithdrawals(rows) {
    const tbody = document.getElementById('withdrawalBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No platform withdrawal requests yet</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(w => {
        const isBank = w.method === 'bank';
        let accountHtml;
        if (isBank) {
            accountHtml = '<small>' + escapeHtml(w.bank_name || '') + (w.ifsc_code ? ' | ' + escapeHtml(w.ifsc_code) : '') + '</small><br>' +
                          '<small class="text-muted">' + escapeHtml(w.account_holder || '') + ' | ' + escapeHtml(w.account_number || 'N/A') + '</small>';
        } else {
            accountHtml = '<small>' + escapeHtml(w.upi_holder || '') + '</small><br>' +
                          '<small class="text-muted">' + escapeHtml(w.upi_id ? maskVpa(w.upi_id) : 'N/A') + '</small>';
        }

        let actionsHtml = '<span class="text-muted">-</span>';
        if (w.status === 'pending') {
            actionsHtml =
                '<button class="btn btn-sm btn-outline-success btn-action" onclick="approveWithdrawal(' + w.id + ')" title="Approve (move to processing)"><i class="fas fa-check"></i></button>' +
                '<button class="btn btn-sm btn-outline-danger btn-action" onclick="openRemark(' + w.id + ', \'cancel\')" title="Cancel withdrawal"><i class="fas fa-ban"></i></button>';
        } else if (w.status === 'processing') {
            actionsHtml =
                '<button class="btn btn-sm btn-outline-success btn-action" onclick="openComplete(' + w.id + ')" title="Mark completed"><i class="fas fa-flag-checkered"></i></button>' +
                '<button class="btn btn-sm btn-outline-warning btn-action" onclick="openRemark(' + w.id + ', \'fail\')" title="Mark failed (hold released)"><i class="fas fa-exclamation-triangle"></i></button>';
        }

        return '<tr>' +
            '<td>#' + w.id + '</td>' +
            '<td><strong>' + inr(w.amount) + '</strong></td>' +
            '<td><span class="badge-status ' + (isBank ? 'badge-cat' : 'badge-info') + '">' + (isBank ? 'BANK' : 'UPI') + '</span></td>' +
            '<td>' + accountHtml + '</td>' +
            '<td><span class="badge-status badge-' + escapeHtml(w.status) + '">' + escapeHtml(String(w.status).replace(/_/g, ' ')) + '</span></td>' +
            '<td>' + escapeHtml(w.reference_id || '-') + '</td>' +
            '<td><small>' + fmtDate(w.requested_at) + '</small></td>' +
            '<td class="actions-cell">' + actionsHtml + '</td>' +
        '</tr>';
    }).join('');
}

/* ─── Request Withdrawal ─────────────────────────────────── */
function toggleReqMethod() {
    const bank = document.getElementById('reqMethodBank').checked;
    document.getElementById('reqBankFields').classList.toggle('d-none', !bank);
    document.getElementById('reqUpiFields').classList.toggle('d-none', bank);
}

function openRequestModal() {
    document.getElementById('reqAmount').value = '';
    document.getElementById('reqBankName').value = '';
    document.getElementById('reqHolder').value = '';
    document.getElementById('reqAccNo').value = '';
    document.getElementById('reqIfsc').value = '';
    document.getElementById('reqUpiId').value = '';
    document.getElementById('reqUpiHolder').value = '';
    document.getElementById('reqMethodBank').checked = true;
    toggleReqMethod();
    document.getElementById('reqAvailableHint').textContent = 'Available balance: ' + inr(pltCurrentBalance);
    new bootstrap.Modal(document.getElementById('requestModal')).show();
}

function submitRequest() {
    const btn = document.getElementById('reqSubmitBtn');
    const amount = parseFloat(document.getElementById('reqAmount').value);
    const method = document.getElementById('reqMethodBank').checked ? 'bank' : 'upi';

    if (!(amount >= 100)) { showToast('Minimum withdrawal is ₹100.', 'error'); return; }
    if (amount > 1000000) { showToast('Maximum withdrawal per request is ₹1,000,000.', 'error'); return; }
    if (amount > pltCurrentBalance) { showToast('Amount exceeds the available balance (' + inr(pltCurrentBalance) + ').', 'error'); return; }

    const payload = { action: 'request', amount: amount, method: method };

    if (method === 'bank') {
        const bankName = document.getElementById('reqBankName').value.trim();
        const holder = document.getElementById('reqHolder').value.trim();
        const accountNo = document.getElementById('reqAccNo').value.trim();
        const ifsc = document.getElementById('reqIfsc').value.trim().toUpperCase();
        if (!bankName) { showToast('Bank name is required.', 'error'); return; }
        if (!holder) { showToast('Account holder name is required.', 'error'); return; }
        if (!accountNo) { showToast('Account number is required.', 'error'); return; }
        if (ifsc.length < 6) { showToast('Valid IFSC code is required.', 'error'); return; }
        payload.bank_name = bankName; payload.account_holder = holder;
        payload.account_number = accountNo; payload.ifsc_code = ifsc;
    } else {
        const upiId = document.getElementById('reqUpiId').value.trim();
        const upiHolder = document.getElementById('reqUpiHolder').value.trim();
        const vpaRe = /^[a-zA-Z0-9._-]+@[a-zA-Z][a-zA-Z0-9._-]*$/;
        if (!upiId || !vpaRe.test(upiId)) { showToast('Enter a valid UPI VPA (e.g. name@bank).', 'error'); return; }
        if (!upiHolder) { showToast('Account holder name is required.', 'error'); return; }
        payload.upi_id = upiId; payload.upi_holder = upiHolder;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Submitting...';

    pltFetch(PLT_API, payload, 'POST')
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('requestModal')).hide();
                setTimeout(loadData, 300);
            }
        })
        .catch(() => showToast('Could not reach the server. Please try again.', 'error'))
        .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Submit Request'; });
}

/* ─── Lifecycle Actions ──────────────────────────────────── */
function postWithdrawalAction(payload) {
    pltFetch(PLT_API, payload, 'POST')
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(loadData, 300);
        })
        .catch(() => showToast('Could not reach the server. Please try again.', 'error'));
}

function approveWithdrawal(id) {
    confirmAction('Approve this withdrawal? (status -> processing)', () => {
        postWithdrawalAction({ action: 'approve', id: id });
    });
}

function openComplete(id) {
    document.getElementById('completeWdId').value = id;
    document.getElementById('completeRefId').value = '';
    document.getElementById('completeRemark').value = '';
    new bootstrap.Modal(document.getElementById('completeModal')).show();
}

function submitComplete() {
    const id = parseInt(document.getElementById('completeWdId').value, 10);
    const ref = document.getElementById('completeRefId').value.trim();
    const remark = document.getElementById('completeRemark').value.trim();
    if (!ref) { showToast('Reference ID is required.', 'error'); return; }
    if (!remark) { showToast('Remark is required.', 'error'); return; }
    postWithdrawalAction({ action: 'complete', id: id, reference_id: ref, admin_remark: remark });
}

function openRemark(id, action) {
    const isFail = action === 'fail';
    document.getElementById('remarkWdId').value = id;
    document.getElementById('remarkAction').value = action;
    document.getElementById('remarkModalTitle').textContent = isFail ? 'Mark Withdrawal Failed' : 'Cancel Withdrawal';
    document.getElementById('remarkText').value = '';
    document.getElementById('remarkSubmitBtn').className = isFail ? 'btn btn-warning' : 'btn btn-danger';
    new bootstrap.Modal(document.getElementById('remarkModal')).show();
}

function submitRemark() {
    const id = parseInt(document.getElementById('remarkWdId').value, 10);
    const action = document.getElementById('remarkAction').value;
    const remark = document.getElementById('remarkText').value.trim();
    if (!remark) { showToast('Remark is required.', 'error'); return; }
    postWithdrawalAction({ action: action, id: id, admin_remark: remark });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>