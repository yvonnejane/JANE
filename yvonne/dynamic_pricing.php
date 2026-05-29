<?php
/**
 * Dynamic Pricing Engine
 * 
 * AI-powered pricing system that adjusts prices based on:
 * - Market conditions and competitor pricing
 * - Demand levels and seasonality
 * - Inventory age and stock levels
 * - Customer loyalty and bulk orders
 */

require_once 'db.php';

class DynamicPricingEngine {
    private $db;
    private $baseMarkup = 1.40; // 40% base markup
    private $competitorWeight = 0.3;
    private $demandWeight = 0.2;
    private $inventoryWeight = 0.1;
    private $seasonalWeight = 0.15;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Calculate optimal price for a part
     */
    public function calculateOptimalPrice($partId, $customerId = null, $quantity = 1) {
        $part = $this->getPart($partId);
        if (!$part) return null;
        
        $basePrice = $part['cost_price'] * $this->baseMarkup;
        
        // Get pricing factors
        $competitorPrice = $this->getCompetitorPrice($partId);
        $demandFactor = $this->getDemandFactor($partId);
        $inventoryFactor = $this->getInventoryFactor($partId);
        $seasonalFactor = $this->getSeasonalFactor($partId);
        $loyaltyDiscount = $this->getLoyaltyDiscount($customerId);
        $bulkDiscount = $this->getBulkDiscount($quantity);
        $categoryMarkup = $this->getCategoryMarkup($part['category_id']);
        
        // Calculate optimal price
        $optimalPrice = $basePrice * (1 + $demandFactor + $seasonalFactor + $categoryMarkup);
        $optimalPrice = $optimalPrice * (1 - $inventoryFactor);
        $optimalPrice = $optimalPrice * (1 - $loyaltyDiscount);
        $optimalPrice = $optimalPrice * (1 - $bulkDiscount);
        
        // Blend with competitor pricing (weighted average)
        if ($competitorPrice > 0) {
            $optimalPrice = ($optimalPrice * (1 - $this->competitorWeight)) + 
                            ($competitorPrice * $this->competitorWeight);
        }
        
        // Ensure price is not below cost
        $minPrice = $part['cost_price'] * 1.05; // Minimum 5% margin
        $optimalPrice = max($optimalPrice, $minPrice);
        
        // Round to 2 decimal places
        return round($optimalPrice, 2);
    }
    
    /**
     * Get competitor prices for a part
     */
    public function getCompetitorPrice($partId) {
        $sql = "SELECT AVG(price) as avg_price 
                FROM competitor_prices 
                WHERE part_id = ? 
                AND last_updated >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND price > 0";
        
        $result = $this->db->fetchOne($sql, [$partId]);
        return $result['avg_price'] ?? 0;
    }
    
    /**
     * Update competitor prices (from web scraping or manual input)
     */
    public function updateCompetitorPrices($partId, $competitorName, $price) {
        $sql = "INSERT INTO competitor_prices (part_id, competitor_name, price, last_updated)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    price = VALUES(price),
                    last_updated = NOW()";
        
        return $this->db->query($sql, [$partId, $competitorName, $price]);
    }
    
    /**
     * Calculate demand factor for a part
     */
    private function getDemandFactor($partId) {
        // Calculate sales velocity (units sold per day over last 30 days)
        $sql = "SELECT 
                    SUM(quantity) as total_sold,
                    DATEDIFF(MAX(s.sale_date), MIN(s.sale_date)) as days
                FROM sale_items si
                JOIN sales s ON si.sale_id = s.id
                WHERE si.part_id = ? 
                AND s.sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        
        $result = $this->db->fetchOne($sql, [$partId]);
        
        if (!$result || $result['total_sold'] == 0) {
            return 0; // No demand data
        }
        
        $dailySales = $result['total_sold'] / max($result['days'], 1);
        
        // Normalize demand factor (0 to 0.5)
        if ($dailySales > 10) return 0.5; // Very high demand
        if ($dailySales > 5) return 0.3;  // High demand
        if ($dailySales > 2) return 0.15; // Medium demand
        if ($dailySales > 0.5) return 0.05; // Low demand
        
        return 0; // Very low demand
    }
    
    /**
     * Calculate inventory factor (discount for old stock)
     */
    private function getInventoryFactor($partId) {
        $sql = "SELECT 
                    quantity_in_stock,
                    reorder_level,
                    updated_at,
                    DATEDIFF(NOW(), updated_at) as days_in_stock
                FROM parts 
                WHERE id = ?";
        
        $part = $this->db->fetchOne($sql, [$partId]);
        if (!$part) return 0;
        
        $stockRatio = $part['quantity_in_stock'] / max($part['reorder_level'], 1);
        
        // If stock is more than 3x reorder level, apply discount
        if ($stockRatio > 3) {
            return min(0.25, $part['days_in_stock'] * 0.005); // Up to 25% discount
        }
        
        // If stock is very high (5x), apply stronger discount
        if ($stockRatio > 5) {
            return min(0.40, $part['days_in_stock'] * 0.01); // Up to 40% discount
        }
        
        return 0;
    }
    
