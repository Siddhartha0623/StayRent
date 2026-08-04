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
 * Product spec: JPG/JPEG/PNG/WEBP, 300KB–1MB, each photo tagged
 * with a category. Required sections gate publishing:
 *   building   -> exactly 1 (serves as the default cover)
 *   bedroom / bathroom / kitchen -> 1–3
 *   food       -> 1–3, only when the Mess amenity is selected
 *   common_area / parking / balcony -> 0–3 (optional)
 * Grand total capped at 22 photos per property.
 */
define('PROPERTY_IMAGE_MIN_SIZE',  300 * 1024);          // 300KB
define('PROPERTY_IMAGE_MAX_SIZE',  1 * 1024 * 1024);     // 1MB
define('PROPERTY_IMAGE_MAX_TOTAL', 22);                  // 1 + 3*4 + 3*3
define('MESS_AMENITY_ID', 17);

const PROPERTY_IMAGE_ALLOWED_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

const PROPERTY_IMAGE_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

/**
 * Canonical photo categories. Each entry:
 *   label     – human-readable section name
 *   required  – must reach `min` for a publishable listing
 *   min/max   – acceptable photo count for the section
 *   messOnly  – only relevant when the Mess amenity is selected
 */
const PROPERTY_IMAGE_CATEGORIES = [
    'building'    => ['label' => 'Building Front View', 'required' => true,  'min' => 1, 'max' => 1, 'messOnly' => false],
    'bedroom'     => ['label' => 'Room / Bedroom',      'required' => true,  'min' => 1, 'max' => 3, 'messOnly' => false],
    'bathroom'    => ['label' => 'Bathroom',            'required' => true,  'min' => 1, 'max' => 3, 'messOnly' => false],
    'kitchen'     => ['label' => 'Kitchen',             'required' => true,  'min' => 1, 'max' => 3, 'messOnly' => false],
    'food'        => ['label' => 'Food / Mess',         'required' => true,  'min' => 1, 'max' => 3, 'messOnly' => true],
    'common_area' => ['label' => 'Common Area',         'required' => false, 'min' => 0, 'max' => 3, 'messOnly' => false],
    'parking'     => ['label' => 'Parking',             'required' => false, 'min' => 0, 'max' => 3, 'messOnly' => false],
    'balcony'     => ['label' => 'Balcony / Garden',    'required' => false, 'min' => 0, 'max' => 3, 'messOnly' => false],
];

/**
 * Metadata for a category (falls back to 'bedroom').
 */
function propertyImageCategoryMeta(string $category): array
{
    return PROPERTY_IMAGE_CATEGORIES[$category] ?? PROPERTY_IMAGE_CATEGORIES['bedroom'];
}

/**
 * Normalize a photo category, falling back to 'bedroom' when unknown.
 */
function normalizePropertyImageCategory(?string $category): string
{
    $category = strtolower(trim((string) $category));
    return isset(PROPERTY_IMAGE_CATEGORIES[$category]) ? $category : 'bedroom';
}

/**
 * Collect multipart property photos (images[] + categories[], parallel).
 *
 * @return array list of ['file' => array, 'category' => string, 'index' => int]
 */
function collectPropertyImageFiles(array $categories): array
{
    $files = [];
    if (!isset($_FILES['images']) || !is_array($_FILES['images']) || !is_array($_FILES['images']['name'])) {
        return $files;
    }
    $count = count($_FILES['images']['name']);
    if (!is_array($categories)) {
        $categories = [];
    }
    for ($i = 0; $i < $count; $i++) {
        $files[] = [
            'file'     => [
                'name'     => $_FILES['images']['name'][$i],
                'type'     => $_FILES['images']['type'][$i],
                'tmp_name' => $_FILES['images']['tmp_name'][$i],
                'error'    => $_FILES['images']['error'][$i],
                'size'     => $_FILES['images']['size'][$i],
            ],
            'category' => normalizePropertyImageCategory($categories[$i] ?? null),
            'index'    => $i,
        ];
    }
    return $files;
}

/**
 * Parse a parallel `categories` array from $_POST (array or JSON string).
 */
function propertyImageCategoriesInput(): array
{
    $categories = $_POST['categories'] ?? [];
    if (is_string($categories)) {
        $decoded = json_decode($categories, true);
        $categories = is_array($decoded) ? $decoded : [];
    }
    return is_array($categories) ? $categories : [];
}

/**
 * Validate per-category photo counts against the product rules.
 *
 * @param array $counts     map of category => count (int)
 * @param bool  $hasMess    whether the Mess/Food amenity is selected
 * @param bool  $enforceMin also enforce required-section minimums
 * @return array            ['ok' => bool, 'errors' => array<string,string>]
 */
function validatePropertyImageCategoryCounts(array $counts, bool $hasMess, bool $enforceMin = true): array
{
    $errors = [];
    foreach (PROPERTY_IMAGE_CATEGORIES as $key => $meta) {
        $count = (int) ($counts[$key] ?? 0);

        if ($meta['messOnly'] && !$hasMess) {
            if ($count > 0) {
                $errors[$key] = $meta['label'] . ' photos can only be added when the Mess amenity is selected';
            }
            continue;
        }

        if ($enforceMin && $count < $meta['min']) {
            $errors[$key] = 'Required photo missing: ' . $meta['label']
                . ' (' . $meta['min'] . ($meta['min'] === $meta['max'] ? ' photo' : '–' . $meta['max'] . ' photos') . ')';
        } elseif ($count > $meta['max']) {
            $errors[$key] = $meta['label'] . ' accepts at most ' . $meta['max']
                . ' photo' . ($meta['max'] === 1 ? '' : 's');
        }
    }
    return ['ok' => empty($errors), 'errors' => $errors];
}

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
 * Whether a property already has the Mess/Food amenity attached.
 */
function propertyHasMessAmenity(PDO $db, int $propertyId): bool
{
    $stmt = $db->prepare("SELECT COUNT(*) FROM property_amenities WHERE property_id = :pid AND amenity_id = :aid");
    $stmt->execute([':pid' => $propertyId, ':aid' => MESS_AMENITY_ID]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Existing photo counts per category for a property.
 */
function propertyImageCategoryCounts(PDO $db, int $propertyId): array
{
    $counts = [];
    foreach (array_keys(PROPERTY_IMAGE_CATEGORIES) as $key) {
        $counts[$key] = 0;
    }
    $stmt = $db->prepare("SELECT category, COUNT(*) AS c FROM property_images WHERE property_id = :pid GROUP BY category");
    $stmt->execute([':pid' => $propertyId]);
    while ($row = $stmt->fetch()) {
        $key = normalizePropertyImageCategory($row['category']);
        $counts[$key] = (int) $row['c'];
    }
    return $counts;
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
