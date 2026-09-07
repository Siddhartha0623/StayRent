<?php
/* One-time migration runner for the Service Provider Portal. */
require_once dirname(__DIR__) . '/api/helpers/env.php';
$host = env('DB_HOST', 'localhost');
$port = (int) env('DB_PORT', 5432);
$name = env('DB_NAME', 'stayrent');
$user = env('DB_USERNAME', 'stayrent_app');
$pass = env('DB_PASSWORD', 'stayrent_app_pw');
try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$name", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $sql = file_get_contents(__DIR__ . '/../services/migrations.sql');
    if ($sql === false) { throw new Exception('Cannot read migrations.sql'); }
    $pdo->exec($sql);
    echo "Migration applied.\n";
    echo "wallets: " . $pdo->query("SELECT COUNT(*) FROM provider_wallets")->fetchColumn() . "\n";
    echo "withdrawals: " . $pdo->query("SELECT COUNT(*) FROM provider_withdrawals")->fetchColumn() . "\n";
    echo "declines: " . $pdo->query("SELECT COUNT(*) FROM service_request_declines")->fetchColumn() . "\n";
    echo "categories: " . $pdo->query("SELECT COUNT(*) FROM service_categories")->fetchColumn() . "\n";
    echo "working_hours col: " . $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_catalog='$name' AND table_name='service_providers' AND column_name='working_hours'")->fetchColumn() . "\n";
} catch (Throwable $e) {
    echo "MIGRATION FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
