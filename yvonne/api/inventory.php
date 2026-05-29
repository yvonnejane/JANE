<?php
/**
 * Inventory/Parts API Endpoints
 * 
 * GET /api/inventory - List all parts (with optional filters)
 * GET /api/inventory/{id} - Get single part details
 * POST /api/inventory - Create new part (admin/manager)
 * PUT /api/inventory/{id} - Update part (admin/manager)
 * DELETE /api/inventory/{id} - Delete part (admin only)
 * GET /api/inventory/low-stock - Get low stock items
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Extract ID from query string if present
$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        if ($action === 'low-stock') {
            // Get low stock items
            requireAPIAuth();
            $sql = "SELECT p.*, c.category_name, s.supplier_name 
                    FROM parts p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    LEFT JOIN suppliers s ON p.supplier_id = s.id 
                    WHERE p.quantity_in_stock <= p.reorder_level AND p.status = 'available'
                    ORDER BY p.quantity_in_stock ASC";
            $parts = $db->fetchAll($sql);
            apiSuccess(['parts' => $parts], 'Low stock items retrieved');
        } elseif ($id) {
            // Get single part
            requireAPIAuth();
            $sql = "SELECT p.*, c.category_name, s.supplier_name 
                    FROM parts p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    LEFT JOIN suppliers s ON p.supplier_id = s.id 
                    WHERE p.id = ?";
            $part = $db->fetchOne($sql, [$id]);
            
            if (!$part) {
                apiNotFound('Part not found');
            }
            apiSuccess(['part' => $part], 'Part retrieved successfully');
        } else {
            // List all parts with filters
            requireAPIAuth();
            
            $category_id = $_GET['category_id'] ?? null;
            $status = $_GET['status'] ?? null;
            $search = $_GET['search'] ?? null;
            $page = max(1, intval($_GET['page'] ?? 1));
            $limit = min(100, max(1, intval($_GET['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            $where = ["1=1"];
            $params = [];
            
            if ($category_id) {
                $where[] = "p.category_id = ?";
                $params[] = $category_id;
            }
            
            if ($status) {
                $where[] = "p.status = ?";
                $params[] = $status;
            }
            
            if ($search) {
                $where[] = "(p.part_name LIKE ? OR p.part_number LIKE ? OR p.description LIKE ?)";
                $searchTerm = "%$search%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $whereClause = implode(' AND ', $where);
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total FROM parts p WHERE $whereClause";
            $totalResult = $db->fetchOne($countSql, $params);
            $total = $totalResult['total'];
            
            // Get parts
            $sql = "SELECT p.*, c.category_name, s.supplier_name 
                    FROM parts p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    LEFT JOIN suppliers s ON p.supplier_id = s.id 
                    WHERE $whereClause 
                    ORDER BY p.part_name ASC 
                    LIMIT $limit OFFSET $offset";
            $parts = $db->fetchAll($sql, $params);
            
            apiSuccess([
                'parts' => $parts,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => intval($total),
                    'pages' => ceil($total / $limit)
                ]
            ], 'Parts retrieved successfully');
        }
        break;
        
    case 'POST':
        // Create new part
        $user = requireAPIRole(['admin', 'manager']);
        $input = getJsonInput();
        
        // Validate required fields
        $required = ['part_number', 'part_name', 'category_id', 'cost_price', 'selling_price'];
        foreach ($required as $field) {
            if (!isset($input[$field]) || $input[$field] === '') {
                apiError("Field '$field' is required");
            }
        }
        
        // Sanitize input
        $part_number = sanitizeApiInput($input['part_number']);
        $part_name = sanitizeApiInput($input['part_name']);
        $description = sanitizeApiInput($input['description'] ?? '');
        $category_id = intval($input['category_id']);
        $brand = sanitizeApiInput($input['brand'] ?? '');
        $model_compatibility = sanitizeApiInput($input['model_compatibility'] ?? '');
        $supplier_id = !empty($input['supplier_id']) ? intval($input['supplier_id']) : NULL;
        $cost_price = floatval($input['cost_price']);
        $selling_price = floatval($input['selling_price']);
        $quantity_in_stock = intval($input['quantity_in_stock'] ?? 0);
        $reorder_level = intval($input['reorder_level'] ?? 10);
        $location_in_store = sanitizeApiInput($input['location_in_store'] ?? '');
        $warranty_months = intval($input['warranty_months'] ?? 12);
        
        // Check if part_number already exists
        $sql = "SELECT id FROM parts WHERE part_number = ?";
        if ($db->fetchOne($sql, [$part_number])) {
            apiError('Part number already exists');
        }
        
        // Insert part
        $sql = "INSERT INTO parts (part_number, part_name, description, category_id, brand, model_compatibility, 
                supplier_id, cost_price, selling_price, quantity_in_stock, reorder_level, 
                location_in_store, warranty_months) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $db->query($sql, [
            $part_number, $part_name, $description, $category_id, $brand, $model_compatibility,
            $supplier_id, $cost_price, $selling_price, $quantity_in_stock, $reorder_level,
            $location_in_store, $warranty_months
        ]);
        
        $newPartId = $db->lastInsertId();
        
        // Log activity
        logActivity($user['user_id'], 'API Create Part', "Created part: $part_name ($part_number)");
        
        // Get the created part
        $sql = "SELECT p.*, c.category_name, s.supplier_name 
                FROM parts p 
                LEFT JOIN categories c ON p.category_id = c.id 
                LEFT JOIN suppliers s ON p.supplier_id = s.id 
                WHERE p.id = ?";
        $part = $db->fetchOne($sql, [$newPartId]);
        
        apiSuccess(['part' => $part], 'Part created successfully', 201);
        break;
        
    case 'PUT':
        // Update part
        $user = requireAPIRole(['admin', 'manager']);
        
        if (!$id) {
            apiError('Part ID is required');
        }
        
        $input = getJsonInput();
        
        // Check if part exists
        $sql = "SELECT id FROM parts WHERE id = ?";
        if (!$db->fetchOne($sql, [$id])) {
            apiNotFound('Part not found');
        }
        
        // Build update query dynamically
        $updates = [];
        $params = [];
        
        $allowedFields = [
            'part_name', 'description', 'category_id', 'brand', 'model_compatibility',
            'cost_price', 'selling_price', 'quantity_in_stock',
            'reorder_level', 'location_in_store', 'warranty_months', 'status'
        ];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updates[] = "$field = ?";
                $params[] = sanitizeApiInput($input[$field]);
            }
        }
        
        // Handle supplier_id separately to allow NULL
        if (isset($input['supplier_id'])) {
            $updates[] = "supplier_id = ?";
            $params[] = !empty($input['supplier_id']) ? intval($input['supplier_id']) : NULL;
        }
        
        if (empty($updates)) {
            apiError('No fields to update');
        }
        
        $params[] = $id; // For WHERE clause
        $sql = "UPDATE parts SET " . implode(', ', $updates) . " WHERE id = ?";
        $db->query($sql, $params);
        
        // Log activity
        logActivity($user['user_id'], 'API Update Part', "Updated part ID: $id");
        
        // Get updated part
        $sql = "SELECT p.*, c.category_name, s.supplier_name 
                FROM parts p 
                LEFT JOIN categories c ON p.category_id = c.id 
                LEFT JOIN suppliers s ON p.supplier_id = s.id 
                WHERE p.id = ?";
        $part = $db->fetchOne($sql, [$id]);
        
        apiSuccess(['part' => $part], 'Part updated successfully');
        break;
        
    case 'DELETE':
        // Delete part (admin only)
        $user = requireAPIRole('admin');
        
        if (!$id) {
            apiError('Part ID is required');
        }
        
        // Check if part exists
        $sql = "SELECT part_name, part_number FROM parts WHERE id = ?";
        $part = $db->fetchOne($sql, [$id]);
        
        if (!$part) {
            apiNotFound('Part not found');
        }
        
        // Delete part
        $sql = "DELETE FROM parts WHERE id = ?";
        $db->query($sql, [$id]);
        
        // Log activity
        logActivity($user['user_id'], 'API Delete Part', "Deleted part: {$part['part_name']} ({$part['part_number']})");
        
        apiSuccess(null, 'Part deleted successfully');
        break;
        
    default:
        apiError('Method not allowed', 405);
}
