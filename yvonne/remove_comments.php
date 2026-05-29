<?php
/**
 * Remove all comments from PHP files in the project
 * Backs up original files to backup_php_files/ directory before modifying
 */

$baseDir = __DIR__;
$backupDir = __DIR__ . '/backup_php_files_' . date('Y-m-d_H-i-s');

// Create backup directory
if (!mkdir($backupDir, 0755, true)) {
    die("Failed to create backup directory\n");
}

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($baseDir, RecursiveDirectoryIterator::SKIP_DOTS)
);

$processed = 0;
$skipped = 0;
$errors = [];

foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    
    $path = $file->getRealPath();
    $relative = substr($path, strlen($baseDir) + 1);
    
    // Skip files in vendor, node_modules, or backup directories
    if (strpos($relative, 'vendor') !== false || 
        strpos($relative, 'node_modules') !== false ||
        strpos($relative, 'backup_') !== false) {
        continue;
    }
    
    $original = file_get_contents($path);
    if ($original === false) {
        $errors[] = "Could not read: $relative";
        $skipped++;
        continue;
    }
    
    // Remove comments using token-based approach
    $tokens = token_get_all($original);
    $output = '';
    
    foreach ($tokens as $token) {
        if (is_array($token)) {
            // Skip comment tokens
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                // Replace with a single newline to preserve line numbering somewhat
                $output .= "\n";
                continue;
            }
            $output .= $token[1];
        } else {
            $output .= $token;
        }
    }
    
    // Clean up excessive blank lines that resulted from comment removal
    // Keep at most 2 consecutive newlines
    $output = preg_replace('/\n{3,}/', "\n\n", $output);
    
    // Trim trailing whitespace on each line
    $output = preg_replace('/[ \t]+$/m', '', $output);
    
    if ($output !== $original) {
        // Backup original
        $backupPath = $backupDir . '/' . $relative;
        $backupDirPath = dirname($backupPath);
        if (!is_dir($backupDirPath)) {
            mkdir($backupDirPath, 0755, true);
        }
        copy($path, $backupPath);
        
        // Write cleaned version
        if (file_put_contents($path, $output) === false) {
            $errors[] = "Failed to write: $relative";
            $skipped++;
            continue;
        }
        
        echo "Cleaned: $relative\n";
        $processed++;
    } else {
        $skipped++;
    }
}

echo "\n=== Summary ===\n";
echo "Processed (modified): $processed\n";
echo "Skipped (no change): $skipped\n";
echo "Errors: " . count($errors) . "\n";

if (count($errors) > 0) {
    echo "\nErrors:\n";
    foreach ($errors as $e) {
        echo " - $e\n";
    }
}

echo "\nBackup saved to: $backupDir\n";
echo "To restore: copy files from backup directory back to project\n";