<?php
/**
 * Fresh Database Setup Script
 * Creates a completely new database with fresh admin user
 * Run this to start fresh!
 */

require_once 'db.php';

echo "<h2>Setting up Fresh Database...</h2>";

try {
    // Get the PDO connection directly
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
    );
    
    // Create fresh database
    $pdo->exec("DROP DATABASE IF EXISTS " . DB_NAME);
    $pdo->exec("CREATE DATABASE " . DB_NAME);
    $pdo->exec("USE " . DB_NAME);
    
    echo "✅ Database created: " . DB_NAME . "<br>";
    
    // Create users table
    $pdo->exec("
        CREATE TABLE users (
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
    echo "✅ Users table created<br>";
    
    // Create admin user with password 'admin123'
    $password_hash = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute(['admin', $password_hash, 'admin@yvonne.com', 'System Administrator', 'admin', 'active']);
    echo "✅ Admin user created<br>";
    
    // Create other essential tables
    $pdo->exec("
        CREATE TABLE categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category_name VARCHAR(100) NOT NULL UNIQUE,
            description TEXT,
            parent_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_category_name (category_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE suppliers (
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
    
    $pdo->exec("
        CREATE TABLE parts (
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
            INDEX idx_part_name (part_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE customers (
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
            INDEX idx_customer_name (customer_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE sales (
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
            INDEX idx_invoice_number (invoice_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE sale_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sale_id INT NOT NULL,
            part_id INT NOT NULL,
            quantity INT NOT NULL,
            unit_price DECIMAL(10, 2) NOT NULL,
            total_price DECIMAL(10, 2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE stock_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            part_id INT NOT NULL,
            movement_type ENUM('purchase', 'sale', 'return', 'adjustment', 'damaged') NOT NULL,
            quantity INT NOT NULL,
            reference_number VARCHAR(50),
            notes TEXT,
            performed_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_part_id (part_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    $pdo->exec("
        CREATE TABLE activity_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            action VARCHAR(100) NOT NULL,
            description TEXT,
            ip_address VARCHAR(45),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    echo "✅ All tables created<br><br>";
    
    echo "<h3 style='color: green;'>🎉 Fresh database setup complete!</h3>";
    echo "<h3>Your Login Credentials:</h3>";
    echo "<ul>";
    echo "<li><strong>Username:</strong> admin</li>";
    echo "<li><strong>Password:</strong> admin123</li>";
    echo "</ul>";
    echo "<p>Go to: <a href='login.php'>http://localhost/yvonne/login.php</a></p>";
    echo "<br><strong style='color: red;'>IMPORTANT: Delete fresh_database.php after use!</strong>";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