    /**
     * Calculate seasonal factor
     */
    private function getSeasonalFactor($partId) {
        $sql = "SELECT c.category_name
                FROM parts p
                JOIN categories c ON p.category_id = c.id
                WHERE p.id = ?";
        
        $part = $this->db->fetchOne($sql, [$partId]);
        if (!$part) return 0;
        
        $month = date('n'); // 1-12
        $category = strtolower($part['category_name']);
        
        // Seasonal adjustments
        $seasonalFactors = [
            'winter' => [11, 12, 1, 2], // Nov-Feb
            'summer' => [5, 6, 7, 8],   // May-Aug
        ];
        
        // Categories that are seasonal
        $winterCategories = ['brake system', 'cooling system', 'electrical system'];
        $summerCategories = ['cooling system', 'air filter'];
        
        if (in_array($month, $seasonalFactors['winter'])) {
            if ($this->categoryMatches($category, $winterCategories)) {
                return 0.15; // 15% premium in winter
            }
        }
        
        if (in_array($month, $seasonalFactors['summer'])) {
            if ($this->categoryMatches($category, $summerCategories)) {
                return 0.10; // 10% premium in summer
            }
        }
        
        return 0;
    }
    
    /**
     * Check if category matches any in list
     */
    private function categoryMatches($category, $categoryList) {
        foreach ($categoryList as $cat) {
            if (strpos($category, $cat) !== false) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Get loyalty discount for customer
     */
    private function getLoyaltyDiscount($customerId) {
        if (!$customerId) return 0;
        
        // Calculate total purchases in last 12 months
        $sql = "SELECT 
                    COUNT(DISTINCT s.id) as order_count,
                    SUM(s.total_amount) as total_spent
                FROM sales s
                WHERE s.customer_id = ?
                AND s.sale_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)";
        
        $result = $this->db->fetchOne($sql, [$customerId]);
        
        if (!$result || $result['order_count'] == 0) return 0;
        
        // Loyalty tiers
        if ($result['total_spent'] > 10000) return 0.10; // 10% for VIP
        if ($result['total_spent'] > 5000) return 0.07;  // 7% for Gold
        if ($result['total_spent'] > 1000) return 0.05;  // 5% for Silver
        if ($result['order_count'] > 10) return 0.03;    // 3% for frequent buyer
        
        return 0;
    }
    
    /**
     * Get bulk discount
     */
    private function getBulkDiscount($quantity) {
        if ($quantity >= 100) return 0.15; // 15% for 100+
        if ($quantity >= 50) return 0.10;  // 10% for 50+
        if ($quantity >= 20) return 0.05;  // 5% for 20+
        if ($quantity >= 10) return 0.03;  // 3% for 10+
        
        return 0;
    }
    
    /**
     * Get category-specific markup
     */
    private function getCategoryMarkup($categoryId) {
        $sql = "SELECT category_name FROM categories WHERE id = ?";
        $category = $this->db->fetchOne($sql, [$categoryId]);
        
        if (!$category) return 0;
        
        $categoryMarkups = [
            'electrical system' => 0.20, // High markup for electrical
            'engine parts' => 0.15,
            'brake system' => 0.15,
            'transmission parts' => 0.18,
        ];
        
        $catName = strtolower($category['category_name']);
        return $categoryMarkups[$catName] ?? 0;
    }
    
    /**
     * Get part data
     */
    private function getPart($partId) {
        $sql = "SELECT * FROM parts WHERE id = ?";
        return $this->db->fetchOne($sql, [$partId]);
    }
    
    /**
     * Apply pricing rule
     */
    public function addPricingRule($ruleData) {
        $sql = "INSERT INTO pricing_rules 
                (part_id, category_id, rule_type, value, priority, is_active)
                VALUES (?, ?, ?, ?, ?, ?)";
        
        return $this->db->query($sql, [
            $ruleData['part_id'] ?? null,
            $ruleData['category_id'] ?? null,
            $ruleData['rule_type'],
            $ruleData['value'],
            $ruleData['priority'] ?? 100,
            $ruleData['is_active'] ?? true
        ]);
    }
    
    /**
     * Get price history for a part
     */
    public function getPriceHistory($partId, $days = 90) {
        $sql = "SELECT * FROM price_history 
                WHERE part_id = ? 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                ORDER BY created_at DESC";
        
        return $this->db->fetchAll($sql, [$partId, $days]);
    }
    
    /**
     * Update price and log change
     */
    public function updatePrice($partId, $newPrice, $reason = 'Manual adjustment', $userId = null) {
        $part = $this->getPart($partId);
        if (!$part) return false;
        
        $oldPrice = $part['selling_price'];
        
        // Update part price
        $sql = "UPDATE parts SET selling_price = ? WHERE id = ?";
        $this->db->query($sql, [$newPrice, $partId]);
        
        // Log price change
        $sql = "INSERT INTO price_history 
                (part_id, old_price, new_price, reason, changed_by)
                VALUES (?, ?, ?, ?, ?)";
        
        $this->db->query($sql, [$partId, $oldPrice, $newPrice, $reason, $userId]);
        
        return true;
    }
    
    /**
     * Run automated pricing update for all parts
     */
    public function runAutomatedPricing($customerId = null) {
        $sql = "SELECT id FROM parts WHERE status = 'available'";
        $parts = $this->db->fetchAll($sql);
        
        $updated = 0;
        foreach ($parts as $part) {
            $newPrice = $this->calculateOptimalPrice($part['id'], $customerId);
            $partData = $this->getPart($part['id']);
            
            if (abs($newPrice - $partData['selling_price']) > 0.01) {
                $this->updatePrice($part['id'], $newPrice, 'Automated pricing update');
                $updated++;
            }
        }
        
        return $updated;
    }
    
    /**
     * Get pricing analytics
     */
    public function getPricingAnalytics($days = 30) {
        $sql = "SELECT 
                    COUNT(*) as total_changes,
                    AVG(new_price - old_price) as avg_change,
                    SUM(CASE WHEN new_price > old_price THEN 1 ELSE 0 END) as price_increases,
                    SUM(CASE WHEN new_price < old_price THEN 1 ELSE 0 END) as price_decreases
                FROM price_history
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        return $this->db->fetchOne($sql, [$days]);
    }
}

// API endpoint handler
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/api/config.php';
    
