<?php
/**
 * Database Setup Script
 * Run this to create the database, tables, and admin user
 * Access: http://localhost/yvonne/setup.php
 */

$step = $_GET['step'] ?? 1;
$message = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step == 2) {
    try {
        // Get database credentials from form or use defaults
        $db_host = $_POST['db_host'] ?? 'localhost';
        $db_user = $_POST['db_user'] ?? 'root';
        $db_pass = $_POST['db_pass'] ?? '';
        $db_name = $_POST['db_name'] ?? 'yvonne_auto_parts';
        
        // Validate database name to prevent SQL injection
        // Database names can only contain alphanumeric characters and underscores
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
            throw new Exception('Invalid database name. Only letters, numbers, and underscores are allowed.');
        }
        
        // Connect without database first
        $pdo = new PDO(
            "mysql:host=" . $db_host . ";charset=utf8mb4",
            $db_user,
            $db_pass,
            array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
        );
        
        // Create database
        $pdo->exec("CREATE DATABASE IF NOT EXISTS " . $db_name);
        $pdo->exec("USE " . $db_name);
        
        // Create users table
        $pdo->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create categories table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                category_name VARCHAR(100) NOT NULL UNIQUE,
                description TEXT,
                parent_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_category_name (category_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create suppliers table
        $pdo->exec("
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
                INDEX idx_supplier_name (supplier_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create parts table
        $pdo->exec("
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
                INDEX idx_part_number (part_number),
                INDEX idx_part_name (part_name),
                INDEX idx_category (category_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create customers table
        $pdo->exec("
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
                INDEX idx_customer_name (customer_name),
                INDEX idx_customer_type (customer_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create sales table
        $pdo->exec("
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
                INDEX idx_invoice_number (invoice_number),
                INDEX idx_sale_date (sale_date),
                INDEX idx_customer (customer_id),
                INDEX idx_payment_status (payment_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create sale_items table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sale_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sale_id INT NOT NULL,
                part_id INT NOT NULL,
                quantity INT NOT NULL,
                unit_price DECIMAL(10, 2) NOT NULL,
                total_price DECIMAL(10, 2) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sale_id (sale_id),
                INDEX idx_part_id (part_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create stock_movements table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS stock_movements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                part_id INT NOT NULL,
                movement_type ENUM('purchase', 'sale', 'return', 'adjustment', 'damaged') NOT NULL,
                quantity INT NOT NULL,
                reference_number VARCHAR(50),
                notes TEXT,
                performed_by INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_part_id (part_id),
                INDEX idx_movement_type (movement_type),
                INDEX idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create activity_log table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS activity_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                action VARCHAR(100) NOT NULL,
                description TEXT,
                ip_address VARCHAR(45),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_id (user_id),
                INDEX idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create admin user
        $password_hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['admin', $password_hash, 'admin@yvonne.com', 'System Administrator', 'admin', 'active']);
        
        // Create manager user
        $password_hash = password_hash('manager123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['manager', $password_hash, 'manager@yvonne.com', 'Store Manager', 'manager', 'active']);
        
        // Create salesperson user
        $password_hash = password_hash('sales123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['sales', $password_hash, 'sales@yvonne.com', 'Sales Person', 'salesperson', 'active']);
        
        // Insert default categories
        $pdo->exec("INSERT INTO categories (category_name, description) VALUES
            ('Engine Parts', 'Parts related to engine components and systems'),
            ('Brake System', 'Brakes, pads, discs, and related components'),
            ('Electrical System', 'Batteries, alternators, starters, lights'),
            ('Suspension Parts', 'Shocks, struts, springs, bushings'),
            ('Transmission Parts', 'Gears, clutches, belts, filters'),
            ('Body Parts', 'Exterior and interior body components'),
            ('Cooling System', 'Radiators, water pumps, thermostats'),
            ('Filters', 'Oil, air, fuel, and cabin filters'),
            ('Tools & Equipment', 'Tools and diagnostic equipment'),
            ('Other', 'Miscellaneous auto parts')");
        
        // Insert sample suppliers
        $pdo->exec("INSERT INTO suppliers (supplier_name, contact_person, email, phone, city, status) VALUES
            ('Global Auto Parts Ltd', 'John Smith', 'john@globalauto.com', '+1234567890', 'New York', 'active'),
            ('Premium Components Inc', 'Sarah Johnson', 'sarah@premiumcomp.com', '+1234567891', 'Los Angeles', 'active'),
            ('Quality Parts Warehouse', 'Mike Wilson', 'mike@qualityparts.com', '+1234567892', 'Chicago', 'active'),
            ('FastTrack Supplies', 'Emily Brown', 'emily@fasttrack.com', '+1234567893', 'Houston', 'active')");
        
        // Insert sample parts
        $pdo->exec("INSERT INTO parts (part_number, part_name, description, category_id, brand, model_compatibility, supplier_id, cost_price, selling_price, quantity_in_stock, reorder_level, location_in_store, warranty_months, status) VALUES
            ('BRK-001', 'Brake Pad Set (Front)', 'Ceramic brake pads for front wheels', 2, 'Brembo', 'Universal', 1, 25.00, 45.00, 50, 15, 'A1-B1', 18, 'available'),
            ('BRK-002', 'Brake Pad Set (Rear)', 'Ceramic brake pads for rear wheels', 2, 'Brembo', 'Universal', 1, 22.00, 40.00, 45, 15, 'A1-B2', 18, 'available'),
            ('ENG-001', 'Oil Filter', 'Premium oil filter', 1, 'Mann', 'Universal', 2, 5.00, 12.00, 100, 30, 'B2-A1', 12, 'available'),
            ('ENG-002', 'Air Filter', 'High-flow air filter', 1, 'K&N', 'Universal', 2, 8.00, 18.00, 80, 25, 'B2-A2', 12, 'available'),
            ('ELC-001', 'Car Battery 12V 60AH', 'Maintenance-free car battery', 3, 'Exide', 'Universal', 3, 45.00, 85.00, 25, 10, 'C1-A1', 36, 'available')");
        
        // Insert sample customers
        $pdo->exec("INSERT INTO customers (customer_name, email, phone, city, customer_type, credit_limit, status) VALUES
            ('ABC Garage', 'abcgarage@email.com', '+254700001', 'Nairobi', 'garage', 50000.00, 'active'),
            ('Quick Fix Auto', 'quickfix@email.com', '+254700002', 'Mombasa', 'garage', 35000.00, 'active'),
            ('John Doe (Retail)', 'johndoe@email.com', '+254700003', 'Kisumu', 'retail', 0.00, 'active')");
        
        // Save settings to .env
        $env_content = "# Database Configuration
DB_HOST=$db_host
DB_NAME=$db_name
DB_USER=$db_user
DB_PASS=$db_pass

# Default User Credentials
DEFAULT_ADMIN_USER=admin
DEFAULT_ADMIN_PASS=admin123

DEFAULT_MANAGER_USER=manager
DEFAULT_MANAGER_PASS=manager123

DEFAULT_SALES_USER=sales
DEFAULT_SALES_PASS=sales123
";
        file_put_contents(__DIR__ . '/.env', $env_content);
        
        $success = true;
        $message = "Database setup completed successfully!";
        
    } catch (PDOException $e) {
        $message = "Error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup - Auto Parts System</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .setup-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            padding: 40px;
            width: 100%;
            max-width: 500px;
        }
        h1 { color: #1a1a2e; margin-bottom: 20px; text-align: center; }
        h2 { color: #333; margin-bottom: 15px; font-size: 18px; }
        p { color: #666; margin-bottom: 20px; line-height: 1.6; }
        .form-group { margin-bottom: 20px; }
        label { display: block; color: #333; font-weight: 500; margin-bottom: 8px; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        input:focus {
            outline: none;
            border-color: #667eea;
        }
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3); }
        .alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
        .alert-error { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }
        .credentials {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }
        .credentials h3 { color: #333; margin-bottom: 15px; }
        .credentials ul { list-style: none; }
        .credentials li { padding: 8px 0; border-bottom: 1px solid #e0e0e0; }
        .credentials li:last-child { border-bottom: none; }
        .credentials strong { color: #667eea; }
        .warning {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            border-left: 4px solid #ffc107;
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <?php if ($success): ?>
            <h1>✅ Setup Complete!</h1>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <div class="credentials">
                <h3>🔑 Your Login Credentials:</h3>
                <ul>
                    <li><strong>Admin:</strong> admin / admin123</li>
                    <li><strong>Manager:</strong> manager / manager123</li>
                    <li><strong>Sales:</strong> sales / sales123</li>
                </ul>
            </div>
            <p style="margin-top: 20px; text-align: center;">
                <a href="login.php" class="btn">Go to Login Page</a>
            </p>
            <div class="warning">
                <strong>⚠️ Security Warning:</strong> Delete setup.php after use!
            </div>
        <?php else: ?>
            <h1>🚀 Database Setup</h1>
            <p>Enter your MySQL database credentials to set up the Auto Parts Management System.</p>
            
            <?php if ($message): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>
            
            <form method="POST" action="?step=2">
                <input type="hidden" name="step" value="2">
                
                <div class="form-group">
                    <label for="db_host">MySQL Host</label>
                    <input type="text" id="db_host" name="db_host" value="localhost" required>
                </div>
                
                <div class="form-group">
                    <label for="db_user">MySQL Username</label>
                    <input type="text" id="db_user" name="db_user" value="root" required>
                </div>
                
                <div class="form-group">
                    <label for="db_pass">MySQL Password</label>
                    <input type="password" id="db_pass" name="db_pass" placeholder="Leave empty if no password">
                </div>
                
                <div class="form-group">
                    <label for="db_name">Database Name</label>
                    <input type="text" id="db_name" name="db_name" value="yvonne_auto_parts" required>
                </div>
                
                <button type="submit" class="btn">Setup Database</button>
            </form>
            
            <div class="warning">
                <strong>Note:</strong> Make sure XAMPP MySQL is running before clicking Setup.
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
