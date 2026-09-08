<?php
// Require admin authentication — no public dashboard preview.
require_once __DIR__ . '/auth/check_auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db();

$totalUsers = $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetchColumn();
$studentCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$ownerCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner'")->fetchColumn();
$spCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'service_provider'")->fetchColumn();
$totalProperties = $pdo->query("SELECT COUNT(*) FROM properties")->fetchColumn();
$activeBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status IN ('confirmed','active')")->fetchColumn();
$monthlyRevenue = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE status IN ('confirmed','active','completed') AND EXTRACT(MONTH FROM created_at) = EXTRACT(MONTH FROM CURRENT_DATE) AND EXTRACT(YEAR FROM created_at) = EXTRACT(YEAR FROM CURRENT_DATE)")->fetchColumn();
$pendingVerifications = $pdo->query("SELECT COUNT(*) FROM owner_verifications WHERE police_verification_status = 'pending'")->fetchColumn();
$activeSubscriptions = $pdo->query("SELECT COUNT(*) FROM owner_subscriptions WHERE status = 'active'")->fetchColumn();
$totalCommissions = $pdo->query("SELECT COALESCE(SUM(commission_amount), 0) FROM commissions WHERE status = 'deducted' OR status = 'paid'")->fetchColumn();
$platformCommission = $totalCommissions;
$totalMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
$unreadMessages = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
$recentUsers = $pdo->query("SELECT id, full_name, email, role, created_at FROM users WHERE role != 'admin' ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recentProperties = $pdo->query("SELECT id, title, city, status, created_at FROM properties ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recentBookings = $pdo->query("SELECT b.id, p.title, b.total_amount, b.status, b.created_at FROM bookings b LEFT JOIN properties p ON b.property_id = p.id ORDER BY b.created_at DESC LIMIT 5")->fetchAll();
$recentServices = $pdo->query("SELECT sr.id, sc.name as category, sr.service_amount, sr.platform_commission, sr.status, sr.created_at FROM service_requests sr LEFT JOIN service_categories sc ON sr.category_id = sc.id ORDER BY sr.created_at DESC LIMIT 5")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-primary"><i class="fas fa-users"></i></div>
            <div class="stat-value"><?= number_format($totalUsers) ?></div>
            <div class="stat-label">Total Users</div>
            <div class="stat-detail"><?= number_format($studentCount) ?> students &middot; <?= number_format($ownerCount) ?> owners &middot; <?= number_format($spCount) ?> providers</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-building"></i></div>
            <div class="stat-value"><?= number_format($totalProperties) ?></div>
            <div class="stat-label">Total Properties</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-info"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-value"><?= number_format($activeBookings) ?></div>
            <div class="stat-label">Active Bookings</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-rupee-sign"></i></div>
            <div class="stat-value">&#8377;<?= number_format($monthlyRevenue) ?></div>
            <div class="stat-label">Monthly Revenue</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-danger"><i class="fas fa-envelope"></i></div>
            <div class="stat-value"><?= number_format($totalMessages) ?></div>
            <div class="stat-label">Contact Messages</div>
            <div class="stat-detail"><?= number_format($unreadMessages) ?> unread</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-purple"><i class="fas fa-credit-card"></i></div>
            <div class="stat-value"><?= number_format($activeSubscriptions) ?></div>
            <div class="stat-label">Active Subscriptions</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-teal"><i class="fas fa-tools"></i></div>
            <div class="stat-value">&#8377;<?= number_format($totalCommissions) ?></div>
            <div class="stat-label">Service Commissions</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-pink"><i class="fas fa-dollar-sign"></i></div>
            <div class="stat-value">&#8377;<?= number_format($platformCommission) ?></div>
            <div class="stat-label">Platform Commission</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="chart-card">
            <div class="chart-title">Monthly Signups (Last 12 Months)</div>
            <div class="chart-container" style="height:280px"><canvas id="signupsChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <div class="chart-title">Properties by City</div>
            <div class="chart-container" style="height:280px"><canvas id="cityChart"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="chart-card">
            <div class="chart-title">Users by Role</div>
            <div class="chart-container" style="height:280px"><canvas id="roleChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="chart-card">
            <div class="chart-title">Monthly Bookings (Last 12 Months)</div>
            <div class="chart-container" style="height:280px"><canvas id="bookingsChart"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="table-card">
            <div class="table-header">
                <h6><i class="fas fa-user-plus me-2 text-primary"></i>Recent Users</h6>
                <a href="/admin/pages/users.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentUsers)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No users yet</td></tr>
                        <?php else: foreach ($recentUsers as $u): ?>
                            <tr>
                                <td><?= htmlspecialchars($u['full_name']) ?></td>
                                <td><?= htmlspecialchars($u['email']) ?></td>
                                <td><span class="badge-status badge-<?= $u['role'] === 'student' ? 'approved' : ($u['role'] === 'owner' ? 'active' : 'pending') ?>"><?= ucfirst(str_replace('_', ' ', $u['role'])) ?></span></td>
                                <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="table-card">
            <div class="table-header">
                <h6><i class="fas fa-building me-2 text-success"></i>Recent Properties</h6>
                <a href="/admin/pages/properties.php" class="btn btn-sm btn-outline-success">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Title</th><th>City</th><th>Status</th><th>Listed</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentProperties)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No properties yet</td></tr>
                        <?php else: foreach ($recentProperties as $p): ?>
                            <tr>
                                <td><?= htmlspecialchars($p['title']) ?></td>
                                <td><?= htmlspecialchars($p['city'] ?? 'N/A') ?></td>
                                <td><span class="badge-status badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                                <td><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="table-card">
            <div class="table-header">
                <h6><i class="fas fa-calendar me-2 text-info"></i>Recent Bookings</h6>
                <a href="/admin/pages/bookings.php" class="btn btn-sm btn-outline-info">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Property</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentBookings)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No bookings yet</td></tr>
                        <?php else: foreach ($recentBookings as $b): ?>
                            <tr>
                                <td><?= htmlspecialchars($b['title'] ?? 'N/A') ?></td>
                                <td>&#8377;<?= number_format($b['total_amount']) ?></td>
                                <td><span class="badge-status badge-<?= $b['status'] ?>"><?= ucfirst($b['status']) ?></span></td>
                                <td><?= date('d M Y', strtotime($b['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="table-card">
            <div class="table-header">
                <h6><i class="fas fa-wrench me-2 text-warning"></i>Recent Services</h6>
                <a href="/admin/pages/services.php" class="btn btn-sm btn-outline-warning">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Category</th><th>Amount</th><th>Commission</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (empty($recentServices)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No services yet</td></tr>
                        <?php else: foreach ($recentServices as $s): ?>
                            <tr>
                                <td><?= htmlspecialchars($s['category']) ?></td>
                                <td>&#8377;<?= number_format($s['service_amount']) ?></td>
                                <td>&#8377;<?= number_format($s['platform_commission']) ?></td>
                                <td><span class="badge-status badge-<?= $s['status'] ?>"><?= ucfirst($s['status']) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
