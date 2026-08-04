<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$statusFilter = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($statusFilter !== '') {
    $where .= " AND sr.status = :status";
    $params[':status'] = $statusFilter;
}
if ($dateFrom !== '') {
    $where .= " AND sr.created_at >= :date_from";
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where .= " AND sr.created_at <= :date_to";
    $params[':date_to'] = $dateTo . ' 23:59:59';
}

$statsRow = $pdo->query("SELECT
    COALESCE(SUM(CASE WHEN status = 'completed' THEN platform_commission ELSE 0 END), 0) AS total_commission,
    COALESCE(SUM(CASE WHEN status IN ('pending','accepted','in_progress') THEN platform_commission ELSE 0 END), 0) AS pending_commission,
    COALESCE(SUM(CASE WHEN status = 'completed' THEN platform_commission ELSE 0 END), 0) AS paid_commission
    FROM service_requests")->fetch();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM service_requests sr {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT sr.id, sr.title, sr.service_amount, sr.platform_commission, sr.status, sr.created_at,
           sr.category_id,
           sc.name AS category_name,
           sc.commission_rate,
           sp.business_name AS provider_name,
           sp_cat.name AS provider_category
    FROM service_requests sr
    LEFT JOIN service_categories sc ON sr.category_id = sc.id
    LEFT JOIN service_providers sp ON sr.provider_id = sp.id
    LEFT JOIN service_categories sp_cat ON sp.category_id = sp_cat.id
    {$where}
    ORDER BY sr.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$commissions = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-dollar-sign"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['total_commission'] ?? 0) ?></div>
            <div class="stat-label">Total Commission Earned</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-clock"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['pending_commission'] ?? 0) ?></div>
            <div class="stat-label">Pending Commission</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-primary"><i class="fas fa-check-circle"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['paid_commission'] ?? 0) ?></div>
            <div class="stat-label">Paid Commission</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="chart-card">
            <div class="chart-title">Monthly Commissions (Last 12 Months)</div>
            <div class="chart-container" style="height:280px"><canvas id="commissionsChart"></canvas></div>
        </div>
    </div>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-dollar-sign me-2 text-success"></i>Commission Details (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="accepted" <?= $statusFilter === 'accepted' ? 'selected' : '' ?>>Accepted</option>
                    <option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                </select>
                <input type="date" class="form-control" style="max-width:160px" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" placeholder="From">
                <input type="date" class="form-control" style="max-width:160px" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" placeholder="To">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="commissions.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Service</th><th>Category</th><th>Provider</th><th>Amount</th><th>Rate</th><th>Commission</th><th>Status</th><th>Date</th></tr>
            </thead>
            <tbody>
                <?php if (empty($commissions)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No commission records found</td></tr>
                <?php else: foreach ($commissions as $c): ?>
                    <tr>
                        <td>#<?= $c['id'] ?></td>
                        <td><?= htmlspecialchars($c['title'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-approved"><?= htmlspecialchars($c['category_name'] ?? 'N/A') ?></span></td>
                        <td><?= htmlspecialchars($c['provider_name'] ?? 'Unassigned') ?></td>
                        <td>&#8377;<?= number_format($c['service_amount'] ?? 0) ?></td>
                        <td><?= $c['commission_rate'] ?? 0 ?>%</td>
                        <td><strong>&#8377;<?= number_format($c['platform_commission'] ?? 0) ?></strong></td>
                        <td><span class="badge-status badge-<?= $c['status'] ?>"><?= ucfirst(str_replace('_', ' ', $c['status'])) ?></span></td>
                        <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="table-footer">
        <span class="pagination-info">Showing <?= $offset + 1 ?>-<?= min($offset + $perPage, $total) ?> of <?= $total ?></span>
        <nav><ul class="pagination mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page - 1 ?>, 'filterForm')">&laquo;</a></li>
            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $i ?>, 'filterForm')"><?= $i ?></a></li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page + 1 ?>, 'filterForm')">&raquo;</a></li>
        </ul></nav>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    fetch('/admin/api/dashboard.php?action=monthly_commissions')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const ctx = document.getElementById('commissionsChart');
                if (ctx) {
                    new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: data.data.map(d => d.month),
                            datasets: [{
                                label: 'Commission (Rs)',
                                data: data.data.map(d => d.total),
                                backgroundColor: '#059669',
                                borderRadius: 6,
                                barThickness: 28
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        })
        .catch(() => {});
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
