-- =========================================================
-- CRMS - Car Rental Marketplace - Database Schema
-- =========================================================
CREATE DATABASE IF NOT EXISTS crms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE crms_db;

-- ---------------------------------------------------------
-- USERS  (Car Owners / Admins / Customers)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    payment_account VARCHAR(100) DEFAULT NULL,
    role ENUM('owner','admin','customer') NOT NULL DEFAULT 'owner',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_payment_methods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    method_name VARCHAR(40) NOT NULL,
    account_details VARCHAR(255) DEFAULT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_owner_method (user_id, method_name, account_details)
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- SITE IMAGES / SETTINGS
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS site_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_name VARCHAR(50) NOT NULL UNIQUE,
    image_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS site_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO site_settings (setting_key, setting_value) VALUES
('commission_rate', '12'),
('cancellation_policy', 'Free cancellation up to 48 hours before pickup.')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ---------------------------------------------------------
-- VEHICLES
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    brand VARCHAR(60) NOT NULL,
    model VARCHAR(60) NOT NULL,
    vehicle_type ENUM('Sedan','SUV','Hatchback','Van','Pickup') NOT NULL,
    year INT NOT NULL,
    plate_number VARCHAR(30) NOT NULL,
    price_per_day DECIMAL(12,2) NOT NULL,
    mileage INT DEFAULT 0,
    fuel_type VARCHAR(30) DEFAULT 'Petrol',
    transmission VARCHAR(30) DEFAULT 'Automatic',
    vehicle_condition VARCHAR(30) DEFAULT 'Excellent',
    location VARCHAR(100) DEFAULT 'Dodoma',
    description TEXT,
    cover_image VARCHAR(255) DEFAULT 'car-placeholder.svg',
    status ENUM('Available','Booked','Maintenance') NOT NULL DEFAULT 'Available',
    approval_status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE vehicles
ADD COLUMN approval_status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending'
AFTER status;

-- ---------------------------------------------------------
-- VEHICLE IMAGES 
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS vehicle_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- VEHICLE SERVICE HISTORY
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS vehicle_service_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    service_date DATE NOT NULL,
    service_type VARCHAR(100) NOT NULL,
    cost DECIMAL(12,2) DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- BOOKINGS  
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    residential_address VARCHAR(255),
    phone_number VARCHAR(20) NOT NULL,
    nida_number VARCHAR(30),
    pickup_date DATE NOT NULL,
    return_date DATE NOT NULL,
    rental_days INT NOT NULL,
    total_cost DECIMAL(12,2) NOT NULL,
    status ENUM('Pending','Confirmed','Cancelled','Completed') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- PAYMENTS
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    method ENUM('M-Pesa','Airtel Money','Bank Transfer','Cash') NOT NULL DEFAULT 'M-Pesa',
    status ENUM('Pending','Received','Failed') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;


INSERT INTO users (full_name, phone, email, username, password_hash, payment_account, role) VALUES
('juma', '0987654321', 'juma@gmail.comjjj', 'juma',
 '$2y$10$92IXUNpkjO0rOQ5byMi.YeGYVi3xdw.HXhtvftwsjMWX2SoQXFDXm', '0987654321', 'owner'),
('System Administrator', '0712345678', 'admin@crms.co.tz', 'admin',
 '$2y$10$74Cnxxxz/soLDyOXfSschOR.ShCGGNlcAR/pociP4ok0NXJIW7qsS', NULL, 'admin');
-- password_hash above corresponds to "password123"
-- password_hash above corresponds to "admin123"

INSERT INTO vehicles (owner_id, brand, model, vehicle_type, year, plate_number, price_per_day, mileage, fuel_type, transmission, vehicle_condition, location, description, cover_image, status) VALUES
(2,'Toyota','RAV4','SUV',2021,'T 123 DFG',70000,45000,'Petrol','Automatic','Excellent','Dodoma','Spacious, reliable and perfect for both city and long trips. This Toyota RAV4 comes with a clean interior, air conditioning and great fuel economy.','rav4.jpg','Available'),
(2,'Toyota','Corolla','Sedan',2019,'T 456 ABC',60000,62000,'Petrol','Automatic','Good','Dodoma','Fuel-efficient sedan, great for daily commuting and airport transfers.','corolla.jpg','Available'),
(2,'Ford','Ranger','Pickup',2020,'T 789 XYZ',90000,38000,'Diesel','Manual','Excellent','Dodoma','Rugged pickup truck built for rough terrain and heavy loads.','ranger.jpg','Available'),
(2,'Nissan','X-Trail','SUV',2018,'T 321 NXT',75000,71000,'Petrol','Automatic','Good','Dar es Salaam','Comfortable family SUV with ample boot space.','xtrail.jpg','Available'),
(2,'Honda','Fit','Hatchback',2019,'T 654 HFT',55000,49000,'Petrol','Automatic','Excellent','Dar es Salaam','Compact and easy to park, ideal for city driving.','fit.jpg','Available'),
(2,'Toyota','Land Cruiser Prado','SUV',2020,'T 987 LCP',120000,29000,'Diesel','Automatic','Excellent','Arusha','Premium 4x4 SUV, perfect for safaris and long distance travel.','prado.jpg','Available');
