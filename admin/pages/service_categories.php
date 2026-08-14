<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();

$categories = $pdo->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM service_providers sp WHERE sp.category_id = c.id) AS provider_count,
           (SELECT COUNT(*) FROM service_requests sr WHERE sr.category_id = c.id) AS request_count
    FROM service_categories c
    ORDER BY c.is_active DESC, c.name ASC
")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-tools me-2 text-warning"></i>Service Categories (<?= count($categories) ?>)</h6>
        <span class="text-muted small">Only the 8 active categories appear in the customer Services flow.</span>
    </div>
    <div class="table-responsive">
        <table class="table sp-table">
            <colgroup>
                <col style="width:70px">
                <col style="width:200px">
                <col style="width:120px">
                <col style="width:110px">
                <col style="width:110px">
                <col style="width:110px">
                <col style="width:130px">
                <col style="width:140px">
            </colgroup>
            <thead>
                <tr>
                    <th class="col-center">ID</th>
                    <th>Name</th>
                    <th>Slug</th>
                    <th class="col-center">Icon</th>
                    <th class="col-center">Commission</th>
                    <th class="col-center">Providers</th>
                    <th class="col-center">Requests</th>
                    <th class="col-center">Status</th>
                    <th class="col-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No categories found</td></tr>
                <?php else: foreach ($categories as $c): ?>
                    <tr class="<?= $c['is_active'] ? '' : 'table-secondary' ?>">
                        <td class="col-center">#<?= $c['id'] ?></td>
                        <td><strong><?= htmlspecialchars($c['name']) ?></strong>
                            <div class="small text-muted"><?= htmlspecialchars($c['description'] ?? '') ?></div>
                        </td>
                        <td><code><?= htmlspecialchars($c['slug']) ?></code></td>
                        <td class="col-center"><span class="badge-ico"><?= htmlspecialchars($c['icon']) ?></span></td>
                        <td class="col-center"><?= (float)$c['commission_rate'] ?>%</td>
                        <td class="col-center"><?= $c['provider_count'] ?></td>
                        <td class="col-center"><?= $c['request_count'] ?></td>
                        <td class="col-center"><span class="badge-status badge-<?= $c['is_active'] ? 'active' : 'inactive' ?>"><?= $c['is_active'] ? '✔ Active' : '✖ Inactive' ?></span></td>
                        <td class="col-center actions-cell">
                            <button class="btn btn-sm btn-outline-<?= $c['is_active'] ? 'warning' : 'success' ?> btn-action" onclick="toggleCategory(<?= $c['id'] ?>, '<?= $c['is_active'] ? 'inactive' : 'active' ?>')" title="<?= $c['is_active'] ? 'Deactivate' : 'Activate' ?>"><i class="fas fa-<?= $c['is_active'] ? 'ban' : 'check' ?>"></i> <?= $c['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleCategory(id, status) {
    confirmAction('Set this category to ' + status + '? It will ' + (status === 'active' ? 'appear in the customer Services flow.' : 'be hidden from the customer Services flow.'), () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_category_status');
        fd.append('category_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
