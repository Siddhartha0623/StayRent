<?php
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

validateCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$pdo = db();
$adminId = $_SESSION['admin_id'];
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

function logAction($pdo, $adminId, $action, $targetType, $targetId, $details, $ip) {
    $stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (:admin_id, :action, :target_type, :target_id, :details, :ip, NOW())");
    $stmt->execute([':admin_id' => $adminId, ':action' => $action, ':target_type' => $targetType, ':target_id' => $targetId, ':details' => json_encode($details), ':ip' => $ip]);
}

switch ($action) {
    case 'update_user_status':
        $userId = (int)($_POST['user_id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        if ($userId > 0 && in_array($status, ['active', 'inactive'])) {
            $isActive = $status === 'active' ? 1 : 0;
            $stmt = $pdo->prepare("UPDATE users SET is_active = :is_active, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':is_active' => $isActive, ':id' => $userId]);
            logAction($pdo, $adminId, 'update_status', 'user', $userId, "User #{$userId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => "User status updated to {$status}"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    case 'delete_user':
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id AND role != 'admin'");
            $stmt->execute([':id' => $userId]);
            logAction($pdo, $adminId, 'delete', 'user', $userId, "Deleted user #{$userId}", $ip);
            echo json_encode(['success' => true, 'message' => 'User deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID']);
        }
        break;

    case 'update_property_status':
        $propId = (int)($_POST['property_id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        if ($propId > 0) {
            $stmt = $pdo->prepare("UPDATE properties SET status = :status, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':status' => $status, ':id' => $propId]);
            logAction($pdo, $adminId, 'update_status', 'property', $propId, "Property #{$propId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => "Property status updated"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid property ID']);
        }
        break;

    case 'delete_property':
        $propId = (int)($_POST['property_id'] ?? 0);
        if ($propId > 0) {
            $stmt = $pdo->prepare("DELETE FROM properties WHERE id = :id");
            $stmt->execute([':id' => $propId]);
            logAction($pdo, $adminId, 'delete', 'property', $propId, "Deleted property #{$propId}", $ip);
            echo json_encode(['success' => true, 'message' => 'Property deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid property ID']);
        }
        break;

    case 'verify_owner':
        $userId = (int)($_POST['user_id'] ?? 0);
        $status = $_POST['status'] ?? 'verified';
        if ($userId > 0 && in_array($status, ['verified', 'rejected'])) {
            $vStmt = $pdo->prepare("SELECT id FROM owner_verifications WHERE user_id = :uid ORDER BY id DESC LIMIT 1");
            $vStmt->execute([':uid' => $userId]);
            $ver = $vStmt->fetch();
            if ($ver) {
                $stmt = $pdo->prepare("UPDATE owner_verifications SET police_verification_status = :status, verified_at = NOW(), reviewed_by = :admin_id, updated_at = NOW() WHERE id = :id");
                $stmt->execute([':status' => $status, ':admin_id' => $adminId, ':id' => $ver['id']]);
            }
            if ($status === 'verified') {
                $u = $pdo->prepare("UPDATE users SET is_verified = TRUE, updated_at = NOW() WHERE id = :id");
                $u->execute([':id' => $userId]);
            }
            logAction($pdo, $adminId, 'verify', 'owner', $userId, "Owner #{$userId} {$status}", $ip);
            echo json_encode(['success' => true, 'message' => "Owner {$status}"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    case 'verify_service_provider':
        $spId = (int)($_POST['provider_id'] ?? 0);
        if ($spId > 0) {
            $stmt = $pdo->prepare("UPDATE service_providers SET is_verified = TRUE, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':id' => $spId]);
            logAction($pdo, $adminId, 'verify', 'service_provider', $spId, "Provider #{$spId} verified", $ip);
            echo json_encode(['success' => true, 'message' => 'Provider verified']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid provider ID']);
        }
        break;

    case 'update_provider_status':
        $spId = (int)($_POST['provider_id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        if ($spId > 0 && in_array($status, ['active', 'inactive'])) {
            $isAvailable = $status === 'active' ? 1 : 0;
            $stmt = $pdo->prepare("UPDATE service_providers SET is_available = :is_available, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':is_available' => $isAvailable, ':id' => $spId]);
            logAction($pdo, $adminId, 'update_status', 'service_provider', $spId, "Provider #{$spId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => 'Provider status updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    case 'suspend_service_provider':
    case 'unsuspend_service_provider':
        $spId = (int)($_POST['provider_id'] ?? 0);
        $suspending = $action === 'suspend_service_provider';
        if ($spId > 0) {
            $stmt = $pdo->prepare("SELECT sp.id, sp.user_id, u.full_name, u.email FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE sp.id = :id");
            $stmt->execute([':id' => $spId]);
            $prov = $stmt->fetch();
            if (!$prov) {
                echo json_encode(['success' => false, 'message' => 'Provider not found']);
                break;
            }
            $stmt = $pdo->prepare("UPDATE service_providers SET is_suspended = :susp, is_available = :avail, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':susp' => $suspending ? 1 : 0, ':avail' => $suspending ? 0 : 1, ':id' => $spId]);

            // Notify the provider
            $notif = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, data, created_at) VALUES (:uid, :title, :message, 'account', :data, NOW())");
            $notif->execute([
                ':uid' => $prov['user_id'],
                ':title' => $suspending ? 'Account Suspended' : 'Account Reactivated',
                ':message' => $suspending
                    ? 'Your service provider account has been suspended by the admin. Contact support for details.'
                    : 'Your service provider account has been reactivated. You can start accepting requests.',
                ':data' => json_encode(['provider_id' => $spId]),
            ]);

            logAction($pdo, $adminId, $suspending ? 'suspend' : 'unsuspend', 'service_provider', $spId, "Provider #{$spId} " . ($suspending ? 'suspended' : 'reactivated') . " ({$prov['full_name']})", $ip);
            echo json_encode(['success' => true, 'message' => $suspending ? 'Provider suspended' : 'Provider reactivated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid provider ID']);
        }
        break;

    case 'update_category_status':
        $catId = (int)($_POST['category_id'] ?? 0);
        $status = $_POST['status'] ?? 'active';
        if ($catId > 0 && in_array($status, ['active', 'inactive'])) {
            $isActive = $status === 'active' ? 1 : 0;
            $stmt = $pdo->prepare("UPDATE service_categories SET is_active = :is_active WHERE id = :id");
            $stmt->execute([':is_active' => $isActive, ':id' => $catId]);
            logAction($pdo, $adminId, 'update_status', 'service_category', $catId, "Category #{$catId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => 'Category status updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    case 'save_settings':
        $settings = $_POST['settings'] ?? [];
        if (!empty($settings)) {
            foreach ($settings as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO platform_settings (setting_key, setting_value) VALUES (:key, :value) ON CONFLICT (setting_key) DO UPDATE SET setting_value = :value2");
                $stmt->execute([':key' => $key, ':value' => $value, ':value2' => $value]);
            }
            logAction($pdo, $adminId, 'update', 'settings', null, 'Settings updated', $ip);
            echo json_encode(['success' => true, 'message' => 'Settings saved']);
        } else {
            echo json_encode(['success' => false, 'message' => 'No settings provided']);
        }
        break;

    case 'update_booking_status':
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $status    = $_POST['status'] ?? '';
        $reason    = isset($_POST['reason']) && $_POST['reason'] !== '' ? trim((string) $_POST['reason']) : null;

        // Only transitions that mirror the public booking lifecycle are allowed.
        // 'active' / 'completed' are system-derived (created by the payment +
        // tenancy flow) and must not be forced by a bare admin status update.
        if ($bookingId <= 0 || !in_array($status, ['confirmed', 'cancelled'], true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
            break;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $bookingId]);
            $booking = $stmt->fetch();
            if (!$booking) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Booking not found']);
                break;
            }
            $current = $booking['status'];
            $now = date('Y-m-d H:i:s');

            if ($status === 'confirmed') {
                // pending -> confirmed (mirrors api/bookings/approve.php)
                if ($current !== 'pending') {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Only pending bookings can be confirmed']);
                    break;
                }
                $pdo->prepare("UPDATE bookings SET status = 'confirmed', updated_at = :now WHERE id = :id")
                    ->execute([':now' => $now, ':id' => $bookingId]);

                $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, data, created_at) VALUES (:uid, :title, :message, 'booking', :data, :now)")
                    ->execute([
                        ':uid'     => (int) $booking['student_id'],
                        ':title'   => 'Booking Confirmed',
                        ':message' => "Your booking for property #{$booking['property_id']} has been confirmed by the admin.",
                        ':data'    => json_encode(['booking_id' => $bookingId, 'source' => 'admin']),
                        ':now'     => $now,
                    ]);
            } else {
                // pending|confirmed|active -> cancelled (mirrors cancel.php,
                // reject.php and api/tenancies/cancel.php)
                if (!in_array($current, ['pending', 'confirmed', 'active'], true)) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => "A {$current} booking cannot be cancelled"]);
                    break;
                }

                // Cancelling an active booking must also cancel its active tenancy
                // and release the property (mirrors api/tenancies/cancel.php).
                if ($current === 'active') {
                    $tStmt = $pdo->prepare("SELECT id, property_id, student_id FROM tenancies WHERE booking_id = :bid AND status = 'active' FOR UPDATE");
                    $tStmt->execute([':bid' => $bookingId]);
                    $tenancy = $tStmt->fetch();
                    if ($tenancy) {
                        $pdo->prepare("UPDATE tenancies SET status = 'cancelled', cancelled_at = :now, updated_at = :now WHERE id = :id AND status = 'active'")
                            ->execute([':now' => $now, ':id' => (int) $tenancy['id']]);
                        $pdo->prepare("UPDATE properties SET is_available = true, updated_at = :now WHERE id = :id")
                            ->execute([':now' => $now, ':id' => (int) $tenancy['property_id']]);
                    }
                }

                $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now WHERE id = :id")
                    ->execute([':reason' => $reason, ':now' => $now, ':id' => $bookingId]);

                // Notify both affected parties.
                $notif = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, data, created_at) VALUES (:uid, :title, :message, 'booking', :data, :now)");
                $notif->execute([
                    ':uid'     => (int) $booking['student_id'],
                    ':title'   => 'Booking Cancelled',
                    ':message' => "Your booking for property #{$booking['property_id']} has been cancelled by the admin." . ($reason !== null ? " Reason: {$reason}" : ''),
                    ':data'    => json_encode(['booking_id' => $bookingId, 'source' => 'admin']),
                    ':now'     => $now,
                ]);
                $notif->execute([
                    ':uid'     => (int) $booking['owner_id'],
                    ':title'   => $current === 'active' ? 'Tenancy Cancelled' : 'Booking Cancelled',
                    ':message' => ($current === 'active'
                            ? "The tenancy for property #{$booking['property_id']} has been cancelled by the admin."
                            : "A booking for property #{$booking['property_id']} has been cancelled by the admin.")
                        . ($reason !== null ? " Reason: {$reason}" : ''),
                    ':data'    => json_encode(['booking_id' => $bookingId, 'source' => 'admin']),
                    ':now'     => $now,
                ]);
            }

            logAction($pdo, $adminId, 'update_status', 'booking', $bookingId, "Booking #{$bookingId} set to {$status}", $ip);
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => "Booking status updated to {$status}"]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode(['success' => false, 'message' => 'Failed to update booking status']);
        }
        break;

    case 'delete_review':
        $reviewId = (int)($_POST['review_id'] ?? 0);
        if ($reviewId > 0) {
            $stmt = $pdo->prepare("DELETE FROM reviews WHERE id = :id");
            $stmt->execute([':id' => $reviewId]);
            logAction($pdo, $adminId, 'delete', 'review', $reviewId, "Deleted review #{$reviewId}", $ip);
            echo json_encode(['success' => true, 'message' => 'Review deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid review ID']);
        }
        break;

    case 'update_complaint':
        $complaintId = (int)($_POST['complaint_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $remarks = $_POST['admin_remarks'] ?? null;
        if ($complaintId > 0 && in_array($status, ['open', 'in_review', 'resolved', 'closed'])) {
            $updates = ['status = :status'];
            $params = [':status' => $status, ':id' => $complaintId];
            if ($remarks !== null) {
                $updates[] = 'admin_remarks = :remarks';
                $params[':remarks'] = $remarks;
            }
            if (in_array($status, ['resolved', 'closed'])) {
                $updates[] = 'resolved_by = :admin_id';
                $updates[] = 'resolved_at = NOW()';
                $params[':admin_id'] = $adminId;
            }
            $stmt = $pdo->prepare("UPDATE complaints SET " . implode(', ', $updates) . " WHERE id = :id");
            $stmt->execute($params);
            logAction($pdo, $adminId, 'update_status', 'complaint', $complaintId, "Complaint #{$complaintId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => "Complaint updated to {$status}"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    case 'update_emergency_alert':
        $alertId = (int)($_POST['alert_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if ($alertId > 0 && in_array($status, ['sent', 'acknowledged', 'resolved'])) {
            $updates = ['status = :status'];
            $params = [':status' => $status, ':id' => $alertId];
            if ($status === 'resolved') {
                $updates[] = 'resolved_at = NOW()';
            }
            $stmt = $pdo->prepare("UPDATE emergency_alerts SET " . implode(', ', $updates) . " WHERE id = :id");
            $stmt->execute($params);
            logAction($pdo, $adminId, 'update_status', 'emergency_alert', $alertId, "Alert #{$alertId} set to {$status}", $ip);
            echo json_encode(['success' => true, 'message' => "Alert updated to {$status}"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
