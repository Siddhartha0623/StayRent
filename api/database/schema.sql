-- StayRent Database Schema
-- MySQL 8.0+

CREATE DATABASE IF NOT EXISTS stayrent CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stayrent;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    role ENUM('student', 'owner', 'service_provider', 'admin') NOT NULL DEFAULT 'student',
    status ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    profile_photo VARCHAR(255) DEFAULT NULL,
    bio TEXT DEFAULT NULL,
    gender ENUM('male', 'female', 'other') DEFAULT NULL,
    college_name VARCHAR(255) DEFAULT NULL,
    occupation VARCHAR(255) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    state VARCHAR(100) DEFAULT NULL,
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    email_verified_at DATETIME DEFAULT NULL,
    verification_token VARCHAR(255) DEFAULT NULL,
    password_reset_token VARCHAR(255) DEFAULT NULL,
    password_reset_expires DATETIME DEFAULT NULL,
    last_login_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- JWT Tokens table
CREATE TABLE IF NOT EXISTS jwt_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_token (user_id),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB;

-- Owner verification table
CREATE TABLE IF NOT EXISTS owner_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    aadhaar_number VARCHAR(12) DEFAULT NULL,
    pan_number VARCHAR(10) DEFAULT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    rejection_reason TEXT DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Subscription plans table
CREATE TABLE IF NOT EXISTS subscription_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    display_name VARCHAR(100) NOT NULL,
    price DECIMAL(10, 2) NOT NULL DEFAULT 0,
    duration_days INT NOT NULL DEFAULT 30,
    property_limit INT NOT NULL DEFAULT 1,
    features JSON DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- Subscriptions table
CREATE TABLE IF NOT EXISTS subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    plan_name VARCHAR(50) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL DEFAULT 0,
    payment_method VARCHAR(50) DEFAULT NULL,
    transaction_id VARCHAR(255) DEFAULT NULL,
    status ENUM('active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    property_limit INT NOT NULL DEFAULT -1,
    cancelled_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Amenities table
CREATE TABLE IF NOT EXISTS amenities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    icon VARCHAR(100) DEFAULT NULL,
    category VARCHAR(50) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- Properties table
CREATE TABLE IF NOT EXISTS properties (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    rent_price DECIMAL(10, 2) NOT NULL,
    security_deposit DECIMAL(10, 2) DEFAULT 0,
    room_type ENUM('single', 'double', 'triple', 'shared', 'studio', '1bhk', '2bhk', '3bhk') NOT NULL,
    property_type ENUM('pg', 'hostel', 'apartment', 'house', 'room', 'flat') NOT NULL,
    furnishing ENUM('unfurnished', 'semi_furnished', 'fully_furnished') DEFAULT 'unfurnished',
    address TEXT NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    pincode VARCHAR(10) DEFAULT NULL,
    latitude DECIMAL(10, 8) DEFAULT 0,
    longitude DECIMAL(11, 8) DEFAULT 0,
    area_sqft INT DEFAULT 0,
    gender_preference ENUM('male', 'female', 'any') DEFAULT 'any',
    available_from DATE DEFAULT NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    total_beds INT DEFAULT 1,
    total_rooms INT DEFAULT 1,
    bathrooms INT DEFAULT 1,
    floor_number INT DEFAULT 0,
    total_floors INT DEFAULT 1,
    parking ENUM('yes', 'no', 'paid') DEFAULT 'no',
    food_included TINYINT(1) DEFAULT 0,
    total_views INT DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_owner (owner_id),
    INDEX idx_status (status),
    INDEX idx_city (city),
    INDEX idx_price (rent_price),
    INDEX idx_room_type (room_type),
    INDEX idx_property_type (property_type),
    INDEX idx_location (latitude, longitude)
) ENGINE=InnoDB;

-- Property images table
CREATE TABLE IF NOT EXISTS property_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    property_id INT NOT NULL,
    image_url VARCHAR(255) NOT NULL,
    caption VARCHAR(255) DEFAULT NULL,
    is_primary TINYINT(1) DEFAULT 0,
    sort_order INT DEFAULT 0,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    INDEX idx_property (property_id)
) ENGINE=InnoDB;

-- Property amenities junction table
CREATE TABLE IF NOT EXISTS property_amenities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    property_id INT NOT NULL,
    amenity_id INT NOT NULL,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    FOREIGN KEY (amenity_id) REFERENCES amenities(id) ON DELETE CASCADE,
    UNIQUE KEY unique_property_amenity (property_id, amenity_id)
) ENGINE=InnoDB;

