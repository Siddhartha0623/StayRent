<?php
/**
 * StayRent API - Profile Completion
 *
 * GET /api/users/completion.php
 *
 * Auth: Any authenticated user
 *
 * Computes a profile-completeness percentage and the list of
 * still-missing items (role-aware). Base of 20% is granted for a
 * verified account; each missing item carries the remaining weight.
 *
 * Response (200):
 *   { "success": true, "data": {
 *       "progress": 40,
 *       "missing": [{ "key": "...", "label": "...", "weight": 20 }],
 *       "completed": [{ "key": "...", "label": "..." }]
 *   } }
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();
$userId = (int) $user['id'];
$role = $user['role'];

try {
    $db = db();

    $profileStmt = $db->prepare("SELECT * FROM user_profiles WHERE user_id = :uid LIMIT 1");
    $profileStmt->execute([':uid' => $userId]);
    $profile = $profileStmt->fetch();

    // Role-specific completion source
    $roleData = [];
    if ($role === 'owner') {
        $stmt = $db->prepare("SELECT government_id_number FROM owner_verifications WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $roleData = $stmt->fetch() ?: [];
    } elseif ($role === 'service_provider') {
        $stmt = $db->prepare("SELECT business_name FROM service_providers WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $roleData = $stmt->fetch() ?: [];
    }

    // Weights (total 100). 20 base for a verified account.
    $items = [
        [
            'key'    => 'profile_photo',
            'label'  => 'Upload Profile Picture',
            'weight' => 20,
            'done'   => !empty($user['profile_photo']),
        ],
        [
            'key'    => 'date_of_birth',
            'label'  => 'Date of Birth',
            'weight' => 10,
            'done'   => !empty($profile['date_of_birth']),
        ],
        [
            'key'    => 'gender',
            'label'  => 'Gender',
            'weight' => 10,
            'done'   => !empty($profile['gender']),
        ],
        [
            'key'    => 'address',
            'label'  => 'Address',
            'weight' => 20,
            'done'   => !empty($user['city']) && !empty($user['state']),
        ],
    ];

    if ($role === 'student') {
        $items[] = [
            'key'    => 'college_name',
            'label'  => 'College/University',
            'weight' => 20,
            'done'   => !empty($profile['college_name']),
        ];
    } elseif ($role === 'owner') {
        $items[] = [
            'key'    => 'aadhaar',
            'label'  => 'Aadhaar Verification',
            'weight' => 20,
            'done'   => !empty($roleData['government_id_number']),
        ];
    } elseif ($role === 'service_provider') {
        $items[] = [
            'key'    => 'business',
            'label'  => 'Business Information',
            'weight' => 20,
            'done'   => !empty($roleData['business_name']),
        ];
    }

    $progress = 20;
    $missing = [];
    $completed = [];
    foreach ($items as $item) {
        if ($item['done']) {
            $progress += $item['weight'];
            $completed[] = ['key' => $item['key'], 'label' => $item['label']];
        } else {
            $missing[] = ['key' => $item['key'], 'label' => $item['label'], 'weight' => $item['weight']];
        }
    }

    sendSuccess([
        'progress'  => min(100, $progress),
        'missing'   => $missing,
        'completed' => $completed,
        'role'      => $role,
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load profile completion.');
    }
}