    $pricing = new DynamicPricingEngine();
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($method) {
        case 'GET':
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'calculate':
                    $partId = $_GET['part_id'] ?? null;
                    $customerId = $_GET['customer_id'] ?? null;
                    $quantity = $_GET['quantity'] ?? 1;
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $price = $pricing->calculateOptimalPrice($partId, $customerId, $quantity);
                    if ($price === null) apiError('Part not found');
                    
                    apiSuccess(['price' => $price], 'Price calculated');
                    break;
                    
                case 'history':
                    $partId = $_GET['part_id'] ?? null;
                    $days = $_GET['days'] ?? 90;
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $history = $pricing->getPriceHistory($partId, $days);
                    apiSuccess(['history' => $history], 'Price history retrieved');
                    break;
                    
                case 'analytics':
                    $days = $_GET['days'] ?? 30;
                    $analytics = $pricing->getPricingAnalytics($days);
                    apiSuccess($analytics, 'Pricing analytics retrieved');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        case 'POST':
            $input = getJsonInput();
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'update-price':
                    $partId = $input['part_id'] ?? null;
                    $newPrice = $input['new_price'] ?? null;
                    $reason = $input['reason'] ?? 'Manual adjustment';
                    
                    if (!$partId || $newPrice === null) apiError('Part ID and new price required');
                    
                    $success = $pricing->updatePrice($partId, $newPrice, $reason);
                    if ($success) {
                        apiSuccess(null, 'Price updated');
                    } else {
                        apiError('Failed to update price');
                    }
                    break;
                    
                case 'add-rule':
                    $success = $pricing->addPricingRule($input);
                    if ($success) {
                        apiSuccess(null, 'Pricing rule added');
                    } else {
                        apiError('Failed to add pricing rule');
                    }
                    break;
                    
                case 'competitor-price':
                    $partId = $input['part_id'] ?? null;
                    $competitor = $input['competitor_name'] ?? null;
                    $price = $input['price'] ?? null;
                    
                    if (!$partId || !$competitor || $price === null) {
                        apiError('Part ID, competitor name, and price required');
                    }
                    
                    $pricing->updateCompetitorPrices($partId, $competitor, $price);
                    apiSuccess(null, 'Competitor price updated');
                    break;
                    
                case 'run-automated':
                    $customerId = $input['customer_id'] ?? null;
                    $updated = $pricing->runAutomatedPricing($customerId);
                    apiSuccess(['updated_parts' => $updated], 'Automated pricing complete');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        default:
            apiError('Method not allowed', 405);
    }
}