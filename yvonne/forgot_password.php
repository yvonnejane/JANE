<?php
/**
 * Forgot Password Reset Tool
 * Allows users to reset their password without being logged in
 * Access: http://localhost/yvonne/forgot_password.php
 */

require_once 'db.php';

// Load PASSWORD_RESET_SECRET from environment variables
function getPasswordResetSecret() {
    // Try to load from .env file if not already loaded
    if (!getenv('PASSWORD_RESET_SECRET') && file_exists(__DIR__ . '/.env')) {
        $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '#') === 0) continue;
            if (strpos($line, 'PASSWORD_RESET_SECRET=') === 0) {
                list($key, $value) = explode('=', $line, 2);
                $_ENV['PASSWORD_RESET_SECRET'] = trim($value);
                break;
            }
        }
    }
    return getenv('PASSWORD_RESET_SECRET') ?: 'yvonne_secure_reset_key_2024';
}

$message = '';
$message_type = '';
$show_form = true;

// Rate limiting - check number of attempts in last 15 minutes
$max_attempts = 5;
$lockout_time = 900; // 15 minutes

// Session is already started in db.php, so just initialize the array if needed
if (!isset($_SESSION['reset_attempts'])) {
    $_SESSION['reset_attempts'] = [];
}

// Clean old attempts
$now = time();
$_SESSION['reset_attempts'] = array_filter($_SESSION['reset_attempts'], function($timestamp) use ($now, $lockout_time) {
    return ($now - $timestamp) < $lockout_time;
});

// Check if locked out
$attempts = count($_SESSION['reset_attempts']);
if ($attempts >= $max_attempts) {
    $message = 'Too many password reset attempts. Please try again in 15 minutes.';
    $message_type = 'error';
    $show_form = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Verify CSRF token
        $submitted_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($submitted_token)) {
            throw new Exception('Invalid request. Please try again.');
        }
        
        // Verify secret key for additional security
        $secret_key = $_POST['secret_key'] ?? '';
        $expected_secret = getPasswordResetSecret();
        
        if ($secret_key !== $expected_secret) {
            // Record failed attempt for rate limiting
            $_SESSION['reset_attempts'][] = time();
            throw new Exception('Invalid secret key. Contact administrator for the reset key.');
        }
        
        $username = sanitize($_POST['username'] ?? '');
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($username)) {
            throw new Exception("Please enter your username");
        }
        
        if (empty($new_password)) {
            throw new Exception("Please enter a new password");
        }
        
        if (strlen($new_password) < 8) {
            throw new Exception("Password must be at least 8 characters");
        }
        
        if ($new_password !== $confirm_password) {
            throw new Exception("Passwords do not match");
        }
        
        $db = getDB();
        
        // Check if user exists
        $sql = "SELECT id, username, email FROM users WHERE username = ?";
        $user = $db->fetchOne($sql, [$username]);
        
        if (!$user) {
            throw new Exception("User '$username' not found. Please check your username.");
        }
        
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update the password
        $sql = "UPDATE users SET password = ? WHERE username = ?";
        $db->query($sql, [$hashed_password, $username]);
        
        $message = "Password for '$username' has been reset successfully!";
        $message_type = 'success';
        $show_form = false;
        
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
    <title>Forgot Password - Auto Parts System</title>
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
            max-width: 450px;
        }

        .reset-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .reset-header h1 {
            color: #1a1a2e;
            font-size: 28px;
            margin-bottom: 8px;
        }

        .reset-header p {
            color: #666;
            font-size: 14px;
        }

        .reset-header .icon {
            font-size: 48px;
            margin-bottom: 15px;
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

        .form-hint {
            font-size: 12px;
            color: #888;
            margin-top: 5px;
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

        .back-link a:hover {
            text-decoration: underline;
        }

        .security-notice {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            color: #856404;
        }

        .success-icon {
            color: #28a745;
            font-size: 64px;
            text-align: center;
            display: block;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <?php if ($show_form): ?>
        <div class="reset-header">
            <div class="icon">🔐</div>
            <h1>Reset Password</h1>
            <p>Enter your username and a new password</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo sanitize($message); ?>
            </div>
        <?php endif; ?>

        <div class="security-notice">
            <strong>⚠️ Security Notice:</strong> This tool is for administrative password reset only. 
            You need the secret key provided by your system administrator.
        </div>

        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="secret_key">Secret Key (Required)</label>
                <input type="password" 
                       class="form-control" 
                       id="secret_key" 
                       name="secret_key" 
                       placeholder="Enter administrator secret key"
                       required>
                <div class="form-hint">Contact your system administrator for this key</div>
            </div>

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" 
                       class="form-control" 
                       id="username" 
                       name="username" 
                       placeholder="Enter your username"
                       required
                       value="<?php echo sanitize($_POST['username'] ?? ''); ?>">
            </div>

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
                <div class="form-hint">Minimum 8 characters</div>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm New Password</label>
                <div class="input-group">
                    <input type="password"
                           class="form-control"
                           id="confirm_password"
                           name="confirm_password"
                           placeholder="Confirm new password"
                           required
                           minlength="8">
                    <span class="input-group-text toggle-password" id="toggleConfirmPassword">
                        <i class="fas fa-eye"></i>
                    </span>
                </div>
            </div>

            <button type="submit" class="btn-reset">
                🔑 Reset Password
            </button>
        </form>

        <?php else: ?>
        <div class="reset-header">
            <span class="success-icon">✓</span>
            <h1>Password Reset Complete!</h1>
            <p>Your password has been successfully reset</p>
        </div>

        <div class="alert alert-success">
            <?php echo sanitize($message); ?>
        </div>

        <div style="text-align: center; margin-top: 20px;">
            <a href="login.php" class="btn-reset" style="display: inline-block; text-decoration: none; width: auto; padding: 14px 40px;">
                🚪 Go to Login
            </a>
        </div>
        <?php endif; ?>

        <div class="back-link">
            <a href="login.php">
                ← Back to Login
            </a>
        </div>
    </div>
    
    <script>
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

        // Password toggle functionality for confirm password
        const toggleConfirmPassword = document.querySelector('#toggleConfirmPassword');
        const confirmPasswordField = document.querySelector('#confirm_password');
        
        toggleConfirmPassword.addEventListener('click', function () {
            // Toggle the type attribute
            const type = confirmPasswordField.getAttribute('type') === 'password' ? 'text' : 'password';
            confirmPasswordField.setAttribute('type', type);
            
            // Toggle the eye icon
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>
