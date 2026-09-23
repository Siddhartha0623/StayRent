<?php
/**
 * StayRent Service Provider Portal - Bootstrap / Auth Guard
 *
 * Every portal page and AJAX endpoint includes this file first.
 *
 * Pages:
 *   require_once __DIR__ . '/../includes/init.php';
 *   svc_require_auth();                 // redirect to login if not a service provider
 *
 * AJAX endpoints:
 *   require_once __DIR__ . '/../includes/init.php';
 *   svc_json();                          // JSON guard (401 JSON if not authed)
 *   $user = svc_user(); $provider = svc_provider(); $pid = svc_provider_id();
 */

// Load env helper first (used by session config below)
require_once dirname(__DIR__, 2) . '/api/helpers/env.php';
require_once dirname(__DIR__, 2) . '/api/helpers/provider_services.php';

// Session security BEFORE session_start()
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
if (env('APP_ENV', 'development') === 'production') {
    ini_set('session.cookie_secure', 1);
}
ini_set('session.use_strict_mode', 1);

require_once __DIR__ . '/../config/database.php';
require_once dirname(__DIR__, 2) . '/api/helpers/response.php';
require_once dirname(__DIR__, 2) . '/api/helpers/geo.php';
require_once dirname(__DIR__, 2) . '/api/config/app.php';
require_once dirname(__DIR__, 2) . '/api/helpers/commission.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enforce 30-minute idle timeout
if (isset($_SESSION['svc_login_time']) && time() - (int) $_SESSION['svc_login_time'] > 1800) {
    $_SESSION = [];
    session_destroy();
    if (isJsonRequest()) {
        svc_json_response('Session expired. Please login again.', 401);
    }
    header('Location: /services/auth/login.php?timeout=1');
    exit;
}

/**
 * Is this an AJAX/JSON request?
 */
function isJsonRequest(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    return str_contains($accept, 'application/json') || strtolower($xrw) === 'xmlhttprequest';
}

/**
 * Send a JSON error (used by API endpoints) and exit.
 */
