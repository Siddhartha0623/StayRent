<?php
/**
 * StayRent API - Admin List Users
 *
 * GET /api/admin/users.php?role=student&search=rahul&page=1
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$role    = $_GET['role'] ?? null;
$search  = $_GET['search'] ?? null;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $where = [];
    $params = [];

    if ($role && in_array($role, ['student', 'citizen', 'owner', 'service_provider', 'admin'])) {
        $where[] = 'u.role = :role';
        $params[':role'] = $role;
    }
    if ($search) {
        $where[] = '(u.full_name LIKE :s1 OR u.email LIKE :s2 OR u.phone LIKE :s3)';
        $params[':s1'] = "%$search%";
        $params[':s2'] = "%$search%";
        $params[':s3'] = "%$search%";
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM users u $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT u.id, u.uuid, u.full_name, u.email, u.phone, u.role,
               u.profile_photo, u.city, u.is_active, u.is_verified,
               u.last_login_at, u.created_at
        FROM users u
        $whereClause
        ORDER BY u.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $users = $stmt->fetchAll();

    $formatted = array_map(function ($u) {
        return [
            'id'            => (int) $u['id'],
            'uuid'          => $u['uuid'],
            'full_name'     => $u['full_name'],
            'email'         => $u['email'],
            'phone'         => $u['phone'],
            'role'          => $u['role'],
            'city'          => $u['city'],
            'is_active'     => (bool) $u['is_active'],
            'is_verified'   => (bool) $u['is_verified'],
            'profile_photo' => $u['profile_photo'],
            'last_login_at' => $u['last_login_at'],
            'created_at'    => $u['created_at'],
        ];
    }, $users);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load users.');
    }
}
