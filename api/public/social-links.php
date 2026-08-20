<?php
/**
 * StayRent API - Public Social Links + Contact Email
 *
 * GET /api/public/social-links.php
 *
 * No authentication required.
 * Returns configured social media URLs and contact email from platform_settings.
 * Only returns non-empty values.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$keys = [
    'social_facebook_url',
    'social_instagram_url',
    'social_youtube_url',
    'social_linkedin_url',
    'social_twitter_url',
    'contact_email',
];

try {
    $db = db();
    $placeholders = [];
    $params = [];
    foreach ($keys as $i => $k) {
        $ph = ':k' . $i;
        $placeholders[] = $ph;
        $params[$ph] = $k;
    }

    $stmt = $db->prepare(
        "SELECT setting_key, setting_value FROM platform_settings WHERE setting_key IN (" .
        implode(',', $placeholders) . ")"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $map = [
        'social_facebook_url'  => 'facebook',
        'social_instagram_url' => 'instagram',
        'social_youtube_url'   => 'youtube',
        'social_linkedin_url'  => 'linkedin',
        'social_twitter_url'   => 'twitter',
        'contact_email'        => 'email',
    ];

    $data = [];
    foreach ($rows as $row) {
        $value = trim($row['setting_value'] ?? '');
        if ($value === '') continue;
        $clean = $map[$row['setting_key']] ?? null;
        if ($clean !== null) {
            $data[$clean] = $value;
        }
    }

    sendSuccess($data, 'Social links retrieved');
} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to retrieve social links');
    }
}
