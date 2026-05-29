<?php
require_once 'db.php';
?>
<!DOCTYPE html>
<html>
<head><title>Admin Environment Check</title></head>
<body style="font-family: monospace; background: #f0f0f0; padding: 20px;">
    <h1>Environment Check for ADMIN_PANEL_PASSWORD</h1>
    
    <h2>What admin.php sees:</h2>
    <pre>
getenv('ADMIN_PANEL_PASSWORD'): <?php echo var_export(getenv('ADMIN_PANEL_PASSWORD'), true); ?>
_ENV['ADMIN_PANEL_PASSWORD']: <?php echo var_export($_ENV['ADMIN_PANEL_PASSWORD'] ?? 'NOT SET', true); ?>
Computed $admin_panel_password: <?php 
    $pwd = getenv('ADMIN_PANEL_PASSWORD') ?: ($_ENV['ADMIN_PANEL_PASSWORD'] ?? 'yvonne2024');
    echo var_export($pwd, true); 
    echo " (len=" . strlen($pwd) . ")";
?>
    </pre>

    <h2>.env file contents:</h2>
    <pre><?php 
if (file_exists('.env')) {
    highlight_string(file_get_contents('.env'));
} else {
    echo ".env file not found!";
}
?></pre>

    <h2>Session info:</h2>
    <pre>
Session ID: <?php echo session_id(); ?>
admin_panel_verified: <?php echo var_export($_SESSION['admin_panel_verified'] ?? 'NOT SET', true); ?>
csrf_token: <?php echo var_export($_SESSION['csrf_token'] ?? 'NOT SET', true); ?>
    </pre>

    <h2>Test Password Comparison:</h2>
    <form method="POST" action="admin.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="verify_password">
        <label>Enter password to test:</label><br>
        <input type="text" name="admin_password" value="Admin@2024!Secure" style="font-size: 18px; padding: 10px; width: 400px;">
        <button type="submit" style="padding: 15px 30px; font-size: 16px;">Submit to admin.php</button>
    </form>

    <p><a href="?show_raw=1">Show raw bytes</a></p>
    <?php
    if (isset($_GET['show_raw'])) {
        $pwd = getenv('ADMIN_PANEL_PASSWORD') ?: ($_ENV['ADMIN_PANEL_PASSWORD'] ?? 'yvonne2024');
        echo "<h2>Raw bytes of expected password:</h2><pre>";
        for ($i = 0; $i < strlen($pwd); $i++) {
            printf("Byte %d: 0x%02X ('%s')\n", $i, ord($pwd[$i]), $pwd[$i]);
        }
        echo "</pre>";
    }
    ?>
</body>
</html>