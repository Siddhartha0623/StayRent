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
    $rows = db()->query("SELECT * FROM weekly_menu WHERE provider_id = " . (int) $pid . " ORDER BY FIELD(day, 'mon','tue','wed','thu','fri','sat','sun'), FIELD(meal, 'breakfast','lunch','dinner','four_meals')")->fetchAll();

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
