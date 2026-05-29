<?php
/**
 * Suppliers API Endpoints
 * 
 * GET /api/suppliers - List all suppliers
 * GET /api/suppliers/{id} - Get single supplier with parts supplied
 * POST /api/suppliers - Create new supplier (admin/manager)
 * PUT /api/suppliers/{id} - Update supplier (admin/manager)
 * DELETE /api/suppliers/{id} - Delete supplier (admin only)
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

$id = $_GET['id'] ?? null;

switch ($method) {
    case 'GET':
        if ($id) {
            // Get single supplier with parts
            requireAPIAuth();
            
            $sql = "SELECT * FROM suppliers WHERE id = ?";
            $supplier = $db->fetchOne($sql, [$id]);
            
            if (!$supplier) {
                apiNotFound('Supplier not found');
            }
            
            // Get parts supplied by this supplier
            $sql = "SELECT p.*, c.category_name 
                    FROM parts p 
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.supplier_id = ? 
                    ORDER BY p.part_name ASC";
            $parts = $db->fetchAll($sql, [$id]);
            
            $supplier['parts'] = $parts;
            
            apiSuccess(['supplier' => $supplier], 'Supplier retrieved successfully');
        } else {
            // List all suppliers
            requireAPIAuth();
            
            $status = $_GET['status'] ?? null;
            
            $where = ["1=1"];
            $params = [];
            
            if ($status) {
                $where[] = "status = ?";
                $params[] = $status;
            }
            
            $whereClause = implode(' AND ', $where);
            
            $sql = "SELECT s.*, 
                    (SELECT COUNT(*) FROM parts WHERE supplier_id = s.id) as parts_count
                    FROM suppliers s
                    WHERE $whereClause
                    ORDER BY s.supplier_name ASC";
            $suppliers = $db->fetchAll($sql, $params);
            
            apiSuccess(['suppliers' => $suppliers], 'Suppliers retrieved successfully');
        }
        break;
        
    case 'POST':
        // Create new supplier
        $user = requireAPIRole(['admin', 'manager']);
        $input = getJsonInput();
        
        if (empty($input['supplier_name'])) {
            apiError('Supplier name is required');
        }
        
        $supplier_name = sanitizeApiInput($input['supplier_name']);
        $contact_person = sanitizeApiInput($input['contact_person'] ?? '');
        $email = sanitizeApiInput($input['email'] ?? '');
        $phone = sanitizeApiInput($input['phone'] ?? '');
        $address = sanitizeApiInput($input['address'] ?? '');
        $city = sanitizeApiInput($input['city'] ?? '');
        $country = sanitizeApiInput($input['country'] ?? '');
        
        $sql = "INSERT INTO suppliers (supplier_name, contact_person, email, phone, address, city, country)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        $db->query($sql, [$supplier_name, $contact_person, $email, $phone, $address, $city, $country]);
        
        $newSupplierId = $db->lastInsertId();
        
        // Log activity
        logActivity($user['user_id'], 'API Create Supplier', "Created supplier: $supplier_name");
        
        $sql = "SELECT * FROM suppliers WHERE id = ?";
        $supplier = $db->fetchOne($sql, [$newSupplierId]);
        
        apiSuccess(['supplier' => $supplier], 'Supplier created successfully', 201);
        break;
        
    case 'PUT':
        // Update supplier
        $user = requireAPIRole(['admin', 'manager']);
        
        if (!$id) {
            apiError('Supplier ID is required');
        }
        
        $input = getJsonInput();
        
        // Check if supplier exists
        $sql = "SELECT id FROM suppliers WHERE id = ?";
        if (!$db->fetchOne($sql, [$id])) {
            apiNotFound('Supplier not found');
        }
        
        $updates = [];
        $params = [];
        
        $allowedFields = [
            'supplier_name', 'contact_person', 'email', 'phone', 
            'address', 'city', 'country', 'status'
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
        $sql = "UPDATE suppliers SET " . implode(', ', $updates) . " WHERE id = ?";
        $db->query($sql, $params);
        
        // Log activity
        logActivity($user['user_id'], 'API Update Supplier', "Updated supplier ID: $id");
        
        $sql = "SELECT * FROM suppliers WHERE id = ?";
        $supplier = $db->fetchOne($sql, [$id]);
        
        apiSuccess(['supplier' => $supplier], 'Supplier updated successfully');
        break;
        
    case 'DELETE':
        // Delete supplier
        $user = requireAPIRole('admin');
        
        if (!$id) {
            apiError('Supplier ID is required');
        }
        
        // Check if supplier exists
        $sql = "SELECT supplier_name FROM suppliers WHERE id = ?";
        $supplier = $db->fetchOne($sql, [$id]);
        
        if (!$supplier) {
            apiNotFound('Supplier not found');
        }
        
        // Check if supplier has parts
        $sql = "SELECT COUNT(*) as count FROM parts WHERE supplier_id = ?";
        $result = $db->fetchOne($sql, [$id]);
        
        if ($result['count'] > 0) {
            // Don't delete, just deactivate
            $sql = "UPDATE suppliers SET status = 'inactive' WHERE id = ?";
            $db->query($sql, [$id]);
            $message = 'Supplier deactivated (has associated parts)';
        } else {
            $sql = "DELETE FROM suppliers WHERE id = ?";
            $db->query($sql, [$id]);
            $message = 'Supplier deleted successfully';
        }
        
        // Log activity
        logActivity($user['user_id'], 'API Delete Supplier', "Supplier: {$supplier['supplier_name']}");
        
        apiSuccess(null, $message);
        break;
        
    default:
        apiError('Method not allowed', 405);
}
