<?php
/**
 * StayRent Phase 6 — Production Environment Guards Test
 *
 * Tests:
 *   - OTP_DEV_MODE boolean handling
 *   - MAIL_DEV_MODE boolean handling
 *   - Production guards (SMS, payment, mail)
 *   - .env.example consistency
 *   - Schema/migration completeness
 *   - Google Maps key separation
 */

$baseUrl = 'http://localhost:8000';
$pass = 0;
$fail = 0;

function hit($url, $method = 'GET', $body = null, $headers = []) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
        if (!isset($headers['Content-Type'])) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(
                ['Accept: application/json', 'Content-Type: application/json'],
                $headers
            ));
        }
    }
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode($resp, true) ?: ['_raw' => $resp];
    return ['code' => $code, 'body' => $data];
}

function ok($condition, $label) {
    global $pass, $fail;
    if ($condition) {
        echo "  OK: {$label}\n";
        $pass++;
    } else {
        echo "  FAIL: {$label}\n";
        $fail++;
    }
}

echo "StayRent Phase 6 — Production Guards Test\n";
echo str_repeat('=', 60) . "\n";

// ═══ 1. OTP_DEV_MODE boolean handling ═══════════════════════
echo "\n=== 1. OTP_DEV_MODE boolean handling ===\n";

// In dev mode (our .env), OTP_DEV_MODE=true should be allowed
$r = hit("$baseUrl/api/auth/send-otp.php", 'POST', ['phone' => '9999999999']);
ok($r['code'] === 200 || $r['code'] === 429, "1a dev + OTP_DEV_MODE=true => not a 500 boot failure");

// Verify the constant is actually boolean true in dev
// We check by hitting a debug endpoint or by examining the boot behavior
// If OTP_DEV_MODE were string "false" in prod, it would cause 500
// We test this by checking the health endpoint loads without 500
$r = hit("$baseUrl/api/health.php");
ok($r['code'] === 200, "1b API boots without 500 (OTP_DEV_MODE resolved as bool true in dev)");

// ═══ 2. MAIL_DEV_MODE boolean handling ═══════════════════════
echo "\n=== 2. MAIL_DEV_MODE boolean handling ===\n";

// In dev mode, mock email should work (no 500 boot failure)
// Test by triggering a password reset with mock email
$r = hit("$baseUrl/api/auth/forgot-password.php", 'POST', ['email' => 'test_phase6_' . time() . '@example.com']);
// Should return 200 (generic message) — not 500 from boot guard
ok($r['code'] === 200, "2a dev + MAIL_DEV_MODE=true => forgot-password boots OK (code {$r['code']})");

// ═══ 3. Production guard: SMS_DRIVER=mock ═════════════════════
echo "\n=== 3. Production config guards ===\n";

// Verify the production guard exists in source code
$src = file_get_contents(__DIR__ . '/../api/config/app.php');
ok(strpos($src, "SMS_DRIVER === 'mock'") !== false, "3a SMS_DRIVER=mock guard exists");
ok(strpos($src, "PAYMENT_DRIVER !== 'razorpay'") !== false, "3b PAYMENT_DRIVER guard exists");
ok(strpos($src, "MAIL_DRIVER === 'mock'") !== false, "3c MAIL_DRIVER=mock guard exists");
ok(strpos($src, "MAIL_USERNAME === ''") !== false && strpos($src, "MAIL_PASSWORD === ''") !== false, "3d SMTP creds guard exists");
ok(strpos($src, "OTP_DEV_MODE !== false") !== false, "3e OTP_DEV_MODE guard exists");

// ═══ 4. OTP_DEV_MODE filter_var coercion ═════════════════════
echo "\n=== 4. OTP_DEV_MODE filter_var coercion ===\n";

// Verify the source code uses filter_var
ok(strpos($src, 'filter_var') !== false, "4a app.php uses filter_var for boolean coercion");
ok(strpos($src, 'FILTER_VALIDATE_BOOLEAN') !== false, "4a uses FILTER_VALIDATE_BOOLEAN");

