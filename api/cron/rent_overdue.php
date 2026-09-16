<?php
/**
 * StayRent API - Rent Processing Cron
 *
 * GET /api/cron/rent_overdue.php
 *
 * Scheduled job (system cron / Vercel cron / any scheduler that can hit a URL):
 *   1. Honors per-owner reminder/grace config (falling back to platform
 *      defaults seeded by migration 020: rent_reminder_days_before,
 *      rent_grace_days, rent_late_fee_percent).
 *   2. Flips pending rent installments to 'overdue' once the grace window has
 *      fully elapsed, applying the platform/owner late-fee percentage to
 *      installment.late_fee and recording a 'late_fee' debit settlement.
 *   3. Notifies the tenant about newly-overdue installments.
 *   4. Sends rent reminders for installments due in `reminder_days_before`
 *      days (deduplicated - one reminder per installment).
 *
 * Auth: requires `Authorization: Bearer <CRON_SECRET>` when CRON_SECRET is
 * set. Production refuses to run without CRON_SECRET. The endpoint is PUBLIC
 * (no user token) so cron systems without login access can hit it.
 */

require_once __DIR__ . '/../bootstrap.php';

$cronSecret = (string) env('CRON_SECRET', '');
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = '';
if (preg_match('/^Bearer\s+(.+)$/i', trim((string) $authHeader), $m)) {
    $token = trim($m[1]);
}

if (APP_ENV === 'production') {
    if ($cronSecret === '' || !hash_equals($cronSecret, $token)) {
        sendForbidden('Invalid or missing cron secret');
    }
} elseif ($cronSecret !== '' && !hash_equals($cronSecret, $token)) {
    sendForbidden('Invalid cron secret');
}

