<?php
/**
 * Smart Reordering System
 * 
 * Predictive inventory management that automatically generates
 * purchase orders based on sales velocity, seasonality, and lead times
 */

require_once 'db.php';

class SmartReorderSystem {
    private $db;
    private $safetyFactor = 1.5; // 50% safety stock multiplier
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Calculate reorder point for a part
     */
    public function calculateReorderPoint($partId) {
        $sql = "SELECT 
                    p.quantity_in_stock,
                    p.reorder_level,
                    p.updated_at,
                    AVG(si.quantity) as avg_daily_sales
                FROM parts p
                LEFT JOIN (
                    SELECT si.part_id, SUM(si.quantity) / COUNT(DISTINCT s.id) as quantity
                    FROM sale_items si
                    JOIN sales s ON si.sale_id = s.id
                    WHERE s.sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                    GROUP BY si.part_id, s.id
                ) si ON p.id = si.part_id
                WHERE p.id = ?
                GROUP BY p.id";
        
        $part = $this->db->fetchOne($sql, [$partId]);
        if (!$part) return null;
        
        $avgDailySales = $part['avg_daily_sales'] ?? 0;
        
        // Get supplier lead time
        $leadTime = $this->getSupplierLeadTime($partId);
        
        // Calculate reorder point
        $reorderPoint = ceil($avgDailySales * $leadTime * $this->safetyFactor);
        
        // Get minimum reorder level from part settings
        $minReorder = $part['reorder_level'] ?? 10;
        
        return max($reorderPoint, $minReorder);
    }
    
    /**
     * Get supplier lead time in days
     */
    private function getSupplierLeadTime($partId) {
        $sql = "SELECT s.id, sp.average_lead_time
                FROM parts p
                LEFT JOIN suppliers sp ON p.supplier_id = sp.id
                WHERE p.id = ?";
        
        $result = $this->db->fetchOne($sql, [$partId]);
        
        if ($result && $result['average_lead_time']) {
            return $result['average_lead_time'];
        }
        
        // Default lead time: 7 days
        return 7;
    }
    
    /**
     * Check if part needs reordering
     */
    public function needsReorder($partId) {
        $sql = "SELECT quantity_in_stock, reorder_level FROM parts WHERE id = ?";
        $part = $this->db->fetchOne($sql, [$partId]);
        
        if (!$part) return false;
        
        $reorderPoint = $this->calculateReorderPoint($partId);
        
        return $part['quantity_in_stock'] <= $reorderPoint;
    }
    
    /**
     * Generate purchase order for low stock parts
     */
    public function generatePurchaseOrder($supplierId = null) {
        $params = [];
        $whereClauses = [];
        
        $whereClauses[] = "p.status = 'available'";
        $whereClauses[] = "p.quantity_in_stock <= p.reorder_level";
        
        if ($supplierId) {
            $whereClauses[] = "p.supplier_id = ?";
            $params[] = $supplierId;
        }
        
        $whereSql = implode(' AND ', $whereClauses);
        
        $sql = "SELECT 
                    p.id,
                    p.part_number,
                    p.part_name,
                    p.quantity_in_stock,
                    p.reorder_level,
                    p.cost_price,
                    s.id as supplier_id,
                    s.supplier_name,
                    sp.average_lead_time
                FROM parts p
                LEFT JOIN suppliers s ON p.supplier_id = s.id
                LEFT JOIN supplier_performance sp ON s.id = sp.supplier_id
                WHERE $whereSql
                ORDER BY s.id, p.part_name";
        
        $parts = $this->db->fetchAll($sql, $params);
        
        if (empty($parts)) {
            return ['status' => 'no_parts', 'message' => 'No parts need reordering'];
        }
        
        // Group by supplier
        $suppliers = [];
        foreach ($parts as $part) {
            $supplierId = $part['supplier_id'] ?? 0;
            if (!isset($suppliers[$supplierId])) {
                $suppliers[$supplierId] = [
                    'supplier_name' => $part['supplier_name'] ?? 'Unknown',
                    'parts' => []
                ];
            }
            
            // Calculate order quantity
            $reorderPoint = $this->calculateReorderPoint($part['id']);
            $orderQty = ceil($reorderPoint * 1.5) - $part['quantity_in_stock'];
            $orderQty = max($orderQty, $part['reorder_level']);
            
            // Round up to case pack if applicable
            $orderQty = $this->roundToCasePack($orderQty, $part['id']);
            
            $suppliers[$supplierId]['parts'][] = [
                'part_id' => $part['id'],
                'part_number' => $part['part_number'],
                'part_name' => $part['part_name'],
                'current_stock' => $part['quantity_in_stock'],
                'reorder_level' => $part['reorder_level'],
                'order_quantity' => $orderQty,
                'unit_cost' => $part['cost_price'],
                'total_cost' => $orderQty * $part['cost_price'],
                'lead_time' => $part['average_lead_time'] ?? 7
            ];
        }
        
        return ['status' => 'success', 'suppliers' => $suppliers];
    }
    
