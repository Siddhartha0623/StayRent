<?php
/**
 * StayRent Service Provider Portal - Weekly Menu API
 *
 * GET  /services/api/food/menu.php - all menu entries (grouped by day)
 * POST /services/api/food/menu/save.php   - upsert one day x meal cell
 * POST /services/api/food/menu/delete.php - delete one day x meal cell
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = db()->query("SELECT * FROM weekly_menu WHERE provider_id = " . (int) $pid . " ORDER BY CASE day WHEN 'mon' THEN 1 WHEN 'tue' THEN 2 WHEN 'wed' THEN 3 WHEN 'thu' THEN 4 WHEN 'fri' THEN 5 WHEN 'sat' THEN 6 WHEN 'sun' THEN 7 END, CASE meal WHEN 'breakfast' THEN 1 WHEN 'lunch' THEN 2 WHEN 'dinner' THEN 3 WHEN 'four_meals' THEN 4 END")->fetchAll();

    $grid = [];
    foreach ($rows as $r) {
        $grid[$r['day']][$r['meal']] = [
            'id'          => (int) $r['id'],
            'item_name'   => $r['item_name'],
            'description' => $r['description'],
        ];
    }

    sendSuccess(['menu' => $grid], 'Weekly menu loaded.');
}

sendError('Method not allowed', 405);
