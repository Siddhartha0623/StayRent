<?php
/**
 * StayRent API - Input Validation
 *
 * Reusable validators for every field.
 * Usage:
 *   $errors = validateRequired(['name', 'email'], $_POST);
 *   if (!empty($errors)) sendValidationErrors($errors);
 */

/**
 * Validate that required fields are present and not empty.
 *
 * @param array  $fields    List of field names to check
 * @param array  $data      The data array to validate (usually $_POST or json input)
 * @return array            Associative array of field => error message
 */
function validateRequired(array $fields, array $data): array
{
    $errors = [];
    foreach ($fields as $field) {
        $value = $data[$field] ?? '';
        if (empty(trim((string) $value))) {
            $label = ucwords(str_replace(['_', '-'], ' ', $field));
            $errors[$field] = "{$label} is required";
        }
    }
    return $errors;
}

/**
 * Validate email format.
 */
function validateEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (Indian format: 10 digits, optional +91).
 */
function validatePhone(string $phone): bool
{
    $cleaned = preg_replace('/[\s\-\(\)+]/', '', $phone);
    return preg_match('/^(?:\+?91)?[6-9]\d{9}$/', $cleaned) === 1;
}

/**
 * Normalize an Indian phone number to E.164-ish format: +91XXXXXXXXXX.
 */
function normalizeIndianPhone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) === 10) {
        $digits = '91' . $digits;
    }
    return '+' . $digits;
}

/**
 * Validate password strength.
 * Minimum 8 chars, at least 1 uppercase, 1 lowercase, 1 number.
 */
function validatePassword(string $password): bool
{
    return strlen($password) >= 8
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[a-z]/', $password)
        && preg_match('/\d/', $password);
}

/**
 * Validate that a value is numeric.
 */
function validateNumeric(mixed $value): bool
{
    return is_numeric($value) && floatval($value) >= 0;
}

/**
 * Validate that a value is within a set of allowed values.
 */
function validateIn(string $value, array $allowed): bool
{
    return in_array($value, $allowed, true);
}

/**
 * Validate string length.
 */
function validateLength(string $value, int $min = 0, int $max = PHP_INT_MAX): bool
{
    $len = strlen($value);
    return $len >= $min && $len <= $max;
}

/**
 * Validate a URL.
 */
