<?php
require_once 'db.php';

// Require authentication to access password reset
requireLogin();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Verify CSRF token
        $submitted_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($submitted_token)) {
            throw new Exception('Invalid request. Please try again.');
        }
        
        $username = sanitize($_POST['username'] ?? 'admin');
        $new_password = $_POST['new_password'] ?? '';
        
        if (empty($new_password)) {
            throw new Exception("Please enter a new password");
        }
        
        if (strlen($new_password) < 8) {
            throw new Exception("Password must be at least 8 characters");
        }
        
        // Require stronger password for admin users
        if (isAdmin() && strlen($new_password) < 8) {
            throw new Exception("Admin passwords must be at least 8 characters");
        }
        
        $db = getDB();
        
        // Check if user exists
        $sql = "SELECT id, username FROM users WHERE username = ?";
        $user = $db->fetchOne($sql, [$username]);
        
        if (!$user) {
            throw new Exception("User '$username' not found");
        }
        
        // Authorization: Only admins can reset other users' passwords
        // Regular users can only reset their own password
        $current_user = getCurrentUser();
        if ($current_user['role'] !== 'admin' && $username !== $current_user['username']) {
            throw new Exception("You can only reset your own password");
        }
        
        // Non-admin users must provide their current password
        if ($current_user['role'] !== 'admin') {
            $current_password = $_POST['current_password'] ?? '';
            if (empty($current_password)) {
                throw new Exception("Please enter your current password");
            }
            
            // Verify current password
            $sql = "SELECT password FROM users WHERE id = ?";
            $user_data = $db->fetchOne($sql, [$current_user['id']]);
            if (!password_verify($current_password, $user_data['password'])) {
                throw new Exception("Current password is incorrect");
            }
        }
        
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update the password
        $sql = "UPDATE users SET password = ? WHERE username = ?";
        $db->query($sql, [$hashed_password, $username]);
        
        $message = "Password for '$username' has been reset successfully!";
        $message_type = 'success';
        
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
    <title>Reset Password - Auto Parts System</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .reset-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            padding: 40px;
            width: 100%;
            max-width: 400px;
        }

        .reset-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .reset-header h1 {
            color: #1a1a2e;
            font-size: 24px;
            margin-bottom: 8px;
        }

        .reset-header p {
            color: #666;
            font-size: 14px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #333;
            font-weight: 500;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .btn-reset {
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
            margin-top: 10px;
        }

        .btn-reset:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .alert {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-error {
            background: #fee;
            color: #c33;
            border-left: 4px solid #c33;
        }

        .alert-success {
            background: #efe;
            color: #3c3;
            border-left: 4px solid #3c3;
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
        }

        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-header">
            <h1>Reset Password</h1>
            <p>Enter a new password for your account</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo sanitize($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="username">Username</label>
                <?php if (isAdmin()): ?>
                <input type="text" 
                       class="form-control" 
                       id="username" 
                       name="username" 
                       placeholder="Enter username to reset"
                       value="<?php echo sanitize($_POST['username'] ?? ''); ?>">
                <small style="color: #666;">Admins can reset any user. Regular users can only reset their own password.</small>
                <?php else: ?>
                <input type="text" 
                       class="form-control" 
                       id="username" 
                       name="username" 
                       value="<?php echo sanitize($_SESSION['username']); ?>" 
                       readonly>
                <?php endif; ?>
            </div>

            <?php if (!isAdmin()): ?>
            <div class="form-group">
                <label for="current_password">Current Password</label>
                <div class="input-group">
                    <input type="password" 
                           class="form-control" 
                           id="current_password" 
                           name="current_password" 
                           placeholder="Enter your current password"
                           required>
                    <span class="input-group-text toggle-password" id="toggleCurrentPassword">
                        <i class="fas fa-eye"></i>
                    </span>
                </div>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="new_password">New Password</label>
                <div class="input-group">
                    <input type="password" 
                           class="form-control" 
                           id="new_password" 
                           name="new_password" 
                           placeholder="Enter new password"
                           required
                           minlength="8">
                    <span class="input-group-text toggle-password" id="toggleNewPassword">
                        <i class="fas fa-eye"></i>
                    </span>
                </div>
            </div>

            <button type="submit" class="btn-reset">
                <i class="fas fa-key"></i> Reset Password
            </button>
        </form>

        <div class="back-link">
            <a href="login.php">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        </div>
    </div>
    
    <script>
        // Password toggle functionality for current password (if shown)
        <?php if (!isAdmin()): ?>
        const toggleCurrentPassword = document.querySelector('#toggleCurrentPassword');
        const currentPasswordField = document.querySelector('#current_password');
        
        toggleCurrentPassword.addEventListener('click', function () {
            // Toggle the type attribute
            const type = currentPasswordField.getAttribute('type') === 'password' ? 'text' : 'password';
            currentPasswordField.setAttribute('type', type);
            
            // Toggle the eye icon
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
        });
        <?php endif; ?>
        
        // Password toggle functionality for new password
        const toggleNewPassword = document.querySelector('#toggleNewPassword');
        const newPasswordField = document.querySelector('#new_password');
        
        toggleNewPassword.addEventListener('click', function () {
            // Toggle the type attribute
            const type = newPasswordField.getAttribute('type') === 'password' ? 'text' : 'password';
            newPasswordField.setAttribute('type', type);
            
            // Toggle the eye icon
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>
