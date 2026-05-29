<?php
/**
 * API Setup Script - Run this once to set up API tables
 * Access via: http://localhost/yvonne/api/setup_api.php
 */

require_once '../db.php';

$db = getDB();

try {
    // Create API tokens table
    $sql = "CREATE TABLE IF NOT EXISTS api_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        token_expiry TIMESTAMP NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_used TIMESTAMP NULL,
        ip_address VARCHAR(45),
        user_agent TEXT,
        status ENUM('active', 'revoked') DEFAULT 'active',
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_token (token),
        INDEX idx_user_id (user_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    $db->query($sql);
    
    echo "API tables created successfully!<br>";
    echo "You can now use the API at: " . BASE_URL . "/api/<br>";
    echo "<br>";
    echo "Available endpoints:<br>";
    echo "- POST /api/auth/login - Login and get token<br>";
    echo "- POST /api/auth/logout - Logout (revoke token)<br>";
    echo "- GET /api/inventory - List all parts<br>";
    echo "- GET /api/inventory/{id} - Get part details<br>";
    echo "- GET /api/sales - List sales<br>";
    echo "- POST /api/sales - Create new sale<br>";
    echo "- GET /api/customers - List customers<br>";
    echo "- GET /api/categories - List categories<br>";
    echo "- GET /api/suppliers - List suppliers<br>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
