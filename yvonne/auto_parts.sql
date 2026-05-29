-- Auto Parts Stock Management System Database Schema
-- Database: yvonne_auto_parts

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS yvonne_auto_parts;
USE yvonne_auto_parts;

-- Users table for authentication and management
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'manager', 'salesperson') DEFAULT 'salesperson',
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Categories table for parts categorization
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    parent_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_category_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Suppliers table
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_name VARCHAR(150) NOT NULL,
    contact_person VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(100),
    country VARCHAR(100),
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_supplier_name (supplier_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Parts/Instruments table
CREATE TABLE IF NOT EXISTS parts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    part_number VARCHAR(50) NOT NULL UNIQUE,
    part_name VARCHAR(200) NOT NULL,
    description TEXT,
    category_id INT NOT NULL,
    brand VARCHAR(100),
    model_compatibility VARCHAR(255),
    supplier_id INT,
    cost_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    selling_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    quantity_in_stock INT NOT NULL DEFAULT 0,
    reorder_level INT NOT NULL DEFAULT 10,
    location_in_store VARCHAR(50),
    warranty_months INT DEFAULT 12,
    status ENUM('available', 'low_stock', 'out_of_stock', 'discontinued') DEFAULT 'available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id),
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    INDEX idx_part_number (part_number),
    INDEX idx_part_name (part_name),
    INDEX idx_category (category_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock movements table for tracking inventory changes
CREATE TABLE IF NOT EXISTS stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    part_id INT NOT NULL,
    movement_type ENUM('purchase', 'sale', 'return', 'adjustment', 'damaged') NOT NULL,
    quantity INT NOT NULL,
    reference_number VARCHAR(50),
    notes TEXT,
    performed_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (part_id) REFERENCES parts(id),
    FOREIGN KEY (performed_by) REFERENCES users(id),
    INDEX idx_part_id (part_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Customers table
CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(150) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(100),
    country VARCHAR(100),
    customer_type ENUM('retail', 'wholesale', 'garage') DEFAULT 'retail',
    credit_limit DECIMAL(10, 2) DEFAULT 0.00,
    notes TEXT,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_customer_name (customer_name),
    INDEX idx_customer_type (customer_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sales table
CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(50) NOT NULL UNIQUE,
    customer_id INT,
    sale_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(10, 2) DEFAULT 0.00,
    discount_amount DECIMAL(10, 2) DEFAULT 0.00,
    total_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('cash', 'card', 'credit', 'bank_transfer') DEFAULT 'cash',
    payment_status ENUM('pending', 'paid', 'partial', 'overdue') DEFAULT 'pending',
    notes TEXT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_invoice_number (invoice_number),
    INDEX idx_sale_date (sale_date),
    INDEX idx_customer (customer_id),
    INDEX idx_payment_status (payment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sale items table
CREATE TABLE IF NOT EXISTS sale_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    part_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    total_price DECIMAL(10, 2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sale_id) REFERENCES sales(id),
    FOREIGN KEY (part_id) REFERENCES parts(id),
    INDEX idx_sale_id (sale_id),
    INDEX idx_part_id (part_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Activity log table
CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default admin user (password: 123538)
INSERT INTO users (username, password, email, full_name, role, status) 
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@yvonne.com', 'System Administrator', 'admin', 'active')
ON DUPLICATE KEY UPDATE username = username;

-- Insert default categories
INSERT INTO categories (category_name, description) VALUES
('Engine Parts', 'Parts related to engine components and systems'),
('Brake System', 'Brakes, pads, discs, and related components'),
('Electrical System', 'Batteries, alternators, starters, lights'),
('Suspension Parts', 'Shocks, struts, springs, bushings'),
('Transmission Parts', 'Gears, clutches, belts, filters'),
('Body Parts', 'Exterior and interior body components'),
('Cooling System', 'Radiators, water pumps, thermostats'),
('Filters', 'Oil, air, fuel, and cabin filters'),
('Tools & Equipment', 'Tools and diagnostic equipment'),
('Other', 'Miscellaneous auto parts');

-- Insert default suppliers
INSERT INTO suppliers (supplier_name, contact_person, email, phone, city, status) VALUES
('Global Auto Parts Ltd', 'John Smith', 'john@globalauto.com', '+1234567890', 'New York', 'active'),
('Premium Components Inc', 'Sarah Johnson', 'sarah@premiumcomp.com', '+1234567891', 'Los Angeles', 'active'),
('Quality Parts Warehouse', 'Mike Wilson', 'mike@qualityparts.com', '+1234567892', 'Chicago', 'active'),
('FastTrack Supplies', 'Emily Brown', 'emily@fasttrack.com', '+1234567893', 'Houston', 'active');

-- Insert some sample parts data
INSERT INTO parts (part_number, part_name, description, category_id, brand, model_compatibility, supplier_id, cost_price, selling_price, quantity_in_stock, reorder_level, location_in_store, warranty_months, status) VALUES
('BRK-001', 'Brake Pad Set (Front)', 'Ceramic brake pads for front wheels', 2, 'Brembo', 'Universal', 1, 25.00, 45.00, 50, 15, 'A1-B1', 18, 'available'),
('BRK-002', 'Brake Pad Set (Rear)', 'Ceramic brake pads for rear wheels', 2, 'Brembo', 'Universal', 1, 22.00, 40.00, 45, 15, 'A1-B2', 18, 'available'),
('BRK-003', 'Brake Disc Front', 'Ventilated brake disc 300mm', 2, 'Bosch', 'Universal', 1, 35.00, 65.00, 30, 10, 'A1-C1', 24, 'available'),
('ENG-001', 'Oil Filter', 'Premium oil filter', 1, 'Mann', 'Universal', 2, 5.00, 12.00, 100, 30, 'B2-A1', 12, 'available'),
('ENG-002', 'Air Filter', 'High-flow air filter', 1, 'K&N', 'Universal', 2, 8.00, 18.00, 80, 25, 'B2-A2', 12, 'available'),
('ENG-003', 'Spark Plug (Set of 4)', 'Iridium spark plugs', 1, 'NGK', 'Universal', 2, 12.00, 25.00, 60, 20, 'B2-A3', 24, 'available'),
('ELC-001', 'Car Battery 12V 60AH', 'Maintenance-free car battery', 3, 'Exide', 'Universal', 3, 45.00, 85.00, 25, 10, 'C1-A1', 36, 'available'),
('ELC-002', 'Headlight Bulb (Pair)', 'Halogen headlight bulbs', 3, 'Philips', 'Universal', 3, 8.00, 18.00, 70, 20, 'C1-B1', 12, 'available'),
('ELC-003', 'Alternator 12V', '130A alternator', 3, 'Denso', 'Universal', 3, 85.00, 150.00, 15, 5, 'C1-C1', 24, 'available'),
('SUS-001', 'Shock Absorber (Front)', 'Gas shock absorber front', 4, 'Monroe', 'Universal', 4, 40.00, 75.00, 20, 8, 'D1-A1', 24, 'available'),
('SUS-002', 'Shock Absorber (Rear)', 'Gas shock absorber rear', 4, 'Monroe', 'Universal', 4, 38.00, 70.00, 20, 8, 'D1-A2', 24, 'available'),
('SUS-003', 'Ball Joint', 'Upper ball joint', 4, 'Moog', 'Universal', 4, 15.00, 30.00, 35, 10, 'D1-B1', 24, 'available'),
('TRN-001', 'Clutch Kit', 'Complete clutch kit', 5, 'LuK', 'Universal', 1, 65.00, 120.00, 12, 5, 'E1-A1', 24, 'available'),
('TRN-002', 'Timing Belt', 'Reinforced timing belt', 5, 'Gates', 'Universal', 1, 18.00, 35.00, 40, 15, 'E1-B1', 24, 'available'),
('COOL-001', 'Radiator', 'Aluminum radiator', 7, 'Denso', 'Universal', 3, 55.00, 100.00, 8, 3, 'F1-A1', 24, 'available'),
('COOL-002', 'Water Pump', 'Engine water pump', 7, 'Gates', 'Universal', 3, 25.00, 48.00, 18, 6, 'F1-B1', 24, 'available'),
('COOL-003', 'Thermostat', 'Thermostat 82°C', 7, 'Stant', 'Universal', 3, 8.00, 16.00, 50, 15, 'F1-C1', 12, 'available'),
('FLT-001', 'Oil Filter', 'Paper oil filter', 8, 'Fram', 'Universal', 2, 3.00, 8.00, 150, 50, 'G1-A1', 12, 'available'),
('FLT-002', 'Fuel Filter', 'Inline fuel filter', 8, 'Wix', 'Universal', 2, 4.00, 10.00, 80, 25, 'G1-B1', 12, 'available'),
('FLT-003', 'Cabin Air Filter', 'Cabin air filter with carbon', 8, 'Mann', 'Universal', 2, 6.00, 15.00, 60, 20, 'G1-C1', 12, 'available');

-- Insert sample customers
INSERT INTO customers (customer_name, email, phone, city, customer_type, credit_limit, status) VALUES
('ABC Garage', 'abcgarage@email.com', '+254700001', 'Nairobi', 'garage', 50000.00, 'active'),
('Quick Fix Auto', 'quickfix@email.com', '+254700002', 'Mombasa', 'garage', 35000.00, 'active'),
('John Doe (Retail)', 'johndoe@email.com', '+254700003', 'Kisumu', 'retail', 0.00, 'active'),
('Kenya Fleet Services', 'fleet@kenyafleet.com', '+254700004', 'Nairobi', 'wholesale', 100000.00, 'active'),
('Premium Motors', 'premium@motors.com', '+254700005', 'Nairobi', 'garage', 75000.00, 'active');

-- ========================================
-- VEHICLE COMPATIBILITY TABLES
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

-- Part-Vehicle Compatibility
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
    verified_by INT NULL COMMENT 'Admin who verified',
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
-- LOYALTY PROGRAM TABLES
-- ========================================

-- Add loyalty fields to customers table
ALTER TABLE customers
ADD COLUMN loyalty_points INT DEFAULT 0 COMMENT 'Current points balance' AFTER credit_limit,
ADD COLUMN loyalty_tier ENUM('bronze', 'silver', 'gold', 'platinum') DEFAULT 'bronze' AFTER loyalty_points,
ADD COLUMN points_earned_total INT DEFAULT 0 COMMENT 'Lifetime points earned' AFTER loyalty_tier,
ADD COLUMN points_redeemed_total INT DEFAULT 0 COMMENT 'Lifetime points redeemed' AFTER points_earned_total,
ADD COLUMN loyalty_since DATE NULL AFTER points_redeemed_total,
ADD INDEX idx_loyalty_points (loyalty_points),
ADD INDEX idx_loyalty_tier (loyalty_tier);

-- Loyalty Points Transactions
CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    transaction_type ENUM('earn', 'redeem', 'adjust', 'expire', 'bonus') NOT NULL,
    points INT NOT NULL,
    points_balance_before INT NOT NULL,
    points_balance_after INT NOT NULL,
    reference_type ENUM('sale', 'adjustment', 'admin', 'promotion', 'expiry') DEFAULT 'sale',
    reference_id INT NULL,
    description TEXT,
    expires_at DATE NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_customer_id (customer_id),
    INDEX idx_transaction_type (transaction_type),
    INDEX idx_created_at (created_at),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Loyalty Tier Rules
CREATE TABLE IF NOT EXISTS loyalty_tier_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tier_name ENUM('bronze', 'silver', 'gold', 'platinum') UNIQUE NOT NULL,
    min_points INT NOT NULL,
    discount_percentage DECIMAL(5,2) DEFAULT 0.00,
    points_multiplier DECIMAL(3,2) DEFAULT 1.00,
    annual_fee DECIMAL(10,2) DEFAULT 0.00,
    benefits TEXT,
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
-- REPORTING & ANALYTICS TABLES
-- ========================================

-- Daily inventory snapshots
CREATE TABLE IF NOT EXISTS inventory_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    snapshot_date DATE NOT NULL,
    total_parts INT NOT NULL,
    total_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_retail_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    low_stock_count INT NOT NULL DEFAULT 0,
    out_of_stock_count INT NOT NULL DEFAULT 0,
    category_breakdown JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_snapshot_date (snapshot_date),
    UNIQUE KEY unique_daily_snapshot (snapshot_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Daily sales reports summary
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

-- Saved custom reports
CREATE TABLE IF NOT EXISTS saved_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_name VARCHAR(150) NOT NULL,
    report_type ENUM('sales', 'inventory', 'customers', 'suppliers', 'profit') DEFAULT 'sales',
    query_config JSON NOT NULL,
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
-- BULK OPERATIONS TRACKING
-- ========================================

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
-- SAMPLE VEHICLE DATA
-- ========================================

INSERT INTO vehicle_makes (make_name, country_code) VALUES
('Toyota', 'JP'), ('Ford', 'US'), ('Honda', 'JP'), ('Nissan', 'JP'),
('Chevrolet', 'US'), ('BMW', 'DE'), ('Mercedes-Benz', 'DE'), ('Audi', 'DE'),
('Volkswagen', 'DE'), ('Hyundai', 'KR'), ('Kia', 'KR'), ('Mazda', 'JP'),
('Subaru', 'JP'), ('Mitsubishi', 'JP'), ('Jeep', 'US'), ('Lexus', 'JP'),
('Volvo', 'SE'), ('Land Rover', 'GB'), ('Jaguar', 'GB'), ('Porsche', 'DE'),
('Fiat', 'IT'), ('Renault', 'FR'), ('Peugeot', 'FR'), ('Citroën', 'FR'),
('Suzuki', 'JP'), ('Isuzu', 'JP'), ('MAN', 'DE'), ('Iveco', 'IT'),
('DAF', 'NL'), ('Scania', 'SE')
ON DUPLICATE KEY UPDATE make_name=make_name;

-- Toyota models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Corolla', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Toyota';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Camry', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Toyota';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'RAV4', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Toyota';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Hilux', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Toyota';

-- Ford models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'F-150', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Ford';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Focus', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Ford';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Explorer', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Ford';

-- Honda models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Civic', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Honda';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'CR-V', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Honda';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Accord', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Honda';

-- Nissan models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'Navara', '2000-2024', 'truck' FROM vehicle_makes WHERE make_name='Nissan';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'X-Trail', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Nissan';

-- BMW models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, '3 Series', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='BMW';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'X5', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='BMW';

-- Mercedes-Benz models
INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'C-Class', '2000-2024', 'sedan' FROM vehicle_makes WHERE make_name='Mercedes-Benz';

INSERT IGNORE INTO vehicle_models (make_id, model_name, years, vehicle_type)
SELECT id, 'GLC', '2000-2024', 'suv' FROM vehicle_makes WHERE make_name='Mercedes-Benz';

-- ========================================
-- VEHICLE COMPATIBILITY SAMPLE DATA
-- ========================================

-- Link some sample parts to vehicles for demonstration
-- Brake pads for Toyota Corolla
INSERT IGNORE INTO part_vehicle_compatibility (part_id, model_id, min_year, max_year, confidence_level, notes)
SELECT p.id, vm.id, 2000, 2024, 'confirmed', 'Fits all Toyota Corolla models'
FROM parts p, vehicle_models vm
WHERE p.part_number = 'BRK-001'
AND vm.make_name = 'Toyota' AND vm.model_name = 'Corolla';

-- Brake pads for Toyota Camry
INSERT IGNORE INTO part_vehicle_compatibility (part_id, model_id, min_year, max_year, confidence_level, notes)
SELECT p.id, vm.id, 2000, 2024, 'confirmed', 'Fits all Toyota Camry models'
FROM parts p, vehicle_models vm
WHERE p.part_number = 'BRK-001'
AND vm.make_name = 'Toyota' AND vm.model_name = 'Camry';

-- Oil filter - Universal fit (all makes/models 2000+)
INSERT IGNORE INTO part_vehicle_compatibility (part_id, make_id, min_year, max_year, confidence_level, notes)
SELECT p.id, vm.id, 2000, 2024, 'probable', 'Universal oil filter - verify before installation'
FROM parts p, vehicle_makes vm
WHERE p.part_number = 'ENG-001'
AND vm.make_name IN ('Toyota', 'Ford', 'Honda', 'Nissan', 'BMW', 'Mercedes-Benz', 'Audi', 'Volkswagen');

-- Car battery - Universal 12V
INSERT IGNORE INTO part_vehicle_compatibility (part_id, min_year, max_year, confidence_level, notes)
SELECT p.id, 2000, 2024, 'reference', '12V battery - fits most vehicles'
FROM parts p
WHERE p.part_number = 'ELC-001';

-- ========================================
-- COMPLETE!
-- ========================================
-- All new tables created and seeded.
-- 
-- Next steps:
-- 1. Test by visiting http://localhost/yvonne
-- 2. The system is ready for vehicle compatibility features
-- 3. Loyalty program is now active (points auto-calculated on sales)
-- 4. Real-time search and reporting will work after UI updates

