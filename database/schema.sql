-- Hotel Desk schema baseline (MySQL / XAMPP MariaDB)
-- Import with phpMyAdmin. This script is repeatable and does not drop existing data.
CREATE DATABASE IF NOT EXISTS hotel_management_system
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_management_system;

-- Lookup tables keep descriptive values in one place and allow controlled extension.
CREATE TABLE IF NOT EXISTS room_types (
    room_type_id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    type_name VARCHAR(60) NOT NULL,
    description VARCHAR(255) NULL,
    default_capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (room_type_id),
    UNIQUE KEY uq_room_types_name (type_name),
    CONSTRAINT chk_room_type_capacity CHECK (default_capacity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS room_statuses (
    room_status_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    status_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (room_status_id),
    UNIQUE KEY uq_room_status_name (status_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservation_statuses (
    reservation_status_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    status_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (reservation_status_id),
    UNIQUE KEY uq_reservation_status_name (status_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS guest_roles (
    guest_role_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (guest_role_id),
    UNIQUE KEY uq_guest_role_name (role_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoice_statuses (
    invoice_status_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    status_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (invoice_status_id),
    UNIQUE KEY uq_invoice_status_name (status_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_methods (
    payment_method_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    method_name VARCHAR(40) NOT NULL,
    PRIMARY KEY (payment_method_id),
    UNIQUE KEY uq_payment_method_name (method_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_statuses (
    payment_status_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    status_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (payment_status_id),
    UNIQUE KEY uq_payment_status_name (status_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO room_statuses (status_name) VALUES ('ready'), ('maintenance'), ('out_of_service');
INSERT IGNORE INTO reservation_statuses (status_name) VALUES ('pending'), ('confirmed'), ('cancelled'), ('checked_in'), ('checked_out');
INSERT IGNORE INTO guest_roles (role_name) VALUES ('primary'), ('additional');
INSERT IGNORE INTO invoice_statuses (status_name) VALUES ('open'), ('void');
INSERT IGNORE INTO payment_methods (method_name) VALUES ('cash'), ('card'), ('bank_transfer'), ('mobile_money'), ('other');
INSERT IGNORE INTO payment_statuses (status_name) VALUES ('pending'), ('successful'), ('failed'), ('refunded');

CREATE TABLE IF NOT EXISTS guests (
    guest_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    address VARCHAR(255) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (guest_id),
    KEY idx_guests_name (last_name, first_name),
    UNIQUE KEY uq_guests_email (email),
    UNIQUE KEY uq_guests_phone (phone)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rooms (
    room_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_number VARCHAR(20) NOT NULL,
    room_type_id SMALLINT UNSIGNED NOT NULL,
    nightly_rate DECIMAL(10,2) NOT NULL,
    room_status_id TINYINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    description VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id),
    UNIQUE KEY uq_rooms_number (room_number),
    CONSTRAINT chk_rooms_nightly_rate CHECK (nightly_rate > 0),
    KEY idx_rooms_type_status (room_type_id, room_status_id, is_active),
    CONSTRAINT fk_rooms_type FOREIGN KEY (room_type_id) REFERENCES room_types (room_type_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rooms_status FOREIGN KEY (room_status_id) REFERENCES room_statuses (room_status_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
    reservation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_code VARCHAR(24) NOT NULL,
    reservation_status_id TINYINT UNSIGNED NOT NULL,
    check_in_date DATE NOT NULL,
    check_out_date DATE NOT NULL,
    special_requests TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_id),
    UNIQUE KEY uq_reservations_code (reservation_code),
    KEY idx_reservations_status_dates (reservation_status_id, check_in_date, check_out_date),
    CONSTRAINT fk_reservations_status FOREIGN KEY (reservation_status_id) REFERENCES reservation_statuses (reservation_status_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_reservations_dates CHECK (check_out_date > check_in_date)
) ENGINE=InnoDB;

-- Many guests may belong to a reservation; a guest may have many reservations. is_primary permits one primary guest per reservation.
CREATE TABLE IF NOT EXISTS reservation_guests (
    reservation_id BIGINT UNSIGNED NOT NULL,
    guest_id BIGINT UNSIGNED NOT NULL,
    guest_role_id TINYINT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    primary_reservation_id BIGINT UNSIGNED AS (CASE WHEN is_primary = 1 THEN reservation_id ELSE NULL END) STORED,
    added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_id, guest_id),
    UNIQUE KEY uq_reservation_primary_guest (primary_reservation_id),
    KEY idx_reservation_guests_guest (guest_id),
    CONSTRAINT fk_reservation_guests_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservation_guests_guest FOREIGN KEY (guest_id) REFERENCES guests (guest_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservation_guests_role FOREIGN KEY (guest_role_id) REFERENCES guest_roles (guest_role_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- A reservation can include multiple rooms; a room can be booked many times on different dates.
-- agreed_nightly_rate snapshots the rate when the room is assigned, preserving historical charges.
CREATE TABLE IF NOT EXISTS reservation_rooms (
    reservation_room_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id BIGINT UNSIGNED NOT NULL,
    room_id BIGINT UNSIGNED NOT NULL,
    agreed_nightly_rate DECIMAL(10,2) NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_room_id),
    UNIQUE KEY uq_reservation_room (reservation_id, room_id),
    UNIQUE KEY uq_reservation_room_parent (reservation_room_id, reservation_id),
    KEY idx_reservation_rooms_room (room_id),
    CONSTRAINT fk_reservation_rooms_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservation_rooms_room FOREIGN KEY (room_id) REFERENCES rooms (room_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_reservation_room_rate CHECK (agreed_nightly_rate >= 0)
) ENGINE=InnoDB;

-- One stay row per registered guest/assigned room captures actual arrival and departure times.
CREATE TABLE IF NOT EXISTS stays (
    stay_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id BIGINT UNSIGNED NOT NULL,
    reservation_room_id BIGINT UNSIGNED NOT NULL,
    guest_id BIGINT UNSIGNED NOT NULL,
    checked_in_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    checked_out_at DATETIME NULL,
    PRIMARY KEY (stay_id),
    UNIQUE KEY uq_stay_guest_room (reservation_room_id, guest_id),
    KEY idx_stays_reservation_guest (reservation_id, guest_id),
    CONSTRAINT fk_stays_reservation_room FOREIGN KEY (reservation_room_id, reservation_id)
        REFERENCES reservation_rooms (reservation_room_id, reservation_id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stays_reservation_guest FOREIGN KEY (reservation_id, guest_id)
        REFERENCES reservation_guests (reservation_id, guest_id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_stay_checkout CHECK (checked_out_at IS NULL OR checked_out_at >= checked_in_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoices (
    invoice_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_number VARCHAR(24) NOT NULL,
    reservation_id BIGINT UNSIGNED NOT NULL,
    invoice_status_id TINYINT UNSIGNED NOT NULL,
    currency_code CHAR(3) NOT NULL DEFAULT 'GHS',
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_at DATETIME NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (invoice_id),
    UNIQUE KEY uq_invoices_number (invoice_number),
    KEY idx_invoices_reservation (reservation_id),
    KEY idx_invoices_status (invoice_status_id),
    CONSTRAINT fk_invoices_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_status FOREIGN KEY (invoice_status_id) REFERENCES invoice_statuses (invoice_status_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Each invoice line is a price snapshot; line totals are calculated rather than duplicated.
CREATE TABLE IF NOT EXISTS invoice_items (
    invoice_item_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(255) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit_price DECIMAL(10,2) NOT NULL,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(12,2) AS (ROUND(quantity * unit_price * (1 + tax_rate / 100), 2)) STORED,
    service_start DATE NULL,
    service_end DATE NULL,
    PRIMARY KEY (invoice_item_id),
    KEY idx_invoice_items_invoice (invoice_id),
    CONSTRAINT fk_invoice_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (invoice_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_invoice_item_values CHECK (quantity > 0 AND unit_price >= 0 AND tax_rate >= 0),
    CONSTRAINT chk_invoice_item_dates CHECK (service_end IS NULL OR service_start IS NULL OR service_end >= service_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
    payment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_method_id TINYINT UNSIGNED NOT NULL,
    payment_status_id TINYINT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    transaction_reference VARCHAR(100) NULL,
    request_key CHAR(36) NOT NULL,
    paid_at DATETIME NULL,
    recorded_by VARCHAR(120) NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uq_payments_request_key (request_key),
    UNIQUE KEY uq_payments_transaction_reference (transaction_reference),
    KEY idx_payments_status_date (payment_status_id, paid_at),
    KEY idx_payments_reference (transaction_reference),
    CONSTRAINT fk_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods (payment_method_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payments_status FOREIGN KEY (payment_status_id) REFERENCES payment_statuses (payment_status_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB;

-- A receipt is created only for successful payments and re-opened by the same reference.
CREATE TABLE IF NOT EXISTS payment_allocations (
    payment_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    allocated_amount DECIMAL(10,2) NOT NULL,
    allocated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id, invoice_id),
    KEY idx_payment_allocations_invoice (invoice_id),
    CONSTRAINT fk_payment_allocations_payment FOREIGN KEY (payment_id) REFERENCES payments (payment_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payment_allocations_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (invoice_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_payment_allocation_amount CHECK (allocated_amount > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS receipts (
    receipt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id BIGINT UNSIGNED NOT NULL,
    receipt_number VARCHAR(24) NOT NULL,
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (receipt_id),
    UNIQUE KEY uq_receipts_payment (payment_id),
    UNIQUE KEY uq_receipts_number (receipt_number),
    CONSTRAINT fk_receipts_payment FOREIGN KEY (payment_id) REFERENCES payments (payment_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Availability and balances are derived in queries from active reservations, room status,
-- invoice items and successful payment allocations. Enforce date overlap/amount limits, payment allocation limits, duplicate contacts, and receipt eligibility in transactions.
