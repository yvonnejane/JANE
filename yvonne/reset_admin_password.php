<?php
/**
 * Reset Admin Password Script
 * 
 * Access this file directly to reset the admin password:
 * http://localhost/yvonne/reset_admin_password.php
 * 
 * WARNING: Remove this file after use for security!
 */

require_once 'db.php';

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($new_password) || strlen($new_password) < 6) {
            throw new Exception("Password must be at least 6 characters long");
        }
        
        if ($new_password !== $confirm_password) {
            throw new Exception("Passwords do not match");
        }
        
        $db = getDB();
        
        // Check if admin user exists
        $sql = "SELECT id, username FROM users WHERE role = 'admin' LIMIT 1";
        $admin = $db->fetchOne($sql);
        
        if (!$admin) {
            // Create admin user if doesn't exist
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (username, password, email, full_name, role, status) 
                    VALUES ('admin', ?, 'admin@yvonne.com', 'System Administrator', 'admin', 'active')";
            $db->query($sql, [$hashed_password]);
            $message = "Admin user created! Username: admin, Password: (the one you entered)";
            $message_type = 'success';
        } else {
            // Update existing admin password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $sql = "UPDATE users SET password = ?, status = 'active' WHERE role = 'admin' LIMIT 1";
            $db->query($sql, [$hashed_password]);
            $message = "Admin password reset successfully! Username: " . $admin['username'];
            $message_type = 'success';
        }
        
    } catch (Exception $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Admin Password - <?php echo SITE_NAME; ?></title>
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
        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            padding: 40px;
            width: 100%;
            max-width: 450px;
        }
        .header { text-align: center; margin-bottom: 30px; }
        .header h1 { color: #1a1a2e; font-size: 24px; margin-bottom: 8px; }
        .header p { color: #666; font-size: 14px; }
        .alert {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-error { background: #fee; color: #c33; border-left: 4px solid #c33; }
        .alert-success { background: #efe; color: #3c3; border-left: 4px solid #3c3; }
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; color: #333; font-weight: 500; margin-bottom: 8px; font-size: 14px;
        }
        .form-control {
            width: 100%; padding: 12px 15px; border: 2px solid #e0e0e0;
            border-radius: 10px; font-size: 14px; background: #f8f9fa;
        }
        .form-control:focus { outline: none; border-color: #667eea; background: white; }
        .btn {
            width: 100%; padding: 14px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white; border: none; border-radius: 10px; font-size: 16px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3); }
        .warning {
            background: #fff3cd; color: #856404; padding: 12px; border-radius: 10px;
            margin-bottom: 20px; font-size: 13px; border-left: 4px solid #ffc107;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Reset Admin Password</h1>
            <p>Set a new password for admin access</p>
        </div>
        
        <div class="warning">
            <strong>Security Warning:</strong> Delete this file (reset_admin_password.php) immediately after use!
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="new_password">New Password</label>
                <input type="password" class="form-control" id="new_password" name="new_password" 
                       required minlength="6" placeholder="Enter new password (min 6 chars)">
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                       required minlength="6" placeholder="Confirm new password">
            </div>
            
            <button type="submit" class="btn">Reset Password</button>
        </form>
        
        <div style="text-align: center; margin-top: 20px;">
            <a href="login.php" style="color: #667eea; text-decoration: none; font-size: 14px;">
                ← Back to Login
            </a>
        </div>
    </div>
</body>
</html>
