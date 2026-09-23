<?php
/**
 * StayRent API - User Registration
 *
 * POST /api/auth/register.php
 *
 * Headers: multipart/form-data OR application/json
 *
 * Fields:
 *   full_name  (required)
 *   email      (required)
 *   phone      (required, with country code e.g. +91...)
 *   password   (required, 8+ chars, upper+lower+number)
 *   role       (student | citizen | owner | service_provider)
 *   otp        (required — the 6-digit code verified via /api/auth/verify-otp.php)
 *   profile_photo (file, optional)
 *
 * Role-specific:
 *   student/citizen:    college_name, college_place_id, college_address,
 *                       college_latitude, college_longitude, college_city,
 *                       college_state, college_country (all optional)
 *   owner:              aadhaar_number, pan_number, property_verification
 *   service_provider:   service_category_id,
 *                       government_id_type (required — aadhaar | pan |
 *                       passport | voter_id | driving_license | other),
 *                       government_id_number (required),
 *                       additional_service_ids (optional — comma-separated
 *                       "2,5,8" or a JSON array; extra service categories the
 *                       provider offers. Invalid/inactive ids are ignored.)
 *
 * Response (201):
 *   { "success": true, "message": "Registration successful", "data": { token, user } }
 */

require_once __DIR__ . '/../bootstrap.php';

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Rate limit: 3 registrations per hour per IP (localhost bypassed in dev)
rateLimit('register', 3, 3600);

// ─── Get Input ──────────────────────────────────────────────
// Support both JSON and form-data (multipart for profile photo upload)
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $input = getJsonInput();
} else {
    $input = sanitizeArray($_POST);
}

$fullName = $input['full_name'] ?? '';
$email    = $input['email'] ?? '';
$phone    = $input['phone'] ?? '';
$password = $input['password'] ?? '';
$role     = $input['role'] ?? 'student';
$otp      = $input['otp'] ?? '';

// ─── Validate ───────────────────────────────────────────────
$validRoles = ['student', 'citizen', 'owner', 'service_provider'];
if (!in_array($role, $validRoles)) {
    sendValidationErrors(['role' => 'Invalid role. Allowed: student, citizen, owner, service_provider']);
}

$errors = validateRegistration($input, $role);
if (!empty($errors)) {
    sendValidationErrors($errors);
}

// Normalize phone (e.g. 7365056607 -> +917365056607) for consistency
$phone = normalizeIndianPhone($phone);

// OTP verification required before account creation
if (!preg_match('/^\d{6}$/', $otp)) {
    sendValidationErrors(['otp' => 'A verified 6-digit OTP is required']);
}

// Role-specific validation
$roleErrors = [];
if ($role === 'owner') {
    $aadhaar = $input['aadhaar_number'] ?? '';
    if (!preg_match('/^\d{12}$/', $aadhaar)) {
        $roleErrors['aadhaar_number'] = 'Aadhaar must be exactly 12 digits';
    }
    $pan = $input['pan_number'] ?? '';
    if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper($pan))) {
        $roleErrors['pan_number'] = 'Invalid PAN format (e.g. ABCDE1234F)';
    }
}
if ($role === 'service_provider') {
    $catId = $input['service_category_id'] ?? '';
    if (!is_numeric($catId) || (int) $catId <= 0) {
        $roleErrors['service_category_id'] = 'Please select a service category';
    }
    $govErr = provider_services_gov_id_error(
        $input['government_id_type'] ?? '',
        $input['government_id_number'] ?? ''
    );
    if ($govErr !== null) {
        $roleErrors['government_id_type'] = $govErr;
    }
}
if (!empty($roleErrors)) {
    sendValidationErrors($roleErrors);
}

