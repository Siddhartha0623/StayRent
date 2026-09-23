-- ============================================================
-- StayRent - Complete Database Schema (Fresh Install)
-- MySQL 8.0+ / MariaDB 11.4+ | InnoDB | utf8mb4_unicode_ci
--
-- This is the canonical schema for new production installations.
-- It includes all changes from migrations 001–016.
-- For existing databases, apply incremental migrations from
-- api/database/migrations/ instead.
-- ============================================================

CREATE DATABASE IF NOT EXISTS stayrent
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE stayrent;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- 1. USERS (core authentication table)
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36) NOT NULL,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(255) NOT NULL,
    phone           VARCHAR(20) DEFAULT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('student','citizen','owner','service_provider','admin') NOT NULL DEFAULT 'student',
    profile_photo   VARCHAR(500) DEFAULT NULL,
    location        VARCHAR(255) DEFAULT NULL,
    city            VARCHAR(100) DEFAULT NULL,
    area            VARCHAR(100) DEFAULT NULL,
    pincode         VARCHAR(20) DEFAULT NULL,
    state           VARCHAR(100) DEFAULT NULL,
    latitude        DECIMAL(10,7) DEFAULT NULL,
    longitude       DECIMAL(10,7) DEFAULT NULL,
    is_verified     TINYINT(1) NOT NULL DEFAULT 0,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    is_demo         TINYINT(1) NOT NULL DEFAULT 0,
    is_showcase     TINYINT(1) NOT NULL DEFAULT 0,
    email_verified_at   TIMESTAMP NULL DEFAULT NULL,
    phone_verified_at   TIMESTAMP NULL DEFAULT NULL,
    last_login_at       TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_users_uuid (uuid),
    UNIQUE KEY uk_users_email (email),
    UNIQUE KEY uk_users_phone (phone),
    INDEX idx_users_role (role),
    INDEX idx_users_active (is_active),
    INDEX idx_users_city (city)
) ENGINE=InnoDB;

