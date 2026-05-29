<?php
/**
 * Categories API Endpoints
 * 
 * GET /api/categories - List all categories
 * GET /api/categories/{id} - Get single category with parts count
 * POST /api/categories - Create new category (admin/manager)
 * PUT /api/categories/{id} - Update category (admin/manager)
 * DELETE /api/categories/{id} - Delete category (admin only)
 */

require_once __DIR__ . '/config.php';

$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

$id = $_GET['id'] ?? null;

switch ($method) {
    case 'GET':
        if ($id) {
            // Get single category
            requireAPIAuth();
            
            $sql = "SELECT c.*, 
                    (SELECT COUNT(*) FROM parts WHERE category_id = c.id) as parts_count,
                    parent.category_name as parent_name
                    FROM categories c
                    LEFT JOIN categories parent ON c.parent_id = parent.id
                    WHERE c.id = ?";
            $category = $db->fetchOne($sql, [$id]);
            
            if (!$category) {
                apiNotFound('Category not found');
            }
            
            apiSuccess(['category' => $category], 'Category retrieved successfully');
        } else {
            // List all categories
            requireAPIAuth();
            
            $sql = "SELECT c.*, 
                    (SELECT COUNT(*) FROM parts WHERE category_id = c.id) as parts_count,
                    parent.category_name as parent_name
                    FROM categories c
                    LEFT JOIN categories parent ON c.parent_id = parent.id
                    ORDER BY c.category_name ASC";
            $categories = $db->fetchAll($sql);
            
            apiSuccess(['categories' => $categories], 'Categories retrieved successfully');
        }
        break;
        
    case 'POST':
        // Create new category
        $user = requireAPIRole(['admin', 'manager']);
        $input = getJsonInput();
        
        if (empty($input['category_name'])) {
            apiError('Category name is required');
        }
        
        $category_name = sanitizeApiInput($input['category_name']);
        $description = sanitizeApiInput($input['description'] ?? '');
        $parent_id = !empty($input['parent_id']) ? intval($input['parent_id']) : null;
        
        // Check if category_name already exists
        $sql = "SELECT id FROM categories WHERE category_name = ?";
        if ($db->fetchOne($sql, [$category_name])) {
            apiError('Category name already exists');
        }
        
        $sql = "INSERT INTO categories (category_name, description, parent_id) VALUES (?, ?, ?)";
        $db->query($sql, [$category_name, $description, $parent_id]);
        
        $newCategoryId = $db->lastInsertId();
        
        // Log activity
        logActivity($user['user_id'], 'API Create Category', "Created category: $category_name");
        
        $sql = "SELECT * FROM categories WHERE id = ?";
        $category = $db->fetchOne($sql, [$newCategoryId]);
        
        apiSuccess(['category' => $category], 'Category created successfully', 201);
        break;
        
    case 'PUT':
        // Update category
        $user = requireAPIRole(['admin', 'manager']);
        
        if (!$id) {
            apiError('Category ID is required');
        }
        
        $input = getJsonInput();
        
        // Check if category exists
        $sql = "SELECT id FROM categories WHERE id = ?";
        if (!$db->fetchOne($sql, [$id])) {
            apiNotFound('Category not found');
        }
        
        $updates = [];
        $params = [];
        
        if (isset($input['category_name'])) {
            $updates[] = "category_name = ?";
            $params[] = sanitizeApiInput($input['category_name']);
        }
        
        if (isset($input['description'])) {
            $updates[] = "description = ?";
            $params[] = sanitizeApiInput($input['description']);
        }
        
        if (array_key_exists('parent_id', $input)) {
            $updates[] = "parent_id = ?";
            $params[] = !empty($input['parent_id']) ? intval($input['parent_id']) : null;
        }
        
        if (empty($updates)) {
            apiError('No fields to update');
        }
        
        $params[] = $id;
        $sql = "UPDATE categories SET " . implode(', ', $updates) . " WHERE id = ?";
        $db->query($sql, $params);
        
        // Log activity
        logActivity($user['user_id'], 'API Update Category', "Updated category ID: $id");
        
        $sql = "SELECT * FROM categories WHERE id = ?";
        $category = $db->fetchOne($sql, [$id]);
        
        apiSuccess(['category' => $category], 'Category updated successfully');
        break;
        
    case 'DELETE':
        // Delete category
        $user = requireAPIRole('admin');
        
        if (!$id) {
            apiError('Category ID is required');
        }
        
        // Check if category exists
        $sql = "SELECT category_name FROM categories WHERE id = ?";
        $category = $db->fetchOne($sql, [$id]);
        
        if (!$category) {
            apiNotFound('Category not found');
        }
        
        // Check if category has parts
        $sql = "SELECT COUNT(*) as count FROM parts WHERE category_id = ?";
        $result = $db->fetchOne($sql, [$id]);
        
        if ($result['count'] > 0) {
            apiError('Cannot delete category that has parts. Reassign parts first.');
        }
        
        $sql = "DELETE FROM categories WHERE id = ?";
        $db->query($sql, [$id]);
        
        // Log activity
        logActivity($user['user_id'], 'API Delete Category', "Deleted category: {$category['category_name']}");
        
        apiSuccess(null, 'Category deleted successfully');
        break;
        
    default:
        apiError('Method not allowed', 405);
}
