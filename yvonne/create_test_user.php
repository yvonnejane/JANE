?php
require_once 'db.php';

$db = getDB();

// Check if staff user already exists
$existing = $db->fetchOne("SELECT id FROM users WHERE username = 'staff'");
if ($existing) {
    echo "Test user 'staff' already exists.<br>";
    echo "Login with: <b>staff / staff123</b>";
} else {
    // Create test staff user
    $hash = password_hash('staff123', PASSWORD_DEFAULT);
    $db->query(
        "INSERT INTO users (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)",
        ['staff', $hash, 'staff@yvonne.com', 'Test Staff', 'salesperson', 'active']
    );
    echo "Test user created successfully!<br>";
    echo "Login with: <b>staff / staff123</b>";
}
?><
