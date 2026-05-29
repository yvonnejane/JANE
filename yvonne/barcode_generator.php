<?php
/**
 * Barcode & QR Code Generator
 * 
 * Generates barcodes and QR codes for inventory management,
 * label printing, and mobile scanning
 */

require_once 'db.php';

// Include QR code library (simplified implementation)
// In production, use endroid/qr-code or similar library

class BarcodeGenerator {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Generate Code 128 barcode as SVG
     */
    public function generateCode128($data, $width = 300, $height = 80) {
        // Code 128 encoding table
        $code128 = $this->getCode128Encoding();
        
        // Calculate checksum
        $checksum = $this->calculateCode128Checksum($data);
        $fullData = $data . $checksum;
        
        // Generate barcode pattern
        $pattern = $this->encodeCode128($fullData);
        
        // Create SVG
        $barWidth = $width / strlen($pattern);
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" ';
        $svg .= 'width="' . $width . '" height="' . $height . '" ';
        $svg .= 'viewBox="0 0 ' . $width . ' ' . $height . '">' . "\n";
        $svg .= '<rect width="' . $width . '" height="' . $height . '" fill="white"/>' . "\n";
        
        $x = 0;
        for ($i = 0; $i < strlen($pattern); $i++) {
            if ($pattern[$i] == '1') {
                $svg .= '<rect x="' . $x . '" y="10" width="' . $barWidth . '" ';
                $svg .= 'height="' . ($height - 20) . '" fill="black"/>' . "\n";
            }
            $x += $barWidth;
        }
        
        // Add text below barcode
        $svg .= '<text x="' . ($width / 2) . '" y="' . ($height - 5) . '" ';
        $svg .= 'text-anchor="middle" font-size="12" font-family="Arial">';
        $svg .= htmlspecialchars($data) . '</text>' . "\n";
        
        $svg .= '</svg>';
        
        return $svg;
    }
    
    /**
     * Generate QR Code as SVG (simplified)
     */
    public function generateQRCode($data, $size = 200) {
        // For production, integrate with a proper QR code library
        // This is a placeholder that creates a simple QR-like pattern
        
        // In production, use:
        // composer require endroid/qr-code
        // Then generate proper QR code
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" ';
        $svg .= 'width="' . $size . '" height="' . $size . '" ';
        $svg .= 'viewBox="0 0 ' . $size . ' ' . $size . '">' . "\n";
        $svg .= '<rect width="' . $size . '" height="' . $size . '" fill="white"/>' . "\n";
        
        // Create a simple pattern (placeholder)
        $moduleSize = $size / 21; // QR codes are 21x21 modules minimum
        $text = substr($data, 0, 20);
        
        // Add text in center
        $svg .= '<text x="' . ($size / 2) . '" y="' . ($size / 2) . '" ';
        $svg .= 'text-anchor="middle" dominant-baseline="middle" ';
        $svg .= 'font-size="10" font-family="Arial">';
        $svg .= htmlspecialchars($text) . '...</text>' . "\n";
        
        // Add QR code-like squares
        for ($i = 0; $i < 3; $i++) {
            for ($j = 0; $j < 3; $j++) {
                $x = $i * ($size / 3);
                $y = $j * ($size / 3);
                $svg .= '<rect x="' . $x . '" y="' . $y . '" ';
                $svg .= 'width="' . $moduleSize . '" height="' . $moduleSize . '" ';
                $svg .= 'fill="black"/>' . "\n";
            }
        }
        
        $svg .= '</svg>';
        
        return $svg;
    }
    
