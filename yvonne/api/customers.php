<?php
/**
 * Customers API Endpoints
 * 
 * GET /api/customers - List all customers
 * GET /api/customers/{id} - Get single customer details with sales history
 * POST /api/customers - Create new customer
 * PUT /api/customers/{id} - Update customer
 * DELETE /api/customers/{id} - Delete customer (admin only)
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

$id = $_GET['id'] ?? null;

switch ($method) {
    case 'GET':
        if ($id) {
            // Get single customer with sales history
            requireAPIAuth();
            
            $sql = "SELECT * FROM customers WHERE id = ?";
            $customer = $db->fetchOne($sql, [$id]);
            
            if (!$customer) {
                apiNotFound('Customer not found');
            }
            
            // Get customer's sales
            $sql = "SELECT * FROM sales WHERE customer_id = ? ORDER BY sale_date DESC LIMIT 50";
            $sales = $db->fetchAll($sql, [$id]);
            
            $customer['sales'] = $sales;
            
            apiSuccess(['customer' => $customer], 'Customer retrieved successfully');
        } else {
            // List customers with filters
            requireAPIAuth();
            
            $page = max(1, intval($_GET['page'] ?? 1));
            $limit = min(100, max(1, intval($_GET['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            $where = ["status = 'active'"];
            $params = [];
            
            if (!empty($_GET['search'])) {
                $where[] = "(customer_name LIKE ? OR phone LIKE ? OR email LIKE ?)";
                $searchTerm = "%{$_GET['search']}%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            if (!empty($_GET['customer_type'])) {
                $where[] = "customer_type = ?";
                $params[] = $_GET['customer_type'];
            }
            
            $whereClause = implode(' AND ', $where);
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total FROM customers WHERE $whereClause";
            $totalResult = $db->fetchOne($countSql, $params);
            $total = $totalResult['total'];
            
            // Get customers
            $sql = "SELECT * FROM customers WHERE $whereClause ORDER BY customer_name ASC LIMIT $limit OFFSET $offset";
            $customers = $db->fetchAll($sql, $params);
            
            apiSuccess([
                'customers' => $customers,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => intval($total),
                    'pages' => ceil($total / $limit)
                ]
            ], 'Customers retrieved successfully');
        }
        break;
        
    case 'POST':
        // Create new customer
        $user = requireAPIAuth();
        $input = getJsonInput();
        
        // Validate required fields
        if (empty($input['customer_name'])) {
            apiError('Customer name is required');
        }
        
        $customer_name = sanitizeApiInput($input['customer_name']);
        $email = sanitizeApiInput($input['email'] ?? '');
        $phone = sanitizeApiInput($input['phone'] ?? '');
        $address = sanitizeApiInput($input['address'] ?? '');
        $city = sanitizeApiInput($input['city'] ?? '');
        $customer_type = sanitizeApiInput($input['customer_type'] ?? 'retail');
        $credit_limit = floatval($input['credit_limit'] ?? 0);
        $notes = sanitizeApiInput($input['notes'] ?? '');
        
        // Check if phone already exists
        if ($phone) {
            $sql = "SELECT id FROM customers WHERE phone = ?";
            if ($db->fetchOne($sql, [$phone])) {
                apiError('Phone number already exists');
            }
        }
        
        // Insert customer
        $sql = "INSERT INTO customers (customer_name, email, phone, address, city, customer_type, credit_limit, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $db->query($sql, [$customer_name, $email, $phone, $address, $city, $customer_type, $credit_limit, $notes]);
        
        $newCustomerId = $db->lastInsertId();
        
        // Log activity
        logActivity($user['user_id'], 'API Create Customer', "Created customer: $customer_name");
        
        // Get created customer
        $sql = "SELECT * FROM customers WHERE id = ?";
        $customer = $db->fetchOne($sql, [$newCustomerId]);
        
        apiSuccess(['customer' => $customer], 'Customer created successfully', 201);
        break;
        
    case 'PUT':
        // Update customer
        $user = requireAPIAuth();
        
        if (!$id) {
            apiError('Customer ID is required');
        }
        
        $input = getJsonInput();
        
        // Check if customer exists
        $sql = "SELECT id FROM customers WHERE id = ?";
        if (!$db->fetchOne($sql, [$id])) {
            apiNotFound('Customer not found');
        }
        
        // Build update query
        $updates = [];
        $params = [];
        
        $allowedFields = [
            'customer_name', 'email', 'phone', 'address', 'city', 
            'customer_type', 'credit_limit', 'notes', 'status'
        ];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updates[] = "$field = ?";
                $params[] = sanitizeApiInput($input[$field]);
            }
        }
        
        if (empty($updates)) {
            apiError('No fields to update');
        }
        
        $params[] = $id;
        $sql = "UPDATE customers SET " . implode(', ', $updates) . " WHERE id = ?";
        $db->query($sql, $params);
        
        // Log activity
        logActivity($user['user_id'], 'API Update Customer', "Updated customer ID: $id");
        
        // Get updated customer
        $sql = "SELECT * FROM customers WHERE id = ?";
        $customer = $db->fetchOne($sql, [$id]);
        
        apiSuccess(['customer' => $customer], 'Customer updated successfully');
        break;
        
    case 'DELETE':
        // Delete customer (admin only)
        $user = requireAPIRole('admin');
        
        if (!$id) {
            apiError('Customer ID is required');
        }
        
        // Check if customer exists
        $sql = "SELECT customer_name FROM customers WHERE id = ?";
        $customer = $db->fetchOne($sql, [$id]);
        
        if (!$customer) {
            apiNotFound('Customer not found');
        }
        
        // Check if customer has sales
        $sql = "SELECT COUNT(*) as count FROM sales WHERE customer_id = ?";
        $result = $db->fetchOne($sql, [$id]);
        
        if ($result['count'] > 0) {
            // Don't delete, just deactivate
            $sql = "UPDATE customers SET status = 'inactive' WHERE id = ?";
            $db->query($sql, [$id]);
            $message = 'Customer deactivated (has sales history)';
        } else {
            $sql = "DELETE FROM customers WHERE id = ?";
            $db->query($sql, [$id]);
            $message = 'Customer deleted successfully';
        }
        
        // Log activity
        logActivity($user['user_id'], 'API Delete Customer', "Customer: {$customer['customer_name']}");
        
        apiSuccess(null, $message);
        break;
        
    default:
        apiError('Method not allowed', 405);
}
