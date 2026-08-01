<?php
/**
 * StayRent Admin - CSRF Protection
 *
 * Generates and validates CSRF tokens for admin forms.
 * Token is stored in session and included in every form.
 */

/**
 * Generate a CSRF token and store it in the session.
 * Call this at the start of every admin page.
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Get the current CSRF token (generates if missing).
 */
function getCsrfToken(): string
{
    return generateCsrfToken();
}

/**
 * Output a hidden input field with the CSRF token.
 */
function csrfField(): string
{
    $token = getCsrfToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
}

/**
 * Validate the CSRF token from a POST request.
 * Sends JSON error and exits if invalid.
 */
function validateCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token. Please refresh and try again.']);
        exit;
    }
}