try {
    $db   = db();
    $now  = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    // ─── Platform defaults ─────────────────────────────────────
    $defGrace   = max(0, (int) settingValue($db, 'rent_grace_days', '5'));
    $defRemind  = max(0, (int) settingValue($db, 'rent_reminder_days_before', '3'));
    $lateFeePct = max(0, (float) settingValue($db, 'rent_late_fee_percent', '0'));

    // ─── Active tenancies with their effective owner config ────
    $stmt = $db->prepare("
        SELECT t.id,
               t.student_id, t.owner_id, t.property_id, t.rent_per_month, t.payment_plan,
               COALESCE(orc.grace_days, :dg)            AS grace_days,
               COALESCE(orc.reminder_days_before, :dr)  AS remind_days,
               CASE WHEN orc.enabled IS NULL THEN true ELSE orc.enabled END AS enabled
        FROM tenancies t
        LEFT JOIN owner_reminder_config orc
               ON orc.owner_id = t.owner_id AND orc.property_id = t.property_id
        WHERE t.status = 'active'
    ");
    $stmt->execute([':dg' => $defGrace, ':dr' => $defRemind]);
    $tenancies = $stmt->fetchAll();

    $stats = [
        'tenancies_scanned'  => count($tenancies),
        'marked_overdue'     => 0,
        'late_fees_applied'  => 0,
        'reminders_sent'     => 0,
        'grace'              => $defGrace,
        'remind'             => $defRemind,
        'late_fee_percent'   => $lateFeePct,
    ];

    foreach ($tenancies as $t) {
        $graceDays  = max(0, (int) $t['grace_days']);
        $remindDays = max(0, (int) $t['remind_days']);
        $enabled    = $t['enabled'] === true || $t['enabled'] === 't';

        // ── (a) Mark overdue after the grace window ─────────────
        $cutoff = date('Y-m-d', strtotime("-{$graceDays} days", strtotime($today)));
        $flip = $db->prepare("
            UPDATE rent_installments ri
            SET status    = 'overdue',
                late_fee  = CASE WHEN :pct > 0
                                 THEN round((ri.amount * :pct / 100.0)::numeric, 2)
                                 ELSE 0.00 END,
                updated_at = :now
            WHERE ri.tenancy_id = :tid
              AND ri.status = 'pending'
              AND ri.due_date < :cutoff
            RETURNING ri.id, ri.month_number, ri.due_date, ri.amount, ri.late_fee
        ");
        $flip->execute([
            ':pct'    => $lateFeePct,
            ':now'    => $now,
            ':tid'    => (int) $t['id'],
            ':cutoff' => $cutoff,
        ]);
        $overdue = $flip->fetchAll();

        foreach ($overdue as $o) {
            $stats['marked_overdue']++;
            $lateFee = (float) $o['late_fee'];

            // Record a late-fee settlement (idempotent: flips are one-shot).
            if ($lateFee > 0) {
                $set = $db->prepare("
                    INSERT INTO tenancy_settlements
                        (tenancy_id, type, direction, amount, note, created_by, created_at)
                    VALUES (:tid, 'late_fee', 'debit', :amt, :note, :by, :now)
                ");
                $set->execute([
                    ':tid'  => (int) $t['id'],
                    ':amt'  => $lateFee,
                    ':note' => 'Late fee for month ' . $o['month_number'] . ' (rent installment #' . $o['id'] . ')',
                    ':by'   => (int) $t['owner_id'],
                    ':now'  => $now,
                ]);
                $stats['late_fees_applied']++;
            }

            $msg = 'Your rent of ₹' . number_format((float) $o['amount'], 2)
                 . ' for month ' . $o['month_number'] . ' is now overdue.'
                 . ($lateFee > 0 ? ' A late fee of ₹' . number_format($lateFee, 2) . ' has been added.' : '');
            insertNotification($db, (int) $t['student_id'], 'Rent Payment Overdue', $msg,
                'rent', ['tenancy_id' => (int) $t['id'], 'installment_id' => (int) $o['id']], $now);
        }

        // ── (b) Upcoming reminders (only when enabled) ──────────
        if (!$enabled) {
            continue;
        }
        $remindOn = date('Y-m-d', strtotime("+{$remindDays} days", strtotime($today)));
        $up = $db->prepare("
            SELECT id, month_number, due_date, amount
            FROM rent_installments
            WHERE tenancy_id = :tid AND status = 'pending' AND due_date = :due
        ");
        $up->execute([':tid' => (int) $t['id'], ':due' => $remindOn]);
        foreach ($up->fetchAll() as $u) {
            if (notificationExists($db, (int) $t['student_id'], 'rent_reminder', (int) $u['id'])) {
                continue; // dedupe: one reminder per installment
            }
            insertNotification($db, (int) $t['student_id'], 'Rent Due Reminder',
                'Your rent of ₹' . number_format((float) $u['amount'], 2)
                . ' for month ' . $u['month_number'] . ' is due on ' . $u['due_date'] . '.',
                'rent_reminder', ['tenancy_id' => (int) $t['id'], 'installment_id' => (int) $u['id']], $now);
            $stats['reminders_sent']++;
        }
    }

    sendSuccess(['cron' => 'rent_overdue', 'run_at' => $now, 'stats' => $stats], 'Rent processing completed.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Rent processing failed.');
    }
}

/**
 * Read a platform_settings value with a fallback default.
 */
function settingValue(PDO $db, string $key, string $default = ''): string
{
    $st = $db->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = :k");
    $st->execute([':k' => $key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string) $v;
}

function insertNotification(PDO $db, int $userId, string $title, string $message, string $type, array $data, string $now): void
{
    $st = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, :type, :data, :now)
    ");
    $st->execute([
        ':uid'     => $userId,
        ':title'   => $title,
        ':message' => $message,
        ':type'    => $type,
        ':data'    => json_encode($data),
        ':now'     => $now,
    ]);
}

function notificationExists(PDO $db, int $userId, string $type, int $installmentId): bool
{
    // Exact-safe: JSON containment matches the full key/value pair, so
    // installment 2 never collides with 20/25/200 (the old LIKE '%..:2%'
    // pattern did). notifications.data is always a json_encode'd object.
    $payload = json_encode(['installment_id' => $installmentId]);
    $st = $db->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE user_id = :uid AND type = :type AND data::jsonb @> :payload::jsonb
    ");
    $st->execute([':uid' => $userId, ':type' => $type, ':payload' => $payload]);
    return (int) $st->fetchColumn() > 0;
}