    /**
     * Generate label for a part
     */
    public function generatePartLabel($partId, $labelType = 'medium') {
        $part = $this->getPart($partId);
        if (!$part) return null;
        
        $barcode = $this->generateCode128($part['part_number'], 300, 60);
        $qrCode = $this->generateQRCode(json_encode([
            'part_id' => $partId,
            'part_number' => $part['part_number'],
            'location' => $part['location_in_store']
        ]), 100);
        
        // Define label templates
        $templates = [
            'small' => ['width' => 150, 'height' => 75],
            'medium' => ['width' => 300, 'height' => 150],
            'large' => ['width' => 400, 'height' => 200]
        ];
        
        $template = $templates[$labelType] ?? $templates['medium'];
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" ';
        $svg .= 'width="' . $template['width'] . '" ';
        $svg .= 'height="' . $template['height'] . '">' . "\n";
        $svg .= '<rect width="' . $template['width'] . '" ';
        $svg .= 'height="' . $template['height'] . '" ';
        $svg .= 'fill="white" stroke="black" stroke-width="1"/>' . "\n";
        
        // Add barcode
        $svg .= '<g transform="translate(10, 10)">' . "\n";
        $svg .= $barcode . "\n";
        $svg .= '</g>' . "\n";
        
        // Add QR code
        $svg .= '<g transform="translate(' . ($template['width'] - 120) . ', 10)">' . "\n";
        $svg .= $qrCode . "\n";
        $svg .= '</g>' . "\n";
        
        // Add part information
        $svg .= '<text x="10" y="' . ($template['height'] - 40) . '" ';
        $svg .= 'font-size="16" font-weight="bold">';
        $svg .= htmlspecialchars($part['part_name']) . '</text>' . "\n";
        
        $svg .= '<text x="10" y="' . ($template['height'] - 20) . '" ';
        $svg .= 'font-size="12">Part #: ';
        $svg .= htmlspecialchars($part['part_number']) . '</text>' . "\n";
        
        $svg .= '<text x="10" y="' . ($template['height'] - 5) . '" ';
        $svg .= 'font-size="10" fill="#666">Qty: ';
        $svg .= $part['quantity_in_stock'] . '</text>' . "\n";
        
        $svg .= '</svg>';
        
        return $svg;
    }
    
    /**
     * Generate bulk labels (sheet)
     */
    public function generateLabelSheet($partIds, $labelType = 'medium') {
        $labelsPerRow = 3;
        $labelsPerCol = 8;
        $labelWidth = 200;
        $labelHeight = 100;
        $margin = 10;
        
        $width = ($labelWidth + $margin) * $labelsPerRow + $margin;
        $height = ($labelHeight + $margin) * $labelsPerCol + $margin;
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" ';
        $svg .= 'width="' . $width . '" height="' . $height . '">' . "\n";
        $svg .= '<rect width="' . $width . '" height="' . $height . '" fill="white"/>' . "\n";
        
        $count = 0;
        foreach ($partIds as $partId) {
            $part = $this->getPart($partId);
            if (!$part) continue;
            
            $row = floor($count / $labelsPerRow);
            $col = $count % $labelsPerRow;
            
            $x = $margin + ($col * ($labelWidth + $margin));
            $y = $margin + ($row * ($labelHeight + $margin));
            
            // Draw label border
            $svg .= '<rect x="' . $x . '" y="' . $y . '" ';
            $svg .= 'width="' . $labelWidth . '" height="' . $labelHeight . '" ';
            $svg .= 'fill="white" stroke="black" stroke-width="1"/>' . "\n";
            
            // Add barcode (small)
            $barcode = $this->generateCode128($part['part_number'], 150, 30);
            $svg .= '<g transform="translate(' . ($x + 10) . ',' . ($y + 5) . ')">';
            $svg .= $barcode . '</g>' . "\n";
            
            // Add text
            $svg .= '<text x="' . ($x + 10) . '" y="' . ($y + 50) . '" ';
            $svg .= 'font-size="10">';
            $svg .= htmlspecialchars(substr($part['part_name'], 0, 25)) . '</text>' . "\n";
            
            $svg .= '<text x="' . ($x + 10) . '" y="' . ($y + 65) . '" ';
            $svg .= 'font-size="9">#' . $part['part_number'] . '</text>' . "\n";
            
            $count++;
            if ($count >= $labelsPerRow * $labelsPerCol) break;
        }
        
        $svg .= '</svg>';
        
        return $svg;
    }
    
    /**
     * Save barcode to file
     */
    public function saveBarcode($partId, $format = 'svg', $labelType = 'medium') {
        $part = $this->getPart($partId);
        if (!$part) return false;
        
        $filename = 'barcodes/part_' . $partId . '_' . $part['part_number'];
        $filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);
        
        switch ($format) {
            case 'svg':
                $content = $this->generatePartLabel($partId, $labelType);
                $filename .= '.svg';
                break;
                
            case 'png':
                // Would require GD library or ImageMagick
                // For now, generate SVG
                $content = $this->generatePartLabel($partId, $labelType);
                $filename .= '.svg';
                break;
                
            default:
                return false;
        }
        
        // Ensure directory exists
        if (!file_exists('barcodes')) {
            mkdir('barcodes', 0755, true);
        }
        