    /**
     * Round quantity to case pack size
     */
    private function roundToCasePack($quantity, $partId) {
        $sql = "SELECT case_pack_size FROM parts WHERE id = ?";
        $part = $this->db->fetchOne($sql, [$partId]);
        
        if ($part && $part['case_pack_size'] > 0) {
            return ceil($quantity / $part['case_pack_size']) * $part['case_pack_size'];
        }
        
        return $quantity;
    }
    
    /**
     * Create purchase order in database
     */
    public function createPurchaseOrder($supplierId, $items, $notes = '') {
        // Generate PO number
        $poNumber = 'PO-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Calculate total
        $totalAmount = 0;
        foreach ($items as $item) {
            $totalAmount += $item['total_cost'];
        }
        
        // Expected delivery (lead time + 2 days buffer)
        $leadTime = $this->getMaxLeadTime($items);
        $expectedDelivery = date('Y-m-d', strtotime("+" . ($leadTime + 2) . " days"));
        
        // Create PO
        $sql = "INSERT INTO purchase_orders 
                (po_number, supplier_id, order_date, expected_delivery, 
                 status, total_amount, notes, created_by)
                VALUES (?, ?, NOW(), ?, 'draft', ?, ?, ?)";
        
        $userId = $_SESSION['user_id'] ?? 1;
        
        $this->db->query($sql, [
            $poNumber,
            $supplierId,
            $expectedDelivery,
            $totalAmount,
            $notes,
            $userId
        ]);
        
        $poId = $this->db->lastInsertId();
        
        // Add items
        foreach ($items as $item) {
            $sql = "INSERT INTO po_items 
                    (po_id, part_id, quantity, unit_cost, total_cost)
                    VALUES (?, ?, ?, ?, ?)";
            
            $this->db->query($sql, [
                $poId,
                $item['part_id'],
                $item['order_quantity'],
                $item['unit_cost'],
                $item['total_cost']
            ]);
        }
        
        // Log activity
        $this->logActivity($userId, 'Create Purchase Order', 
                          "Created PO $poNumber for supplier ID $supplierId");
        
        return [
            'po_id' => $poId,
            'po_number' => $poNumber,
            'total_amount' => $totalAmount,
            'expected_delivery' => $expectedDelivery
        ];
    }
    
    /**
     * Get maximum lead time from items
     */
    private function getMaxLeadTime($items) {
        $maxLeadTime = 0;
        foreach ($items as $item) {
            if ($item['lead_time'] > $maxLeadTime) {
                $maxLeadTime = $item['lead_time'];
            }
        }
        return $maxLeadTime;
    }
    
    /**
     * Get sales velocity for a part
     */
    public function getSalesVelocity($partId, $period = 'daily') {
        $periods = [
            'daily' => 30,
            'weekly' => 52,
            'monthly' => 12
        ];
        
        $days = $periods[$period] ?? 30;
        
        $sql = "SELECT 
                    SUM(si.quantity) as total_sold,
                    COUNT(DISTINCT s.id) as order_count,
                    DATEDIFF(MAX(s.sale_date), MIN(s.sale_date)) as days
                FROM sale_items si
                JOIN sales s ON si.sale_id = s.id
                WHERE si.part_id = ?
                AND s.sale_date >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $result = $this->db->fetchOne($sql, [$partId, $days]);
        
        if (!$result || $result['days'] == 0) {
            return ['velocity' => 0, 'total_sold' => 0];
        }
        
        $dailyVelocity = $result['total_sold'] / $result['days'];
        
        return [
            'velocity' => $dailyVelocity,
            'total_sold' => $result['total_sold'],
            'order_count' => $result['order_count']
        ];
    }
    