function validateUrl(string $url): bool
{
    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Validate a social media URL.
 * Empty = allowed (disabled). Rejects unsafe schemes.
 * Validates hostname against known social platforms.
 */
function validateSocialUrl(string $url, string $platform): bool
{
    $url = trim($url);
    if ($url === '') return true;

    $scheme = parse_url($url, PHP_URL_SCHEME);
    if ($scheme === null || !in_array(strtolower($scheme), ['http', 'https'], true)) {
        return false;
    }
    if (!validateUrl($url)) return false;

    $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
    if ($host === '') return false;

    $allowed = [
        'facebook'  => ['facebook.com'],
        'instagram' => ['instagram.com'],
        'youtube'   => ['youtube.com', 'youtu.be'],
        'linkedin'  => ['linkedin.com'],
        'twitter'   => ['twitter.com', 'x.com'],
    ];

    $validHosts = $allowed[$platform] ?? [];
    foreach ($validHosts as $vh) {
        if ($host === $vh || substr($host, -strlen($vh) - 1) === '.' . $vh) {
            return true;
        }
    }
    return false;
}

/**
 * Sanitize a string input: trim, strip tags, remove extra whitespace.
 */
function sanitize(string $input): string
{
    $cleaned = trim($input);
    $cleaned = strip_tags($cleaned);
    $cleaned = preg_replace('/\s+/', ' ', $cleaned);
    return $cleaned;
}

/**
 * Sanitize an entire array of inputs.
 */
function sanitizeArray(array $inputs): array
{
    $cleaned = [];
    foreach ($inputs as $key => $value) {
        if (is_string($value)) {
            $cleaned[$key] = sanitize($value);
        } else {
            $cleaned[$key] = $value;
        }
    }
    return $cleaned;
}

/**
 * Sanitize a property free-text field before it is persisted.
 *
 * Removes HTML markup, invalid UTF-8 and control characters so that
 * attacker-supplied markup can never be stored raw. It deliberately does
 * NOT HTML-entity encode anything — apostrophes, quotes, ampersands, the
 * Rupee sign and general Unicode round-trip unchanged — and it never
 * silently truncates a value (callers enforce any column-length limit).
 *
 * @param mixed $value     Field value; scalars/strings are expected.
 * @param bool  $multiline Preserve newlines/tabs (description). Single-line
 *                         fields collapse all whitespace to one space.
 */
function sanitizePropertyTextField(mixed $value, bool $multiline = false): string
{
    $s = is_string($value) ? $value : (is_scalar($value) ? (string) $value : '');

    if ($s === '') {
        return '';
    }

    // Normalize to valid UTF-8 before regex/strip work. Malformed bytes can
    // smuggle tag delimiters. mbstring is already a hard API dependency
    // (mb_strlen is used in contact.php and owner-wallet/payout-accounts.php).
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'ASCII, UTF-8, Windows-1252, ISO-8859-1');
        if (!mb_check_encoding($s, 'UTF-8')) {
            return '';
        }
    }

    // Drop NUL + control bytes BEFORE stripping tags so obfuscated markup
    // like "<\0script>" becomes a real tag that strip_tags() removes.
    // TAB/LF/CR are excluded here and kept for multiline fields.
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? $s;

    $s = strip_tags($s);

    if (!$multiline) {
        // Single-line fields (title, address, city, state): normalize all
        // whitespace runs to a single space, mirroring sanitize().
        $s = preg_replace('/\s+/', ' ', $s);
    }

    return trim($s);
}

/**
 * Get JSON input from request body.
 * Returns decoded array or empty array on failure.
 */
function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!is_array($data)) {
        return [];
    }

    return $data;
}

/**
 * Validate a comprehensive registration form.
 *
 * @param array  $data   Input data
 * @param string $role   User role: student, citizen, owner, service_provider
 * @return array         Errors array (empty if valid)
 */
function validateRegistration(array $data, string $role = 'student'): array
{
    $errors = [];

    // Required fields
    $required = ['full_name', 'email', 'phone', 'password'];
    $missing = validateRequired($required, $data);
    $errors = array_merge($errors, $missing);

    // Email format
    if (empty($errors['email']) && !validateEmail($data['email'] ?? '')) {
        $errors['email'] = 'Invalid email format';
    }

    // Phone format
    if (empty($errors['phone']) && !validatePhone($data['phone'] ?? '')) {
        $errors['phone'] = 'Invalid phone number (Indian format: 10 digits)';
    }

    // Password strength
    if (empty($errors['password'])) {
        $pw = $data['password'] ?? '';
        if (strlen($pw) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        } elseif (!preg_match('/[A-Z]/', $pw)) {
            $errors['password'] = 'Password must contain at least one uppercase letter';
        } elseif (!preg_match('/[a-z]/', $pw)) {
            $errors['password'] = 'Password must contain at least one lowercase letter';
        } elseif (!preg_match('/\d/', $pw)) {
            $errors['password'] = 'Password must contain at least one number';
        }
    }

    // Role validation
    $validRoles = ['student', 'citizen', 'owner', 'service_provider'];
    if (!in_array($role, $validRoles)) {
        $errors['role'] = 'Invalid role';
    }

    return $errors;
}

/**
 * Validate login input.
 */
function validateLogin(array $data): array
{
    $errors = [];
    $missing = validateRequired(['email', 'password'], $data);
    $errors = array_merge($errors, $missing);

    if (empty($errors['email']) && !validateEmail($data['email'] ?? '')) {
        $errors['email'] = 'Invalid email format';
    }

    return $errors;
}
