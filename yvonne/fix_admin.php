<?php
/**
 * Fix Admin Login Script
 * Run this once to reset the admin password to: admin123
 * Then delete this file after use!
 */

require_once 'db.php';

$new_password = 'admin123';
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

echo "Generated hash: " . $hashed_password . "<br><br>";

try {
    $db = getDB();
    
    // Check if admin exists
    $sql = "SELECT id, username FROM users WHERE username = 'admin'";
    $admin = $db->fetchOne($sql);
    
    if ($admin) {
        // Update existing admin password
        $sql = "UPDATE users SET password = ? WHERE username = 'admin'";
        $db->query($sql, [$hashed_password]);
        echo "✅ Admin password updated successfully!<br>";
        echo "Login with:<br>";
        echo "- Username: <strong>admin</strong><br>";
        echo "- Password: <strong>admin123</strong><br>";
    } else {
        // Create new admin user
        $sql = "INSERT INTO users (username, password, email, full_name, role, status) 
                VALUES ('admin', ?, 'admin@yvonne.com', 'System Administrator', 'admin', 'active')";
        $db->query($sql, [$hashed_password]);
        echo "✅ New admin user created successfully!<br>";
        echo "Login with:<br>";
        echo "- Username: <strong>admin</strong><br>";
        echo "- Password: <strong>admin123</strong><br>";
    }
    
    // Verify the password works
    echo "<br>Verifying password...<br>";
    $sql = "SELECT password FROM users WHERE username = 'admin'";
    $user = $db->fetchOne($sql);
    
    if (password_verify($new_password, $user['password'])) {
        echo "✅ Password verification PASSED!";
    } else {
        echo "❌ Password verification FAILED!";
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

echo "<br><br><strong>IMPORTANT: Delete this file (fix_admin.php) after use for security!</strong>";
?>
