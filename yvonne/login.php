<?php
require_once 'db.php';

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';

// Process login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $login_type = $_POST['login_type'] ?? 'staff'; // 'admin' or 'staff'
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password';
    } else {
        try {
            // Verify CSRF token
            $submitted_token = $_POST['csrf_token'] ?? '';
            if (!verify_csrf_token($submitted_token)) {
                $error = 'Invalid request. Please try again.';
            } else {
                $db = getDB();
                
                // Get user by username
                $sql = "SELECT id, username, password, email, full_name, role, status FROM users WHERE username = ?";
                $user = $db->fetchOne($sql, [$username]);
                
                if ($user) {
                    // Verify password
                    if (password_verify($password, $user['password'])) {
                        if ($user['status'] === 'active') {
                            // Regenerate session ID to prevent session fixation
                            session_regenerate_id(true);
                            
                            // Set session variables
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['full_name'] = $user['full_name'];
                            $_SESSION['email'] = $user['email'];
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['login_time'] = time();
                            
                            // Update last login
                            $sql = "UPDATE users SET last_login = NOW() WHERE id = ?";
                            $db->query($sql, [$user['id']]);
                            
                            // Log the activity
                            logActivity($user['id'], 'Login', 'User logged in successfully');
                            
                            // Redirect based on role and login type selected
                            if ($login_type === 'admin') {
                                // User selected admin login - verify they are actually an admin
                                if ($user['role'] === 'admin') {
                                    header("Location: admin.php");
                                } else {
                                    $error = 'You do not have admin access. Please select Staff login.';
                                }
                            } else {
                                // Staff login - regular users go to sell.php (staff page)
                                if ($user['role'] === 'admin') {
                                    // Admins can also login as staff - send to admin page
                                    header("Location: admin.php");
                                } else {
                                    // Regular staff go to sell.php (not dashboard)
                                    header("Location: sell.php");
                                }
                            }
                            exit();
                        } else {
                            $error = 'Your account has been suspended. Please contact administrator.';
                        }
                    } else {
                        $error = 'Invalid username or password';
                    }
                } else {
                    $error = 'Invalid username or password';
                }
            }
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            $error = 'An error occurred during login. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo SITE_NAME; ?></title>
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
            overflow: hidden;
            height: 100vh;
            position: relative;
        }

        /* Video Background Container */
        .video-background {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -2;
            overflow: hidden;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%);
        }

        /* Main video element */
        .video-background video {
            min-width: 100%;
            min-height: 100%;
            width: auto;
            height: auto;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            object-fit: cover;
            opacity: 0.5;
        }

        /* Fallback/placeholder video if no real video available */
        .video-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%);
        }

        .video-fallback .auto-parts-icon {
            font-size: 200px;
            color: rgba(255, 255, 255, 0.1);
            animation: pulse 3s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 0.1; transform: scale(1); }
            50% { opacity: 0.2; transform: scale(1.05); }
        }

        /* Dynamic background elements - floating auto parts icons */
        .floating-elements {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            pointer-events: none;
            overflow: hidden;
        }

        .floating-element {
            position: absolute;
            color: rgba(255, 255, 255, 0.03);
            font-size: 30px;
            animation: float 20s infinite linear;
        }

        @keyframes float {
            0% {
                transform: translateY(100vh) translateX(0) rotate(0deg);
                opacity: 0;
            }
            10% {
                opacity: 0.03;
            }
            90% {
                opacity: 0.03;
            }
            100% {
                transform: translateY(-100px) translateX(100px) rotate(360deg);
                opacity: 0;
            }
        }

        /* Gradient overlay */
        .gradient-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            background: linear-gradient(
                135deg,
                rgba(15, 23, 42, 0.9) 0%,
                rgba(30, 41, 59, 0.7) 50%,
                rgba(51, 65, 85, 0.8) 100%
            );
        }

        /* Login Container */
        .login-wrapper {
            position: relative;
            z-index: 10;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            width: 100%;
            max-width: 900px;
            display: flex;
            flex-wrap: wrap;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .login-image {
            flex: 1;
            min-width: 300px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.95) 0%, rgba(118, 75, 162, 0.95) 100%);
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .login-image::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .login-image .logo-placeholder {
            width: 100px;
            height: 100px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            animation: rotate 10s linear infinite;
        }

        .login-image i {
            font-size: 80px;
            margin-bottom: 20px;
            opacity: 0.9;
        }

        .login-image h2 {
            font-size: 28px;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .login-image p {
            font-size: 14px;
            opacity: 0.9;
            line-height: 1.6;
        }

        .login-form-container {
            flex: 1;
            min-width: 300px;
            padding: 40px;
        }

        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .login-header h1 {
            color: #1a1a2e;
            font-size: 24px;
            margin-bottom: 8px;
        }

        .login-header p {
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

        .input-group {
            position: relative;
        }

        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            font-size: 16px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px 12px 45px;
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

        .btn-login {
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
            position: relative;
            overflow: hidden;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: 0.5s;
        }

        .btn-login:hover::before {
            left: 100%;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .alert {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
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

        .login-type-selector {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }

        .radio-option {
            flex: 1;
            position: relative;
            cursor: pointer;
        }

        .radio-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .radio-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 20px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .radio-option input[type="radio"]:checked + .radio-label {
            border-color: #667eea;
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
        }

        .radio-option:hover .radio-label {
            border-color: #667eea;
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
        }

        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s;
        }

        .back-link a:hover {
            color: #764ba2;
        }

        /* Loading animation for video */
        .video-loading {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: white;
            font-size: 18px;
            z-index: 5;
        }

        /* Spinner */
        .spinner {
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top: 3px solid #fff;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Particles background */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
        }

        .particle {
            position: absolute;
            width: 3px;
            height: 3px;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            animation: float-particle 15s infinite linear;
        }

        @keyframes float-particle {
            0%, 100% { transform: translateY(100vh) translateX(0); opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { transform: translateY(-100vh) translateX(100px); opacity: 0; }
        }

        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
            }

            .login-image {
                padding: 30px;
            }

            .login-form-container {
                padding: 30px;
            }
        }
    </style>
</head>
<body>
    <!-- Video Background -->
    <div class="video-background">
        <div class="video-fallback">
            <i class="fas fa-tools auto-parts-icon"></i>
        </div>
        <!-- Try to load auto parts related video -->
        <video id="bgVideo" autoplay muted loop playsinline style="display: none;">
            <!-- Local placeholder - in production, replace with actual auto parts video -->
            <source src="" type="video/mp4">
        </video>
        <div class="video-loading" id="videoLoader">
            <div class="spinner"></div>
            <p>Loading background...</p>
        </div>
    </div>

    <!-- Floating Auto Parts Icons -->
    <div class="floating-elements" id="floatingElements"></div>

    <!-- Gradient Overlay -->
    <div class="gradient-overlay"></div>

    <!-- Particles -->
    <div class="particles" id="particles"></div>

    <!-- Login Wrapper -->
    <div class="login-wrapper">
        <div class="login-container">
            <div class="login-image">
                <div class="logo-placeholder">
                    <i class="fas fa-wrench" style="font-size: 50px; color: white;"></i>
                </div>
                <h2><?php echo SITE_NAME; ?></h2>
                <p>Premium inventory control and sales management system designed for auto parts specialists</p>
                <div style="margin-top: 30px; display: flex; gap: 15px; flex-wrap: wrap; justify-content: center;">
                    <div style="background: rgba(255,255,255,0.2); padding: 10px 15px; border-radius: 8px; font-size: 12px;">
                        <i class="fas fa-box-open"></i> Real-time Inventory
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 10px 15px; border-radius: 8px; font-size: 12px;">
                        <i class="fas fa-chart-line"></i> Smart Analytics
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 10px 15px; border-radius: 8px; font-size: 12px;">
                        <i class="fas fa-truck"></i> Supplier Management
                    </div>
                </div>
            </div>

            <div class="login-form-container">
                <div class="login-header">
                    <h1>Welcome Back</h1>
                    <p>Sign in to access your account</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo sanitize($error); ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php echo sanitize($success); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" id="loginForm">
                    <?php echo csrf_field(); ?>
                    
                    <div class="form-group">
                        <label>Login As</label>
                        <div class="login-type-selector">
                            <label class="radio-option">
                                <input type="radio" name="login_type" value="staff" checked>
                                <span class="radio-label">
                                    <i class="fas fa-user"></i> Staff
                                </span>
                            </label>
                            <label class="radio-option">
                                <input type="radio" name="login_type" value="admin">
                                <span class="radio-label">
                                    <i class="fas fa-user-shield"></i> Admin
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-group">
                            <i class="fas fa-user"></i>
                            <input type="text" 
                                   class="form-control" 
                                   id="username" 
                                   name="username" 
                                   placeholder="Enter your username"
                                   required
                                   autocomplete="username"
                                   value="<?php echo sanitize($_POST['username'] ?? ''); ?>">
                        </div>
                    </div>

<div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" 
                               class="form-control" 
                               id="password" 
                               name="password" 
                               placeholder="Enter your password"
                               required
                               autocomplete="current-password">
                        <span class="input-group-text toggle-password" id="togglePassword">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                </div>

                    <button type="submit" class="btn-login">
                        <i class="fas fa-sign-in-alt"></i> Sign In
                    </button>
                </form>

                <div class="extra-links" style="text-align: center; margin-top: 15px;">
                    <a href="forgot_password.php" style="color: #667eea; text-decoration: none; font-size: 14px;">
                        <i class="fas fa-key"></i> Forgot Password?
                    </a>
                </div>

                <div class="back-link">
                    <a href="index.html">
                        <i class="fas fa-arrow-left"></i> Back to Home
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Create floating auto parts elements
        function createFloatingElements() {
            const floatingContainer = document.getElementById('floatingElements');
            const icons = [
                'fas fa-tools', 'fas fa-cogs', 'fas fa-wrench', 'fas fa-bolt',
                'fas fa-car', 'fas fa-battery-full', 'fas fa-oil-can', 'fas fa-filter',
                'fas fa-tire', 'fas fa-spark-plugs', 'fas fa-radiator', 'fas fa-engine'
            ];
            
            for (let i = 0; i < 20; i++) {
                const element = document.createElement('div');
                element.className = 'floating-element';
                element.innerHTML = '<i class="' + icons[Math.floor(Math.random() * icons.length)] + '"></i>';
                element.style.left = Math.random() * 100 + '%';
                element.style.animationDelay = Math.random() * 20 + 's';
                element.style.animationDuration = (15 + Math.random() * 15) + 's';
                element.style.fontSize = (20 + Math.random() * 20) + 'px';
                floatingContainer.appendChild(element);
            }
        }

        // Create particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            for (let i = 0; i < 50; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.animationDelay = Math.random() * 15 + 's';
                particle.style.animationDuration = (10 + Math.random() * 20) + 's';
                particlesContainer.appendChild(particle);
            }
        }

        // Try to load background video
        function loadBackgroundVideo() {
            const video = document.getElementById('bgVideo');
            const loader = document.getElementById('videoLoader');
            const fallback = document.querySelector('.video-fallback');

            // Sample auto parts themed video URLs (replace with your own)
            const videoSources = [
                // You can add actual video URLs here
                // 'https://example.com/auto-parts.mp4',
            ];

            if (videoSources.length > 0) {
                video.src = videoSources[0];
                video.style.display = 'block';
                
                video.onloadeddata = function() {
                    loader.style.display = 'none';
                    fallback.style.display = 'none';
                    video.play().catch(e => {
                        console.log('Video play failed:', e);
                        loader.style.display = 'none';
                    });
                };

                video.onerror = function() {
                    console.log('Video failed to load, using fallback');
                    loader.style.display = 'none';
                    video.style.display = 'none';
                };
            } else {
                // No video sources, hide loader
                loader.style.display = 'none';
            }
        }

        // Form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                alert('Please enter both username and password');
            }
        });

        // Add enter key support
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('loginForm').submit();
            }
        });

        // Password toggle functionality
        const togglePassword = document.querySelector('#togglePassword');
        const passwordField = document.querySelector('#password');
        
        togglePassword.addEventListener('click', function () {
            // Toggle the type attribute
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);
            
            // Toggle the eye icon
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
        });

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            createFloatingElements();
            createParticles();
            loadBackgroundVideo();
        });

        // Add subtle parallax effect on mouse move
        document.addEventListener('mousemove', function(e) {
            const x = (window.innerWidth - e.pageX * 2) / 100;
            const y = (window.innerHeight - e.pageY * 2) / 100;
            const floatingElements = document.querySelectorAll('.floating-element');
            floatingElements.forEach((el, index) => {
                const speed = 0.5 + (index * 0.1);
                el.style.transform = `translate(${x * speed}px, ${y * speed}px)`;
            });
        });
    </script>
</body>
</html>