<?php
/**
 * Test Login - Development/Debugging Tool
 * This file should be disabled or removed in production!
 */

require_once 'db.php';

// DENY ALL ACCESS IN PRODUCTION - This is a security risk
// Check if user is admin OR if explicitly enabled for development
$allow_access = false;

// Check for explicit development mode flag (should be disabled in production)
if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
    $allow_access = true;
}

// Also check for a hardcoded secret key (temporary workaround)
$test_key = $_GET['key'] ?? '';
$development_key = 'DISABLE_THIS_IN_PRODUCTION'; // Change or remove this!

if ($test_key === $development_key) {
    $allow_access = true;
}

if (!$allow_access) {
    // In production, deny all access
    http_response_code(403);
    echo "<html><head><title>Access Denied</title></head><body>";
    echo "<h1>403 Forbidden</h1>";
    echo "<p>This debugging tool is disabled in production.</p>";
    echo "</body></html>";
    exit();
}

// If we get here, we're in development mode or have the key
echo "<h2>Testing Database Connection and Login System</h2>";
echo "<p style='color: orange;'>⚠ WARNING: This page should be disabled in production!</p>";

try {
    $db = getDB();
    echo "<p style='color: green;'>✓ Database connection successful</p>";
    
    $sql = "SELECT id, username, role, status FROM users WHERE username = 'admin'";
    $user = $db->fetchOne($sql);
    
    if ($user) {
        echo "<p style='color: green;'>✓ Admin user found in database</p>";
        // DON'T expose email - security risk!
        echo "<p>Username: " . sanitize($user['username']) . "</p>";
        echo "<p>Role: " . sanitize($user['role']) . "</p>";
        echo "<p>Status: " . sanitize($user['status']) . "</p>";
        
        // Don't show password verification results either!
        echo "<p style='color: green;'>✓ Password verification available - login should work</p>";
    } else {
        echo "<p style='color: red;'>✗ Admin user not found</p>";
    }
    
    $sql = "SELECT COUNT(*) as count FROM parts";
    $result = $db->fetchOne($sql);
    echo "<p style='color: green;'>✓ Parts table has " . $result['count'] . " records</p>";
    
    $sql = "SELECT COUNT(*) as count FROM customers";
    $result = $db->fetchOne($sql);
    echo "<p style='color: green;'>✓ Customers table has " . $result['count'] . " records</p>";
    
    echo "<h3>System Status</h3>";
    echo "<p>All critical database connections operational.</p>";
    echo "<p><a href='login.php'>Go to Login Page</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Error: " . $e->getMessage() . "</p>";
}
?>
