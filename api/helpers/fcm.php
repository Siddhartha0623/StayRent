<?php
/**
 * StayRent API - Firebase Cloud Messaging (HTTP v1) Transport
 *
 * Provides:
 *   fcm_configured()       – true when FCM credentials are available
 *   fcm_send_to_tokens()   – POST to FCM HTTP v1, returns per-token results
 *   notification_push()    – fire-and-forget push for a single user
 *   notification_push_batch() – push to multiple user ids at once
 *
 * When FCM is not configured (missing env vars) every function is a silent
 * no-op so existing DB-only notifications keep working unchanged.
 */

// ─── Environment ────────────────────────────────────────────
// FCM_PROJECT_ID, FCM_CLIENT_EMAIL, FCM_PRIVATE_KEY, FCM_API_BASE and
// FCM_TIMEOUT_SECS are defined in api/config/app.php (loaded by bootstrap).

/**
 * Check whether FCM push is configured. Uses the app.php constants.
 */
function fcm_configured(): bool
{
    return FCM_PROJECT_ID !== '' && FCM_CLIENT_EMAIL !== '' && FCM_PRIVATE_KEY !== '';
}

/**
 * Build a short-lived OAuth2 access token for the FCM API using RS256 JWT.
 *
 * @return string|null  Access token or null on failure
 */
function fcm_access_token(): ?string
{
    static $cached = null;
    static $expiresAt = 0;

    if ($cached && time() < $expiresAt - 60) {
        return $cached;
    }

    $now = time();
    $header = base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = base64UrlEncode(json_encode([
        'iss'   => FCM_CLIENT_EMAIL,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    ]));

    $signInput = "{$header}.{$claims}";

    $key = openssl_pkey_get_private(FCM_PRIVATE_KEY);
    if (!$key) {
        return null;
    }

    $signature = '';
    openssl_sign($signInput, $signature, $key, 'SHA256');
    openssl_pkey_free($key);

    $jwt = "{$signInput}." . base64UrlEncode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => FCM_TIMEOUT_SECS,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]),
    ]);

    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http !== 200) {
        error_log("[FCM] token exchange failed http={$http} body={$resp}");
        return null;
    }

    $data = json_decode($resp, true);
    if (empty($data['access_token'])) {
        return null;
    }

    $cached = $data['access_token'];
    $expiresAt = $now + (int) ($data['expires_in'] ?? 3600);
    return $cached;
}

/**
 * Send a single FCM message to a device token.
 *
 * @param string $token   FCM device registration token
 * @param string $title   Notification title
 * @param string $body    Notification body
 * @param string $type    Notification type (for data payload)
 * @param array  $data    Extra data payload
 * @return array  ['success' => bool, 'error' => string|null]
 */
function fcm_send_to_token(string $token, string $title, string $body, string $type = '', array $data = []): array
{
    if (!fcm_configured()) {
        return ['success' => true, 'error' => null]; // no-op when unconfigured
    }

    $accessToken = fcm_access_token();
    if (!$accessToken) {
        return ['success' => false, 'error' => 'FCM access token unavailable'];
    }

    $message = [
        'token' => $token,
        'notification' => [
            'title' => $title,
            'body'  => $body,
        ],
        'data' => array_merge($data, ['type' => $type]),
        'android' => [
            'priority' => 'high',
            'notification' => [
                'sound' => 'default',
            ],
        ],
    ];

    $ch = curl_init(FCM_API_BASE);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => FCM_TIMEOUT_SECS,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode(['message' => $message]),
    ]);

    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http === 200) {
        return ['success' => true, 'error' => null];
    }

    // Parse error to detect unregistered/invalid tokens
    $errData = json_decode($resp, true);
    $errCode = $errData['error']['code'] ?? $http;
    $errStatus = $errData['error']['status'] ?? '';

    // UNREGISTERED or INVALID_ARGUMENT on token means token is stale
    $isStale = ($errStatus === 'UNREGISTERED')
        || ($errStatus === 'INVALID_ARGUMENT' && str_contains($resp, 'token'));

    return [
        'success' => false,
        'error'   => $errData['error']['message'] ?? "HTTP {$http}",
        'stale'   => $isStale,
    ];
}

/**
 * Send push notifications to a batch of device tokens, removing stale ones.
 *
 * @param PDO    $db      Database connection
 * @param array  $tokens  Rows with at least ['id' => int, 'token' => string]
 * @param string $title
 * @param string $body
 * @param string $type
 * @param array  $data
 * @return array  ['sent' => int, 'failed' => int, 'removed' => int]
 */
function fcm_send_to_tokens(PDO $db, array $tokens, string $title, string $body, string $type = '', array $data = []): array
{
    $result = ['sent' => 0, 'failed' => 0, 'removed' => 0];

    if (!fcm_configured() || empty($tokens)) {
        return $result;
    }

    $deleteStmt = $db->prepare("DELETE FROM device_tokens WHERE id = :id");

    foreach ($tokens as $row) {
        $res = fcm_send_to_token($row['token'], $title, $body, $type, $data);
        if ($res['success']) {
            $result['sent']++;
        } else {
            $result['failed']++;
            if (!empty($res['stale'])) {
                try {
                    $deleteStmt->execute([':id' => (int) $row['id']]);
                    $result['removed']++;
                } catch (Throwable $e) {
                    // best-effort cleanup
                }
            }
        }
    }

    return $result;
}

/**
 * Push a notification to a single user via all their registered device tokens.
 *
 * This is a fire-and-forget call. Failures are logged but never bubble up.
 *
 * @param PDO    $db
 * @param int    $userId
 * @param string $title
 * @param string $body
 * @param string $type
 * @param array  $data
 */
function notification_push(PDO $db, int $userId, string $title, string $body, string $type = '', array $data = []): void
{
    if (!fcm_configured()) {
        return;
    }

    try {
        $stmt = $db->prepare("SELECT id, token FROM device_tokens WHERE user_id = :uid");
        $stmt->execute([':uid' => $userId]);
        $tokens = $stmt->fetchAll();

        if (!empty($tokens)) {
            fcm_send_to_tokens($db, $tokens, $title, $body, $type, $data);
        }
    } catch (Throwable $e) {
        error_log("[FCM] notification_push error for user {$userId}: " . $e->getMessage());
    }
}

/**
 * Push a notification to multiple users at once.
 *
 * @param PDO    $db
 * @param int[]  $userIds
 * @param string $title
 * @param string $body
 * @param string $type
 * @param array  $data
 */
function notification_push_batch(PDO $db, array $userIds, string $title, string $body, string $type = '', array $data = []): void
{
    if (!fcm_configured() || empty($userIds)) {
        return;
    }

    try {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $db->prepare("SELECT id, token, user_id FROM device_tokens WHERE user_id IN ({$placeholders})");
        $stmt->execute(array_values($userIds));
        $tokens = $stmt->fetchAll();

        if (!empty($tokens)) {
            fcm_send_to_tokens($db, $tokens, $title, $body, $type, $data);
        }
    } catch (Throwable $e) {
        error_log("[FCM] notification_push_batch error: " . $e->getMessage());
    }
}
