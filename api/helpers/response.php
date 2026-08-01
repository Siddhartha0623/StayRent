<?php
/**
 * StayRent API - Response Helpers
 *
 * Standardized JSON responses for every endpoint.
 * Consistent format: { "success": bool, "message": string, "data": mixed }
 *
 * Usage:
 *   sendSuccess($data, 'Login successful', 200);
 *   sendError('Invalid credentials', 401);
 *   sendPaginated($items, $page, $perPage, $total);
 */

/**
 * Send a success JSON response.
 */
function sendSuccess(mixed $data = null, string $message = 'Success', int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode([
        'success' => true,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send an error JSON response.
 */
function sendError(string $message = 'An error occurred', int $statusCode = 400, mixed $errors = null): void
{
    http_response_code($statusCode);
    $response = [
        'success' => false,
        'message' => $message,
    ];
    if ($errors !== null) {
        $response['errors'] = $errors;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a paginated JSON response.
 */
function sendPaginated(array $items, int $page, int $perPage, int $total): void
{
    $totalPages = (int) ceil($total / $perPage);

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Data retrieved successfully',
        'data'    => [
            'items'       => $items,
            'pagination'  => [
                'current_page'  => $page,
                'per_page'      => $perPage,
                'total_items'   => $total,
                'total_pages'   => $totalPages,
                'has_next'      => $page < $totalPages,
                'has_prev'      => $page > 1,
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a created (201) response.
 */
function sendCreated(mixed $data = null, string $message = 'Created successfully'): void
{
    sendSuccess($data, $message, 201);
}

/**
 * Send a no-content (204) response.
 */
function sendNoContent(string $message = 'Deleted successfully'): void
{
    http_response_code(204);
    echo json_encode([
        'success' => true,
        'message' => $message,
    ]);
    exit;
}

/**
 * Send a 401 unauthorized response.
 */
function sendUnauthorized(string $message = 'Unauthorized'): void
{
    sendError($message, 401);
}

/**
 * Send a 403 forbidden response.
 */
function sendForbidden(string $message = 'Forbidden'): void
{
    sendError($message, 403);
}

/**
 * Send a 404 not found response.
 */
function sendNotFound(string $message = 'Not found'): void
{
    sendError($message, 404);
}

/**
 * Send a 422 validation error response.
 */
function sendValidationErrors(array $errors, string $message = 'Validation failed'): void
{
    sendError($message, 422, $errors);
}

/**
 * Send a 500 server error response.
 */
function sendServerError(string $message = 'Internal server error'): void
{
    sendError($message, 500);
}

/**
 * Set cache headers for static/reference data endpoints.
 * Call before sendSuccess().
 */
function setCacheHeaders(int $maxAge = 3600): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header("Cache-Control: public, max-age={$maxAge}, must-revalidate");
        $etag = md5($_SERVER['REQUEST_URI'] . $maxAge);
        header("ETag: \"{$etag}\"");
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH'], '"') === $etag) {
            http_response_code(304);
            exit;
        }
    }
}