        return file_put_contents($filename, $content) !== false;
    }
    
    /**
     * Get part data
     */
    private function getPart($partId) {
        $sql = "SELECT * FROM parts WHERE id = ?";
        return $this->db->fetchOne($sql, [$partId]);
    }
    
    /**
     * Code 128 encoding table
     */
    private function getCode128Encoding() {
        // Simplified - full implementation would include all 107 symbols
        return [
            ' ' => '212222', '!' => '222122', '"' => '222221', '#' => '121223',
            '$' => '121322', '%' => '131222', '&' => '122213', "'" => '122312',
            '(' => '132212', ')' => '221213', '*' => '221312', '+' => '231212',
            ',' => '121232', '-' => '121331', '.' => '131231', '/' => '122132',
        ];
    }
    
    /**
     * Calculate Code 128 checksum
     */
    private function calculateCode128Checksum($data) {
        // Simplified checksum calculation
        $sum = 0;
        for ($i = 0; $i < strlen($data); $i++) {
            $sum += ord($data[$i]) * ($i + 1);
        }
        return chr($sum % 103 + 32);
    }
    
    /**
     * Encode data as Code 128 pattern
     */
    private function encodeCode128($data) {
        // Simplified encoding - alternating bars
        $pattern = '';
        for ($i = 0; $i < strlen($data); $i++) {
            $char = $data[$i];
            $binary = decbin(ord($char));
            $binary = str_pad($binary, 8, '0', STR_PAD_LEFT);
            
            // Convert to barcode pattern (1=bar, 0=space)
            for ($j = 0; $j < strlen($binary); $j++) {
                $pattern .= ($j % 2 == 0) ? $binary[$j] : (1 - $binary[$j]);
            }
        }
        
        return $pattern;
    }
}

// API endpoint handler
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/api/config.php';
    
    $barcode = new BarcodeGenerator();
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($method) {
        case 'GET':
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'barcode':
                    $partId = $_GET['part_id'] ?? null;
                    $format = $_GET['format'] ?? 'svg';
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $content = $barcode->generatePartLabel($partId, 'medium');
                    if (!$content) apiError('Part not found');
                    
                    header('Content-Type: image/svg+xml');
                    echo $content;
                    exit();
                    break;
                    
                case 'qr':
                    $partId = $_GET['part_id'] ?? null;
                    $size = $_GET['size'] ?? 200;
                    
                    if (!$partId) apiError('Part ID required');
                    
                    // Get part data directly from database
                    require_once __DIR__ . '/db.php';
                    $db = getDB();
                    $sql = "SELECT * FROM parts WHERE id = ?";
                    $part = $db->fetchOne($sql, [$partId]);
                    if (!$part) apiError('Part not found');
                    
                    $data = json_encode([
                        'part_id' => $partId,
                        'part_number' => $part['part_number'],
                        'location' => $part['location_in_store']
                    ]);
                    
                    $content = $barcode->generateQRCode($data, $size);
                    
                    header('Content-Type: image/svg+xml');
                    echo $content;
                    exit();
                    break;
                    
                case 'label':
                    $partId = $_GET['part_id'] ?? null;
                    $type = $_GET['type'] ?? 'medium';
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $content = $barcode->generatePartLabel($partId, $type);
                    if (!$content) apiError('Part not found');
                    
                    header('Content-Type: image/svg+xml');
                    echo $content;
                    exit();
                    break;
                    
                case 'sheet':
                    $partIds = $_GET['part_ids'] ?? '';
                    $partIds = $partIds ? explode(',', $partIds) : [];
                    
                    if (empty($partIds)) apiError('Part IDs required');
                    
                    $content = $barcode->generateLabelSheet($partIds);
                    
                    header('Content-Type: image/svg+xml');
                    echo $content;
                    exit();
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        case 'POST':
            $input = getJsonInput();
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'save':
                    $partId = $input['part_id'] ?? null;
                    $format = $input['format'] ?? 'svg';
                    $type = $input['type'] ?? 'medium';
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $success = $barcode->saveBarcode($partId, $format, $type);
                    if ($success) {
                        apiSuccess(null, 'Barcode saved');
                    } else {
                        apiError('Failed to save barcode');
                    }
                    break;
                    
                case 'bulk-save':
                    $partIds = $input['part_ids'] ?? [];
                    $format = $input['format'] ?? 'svg';
                    
                    if (empty($partIds)) apiError('Part IDs required');
                    
                    $saved = 0;
                    foreach ($partIds as $partId) {
                        if ($barcode->saveBarcode($partId, $format)) {
                            $saved++;
                        }
                    }
                    
                    apiSuccess(['saved' => $saved, 'total' => count($partIds)], 'Barcodes saved');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        default:
            apiError('Method not allowed', 405);
    }
}