-- Bookings table
CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    property_id INT NOT NULL,
    owner_id INT NOT NULL,
    check_in_date DATE NOT NULL,
    check_out_date DATE DEFAULT NULL,
    monthly_rent DECIMAL(10, 2) NOT NULL,
    message TEXT DEFAULT NULL,
    status ENUM('pending', 'accepted', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_property (property_id),
    INDEX idx_owner (owner_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Reviews table
CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    property_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT DEFAULT NULL,
    cleanliness_rating INT DEFAULT NULL,
    location_rating INT DEFAULT NULL,
    value_rating INT DEFAULT NULL,
    safety_rating INT DEFAULT NULL,
    owner_reply TEXT DEFAULT NULL,
    replied_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    INDEX idx_property (property_id),
    INDEX idx_user (user_id),
    INDEX idx_rating (rating)
) ENGINE=InnoDB;

-- Favorites table
CREATE TABLE IF NOT EXISTS favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    property_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    UNIQUE KEY unique_favorite (user_id, property_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- Conversations table
CREATE TABLE IF NOT EXISTS conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user1_id INT NOT NULL,
    user2_id INT NOT NULL,
    property_id INT DEFAULT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user1_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (user2_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_users (user1_id, user2_id)
) ENGINE=InnoDB;

-- Messages table
CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    content TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_conversation (conversation_id),
    INDEX idx_sender (sender_id),
    INDEX idx_receiver (receiver_id)
) ENGINE=InnoDB;

-- Service categories table
CREATE TABLE IF NOT EXISTS service_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT DEFAULT NULL,
    icon VARCHAR(100) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB;

-- Service providers table
CREATE TABLE IF NOT EXISTS service_providers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category_id INT NOT NULL,
    specialty VARCHAR(255) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    experience_years INT DEFAULT 0,
    hourly_rate DECIMAL(10, 2) DEFAULT NULL,
    service_area VARCHAR(255) DEFAULT NULL,
    rating DECIMAL(3, 1) DEFAULT 0,
    total_reviews INT DEFAULT 0,
    total_completed INT DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_category (category_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Service requests table
CREATE TABLE IF NOT EXISTS service_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    provider_id INT NOT NULL,
    category_id INT NOT NULL,
    service_date DATE NOT NULL,
    service_time TIME DEFAULT NULL,
    address TEXT NOT NULL,
    description TEXT DEFAULT NULL,
    estimated_cost DECIMAL(10, 2) DEFAULT NULL,
    actual_cost DECIMAL(10, 2) DEFAULT NULL,
    status ENUM('pending', 'accepted', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    completed_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_provider (provider_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Service reviews table
CREATE TABLE IF NOT EXISTS service_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    provider_id INT NOT NULL,
    service_request_id INT DEFAULT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    FOREIGN KEY (service_request_id) REFERENCES service_requests(id) ON DELETE SET NULL,
    INDEX idx_provider (provider_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- Service commissions table
CREATE TABLE IF NOT EXISTS service_commissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    provider_id INT NOT NULL,
    actual_cost DECIMAL(10, 2) NOT NULL,
    commission_rate DECIMAL(5, 2) NOT NULL,
    commission_amount DECIMAL(10, 2) NOT NULL,
    provider_earning DECIMAL(10, 2) NOT NULL,
    status ENUM('pending', 'paid') DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (request_id) REFERENCES service_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE,
    INDEX idx_provider (provider_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Nearby locations table
CREATE TABLE IF NOT EXISTS nearby_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    property_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    type ENUM('college', 'hospital', 'market', 'bus_stop', 'metro', 'restaurant', 'atm', 'park', 'gym', 'other') NOT NULL,
    distance_km DECIMAL(5, 2) NOT NULL,
    address TEXT DEFAULT NULL,
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    INDEX idx_property (property_id),
    INDEX idx_type (type)
) ENGINE=InnoDB;

-- Emergency contacts table
CREATE TABLE IF NOT EXISTS emergency_contacts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(255) DEFAULT NULL,
    relationship VARCHAR(50) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- Emergency alerts table
CREATE TABLE IF NOT EXISTS emergency_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    alert_type ENUM('general', 'medical', 'fire', 'police', 'safety') NOT NULL DEFAULT 'general',
    latitude DECIMAL(10, 8) NOT NULL,
    longitude DECIMAL(11, 8) NOT NULL,
    message TEXT DEFAULT NULL,
    status ENUM('active', 'resolved', 'cancelled') NOT NULL DEFAULT 'active',
    resolved_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Admin logs table
CREATE TABLE IF NOT EXISTS admin_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_admin (admin_id),
    INDEX idx_action (action),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Seed data: Default admin user
INSERT INTO users (name, email, password, phone, role, status, email_verified_at, created_at, updated_at)
VALUES ('Admin', 'admin@stayrent.com', '$2y$12$LJ3m4ris4h8SbRGSrl7ONOx0Vf2YJXNv3XfS2ZJQfK6Y9K5kO8k2e', '9999999999', 'admin', 'active', NOW(), NOW(), NOW())
ON DUPLICATE KEY UPDATE id=id;

-- Seed data: Service categories
INSERT INTO service_categories (name, description, icon, is_active, created_at) VALUES
('Plumbing', 'Pipe repair, installation, leak fixes', 'plumbing', 1, NOW()),
('Electrical', 'Wiring, fixtures, electrical repairs', 'electrical', 1, NOW()),
('Carpentry', 'Furniture repair, woodwork, fixtures', 'carpentry', 1, NOW()),
('Cleaning', 'House cleaning, deep cleaning, sanitization', 'cleaning', 1, NOW()),
('Painting', 'Interior, exterior painting, wall art', 'painting', 1, NOW()),
('Pest Control', 'Insect, rodent, termite treatment', 'pest_control', 1, NOW()),
('AC Repair', 'AC installation, servicing, gas refill', 'ac_repair', 1, NOW()),
('Appliance Repair', 'Washing machine, fridge, microwave repair', 'appliance', 1, NOW())
ON DUPLICATE KEY UPDATE id=id;

-- Seed data: Common amenities
INSERT INTO amenities (name, icon, category, is_active, created_at) VALUES
('WiFi', 'wifi', 'basic', 1, NOW()),
('AC', 'ac', 'comfort', 1, NOW()),
('Hot Water', 'hot_water', 'basic', 1, NOW()),
('Furnished', 'furnished', 'comfort', 1, NOW()),
('TV', 'tv', 'entertainment', 1, NOW()),
('Washing Machine', 'washing_machine', 'appliance', 1, NOW()),
('Refrigerator', 'refrigerator', 'appliance', 1, NOW()),
('Parking', 'parking', 'basic', 1, NOW()),
('Lift', 'lift', 'building', 1, NOW()),
('Power Backup', 'power_backup', 'basic', 1, NOW()),
('CCTV', 'cctv', 'security', 1, NOW()),
('Guard', 'guard', 'security', 1, NOW()),
('Gym', 'gym', 'amenity', 1, NOW()),
('Terrace', 'terrace', 'amenity', 1, NOW()),
('Kitchen', 'kitchen', 'basic', 1, NOW()),
('Mess/Food', 'food', 'basic', 1, NOW()),
('Laundry', 'laundry', 'service', 1, NOW()),
('Housekeeping', 'housekeeping', 'service', 1, NOW())
ON DUPLICATE KEY UPDATE id=id;

-- Seed data: Subscription plans
INSERT INTO subscription_plans (name, display_name, price, duration_days, property_limit, features, is_active, created_at, updated_at) VALUES
('basic', 'Basic', 0.00, 30, 1, '["List 1 property", "Basic analytics", "Email support"]', 1, NOW(), NOW()),
('standard', 'Standard', 499.00, 30, 5, '["List up to 5 properties", "Advanced analytics", "Priority support", "Featured listing"]', 1, NOW(), NOW()),
('premium', 'Premium', 1499.00, 30, -1, '["Unlimited properties", "Full analytics", "Dedicated support", "Top featured listing", "Verified badge"]', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE id=id;
-- 32. CONTACT MESSAGES (public contact form)
CREATE TABLE IF NOT EXISTS contact_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(190) NOT NULL,
    phone       VARCHAR(30)  DEFAULT NULL,
    subject     VARCHAR(255) NOT NULL,
    message     TEXT NOT NULL,
    ip_address  VARCHAR(45)  DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_created (created_at)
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
    otp_hash    VARCHAR(255) NOT NULL,
    attempts    INT NOT NULL DEFAULT 0,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    expires_at  TIMESTAMP NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pv_phone (phone),
    INDEX idx_pv_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
