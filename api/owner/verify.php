<?php
/**
 * StayRent API - Submit Owner Verification
 *
 * POST /api/owner/verify.php
 *
 * Body (JSON): {
 *   "government_id_type": "aadhaar",
 *   "government_id_number": "1234-5678-9012",
 *   "government_id_doc": "base64...",
 *   "ownership_proof_doc": "base64...",
 *   "police_verification_doc": "base64..."
 * }
 *
 * Auth: Owner only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$input = getJsonInput();

$errors = [];
if (empty($input['government_id_type'])) {
    $errors['government_id_type'] = 'Government ID type is required';
}
if (empty($input['government_id_number'])) {
    $errors['government_id_number'] = 'Government ID number is required';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

// Validate Aadhaar format (12 digits or XXXX-XXXX-XXXX) if type is Aadhaar
if (strtoupper($input['government_id_type'] ?? '') === 'AADHAAR CARD') {
    $raw = preg_replace('/[\s\-]/', '', $input['government_id_number']);
    if (!preg_match('/^\d{12}$/', $raw)) {
        sendValidationErrors(['government_id_number' => 'Aadhaar must be 12 digits (e.g. 1234-5678-9012)']);
    }
}

define('DOC_MAX_SIZE', 5 * 1024 * 1024); // 5 MB

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $uploadDir = UPLOAD_PATH . '/verification';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Helpers for base64 document upload with validation
    $detectExt = function (string $binary): string {
        $len = strlen($binary);
        if ($len >= 3 && ord($binary[0]) === 0xFF && ord($binary[1]) === 0xD8 && ord($binary[2]) === 0xFF) {
            return 'jpg';
        }
        if ($len >= 4 && ord($binary[0]) === 0x89 && substr($binary, 1, 3) === 'PNG') {
            return 'png';
        }
        if ($len >= 4 && substr($binary, 0, 4) === '%PDF') {
            return 'pdf';
        }
        if ($len >= 12 && substr($binary, 0, 4) === 'RIFF' && substr($binary, 8, 4) === 'WEBP') {
            return 'webp';
        }
        return 'bin';
    };

    $saveDoc = function (?string $base64, string $name) use ($uploadDir, $user, $detectExt): ?string {
        if (empty($base64)) {
            return null;
        }
        // Strip data-URL prefix if present (e.g. "data:image/jpeg;base64,")
        $base64 = preg_replace('#^data:[^;]+;base64,#i', '', $base64);
        $data = base64_decode($base64, true);
        if ($data === false || strlen($data) === 0) {
            return null;
        }
        if (strlen($data) > DOC_MAX_SIZE) {
            sendValidationErrors([$name => 'File must be under 5 MB.']);
        }
        $ext = $detectExt($data);
        if ($ext === 'bin') {
            sendValidationErrors([$name => 'File must be a JPEG, PNG, WEBP, or PDF.']);
        }
        $fname = $user['id'] . '_' . $name . '_' . time() . '.' . $ext;
        file_put_contents($uploadDir . '/' . $fname, $data);
        return '/api/uploads/verification/' . $fname;
    };

    $govDoc  = $saveDoc($input['government_id_doc'] ?? null, 'gov_id');
    $ownDoc  = $saveDoc($input['ownership_proof_doc'] ?? null, 'ownership');
    $polDoc  = $saveDoc($input['police_verification_doc'] ?? null, 'police');

    // Check if record already exists
    $existing = $db->prepare("SELECT id FROM owner_verifications WHERE user_id = :uid LIMIT 1");
    $existing->execute([':uid' => $user['id']]);
    $row = $existing->fetch();

    if ($row) {
        $sql = "UPDATE owner_verifications
                SET government_id_type = :type,
                    government_id_number = :number,
                    police_verification_status = 'pending',
                    reviewed_by = NULL,
                    verified_at = NULL,
                    updated_at = :now";
        $params = [
            ':type'   => $input['government_id_type'],
            ':number' => $input['government_id_number'],
            ':now'    => $now,
            ':uid2'   => $user['id'],
        ];

        if ($govDoc !== null) {
            $sql .= ", government_id_photo = :gov_doc";
            $params[':gov_doc'] = $govDoc;
        }
        if ($ownDoc !== null) {
            $sql .= ", ownership_proof_photo = :own_doc";
            $params[':own_doc'] = $ownDoc;
        }
        if ($polDoc !== null) {
            $sql .= ", police_verification_doc = :pol_doc";
            $params[':pol_doc'] = $polDoc;
        }

        $sql .= " WHERE user_id = :uid2";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $db->prepare("
            INSERT INTO owner_verifications
                (user_id, government_id_type, government_id_number,
                 government_id_photo, ownership_proof_photo, police_verification_doc,
                 police_verification_status, created_at, updated_at)
            VALUES
                (:uid, :type, :number,
                 :gov_doc, :own_doc, :pol_doc,
                 'pending', :created_at, :updated_at)
        ");
        $stmt->execute([
            ':uid'        => $user['id'],
            ':type'       => $input['government_id_type'],
            ':number'     => $input['government_id_number'],
            ':gov_doc'    => $govDoc,
            ':own_doc'    => $ownDoc,
            ':pol_doc'    => $polDoc,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
    }

    sendSuccess(null, 'Verification submitted successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit verification.');
    }
}
