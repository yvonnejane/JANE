<?php
/**
 * API Authentication Endpoints
 * 
 * POST /api/auth/login - Login and get token
 * POST /api/auth/logout - Logout (revoke token)
 * GET /api/auth/verify - Verify token and get user info
 */

require_once __DIR__ . '/config.php';

$auth = new APIAuth();
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'POST':
        $input = getJsonInput();
        $action = $_GET['action'] ?? '';
        
        if (isset($_GET['action']) && $_GET['action'] === 'logout') {
            // Logout endpoint
            $token = getBearerToken();
            if (empty($token)) {
                apiError('No token provided');
            }
            $result = $auth->logout($token);
            apiSuccess($result, $result['message']);
        } else {
            // Login endpoint
            $username = sanitizeApiInput($input['username'] ?? '');
            $password = $input['password'] ?? '';
            
            if (empty($username) || empty($password)) {
                apiError('Username and password are required');
            }
            
            $result = $auth->login($username, $password);
            
            if ($result['success']) {
                apiSuccess($result['data'], $result['message']);
            } else {
                apiError($result['message'], 401);
            }
        }
        break;
        
    case 'GET':
        // Verify token endpoint
        $token = getBearerToken();
        if (empty($token)) {
            apiUnauthorized('No token provided');
        }
        
        $user = $auth->validateToken($token);
        if (!$user) {
            apiUnauthorized('Invalid or expired token');
        }
        
        apiSuccess(['user' => $user], 'Token is valid');
        break;
        
    default:
        apiError('Method not allowed', 405);
}
