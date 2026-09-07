<?php
/**
 * StayRent Admin - Contact Messages API
 *
 * GET  /admin/api/messages.php?action=list[&search=&status=&sort=&page=&per_page=]
 * GET  /admin/api/messages.php?action=get&id=NN
 * POST /admin/api/messages.php  (CSRF form post)
 *   action=mark_read|mark_unread|reply|archive|restore|delete + id
 *
 * Auth: admin session required; mutations require a valid CSRF token.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$action = trim($_POST['action'] ?? $_GET['action'] ?? '');
$adminId = (int) $_SESSION['admin_id'];
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

const CM_STATUSES = ['unread', 'read', 'replied', 'archived'];

function cmLog($pdo, $adminId, $action, $messageId, $details, $ip): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at)
         VALUES (:admin_id, :action, 'contact_message', :target_id, :details, :ip, NOW())"
    );
    $stmt->execute([
        ':admin_id'  => $adminId,
        ':action'    => $action,
        ':target_id' => $messageId,
        ':details'   => json_encode($details),
        ':ip'        => $ip,
    ]);
}

function cmFetchMessage(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        "SELECT id, name, email, phone, subject, message, status, admin_reply,
                replied_at, read_at, created_at, updated_at
         FROM contact_messages WHERE id = :id"
    );
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function cmJson(bool $success, string $message, array $extra = []): void
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

if ($method === 'GET') {
    switch ($action) {
        case 'list':
            $search = trim($_GET['search'] ?? '');
            $status = trim($_GET['status'] ?? '');
            $sort   = trim($_GET['sort'] ?? 'newest');
            $page   = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));

            if ($status !== '' && !in_array($status, CM_STATUSES, true)) {
                $status = '';
            }

            $where = 'WHERE 1=1';
            $params = [];
            if ($search !== '') {
                $where .= ' AND (name LIKE :s1 OR email LIKE :s2 OR subject LIKE :s3 OR message LIKE :s4)';
                $like = "%{$search}%";
                $params[':s1'] = $like;
                $params[':s2'] = $like;
                $params[':s3'] = $like;
                $params[':s4'] = $like;
            }
            if ($status !== '') {
                $where .= ' AND status = :status';
                $params[':status'] = $status;
            }
            $order = $sort === 'oldest' ? 'm.created_at ASC' : 'm.created_at DESC';

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages m {$where}");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT m.id, m.name, m.email, m.phone, m.subject, m.message, m.status,
                        m.admin_reply, m.replied_at, m.read_at, m.created_at
                 FROM contact_messages m {$where}
                 ORDER BY {$order}
                 LIMIT :limit OFFSET :offset"
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
            $stmt->execute();
            $items = $stmt->fetchAll();

            echo json_encode([
                'success' => true,
                'message' => 'Messages retrieved',
                'data' => [
                    'items'       => $items,
                    'pagination'  => [
                        'current_page' => $page,
                        'per_page'     => $perPage,
                        'total_items'  => $total,
                        'total_pages'  => max(1, (int) ceil($total / $perPage)),
                    ],
                ],
            ]);
            exit;

        case 'get':
            $id = (int) ($_GET['id'] ?? 0);
            $msg = $id > 0 ? cmFetchMessage($pdo, $id) : null;
            if (!$msg) {
                cmJson(false, 'Message not found', ['data' => null]);
            }
            echo json_encode(['success' => true, 'message' => 'Message retrieved', 'data' => $msg]);
            exit;

        default:
            cmJson(false, 'Invalid action');
    }
}

if ($method === 'POST') {
    validateCsrfToken();

    if ($action === 'list' || $action === 'get') {
        cmJson(false, 'Use GET for ' . $action);
    }

    $id = (int) ($_POST['id'] ?? 0);
    $msg = $id > 0 ? cmFetchMessage($pdo, $id) : null;
    if (!$msg) {
        cmJson(false, 'Message not found');
    }

    switch ($action) {
        case 'mark_read':
            $pdo->prepare(
                "UPDATE contact_messages
                 SET status = :status, read_at = COALESCE(read_at, NOW()), updated_at = NOW()
                 WHERE id = :id"
            )->execute([':status' => 'read', ':id' => $id]);
            cmLog($pdo, $adminId, 'read_message', $id, "Message #{$id} marked read", $ip);
            cmJson(true, 'Message marked as read');
            break;

        case 'mark_unread':
            $pdo->prepare(
                "UPDATE contact_messages SET status = 'unread', read_at = NULL, updated_at = NOW() WHERE id = :id"
            )->execute([':id' => $id]);
            cmLog($pdo, $adminId, 'mark_unread', $id, "Message #{$id} marked unread", $ip);
            cmJson(true, 'Message marked as unread');
            break;

        case 'reply':
            $replyText = trim($_POST['reply'] ?? '');
            if ($replyText === '' || mb_strlen($replyText) < 2) {
                cmJson(false, 'Reply cannot be empty');
            }
            $pdo->prepare(
                "UPDATE contact_messages
                 SET admin_reply = :reply, replied_at = NOW(), status = 'replied',
                     read_at = COALESCE(read_at, NOW()), updated_at = NOW()
                 WHERE id = :id"
            )->execute([':reply' => $replyText, ':id' => $id]);

            $emailSent = false;
            $emailNote = '';
            $helperPath = __DIR__ . '/../../api/helpers/email.php';
            if (is_file($helperPath)) {
                require_once $helperPath;
                $html  = '<p>Hello ' . htmlspecialchars($msg['name']) . ',</p>';
                $html .= '<p>Thank you for contacting StayRent. Here is our reply:</p>';
                $html .= '<blockquote style="border-left:4px solid #4f46e5;margin:0;padding:8px 16px;background:#f5f5f7;">' .
                         nl2br(htmlspecialchars($replyText)) . '</blockquote>';
                $html .= '<p>— StayRent Support</p>';
                try {
                    $emailSent = emailSend($msg['email'], 'Re: ' . $msg['subject'], $html);
                } catch (Throwable $e) {
                    error_log('[contact_messages] reply email failed: ' . $e->getMessage());
                    $emailSent = false;
                }
                $emailNote = $emailSent ? ' sent' : ' (email delivery skipped - reply saved)';
            } else {
                $emailNote = ' (email helper unavailable - reply saved)';
            }

            cmLog($pdo, $adminId, 'reply_message', $id, "Replied to message #{$id} from {$msg['email']}", $ip);
            cmJson(true, 'Reply sent and saved' . $emailNote);
            break;

        case 'archive':
            $pdo->prepare(
                "UPDATE contact_messages SET status = 'archived', updated_at = NOW() WHERE id = :id"
            )->execute([':id' => $id]);
            cmLog($pdo, $adminId, 'archive_message', $id, "Message #{$id} archived", $ip);
            cmJson(true, 'Message archived');
            break;

        case 'restore':
            $newStatus = $msg['status'] === 'archived' && $msg['admin_reply'] !== null ? 'replied' : ($msg['status'] === 'archived' ? 'read' : $msg['status']);
            $pdo->prepare(
                "UPDATE contact_messages SET status = :status, updated_at = NOW() WHERE id = :id"
            )->execute([':status' => $newStatus, ':id' => $id]);
            cmLog($pdo, $adminId, 'restore_message', $id, "Message #{$id} restored to '{$newStatus}'", $ip);
            cmJson(true, 'Message restored from archive');
            break;

        case 'delete':
            $pdo->prepare("DELETE FROM contact_messages WHERE id = :id")->execute([':id' => $id]);
            cmLog($pdo, $adminId, 'delete_message', $id, "Message #{$id} deleted", $ip);
            cmJson(true, 'Message deleted');
            break;

        default:
            cmJson(false, 'Invalid action');
    }
}

cmJson(false, 'Method not allowed');