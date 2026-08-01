<?php
/**
 * StayRent API - Upload Profile Photo
 *
 * POST /api/users/profile-photo.php
 *
 * Form data: file (image)
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

if (empty($_FILES['file'])) {
    sendValidationErrors(['file' => 'Image file is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    $allowedExts  = ['jpg', 'jpeg', 'png', 'webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB

    $file = $_FILES['file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        sendError('File upload failed with error code: ' . $file['error']);
    }
    if ($file['size'] > $maxSize) {
        sendValidationErrors(['file' => 'File size must be under 5MB']);
    }

    // Server-side MIME type validation (never trust client-provided MIME)
    $mimeType = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
    } elseif (function_exists('getimagesize')) {
        $info = @getimagesize($file['tmp_name']);
        $mimeType = is_array($info) ? ($info['mime'] ?? '') : '';
    }
    if (!in_array($mimeType, $allowedTypes, true)) {
        sendValidationErrors(['file' => 'Only JPEG, PNG, WebP images allowed']);
    }

    // Validate extension too
    $originalExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($originalExt, $allowedExts, true)) {
        sendValidationErrors(['file' => 'Invalid file extension']);
    }

    // Generate filename
    $ext = $originalExt === 'jpeg' ? 'jpg' : $originalExt;
    $filename = 'profile_' . $user['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

    // Ensure upload dir (api/uploads/profiles via UPLOAD_PATH)
    $uploadDir = UPLOAD_PATH . '/profiles';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $dest = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        sendServerError('Failed to save uploaded file');
    }

    // Delete old photo (from either legacy /uploads or canonical /api/uploads)
    $oldStmt = $db->prepare("SELECT profile_photo FROM users WHERE id = :uid");
    $oldStmt->execute([':uid' => $user['id']]);
    $oldPhoto = $oldStmt->fetch()['profile_photo'];
    $oldFile = '';
    if (is_string($oldPhoto) && $oldPhoto !== '') {
        if (str_starts_with($oldPhoto, '/uploads/profiles/')) {
            $oldFile = __DIR__ . '/../../uploads/profiles/' . basename($oldPhoto);
        } elseif (str_starts_with($oldPhoto, '/api/uploads/profiles/')) {
            $oldFile = UPLOAD_PATH . '/profiles/' . basename($oldPhoto);
        }
    }
    if ($oldFile !== '' && $oldFile !== $dest && file_exists($oldFile)) {
        unlink($oldFile);
    }

    // Update user
    $photoPath = '/api/uploads/profiles/' . $filename;
    $stmt = $db->prepare("UPDATE users SET profile_photo = :photo, updated_at = :now WHERE id = :uid");
    $stmt->execute([':photo' => $photoPath, ':now' => $now, ':uid' => $user['id']]);

    sendSuccess(['photo_url' => $photoPath], 'Profile photo updated.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to upload photo.');
    }
}