    /**
     * Update stock levels and track movements
     */
    public function receiveStock($poId, $items) {
        foreach ($items as $item) {
            // Update part stock
            $sql = "UPDATE parts 
                    SET quantity_in_stock = quantity_in_stock + ?
                    WHERE id = ?";
            $this->db->query($sql, [$item['received_quantity'], $item['part_id']]);
            
            // Record stock movement
            $this->recordStockMovement(
                $item['part_id'],
                'purchase',
                $item['received_quantity'],
                $poId
            );
        }
        
        // Update PO status
        $sql = "UPDATE purchase_orders 
                SET status = 'received', completed_at = NOW()
                WHERE id = ?";
        $this->db->query($sql, [$poId]);
        
        return true;
    }
    
    /**
     * Record stock movement
     */
    private function recordStockMovement($partId, $movementType, $quantity, $referenceId) {
        $userId = $_SESSION['user_id'] ?? 1;
        
        $sql = "INSERT INTO stock_movements 
                (part_id, movement_type, quantity, reference_number, performed_by)
                VALUES (?, ?, ?, ?, ?)";
        
        $this->db->query($sql, [
            $partId,
            $movementType,
            $quantity,
            $referenceId,
            $userId
        ]);
    }
    
    /**
     * Get low stock report
     */
    public function getLowStockReport($categoryId = null) {
        $params = [];
        $whereClauses = [];
        
        $whereClauses[] = "p.quantity_in_stock <= p.reorder_level";
        $whereClauses[] = "p.status = 'available'";
        
        if ($categoryId) {
            $whereClauses[] = "p.category_id = ?";
            $params[] = $categoryId;
        }
        
        $whereSql = implode(' AND ', $whereClauses);
        
        $sql = "SELECT 
                    p.id,
                    p.part_number,
                    p.part_name,
                    p.quantity_in_stock,
                    p.reorder_level,
                    c.category_name,
                    s.supplier_name,
                    (p.reorder_level - p.quantity_in_stock) as shortage
                FROM parts p
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN suppliers s ON p.supplier_id = s.id
                WHERE $whereSql
                ORDER BY shortage DESC, p.part_name ASC";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Get inventory turnover report
     */
    public function getInventoryTurnover($months = 12) {
        $sql = "SELECT 
                    p.id,
                    p.part_number,
                    p.part_name,
                    p.quantity_in_stock,
                    p.cost_price,
                    COALESCE(SUM(si.quantity), 0) as total_sold,
                    COALESCE(SUM(si.total_price), 0) as total_revenue,
                    CASE 
                        WHEN COALESCE(SUM(si.quantity), 0) = 0 THEN 0
                        ELSE p.quantity_in_stock / (COALESCE(SUM(si.quantity), 0) / $months)
                    END as months_of_stock
                FROM parts p
                LEFT JOIN sale_items si ON p.id = si.part_id
                LEFT JOIN sales s ON si.sale_id = s.id 
                    AND s.sale_date >= DATE_SUB(NOW(), INTERVAL ? MONTH)
                WHERE p.status = 'available'
                GROUP BY p.id
                ORDER BY months_of_stock ASC";
        
        return $this->db->fetchAll($sql, [$months]);
    }
    
    /**
     * Get supplier performance for reordering decisions
     */
    public function getSupplierPerformance($supplierId) {
        $sql = "SELECT 
                    sp.*,
                    s.supplier_name,
                    COUNT(DISTINCT po.id) as total_orders,
                    AVG(DATEDIFF(po.expected_delivery, po.order_date)) as avg_lead_time
                FROM supplier_performance sp
                JOIN suppliers s ON sp.supplier_id = s.id
                LEFT JOIN purchase_orders po ON s.id = po.supplier_id
                WHERE sp.supplier_id = ?
                GROUP BY sp.supplier_id";
        
        return $this->db->fetchOne($sql, [$supplierId]);
    }
    
    /**
     * Log activity
     */
    private function logActivity($userId, $action, $description) {
        $sql = "INSERT INTO activity_log 
                (user_id, action, description, ip_address)
                VALUES (?, ?, ?, ?)";
        
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        
        $this->db->query($sql, [$userId, $action, $description, $ipAddress]);
    }
    
    /**
     * Run automated reorder check
     */
    public function runAutomatedReorder() {
        $lowStockItems = $this->getLowStockReport();
        
        $reorderNeeded = [];
        foreach ($lowStockItems as $item) {
            if ($this->needsReorder($item['id'])) {
                $reorderNeeded[] = $item;
            }
        }
        
        // Group by supplier and create POs
        $suppliers = [];
        foreach ($reorderNeeded as $item) {
            $supplierId = $item['supplier_id'] ?? 0;
            if (!isset($suppliers[$supplierId])) {
                $suppliers[$supplierId] = [];
            }
            $suppliers[$supplierId][] = $item;
        }
        
        $createdPOs = [];
        foreach ($suppliers as $supplierId => $items) {
            if ($supplierId == 0) continue; // Skip items without supplier
            
            $poItems = [];
            foreach ($items as $item) {
                $reorderPoint = $this->calculateReorderPoint($item['id']);
                $orderQty = ceil($reorderPoint * 1.5) - $item['quantity_in_stock'];
                $orderQty = $this->roundToCasePack($orderQty, $item['id']);
                
                $poItems[] = [
                    'part_id' => $item['id'],
                    'order_quantity' => $orderQty,
                    'unit_cost' => $item['cost_price'],
                    'total_cost' => $orderQty * $item['cost_price'],
                    'lead_time' => 7
                ];
            }
            
            if (!empty($poItems)) {
                $po = $this->createPurchaseOrder($supplierId, $poItems, 
                                                 'Automated reorder - low stock');
                $createdPOs[] = $po;
            }
        }
        
        return [
            'low_stock_items' => count($lowStockItems),
            'reorder_needed' => count($reorderNeeded),
            'pos_created' => count($createdPOs),
            'purchase_orders' => $createdPOs
        ];
    }
}

// API endpoint handler
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/api/config.php';
    
