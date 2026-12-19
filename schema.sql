CREATE DATABASE IF NOT EXISTS today18_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE today18_db;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id VARCHAR(50) UNIQUE NULL,
    full_name VARCHAR(120) NOT NULL,
    mobile CHAR(10) UNIQUE NOT NULL,
    email VARCHAR(150) UNIQUE NULL,
    password_hash VARCHAR(255) NULL,
    role ENUM('customer', 'vendor', 'admin') DEFAULT 'customer',
    city VARCHAR(80) NOT NULL,
    fcm_token VARCHAR(255) NULL,
    failed_attempts TINYINT DEFAULT 0,
    locked_until DATETIME NULL,
    is_blocked TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    category ENUM(
        'hotel',
        'homestay',
        'marriage_palace',
        'banquet_hall',
        'garden_lawn',
        'resort',
        'farmhouse',
        'conference_hall'
    ) NOT NULL,
    event_types VARCHAR(255) DEFAULT 'Wedding, Family Function, Product Launch',
    city VARCHAR(80) NOT NULL,
    pincode VARCHAR(10) NOT NULL DEFAULT '',
    address TEXT NOT NULL,
    cover_image_url VARCHAR(255) NULL,
    gallery_json JSON NULL,
    base_rent_normal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    base_rent_peak DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_pct INT NOT NULL DEFAULT 0,
    -- Hotel / Homestay Room Inventory
    total_rooms INT NOT NULL DEFAULT 0,
    booked_rooms INT NOT NULL DEFAULT 0,
    -- Venue Details & Facilities
    hall_area VARCHAR(120) DEFAULT '',
    capacity INT NOT NULL DEFAULT 0,
    parking VARCHAR(80) DEFAULT '',
    facilities_json JSON NULL,
    upi_id VARCHAR(100) NULL,
    referral_code VARCHAR(20) UNIQUE NOT NULL,
    referred_by INT NULL,
    free_bookings_left INT DEFAULT 3,
    free_bookings_expiry DATE NULL,
    valid_referrals_count INT DEFAULT 0,
    -- Admin Plan & Commission Controls (% or Fixed Charge)
    plan_type ENUM('free', 'paid') DEFAULT 'free',
    commission_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
    commission_value DECIMAL(10,2) NOT NULL DEFAULT 10.00,
    -- Admin Featured Column Controls (Paid + Free Override)
    is_featured TINYINT(1) DEFAULT 0,
    featured_charge_amount DECIMAL(10,2) DEFAULT 0.00,
    featured_is_free_override TINYINT(1) DEFAULT 0,
    featured_start_date DATE NULL,
    featured_end_date DATE NULL,
    is_admin_approved TINYINT(1) DEFAULT 0,
    kyc_verified TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id)
);

CREATE TABLE venue_media (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    media_type ENUM('photo', 'video') NOT NULL,
    upload_source ENUM('live_camera', 'gallery') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    is_admin_approved TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE hero_ads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    banner_title VARCHAR(150) NOT NULL,
    banner_subtitle VARCHAR(255) NULL,
    banner_image_url VARCHAR(255) NOT NULL,
    target_city VARCHAR(80) NOT NULL DEFAULT 'All',
    ad_charge_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_free_override TINYINT(1) DEFAULT 0,
    utr_number VARCHAR(100) NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    payment_verified TINYINT(1) DEFAULT 0,
    is_admin_approved TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE rate_card_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    category VARCHAR(80) NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    unit_type ENUM('per_plate', 'per_hour', 'fixed', 'per_unit') NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE venue_calendar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    event_date DATE NOT NULL,
    slot ENUM('morning', 'evening', 'full_day', 'custom') NOT NULL,
    start_time TIME NULL,
    end_time TIME NULL,
    status ENUM('available', 'tentative', 'booked') DEFAULT 'available',
    note VARCHAR(255) DEFAULT '',
    UNIQUE KEY unique_slot (venue_id, event_date, slot, start_time, end_time),
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE price_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_type ENUM('commission_percent', 'commission_flat', 'annual_subscription', 'hero_ad_charge', 'featured_listing_charge') NOT NULL,
    amount_value DECIMAL(10,2) NOT NULL,
    max_cap DECIMAL(10,2) NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE quotations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    venue_id INT NOT NULL,
    -- Hotel / Homestay Room Booking Fields
    check_in DATE NULL,
    check_out DATE NULL,
    rooms_count INT NOT NULL DEFAULT 0,
    adults INT NOT NULL DEFAULT 0,
    children INT NOT NULL DEFAULT 0,
    -- Banquet / Palace Event Booking Fields
    event_date DATE NOT NULL,
    slot ENUM('morning', 'evening', 'full_day', 'custom') NOT NULL,
    start_time TIME NULL,
    end_time TIME NULL,
    guests_count INT NOT NULL,
    selected_items_json JSON NOT NULL,
    custom_requirement TEXT NULL,
    estimated_total DECIMAL(12,2) NOT NULL,
    vendor_discount_less DECIMAL(12,2) DEFAULT 0.00,
    vendor_free_addon VARCHAR(255) NULL,
    final_approved_amount DECIMAL(12,2) NULL,
    locked_commission_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    vendor_payout DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('pending', 'approved', 'rejected', 'confirmed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE payment_ledger (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quotation_id INT NOT NULL,
    paid_by ENUM('customer', 'vendor_entry') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    utr_number VARCHAR(100) NOT NULL,
    screenshot_path VARCHAR(255) NULL,
    verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    verified_by INT NULL,
    paid_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (quotation_id) REFERENCES quotations(id)
);

CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);