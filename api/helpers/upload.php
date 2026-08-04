<?php
/**
 * StayRent API - File Upload Handler
 *
 * Secure file upload with:
 * - MIME type validation
 * - Extension checking
 * - File size limits
 * - Unique filename generation
 * - Path traversal prevention
 *
 * Usage:
 *   $result = handleFileUpload($_FILES['photo'], 'profiles');
 *   // $result = ['success' => true, 'filename' => 'abc123.jpg', 'path' => '/uploads/profiles/abc123.jpg']
 */

/**
 * ─── Property image rules ─────────────────────────────────────
 * Product spec: JPG/JPEG/PNG/WEBP, 300KB–1MB, max 3 per property,
 * each photo tagged with a mandatory or optional label.
 */
define('PROPERTY_IMAGE_MIN_SIZE',  300 * 1024);          // 300KB
define('PROPERTY_IMAGE_MAX_SIZE',  1 * 1024 * 1024);     // 1MB
define('PROPERTY_IMAGE_MAX_COUNT', 3);

const PROPERTY_IMAGE_ALLOWED_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

const PROPERTY_IMAGE_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

/**
 * Mandatory photo types (must cover these for a complete listing)
 * and optional photo types. 'food' is only relevant when the
 * property includes a Mess/Food amenity.
 */
const PROPERTY_IMAGE_LABELS = [
    'building'    => ['label' => 'Building Front View', 'required' => true],
    'room'        => ['label' => 'Room / Bedroom',      'required' => true],
    'bathroom'    => ['label' => 'Bathroom',            'required' => true],
    'kitchen'     => ['label' => 'Kitchen',             'required' => true],
    'food'        => ['label' => 'Food / Mess',         'required' => true],
    'common_area' => ['label' => 'Common Area',         'required' => false],
    'parking'     => ['label' => 'Parking',             'required' => false],
    'balcony'     => ['label' => 'Balcony / Garden',    'required' => false],
];

/**
 * Validate a property image against the product rules.
 *
 * @param array $file  Single file from $_FILES (['name','type','tmp_name','error','size'])
 * @return array       ['valid' => bool, 'error' => string]
 */
function validatePropertyImage(array $file): array
{
    if (isset($file['error'])) {
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['valid' => false, 'error' => 'Photo must not exceed 1MB'];
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'error' => 'File failed to upload'];
        }
    }

    if (!isset($file['size']) || $file['size'] < PROPERTY_IMAGE_MIN_SIZE) {
        return ['valid' => false, 'error' => 'Photo must be at least 300KB'];
    }
    if ($file['size'] > PROPERTY_IMAGE_MAX_SIZE) {
        return ['valid' => false, 'error' => 'Photo must not exceed 1MB'];
    }

    $mimeType = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
    } elseif (function_exists('getimagesize')) {
        $info = @getimagesize($file['tmp_name']);
        $mimeType = is_array($info) ? ($info['mime'] ?? '') : '';
    }
    if (!in_array($mimeType, PROPERTY_IMAGE_ALLOWED_TYPES, true)) {
        return ['valid' => false, 'error' => 'Photo must be JPG, PNG or WEBP'];
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, PROPERTY_IMAGE_ALLOWED_EXTENSIONS, true)) {
        return ['valid' => false, 'error' => 'Photo must be JPG, PNG or WEBP'];
    }

    return ['valid' => true, 'error' => ''];
}

/**
 * Build the public URL for a stored property image.
 */
function propertyImageUrl(string $filename): string
{
    return '/api/uploads/properties/' . $filename;
}

/**
 * Normalize a photo label, falling back to 'room' when unknown.
 */
function normalizePropertyImageLabel(?string $label): string
{
    $label = strtolower(trim((string) $label));
    return isset(PROPERTY_IMAGE_LABELS[$label]) ? $label : 'room';
}

/**
 * Handle a file upload securely.
 *
 * @param array  $file      Single file from $_FILES (e.g., $_FILES['photo'])
 * @param string $subdir    Subdirectory: 'profiles', 'properties', 'certificates', 'verification'
 * @return array            ['success' => bool, 'filename' => string, 'path' => string, 'error' => string]
 */
function handleFileUpload(array $file, string $subdir = 'profiles'): array
{
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form upload limit',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION  => 'Upload blocked by extension',
        ];
        $msg = $errorMessages[$file['error']] ?? 'Unknown upload error';
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => $msg];
    }

    // Validate file size
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        $maxMB = MAX_UPLOAD_SIZE / (1024 * 1024);
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => "File exceeds {$maxMB}MB limit"];
    }

    // Validate MIME type
    $mimeType = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
    } elseif (function_exists('getimagesize')) {
        $info = @getimagesize($file['tmp_name']);
        $mimeType = is_array($info) ? ($info['mime'] ?? '') : '';
    }
    if (!in_array($mimeType, ALLOWED_IMAGE_TYPES, true)) {
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => 'Invalid file type. Allowed: JPG, PNG, WebP, GIF'];
    }

    // Validate extension
    $originalExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($originalExt, ALLOWED_IMAGE_EXTENSIONS, true)) {
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => 'Invalid file extension'];
    }

    // Generate secure unique filename
    $filename = generateFilename($originalExt);

    // Build upload path
    $uploadDir = UPLOAD_PATH . '/' . $subdir;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filepath = $uploadDir . '/' . $filename;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => 'Failed to save file'];
    }

    // Set read-only permissions
    chmod($filepath, 0644);

    $relativePath = '/api/uploads/' . $subdir . '/' . $filename;

    return [
        'success'  => true,
        'filename' => $filename,
        'path'     => $relativePath,
        'url'      => APP_URL . $relativePath,
        'error'    => '',
    ];
}

/**
 * Generate a secure unique filename.
 * Format: {prefix}_{timestamp}_{random}.{ext}
 * Example: prop_1700000000_a1b2c3d4.jpg
 */
function generateFilename(string $extension): string
{
    $random = bin2hex(random_bytes(8));
    $timestamp = time();
    return "{$timestamp}_{$random}.{$extension}";
}

/**
 * Delete a file from the uploads directory.
 *
 * @param string $relativePath  Path relative to API root (e.g., '/api/uploads/profiles/abc.jpg')
 * @return bool
 */
function deleteFile(string $relativePath): bool
{
    // Prevent path traversal
    if (str_contains($relativePath, '..')) {
        return false;
    }

    // Accept both '/api/uploads/...' (URL form) and '/uploads/...' (filesystem form)
    $relativePath = preg_replace('#^/api#', '', $relativePath, 1);

    $fullPath = dirname(__DIR__) . $relativePath;
    if (file_exists($fullPath)) {
        return unlink($fullPath);
    }
    return false;
}

/**
 * Validate that a file upload array is present and valid.
 */
function hasValidUpload(string $fieldName): bool
{
    return isset($_FILES[$fieldName])
        && $_FILES[$fieldName]['error'] === UPLOAD_ERR_OK
        && $_FILES[$fieldName]['size'] > 0;
}
