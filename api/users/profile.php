<?php
/**
 * StayRent API - User Profile
 *
 * GET  /api/users/profile.php      Get profile
 * PUT  /api/users/profile.php      Update profile
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::authenticate();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $db = db();

        $stmt = $db->prepare("
            SELECT u.id, u.uuid, u.full_name, u.email, u.phone, u.role,
                   u.profile_photo, u.location, u.city, u.area, u.pincode, u.state,
                   u.latitude, u.longitude, u.is_verified, u.is_active,
                   u.created_at, u.updated_at
            FROM users u WHERE u.id = :uid LIMIT 1
        ");
        $stmt->execute([':uid' => $user['id']]);
        $u = $stmt->fetch();

        $profileStmt = $db->prepare("SELECT * FROM user_profiles WHERE user_id = :uid LIMIT 1");
        $profileStmt->execute([':uid' => $user['id']]);
        $profile = $profileStmt->fetch();

        // Role-specific extras (for prefilling the edit form)
        $extra = null;
        if ($u['role'] === 'service_provider') {
            $spStmt = $db->prepare("SELECT id, category_id, business_name, description, service_area FROM service_providers WHERE user_id = :uid LIMIT 1");
            $spStmt->execute([':uid' => $user['id']]);
            $extra = $spStmt->fetch();
        } elseif ($u['role'] === 'owner') {
            $ovStmt = $db->prepare("SELECT id, government_id_type, government_id_number, pan_number, police_verification_status, verified_at FROM owner_verifications WHERE user_id = :uid LIMIT 1");
            $ovStmt->execute([':uid' => $user['id']]);
            $extra = $ovStmt->fetch();
        }

        sendSuccess([
            'user'    => $u,
            'profile' => $profile ?: null,
            'extra'   => $extra ?: null,
        ]);

    } catch (PDOException $e) {
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to retrieve profile.');
        }
    }

} elseif ($method === 'PUT') {

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Users table fields
    $userFields = ['full_name', 'phone', 'city', 'area', 'pincode', 'state', 'location', 'latitude', 'longitude', 'profile_photo'];
    $userUpdates = [];
    $userParams = [];

    foreach ($userFields as $f) {
        if (array_key_exists($f, $input)) {
            $userUpdates[] = "$f = :$f";
            $userParams[":$f"] = $input[$f];
        }
    }

    if (!empty($userUpdates)) {
        $userUpdates[] = 'updated_at = :updated_at';
        $userParams[':updated_at'] = $now;
        $userParams[':uid'] = $user['id'];

        $sql = "UPDATE users SET " . implode(', ', $userUpdates) . " WHERE id = :uid";
        $stmt = $db->prepare($sql);
        $stmt->execute($userParams);
    }

    // User profile fields
    $profileFields = [
        'date_of_birth', 'gender', 'bio', 'occupation', 'college_name',
        'college_place_id', 'college_address', 'college_latitude',
        'college_longitude', 'college_city', 'college_state', 'college_country',
        'emergency_name', 'emergency_phone',
    ];
    $profileUpdates = [];
    $profileParams = [];

    foreach ($profileFields as $f) {
        if (array_key_exists($f, $input)) {
            $val = $input[$f];
            // Normalize empties to NULL (keeps optional fields clean).
            if (is_string($val)) {
                $val = trim($val);
                $val = $val === '' ? null : $val;
            }
            // Coerce coordinates to floats so decimals store cleanly.
            if (($f === 'college_latitude' || $f === 'college_longitude') && $val !== null) {
                $val = (float) $val;
            }
            $profileUpdates[] = "$f = :$f";
            $profileParams[":$f"] = $val;
        }
    }

    if (!empty($profileUpdates)) {
        $profileUpdates[] = 'updated_at = :updated_at';
        $profileParams[':updated_at'] = $now;
        $profileParams[':uid'] = $user['id'];

        // Upsert
        $existsStmt = $db->prepare("SELECT id FROM user_profiles WHERE user_id = :uid");
        $existsStmt->execute([':uid' => $user['id']]);

        if ($existsStmt->fetch()) {
            $sql = "UPDATE user_profiles SET " . implode(', ', $profileUpdates) . " WHERE user_id = :uid";
        } else {
            $profileParams[':created_at'] = $now;
            $cols = array_merge(['user_id', 'created_at'], array_keys($profileParams));
            $vals = array_merge([':uid'], [':created_at'], array_keys($profileParams));
            $sql = "INSERT INTO user_profiles (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($profileParams);
    }

    // Service provider business info (role-specific)
    if ($user['role'] === 'service_provider' && array_key_exists('business_name', $input)) {
        $spStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid LIMIT 1");
        $spStmt->execute([':uid' => $user['id']]);
        if ($spStmt->fetch()) {
            $sql = "UPDATE service_providers SET business_name = :biz, updated_at = :now WHERE user_id = :uid";
        } else {
            $sql = "INSERT INTO service_providers (user_id, business_name, created_at, updated_at) VALUES (:uid, :biz, :created_at, :updated_at)";
        }
        $spStmt = $db->prepare($sql);
        $spStmt->execute([
            ':uid' => $user['id'],
            ':biz' => $input['business_name'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
    }

    sendSuccess([], 'Profile updated successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update profile.');
    }
}

} else {
    sendError('Method not allowed', 405);
}
