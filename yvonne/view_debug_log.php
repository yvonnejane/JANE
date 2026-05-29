<?php
$logFile = 'admin_password_debug.log';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Password Debug Log</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #1a1a2e; color: #0f0; }
        pre { background: #000; padding: 15px; border: 1px solid #333; border-radius: 5px; overflow-x: auto; }
        .btn { padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px; }
        .warning { color: #ffc107; background: #333; padding: 10px; border-left: 3px solid #ffc107; margin: 10px 0; }
    </style>
</head>
<body>
    <h1>Admin Panel Password Debug Log</h1>
    
    <div class="warning">
        <strong>Security Note:</strong> This log shows password comparison details. Clear it after debugging.
        <br><a href="?clear=1" style="color: #ff6b6b;">Clear Log</a>
    </div>
    
    <div style="margin: 20px 0;">
        <a href="admin.php" class="btn">Back to Admin Panel</a>
        <a href="check_admin_env.php" class="btn" style="background: #28a745;">Check Environment</a>
    </div>
    
    <?php
    if (isset($_GET['clear'])) {
        file_put_contents($logFile, '');
        echo "<p style='color: #28a745;'>Log cleared.</p>";
    }
    
    if (file_exists($logFile)) {
        $content = file_get_contents($logFile);
        if (trim($content) === '') {
            echo "<p>Log is empty. Try accessing admin.php and submitting a password first.</p>";
        } else {
            echo "<h2>Recent Attempts</h2>";
            echo "<pre>" . htmlspecialchars($content) . "</pre>";
        }
    } else {
        echo "<p>No log file found yet. Attempt a password submission first.</p>";
    }
    ?>
</body>
</html>