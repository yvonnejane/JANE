<?php
require_once 'db.php';

echo "getenv('ADMIN_PANEL_PASSWORD'): '".getenv('ADMIN_PANEL_PASSWORD')."'<br>";
echo "\$_ENV['ADMIN_PANEL_PASSWORD']: '".($_ENV['ADMIN_PANEL_PASSWORD'] ?? 'NOT SET')."'<br>";
echo "strlen(getenv): ".strlen(getenv('ADMIN_PANEL_PASSWORD'))."<br>";
echo "bin2hex(getenv): ".bin2hex(getenv('ADMIN_PANEL_PASSWORD'))."<br>";

// Show raw lines from .env
if (file_exists(__DIR__ . '/.env')) {
    $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    echo "<h2>Raw .env lines:</h2>";
    foreach ($lines as $i => $line) {
        echo "Line {$i}: '".htmlspecialchars($line)."'<br>";
        if (strpos($line, 'ADMIN_PANEL_PASSWORD=') === 0) {
            list($key, $value) = explode('=', $line, 2);
            echo "Key: '".htmlspecialchars(trim($key))."'<br>";
            echo "Value: '".htmlspecialchars(trim($value))."'<br>";
            echo "Value length: ".strlen(trim($value))."<br>";
            echo "Value hex: ".bin2hex(trim($value))."<br>";
        }
    }
}
?>