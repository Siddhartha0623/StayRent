<?php
/**
 * StayRent Service Provider Portal - Food Media API
 *
 * GET  /services/api/food/media.php - list media for the current provider
 * POST /services/api/food/media/upload.php - upload menu pdf / image / food photo
 * POST /services/api/food/media/delete.php  - delete one media row + file
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = db()->query("SELECT * FROM food_media WHERE provider_id = " . (int) $pid . " ORDER BY media_type, id DESC")->fetchAll();

    $media = array_map(function ($m) {
        return [
            'id'         => (int) $m['id'],
            'media_type' => $m['media_type'],
            'file_path'  => $m['file_path'],
            'caption'    => $m['caption'],
            'created_at' => $m['created_at'],
        ];
    }, $rows);

    sendSuccess(['media' => $media], 'Food media loaded.');
}

sendError('Method not allowed', 405);
