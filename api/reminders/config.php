<?php
/**
 * StayRent API - Owner Rent Reminder Config
 *
 * GET /api/reminders/config.php?property_id=1
 * PUT /api/reminders/config.php
 *   Body: { "property_id": 1, "reminder_days_before": 3, "grace_days": 5, "enabled": true }
 *
 * Auth: owner (must own the property).
 *
 * Each property keeps its own reminder/grace settings, created on first read
 * with safe default values (admin-overridable via platform_settings).
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'PUT' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');
$db = db();

$defaultDaysBefore = 3;
$defaultGrace      = 5;
try {
    $stmt = $db->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'rent_reminder_days_before' LIMIT 1");
    $stmt->execute();
    $v = $stmt->fetchColumn();
    if ($v !== false && (int) $v >= 0) {
        $defaultDaysBefore = (int) $v;
    }
    $stmt = $db->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'rent_grace_days' LIMIT 1");
    $stmt->execute();
    $v = $stmt->fetchColumn();
    if ($v !== false && (int) $v >= 0) {
        $defaultGrace = (int) $v;
    }
} catch (Throwable $e) {
    // use built-in defaults
}

// Helper: load (or lazily create) the config row for (owner, property).
$loadOrCreate = function (PDO $db, int $ownerId, int $propertyId, int $dbBefore, int $grace) use ($defaultDaysBefore, $defaultGrace) {
    $stmt = $db->prepare("SELECT * FROM owner_reminder_config WHERE owner_id = :oid AND property_id = :pid LIMIT 1");
    $stmt->execute([':oid' => $ownerId, ':pid' => $propertyId]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }
    $ins = $db->prepare("
        INSERT INTO owner_reminder_config (owner_id, property_id, reminder_days_before, grace_days, enabled)
        VALUES (:oid, :pid, :db, :grace, true)
        ON CONFLICT (owner_id, property_id) DO NOTHING
    ");
    $ins->execute([':oid' => $ownerId, ':pid' => $propertyId, ':db' => $defaultDaysBefore, ':grace' => $defaultGrace]);
    $stmt = $db->prepare("SELECT * FROM owner_reminder_config WHERE owner_id = :oid AND property_id = :pid LIMIT 1");
    $stmt->execute([':oid' => $ownerId, ':pid' => $propertyId]);
    return $stmt->fetch();
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $propertyId = (int) ($_GET['property_id'] ?? 0);
    if ($propertyId <= 0) {
        sendValidationErrors(['property_id' => 'A valid property id is required']);
    }
    $pStmt = $db->prepare("SELECT id FROM properties WHERE id = :id AND owner_id = :oid LIMIT 1");
    $pStmt->execute([':id' => $propertyId, ':oid' => $user['id']]);
    if (!$pStmt->fetch()) {
        sendForbidden('Access denied');
    }
    $row = $loadOrCreate($db, (int) $user['id'], $propertyId, $defaultDaysBefore, $defaultGrace);
    sendSuccess([
        'property_id'          => (int) $propertyId,
        'reminder_days_before' => (int) $row['reminder_days_before'],
        'grace_days'           => (int) $row['grace_days'],
        'enabled'              => $row['enabled'] === true || $row['enabled'] === 't',
    ], 'Reminder config.');
    return;
}

// PUT / POST - update
$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}
$propertyId = (int) ($input['property_id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['property_id' => 'A valid property id is required']);
}
$reminderDays = isset($input['reminder_days_before']) ? (int) $input['reminder_days_before'] : null;
$graceDays    = isset($input['grace_days']) ? (int) $input['grace_days'] : null;
$enabled      = isset($input['enabled']) ? filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN) : null;

if ($reminderDays !== null && ($reminderDays < 0 || $reminderDays > 30)) {
    sendValidationErrors(['reminder_days_before' => 'Must be between 0 and 30']);
}
if ($graceDays !== null && ($graceDays < 0 || $graceDays > 60)) {
    sendValidationErrors(['grace_days' => 'Must be between 0 and 60']);
}

try {
    $db->beginTransaction();
    $pStmt = $db->prepare("SELECT id FROM properties WHERE id = :id AND owner_id = :oid LIMIT 1 FOR UPDATE");
    $pStmt->execute([':id' => $propertyId, ':oid' => $user['id']]);
    if (!$pStmt->fetch()) {
        $db->rollBack();
        sendForbidden('Access denied');
    }

    $row = $loadOrCreate($db, (int) $user['id'], $propertyId, $defaultDaysBefore, $defaultGrace);

    $newReminder = $reminderDays !== null ? $reminderDays : (int) $row['reminder_days_before'];
    $newGrace    = $graceDays !== null ? $graceDays : (int) $row['grace_days'];
    $newEnabled  = $enabled !== null ? $enabled : ($row['enabled'] === true || $row['enabled'] === 't');

    $upd = $db->prepare("
        UPDATE owner_reminder_config
        SET reminder_days_before = :db, grace_days = :grace, enabled = :enabled, updated_at = :now
        WHERE owner_id = :oid AND property_id = :pid
    ");
    $upd->execute([
        ':db'      => $newReminder,
        ':grace'   => $newGrace,
        ':enabled' => $newEnabled ? 'true' : 'false',
        ':now'     => date('Y-m-d H:i:s'),
        ':oid'     => $user['id'],
        ':pid'     => $propertyId,
    ]);
    $db->commit();

    sendSuccess([
        'property_id'          => $propertyId,
        'reminder_days_before' => $newReminder,
        'grace_days'           => $newGrace,
        'enabled'              => $newEnabled,
    ], 'Reminder config updated.');
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update reminder config.');
    }
}
