<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../../api/helpers/validation.php';

$pdo = db();

$settings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM platform_settings");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$platformName = $settings['platform_name'] ?? 'StayRent';
$commissionRate = $settings['platform_commission_rate'] ?? ($settings['commission_rate'] ?? '5');
$subscriptionBasic = $settings['subscription_basic'] ?? '99';
$subscriptionPremium = $settings['subscription_premium'] ?? '299';
$subscriptionEnterprise = $settings['subscription_enterprise'] ?? '999';
$minBookingAmount = $settings['min_booking_amount'] ?? '1000';
$platformEmail = $settings['platform_email'] ?? 'admin@stayrent.com';
$platformPhone = $settings['platform_phone'] ?? '+91-9999999999';

$socialFacebook  = $settings['social_facebook_url'] ?? '';
$socialInstagram = $settings['social_instagram_url'] ?? '';
$socialYoutube   = $settings['social_youtube_url'] ?? '';
$socialLinkedin  = $settings['social_linkedin_url'] ?? '';
$socialTwitter   = $settings['social_twitter_url'] ?? '';
$contactEmail    = $settings['contact_email'] ?? '';

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrfToken();
    try {
        $fields = [
            'platform_name' => trim($_POST['platform_name'] ?? ''),
            'platform_commission_rate' => (float)($_POST['platform_commission_rate'] ?? 5),
            'subscription_basic' => (float)($_POST['subscription_basic'] ?? 99),
            'subscription_premium' => (float)($_POST['subscription_premium'] ?? 299),
            'subscription_enterprise' => (float)($_POST['subscription_enterprise'] ?? 999),
            'min_booking_amount' => (float)($_POST['min_booking_amount'] ?? 1000),
            'platform_email' => trim($_POST['platform_email'] ?? ''),
            'platform_phone' => trim($_POST['platform_phone'] ?? ''),
        ];

        $socialFields = [
            'social_facebook_url'  => trim($_POST['social_facebook_url'] ?? ''),
            'social_instagram_url' => trim($_POST['social_instagram_url'] ?? ''),
            'social_youtube_url'   => trim($_POST['social_youtube_url'] ?? ''),
            'social_linkedin_url'  => trim($_POST['social_linkedin_url'] ?? ''),
            'social_twitter_url'   => trim($_POST['social_twitter_url'] ?? ''),
            'contact_email'        => trim($_POST['contact_email'] ?? ''),
        ];

        $socialPlatforms = ['facebook', 'instagram', 'youtube', 'linkedin', 'twitter'];
        $socialErrors = [];
        foreach ($socialPlatforms as $i => $platform) {
            $key = 'social_' . $platform . '_url';
            if (!validateSocialUrl($socialFields[$key], $platform)) {
                $socialErrors[$key] = 'Invalid ' . ucfirst($platform) . ' URL. Must be a valid ' . ucfirst($platform) . ' link.';
            }
        }
        $contactEmailVal = $socialFields['contact_email'];
        if ($contactEmailVal !== '' && !filter_var($contactEmailVal, FILTER_VALIDATE_EMAIL)) {
            $socialErrors['contact_email'] = 'Invalid email address.';
        }
        if (!empty($socialErrors)) {
            $errorMsg = implode(' ', $socialErrors);
            $socialFacebook  = $socialFields['social_facebook_url'];
            $socialInstagram = $socialFields['social_instagram_url'];
            $socialYoutube   = $socialFields['social_youtube_url'];
            $socialLinkedin  = $socialFields['social_linkedin_url'];
            $socialTwitter   = $socialFields['social_twitter_url'];
            $contactEmail    = $contactEmailVal;
        }

        if (empty($socialErrors)) {
            foreach ($fields as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO platform_settings (setting_key, setting_value) VALUES (:key, :value) ON CONFLICT (setting_key) DO UPDATE SET setting_value = :value2");
                $stmt->execute([':key' => $key, ':value' => $value, ':value2' => $value]);
            }
            foreach ($socialFields as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO platform_settings (setting_key, setting_value) VALUES (:key, :value) ON CONFLICT (setting_key) DO UPDATE SET setting_value = :value2");
                $stmt->execute([':key' => $key, ':value' => $value, ':value2' => $value]);
            }

            $adminId = $_SESSION['admin_id'];
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $logStmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target_type, details, ip_address, created_at) VALUES (:admin_id, 'update', 'settings', :details, :ip, NOW())");
            $logStmt->execute([':admin_id' => $adminId, ':details' => json_encode(['message' => 'Settings updated']), ':ip' => $ip]);

            $settings = $fields;
            $platformName = $fields['platform_name'];
            $commissionRate = $fields['platform_commission_rate'];
            $subscriptionBasic = $fields['subscription_basic'];
            $subscriptionPremium = $fields['subscription_premium'];
            $subscriptionEnterprise = $fields['subscription_enterprise'];
            $minBookingAmount = $fields['min_booking_amount'];
            $platformEmail = $fields['platform_email'];
            $platformPhone = $fields['platform_phone'];

            $socialFacebook  = $socialFields['social_facebook_url'];
            $socialInstagram = $socialFields['social_instagram_url'];
            $socialYoutube   = $socialFields['social_youtube_url'];
            $socialLinkedin  = $socialFields['social_linkedin_url'];
            $socialTwitter   = $socialFields['social_twitter_url'];
            $contactEmail    = $contactEmailVal;

            $successMsg = 'Settings saved successfully!';
        }
    } catch (PDOException $e) {
        $errorMsg = 'Failed to save settings: ' . $e->getMessage();
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="table-card">
            <div class="table-header">
                <h6><i class="fas fa-cog me-2 text-primary"></i>Platform Settings</h6>
            </div>
            <div class="p-4">
                <?php if ($successMsg): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle me-2"></i><?= $successMsg ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                <?php if ($errorMsg): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="fas fa-exclamation-circle me-2"></i><?= $errorMsg ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <?= csrfField() ?>
                    <h6 class="fw-bold mb-3 text-muted">General</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Platform Name</label>
                            <input type="text" class="form-control" name="platform_name" value="<?= htmlspecialchars($platformName) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Contact Email</label>
                            <input type="email" class="form-control" name="platform_email" value="<?= htmlspecialchars($platformEmail) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Contact Phone</label>
                            <input type="text" class="form-control" name="platform_phone" value="<?= htmlspecialchars($platformPhone) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Service Commission Rate (%)</label>
                            <input type="number" class="form-control" name="platform_commission_rate" value="<?= htmlspecialchars($commissionRate) ?>" min="0" max="100" step="0.1" required>
                            <div class="form-text">Applied to general service providers. Food providers (Home Cook / Home Kitchen) are charged 10%.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Min Booking Amount (Rs)</label>
                            <input type="number" class="form-control" name="min_booking_amount" value="<?= htmlspecialchars($minBookingAmount) ?>" min="0" required>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3 text-muted">Subscription Plans</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-medium">Basic Plan (Rs/month)</label>
                            <input type="number" class="form-control" name="subscription_basic" value="<?= htmlspecialchars($subscriptionBasic) ?>" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-medium">Premium Plan (Rs/month)</label>
                            <input type="number" class="form-control" name="subscription_premium" value="<?= htmlspecialchars($subscriptionPremium) ?>" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-medium">Enterprise Plan (Rs/month)</label>
                            <input type="number" class="form-control" name="subscription_enterprise" value="<?= htmlspecialchars($subscriptionEnterprise) ?>" min="0" required>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3 text-muted"><i class="fas fa-share-alt me-2"></i>Social Media Links</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fab fa-facebook-f me-1"></i>Facebook URL</label>
                            <input type="url" class="form-control" name="social_facebook_url" value="<?= htmlspecialchars($socialFacebook) ?>" placeholder="https://facebook.com/yourpage">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fab fa-instagram me-1"></i>Instagram URL</label>
                            <input type="url" class="form-control" name="social_instagram_url" value="<?= htmlspecialchars($socialInstagram) ?>" placeholder="https://instagram.com/yourpage">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fab fa-youtube me-1"></i>YouTube URL</label>
                            <input type="url" class="form-control" name="social_youtube_url" value="<?= htmlspecialchars($socialYoutube) ?>" placeholder="https://youtube.com/yourchannel">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fab fa-linkedin-in me-1"></i>LinkedIn URL</label>
                            <input type="url" class="form-control" name="social_linkedin_url" value="<?= htmlspecialchars($socialLinkedin) ?>" placeholder="https://linkedin.com/company/yourpage">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fab fa-x-twitter me-1"></i>Twitter / X URL</label>
                            <input type="url" class="form-control" name="social_twitter_url" value="<?= htmlspecialchars($socialTwitter) ?>" placeholder="https://x.com/yourhandle">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium"><i class="fas fa-envelope me-1"></i>Contact Email (for mail icon)</label>
                            <input type="email" class="form-control" name="contact_email" value="<?= htmlspecialchars($contactEmail) ?>" placeholder="support@stayrent.com">
                            <div class="form-text">Shown as a mail icon in the footer. Clicking opens the visitor's email client.</div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="settings.php" class="btn btn-outline-secondary"><i class="fas fa-redo me-1"></i>Reset</a>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
