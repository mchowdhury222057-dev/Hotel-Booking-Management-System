-- =====================================================================
-- AURELIA GRAND — Boutique Hotel & Residences
-- Hotel Booking Management System · Database schema + seed data
-- Target: MySQL 8+ / MariaDB 10.4+ · InnoDB · utf8mb4
--
-- Import it INTO an existing, selected database (it does not create one):
--   local : mysql -u root -e "CREATE DATABASE IF NOT EXISTS hotel_booking_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
--           mysql -u root hotel_booking_db < database/schema.sql
--   hosting: phpMyAdmin → select your database → Import → this file
-- WARNING: re-importing DROPS this application's tables and all their data.
-- Seed booking dates are relative to CURDATE() so that arrivals,
-- departures and in-house guests always exist on the import date.
-- Development credentials (DEV ONLY):
--   admin@aureliagrand.test / Admin@12345
--   rahim.front@aureliagrand.test, nadia.hk@aureliagrand.test,
--   karim.hk@aureliagrand.test / Staff@12345
--   guest@aureliagrand.test / Guest@12345
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+06:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS newsletter_subscribers, password_resets, remember_tokens, login_attempts, hotel_settings, activity_logs, housekeeping_tasks, payments, booking_services, services, booking_guests, booking_rooms, bookings, room_images, room_type_amenities, amenities, rooms, room_types, staff, users, roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. roles
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(30)  NOT NULL,
    label       VARCHAR(60)  NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. users
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id         TINYINT UNSIGNED NOT NULL,
    first_name      VARCHAR(80)  NOT NULL,
    last_name       VARCHAR(80)  NOT NULL,
    email           VARCHAR(190) NOT NULL,
    phone           VARCHAR(30)  NULL,
    password_hash   VARCHAR(255) NOT NULL,
    account_status  ENUM('active','suspended') NOT NULL DEFAULT 'active',
    last_login_at   DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id),
    KEY idx_users_name (last_name, first_name),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. staff (employment profile for users with the staff/admin role)