try {
    $db = db();

    // ─── Verify OTP was completed, then consume it ───────────
    $otpStmt = $db->prepare("
        SELECT id FROM phone_verifications
        WHERE phone = :phone AND is_verified = TRUE
        AND expires_at > NOW()
        ORDER BY id DESC LIMIT 1
    ");
    $otpStmt->execute([':phone' => $phone]);
    $verifiedRow = $otpStmt->fetch();
    if (!$verifiedRow) {
        sendValidationErrors(['phone' => 'Phone number is not verified. Please verify your OTP first.']);
    }

    // Check if email already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    if ($stmt->fetch()) {
        sendError('An account with this email already exists', 409);
    }

    // Check if phone already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE phone = :phone LIMIT 1");
    $stmt->execute([':phone' => $phone]);
    if ($stmt->fetch()) {
        sendError('An account with this phone number already exists', 409);
    }

    // ─── Create User ────────────────────────────────────────
    $uuid       = generateUuid();
    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $now        = date('Y-m-d H:i:s');

    // Profile photo (multipart only)
    $profilePhoto = null;
    if (isset($_FILES['profile_photo']) && hasValidUpload('profile_photo')) {
        $upload = handleFileUpload($_FILES['profile_photo'], 'profiles');
        if ($upload['success']) {
            $profilePhoto = $upload['path'];
        }
    }

    $stmt = $db->prepare("
        INSERT INTO users (uuid, full_name, email, phone, password_hash, role,
                           profile_photo, is_active, phone_verified_at, created_at, updated_at)
        VALUES (:uuid, :full_name, :email, :phone, :password_hash, :role,
                :profile_photo, TRUE, :now, :created_at, :updated_at)
    ");

    $stmt->execute([
        ':uuid'          => $uuid,
        ':full_name'     => $fullName,
        ':email'         => $email,
        ':phone'         => $phone,
        ':password_hash' => $passwordHash,
        ':role'          => $role,
        ':profile_photo' => $profilePhoto,
        ':now'           => $now,
        ':created_at'    => $now,
        ':updated_at'    => $now,
    ]);

    $userId = (int) $db->lastInsertId();

    // ─── Create profile + role-specific data ────────────────
    $isStudent = $role === 'student' || $role === 'citizen';
    $stmt = $db->prepare("
        INSERT INTO user_profiles
            (user_id, college_name, college_place_id, college_address,
             college_latitude, college_longitude, college_city, college_state,
             college_country, occupation, created_at, updated_at)
        VALUES
            (:user_id, :college, :college_place_id, :college_address,
             :college_latitude, :college_longitude, :college_city, :college_state,
             :college_country, :occupation, :created_at, :updated_at)
    ");
    $stmt->execute([
        ':user_id'          => $userId,
        ':college'          => $isStudent ? ($input['college_name'] ?? null) : null,
        ':college_place_id' => $isStudent ? ($input['college_place_id'] ?? null) : null,
        ':college_address'  => $isStudent ? ($input['college_address'] ?? null) : null,
        ':college_latitude' => $isStudent && !empty($input['college_latitude']) ? (float) $input['college_latitude'] : null,
        ':college_longitude'=> $isStudent && !empty($input['college_longitude']) ? (float) $input['college_longitude'] : null,
        ':college_city'     => $isStudent ? ($input['college_city'] ?? null) : null,
        ':college_state'    => $isStudent ? ($input['college_state'] ?? null) : null,
        ':college_country'  => $isStudent ? ($input['college_country'] ?? null) : null,
        ':occupation'       => $role === 'student' ? 'Student' : null,
        ':created_at'       => $now,
        ':updated_at'       => $now,
    ]);

    // ─── If owner: create subscription + verification record ─
    if ($role === 'owner') {
        // Get the Free plan
        $planStmt = $db->prepare("SELECT id, duration_days FROM subscription_plans WHERE slug = 'free' LIMIT 1");
        $planStmt->execute();
        $plan = $planStmt->fetch();

        if ($plan) {
            $startDate = date('Y-m-d');
            $endDate   = date('Y-m-d', strtotime("+{$plan['duration_days']} days"));

            $subStmt = $db->prepare("
                INSERT INTO owner_subscriptions (owner_id, plan_id, start_date, end_date, status, payment_amount, created_at)
                VALUES (:owner_id, :plan_id, :start, :end, 'active', 0, :now)
            ");
            $subStmt->execute([
                ':owner_id' => $userId,
                ':plan_id'  => $plan['id'],
                ':start'    => $startDate,
                ':end'      => $endDate,
                ':now'      => $now,
            ]);
        }

        // Owner verification record (pending admin review)
        $ovStmt = $db->prepare("
            INSERT INTO owner_verifications
                (user_id, government_id_type, government_id_number, pan_number,
                 police_verification_status, created_at, updated_at)
            VALUES
                (:user_id, 'aadhaar', :aadhaar, :pan, :pvs, :created_at, :updated_at)
        ");
        $ovStmt->execute([
            ':user_id'   => $userId,
            ':aadhaar'   => $input['aadhaar_number'] ?? null,
            ':pan'       => !empty($input['pan_number']) ? strtoupper($input['pan_number']) : null,
            ':pvs'       => 'pending',
            ':created_at'=> $now,
            ':updated_at'=> $now,
        ]);
    }

    // ─── If service_provider: create provider profile ───────
    if ($role === 'service_provider') {
        $db->beginTransaction();
        $spStmt = $db->prepare("
            INSERT INTO service_providers (user_id, category_id, government_id_type, government_id_number, created_at, updated_at)
            VALUES (:user_id, :cat_id, :gov_type, :gov_number, :created_at, :updated_at)
        ");
        $spStmt->execute([
            ':user_id'    => $userId,
            ':cat_id'     => (int) $input['service_category_id'],
            ':gov_type'   => trim((string) $input['government_id_type']),
            ':gov_number' => trim((string) $input['government_id_number']),
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        $providerId = (int) $db->lastInsertId();

        // "More Services": link any additional (active) categories supplied.
        // The primary category is always linked first (is_primary = TRUE).
        $primaryCategoryId = (int) $input['service_category_id'];
        $additionalIds = provider_services_existing_active(
            $db,
            provider_services_normalize($input['additional_service_ids'] ?? '')
        );
        $additionalIds = array_values(array_diff($additionalIds, [$primaryCategoryId]));
        provider_services_sync($db, $providerId, $primaryCategoryId, $additionalIds);

        $db->commit();
    }

    // ─── Consume the OTP verification (single use) ──────────
    $consume = $db->prepare("DELETE FROM phone_verifications WHERE id = :id");
    $consume->execute([':id' => $verifiedRow['id']]);

    // ─── Generate JWT Token ─────────────────────────────────
    $token = generateJwtToken($userId, $role);

    // ─── Store token in jwt_tokens table ────────────────────
    $tokenStmt = $db->prepare("
        INSERT INTO jwt_tokens (user_id, token, device_info, expires_at, created_at)
        VALUES (:user_id, :token, :device, :expires, :now)
    ");
    $tokenStmt->execute([
        ':user_id' => $userId,
        ':token'   => $token,
        ':device'  => $input['device_info'] ?? 'unknown',
        ':expires' => date('Y-m-d H:i:s', time() + JWT_EXPIRY),
        ':now'     => $now,
    ]);

    // ─── Set HttpOnly auth cookie for same-origin web clients ──
    setcookie('stayrent_token', $token, [
        'expires'  => time() + JWT_EXPIRY,
        'path'     => '/',
        'secure'   => (APP_ENV === 'production'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    // ─── Build user response ────────────────────────────────
    $user = [
        'id'            => $userId,
        'uuid'          => $uuid,
        'full_name'     => $fullName,
        'email'         => $email,
        'phone'         => $phone,
        'role'          => $role,
        'profile_photo' => $profilePhoto,
        'is_verified'   => false,
        'is_active'     => true,
        'phone_verified_at' => $now,
        'created_at'    => $now,
    ];

    sendCreated([
        'token' => $token,
        'user'  => $user,
    ], 'Registration successful');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Registration failed. Please try again.');
    }
}

// ─── Helper ─────────────────────────────────────────────────
function generateUuid(): string
{
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}
