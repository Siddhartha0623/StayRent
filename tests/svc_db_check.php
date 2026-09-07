<?php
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
    echo "DB OK\n";
    $cats = $pdo->query("SELECT COUNT(*) FROM service_categories")->fetchColumn();
    $provs = $pdo->query("SELECT COUNT(*) FROM service_providers")->fetchColumn();
    $reqs = $pdo->query("SELECT COUNT(*) FROM service_requests")->fetchColumn();
    $users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $roles = $pdo->query("SELECT role, COUNT(*) c FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
    echo "service_categories: $cats\nservice_providers: $provs\nservice_requests: $reqs\nusers: $users\n";
    echo "roles: " . json_encode($roles) . "\n";
    $hasWallet = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_catalog='$name' AND table_name IN ('provider_wallets','provider_withdrawals')")->fetchColumn();
    echo "wallet_tables_exist: $hasWallet\n";
    $cols = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_catalog='$name' AND table_name='service_providers' AND column_name='working_hours'")->fetchColumn();
    echo "working_hours_col: $cols\n";
    $sp = $pdo->query("SELECT sp.id, sp.user_id, u.email, u.full_name, sp.business_name, sp.category_id, sp.is_available, sp.rating, sp.service_radius_km FROM service_providers sp JOIN users u ON u.id=sp.user_id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    echo "sample_providers: " . json_encode($sp) . "\n";
    $provUser = $pdo->query("SELECT COUNT(*) FROM service_providers sp JOIN users u ON u.id=sp.user_id WHERE u.role='service_provider'")->fetchColumn();
    echo "providers_with_role: $provUser\n";
} catch (Throwable $e) {
    echo "DB FAIL: " . $e->getMessage() . "\n";
}