-- ---------------------------------------------------------------------
CREATE TABLE staff (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NOT NULL,
    employee_code  VARCHAR(20)  NOT NULL,
    department     ENUM('front_office','housekeeping','maintenance','concierge','management') NOT NULL,
    position       VARCHAR(80)  NOT NULL,
    is_supervisor  TINYINT(1)   NOT NULL DEFAULT 0,
    hire_date      DATE         NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_user (user_id),
    UNIQUE KEY uq_staff_code (employee_code),
    KEY idx_staff_department (department, is_active),
    CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. room_types
-- ---------------------------------------------------------------------
CREATE TABLE room_types (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name               VARCHAR(100) NOT NULL,
    slug               VARCHAR(120) NOT NULL,
    short_description  VARCHAR(255) NOT NULL,
    description        TEXT         NOT NULL,
    base_price         DECIMAL(10,2) NOT NULL,
    capacity_adults    TINYINT UNSIGNED NOT NULL DEFAULT 2,
    capacity_children  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    size_sqm           SMALLINT UNSIGNED NOT NULL,
    bed_type           VARCHAR(60)  NOT NULL,
    view_type          VARCHAR(60)  NULL,
    is_featured        TINYINT(1)   NOT NULL DEFAULT 0,
    sort_order         SMALLINT     NOT NULL DEFAULT 0,
    status             ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_types_slug (slug),
    UNIQUE KEY uq_room_types_name (name),
    KEY idx_room_types_status (status, sort_order),
    CONSTRAINT chk_room_types_price CHECK (base_price >= 0),
    CONSTRAINT chk_room_types_capacity CHECK (capacity_adults >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. rooms (physical inventory)
-- ---------------------------------------------------------------------
CREATE TABLE rooms (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_number          VARCHAR(10)  NOT NULL,
    room_type_id         INT UNSIGNED NOT NULL,
    floor                TINYINT      NOT NULL,
    operational_status   ENUM('available','occupied','reserved','maintenance','out_of_service') NOT NULL DEFAULT 'available',
    housekeeping_status  ENUM('clean','dirty','in_progress','inspected') NOT NULL DEFAULT 'clean',
    notes                VARCHAR(255) NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rooms_number (room_number),
    KEY idx_rooms_type_status (room_type_id, operational_status),
    KEY idx_rooms_housekeeping (housekeeping_status),
    CONSTRAINT fk_rooms_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. amenities  ·  7. room_type_amenities  ·  8. room_images
-- ---------------------------------------------------------------------
CREATE TABLE amenities (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(80)  NOT NULL,
    slug        VARCHAR(80)  NOT NULL,
    icon        VARCHAR(40)  NOT NULL DEFAULT 'sparkles',
    category    VARCHAR(40)  NOT NULL DEFAULT 'room',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_amenities_name (name),
    UNIQUE KEY uq_amenities_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_type_amenities (
    room_type_id  INT UNSIGNED NOT NULL,
    amenity_id    INT UNSIGNED NOT NULL,
    PRIMARY KEY (room_type_id, amenity_id),
    KEY idx_rta_amenity (amenity_id),
    CONSTRAINT fk_rta_type    FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_rta_amenity FOREIGN KEY (amenity_id)   REFERENCES amenities (id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_images (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_type_id  INT UNSIGNED NOT NULL,
    file_path     VARCHAR(255) NOT NULL,
    alt_text      VARCHAR(255) NOT NULL DEFAULT '',
    is_primary    TINYINT(1)   NOT NULL DEFAULT 0,
    sort_order    SMALLINT     NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_room_images_type (room_type_id, is_primary, sort_order),
    CONSTRAINT fk_room_images_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. bookings
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_reference    VARCHAR(20)  NOT NULL,
    user_id              INT UNSIGNED NOT NULL,
    assigned_staff_id    INT UNSIGNED NULL,
    check_in             DATE         NOT NULL,
    check_out            DATE         NOT NULL,
    adults               TINYINT UNSIGNED NOT NULL DEFAULT 1,
    children             TINYINT UNSIGNED NOT NULL DEFAULT 0,
    number_of_rooms      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    subtotal             DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'room charges',
    services_amount      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_amount      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_amount           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    booking_status       ENUM('pending','confirmed','checked_in','checked_out','cancelled','expired') NOT NULL DEFAULT 'pending',
    payment_status       ENUM('unpaid','partially_paid','paid','refunded') NOT NULL DEFAULT 'unpaid',
    special_requests     TEXT         NULL,
    hold_expires_at      DATETIME     NULL,
    source               ENUM('website','front_desk') NOT NULL DEFAULT 'website',
    cancellation_fee     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cancellation_reason  VARCHAR(255) NULL,
    cancelled_at         DATETIME     NULL,
    checked_in_at        DATETIME     NULL,
    checked_out_at       DATETIME     NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bookings_reference (booking_reference),
    KEY idx_bookings_user (user_id),
    KEY idx_bookings_dates (check_in, check_out),
    KEY idx_bookings_status (booking_status, hold_expires_at),
    KEY idx_bookings_payment (payment_status),
    KEY idx_bookings_staff (assigned_staff_id),
    CONSTRAINT fk_bookings_user  FOREIGN KEY (user_id)           REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_staff FOREIGN KEY (assigned_staff_id) REFERENCES staff (id) ON DELETE SET NULL,
    CONSTRAINT chk_bookings_dates  CHECK (check_out > check_in),
    CONSTRAINT chk_bookings_guests CHECK (adults >= 1 AND number_of_rooms >= 1),
    CONSTRAINT chk_bookings_total  CHECK (total_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. booking_rooms (rate snapshot per physical room)
-- ---------------------------------------------------------------------
CREATE TABLE booking_rooms (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id    INT UNSIGNED NOT NULL,
    room_id       INT UNSIGNED NOT NULL,
    room_type_id  INT UNSIGNED NOT NULL,
    nightly_rate  DECIMAL(10,2) NOT NULL,
    nights        SMALLINT UNSIGNED NOT NULL,
    line_total    DECIMAL(12,2) NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_rooms (booking_id, room_id),
    KEY idx_booking_rooms_room (room_id, booking_id),
    KEY idx_booking_rooms_type (room_type_id),
    CONSTRAINT fk_br_booking FOREIGN KEY (booking_id)   REFERENCES bookings (id)   ON DELETE RESTRICT,
    CONSTRAINT fk_br_room    FOREIGN KEY (room_id)      REFERENCES rooms (id)      ON DELETE RESTRICT,
    CONSTRAINT fk_br_type    FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. booking_guests
-- ---------------------------------------------------------------------
CREATE TABLE booking_guests (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id  INT UNSIGNED NOT NULL,
    first_name  VARCHAR(80)  NOT NULL,
    last_name   VARCHAR(80)  NOT NULL,
    email       VARCHAR(190) NULL,
    phone       VARCHAR(30)  NULL,
    guest_type  ENUM('adult','child') NOT NULL DEFAULT 'adult',
    is_primary  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_booking_guests_booking (booking_id, is_primary),
    KEY idx_booking_guests_name (last_name, first_name),
    CONSTRAINT fk_bg_booking FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. services  ·  13. booking_services
-- ---------------------------------------------------------------------
CREATE TABLE services (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    slug          VARCHAR(100) NOT NULL,
    description   VARCHAR(255) NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    pricing_unit  ENUM('per_stay','per_night','per_guest_per_night','per_person') NOT NULL DEFAULT 'per_stay',
    icon          VARCHAR(40)  NOT NULL DEFAULT 'sparkles',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order    SMALLINT     NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_services_slug (slug),
    CONSTRAINT chk_services_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_services (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id    INT UNSIGNED NOT NULL,
    service_id    INT UNSIGNED NOT NULL,
    quantity      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    unit_price    DECIMAL(10,2) NOT NULL,
    pricing_unit  ENUM('per_stay','per_night','per_guest_per_night','per_person') NOT NULL,
    total_price   DECIMAL(12,2) NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_services (booking_id, service_id),
    KEY idx_bs_service (service_id),
    CONSTRAINT fk_bs_booking FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE RESTRICT,
    CONSTRAINT fk_bs_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. payments (charges and refunds — never deleted)
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id         INT UNSIGNED NOT NULL,
    payment_reference  VARCHAR(30)  NOT NULL,
    payment_type       ENUM('charge','refund') NOT NULL DEFAULT 'charge',
    amount             DECIMAL(12,2) NOT NULL,
    payment_method     ENUM('simulated_card','cash','card_terminal','bank_transfer','mobile_banking') NOT NULL,
    payment_status     ENUM('pending','completed','failed') NOT NULL DEFAULT 'completed',
    gateway            VARCHAR(40)  NOT NULL DEFAULT 'simulated',
    notes              VARCHAR(255) NULL,
    recorded_by        INT UNSIGNED NULL,
    transaction_date   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_reference (payment_reference),
    KEY idx_payments_booking (booking_id),
    KEY idx_payments_date (transaction_date, payment_status),
    CONSTRAINT fk_payments_booking  FOREIGN KEY (booking_id)  REFERENCES bookings (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_recorder FOREIGN KEY (recorded_by) REFERENCES users (id)    ON DELETE SET NULL,
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 15. housekeeping_tasks
-- ---------------------------------------------------------------------
CREATE TABLE housekeeping_tasks (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id            INT UNSIGNED NOT NULL,
    booking_id         INT UNSIGNED NULL,
    assigned_staff_id  INT UNSIGNED NULL,
    task_type          ENUM('checkout_clean','stayover_clean','deep_clean','inspection','maintenance','turndown') NOT NULL,
    priority           ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status             ENUM('pending','in_progress','completed','inspected','cancelled') NOT NULL DEFAULT 'pending',
    notes              TEXT         NULL,
    due_date           DATE         NOT NULL,
    created_by         INT UNSIGNED NULL,
    started_at         DATETIME     NULL,
    completed_at       DATETIME     NULL,
    inspected_by       INT UNSIGNED NULL,
    inspected_at       DATETIME     NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hk_room_status (room_id, status),
    KEY idx_hk_status_due (status, due_date),
    KEY idx_hk_staff (assigned_staff_id, status),
    CONSTRAINT fk_hk_room      FOREIGN KEY (room_id)           REFERENCES rooms (id)    ON DELETE RESTRICT,
    CONSTRAINT fk_hk_booking   FOREIGN KEY (booking_id)        REFERENCES bookings (id) ON DELETE SET NULL,
    CONSTRAINT fk_hk_staff     FOREIGN KEY (assigned_staff_id) REFERENCES staff (id)    ON DELETE SET NULL,
    CONSTRAINT fk_hk_creator   FOREIGN KEY (created_by)        REFERENCES users (id)    ON DELETE SET NULL,
    CONSTRAINT fk_hk_inspector FOREIGN KEY (inspected_by)      REFERENCES users (id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 16. activity_logs
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NULL,
    action       VARCHAR(60)  NOT NULL,
    entity_type  VARCHAR(40)  NOT NULL,
    entity_id    INT UNSIGNED NULL,
    description  VARCHAR(255) NOT NULL,
    details      TEXT         NULL COMMENT 'JSON payload',
    ip_address   VARCHAR(45)  NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_logs_entity (entity_type, entity_id),
    KEY idx_logs_created (created_at),
    KEY idx_logs_user (user_id),
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 17. hotel_settings (key/value; the single hotel's configuration)
-- ---------------------------------------------------------------------
CREATE TABLE hotel_settings (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key    VARCHAR(60)  NOT NULL,
    setting_value  TEXT         NOT NULL,
    value_type     ENUM('string','text','int','decimal','bool','time','email') NOT NULL DEFAULT 'string',
    setting_group  VARCHAR(30)  NOT NULL DEFAULT 'general',
    label          VARCHAR(120) NOT NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Supporting security tables
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email         VARCHAR(190) NOT NULL,
    ip_address    VARCHAR(45)  NOT NULL,
    successful    TINYINT(1)   NOT NULL DEFAULT 0,
    attempted_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_lookup (email, ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE remember_tokens (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    selector        CHAR(24)     NOT NULL,
    validator_hash  CHAR(64)     NOT NULL,
    expires_at      DATETIME     NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_remember_selector (selector),
    KEY idx_remember_user (user_id),
    CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_user (user_id),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_subscribers (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email       VARCHAR(190) NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_newsletter_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA
-- =====================================================================

INSERT INTO roles (id, name, label) VALUES
(1, 'admin', 'Administrator'),
(2, 'staff', 'Hotel Staff'),
(3, 'guest', 'Guest');

-- Password hashes: Admin@12345 / Staff@12345 / Guest@12345 (bcrypt)
INSERT INTO users (id, role_id, first_name, last_name, email, phone, password_hash, account_status, created_at) VALUES
(1, 1, 'Farhan',  'Chowdhury', 'admin@aureliagrand.test',       '+880 1711 000001', '$2y$10$idxyDAZoXTGjECpqtlY5M.QITNXUrcmz9cxRjFScasCXBcJU5PmE2', 'active', NOW() - INTERVAL 400 DAY),
(2, 2, 'Rahim',   'Uddin',     'rahim.front@aureliagrand.test', '+880 1711 000002', '$2y$10$56sLeqEH5en631Lgx5MSxO6z5LhXbCrqQJNNr1wfEywt49Sh/7CTi', 'active', NOW() - INTERVAL 380 DAY),
(3, 2, 'Nadia',   'Islam',     'nadia.hk@aureliagrand.test',    '+880 1711 000003', '$2y$10$56sLeqEH5en631Lgx5MSxO6z5LhXbCrqQJNNr1wfEywt49Sh/7CTi', 'active', NOW() - INTERVAL 370 DAY),
(4, 2, 'Karim',   'Ahmed',     'karim.hk@aureliagrand.test',    '+880 1711 000004', '$2y$10$56sLeqEH5en631Lgx5MSxO6z5LhXbCrqQJNNr1wfEywt49Sh/7CTi', 'active', NOW() - INTERVAL 200 DAY),
(5, 3, 'Tanvir',  'Hasan',     'guest@aureliagrand.test',       '+880 1819 220145', '$2y$10$bErmv1na1/kXzyk3A1q5POWq4ftLKRqYUF6o/VjeBGK1ESSK5gnzq', 'active', NOW() - INTERVAL 160 DAY),
(6, 3, 'Ayesha',  'Rahman',    'ayesha.rahman@example.com',     '+880 1712 448812', '$2y$10$bErmv1na1/kXzyk3A1q5POWq4ftLKRqYUF6o/VjeBGK1ESSK5gnzq', 'active', NOW() - INTERVAL 150 DAY),
(7, 3, 'James',   'Whitmore',  'james.whitmore@example.com',    '+44 7700 900461',  '$2y$10$bErmv1na1/kXzyk3A1q5POWq4ftLKRqYUF6o/VjeBGK1ESSK5gnzq', 'active', NOW() - INTERVAL 120 DAY),
(8, 3, 'Sofia',   'Laurent',   'sofia.laurent@example.com',     '+33 6 12 34 56 78','$2y$10$bErmv1na1/kXzyk3A1q5POWq4ftLKRqYUF6o/VjeBGK1ESSK5gnzq', 'active', NOW() - INTERVAL 90 DAY);

INSERT INTO staff (id, user_id, employee_code, department, position, is_supervisor, hire_date, is_active) VALUES
(1, 2, 'AG-FO-014', 'front_office', 'Front Office Associate',    0, CURDATE() - INTERVAL 380 DAY, 1),
(2, 3, 'AG-HK-003', 'housekeeping', 'Executive Housekeeper',     1, CURDATE() - INTERVAL 370 DAY, 1),
(3, 4, 'AG-HK-021', 'housekeeping', 'Room Attendant',            0, CURDATE() - INTERVAL 200 DAY, 1);

-- Room categories (prices in BDT per night)
INSERT INTO room_types (id, name, slug, short_description, description, base_price, capacity_adults, capacity_children, size_sqm, bed_type, view_type, is_featured, sort_order) VALUES
(1, 'Deluxe King Room', 'deluxe-king',
 'A calm, light-filled room with a handcrafted king bed and city outlook.',
 'Warm oak floors, linen drapery and a handcrafted king bed set the tone for an unhurried stay. A writing desk in travertine, a rain shower clad in honed stone and floor-to-ceiling glazing framing the Gulshan skyline make the Deluxe King our quiet everyday luxury.',
 14500.00, 2, 1, 38, 'King bed', 'City view', 0, 1),
(2, 'Premier Twin Room', 'premier-twin',
 'Two generous double beds beneath tall windows — ideal for friends or family.',
 'Designed for companions travelling together, the Premier Twin pairs two double beds dressed in Egyptian cotton with a lounge corner and a deep-set reading window. Bespoke brass fittings and a walk-in rain shower complete the room.',
 16000.00, 2, 2, 40, 'Two double beds', 'Lake view', 0, 2),
(3, 'Garden Terrace Room', 'garden-terrace',
 'Ground-floor retreat opening onto a private planted terrace.',
 'Sliding timber doors open directly onto a private terrace planted with frangipani and jasmine. Inside, a king bed, freestanding soaking tub and a palette of stone and sage create a sense of being far from the city while remaining at its heart.',
 19500.00, 2, 1, 46, 'King bed', 'Garden terrace', 1, 3),
(4, 'Aurelia Junior Suite', 'junior-suite',
 'An open-plan suite with a separate lounge, soaking tub and panoramic glazing.',
 'Our signature suite unfolds as a single flowing space: a sitting lounge with a sculptural daybed, a king bedroom behind a brass-framed glass screen and a marble bathroom with a freestanding tub set against the view. Evening turndown and pressing service are included.',
 28000.00, 3, 1, 62, 'King bed + sofa bed', 'Panoramic city view', 1, 4),
(5, 'Residence One-Bedroom Suite', 'residence-suite',
 'Apartment-style living with a full kitchen and dining for longer stays.',
 'Conceived for longer residencies, the One-Bedroom Residence offers a separate bedroom, a living and dining salon for six, and a fully equipped kitchen in walnut and brass. Residents enjoy weekly housekeeping preferences and in-residence dining by our chefs.',
 38000.00, 3, 2, 85, 'King bed + twin daybed', 'Lake and city view', 1, 5),
(6, 'Grand Penthouse Suite', 'penthouse',
 'The crown of Aurelia Grand — two bedrooms, a library and a wraparound terrace.',
 'Occupying the entire sixth floor, the Penthouse is a private residence above the city: two king bedrooms, a library lounge, a dining room for eight and a wraparound terrace with plunge pool. A dedicated butler attends to every detail of your stay.',
 55000.00, 4, 2, 140, 'Two king beds', '360° skyline terrace', 1, 6);

INSERT INTO rooms (id, room_number, room_type_id, floor, operational_status, housekeeping_status, notes) VALUES
(1,  '101', 3, 1, 'available',      'clean',       'Terrace facing the east garden'),
(2,  '102', 3, 1, 'available',      'dirty',       NULL),
(3,  '103', 3, 1, 'available',      'inspected',   'Accessible room with roll-in shower'),
(4,  '201', 1, 2, 'available',      'inspected',   NULL),
(5,  '202', 1, 2, 'occupied',       'clean',       NULL),
(6,  '203', 1, 2, 'available',      'inspected',   NULL),
(7,  '204', 2, 2, 'available',      'inspected',   NULL),
(8,  '205', 2, 2, 'out_of_service', 'dirty',       'Bathroom refurbishment in progress'),
(9,  '301', 1, 3, 'available',      'clean',       NULL),
(10, '302', 2, 3, 'available',      'inspected',   NULL),
(11, '303', 2, 3, 'available',      'in_progress', NULL),
(12, '401', 4, 4, 'occupied',       'clean',       'Guest prefers extra pillows'),
(13, '402', 4, 4, 'available',      'inspected',   NULL),
(14, '403', 4, 4, 'maintenance',    'dirty',       'Air-conditioning service scheduled'),
(15, '501', 5, 5, 'available',      'inspected',   NULL),
(16, '502', 5, 5, 'available',      'clean',       NULL),
(17, '601', 6, 6, 'available',      'inspected',   'Butler on call 24h');

INSERT INTO amenities (id, name, slug, icon, category) VALUES
(1,  'High-speed Wi-Fi',          'wifi',          'wifi',            'technology'),
(2,  'Climate control',           'climate',       'thermometer',     'comfort'),
(3,  'Rain shower',               'rain-shower',   'shower-head',     'bath'),
(4,  'Soaking tub',               'soaking-tub',   'bath',            'bath'),
(5,  'Nespresso coffee',          'coffee',        'coffee',          'refreshment'),
(6,  'Curated minibar',           'minibar',       'wine',            'refreshment'),
(7,  'Smart TV & streaming',      'smart-tv',      'tv',              'technology'),
(8,  'In-room safe',              'safe',          'lock',            'comfort'),
(9,  'Private terrace',           'terrace',       'trees',           'space'),
(10, 'Kitchenette',               'kitchen',       'utensils',        'space'),
(11, 'Butler service',            'butler',        'concierge-bell',  'service'),
(12, 'Evening turndown',          'turndown',      'moon',            'service'),
(13, 'Workspace',                 'workspace',     'laptop',          'comfort');

INSERT INTO room_type_amenities (room_type_id, amenity_id) VALUES
(1,1),(1,2),(1,3),(1,5),(1,7),(1,8),(1,13),
(2,1),(2,2),(2,3),(2,5),(2,6),(2,7),(2,8),
(3,1),(3,2),(3,4),(3,5),(3,6),(3,7),(3,8),(3,9),
(4,1),(4,2),(4,3),(4,4),(4,5),(4,6),(4,7),(4,8),(4,12),(4,13),
(5,1),(5,2),(5,3),(5,4),(5,5),(5,6),(5,7),(5,8),(5,10),(5,12),(5,13),
(6,1),(6,2),(6,3),(6,4),(6,5),(6,6),(6,7),(6,8),(6,9),(6,10),(6,11),(6,12),(6,13);

INSERT INTO room_images (room_type_id, file_path, alt_text, is_primary, sort_order) VALUES
(1, 'assets/images/rooms/deluxe-king.jpg',     'Deluxe King Room with crisp linen and a handcrafted headboard', 1, 1),
(1, 'assets/images/rooms/bath-shower.jpg',     'Glass-enclosed marble rain shower', 0, 2),
(2, 'assets/images/rooms/premier-twin.jpg',    'Premier Twin Room with two double beds', 1, 1),
(2, 'assets/images/rooms/bath-shower.jpg',     'Walk-in rain shower in honed marble', 0, 2),
(3, 'assets/images/rooms/garden-terrace.jpg',  'Garden Terrace Room opening onto a planted terrace', 1, 1),
(3, 'assets/images/rooms/bath-stone.jpg',      'Stone bathroom with vessel basin', 0, 2),
(4, 'assets/images/rooms/junior-suite.jpg',    'Aurelia Junior Suite lounge with sculptural sofa', 1, 1),
(4, 'assets/images/rooms/bath-marble.jpg',     'Marble bathroom with warm lighting', 0, 2),
(5, 'assets/images/rooms/residence-suite.jpg', 'Residence bedroom filled with natural light', 1, 1),
(5, 'assets/images/rooms/bath-marble.jpg',     'Residence marble bathroom', 0, 2),
(6, 'assets/images/rooms/penthouse.jpg',       'Grand Penthouse lounge overlooking the skyline', 1, 1),
(6, 'assets/images/rooms/bath-stone.jpg',      'Penthouse stone bathroom', 0, 2);

INSERT INTO services (id, name, slug, description, price, pricing_unit, icon, sort_order) VALUES
(1, 'Private airport transfer', 'airport-transfer', 'Chauffeured Mercedes E-Class between Hazrat Shahjalal International Airport and the hotel.', 3500.00, 'per_stay', 'car', 1),
(2, 'Breakfast at Ember', 'breakfast', 'À la carte breakfast at our all-day dining room, each morning of your stay.', 1800.00, 'per_guest_per_night', 'coffee', 2),
(3, 'Signature spa ritual', 'spa', 'Ninety-minute Aurelia ritual with aromatic oils at the Sanctum Spa, per person.', 6500.00, 'per_person', 'flower', 3),
(4, 'Celebration room styling', 'room-decoration', 'Fresh florals, candles and a hand-written note arranged before arrival.', 4000.00, 'per_stay', 'gift', 4),
(5, 'Guaranteed late checkout', 'late-checkout', 'Keep your room until 4 pm on the day of departure.', 3000.00, 'per_stay', 'clock', 5),
(6, 'Private terrace dinner', 'private-dining', 'Four-course chef''s menu served on a private terrace, per person.', 9000.00, 'per_person', 'utensils', 6);

INSERT INTO hotel_settings (setting_key, setting_value, value_type, setting_group, label) VALUES
('hotel_name',               'Aurelia Grand',                              'string',  'identity',     'Hotel name'),
('hotel_tagline',            'Boutique Hotel & Residences',                'string',  'identity',     'Tagline'),
('hotel_address',            'Road 54, Gulshan 2, Dhaka 1212, Bangladesh', 'string',  'identity',     'Address'),
('hotel_phone',              '+880 2 5505 7700',                           'string',  'identity',     'Reservations phone'),
('hotel_email',              'stay@aureliagrand.test',                     'email',   'identity',     'Reservations email'),
('currency_code',            'BDT',                                        'string',  'finance',      'Currency code'),
('currency_symbol',          '৳',                                          'string',  'finance',      'Currency symbol'),
('tax_rate',                 '15.00',                                      'decimal', 'finance',      'VAT rate (%)'),
('los_discount_nights',      '7',                                          'int',     'finance',      'Long-stay discount from (nights)'),
('los_discount_percent',     '10.00',                                      'decimal', 'finance',      'Long-stay discount (%)'),
('check_in_time',            '14:00',                                      'time',    'policy',       'Check-in time'),
('check_out_time',           '12:00',                                      'time',    'policy',       'Check-out time'),
('min_nights',               '1',                                          'int',     'policy',       'Minimum nights'),
('max_nights',               '30',                                         'int',     'policy',       'Maximum nights'),
('max_rooms_per_booking',    '4',                                          'int',     'policy',       'Maximum rooms per booking'),
('booking_window_days',      '365',                                        'int',     'policy',       'Bookable days ahead'),
('pending_hold_minutes',     '30',                                         'int',     'policy',       'Unpaid hold expires after (minutes)'),
('free_cancellation_hours',  '48',                                         'int',     'policy',       'Free cancellation until (hours before check-in)'),
('cancellation_fee_percent', '50.00',                                      'decimal', 'policy',       'Late cancellation fee (% of first night)');

-- ---------------------------------------------------------------------
-- Sample bookings (amounts follow Pricing rules: rooms + services − discount, +15% VAT)
-- ---------------------------------------------------------------------
INSERT INTO bookings (id, booking_reference, user_id, assigned_staff_id, check_in, check_out, adults, children, number_of_rooms,
    subtotal, services_amount, discount_amount, tax_amount, total_amount, booking_status, payment_status, special_requests,
    hold_expires_at, source, cancellation_fee, cancellation_reason, cancelled_at, checked_in_at, checked_out_at, created_at) VALUES
-- 1 in-house, Junior Suite 401, 3 nights + breakfast (2 guests)
(1, 'AUR-HSE001-A7K2QM', 6, 1, CURDATE() - INTERVAL 2 DAY, CURDATE() + INTERVAL 1 DAY, 2, 0, 1,
    84000.00, 10800.00, 0.00, 14220.00, 109020.00, 'checked_in', 'paid', 'Quiet room, extra pillows please.',
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 2 DAY, NULL, NOW() - INTERVAL 12 DAY),
-- 2 in-house, departs today, Deluxe 202, 1 night
(2, 'AUR-HSE002-B3N8WX', 7, NULL, CURDATE() - INTERVAL 1 DAY, CURDATE(), 1, 0, 1,
    14500.00, 0.00, 0.00, 2175.00, 16675.00, 'checked_in', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 1 DAY, NULL, NOW() - INTERVAL 6 DAY),
-- 3 arrives today, Garden Terrace 101, 3 nights + airport transfer
(3, 'AUR-ARR003-C9P4ZT', 5, 1, CURDATE(), CURDATE() + INTERVAL 3 DAY, 2, 0, 1,
    58500.00, 3500.00, 0.00, 9300.00, 71300.00, 'confirmed', 'paid', 'Arriving on the evening flight from Singapore.',
    NULL, 'website', 0.00, NULL, NULL, NULL, NULL, NOW() - INTERVAL 9 DAY),
-- 4 upcoming, Residence 501, 4 nights + room styling, confirmed pay-at-hotel
(4, 'AUR-UPC004-D2R6YV', 8, NULL, CURDATE() + INTERVAL 5 DAY, CURDATE() + INTERVAL 9 DAY, 2, 1, 1,
    152000.00, 4000.00, 0.00, 23400.00, 179400.00, 'confirmed', 'unpaid', 'Anniversary — please arrange white florals.',
    NULL, 'front_desk', 0.00, NULL, NULL, NULL, NULL, NOW() - INTERVAL 3 DAY),
-- 5 past stay, Deluxe 203, 3 nights + spa x2
(5, 'AUR-PST005-E5T1HJ', 5, NULL, CURDATE() - INTERVAL 20 DAY, CURDATE() - INTERVAL 17 DAY, 2, 0, 1,
    43500.00, 13000.00, 0.00, 8475.00, 64975.00, 'checked_out', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 20 DAY, NOW() - INTERVAL 17 DAY, NOW() - INTERVAL 30 DAY),
-- 6 cancelled with full refund, Premier Twin 302
(6, 'AUR-CXL006-F8V3KD', 7, NULL, CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 12 DAY, 2, 0, 1,
    32000.00, 0.00, 0.00, 4800.00, 36800.00, 'cancelled', 'refunded', NULL,
    NULL, 'website', 0.00, 'Change of travel plans', NOW() - INTERVAL 1 DAY, NULL, NULL, NOW() - INTERVAL 4 DAY),
-- 7 pending unpaid hold, Penthouse 601
(7, 'AUR-HLD007-G4W7MN', 6, NULL, CURDATE() + INTERVAL 14 DAY, CURDATE() + INTERVAL 16 DAY, 2, 0, 1,
    110000.00, 0.00, 0.00, 16500.00, 126500.00, 'pending', 'unpaid', NULL,
    NOW() + INTERVAL 30 MINUTE, 'website', 0.00, NULL, NULL, NULL, NULL, NOW()),
-- 8 past stay, Penthouse 601, 3 nights + late checkout
(8, 'AUR-PST008-H6X9QR', 8, NULL, CURDATE() - INTERVAL 45 DAY, CURDATE() - INTERVAL 42 DAY, 2, 0, 1,
    165000.00, 3000.00, 0.00, 25200.00, 193200.00, 'checked_out', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 45 DAY, NOW() - INTERVAL 42 DAY, NOW() - INTERVAL 60 DAY),
-- 9 past stay, Residence 502, 4 nights + breakfast (3 guests)
(9, 'AUR-PST009-J1Y5TS', 6, NULL, CURDATE() - INTERVAL 75 DAY, CURDATE() - INTERVAL 71 DAY, 2, 1, 1,
    152000.00, 21600.00, 0.00, 26040.00, 199640.00, 'checked_out', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 75 DAY, NOW() - INTERVAL 71 DAY, NOW() - INTERVAL 90 DAY),
-- 10 past stay, Junior Suite 402, 3 nights
(10, 'AUR-PST010-K7Z2UB', 7, NULL, CURDATE() - INTERVAL 110 DAY, CURDATE() - INTERVAL 107 DAY, 2, 0, 1,
    84000.00, 0.00, 0.00, 12600.00, 96600.00, 'checked_out', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 110 DAY, NOW() - INTERVAL 107 DAY, NOW() - INTERVAL 125 DAY),
-- 11 past stay, Garden Terrace 102, 2 nights
(11, 'AUR-PST011-M3A8VC', 5, NULL, CURDATE() - INTERVAL 140 DAY, CURDATE() - INTERVAL 138 DAY, 2, 0, 1,
    39000.00, 0.00, 0.00, 5850.00, 44850.00, 'checked_out', 'paid', NULL,
    NULL, 'website', 0.00, NULL, NULL, NOW() - INTERVAL 140 DAY, NOW() - INTERVAL 138 DAY, NOW() - INTERVAL 150 DAY),
-- 12 upcoming long stay, Premier Twin 303, 7 nights (10% long-stay discount)
(12, 'AUR-UPC012-N9B4WE', 5, NULL, CURDATE() + INTERVAL 20 DAY, CURDATE() + INTERVAL 27 DAY, 2, 1, 1,
    112000.00, 0.00, 11200.00, 15120.00, 115920.00, 'confirmed', 'paid', 'Baby cot required.',
    NULL, 'website', 0.00, NULL, NULL, NULL, NULL, NOW() - INTERVAL 2 DAY);

INSERT INTO booking_rooms (booking_id, room_id, room_type_id, nightly_rate, nights, line_total) VALUES
(1, 12, 4, 28000.00, 3, 84000.00),
(2, 5,  1, 14500.00, 1, 14500.00),
(3, 1,  3, 19500.00, 3, 58500.00),
(4, 15, 5, 38000.00, 4, 152000.00),
(5, 6,  1, 14500.00, 3, 43500.00),
(6, 10, 2, 16000.00, 2, 32000.00),
(7, 17, 6, 55000.00, 2, 110000.00),
(8, 17, 6, 55000.00, 3, 165000.00),
(9, 16, 5, 38000.00, 4, 152000.00),
(10, 13, 4, 28000.00, 3, 84000.00),
(11, 2, 3, 19500.00, 2, 39000.00),
(12, 11, 2, 16000.00, 7, 112000.00);

INSERT INTO booking_guests (booking_id, first_name, last_name, email, phone, guest_type, is_primary) VALUES
(1, 'Ayesha', 'Rahman', 'ayesha.rahman@example.com', '+880 1712 448812', 'adult', 1),
(1, 'Imran', 'Rahman', NULL, NULL, 'adult', 0),
(2, 'James', 'Whitmore', 'james.whitmore@example.com', '+44 7700 900461', 'adult', 1),
(3, 'Tanvir', 'Hasan', 'guest@aureliagrand.test', '+880 1819 220145', 'adult', 1),
(3, 'Mehjabin', 'Hasan', NULL, NULL, 'adult', 0),
(4, 'Sofia', 'Laurent', 'sofia.laurent@example.com', '+33 6 12 34 56 78', 'adult', 1),
(5, 'Tanvir', 'Hasan', 'guest@aureliagrand.test', '+880 1819 220145', 'adult', 1),
(6, 'James', 'Whitmore', 'james.whitmore@example.com', '+44 7700 900461', 'adult', 1),
(7, 'Ayesha', 'Rahman', 'ayesha.rahman@example.com', '+880 1712 448812', 'adult', 1),
(8, 'Sofia', 'Laurent', 'sofia.laurent@example.com', '+33 6 12 34 56 78', 'adult', 1),
(9, 'Ayesha', 'Rahman', 'ayesha.rahman@example.com', '+880 1712 448812', 'adult', 1),
(10, 'James', 'Whitmore', 'james.whitmore@example.com', '+44 7700 900461', 'adult', 1),
(11, 'Tanvir', 'Hasan', 'guest@aureliagrand.test', '+880 1819 220145', 'adult', 1),
(12, 'Tanvir', 'Hasan', 'guest@aureliagrand.test', '+880 1819 220145', 'adult', 1);

INSERT INTO booking_services (booking_id, service_id, quantity, unit_price, pricing_unit, total_price) VALUES
(1, 2, 1, 1800.00, 'per_guest_per_night', 10800.00),
(3, 1, 1, 3500.00, 'per_stay', 3500.00),
(4, 4, 1, 4000.00, 'per_stay', 4000.00),
(5, 3, 2, 6500.00, 'per_person', 13000.00),
(8, 5, 1, 3000.00, 'per_stay', 3000.00),
(9, 2, 1, 1800.00, 'per_guest_per_night', 21600.00);

INSERT INTO payments (booking_id, payment_reference, payment_type, amount, payment_method, payment_status, gateway, notes, recorded_by, transaction_date) VALUES
(1,  'PAY-SEED-0001', 'charge', 109020.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 12 DAY),
(2,  'PAY-SEED-0002', 'charge',  16675.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 6 DAY),
(3,  'PAY-SEED-0003', 'charge',  71300.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 9 DAY),
(5,  'PAY-SEED-0005', 'charge',  64975.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 30 DAY),
(6,  'PAY-SEED-0006', 'charge',  36800.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 4 DAY),
(6,  'RFD-SEED-0006', 'refund',  36800.00, 'simulated_card', 'completed', 'simulated', 'Full refund — cancelled within free window', NULL, NOW() - INTERVAL 1 DAY),
(8,  'PAY-SEED-0008', 'charge', 193200.00, 'card_terminal',  'completed', 'front_desk', 'Settled at front desk', 1, NOW() - INTERVAL 42 DAY),
(9,  'PAY-SEED-0009', 'charge', 199640.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 90 DAY),
(10, 'PAY-SEED-0010', 'charge',  96600.00, 'bank_transfer',  'completed', 'front_desk', 'Corporate transfer', 1, NOW() - INTERVAL 120 DAY),
(11, 'PAY-SEED-0011', 'charge',  44850.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 150 DAY),
(12, 'PAY-SEED-0012', 'charge', 115920.00, 'simulated_card', 'completed', 'simulated', 'Online prepayment (simulated)', NULL, NOW() - INTERVAL 2 DAY);

INSERT INTO housekeeping_tasks (room_id, booking_id, assigned_staff_id, task_type, priority, status, notes, due_date, created_by, started_at, completed_at, inspected_by, inspected_at) VALUES
(2,  NULL, 3,    'checkout_clean', 'high',   'pending',     'Turn over before late-afternoon arrivals.', CURDATE(), 3, NULL, NULL, NULL, NULL),
(11, NULL, 3,    'deep_clean',     'normal', 'in_progress', 'Quarterly deep clean — carpets and drapery.', CURDATE(), 3, NOW() - INTERVAL 1 HOUR, NULL, NULL, NULL),
(14, NULL, NULL, 'maintenance',    'urgent', 'pending',     'AC unit rattling — engineering to service compressor.', CURDATE(), 1, NULL, NULL, NULL, NULL),
(12, 1,    3,    'stayover_clean', 'normal', 'pending',     'Guest requested service after 11:00.', CURDATE(), 3, NULL, NULL, NULL, NULL),
(1,  3,    2,    'inspection',     'high',   'pending',     'Arrival today — final inspection and welcome amenity.', CURDATE(), 3, NULL, NULL, NULL, NULL),
(6,  5,    3,    'checkout_clean', 'normal', 'inspected',   'Turned over after departure.', CURDATE() - INTERVAL 17 DAY, 3, NOW() - INTERVAL 17 DAY, NOW() - INTERVAL 17 DAY, 3, NOW() - INTERVAL 17 DAY),
(8,  NULL, NULL, 'maintenance',    'normal', 'in_progress', 'Bathroom refurbishment — contractor on site.', CURDATE() + INTERVAL 3 DAY, 1, NOW() - INTERVAL 2 DAY, NULL, NULL, NULL);

INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, created_at) VALUES
(1, 'room.status',        'room',    8,  'Room 205 set to out of service (bathroom refurbishment)', '127.0.0.1', NOW() - INTERVAL 2 DAY),
(2, 'booking.check_in',   'booking', 2,  'Checked in AUR-HSE002-B3N8WX (room 202)', '127.0.0.1', NOW() - INTERVAL 1 DAY),
(7, 'booking.cancel',     'booking', 6,  'Guest cancelled AUR-CXL006-F8V3KD — full refund', '127.0.0.1', NOW() - INTERVAL 1 DAY),
(1, 'room.status',        'room',    14, 'Room 403 set to maintenance (AC service)', '127.0.0.1', NOW() - INTERVAL 5 HOUR),
(6, 'booking.create',     'booking', 7,  'New reservation AUR-HLD007-G4W7MN (pending payment)', '127.0.0.1', NOW());
