<?php
/**
 * API Main Router
 * 
 * This file routes API requests to the appropriate endpoint handlers
 * 
 * Usage:
 * /api/ - API info
 * /api/auth - Authentication endpoints
 * /api/inventory - Inventory endpoints
 * /api/sales - Sales endpoints
 * /api/customers - Customer endpoints
 * /api/categories - Category endpoints
 * /api/suppliers - Supplier endpoints
 */

require_once __DIR__ . '/config.php';

// Get the request path
$request_uri = $_SERVER['REQUEST_URI'];
$base_path = '/yvonne/api/';

// Remove base path and query string
$path = parse_url($request_uri, PHP_URL_PATH);
$path = str_replace($base_path, '', $path);
$path = trim($path, '/');

// Remove 'index.php' if present
$path = str_replace('index.php', '', $path);
$path = trim($path, '/');

// Parse the endpoint
$parts = explode('/', $path);
$endpoint = $parts[0] ?? '';
$resource_id = $parts[1] ?? null;

// Add id to GET params if present
if ($resource_id && is_numeric($resource_id)) {
    $_GET['id'] = $resource_id;
}

// Route to appropriate handler
switch ($endpoint) {
    case '':
    case 'index':
        // API Info
        apiSuccess([
            'name' => 'Auto Parts Stock Management API',
            'version' => API_VERSION,
            'endpoints' => [
                'auth' => [
                    'POST /api/auth' => 'Login and get token',
                    'POST /api/auth?action=logout' => 'Logout (revoke token)',
                    'GET /api/auth' => 'Verify token'
                ],
                'inventory' => [
                    'GET /api/inventory' => 'List all parts (filters: category_id, status, search, page, limit)',
                    'GET /api/inventory/{id}' => 'Get single part details',
                    'POST /api/inventory' => 'Create new part (admin/manager)',
                    'PUT /api/inventory/{id}' => 'Update part (admin/manager)',
                    'DELETE /api/inventory/{id}' => 'Delete part (admin)',
                    'GET /api/inventory?action=low-stock' => 'Get low stock items'
                ],
                'sales' => [
                    'GET /api/sales' => 'List all sales (filters: customer_id, payment_status, date_from, date_to)',
                    'GET /api/sales/{id}' => 'Get sale details with items',
                    'POST /api/sales' => 'Create new sale',
                    'PUT /api/sales/{id}/status' => 'Update sale status (admin/manager)',
                    'GET /api/sales?action=summary' => 'Get sales summary/report'
                ],
                'customers' => [
                    'GET /api/customers' => 'List all customers (filters: search, customer_type)',
                    'GET /api/customers/{id}' => 'Get customer details with sales history',
                    'POST /api/customers' => 'Create new customer',
                    'PUT /api/customers/{id}' => 'Update customer',
                    'DELETE /api/customers/{id}' => 'Delete/deactivate customer (admin)'
                ],
                'categories' => [
                    'GET /api/categories' => 'List all categories',
                    'GET /api/categories/{id}' => 'Get category details',
                    'POST /api/categories' => 'Create new category (admin/manager)',
                    'PUT /api/categories/{id}' => 'Update category (admin/manager)',
                    'DELETE /api/categories/{id}' => 'Delete category (admin)'
                ],
                'suppliers' => [
                    'GET /api/suppliers' => 'List all suppliers (filter: status)',
                    'GET /api/suppliers/{id}' => 'Get supplier details with parts',
                    'POST /api/suppliers' => 'Create new supplier (admin/manager)',
                    'PUT /api/suppliers/{id}' => 'Update supplier (admin/manager)',
                    'DELETE /api/suppliers/{id}' => 'Delete/deactivate supplier (admin)'
                ]
            ],
            'authentication' => 'Include "Authorization: Bearer {token}" header for protected endpoints',
            'response_format' => [
                'success' => 'boolean',
                'message' => 'string',
                'data' => 'mixed',
                'timestamp' => 'Y-m-d H:i:s'
            ]
        ], 'API is running');
        break;
        
    case 'auth':
        require_once __DIR__ . '/auth.php';
        break;
        
    case 'inventory':
        require_once __DIR__ . '/inventory.php';
        break;
        
    case 'sales':
        require_once __DIR__ . '/sales.php';
        break;
        
    case 'customers':
        require_once __DIR__ . '/customers.php';
        break;
        
    case 'categories':
        require_once __DIR__ . '/categories.php';
        break;
        
    case 'suppliers':
        require_once __DIR__ . '/suppliers.php';
        break;
        
    default:
        apiNotFound('Endpoint not found. Visit /api/ for available endpoints.');
        break;
}
