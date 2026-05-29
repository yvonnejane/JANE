<?php
/**
 * Sales API Endpoints
 * 
 * GET /api/sales - List all sales (with optional filters)
 * GET /api/sales/{id} - Get single sale details with items
 * POST /api/sales - Create new sale
 * PUT /api/sales/{id}/status - Update sale status (admin/manager)
 * GET /api/sales/summary - Get sales summary/report
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Extract ID and action from query string
$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        if ($action === 'summary') {
            // Sales summary/report
            $user = requireAPIAuth();
            
            $period = $_GET['period'] ?? 'today'; // today, week, month, year, all
            $date_from = $_GET['date_from'] ?? null;
            $date_to = $_GET['date_to'] ?? null;
            
            $where = ["1=1"];
            $params = [];
            
            if ($date_from && $date_to) {
                $where[] = "DATE(s.sale_date) BETWEEN ? AND ?";
                $params[] = $date_from;
                $params[] = $date_to;
            } else {
                switch ($period) {
                    case 'today':
                        $where[] = "DATE(s.sale_date) = CURDATE()";
                        break;
                    case 'week':
                        $where[] = "YEARWEEK(s.sale_date, 1) = YEARWEEK(CURDATE(), 1)";
                        break;
                    case 'month':
                        $where[] = "MONTH(s.sale_date) = MONTH(CURDATE()) AND YEAR(s.sale_date) = YEAR(CURDATE())";
                        break;
                    case 'year':
                        $where[] = "YEAR(s.sale_date) = YEAR(CURDATE())";
                        break;
                }
            }
            
            $whereClause = implode(' AND ', $where);
            
            // Get summary
            $sql = "SELECT 
                        COUNT(*) as total_sales,
                        SUM(s.total_amount) as total_revenue,
                        AVG(s.total_amount) as average_sale,
                        SUM(s.total_amount) - SUM(s.tax_amount) - SUM(s.discount_amount) as total_profit_estimate
                    FROM sales s
                    WHERE $whereClause";
            $summary = $db->fetchOne($sql, $params);
            
            // Get payment method breakdown
            $sql = "SELECT 
                        payment_method,
                        COUNT(*) as count,
                        SUM(total_amount) as total
                    FROM sales s
                    WHERE $whereClause
                    GROUP BY payment_method";
            $paymentBreakdown = $db->fetchAll($sql, $params);
            
            apiSuccess([
                'summary' => $summary,
                'payment_breakdown' => $paymentBreakdown
            ], 'Sales summary retrieved');
            
        } elseif ($id) {
            // Get single sale with items
            requireAPIAuth();
            
            $sql = "SELECT s.*, c.customer_name, c.phone as customer_phone, u.full_name as created_by_name
                    FROM sales s
                    LEFT JOIN customers c ON s.customer_id = c.id
                    LEFT JOIN users u ON s.created_by = u.id
                    WHERE s.id = ?";
            $sale = $db->fetchOne($sql, [$id]);
            
            if (!$sale) {
                apiNotFound('Sale not found');
            }
            
            // Get sale items
            $sql = "SELECT si.*, p.part_name, p.part_number
                    FROM sale_items si
                    LEFT JOIN parts p ON si.part_id = p.id
                    WHERE si.sale_id = ?";
            $items = $db->fetchAll($sql, [$id]);
            
            $sale['items'] = $items;
            
            apiSuccess(['sale' => $sale], 'Sale retrieved successfully');
            
        } else {
            // List all sales with filters
            requireAPIAuth();
            
            $page = max(1, intval($_GET['page'] ?? 1));
            $limit = min(100, max(1, intval($_GET['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            $where = ["1=1"];
            $params = [];
            
            if (!empty($_GET['customer_id'])) {
                $where[] = "s.customer_id = ?";
                $params[] = $_GET['customer_id'];
            }
            
            if (!empty($_GET['payment_status'])) {
                $where[] = "s.payment_status = ?";
                $params[] = $_GET['payment_status'];
            }
            
            if (!empty($_GET['payment_method'])) {
                $where[] = "s.payment_method = ?";
                $params[] = $_GET['payment_method'];
            }
            
            if (!empty($_GET['date_from'])) {
                $where[] = "DATE(s.sale_date) >= ?";
                $params[] = $_GET['date_from'];
            }
            
            if (!empty($_GET['date_to'])) {
                $where[] = "DATE(s.sale_date) <= ?";
                $params[] = $_GET['date_to'];
            }
            
            $whereClause = implode(' AND ', $where);
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total FROM sales s WHERE $whereClause";
            $totalResult = $db->fetchOne($countSql, $params);
            $total = $totalResult['total'];
            
            // Get sales
            $sql = "SELECT s.*, c.customer_name, u.full_name as created_by_name
                    FROM sales s
                    LEFT JOIN customers c ON s.customer_id = c.id
                    LEFT JOIN users u ON s.created_by = u.id
                    WHERE $whereClause
                    ORDER BY s.sale_date DESC
                    LIMIT $limit OFFSET $offset";
            $sales = $db->fetchAll($sql, $params);
            
            apiSuccess([
                'sales' => $sales,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => intval($total),
                    'pages' => ceil($total / $limit)
                ]
            ], 'Sales retrieved successfully');
        }
        break;
        
    case 'POST':
        // Create new sale
        $user = requireAPIAuth();
        $input = getJsonInput();
        
        // Validate required fields
        if (empty($input['items']) || !is_array($input['items'])) {
            apiError('Sale items are required');
        }
        
        $db->beginTransaction();
        
        try {
            // Generate invoice number
            $invoice_number = 'INV-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Get customer or create if not exists
            $customer_id = null;
            if (!empty($input['customer_phone'])) {
                $sql = "SELECT id FROM customers WHERE phone = ?";
                $customer = $db->fetchOne($sql, [$input['customer_phone']]);
                if ($customer) {
                    $customer_id = $customer['id'];
                } else {
                    // Create new customer
                    $sql = "INSERT INTO customers (customer_name, phone, customer_type) VALUES (?, ?, 'retail')";
                    $db->query($sql, [
                        sanitizeApiInput($input['customer_name'] ?? 'Walk-in Customer'),
                        $input['customer_phone']
                    ]);
                    $customer_id = $db->lastInsertId();
                }
            }
            
            // Calculate totals
            $subtotal = 0;
            $sale_items = [];
            
            foreach ($input['items'] as $item) {
                if (empty($item['part_id']) || empty($item['quantity'])) {
                    throw new Exception('Each item must have part_id and quantity');
                }
                
                $part_id = intval($item['part_id']);
                $quantity = intval($item['quantity']);
                
                // Get part details and check stock
                $sql = "SELECT id, part_name, part_number, selling_price, quantity_in_stock 
                        FROM parts WHERE id = ? FOR UPDATE";
                $part = $db->fetchOne($sql, [$part_id]);
                
                if (!$part) {
                    throw new Exception("Part ID $part_id not found");
                }
                
                if ($part['quantity_in_stock'] < $quantity) {
                    throw new Exception("Insufficient stock for {$part['part_name']}. Available: {$part['quantity_in_stock']}");
                }
                
                $unit_price = floatval($item['unit_price'] ?? $part['selling_price']);
                $total_price = $unit_price * $quantity;
                $subtotal += $total_price;
                
                $sale_items[] = [
                    'part_id' => $part_id,
                    'quantity' => $quantity,
                    'unit_price' => $unit_price,
                    'total_price' => $total_price
                ];
                
                // Update stock
                $sql = "UPDATE parts SET quantity_in_stock = quantity_in_stock - ? WHERE id = ?";
                $db->query($sql, [$quantity, $part_id]);
            }
            
            $tax_rate = floatval($input['tax_rate'] ?? 0);
            $tax_amount = $subtotal * ($tax_rate / 100);
            $discount_amount = floatval($input['discount_amount'] ?? 0);
            $total_amount = $subtotal + $tax_amount - $discount_amount;
            
            // Create sale
            $sql = "INSERT INTO sales (invoice_number, customer_id, subtotal, tax_amount, 
                    discount_amount, total_amount, payment_method, payment_status, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $db->query($sql, [
                $invoice_number,
                $customer_id,
                $subtotal,
                $tax_amount,
                $discount_amount,
                $total_amount,
                $input['payment_method'] ?? 'cash',
                $input['payment_status'] ?? 'paid',
                sanitizeApiInput($input['notes'] ?? ''),
                $user['user_id']
            ]);
            
            $sale_id = $db->lastInsertId();
            
            // Create sale items
            foreach ($sale_items as $item) {
                $sql = "INSERT INTO sale_items (sale_id, part_id, quantity, unit_price, total_price)
                        VALUES (?, ?, ?, ?, ?)";
                $db->query($sql, [
                    $sale_id,
                    $item['part_id'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['total_price']
                ]);
                
                // Log stock movement
                $sql = "INSERT INTO stock_movements (part_id, movement_type, quantity, reference_number, notes, performed_by)
                        VALUES (?, 'sale', ?, ?, 'Sale via API', ?)";
                $db->query($sql, [$item['part_id'], $item['quantity'], $invoice_number, $user['user_id']]);
            }
            
            $db->commit();
            
            // Log activity
            logActivity($user['user_id'], 'API Create Sale', "Created sale: $invoice_number");
            
            // Get complete sale data
            $sql = "SELECT s.*, c.customer_name, c.phone as customer_phone
                    FROM sales s
                    LEFT JOIN customers c ON s.customer_id = c.id
                    WHERE s.id = ?";
            $sale = $db->fetchOne($sql, [$sale_id]);
            
            // Get items
            $sql = "SELECT si.*, p.part_name, p.part_number
                    FROM sale_items si
                    LEFT JOIN parts p ON si.part_id = p.id
                    WHERE si.sale_id = ?";
            $sale['items'] = $db->fetchAll($sql, [$sale_id]);
            
            apiSuccess(['sale' => $sale], 'Sale created successfully', 201);
            
        } catch (Exception $e) {
            $db->rollback();
            apiError('Failed to create sale: ' . $e->getMessage(), 400);
        }
        break;
        
    case 'PUT':
        // Update sale status
        $user = requireAPIRole(['admin', 'manager']);
        
        if (!$id) {
            apiError('Sale ID is required');
        }
        
        $input = getJsonInput();
        
        if (empty($input['payment_status']) && empty($input['payment_method'])) {
            apiError('Nothing to update');
        }
        
        $updates = [];
        $params = [];
        
        if (!empty($input['payment_status'])) {
            $updates[] = "payment_status = ?";
            $params[] = $input['payment_status'];
        }
        
        if (!empty($input['payment_method'])) {
            $updates[] = "payment_method = ?";
            $params[] = $input['payment_method'];
        }
        
        $params[] = $id;
        
        $sql = "UPDATE sales SET " . implode(', ', $updates) . " WHERE id = ?";
        $db->query($sql, $params);
        
        // Log activity
        logActivity($user['user_id'], 'API Update Sale', "Updated sale ID: $id");
        
        apiSuccess(null, 'Sale updated successfully');
        break;
        
    default:
        apiError('Method not allowed', 405);
}
