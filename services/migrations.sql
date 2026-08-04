-- ============================================================
-- StayRent Service Provider Portal - Migration
-- Adds wallet, withdrawals, request-decline tracking, working hours,
-- and the full 12 supported service categories.
-- Idempotent: safe to run multiple times.
-- ============================================================

-- 1. Working hours (JSON) on service_providers
SET @col_exists := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'service_providers' AND column_name = 'working_hours');
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE service_providers ADD COLUMN working_hours JSON DEFAULT NULL AFTER service_radius_km',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Provider wallets (one per provider)
CREATE TABLE IF NOT EXISTS provider_wallets (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id     INT UNSIGNED NOT NULL,
    balance         DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_earned    DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_withdrawn DECIMAL(12,2) NOT NULL DEFAULT 0,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_pw_provider (provider_id),
    CONSTRAINT fk_pw_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Provider withdrawal history
CREATE TABLE IF NOT EXISTS provider_withdrawals (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id     INT UNSIGNED NOT NULL,
    amount          DECIMAL(12,2) NOT NULL,
    status          ENUM('pending','processed','rejected') NOT NULL DEFAULT 'pending',
    bank_name       VARCHAR(150) DEFAULT NULL,
    account_holder  VARCHAR(150) DEFAULT NULL,
    account_number  VARCHAR(50) DEFAULT NULL,
    ifsc_code       VARCHAR(20) DEFAULT NULL,
    admin_remark    TEXT DEFAULT NULL,
    requested_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at    TIMESTAMP NULL DEFAULT NULL,

    INDEX idx_pwd_provider (provider_id),
    INDEX idx_pwd_status (status),
    CONSTRAINT fk_pwd_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Provider declines on open (unassigned) requests — keeps the request
--    pending for other providers while hiding it from this provider's feed.
CREATE TABLE IF NOT EXISTS service_request_declines (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_request_id  INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED NOT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_srd_pair (service_request_id, provider_id),
    CONSTRAINT fk_srd_request  FOREIGN KEY (service_request_id) REFERENCES service_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_srd_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Full 12-service catalogue (Water Supplier, Laundry, Gas Cylinder Delivery)
INSERT IGNORE INTO service_categories (name, slug, description, icon, commission_rate) VALUES
('Water Supplier',      'water-supplier',   'Home drinking water supply',      'fa-tint',   10.00),
('Laundry',             'laundry',          'Washing and ironing services',    'fa-shirt',  10.00),
('Gas Cylinder Delivery','gas-cylinder',    'LPG cylinder home delivery',      'fa-fire',   10.00);

-- 6. Backfill wallets from already-completed service requests
INSERT INTO provider_wallets (provider_id, balance, total_earned, total_withdrawn)
SELECT provider_id, SUM(provider_payout), SUM(provider_payout), 0
FROM service_requests
WHERE status = 'completed' AND provider_id IS NOT NULL
GROUP BY provider_id
ON DUPLICATE KEY UPDATE
    balance      = VALUES(balance),
    total_earned = VALUES(total_earned);