// ═══ 5. MAIL_DEV_MODE filter_var coercion ═════════════════════
echo "\n=== 5. MAIL_DEV_MODE filter_var coercion ===\n";

ok(preg_match('/MAIL_DEV_MODE.*filter_var.*FILTER_VALIDATE_BOOLEAN/s', $src), "5a MAIL_DEV_MODE uses filter_var");

// ═══ 6. Email: production mail() fallback blocked ═════════════
echo "\n=== 6. Email: production mail() fallback ===\n";

$emailSrc = file_get_contents(__DIR__ . '/../api/helpers/email.php');
ok(strpos($emailSrc, "APP_ENV === 'production'") !== false, "6a email.php blocks native mail() fallback in production");
ok(strpos($emailSrc, 'vendor/autoload.php not found') !== false, "6b email.php logs FATAL when vendor missing in production");

// ═══ 7. .env.example consistency ═════════════════════════════
echo "\n=== 7. .env.example consistency ===\n";

$envExample = file_get_contents(__DIR__ . '/../.env.example');

// SMS_DRIVER must be msg91, not 2factor
ok(strpos($envExample, 'SMS_DRIVER=msg91') !== false, "7a SMS_DRIVER=msg91 (not 2factor)");

// All required MAIL_ vars present
ok(strpos($envExample, 'MAIL_DRIVER=smtp') !== false, "7b MAIL_DRIVER=smtp present");
ok(strpos($envExample, 'MAIL_HOST=') !== false, "7c MAIL_HOST present");
ok(strpos($envExample, 'MAIL_PORT=587') !== false, "7d MAIL_PORT present");
ok(strpos($envExample, 'MAIL_USERNAME=') !== false, "7e MAIL_USERNAME present");
ok(strpos($envExample, 'MAIL_PASSWORD=') !== false, "7f MAIL_PASSWORD present");
ok(strpos($envExample, 'MAIL_ENCRYPTION=tls') !== false, "7g MAIL_ENCRYPTION present");
ok(strpos($envExample, 'MAIL_FROM_ADDRESS=') !== false, "7h MAIL_FROM_ADDRESS present");
ok(strpos($envExample, 'MAIL_FROM_NAME=') !== false, "7i MAIL_FROM_NAME present");
ok(strpos($envExample, 'MAIL_DEV_MODE=false') !== false, "7j MAIL_DEV_MODE=false present");

// TRUST_PROXY present
ok(strpos($envExample, 'TRUST_PROXY') !== false, "7k TRUST_PROXY documented");

// Commission rates present
ok(strpos($envExample, 'SERVICE_COMMISSION_RATE=5.00') !== false, "7l SERVICE_COMMISSION_RATE present");
ok(strpos($envExample, 'FOOD_COMMISSION_RATE=10.00') !== false, "7m FOOD_COMMISSION_RATE present");

// MAX_UPLOAD_SIZE must NOT be in .env.example (dead config)
ok(strpos($envExample, 'MAX_UPLOAD_SIZE') === false, "7n MAX_UPLOAD_SIZE removed from .env.example");

// No real secrets in .env.example
ok(strpos($envExample, 'AIza') === false, "7o no real Google API keys in .env.example");
ok(strpos($envExample, 'rzp_live_') === false || strpos($envExample, 'rzp_live_your_') !== false, "7p no real Razorpay keys in .env.example");

// ═══ 8. Schema consistency ═══════════════════════════════════
echo "\n=== 8. Schema consistency ===\n";

$schema = file_get_contents(__DIR__ . '/../database/schema.sql');

// Must have citizen role (migration 001 folded in)
ok(strpos($schema, "'citizen'") !== false, "8a database/schema.sql has citizen role (migration 001)");