    $reorder = new SmartReorderSystem();
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($method) {
        case 'GET':
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'check':
                    $partId = $_GET['part_id'] ?? null;
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $needsReorder = $reorder->needsReorder($partId);
                    $reorderPoint = $reorder->calculateReorderPoint($partId);
                    
                    apiSuccess([
                        'needs_reorder' => $needsReorder,
                        'reorder_point' => $reorderPoint
                    ], 'Reorder check complete');
                    break;
                    
                case 'low-stock':
                    $categoryId = $_GET['category_id'] ?? null;
                    $report = $reorder->getLowStockReport($categoryId);
                    apiSuccess(['items' => $report], 'Low stock report');
                    break;
                    
                case 'turnover':
                    $months = $_GET['months'] ?? 12;
                    $report = $reorder->getInventoryTurnover($months);
                    apiSuccess(['items' => $report], 'Inventory turnover report');
                    break;
                    
                case 'velocity':
                    $partId = $_GET['part_id'] ?? null;
                    $period = $_GET['period'] ?? 'daily';
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $velocity = $reorder->getSalesVelocity($partId, $period);
                    apiSuccess($velocity, 'Sales velocity retrieved');
                    break;
                    
                case 'generate-po':
                    $supplierId = $_GET['supplier_id'] ?? null;
                    $result = $reorder->generatePurchaseOrder($supplierId);
                    apiSuccess($result, 'Purchase order generated');
                    break;
                    
                case 'auto-reorder':
                    $result = $reorder->runAutomatedReorder();
                    apiSuccess($result, 'Automated reorder complete');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        case 'POST':
            $input = getJsonInput();
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'create-po':
                    $supplierId = $input['supplier_id'] ?? null;
                    $items = $input['items'] ?? [];
                    $notes = $input['notes'] ?? '';
                    
                    if (!$supplierId || empty($items)) {
                        apiError('Supplier ID and items required');
                    }
                    
                    $po = $reorder->createPurchaseOrder($supplierId, $items, $notes);
                    apiSuccess($po, 'Purchase order created');
                    break;
                    
                case 'receive-stock':
                    $poId = $input['po_id'] ?? null;
                    $items = $input['items'] ?? [];
                    
                    if (!$poId || empty($items)) {
                        apiError('PO ID and items required');
                    }
                    
                    $success = $reorder->receiveStock($poId, $items);
                    if ($success) {
                        apiSuccess(null, 'Stock received');
                    } else {
                        apiError('Failed to receive stock');
                    }
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        default:
            apiError('Method not allowed', 405);
    }
}