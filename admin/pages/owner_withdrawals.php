<?php
/**
 * StayRent Admin - Owner Withdrawals (Phase 2)
 *
 * Admin control surface for the owner wallet withdrawal lifecycle. This page
 * owns NO withdrawal logic: every read and every state change goes through
 * /admin/api/owner_withdrawals.php, which delegates to
 * api/helpers/owner_withdrawal_admin.php - the same shared service that backs
 * the JWT API /api/admin/owner-withdrawals.php. The browser therefore cannot
 * reach a rule the API does not enforce.
 *
 * Reads are server-rendered (the filter bar is a plain GET form, like
 * admin/pages/commissions.php) so the page is linkable, bookmarkable and
 * works without JavaScript for listing/detail. State changes are AJAX so the
 * operator gets a toast instead of a full page reload.
 *
 * SENSITIVE DATA: the API only ever returns masked_* projections. Full account
 * numbers, UPI ids and IFSC codes are not in any response, so there is nothing
 * for this page to accidentally render. A completed payout is reconciled
 * against the owner's saved payout account out of band.
 */

require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../../api/helpers/owner_withdrawal_admin.php';

$db = db();

/* ─── Read the filter bar straight into the shared query builder ── */
$filters = [
    'status'    => (string) ($_GET['status'] ?? ''),
    'owner_id'  => (int) ($_GET['owner_id'] ?? 0),
    'method'    => (string) ($_GET['method'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to'   => (string) ($_GET['date_to'] ?? ''),
    'page'      => max(1, (int) ($_GET['page'] ?? 1)),
    'per_page'  => 25,
];

/** Build a link that keeps the current filters and overrides some of them. */
$q = function (array $overrides = []) use ($filters): string {
    $params = array_merge([
        'status'    => $filters['status'],
        'owner_id'  => $filters['owner_id'] ?: null,
        'method'    => $filters['method'],
        'date_from' => $filters['date_from'],
        'date_to'   => $filters['date_to'],
    ], $overrides);
    return '?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
};

$data     = owner_withdrawal_admin_list($db, $filters);
$overview = owner_withdrawal_admin_overview($db);
$rows     = $data['withdrawals'];
$pg       = $data['pagination'];
$summary  = $data['summary'];

/* $summary is scoped to the ACTIVE FILTER (so the queue the admin is looking at
   is the queue they are counting), $overview is all-time portfolio totals. */
$openCount   = ($summary['pending']['count'] ?? 0) + ($summary['processing']['count'] ?? 0);
$openAmount  = ($summary['pending']['amount'] ?? 0) + ($summary['processing']['amount'] ?? 0);
$pendingAmt  = $summary['pending']['amount']   ?? 0.0;
$processingAmt = $summary['processing']['amount'] ?? 0.0;
$openId      = (int) ($_GET['id'] ?? 0);

include __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-clock"></i></div>
            <div class="stat-value" id="statOpen"><?= (int) $openCount ?></div>
            <div class="stat-label">Open Requests</div>
            <div class="stat-detail" id="statOpenDetail">
                <?= htmlspecialchars(number_format($openAmount, 2)) ?> &#8377; on hold
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-paper-plane"></i></div>
            <div class="stat-value" id="statPaid">&#8377;<?= htmlspecialchars(number_format($overview['total_paid'], 2)) ?></div>
            <div class="stat-label">Total Paid Out</div>
            <div class="stat-detail">Completed payouts, all time</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-info"><i class="fas fa-wallet"></i></div>
            <div class="stat-value" id="statOwed">&#8377;<?= htmlspecialchars(number_format($overview['total_balance'], 2)) ?></div>
            <div class="stat-label">Owner Balances</div>
            <div class="stat-detail">Available across all owners</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple"><i class="fas fa-coins"></i></div>
            <div class="stat-value" id="statWithdrawn">&#8377;<?= htmlspecialchars(number_format($overview['total_withdrawn'], 2)) ?></div>
            <div class="stat-label">Total Withdrawn</div>
            <div class="stat-detail">Owner lifetime withdrawals</div>
        </div>
    </div>
</div>

<div class="alert alert-danger d-none" id="loadError" role="alert">
    <i class="fas fa-exclamation-triangle me-2"></i><span id="loadErrorMsg">Failed to load owner withdrawals.</span>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-money-bill-wave me-2 text-primary"></i>Owner Withdrawal Requests</h6>
        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2">
            <span class="text-muted small" id="filterSummary">
                <?php if ($pendingAmt > 0 || $processingAmt > 0): ?>
                    In filter: <?= (int) ($summary['pending']['count'] ?? 0) ?> pending
                    (&#8377;<?= htmlspecialchars(number_format($pendingAmt, 2)) ?>)
                    &middot; <?= (int) ($summary['processing']['count'] ?? 0) ?> processing
                    (&#8377;<?= htmlspecialchars(number_format($processingAmt, 2)) ?>)
                <?php else: ?>
                    In filter: nothing pending or in processing
                <?php endif; ?>
            </span>
            <button class="btn btn-sm btn-outline-secondary text-nowrap" onclick="window.location.reload()">
                <i class="fas fa-sync-alt me-1"></i>Refresh
            </button>
        </div>
    </div>

    <div class="px-3 pb-3">
        <form method="GET" id="filterForm" class="filter-bar">
            <select class="form-select" style="max-width:150px" name="status" aria-label="Filter by status">
                <option value="">All Status</option>
                <?php foreach (owner_withdrawal_admin_statuses() as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>>
                        <?= htmlspecialchars(ucfirst($s)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select class="form-select" style="max-width:150px" name="method" aria-label="Filter by payout method">
                <option value="">All Methods</option>
                <?php foreach (owner_withdrawal_admin_methods() as $m): ?>
                    <option value="<?= htmlspecialchars($m) ?>" <?= $filters['method'] === $m ? 'selected' : '' ?>>
                        <?= $m === 'bank' ? 'Bank Transfer' : 'UPI' ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input type="number" class="form-control" style="max-width:130px" name="owner_id"
                   value="<?= $filters['owner_id'] ?: '' ?>" placeholder="Owner ID" min="1"
                   aria-label="Filter by owner id">

            <input type="date" class="form-control" style="max-width:150px" name="date_from"
                   value="<?= htmlspecialchars($filters['date_from']) ?>" aria-label="Requested from">
            <input type="date" class="form-control" style="max-width:150px" name="date_to"
                   value="<?= htmlspecialchars($filters['date_to']) ?>" aria-label="Requested to">

            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
            <a href="owner_withdrawals.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Owner</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Payout Details</th>
                    <th>Status</th>
                    <th>Requested</th>
                    <th>Processed</th>
                    <th>Ref ID</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="withdrawalBody">
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">
                            <i class="fas fa-inbox fa-2x d-block mb-2"></i>
                            No owner withdrawal requests match these filters.
                        </td>
                    </tr>
                <?php else: foreach ($rows as $w): ?>
                    <?php
                    $isBank  = $w['method'] === 'bank';
                    $status  = htmlspecialchars($w['status']);
                    $actions = '<span class="text-muted">-</span>';

                    if ($w['status'] === 'pending') {
                        $actions =
                            '<button class="btn btn-sm btn-outline-success btn-action" title="Approve (pending -> processing)"'
                            . ' onclick="approveWithdrawal(' . (int) $w['id'] . ')"><i class="fas fa-check"></i></button>'
                            . '<button class="btn btn-sm btn-outline-danger btn-action" title="Cancel (releases the hold)"'
                            . ' onclick="openRemark(' . (int) $w['id'] . ', \'cancel\')"><i class="fas fa-ban"></i></button>';
                    } elseif ($w['status'] === 'processing') {
                        $actions =
                            '<button class="btn btn-sm btn-outline-success btn-action" title="Mark completed (needs reference id)"'
                            . ' onclick="openComplete(' . (int) $w['id'] . ')"><i class="fas fa-flag-checkered"></i></button>'
                            . '<button class="btn btn-sm btn-outline-warning btn-action" title="Mark failed (releases the hold)"'
                            . ' onclick="openRemark(' . (int) $w['id'] . ', \'fail\')"><i class="fas fa-exclamation-triangle"></i></button>'
                            . '<button class="btn btn-sm btn-outline-danger btn-action" title="Cancel (releases the hold)"'
                            . ' onclick="openRemark(' . (int) $w['id'] . ', \'cancel\')"><i class="fas fa-ban"></i></button>';
                    }

                    $instrument = $isBank
                        ? '<small class="fw-bold">' . htmlspecialchars((string) ($w['bank_name'] ?: 'Bank transfer')) . '</small><br>'
                          . '<small class="text-muted">' . htmlspecialchars((string) ($w['account_holder'] ?: '-')) . '</small><br>'
                          . '<small><code>' . htmlspecialchars((string) ($w['masked_account_number'] ?: '-')) . '</code>'
                          . ($w['masked_ifsc'] ? ' <span class="text-muted">' . htmlspecialchars((string) $w['masked_ifsc']) . '</span>' : '')
                          . '</small>'
                        : '<small class="fw-bold">UPI</small><br>'
                          . '<small class="text-muted">' . htmlspecialchars((string) ($w['upi_holder'] ?: '-')) . '</small><br>'
                          . '<small><code>' . htmlspecialchars((string) ($w['masked_upi_id'] ?: '-')) . '</code></small>';

                    $ownerLabel = htmlspecialchars((string) ($w['owner_name'] ?: 'Unknown owner'));
                    ?>
                    <tr>
                        <td><a href="<?= htmlspecialchars($q(['id' => $w['id']])) ?>" title="Open full detail">#<?= (int) $w['id'] ?></a></td>
                        <td>
                            <?= $ownerLabel ?>
                            <br><small class="text-muted">ID <?= (int) $w['owner_id'] ?></small>
                        </td>
                        <td><strong>&#8377;<?= htmlspecialchars(number_format((float) $w['amount'], 2)) ?></strong></td>
                        <td><span class="badge-status <?= $isBank ? 'badge-cat' : 'badge-info' ?>"><?= $isBank ? 'BANK' : 'UPI' ?></span></td>
                        <td><?= $instrument ?></td>
                        <td><span class="badge-status badge-<?= $status ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $status))) ?></span></td>
                        <td><small><?= htmlspecialchars((string) ($w['requested_at'] ?: '-')) ?></small></td>
                        <td><small><?= htmlspecialchars((string) ($w['processed_at'] ?: '-')) ?></small></td>
                        <td><small><?= htmlspecialchars((string) ($w['reference_id'] ?: '-')) ?></small></td>
                        <td class="actions-cell"><?= $actions ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pg['total_pages'] > 1): ?>
        <div class="table-footer">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <small class="text-muted">
                    Page <?= (int) $pg['current_page'] ?> of <?= (int) $pg['total_pages'] ?>
                    &middot; <?= (int) $pg['total_items'] ?> request(s)
                </small>
                <nav aria-label="Withdrawal pages">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $pg['has_prev'] ? '' : 'disabled' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($q(['page' => max(1, $pg['current_page'] - 1)])) ?>">Prev</a>
                        </li>
                        <li class="page-item disabled">
                            <span class="page-link"><?= (int) $pg['current_page'] ?> / <?= (int) $pg['total_pages'] ?></span>
                        </li>
                        <li class="page-item <?= $pg['has_next'] ? '' : 'disabled' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($q(['page' => min($pg['total_pages'], $pg['current_page'] + 1)])) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- ═══ Detail Modal ═══════════════════════════════════════ -->
<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Withdrawal Detail</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detailBody">
                <div class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm me-2"></div>Loading...</div>
            </div>
            <div class="modal-footer">
                <div id="detailActions" class="me-auto"></div>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Complete Modal (reference_id + remark) ══════════════ -->
<div class="modal fade" id="completeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Complete Withdrawal</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="completeWdId">
                <div class="mb-3">
                    <label class="form-label fw-bold" for="completeRefId">Reference / Transaction ID *</label>
                    <input type="text" class="form-control" id="completeRefId" placeholder="e.g. UTR-9876543210">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold" for="completeRemark">Admin Remark *</label>
                    <textarea class="form-control" id="completeRemark" rows="2" placeholder="How / when this was paid"></textarea>
                </div>
                <div class="text-muted small">
                    <i class="fas fa-info-circle me-1"></i>
                    The amount was already deducted from the owner's balance when the request was made.
                    Completing records the payout and increments total withdrawn; it will not deduct again.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success" onclick="submitComplete()" id="completeSubmitBtn">Mark Completed</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Remark Modal (fail / cancel) ═══════════════════════ -->
<div class="modal fade" id="remarkModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="remarkModalTitle">Remark</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="remarkWdId">
                <input type="hidden" id="remarkAction">
                <div class="mb-3">
                    <label class="form-label fw-bold" for="remarkText">Admin Remark *</label>
                    <textarea class="form-control" id="remarkText" rows="3" placeholder="Reason for this action (required)"></textarea>
                </div>
                <div class="text-muted small">
                    <i class="fas fa-undo me-1"></i>
                    Failing or cancelling releases the held amount back to the owner's available balance.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger" onclick="submitRemark()" id="remarkSubmitBtn">Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
const OWD_API = '/admin/api/owner_withdrawals.php';

/* Transport: session cookie + CSRF header, same convention as admin/api/*. */
function owdFetch(params, method) {
    const csrf = window.CSRF_TOKEN || '';
    const opts = {
        method: method,
        headers: { 'X-CSRF-Token': csrf },
        credentials: 'same-origin'
    };
    const qs = new URLSearchParams(params).toString();
    if (method === 'GET') {
        opts.url = OWD_API + '?' + qs;
    } else {
        opts.url = OWD_API;
        opts.headers['Content-Type'] = 'application/x-www-form-urlencoded';
        opts.body = new URLSearchParams(Object.assign({}, params, { csrf_token: csrf })).toString();
    }
    return fetch(opts.url, opts).then(r =>
        r.json().catch(() => ({ success: false, message: 'Unexpected server response (HTTP ' + r.status + ').' }))
    );
}

function inr(v) {
    return '₹' + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function esc(v) {
    return escapeHtml(v == null ? '' : String(v));
}
function statusBadge(status) {
    const map = {
        pending: 'badge-pending', processing: 'badge-processing', completed: 'badge-completed',
        failed: 'badge-failed', cancelled: 'badge-cancelled'
    };
    return '<span class="badge-status ' + (map[status] || 'badge-info') + '">'
         + esc(String(status).replace(/_/g, ' ')) + '</span>';
}

/* Ledger kinds are their own vocabulary - they are not withdrawal statuses. */
function ledgerBadge(kind) {
    const map = {
        hold: ['badge-pending', 'Hold (amount reserved)'],
        release: ['badge-info', 'Release (hold returned)'],
        debit: ['badge-failed', 'Debit (paid out)'],
        credit: ['badge-completed', 'Credit (earnings)']
    };
    const hit = map[kind] || ['badge-info', kind];
    return '<span class="badge-status ' + hit[0] + '">' + esc(hit[1]) + '</span>';
}
function instrumentHtml(w) {
    if (w.method === 'bank') {
        return '<strong>' + esc(w.bank_name || 'Bank transfer') + '</strong><br>'
             + '<small class="text-muted">' + esc(w.account_holder || '-') + '</small><br>'
             + '<small><code>' + esc(w.masked_account_number || '-') + '</code> '
             + '<span class="text-muted">' + esc(w.masked_ifsc || '') + '</span></small>';
    }
    return '<strong>UPI</strong><br>'
         + '<small class="text-muted">' + esc(w.upi_holder || '-') + '</small><br>'
         + '<small><code>' + esc(w.masked_upi_id || '-') + '</code></small>';
}

/* ─── Detail ───────────────────────────────────────────────── */
let detailCache = {};

function openDetail(id) {
    const body = document.getElementById('detailBody');
    body.innerHTML = '<div class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm me-2"></div>Loading...</div>';
    document.getElementById('detailActions').innerHTML = '';
    new bootstrap.Modal(document.getElementById('detailModal')).show();

    owdFetch({ id: id }, 'GET')
        .then(d => {
            if (!d.success) { body.innerHTML = alertBox(d.message || 'Failed to load detail.'); return; }
            detailCache = d.data;
            renderDetail(d.data);
        })
        .catch(() => {
            body.innerHTML = alertBox('Could not reach the server. Please try again.');
        });
}

function alertBox(msg) {
    return '<div class="alert alert-danger mb-0">' + esc(msg) + '</div>';
}

/* Bootstraps are loaded by the footer, so every entry point that needs the
   Modal JS runs on window.load rather than at parse time. */
window.addEventListener('load', function () {
    const id = <?= (int) $openId ?>;
    if (id > 0) {
        openDetail(id);
    }
});

function renderDetail(d) {
    const w = d.withdrawal;
    const o = d.owner || {};
    const acc = d.payout_account;
    const wal = d.owner_wallet;

    let html = '';

    /* Admin must be able to verify every decision-driving field before acting. */
    html += '<div class="row g-3">';

    html += '<div class="col-md-6"><h6 class="fw-bold mb-2">Request</h6><table class="table table-sm mb-0">';
    html += row('Withdrawal ID', '#' + w.id);
    html += row('Owner', (o.full_name || 'Unknown') + ' (ID ' + (o.id || w.owner_id) + ')');
    html += row('Owner email', o.email || '-');
    html += row('Owner phone', o.phone || '-');
    html += row('Owner KYC', o.is_verified ? badge('Verified', 'badge-completed') : badge('Not verified', 'badge-pending'));
    html += row('Amount', '<strong>' + inr(w.amount) + '</strong>');
    html += row('Status', statusBadge(w.status));
    html += row('Requested at', w.requested_at || '-');
    html += row('Processed at', w.processed_at || '-');
    html += row('Reference ID', esc(w.reference_id || '-'));
    html += row('Admin remark', esc(w.admin_remark || '-'));
    html += row('Handled by admin', w.admin_id ? 'ID ' + w.admin_id : '-');
    html += '</table></div>';

    html += '<div class="col-md-6"><h6 class="fw-bold mb-2">Payout instrument</h6>';
    if (acc) {
        html += '<table class="table table-sm">';
        html += row('Method', w.method === 'bank' ? 'Bank transfer' : 'UPI');
        html += row('Account holder', acc.account_holder || acc.upi_holder || '-');
        html += row('Bank', acc.bank_name || '-');
        html += row('Account number', '<code>' + esc(acc.masked_account_number || '-') + '</code>');
        html += row('IFSC', '<code>' + esc(acc.masked_ifsc || '-') + '</code>');
        html += row('UPI ID', '<code>' + esc(acc.masked_upi_id || '-') + '</code>');
        html += row('Account verified', acc.is_verified ? badge('Verified', 'badge-completed') : badge('Unverified', 'badge-pending'));
        html += row('Default account', acc.is_default ? 'Yes' : 'No');
        html += '</table>';

        html += '<div class="d-flex gap-2 mt-2">'
              + '<button class="btn btn-sm btn-outline-success" onclick="setAccountVerified(' + acc.id + ', true)">Verify account</button>'
              + '<button class="btn btn-sm btn-outline-secondary" onclick="setAccountVerified(' + acc.id + ', false)">Unverify</button>'
              + '</div>';
        html += '<div class="text-muted small mt-2"><i class="fas fa-shield-alt me-1"></i>Full account number, UPI id and IFSC are never sent to this page.</div>';
    } else {
        html += '<p class="text-muted small">No payout account is linked to this request.</p>';
    }
    html += '</div>';

    html += '<div class="col-md-6"><h6 class="fw-bold mb-2">Owner wallet</h6>';
    if (wal) {
        html += '<table class="table table-sm mb-0">';
        html += row('Available balance', inr(wal.balance));
        html += row('Total earned', inr(wal.total_earned));
        html += row('Total withdrawn', inr(wal.total_withdrawn));
        if (wal.balance < 0) {
            html += row('Overdrawn', badge(inr(Math.abs(wal.balance)), 'badge-failed'));
        }
        html += '</table>';
    } else {
        html += '<p class="text-muted small mb-0">No wallet row yet.</p>';
    }
    html += '</div>';

    html += '<div class="col-md-6"><h6 class="fw-bold mb-2">Ledger trail</h6>';
    if (d.ledger && d.ledger.length) {
        html += '<table class="table table-sm mb-0"><thead><tr><th>Entry</th><th>Amount</th><th>Balance after</th><th>At</th></tr></thead><tbody>';
        d.ledger.forEach(l => {
            html += '<tr><td>' + ledgerBadge(l.kind) + '</td>'
                 + '<td>' + inr(l.amount) + '</td><td>' + inr(l.balance_after) + '</td><td><small>' + esc(l.created_at) + '</small></td></tr>';
        });
        html += '</tbody></table>';
        html += '<div class="text-muted small mt-2">The amount left the balance when the request was raised (hold); '
             + 'completing records the payout, and failing or cancelling returns it.</div>';
    } else {
        html += '<p class="text-muted small mb-0">No ledger entries for this withdrawal yet.</p>';
    }
    html += '</div>';

    html += '</div>';
    document.getElementById('detailBody').innerHTML = html;
    document.getElementById('detailActions').innerHTML = detailActionButtons(w);
}

function badge(text, cls) {
    return '<span class="badge-status ' + cls + '">' + esc(text) + '</span>';
}
function row(label, valueHtml) {
    return '<tr><th class="text-muted fw-normal" style="width:45%">' + esc(label) + '</th><td>' + valueHtml + '</td></tr>';
}

/* The buttons offered mirror the server state machine exactly: pending gets
   approve/cancel, processing gets complete/fail/cancel, terminal gets nothing.
   The server re-checks regardless of what is rendered here. */
function detailActionButtons(w) {
    let h = '';
    if (w.status === 'pending') {
        h += '<button class="btn btn-sm btn-outline-success" onclick="approveWithdrawal(' + w.id + ')">'
           + '<i class="fas fa-check me-1"></i>Approve</button> ';
        h += '<button class="btn btn-sm btn-outline-danger" onclick="openRemark(' + w.id + ', \'cancel\')">'
           + '<i class="fas fa-ban me-1"></i>Cancel</button>';
    } else if (w.status === 'processing') {
        h += '<button class="btn btn-sm btn-outline-success" onclick="openComplete(' + w.id + ')">'
           + '<i class="fas fa-flag-checkered me-1"></i>Complete</button> ';
        h += '<button class="btn btn-sm btn-outline-warning" onclick="openRemark(' + w.id + ', \'fail\')">'
           + '<i class="fas fa-exclamation-triangle me-1"></i>Fail</button> ';
        h += '<button class="btn btn-sm btn-outline-danger" onclick="openRemark(' + w.id + ', \'cancel\')">'
           + '<i class="fas fa-ban me-1"></i>Cancel</button>';
    } else {
        h += '<span class="text-muted small align-self-center">This request is ' + esc(w.status) + ' - no further actions.</span>';
    }
    return h;
}

/* ─── Payout account verification ──────────────────────────── */
function setAccountVerified(accountId, verified) {
    const action = verified ? 'verify_account' : 'unverify_account';
    const label  = verified ? 'verify' : 'un-verify';
    confirmAction('Are you sure you want to ' + label + ' this payout account?', () => {
        /* Verification does not touch the withdrawal row or the ledger, so the
           list stays valid: re-read only the open detail instead of reloading
           (and avoid re-opening the modal from a ?id= URL underneath us). */
        postAction({ action: action, payout_account_id: accountId }, { reload: false })
            .then(d => {
                if (d.success) openDetail(detailCache.withdrawal.id);
            });
    });
}

/* ─── Lifecycle actions ────────────────────────────────────── */
/**
 * @param payload  action + args for the transport
 * @param opts.reload  re-render the list afterwards (a status change does;
 *                     an account verification does not)
 */
function postAction(payload, opts) {
    const reload = !opts || opts.reload !== false;
    return owdFetch(payload, 'POST')
        .then(d => {
            showToast(d.message || 'Done.', d.success ? 'success' : 'error');
            if (d.success) {
                if (reload) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('detailModal'));
                    if (modal) { modal.hide(); }
                    /* Drop ?id= so the page comes back on the list, not on a
                       modal for a request that just changed status. */
                    setTimeout(() => {
                        const url = new URL(window.location.href);
                        url.searchParams.delete('id');
                        window.location.replace(url.toString());
                    }, 400);
                }
            }
            return d;
        })
        .catch(() => {
            showToast('Could not reach the server. Please try again.', 'error');
            return { success: false };
        });
}

function approveWithdrawal(id) {
    confirmAction('Approve this withdrawal? Status moves pending -> processing. No money moves yet.', () => {
        postAction({ action: 'approve', id: id });
    });
}

function openComplete(id) {
    document.getElementById('completeWdId').value = id;
    document.getElementById('completeRefId').value = '';
    document.getElementById('completeRemark').value = '';
    new bootstrap.Modal(document.getElementById('completeModal')).show();
}

function submitComplete() {
    const id     = parseInt(document.getElementById('completeWdId').value, 10);
    const ref    = document.getElementById('completeRefId').value.trim();
    const remark = document.getElementById('completeRemark').value.trim();
    if (!ref)    { showToast('Reference ID is required.', 'error'); return; }
    if (!remark) { showToast('Admin remark is required.', 'error'); return; }

    const btn = document.getElementById('completeSubmitBtn');
    btn.disabled = true;
    postAction({ action: 'complete', id: id, reference_id: ref, admin_remark: remark })
        .then(d => {
            if (d.success) {
                bootstrap.Modal.getInstance(document.getElementById('completeModal')).hide();
            }
        })
        .finally(() => { btn.disabled = false; });
}

function openRemark(id, action) {
    const isFail = action === 'fail';
    document.getElementById('remarkWdId').value = id;
    document.getElementById('remarkAction').value = action;
    document.getElementById('remarkModalTitle').textContent = isFail ? 'Mark Withdrawal Failed' : 'Cancel Withdrawal';
    document.getElementById('remarkText').value = '';
    document.getElementById('remarkSubmitBtn').className = isFail ? 'btn btn-warning' : 'btn btn-danger';
    document.getElementById('remarkSubmitBtn').textContent = isFail ? 'Mark Failed' : 'Cancel Withdrawal';
    new bootstrap.Modal(document.getElementById('remarkModal')).show();
}

function submitRemark() {
    const id     = parseInt(document.getElementById('remarkWdId').value, 10);
    const action = document.getElementById('remarkAction').value;
    const remark = document.getElementById('remarkText').value.trim();
    if (!remark) { showToast('Admin remark is required.', 'error'); return; }

    const btn = document.getElementById('remarkSubmitBtn');
    btn.disabled = true;
    postAction({ action: action, id: id, admin_remark: remark })
        .then(d => {
            if (d.success) {
                bootstrap.Modal.getInstance(document.getElementById('remarkModal')).hide();
            }
        })
        .finally(() => { btn.disabled = false; });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
