<?php
/**
 * StayRent Email Abstraction
 *
 * Provider pattern (mirrors sms.php):
 *   MAIL_DRIVER=mock   → development / testing
 *   MAIL_DRIVER=smtp   → production (PHPMailer)
 *
 * Usage:
 *   emailSend($to, $subject, $htmlBody);
 */

/**
 * Send an email. Dispatches to the configured driver.
 *
 * @param string $to       Recipient email address
 * @param string $subject  Email subject
 * @param string $html     HTML body
 * @return bool  true on success, false on failure
 */
function emailSend(string $to, string $subject, string $html): bool
{
    $driver = env('MAIL_DRIVER', 'mock');

    if ($driver === 'mock') {
        return emailMockSend($to, $subject, $html);
    }
    if ($driver === 'smtp') {
        return emailSmtpSend($to, $subject, $html);
    }

    error_log("[email] Unknown MAIL_DRIVER: {$driver}");
    return false;
}

/**
 * Mock driver — logs to tmp/mail_log.json for local testing.
 * NEVER usable in production (guarded by config/app.php).
 */
function emailMockSend(string $to, string $subject, string $html): bool
{
    $logFile = sys_get_temp_dir() . '/stayrent_mail_log.json';

    $entry = [
        'to'        => $to,
        'subject'   => $subject,
        'body'      => $html,
        'timestamp' => date('c'),
    ];

    $log = [];
    if (file_exists($logFile)) {
        $raw = file_get_contents($logFile);
        $log = json_decode($raw, true) ?: [];
    }
    $log[] = $entry;
    file_put_contents($logFile, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    error_log("[email:mock] To={$to} Subject={$subject}");
    return true;
}

/**
 * SMTP driver — uses PHPMailer when installed via Composer,
 * falls back to PHP's native mail() if Composer is not available.
 */
function emailSmtpSend(string $to, string $subject, string $html): bool
{
    // Try PHPMailer first (installed via Composer)
    $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;

        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = env('MAIL_HOST', 'smtp.gmail.com');
            $mail->Port       = (int) env('MAIL_PORT', '587');
            $mail->SMTPAuth   = true;
            $mail->Username   = env('MAIL_USERNAME', '');
            $mail->Password   = env('MAIL_PASSWORD', '');
            $mail->SMTPSecure = env('MAIL_ENCRYPTION', 'tls');
            $mail->CharSet    = 'UTF-8';

            $from      = env('MAIL_FROM_ADDRESS', 'noreply@stayrent.com');
            $fromName  = env('MAIL_FROM_NAME', 'StayRent');
            $mail->setFrom($from, $fromName);
            $mail->addAddress($to);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("[email:smtp] PHPMailer failed: " . $e->getMessage());
            return false;
        }
    }

    // Fallback: PHP native mail()
    // In production, missing vendor/autoload.php is a deployment error —
    // silent unauthenticated mail would lose password resets.
    if (defined('APP_ENV') && APP_ENV === 'production') {
        error_log("[email:smtp] FATAL: vendor/autoload.php not found. PHPMailer unavailable in production. Email cannot be sent.");
        return false;
    }
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $from     = env('MAIL_FROM_ADDRESS', 'noreply@stayrent.com');
    $headers .= "From: " . env('MAIL_FROM_NAME', 'StayRent') . " <{$from}>\r\n";

    $result = @mail($to, $subject, $html, $headers);
    if (!$result) {
        error_log("[email:smtp] native mail() failed for to={$to}");
    }
    return $result;
}

/**
 * Read the last mock email sent to a specific address (for testing).
 *
 * @param string $to  Recipient to search for
 * @return array|null  Last matching entry or null
 */
function emailMockLast(string $to): ?array
{
    $logFile = sys_get_temp_dir() . '/stayrent_mail_log.json';
    if (!file_exists($logFile)) {
        return null;
    }
    $log = json_decode(file_get_contents($logFile), true) ?: [];
    $last = null;
    foreach ($log as $entry) {
        if (($entry['to'] ?? '') === $to) {
            $last = $entry;
        }
    }
    return $last;
}

/**
 * Extract a reset token from a mock email's HTML body.
 * Searches for the pattern /reset-password?token=XXXX in links.
 *
 * @param string $to  Recipient email
 * @return string|null  Raw token or null
 */
function emailMockExtractResetToken(string $to): ?string
{
    $entry = emailMockLast($to);
    if (!$entry) {
        return null;
    }
    $body = $entry['body'] ?? '';
    if (preg_match('/token=([a-f0-9]{64})/', $body, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Clear the mock email log.
 */
function emailMockClear(): void
{
    $logFile = sys_get_temp_dir() . '/stayrent_mail_log.json';
    if (file_exists($logFile)) {
        @unlink($logFile);
    }
}