-- ============================================================
-- 2. USER_PROFILES (extended profile data)
-- ============================================================
CREATE TABLE IF NOT EXISTS user_profiles (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    date_of_birth   DATE DEFAULT NULL,
    gender          ENUM('male','female','other') DEFAULT NULL,
    bio             TEXT DEFAULT NULL,
    occupation      VARCHAR(150) DEFAULT NULL,
    college_name    VARCHAR(255) DEFAULT NULL,
    college_place_id VARCHAR(255) DEFAULT NULL,
    college_address VARCHAR(255) DEFAULT NULL,
    college_latitude DECIMAL(10,7) DEFAULT NULL,
    college_longitude DECIMAL(10,7) DEFAULT NULL,
    college_city    VARCHAR(100) DEFAULT NULL,
    college_state   VARCHAR(100) DEFAULT NULL,
    college_country VARCHAR(100) DEFAULT NULL,
    emergency_name  VARCHAR(150) DEFAULT NULL,
    emergency_phone VARCHAR(20) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_profile_user (user_id),
    CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 3. EMAIL_VERIFICATIONS
-- ============================================================
CREATE TABLE IF NOT EXISTS email_verifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token       VARCHAR(255) NOT NULL,
    expires_at  TIMESTAMP NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_ev_user (user_id),
    INDEX idx_ev_token (token),
    CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 4. PASSWORD_RESETS
-- ============================================================
CREATE TABLE IF NOT EXISTS password_resets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token       VARCHAR(255) NOT NULL,
    expires_at  TIMESTAMP NOT NULL,
    used_at     TIMESTAMP NULL DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_pr_user (user_id),
    INDEX idx_pr_token (token),
    INDEX idx_pr_expires (expires_at),
    CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 5. JWT_TOKENS (session management)
-- ============================================================
CREATE TABLE IF NOT EXISTS jwt_tokens (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    token           TEXT NOT NULL,
    device_info     VARCHAR(255) DEFAULT NULL,
    is_revoked      TINYINT(1) NOT NULL DEFAULT 0,
    expires_at      TIMESTAMP NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_jwt_user (user_id),
    INDEX idx_jwt_expires (expires_at),
    CONSTRAINT fk_jwt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 6. OWNER_VERIFICATIONS (government ID + police)
-- ============================================================
CREATE TABLE IF NOT EXISTS owner_verifications (
    id                          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                     INT UNSIGNED NOT NULL,
    government_id_type          VARCHAR(50) DEFAULT NULL,
    government_id_number        VARCHAR(100) DEFAULT NULL,
    pan_number                  VARCHAR(20) DEFAULT NULL,
    government_id_photo         VARCHAR(500) DEFAULT NULL,
    ownership_proof_photo       VARCHAR(500) DEFAULT NULL,
    police_verification_status  ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    police_verification_doc     VARCHAR(500) DEFAULT NULL,
    admin_remarks               TEXT DEFAULT NULL,
    verified_at                 TIMESTAMP NULL DEFAULT NULL,
    reviewed_by                 INT UNSIGNED DEFAULT NULL,
    created_at                  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at                  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_ov_user (user_id),
    CONSTRAINT fk_ov_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ov_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 7. SUBSCRIPTION_PLANS (platform plans)
-- ============================================================
CREATE TABLE IF NOT EXISTS subscription_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    slug            VARCHAR(100) NOT NULL,
    description     TEXT DEFAULT NULL,
    price           DECIMAL(10,2) NOT NULL DEFAULT 0,
    duration_days   INT UNSIGNED NOT NULL DEFAULT 30,
    max_properties  INT UNSIGNED NOT NULL DEFAULT 5,
    features        JSON DEFAULT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_sp_slug (slug)
) ENGINE=InnoDB;

-- ============================================================
-- 8. OWNER_SUBSCRIPTIONS
-- ============================================================
CREATE TABLE IF NOT EXISTS owner_subscriptions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id        INT UNSIGNED NOT NULL,
    plan_id         INT UNSIGNED NOT NULL,
    start_date      DATE NOT NULL,
    end_date        DATE NOT NULL,
    status          ENUM('pending','active','expired','cancelled') NOT NULL DEFAULT 'active',
    payment_amount  DECIMAL(10,2) NOT NULL DEFAULT 0,
    payment_method  VARCHAR(50) DEFAULT NULL,
    payment_reference VARCHAR(255) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_os_owner (owner_id),
    INDEX idx_os_status (status),
    CONSTRAINT fk_os_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_os_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- 9. PROPERTY_TYPES
-- ============================================================
CREATE TABLE IF NOT EXISTS property_types (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(100) NOT NULL,
    slug    VARCHAR(100) NOT NULL,
    icon    VARCHAR(50) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,

    UNIQUE KEY uk_pt_slug (slug)
) ENGINE=InnoDB;

-- ============================================================
-- 10. ROOM_TYPES
-- ============================================================
CREATE TABLE IF NOT EXISTS room_types (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(100) NOT NULL,
    slug    VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,

    UNIQUE KEY uk_rt_slug (slug)
) ENGINE=InnoDB;

-- ============================================================
-- 11. PROPERTIES
-- ============================================================
CREATE TABLE IF NOT EXISTS properties (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id            INT UNSIGNED NOT NULL,
    title               VARCHAR(255) NOT NULL,
    description         TEXT DEFAULT NULL,
    property_type_id    INT UNSIGNED DEFAULT NULL,
    room_type_id        INT UNSIGNED DEFAULT NULL,
    address             TEXT NOT NULL,
    city                VARCHAR(100) NOT NULL,
    state               VARCHAR(100) DEFAULT NULL,
    latitude            DECIMAL(10,7) DEFAULT NULL,
    longitude           DECIMAL(10,7) DEFAULT NULL,
    rent_amount         DECIMAL(10,2) NOT NULL DEFAULT 0,
    deposit_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
    available_from      DATE DEFAULT NULL,
    is_available        TINYINT(1) NOT NULL DEFAULT 1,
    is_featured         TINYINT(1) NOT NULL DEFAULT 0,
    status              ENUM('active','pending','rejected','inactive') NOT NULL DEFAULT 'pending',
    total_rooms         INT UNSIGNED NOT NULL DEFAULT 1,
    total_bathrooms     INT UNSIGNED NOT NULL DEFAULT 1,
    floor_number        INT UNSIGNED DEFAULT NULL,
    total_floors        INT UNSIGNED DEFAULT NULL,
    furnishing_status   ENUM('unfurnished','semi_furnished','fully_furnished') NOT NULL DEFAULT 'unfurnished',
    average_rating      DECIMAL(2,1) NOT NULL DEFAULT 0,
    total_reviews       INT UNSIGNED NOT NULL DEFAULT 0,
    view_count          INT UNSIGNED NOT NULL DEFAULT 0,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_prop_owner (owner_id),
    INDEX idx_prop_city (city),
    INDEX idx_prop_type (property_type_id),
    INDEX idx_prop_room (room_type_id),
    INDEX idx_prop_status (status),
    INDEX idx_prop_available (is_available),
    INDEX idx_prop_rent (rent_amount),
    INDEX idx_prop_location (latitude, longitude),
    CONSTRAINT fk_prop_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_prop_type FOREIGN KEY (property_type_id) REFERENCES property_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_prop_room FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 12. PROPERTY_IMAGES
-- ============================================================
CREATE TABLE IF NOT EXISTS property_images (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id     INT UNSIGNED NOT NULL,
    image_path      VARCHAR(500) NOT NULL,
    category        VARCHAR(60) NOT NULL DEFAULT 'building',
    display_order   INT UNSIGNED NOT NULL DEFAULT 0,
    is_cover        TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_pi_property (property_id),
    CONSTRAINT fk_pi_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 13. AMENITIES
-- ============================================================
CREATE TABLE IF NOT EXISTS amenities (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(100) NOT NULL,
    icon    VARCHAR(50) DEFAULT NULL,
    category VARCHAR(50) DEFAULT 'general',
    is_active TINYINT(1) NOT NULL DEFAULT 1,

    UNIQUE KEY uk_amenities_name (name)
) ENGINE=InnoDB;

-- ============================================================
-- 14. PROPERTY_AMENITIES (junction)
-- ============================================================
CREATE TABLE IF NOT EXISTS property_amenities (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    amenity_id  INT UNSIGNED NOT NULL,

    UNIQUE KEY uk_pa (property_id, amenity_id),
    CONSTRAINT fk_pa_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_amenity FOREIGN KEY (amenity_id) REFERENCES amenities(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 15. BOOKINGS
-- ============================================================
CREATE TABLE IF NOT EXISTS bookings (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id     INT UNSIGNED NOT NULL,
    student_id      INT UNSIGNED NOT NULL,
    owner_id        INT UNSIGNED NOT NULL,
    start_date      DATE DEFAULT NULL,
    end_date        DATE DEFAULT NULL,
    total_amount    DECIMAL(10,2) NOT NULL DEFAULT 0,
    status          ENUM('pending','confirmed','active','completed','cancelled') NOT NULL DEFAULT 'pending',
    notes           TEXT DEFAULT NULL,
    cancellation_reason TEXT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_bk_property (property_id),
    INDEX idx_bk_student (student_id),
    INDEX idx_bk_owner (owner_id),
    INDEX idx_bk_status (status),
    CONSTRAINT fk_bk_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_bk_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_bk_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 16. FAVORITES
-- ============================================================
CREATE TABLE IF NOT EXISTS favorites (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY fk_fav (user_id, property_id),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fav_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 17. SERVICE_CATEGORIES (Electrician, Plumber, etc.)
-- ============================================================
CREATE TABLE IF NOT EXISTS service_categories (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    slug            VARCHAR(100) NOT NULL,
    description     TEXT DEFAULT NULL,
    icon            VARCHAR(50) DEFAULT NULL,
    commission_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_sc_slug (slug)
) ENGINE=InnoDB;

-- ============================================================
-- 18. SERVICE_PROVIDERS
-- ============================================================
CREATE TABLE IF NOT EXISTS service_providers (
    id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                 INT UNSIGNED NOT NULL,
    category_id             INT UNSIGNED NOT NULL,
    business_name           VARCHAR(255) DEFAULT NULL,
    description             TEXT DEFAULT NULL,
    experience_years        INT UNSIGNED DEFAULT NULL,
    skills                  JSON DEFAULT NULL,
    certificates            JSON DEFAULT NULL,
    service_area            VARCHAR(255) DEFAULT NULL,
    latitude                DECIMAL(10,7) DEFAULT NULL,
    longitude               DECIMAL(10,7) DEFAULT NULL,
    service_radius_km       DECIMAL(5,1) DEFAULT 10.0,
    working_hours           JSON DEFAULT NULL,
    base_price              DECIMAL(10,2) DEFAULT NULL,
    price_unit              VARCHAR(50) DEFAULT 'per visit',
    is_verified             TINYINT(1) NOT NULL DEFAULT 0,
    is_available            TINYINT(1) NOT NULL DEFAULT 1,
    is_suspended            TINYINT(1) NOT NULL DEFAULT 0,
    police_verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    police_verification_doc VARCHAR(500) DEFAULT NULL,
    government_id_type      VARCHAR(50) DEFAULT NULL,
    government_id_number    VARCHAR(100) DEFAULT NULL,
    government_id_photo     VARCHAR(500) DEFAULT NULL,
    rating                  DECIMAL(2,1) NOT NULL DEFAULT 0,
    total_reviews           INT UNSIGNED NOT NULL DEFAULT 0,
    total_services_completed INT UNSIGNED NOT NULL DEFAULT 0,
    total_earnings          DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at              TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_sp_user (user_id),
    INDEX idx_sp_category (category_id),
    INDEX idx_sp_available (is_available),
    INDEX idx_sp_location (latitude, longitude),
    CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_category FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- 18b. SERVICE_PROVIDER_SERVICES (More Services — provider multi-category)
-- ============================================================
CREATE TABLE IF NOT EXISTS service_provider_services (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id         INT UNSIGNED NOT NULL,
    service_category_id INT UNSIGNED NOT NULL,
    is_primary          TINYINT(1) NOT NULL DEFAULT 0,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_sps_provider_category (provider_id, service_category_id),
    INDEX idx_sps_provider (provider_id),
    INDEX idx_sps_category (service_category_id),
    INDEX idx_sps_primary (provider_id, is_primary),
    CONSTRAINT fk_sps_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    CONSTRAINT fk_sps_category FOREIGN KEY (service_category_id) REFERENCES service_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 19. SERVICE_REQUESTS
-- ============================================================
CREATE TABLE IF NOT EXISTS service_requests (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id          INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED DEFAULT NULL,
    category_id         INT UNSIGNED NOT NULL,
    property_id         INT UNSIGNED DEFAULT NULL,
    title               VARCHAR(255) NOT NULL,
    description         TEXT DEFAULT NULL,
    address             TEXT DEFAULT NULL,
    latitude            DECIMAL(10,7) DEFAULT NULL,
    longitude           DECIMAL(10,7) DEFAULT NULL,
    scheduled_date      DATE DEFAULT NULL,
    scheduled_time      TIME DEFAULT NULL,
    service_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
    platform_commission DECIMAL(10,2) NOT NULL DEFAULT 0,
    provider_payout     DECIMAL(10,2) NOT NULL DEFAULT 0,
    status              ENUM('pending','accepted','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
    completion_notes    TEXT DEFAULT NULL,
    cancellation_reason TEXT DEFAULT NULL,
    completed_at        TIMESTAMP NULL DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_sr_student (student_id),
    INDEX idx_sr_provider (provider_id),
    INDEX idx_sr_category (category_id),
    INDEX idx_sr_status (status),
    CONSTRAINT fk_sr_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE SET NULL,
    CONSTRAINT fk_sr_category FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sr_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 20. SERVICE_REVIEWS
-- ============================================================
CREATE TABLE IF NOT EXISTS service_reviews (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_request_id  INT UNSIGNED NOT NULL,
    student_id          INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED NOT NULL,
    rating              TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment             TEXT DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_srev_request (service_request_id),
    CONSTRAINT fk_srev_request FOREIGN KEY (service_request_id) REFERENCES service_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_srev_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_srev_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 20b. SERVICE_REQUEST_DECLINES (provider declines on open requests)
-- ============================================================
CREATE TABLE IF NOT EXISTS service_request_declines (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_request_id  INT UNSIGNED NOT NULL,
    provider_id         INT UNSIGNED NOT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_srd_pair (service_request_id, provider_id),
    CONSTRAINT fk_srd_request  FOREIGN KEY (service_request_id) REFERENCES service_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_srd_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 20c. PROVIDER_WALLETS (per-provider earnings balance)
-- ============================================================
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

-- ============================================================
-- 20d. PROVIDER_WITHDRAWALS (withdrawal requests history)
-- ============================================================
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

-- ============================================================
-- 21. COMMISSIONS (platform earnings from services)
-- ============================================================
CREATE TABLE IF NOT EXISTS commissions (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_request_id    INT UNSIGNED DEFAULT NULL,
    food_order_id         INT UNSIGNED DEFAULT NULL,
    food_subscription_id  INT UNSIGNED DEFAULT NULL,
    source                ENUM('service','food_order','food_subscription') NOT NULL DEFAULT 'service',
    provider_id           INT UNSIGNED NOT NULL,
    service_amount        DECIMAL(10,2) NOT NULL,
    commission_rate       DECIMAL(5,2) NOT NULL,
    commission_amount     DECIMAL(10,2) NOT NULL,
    status                ENUM('pending','deducted','paid','refunded') NOT NULL DEFAULT 'pending',
    paid_at               TIMESTAMP NULL DEFAULT NULL,
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_comm_request (service_request_id),
    UNIQUE KEY uk_comm_food_order (food_order_id),
    UNIQUE KEY uk_comm_food_subscription (food_subscription_id),
    INDEX idx_comm_provider (provider_id),
    INDEX idx_comm_status (status),
    INDEX idx_comm_source (source),
    CONSTRAINT fk_comm_request FOREIGN KEY (service_request_id) REFERENCES service_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_comm_food_order FOREIGN KEY (food_order_id) REFERENCES food_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_comm_food_subscription FOREIGN KEY (food_subscription_id) REFERENCES food_subscriptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_comm_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 22. REVIEWS (property reviews)
-- ============================================================
CREATE TABLE IF NOT EXISTS reviews (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id     INT UNSIGNED NOT NULL,
    booking_id      INT UNSIGNED DEFAULT NULL,
    student_id      INT UNSIGNED NOT NULL,
    rating          TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment         TEXT DEFAULT NULL,
    owner_reply     TEXT DEFAULT NULL,
    replied_at      TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_rev_property (property_id),
    INDEX idx_rev_student (student_id),
    CONSTRAINT fk_rev_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_rev_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 23. SUBSCRIPTIONS (payments table)
-- ============================================================
CREATE TABLE IF NOT EXISTS payments (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL,
    subscription_id     INT UNSIGNED DEFAULT NULL,
    booking_id          INT UNSIGNED DEFAULT NULL,
    food_order_id       INT UNSIGNED DEFAULT NULL,
    food_subscription_id INT UNSIGNED DEFAULT NULL,
    payment_order_id    INT UNSIGNED DEFAULT NULL,
    amount              DECIMAL(10,2) NOT NULL,
    payment_method      VARCHAR(50) DEFAULT NULL,
    payment_gateway     VARCHAR(50) DEFAULT NULL,
    transaction_id      VARCHAR(255) DEFAULT NULL,
    status              ENUM('pending','completed','failed','refunded') NOT NULL DEFAULT 'pending',
    description         VARCHAR(255) DEFAULT NULL,
    metadata            JSON DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_pay_user (user_id),
    INDEX idx_pay_status (status),
    INDEX idx_pay_booking (booking_id),
    INDEX idx_pay_food_order (food_order_id),
    INDEX idx_pay_food_sub (food_subscription_id),
    INDEX idx_pay_txn (transaction_id),
    CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pay_subscription FOREIGN KEY (subscription_id) REFERENCES owner_subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 23b. PAYMENT_ORDERS (server-side verified payment lifecycle)
-- CREATED -> PAID/VERIFIED (via signed gateway webhook). Wallet credits and
-- entity confirmations happen only after the 'paid' transition. Client-submitted
-- transaction ids are never treated as proof of payment.
CREATE TABLE IF NOT EXISTS payment_orders (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id            INT UNSIGNED NOT NULL,
    kind               ENUM('booking','subscription','food_order','food_subscription') NOT NULL,
    ref_id             INT UNSIGNED NOT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    currency           CHAR(3) NOT NULL DEFAULT 'INR',
    gateway            ENUM('razorpay','manual') NOT NULL,
    gateway_order_id   VARCHAR(64) DEFAULT NULL,
    gateway_payment_id VARCHAR(64) DEFAULT NULL,
    status             ENUM('created','paid','failed','expired','refunded') NOT NULL DEFAULT 'created',
    receipt            VARCHAR(64) NOT NULL,
    event_type         VARCHAR(64) DEFAULT NULL,
    paid_at            TIMESTAMP NULL DEFAULT NULL,
    refunded_at        TIMESTAMP NULL DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_po_receipt (receipt),
    UNIQUE KEY uk_po_gateway_order (gateway_order_id),
    UNIQUE KEY uk_po_gateway_payment (gateway_payment_id),
    INDEX idx_po_user (user_id),
    INDEX idx_po_ref (kind, ref_id, status),
    CONSTRAINT fk_po_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 23c. PAYMENT_REFUNDS (gateway refund events)
-- One row per gateway refund id (uk_pr_gateway_refund). A refunded payment is a
-- first-class terminal state: payment_orders.status = 'refunded' (+ refunded_at).
-- Wallet/commission reversals for the refunded entity are recorded here and in
-- wallet_transactions.
CREATE TABLE IF NOT EXISTS payment_refunds (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_order_id   INT UNSIGNED DEFAULT NULL,
    payment_id         INT UNSIGNED DEFAULT NULL,
    user_id            INT UNSIGNED NOT NULL,
    kind               ENUM('booking','subscription','food_order','food_subscription') DEFAULT NULL,
    ref_id             INT UNSIGNED DEFAULT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    currency           CHAR(3) NOT NULL DEFAULT 'INR',
    gateway_payment_id VARCHAR(64) NOT NULL,
    gateway_refund_id  VARCHAR(64) NOT NULL,
    status             ENUM('refunded') NOT NULL DEFAULT 'refunded',
    metadata           JSON DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_pr_gateway_refund (gateway_refund_id),
    INDEX idx_pr_po (payment_order_id),
    INDEX idx_pr_payment (payment_id),
    CONSTRAINT fk_pr_po FOREIGN KEY (payment_order_id) REFERENCES payment_orders(id) ON DELETE SET NULL,
    CONSTRAINT fk_pr_pay FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 23d. WALLET_TRANSACTIONS (per-provider append-only financial audit ledger)
-- Every wallet movement (service/food payout credit, refund debit, withdrawal
-- hold/release) MUST append a row here so the full history is verifiable.
-- uk_wt_credit (source, source_id, kind) is a DB-level idempotency guard:
-- a replayed completion / capture / refund can never mutate a wallet twice for
-- the same entity. uk_wt_gateway_refund ties each refund debit to the gateway
-- refund event that caused it.
CREATE TABLE IF NOT EXISTS wallet_transactions (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id        INT UNSIGNED NOT NULL,
    kind               ENUM('credit','debit','hold','release') NOT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    balance_after      DECIMAL(10,2) NOT NULL,
    source             ENUM('service','food_order','food_subscription','refund','withdrawal') NOT NULL,
    source_id          INT UNSIGNED NOT NULL,
    payment_order_id   INT UNSIGNED DEFAULT NULL,
    withdrawal_id      INT UNSIGNED DEFAULT NULL,
    commission_id      INT UNSIGNED DEFAULT NULL,
    gateway_payment_id VARCHAR(64) DEFAULT NULL,
    gateway_refund_id  VARCHAR(64) DEFAULT NULL,
    description        VARCHAR(255) DEFAULT NULL,
    metadata           JSON DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_wt_credit (source, source_id, kind),
    UNIQUE KEY uk_wt_gateway_refund (gateway_refund_id),
    INDEX idx_wt_provider (provider_id, created_at),
    CONSTRAINT fk_wt_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 24. NOTIFICATIONS
-- ============================================================
CREATE TABLE IF NOT EXISTS notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    title       VARCHAR(255) NOT NULL,
    message     TEXT NOT NULL,
    type        VARCHAR(50) DEFAULT 'general',
    data        JSON DEFAULT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_notif_user (user_id),
    INDEX idx_notif_read (is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 25. CONVERSATIONS
-- ============================================================
CREATE TABLE IF NOT EXISTS conversations (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id       INT UNSIGNED NOT NULL,
    receiver_id     INT UNSIGNED NOT NULL,
    property_id     INT UNSIGNED DEFAULT NULL,
    last_message    TEXT DEFAULT NULL,
    last_message_at TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_conv_sender (sender_id),
    INDEX idx_conv_receiver (receiver_id),
    CONSTRAINT fk_conv_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_conv_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 26. MESSAGES
-- ============================================================
CREATE TABLE IF NOT EXISTS messages (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender_id       INT UNSIGNED NOT NULL,
    message         TEXT NOT NULL,
    is_read         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_msg_conversation (conversation_id),
    CONSTRAINT fk_msg_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 27. NEARBY_LOCATIONS (stations, hospitals, etc.)
-- ============================================================
CREATE TABLE IF NOT EXISTS nearby_locations (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id     INT UNSIGNED NOT NULL,
    location_type   ENUM('railway_station','metro_station','police_station','hospital','college','university','post_office') NOT NULL,
    name            VARCHAR(255) NOT NULL,
    distance_km     DECIMAL(5,2) DEFAULT NULL,
    latitude        DECIMAL(10,7) DEFAULT NULL,
    longitude       DECIMAL(10,7) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_nl_property (property_id),
    INDEX idx_nl_type (location_type),
    CONSTRAINT fk_nl_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 28. EMERGENCY_CONTACTS
-- ============================================================
CREATE TABLE IF NOT EXISTS emergency_contacts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(150) NOT NULL,
    phone       VARCHAR(20) NOT NULL,
    relationship VARCHAR(50) DEFAULT NULL,
    is_primary  TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_ec_user (user_id),
    CONSTRAINT fk_ec_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 29. EMERGENCY_ALERTS
-- ============================================================
CREATE TABLE IF NOT EXISTS emergency_alerts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    latitude        DECIMAL(10,7) NOT NULL,
    longitude       DECIMAL(10,7) NOT NULL,
    message         TEXT DEFAULT NULL,
    alert_type      ENUM('sos','fire','medical','theft','other') NOT NULL DEFAULT 'sos',
    status          ENUM('sent','acknowledged','resolved') NOT NULL DEFAULT 'sent',
    sent_to         JSON DEFAULT NULL,
    resolved_at     TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_ea_user (user_id),
    INDEX idx_ea_status (status),
    CONSTRAINT fk_ea_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 30. COMPLAINTS
-- ============================================================
CREATE TABLE IF NOT EXISTS complaints (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    target_type     ENUM('property','booking','service','user','other') NOT NULL,
    target_id       INT UNSIGNED DEFAULT NULL,
    subject         VARCHAR(255) NOT NULL,
    description     TEXT NOT NULL,
    status          ENUM('open','in_review','resolved','closed') NOT NULL DEFAULT 'open',
    admin_remarks   TEXT DEFAULT NULL,
    resolved_by     INT UNSIGNED DEFAULT NULL,
    resolved_at     TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_cplt_user (user_id),
    INDEX idx_cplt_status (status),
    CONSTRAINT fk_cplt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_cplt_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 31. VERIFICATION_DOCUMENTS (generic for all user types)
-- ============================================================
CREATE TABLE IF NOT EXISTS verification_documents (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    doc_type        ENUM('government_id','police_verification','ownership_proof','certificate','other') NOT NULL,
    doc_name        VARCHAR(150) DEFAULT NULL,
    file_path       VARCHAR(500) NOT NULL,
    status          ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_remarks   TEXT DEFAULT NULL,
    reviewed_by     INT UNSIGNED DEFAULT NULL,
    reviewed_at     TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_vd_user (user_id),
    INDEX idx_vd_status (status),
    CONSTRAINT fk_vd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_vd_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 32. ADMIN_LOGS (audit trail)
-- ============================================================
CREATE TABLE IF NOT EXISTS admin_logs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id    INT UNSIGNED DEFAULT NULL,
    action      VARCHAR(150) NOT NULL,
    target_type VARCHAR(100) DEFAULT NULL,
    target_id   INT UNSIGNED DEFAULT NULL,
    details     JSON DEFAULT NULL,
    ip_address  VARCHAR(45) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_al_admin (admin_id),
    INDEX idx_al_action (action),
    CONSTRAINT fk_al_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 33. PLATFORM_SETTINGS
-- ============================================================
CREATE TABLE IF NOT EXISTS platform_settings (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key     VARCHAR(100) NOT NULL,
    setting_value   TEXT DEFAULT NULL,
    setting_type    ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
    description     TEXT DEFAULT NULL,
    updated_by      INT UNSIGNED DEFAULT NULL,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_ps_key (setting_key),
    CONSTRAINT fk_ps_admin FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ============================================================
-- SEED DATA
-- ============================================================

-- NOTE: No default admin account is seeded here. Production must create
-- its own admin (see docs/DEPLOYMENT_GUIDE.md). Dev/test builds that need
-- the well-known admin@stayrent.com / Admin@123 account load it from
-- database/seeds/dev_baseline.sql instead.

-- Property Types
INSERT INTO property_types (name, slug, icon) VALUES
('Apartment', 'apartment', 'apartment'),
('House', 'house', 'home'),
('Villa', 'villa', 'villa'),
('PG', 'pg', 'bed'),
('Hostel', 'hostel', 'hotel'),
('Flat', 'flat', 'domain'),
('Studio', 'studio', 'weekend')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Room Types
INSERT INTO room_types (name, slug) VALUES
('Single Room', 'single_room'),
('Shared Room', 'shared_room'),
('1 RK', '1_rk'),
('1 BHK', '1_bhk'),
('2 BHK', '2_bhk'),
('3 BHK', '3_bhk'),
('4 BHK', '4_bhk'),
('PG', 'pg'),
('Hostel', 'hostel'),
('Flat', 'flat'),
('House', 'house')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Amenities
INSERT INTO amenities (name, icon, category) VALUES
('WiFi', 'wifi', 'utilities'),
('AC', 'ac_unit', 'comfort'),
('Furnished', 'chair', 'comfort'),
('Parking', 'local_parking', 'facilities'),
('Gym', 'fitness_center', 'facilities'),
('Swimming Pool', 'pool', 'facilities'),
('Security', 'security', 'safety'),
('CCTV', 'videocam', 'safety'),
('Power Backup', 'power', 'utilities'),
('Water Supply', 'water_drop', 'utilities'),
('Gas Pipeline', 'local_gas_station', 'utilities'),
('Lift', 'elevator', 'facilities'),
('Garden', 'park', 'facilities'),
('Play Area', 'sports_soccer', 'facilities'),
('Housekeeping', 'cleaning_services', 'services'),
('Laundry', 'local_laundry_service', 'services'),
('Mess', 'restaurant', 'services'),
('RO Water', 'water', 'utilities'),
('Fire Safety', 'fire_extinguisher', 'safety'),
('Lockers', 'lock', 'facilities')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Service Categories (premium 8-service catalog)
-- Commission rates are explicit per provider type: 5% for general services,
-- 10% for food providers (Home Cook / Home Kitchen).
INSERT INTO service_categories (name, slug, description, icon, commission_rate) VALUES
('Water Supplier', 'water-supplier', 'Home drinking water supply', 'fa-tint', 5.00),
('Electrician', 'electrician', 'Electrical repairs, wiring, installations', 'bolt', 5.00),
('Plumber', 'plumber', 'Pipe repair, leakage fixing, installations', 'plumbing', 5.00),
('House Cleaning', 'house-cleaning', 'Home cleaning, deep cleaning, sofa cleaning', 'cleaning_services', 5.00),
('Carpenter', 'carpenter', 'Furniture repair, woodwork, installations', 'carpenter', 5.00),
('AC Repair', 'ac-repair', 'AC installation, servicing, gas refilling', 'ac_unit', 5.00),
('TV Repair', 'tv-repair', 'TV, display, set-top box and audio repairs', 'live_tv', 5.00),
('Home Cook', 'home-cook', 'Daily tiffin, home-cooked meals and meal plans', 'restaurant', 10.00),
('Home Kitchen', 'home-kitchen', 'Home kitchens cooking fresh, daily meals and meal plans', 'fa-kitchen-set', 10.00)
ON DUPLICATE KEY UPDATE name = VALUES(name), commission_rate = VALUES(commission_rate);

-- Subscription Plans
INSERT INTO subscription_plans (name, slug, description, price, duration_days, max_properties, features) VALUES
('Free', 'free', 'Basic listing for new owners', 0.00, 30, 2, '["2 property listings", "Basic analytics", "Standard support"]'),
('Basic', 'basic', 'For individual property owners', 499.00, 30, 5, '["5 property listings", "Analytics dashboard", "Priority support", "Featured badge"]'),
('Premium', 'premium', 'For professional property owners', 999.00, 30, 20, '["20 property listings", "Advanced analytics", "Priority support", "Featured listings", "Top search ranking"]'),
('Enterprise', 'enterprise', 'For property managers and builders', 2999.00, 30, 100, '["100 property listings", "Full analytics suite", "Dedicated support", "Featured listings", "Top ranking", "Custom branding"]')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Platform Settings
INSERT INTO platform_settings (setting_key, setting_value, setting_type, description) VALUES
('platform_name', 'StayRent', 'string', 'Platform display name'),
('platform_email', 'support@stayrent.com', 'string', 'Support email'),
('platform_phone', '+91-9999999999', 'string', 'Support phone'),
('platform_commission_rate', '5', 'int', 'Default service commission percentage (5%), food providers are 10%'),
('min_booking_days', '1', 'int', 'Minimum booking duration in days'),
('max_property_images', '3', 'int', 'Max images per property'),
('emergency_police_number', '100', 'string', 'Police emergency number'),
('emergency_ambulance_number', '108', 'string', 'Ambulance emergency number'),
('emergency_fire_number', '101', 'string', 'Fire emergency number'),
('social_facebook_url', NULL, 'string', 'Facebook page URL'),
('social_instagram_url', NULL, 'string', 'Instagram profile URL'),
('social_youtube_url', NULL, 'string', 'YouTube channel URL'),
('social_linkedin_url', NULL, 'string', 'LinkedIn company/profile URL'),
('social_twitter_url', NULL, 'string', 'Twitter/X profile URL')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ============================================================
-- PERFORMANCE INDEXES (Phase 25)
-- ============================================================

-- Composite index for star breakdown queries (property_id + rating)
ALTER TABLE reviews ADD INDEX idx_rev_property_rating (property_id, rating) USING BTREE;

-- Composite index for conversation lookups (both directions)
ALTER TABLE conversations ADD INDEX idx_conv_users (sender_id, receiver_id) USING BTREE;

-- Composite index for unread message counts
ALTER TABLE messages ADD INDEX idx_msg_conv_read (conversation_id, is_read) USING BTREE;

-- Composite index for unread notification counts (replaces idx_notif_user + idx_notif_read)
ALTER TABLE notifications ADD INDEX idx_notif_user_read (user_id, is_read) USING BTREE;

-- FULLTEXT index for property search
ALTER TABLE properties ADD FULLTEXT INDEX ft_prop_search (title, address, city);

-- Composite index for booking overlap checks
ALTER TABLE bookings ADD INDEX idx_bk_prop_status (property_id, status) USING BTREE;

SET FOREIGN_KEY_CHECKS = 1;

-- 32. CONTACT MESSAGES (public contact form)
CREATE TABLE IF NOT EXISTS contact_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(190) NOT NULL,
    phone       VARCHAR(30)  DEFAULT NULL,
    subject     VARCHAR(255) NOT NULL,
    message     TEXT NOT NULL,
    status      ENUM('unread','read','replied','archived') NOT NULL DEFAULT 'unread',
    admin_reply TEXT NULL,
    replied_at  TIMESTAMP NULL DEFAULT NULL,
    read_at     TIMESTAMP NULL DEFAULT NULL,
    updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    ip_address  VARCHAR(45)  DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_created (created_at),
    INDEX idx_cm_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 33. NEWSLETTER SUBSCRIBERS
CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(190) NOT NULL,
    ip_address  VARCHAR(45)  DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nl_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 34. PHONE VERIFICATIONS (registration OTP flow)
CREATE TABLE IF NOT EXISTS phone_verifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone       VARCHAR(20) NOT NULL,
    ip_address  VARCHAR(45)  DEFAULT NULL,
    device_info VARCHAR(255) DEFAULT NULL,
    otp_hash    VARCHAR(255) NOT NULL,
    attempts    INT NOT NULL DEFAULT 0,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    expires_at  TIMESTAMP NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pv_phone (phone),
    INDEX idx_pv_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 35. OTP SENDS (per-phone daily send cap)
CREATE TABLE IF NOT EXISTS otp_sends (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone      VARCHAR(20) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    sent_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_os_phone_sent (phone, sent_at),
    INDEX idx_os_ip_sent (ip_address, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 38. FOOD SERVICE MODULE
-- ============================================================

-- 38.1 PROVIDER_FOOD_SETTINGS (food config per provider)
CREATE TABLE IF NOT EXISTS provider_food_settings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id         INT UNSIGNED NOT NULL,
    food_type           ENUM('home_cook','home_kitchen','restaurant','hotel','mess') NOT NULL DEFAULT 'home_cook',
    meal_preference     ENUM('veg','non_veg','both') NOT NULL DEFAULT 'both',
    package_types       SET('weekly','monthly') NOT NULL DEFAULT 'weekly,monthly',
    delivery_radius_km  DECIMAL(5,1) NOT NULL DEFAULT 10.0,
    cover_photo         VARCHAR(500) DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_pfs_provider (provider_id),
    INDEX idx_pfs_type (food_type),
    INDEX idx_pfs_pref (meal_preference),
    CONSTRAINT fk_pfs_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 38.2 MEAL_PLANS (multiple meal plans per provider)
CREATE TABLE IF NOT EXISTS meal_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id     INT UNSIGNED NOT NULL,
    plan_name       VARCHAR(100) NOT NULL,
    description     TEXT DEFAULT NULL,
    price           DECIMAL(10,2) NOT NULL DEFAULT 0,
    duration        ENUM('weekly','monthly') NOT NULL DEFAULT 'monthly',
    included_meals  SET('breakfast','lunch','dinner','four_meals') DEFAULT NULL,
    delivery_time   TIME DEFAULT NULL,
    available_days  SET('mon','tue','wed','thu','fri','sat','sun') DEFAULT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_mp_provider (provider_id),
    INDEX idx_mp_duration (duration),
    CONSTRAINT fk_mp_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 38.3 WEEKLY_MENU (Mon-Sun x Breakfast/Lunch/Dinner/Four Meals)
CREATE TABLE IF NOT EXISTS weekly_menu (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    day         ENUM('mon','tue','wed','thu','fri','sat','sun') NOT NULL,
    meal        ENUM('breakfast','lunch','dinner','four_meals') NOT NULL,
    item_name   VARCHAR(200) NOT NULL,
    description VARCHAR(500) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_wm_cell (provider_id, day, meal),
    INDEX idx_wm_provider (provider_id),
    CONSTRAINT fk_wm_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 38.4 FOOD_MEDIA (menu PDFs, menu images, food photos)
CREATE TABLE IF NOT EXISTS food_media (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    media_type  ENUM('menu_pdf','menu_image','food_photo') NOT NULL,
    file_path   VARCHAR(500) NOT NULL,
    caption     VARCHAR(200) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_fm_provider (provider_id),
    INDEX idx_fm_type (media_type),
    CONSTRAINT fk_fm_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 38.5 FOOD_SUBSCRIPTIONS (customer subscribes to a meal plan)
CREATE TABLE IF NOT EXISTS food_subscriptions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id   INT UNSIGNED NOT NULL,
    provider_id  INT UNSIGNED NOT NULL,
    plan_id      INT UNSIGNED NOT NULL,
    status       ENUM('active','paused','cancelled','expired','completed') NOT NULL DEFAULT 'active',
    start_date   DATE NOT NULL,
    end_date     DATE NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    address      TEXT DEFAULT NULL,
    payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',
    paid_at      TIMESTAMP NULL DEFAULT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_fsub_student (student_id),
    INDEX idx_fsub_provider (provider_id),
    INDEX idx_fsub_status (status),
    INDEX idx_fsub_payment (payment_status),
    CONSTRAINT fk_fsub_student  FOREIGN KEY (student_id)  REFERENCES users(id)             ON DELETE CASCADE,
    CONSTRAINT fk_fsub_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    CONSTRAINT fk_fsub_plan     FOREIGN KEY (plan_id)     REFERENCES meal_plans(id)        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 38.6 FOOD_ORDERS (customer one-time direct meal orders)
CREATE TABLE IF NOT EXISTS food_orders (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id     INT UNSIGNED NOT NULL,
    provider_id    INT UNSIGNED NOT NULL,
    plan_id        INT UNSIGNED DEFAULT NULL,
    meal           ENUM('breakfast','lunch','dinner','four_meals') NOT NULL,
    item_name      VARCHAR(200) DEFAULT NULL,
    quantity       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME DEFAULT NULL,
    amount         DECIMAL(10,2) NOT NULL DEFAULT 0,
    status         ENUM('pending','accepted','completed','cancelled') NOT NULL DEFAULT 'pending',
    address        TEXT DEFAULT NULL,
    payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',
    paid_at        TIMESTAMP NULL DEFAULT NULL,
    completed_at   TIMESTAMP NULL DEFAULT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_ford_student (student_id),
    INDEX idx_ford_provider (provider_id),
    INDEX idx_ford_status (status),
    INDEX idx_ford_payment (payment_status),
    CONSTRAINT fk_ford_student  FOREIGN KEY (student_id)  REFERENCES users(id)             ON DELETE CASCADE,
    CONSTRAINT fk_ford_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    CONSTRAINT fk_ford_plan     FOREIGN KEY (plan_id)     REFERENCES meal_plans(id)        ON DELETE SET NULL
) ENGINE=InnoDB;