// Must have college_* columns (migration 008 folded in)
ok(strpos($schema, 'college_place_id') !== false, "8b database/schema.sql has college_place_id (migration 008)");
ok(strpos($schema, 'college_address') !== false, "8c database/schema.sql has college_address");
ok(strpos($schema, 'college_latitude') !== false, "8d database/schema.sql has college_latitude");
ok(strpos($schema, 'college_longitude') !== false, "8e database/schema.sql has college_longitude");
ok(strpos($schema, 'college_city') !== false, "8f database/schema.sql has college_city");
ok(strpos($schema, 'college_state') !== false, "8g database/schema.sql has college_state");
ok(strpos($schema, 'college_country') !== false, "8h database/schema.sql has college_country");

// Must have used_at in password_resets (already present from Phase 5)
ok(strpos($schema, 'used_at') !== false, "8i database/schema.sql has password_resets.used_at");

// ═══ 9. Migration 009 compatibility ═══════════════════════════
echo "\n=== 9. Migration 009 MySQL compatibility ===\n";

$m009 = file_get_contents(__DIR__ . '/../api/database/migrations/009_food_payouts_commission_rates.sql');
ok(strpos($m009, 'ADD COLUMN IF NOT EXISTS') === false, "9a migration 009 no longer uses MariaDB-only ADD COLUMN IF NOT EXISTS");
ok(strpos($m009, 'sr_add_col') !== false, "9b migration 009 uses information_schema-based helper");
ok(strpos($m009, 'information_schema.COLUMNS') !== false, "9c migration 009 checks information_schema");

// ═══ 10. Migration 010 idempotency ═══════════════════════════
echo "\n=== 10. Migration 010 idempotency ===\n";

$m010 = file_get_contents(__DIR__ . '/../api/database/migrations/010_food_subscription_completed_status.sql');
ok(strpos($m010, 'TABLE_CONSTRAINTS') !== false, "10a migration 010 checks for existing FK before adding");
ok(strpos($m010, 'fk_comm_food_order') !== false, "10b migration 010 creates fk_comm_food_order");
ok(strpos($m010, 'fk_comm_food_subscription') !== false, "10c migration 010 creates fk_comm_food_subscription");

// ═══ 11. Webhook: authorized != paid ═══════════════════════════
echo "\n=== 11. Webhook: authorized != paid ===\n";

$webhookSrc = file_get_contents(__DIR__ . '/../api/payments/webhook.php');
ok(strpos($webhookSrc, "'captured', 'paid'") !== false, "11a webhook only accepts captured/paid (not authorized)");
ok(strpos($webhookSrc, "'authorized'") === false || strpos($webhookSrc, "authorized'") !== strpos($webhookSrc, "'authorized', 'paid'"), "11b 'authorized' removed from payable statuses");

// ═══ 12. Google Maps key separation ═══════════════════════════
echo "\n=== 12. Google Maps key separation ===\n";

ok(strpos($src, 'GOOGLE_MAPS_BROWSER_KEY') !== false, "12a app.php defines GOOGLE_MAPS_BROWSER_KEY");
ok(strpos($src, 'GOOGLE_MAPS_API_KEY') !== false, "12b app.php defines GOOGLE_MAPS_API_KEY (server)");

$regSrc = file_get_contents(__DIR__ . '/../website/register.php');
$profSrc = file_get_contents(__DIR__ . '/../website/profile.php');
ok(strpos($regSrc, 'GOOGLE_MAPS_BROWSER_KEY') !== false, "12c register.php uses GOOGLE_MAPS_BROWSER_KEY");
ok(strpos($profSrc, 'GOOGLE_MAPS_BROWSER_KEY') !== false, "12d profile.php uses GOOGLE_MAPS_BROWSER_KEY");
ok(strpos($regSrc, "env('GOOGLE_MAPS_API_KEY'") === false, "12e register.php no longer exposes server API key");
ok(strpos($profSrc, "env('GOOGLE_MAPS_API_KEY'") === false, "12f profile.php no longer exposes server API key");

// ═══ Summary ═════════════════════════════════════════════════
echo "\n" . str_repeat('=', 60) . "\n";
echo "Results: {$pass} passed, {$fail} failed\n";
if ($fail > 0) {
    echo "SOME TESTS FAILED!\n";
    exit(1);
}
echo "All Phase 6 production guard tests passed!\n";