function svc_json_response(string $message, int $statusCode = 400, array $errors = null): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    $body = ['success' => false, 'message' => $message];
    if ($errors !== null) {
        $body['errors'] = $errors;
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Return the authenticated service-provider user row (or null).
 */
function svc_user(): ?array
{
    return $_SESSION['svc_user'] ?? null;
}

/**
 * Return the service_providers row for the logged-in provider (or null).
 * Fetched fresh from the DB on each call so availability/rating stay current.
 */
function svc_provider(): ?array
{
    $user = svc_user();
    if (!$user) {
        return null;
    }
    static $cache = null;
    static $cachedFor = null;
    if ($cache !== null && $cachedFor === (int) $user['id']) {
        return $cache;
    }
    try {
        $stmt = db()->prepare("SELECT * FROM service_providers WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $user['id']]);
        $prov = $stmt->fetch();
        $cachedFor = (int) $user['id'];
        $cache = $prov ?: null;
        return $cache;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Return the service_providers.id (int) or null.
 */
function svc_provider_id(): ?int
{
    $prov = svc_provider();
    return $prov ? (int) $prov['id'] : null;
}

/**
 * Require a logged-in service provider for HTML pages. Redirects to login.
 */
function svc_require_auth(): array
{
    $user = svc_user();
    if (!$user || ($user['role'] !== 'service_provider' && $user['role'] !== 'service')) {
        header('Location: /services/auth/login.php');
        exit;
    }
    $prov = svc_provider();
    if (!$prov) {
        // User has the role but no provider profile row yet — send to profile setup
        header('Location: /services/auth/login.php?setup=1');
        exit;
    }
    // Ensure the account is still active
    try {
        $stmt = db()->prepare("SELECT is_active FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $user['id']]);
        $active = $stmt->fetch();
        if (!$active || !(int) $active['is_active']) {
            session_destroy();
            header('Location: /services/auth/login.php?suspended=1');
            exit;
        }
    } catch (PDOException $e) {
        // ignore; proceed
    }
    // Block suspended providers from the portal
    $provRow = svc_provider();
    if ($provRow && (int) $provRow['is_suspended'] === 1) {
        session_destroy();
        header('Location: /services/auth/login.php?suspended=1');
        exit;
    }
    $_SESSION['svc_login_time'] = time();
    return $user;
}

/**
 * Require a logged-in service provider for AJAX endpoints. Sends 401 JSON.
 */
function svc_json_auth(): array
{
    $user = svc_user();
    if (!$user || ($user['role'] !== 'service_provider' && $user['role'] !== 'service')) {
        svc_json_response('Unauthorized. Please login.', 401);
    }
    if (!svc_provider()) {
        svc_json_response('Provider profile not found.', 404);
    }
    try {
        $stmt = db()->prepare("SELECT is_active FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $user['id']]);
        $active = $stmt->fetch();
        if (!$active || !(int) $active['is_active']) {
            svc_json_response('Your account has been suspended.', 403);
        }
    } catch (PDOException $e) {
        // ignore
    }
    $provRow = svc_provider();
    if ($provRow && (int) $provRow['is_suspended'] === 1) {
        svc_json_response('Your account has been suspended.', 403);
    }
    $_SESSION['svc_login_time'] = time();
    return $user;
}

/**
 * Create a notification for a user (used by portal actions).
 */
function svc_notify(int $userId, string $title, string $message, string $type = 'general', array $data = []): void
{
    try {
        $stmt = db()->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, :type, :data, NOW())
        ");
        $stmt->execute([
            ':uid'     => $userId,
            ':title'   => $title,
            ':message' => $message,
            ':type'    => $type,
            ':data'    => json_encode($data, JSON_UNESCAPED_UNICODE),
        ]);
    } catch (PDOException $e) {
        // Notifications must never break the main action.
    }
}

/**
 * Load the shared portal categories list.
 */
function svc_categories(): array
{
    static $cats = null;
    if ($cats === null) {
        // All categories (incl. deactivated) so existing providers' category
        // names keep resolving in the portal.
        $cats = db()->query("SELECT id, name, slug, icon FROM service_categories ORDER BY name")->fetchAll();
    }
    return $cats;
}

/**
 * Translate a stored category icon token into a Font Awesome class
 * (older rows store material glyph names; new rows store fa-* directly).
 */
function svc_icon(string $icon = ''): string
{
    $icon = trim($icon);
    if ($icon === '') {
        return 'fa-wrench';
    }
    if (str_starts_with($icon, 'fa-')) {
        return $icon;
    }
    $map = [
        'bolt' => 'fa-bolt', 'plumbing' => 'fa-shower', 'carpenter' => 'fa-hammer',
        'ac_unit' => 'fa-snowflake', 'water_drop' => 'fa-droplet',
        'cleaning_services' => 'fa-broom', 'bug_report' => 'fa-bug',
        'format_paint' => 'fa-paint-roller', 'local_shipping' => 'fa-truck',
        'wifi' => 'fa-wifi', 'handyman' => 'fa-toolbox',
        'live_tv' => 'fa-tv', 'restaurant' => 'fa-utensils',
    ];
    return $map[$icon] ?? 'fa-wrench';
}

/**
 * Unread notification count for the topbar badge.
 */
function svc_notifications_count(int $userId): int
{
    try {
        $stmt = db()->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = :uid AND is_read = FALSE");
        $stmt->execute([':uid' => $userId]);
        return (int) $stmt->fetch()['c'];
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Google Maps embed key (optional). Empty means the map falls back to a
 * static placeholder.
 */
function svc_map_key(): string
{
    return (string) env('GOOGLE_MAPS_API_KEY', '');
}

/**
 * Currency formatting for wallet / pricing display.
 */
function svc_money($amount): string
{
    return '₹' . number_format((float) $amount, 2);
}

/**
 * Nearby OPEN requests offered to this provider's feed.
 * Only requests in one of the provider's service categories (primary or
 * additional), still pending, within service radius, and not already declined
 * by this provider.
 */
function svc_nearby_requests(int $limit = 50): array
{
    $prov = svc_provider();
    if (!$prov) {
        return [];
    }
    $pid    = (int) $prov['id'];
    $lat    = $prov['latitude']  !== null ? (float) $prov['latitude']  : null;
    $lng    = $prov['longitude'] !== null ? (float) $prov['longitude'] : null;
    $radius = $prov['service_radius_km'] !== null ? (float) $prov['service_radius_km'] : 10.0;

    try {
        $stmt = db()->prepare("
            SELECT sr.*, sc.name AS category_name, sc.icon AS category_icon,
                   u.full_name AS student_name, u.phone AS student_phone
            FROM service_requests sr
            JOIN service_categories sc ON sc.id = sr.category_id
            JOIN users u ON u.id = sr.student_id
            WHERE sr.status = 'pending'
              AND sr.provider_id IS NULL
              AND (sr.category_id = :cat OR sr.category_id IN (
                  SELECT sps.service_category_id
                  FROM service_provider_services sps
                  WHERE sps.provider_id = :pid
              ))
              AND NOT EXISTS (
                  SELECT 1 FROM service_request_declines d
                  WHERE d.service_request_id = sr.id AND d.provider_id = :pid2
              )
            ORDER BY sr.created_at DESC
            LIMIT 200
        ");
        $stmt->execute([':cat' => (int) $prov['category_id'], ':pid' => $pid, ':pid2' => $pid]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }

    $results = [];
    foreach ($rows as $r) {
        $dist = null;
        if ($lat !== null && $lng !== null
            && $r['latitude'] !== null && $r['longitude'] !== null) {
            $dist = haversineDistance($lat, $lng, (float) $r['latitude'], (float) $r['longitude']);
            if ($dist > $radius) {
                continue;
            }
            $dist = round($dist, 2);
        }
        $r['distance_km'] = $dist;
        $results[] = $r;
    }

    usort($results, function ($a, $b) {
        if ($a['distance_km'] === null && $b['distance_km'] === null) {
            return strcmp($b['created_at'], $a['created_at']);
        }
        if ($a['distance_km'] === null) { return 1; }
        if ($b['distance_km'] === null) { return -1; }
        return $a['distance_km'] <=> $b['distance_km'];
    });

    return array_slice($results, 0, $limit);
}

/**
 * Category name by id (cached via svc_categories).
 */
function svc_category_name(int $categoryId): string
{
    foreach (svc_categories() as $c) {
        if ((int) $c['id'] === $categoryId) {
            return $c['name'];
        }
    }
    return 'General';
}

/**
 * Fresh, sanitized provider summary for the UI.
 */
function svc_provider_summary(): array
{
    $user = svc_user();
    $prov = db()->query(
        "SELECT sp.*, sc.name AS category_name, sc.icon AS category_icon
         FROM service_providers sp
         JOIN service_categories sc ON sc.id = sp.category_id
         WHERE sp.user_id = " . (int) ($user['id'] ?? 0) . " LIMIT 1"
    )->fetch();

    if (!$prov) {
        return [];
    }

    return [
        'id'                      => (int) $prov['id'],
        'business_name'           => $prov['business_name'],
        'description'             => $prov['description'],
        'experience_years'        => $prov['experience_years'] !== null ? (int) $prov['experience_years'] : null,
        'base_price'              => $prov['base_price'] !== null ? (float) $prov['base_price'] : null,
        'price_unit'              => $prov['price_unit'],
        'service_area'            => $prov['service_area'],
        'service_radius_km'       => $prov['service_radius_km'] !== null ? (float) $prov['service_radius_km'] : 10.0,
        'latitude'                => $prov['latitude'] !== null ? (float) $prov['latitude'] : null,
        'longitude'               => $prov['longitude'] !== null ? (float) $prov['longitude'] : null,
        'working_hours'           => $prov['working_hours'] ? json_decode($prov['working_hours'], true) : [],
        'government_id_type'      => $prov['government_id_type'],
        'government_id_number'    => $prov['government_id_number'],
        'is_verified'             => (bool) $prov['is_verified'],
        'is_available'            => (bool) $prov['is_available'],
        'rating'                  => (float) $prov['rating'],
        'total_reviews'           => (int) $prov['total_reviews'],
        'total_services_completed'=> (int) $prov['total_services_completed'],
        'total_earnings'          => (float) $prov['total_earnings'],
        'category'                => $prov['category_name'],
        'category_icon'           => svc_icon($prov['category_icon'] ?? ''),
        'category_id'             => (int) $prov['category_id'],
        'categories'              => provider_services_categories(db(), (int) $prov['id']),
        'full_name'               => $user['full_name'] ?? '',
        'phone'                   => $user['phone'] ?? '',
        'email'                   => $user['email'] ?? '',
        'profile_photo'           => $user['profile_photo'] ?? null,
        'city'                    => $user['city'] ?? null,
        'state'                   => $user['state'] ?? null,
    ];
}

/**
 * Normalize raw service_request rows into a consistent shape for the UI.
 */
function svc_format_requests(array $rows): array
{
    $prov = svc_provider();
    $basePrice = $prov ? (float) ($prov['base_price'] ?? 0) : 0;

    return array_map(function ($r) use ($basePrice) {
        $amount = (float) $r['service_amount'];
        if ($amount <= 0) {
            $amount = $basePrice;
        }
        return [
            'id'             => (int) $r['id'],
            'title'          => $r['title'],
            'description'    => $r['description'],
            'category'       => $r['category_name'] ?? '',
            'category_icon'  => svc_icon($r['category_icon'] ?? ''),
            'student'        => $r['student_name'] ?? '',
            'student_phone'  => $r['student_phone'] ?? '',
            'address'        => $r['address'],
            'latitude'       => $r['latitude'] !== null ? (float) $r['latitude'] : null,
            'longitude'      => $r['longitude'] !== null ? (float) $r['longitude'] : null,
            'distance_km'    => isset($r['distance_km']) && $r['distance_km'] !== null ? round((float) $r['distance_km'], 2) : null,
            'scheduled_date' => $r['scheduled_date'],
            'scheduled_time' => $r['scheduled_time'],
            'amount'         => round($amount, 2),
            'status'         => $r['status'],
            'created_at'     => $r['created_at'],
            'completed_at'   => $r['completed_at'],
            'cancellation_reason' => $r['cancellation_reason'],
            'completion_notes'    => $r['completion_notes'],
        ];
    }, $rows);
}
