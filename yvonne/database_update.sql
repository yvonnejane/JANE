-- ========================================
-- AUTO PARTS SYSTEM - FEATURE UPGRADE
-- Database Migration for 4 New Features
-- ========================================
-- 
-- This migration adds:
-- 1. Vehicle Compatibility System (make, model, trim, fitment)
-- 2. Loyalty Program (points, tiers, transactions)
-- 3. Real-time Reporting & Analytics
-- 4. Bulk Operations Support
--
-- Run this SQL in your MySQL database to upgrade
-- ========================================

USE yvonne_auto_parts;

-- ========================================
-- 1. VEHICLE COMPATIBILITY TABLES
-- ========================================

-- Vehicle Makes (Toyota, Ford, Honda, etc.)
CREATE TABLE IF NOT EXISTS vehicle_makes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    make_name VARCHAR(100) NOT NULL UNIQUE,
    country_code CHAR(2),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_make_name (make_name),
    INDEX idx_country (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Vehicle Models (Corolla, F-150, Civic, etc.)
CREATE TABLE IF NOT EXISTS vehicle_models (
    id INT AUTO_INCREMENT PRIMARY KEY,
    make_id INT NOT NULL,
    model_name VARCHAR(100) NOT NULL,
    years VARCHAR(20) NOT NULL COMMENT 'Year range (e.g., "2015-2022")',
    vehicle_type ENUM('sedan', 'suv', 'truck', 'hatchback', 'coupe', 'van', 'wagon', 'other') DEFAULT 'other',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (make_id) REFERENCES vehicle_makes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_make_model (make_id, model_name),
    INDEX idx_model_name (model_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Vehicle Trims/Sub-models (LX, Sport, Limited, etc.)
CREATE TABLE IF NOT EXISTS vehicle_trims (
    id INT AUTO_INCREMENT PRIMARY KEY,
    model_id INT NOT NULL,
    trim_name VARCHAR(100) NOT NULL,
    engine_code VARCHAR(50),
    transmission_type VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (model_id) REFERENCES vehicle_models(id) ON DELETE CASCADE,
    UNIQUE KEY unique_model_trim (model_id, trim_name),
    INDEX idx_trim_name (trim_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Part-Vehicle Compatibility (which parts fit which vehicles)
CREATE TABLE IF NOT EXISTS part_vehicle_compatibility (
    id INT AUTO_INCREMENT PRIMARY KEY,
    part_id INT NOT NULL,
    trim_id INT NULL COMMENT 'Specific trim level',
    model_id INT NULL COMMENT 'If applicable to all trims',
    make_id INT NULL COMMENT 'If applicable to all models',
    min_year INT NULL,
    max_year INT NULL,
    notes TEXT COMMENT 'Installation notes, restrictions',
    confidence_level ENUM('confirmed', 'probable', 'reference', 'manual') DEFAULT 'confirmed',
    verified_by INT NULL COMMENT 'Admin who verified compatibility',
    verified_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (part_id) REFERENCES parts(id) ON DELETE CASCADE,
    FOREIGN KEY (trim_id) REFERENCES vehicle_trims(id) ON DELETE SET NULL,
    FOREIGN KEY (model_id) REFERENCES vehicle_models(id) ON DELETE CASCADE,
    FOREIGN KEY (make_id) REFERENCES vehicle_makes(id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_part_id (part_id),
    INDEX idx_vehicle (make_id, model_id, trim_id),
    INDEX idx_year_range (min_year, max_year),
    UNIQUE KEY unique_compatibility (part_id, trim_id, model_id, make_id, min_year, max_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========================================
-- 2. LOYALTY PROGRAM TABLES
-- ========================================

-- Add loyalty fields to customers table
ALTER TABLE customers
ADD COLUMN loyalty_points INT DEFAULT 0 COMMENT 'Current loyalty points balance' AFTER credit_limit,
ADD COLUMN loyalty_tier ENUM('bronze', 'silver', 'gold', 'platinum') DEFAULT 'bronze' AFTER loyalty_points,
ADD COLUMN points_earned_total INT DEFAULT 0 COMMENT 'Lifetime points earned' AFTER loyalty_tier,
ADD COLUMN points_redeemed_total INT DEFAULT 0 COMMENT 'Lifetime points redeemed' AFTER points_earned_total,
ADD COLUMN loyalty_since DATE NULL AFTER points_redeemed_total,
ADD INDEX idx_loyalty_points (loyalty_points),
ADD INDEX idx_loyalty_tier (loyalty_tier);

-- Loyalty Points Transactions (track all point activity)
CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    transaction_type ENUM('earn', 'redeem', 'adjust', 'expire', 'bonus') NOT NULL,
    points INT NOT NULL COMMENT 'Points added or deducted',
    points_balance_before INT NOT NULL COMMENT 'Balance before this transaction',
    points_balance_after INT NOT NULL COMMENT 'Balance after this transaction',
    reference_type ENUM('sale', 'adjustment', 'admin', 'promotion', 'expiry') DEFAULT 'sale',
    reference_id INT NULL COMMENT 'Sale ID or related record',
    description TEXT COMMENT 'Reason for transaction',
    expires_at DATE NULL COMMENT 'When points expire',
    created_by INT NOT NULL COMMENT 'User who processed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_transaction_type (transaction_type),
    INDEX idx_created_at (created_at),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Loyalty Tier Rules (configurable tier requirements)
CREATE TABLE IF NOT EXISTS loyalty_tier_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tier_name ENUM('bronze', 'silver', 'gold', 'platinum') UNIQUE NOT NULL,
    min_points INT NOT NULL COMMENT 'Minimum points to achieve this tier',
    discount_percentage DECIMAL(5,2) DEFAULT 0.00 COMMENT 'Discount for this tier',
    points_multiplier DECIMAL(3,2) DEFAULT 1.00 COMMENT 'Points earning multiplier',
    annual_fee DECIMAL(10,2) DEFAULT 0.00,
    benefits TEXT COMMENT 'Tier benefits description',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tier_name (tier_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default tier rules
INSERT INTO loyalty_tier_rules (tier_name, min_points, discount_percentage, points_multiplier, benefits) VALUES
('bronze', 0, 0.00, 1.00, 'Basic loyalty benefits'),
('silver', 1000, 2.50, 1.10, '2.5% discount + 10% bonus points'),
('gold', 5000, 5.00, 1.25, '5% discount + 25% bonus points + priority service'),
('platinum', 15000, 10.00, 1.50, '10% discount + 50% bonus points + free delivery + dedicated support')
ON DUPLICATE KEY UPDATE tier_name=tier_name;

-- ========================================
-- 3. REPORTING & ANALYTICS TABLES
-- ========================================

-- Daily/Periodic inventory snapshots for reporting
CREATE TABLE IF NOT EXISTS inventory_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    snapshot_date DATE NOT NULL,
    total_parts INT NOT NULL,
    total_value DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Cost value',
    total_retail_value DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Selling price value',
    low_stock_count INT NOT NULL DEFAULT 0,
    out_of_stock_count INT NOT NULL DEFAULT 0,
    category_breakdown JSON COMMENT 'JSON: {category_id: count, ...}',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_snapshot_date (snapshot_date),
    UNIQUE KEY unique_daily_snapshot (snapshot_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sales reports summary table (pre-aggregated for speed)
CREATE TABLE IF NOT EXISTS sales_reports_daily (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_date DATE NOT NULL,
    total_sales INT NOT NULL DEFAULT 0,
    total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_items_sold INT NOT NULL DEFAULT 0,
    average_transaction_value DECIMAL(10,2) DEFAULT 0.00,
    top_selling_part_id INT NULL,
    top_selling_quantity INT DEFAULT 0,
    customer_type_retail INT DEFAULT 0,
    customer_type_wholesale INT DEFAULT 0,
    customer_type_garage INT DEFAULT 0,
    payment_method_cash DECIMAL(12,2) DEFAULT 0.00,
    payment_method_card DECIMAL(12,2) DEFAULT 0.00,
    payment_method_credit DECIMAL(12,2) DEFAULT 0.00,
    payment_method_bank DECIMAL(12,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (top_selling_part_id) REFERENCES parts(id) ON DELETE SET NULL,
    INDEX idx_report_date (report_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Saved reports (for custom reports)
CREATE TABLE IF NOT EXISTS saved_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_name VARCHAR(150) NOT NULL,
    report_type ENUM('sales', 'inventory', 'customers', 'suppliers', 'profit') DEFAULT 'sales',
    query_config JSON NOT NULL COMMENT 'Saved filters and parameters',
    is_scheduled BOOLEAN DEFAULT FALSE,
    schedule_frequency ENUM('daily', 'weekly', 'monthly') DEFAULT 'daily',
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_run_at TIMESTAMP NULL,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_created_by (created_by),
    INDEX idx_report_type (report_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========================================
-- 4. BULK OPERATIONS TRACKING
-- ========================================

-- Bulk operations log
CREATE TABLE IF NOT EXISTS bulk_operations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    operation_type ENUM('import', 'export', 'bulk_update', 'bulk_adjust', 'bulk_delete') NOT NULL,
    operation_name VARCHAR(150),
    file_name VARCHAR(255) NULL,
    records_processed INT DEFAULT 0,
    records_succeeded INT DEFAULT 0,
    records_failed INT DEFAULT 0,
    status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
    error_log TEXT,
    performed_by INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    FOREIGN KEY (performed_by) REFERENCES users(id),
    INDEX idx_performed_by (performed_by),
    INDEX idx_status (status),
    INDEX idx_started_at (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========================================
-- ENHANCE STOCK MOVEMENTS FOR BULK
-- ========================================

-- Add bulk operation reference to stock movements
ALTER TABLE stock_movements
ADD COLUMN reference_type ENUM('sale', 'purchase', 'adjustment', 'return', 'damaged', 'bulk_import', 'bulk_adjust') DEFAULT 'adjustment' AFTER movement_type,
ADD COLUMN bulk_operation_id INT NULL AFTER reference_number,
ADD INDEX idx_bulk_operation (bulk_operation_id);

-- ========================================
-- VEHICLE DATA SEED (Common Makes)
-- ========================================

INSERT INTO vehicle_makes (make_name, country_code) VALUES
('Toyota', 'JP'),
('Ford', 'US'),
('Honda', 'JP'),
('Nissan', 'JP'),
('Chevrolet', 'US'),
('BMW', 'DE'),
('Mercedes-Benz', 'DE'),
('Audi', 'DE'),
('Volkswagen', 'DE'),
('Hyundai', 'KR'),
('Kia', 'KR'),
('Mazda', 'JP'),
('Subaru', 'JP'),
('Mitsubishi', 'JP'),
('Jeep', 'US'),
('Lexus', 'JP'),
('Volvo', 'SE'),
('Land Rover', 'GB'),
('Jaguar', 'GB'),
('Porsche', 'DE'),
('Fiat', 'IT'),
('Renault', 'FR'),
('Peugeot', 'FR'),
('Citroën', 'FR'),
('Suzuki', 'JP'),
('Isuzu', 'JP'),
('MAN', 'DE'),
('Iveco', 'IT'),
('DAF', 'NL'),
('Scania', 'SE')
ON DUPLICATE KEY UPDATE make_name=make_name;

-- ========================================
-- SAMPLE VEHICLE MODELS
-- ========================================

-- Toyota models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Corolla', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Toyota'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Camry', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Toyota'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'RAV4', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Toyota'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Hilux', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Toyota'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- Ford models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'F-150', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Ford'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Focus', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Ford'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Explorer', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Ford'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- Honda models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Civic', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Honda'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'CR-V', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Honda'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Accord', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Honda'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- Nissan models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'Navara', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Nissan'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'X-Trail', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Nissan'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- BMW models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, '3 Series', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='BMW'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'X5', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='BMW'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- Mercedes-Benz models
INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'C-Class', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Mercedes-Benz'
ON DUPLICATE KEY UPDATE model_name=model_name;

INSERT INTO vehicle_models (make_id, model_name, years, vehicle_type) 
SELECT id, 'GLC', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Mercedes-Benz'
ON DUPLICATE KEY UPDATE model_name=model_name;

-- ========================================
-- SUMMARY
-- ========================================
-- Tables created:
-- - vehicle_makes
-- - vehicle_models  
-- - vehicle_trims
-- - part_vehicle_compatibility
-- - loyalty_transactions
-- - loyalty_tier_rules
-- - inventory_snapshots
-- - sales_reports_daily
-- - saved_reports
-- - bulk_operations
--
-- Columns added:
-- - customers: loyalty_points, loyalty_tier, points_earned_total, points_redeemed_total, loyalty_since
-- - stock_movements: reference_type, bulk_operation_id
--
-- Ready for feature implementation!
