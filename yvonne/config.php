<?php
/**
 * API Configuration File
 * 
 * This file contains API configuration and helper functions
 */

require_once __DIR__ . '/../db.php';

// API Configuration
define('API_VERSION', '1.0');
define('API_BASE_URL', BASE_URL . '/api');
define('TOKEN_EXPIRY_HOURS', 24); // Token valid for 24 hours
define('API_RATE_LIMIT', 100); // Requests per hour per token

// Set headers for API responses
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Handle preflight OPTIONS requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// API Response Helper Functions
function apiResponse($success, $message = '', $data = null, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit();
}

function apiSuccess($data = null, $message = 'Operation successful') {
    apiResponse(true, $message, $data, 200);
}

function apiError($message = 'An error occurred', $httpCode = 400) {
    apiResponse(false, $message, null, $httpCode);
}

function apiNotFound($message = 'Resource not found') {
    apiResponse(false, $message, null, 404);
}

function apiUnauthorized($message = 'Unauthorized access') {
    apiResponse(false, $message, null, 401);
}

function apiForbidden($message = 'Access forbidden') {
    apiResponse(false, $message, null, 403);
}

// API Authentication Class
class APIAuth {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Authenticate user and generate token
     */
    public function login($username, $password) {
        // Get user by username
        $sql = "SELECT id, username, password, email, full_name, role, status FROM users WHERE username = ?";
        $user = $this->db->fetchOne($sql, [$username]);
        
        if (!$user) {
            return ['success' => false, 'message' => 'Invalid username or password'];
        }
        
        if ($user['status'] !== 'active') {
            return ['success' => false, 'message' => 'Your account is not active'];
        }
        
        if (!password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid username or password'];
        }
        
        // Generate token
        $token = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d H:i:s', strtotime('+' . TOKEN_EXPIRY_HOURS . ' hours'));
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        
        // Revoke any existing active tokens for this user (optional - comment out to allow multiple sessions)
        // $this->revokeUserTokens($user['id']);
        
        // Save token
        $sql = "INSERT INTO api_tokens (user_id, token, token_expiry, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)";
        $this->db->query($sql, [$user['id'], $token, $expiry, $ip_address, $user_agent]);
        
        // Update last login
        $sql = "UPDATE users SET last_login = NOW() WHERE id = ?";
        $this->db->query($sql, [$user['id']]);
        
        // Log activity
        logActivity($user['id'], 'API Login', 'User logged in via API');
        
        return [
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'token' => $token,
                'expires_at' => $expiry,
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]
        ];
    }
    
    /**
     * Validate token and get user
     */
    public function validateToken($token) {
        if (empty($token)) {
            return false;
        }
        
        $sql = "SELECT at.*, u.id as user_id, u.username, u.email, u.full_name, u.role, u.status 
                FROM api_tokens at 
                JOIN users u ON at.user_id = u.id 
                WHERE at.token = ? AND at.status = 'active'";
        $tokenData = $this->db->fetchOne($sql, [$token]);
        
        if (!$tokenData) {
            return false;
        }
        
        // Check if token is expired
        if (strtotime($tokenData['token_expiry']) < time()) {
            // Mark token as expired
            $sql = "UPDATE api_tokens SET status = 'revoked' WHERE id = ?";
            $this->db->query($sql, [$tokenData['id']]);
            return false;
        }
        
        // Check if user is active
        if ($tokenData['status'] !== 'active') {
            return false;
        }
        
        // Update last used timestamp
        $sql = "UPDATE api_tokens SET last_used = NOW() WHERE id = ?";
        $this->db->query($sql, [$tokenData['id']]);
        
        return [
            'user_id' => $tokenData['user_id'],
            'username' => $tokenData['username'],
            'full_name' => $tokenData['full_name'],
            'email' => $tokenData['email'],
            'role' => $tokenData['role']
        ];
    }
    
    /**
     * Logout - revoke token
     */
    public function logout($token) {
        $sql = "UPDATE api_tokens SET status = 'revoked' WHERE token = ? AND status = 'active'";
        $this->db->query($sql, [$token]);
        return ['success' => true, 'message' => 'Logged out successfully'];
    }
    
    /**
     * Revoke all tokens for a user
     */
    public function revokeUserTokens($user_id) {
        $sql = "UPDATE api_tokens SET status = 'revoked' WHERE user_id = ? AND status = 'active'";
        $this->db->query($sql, [$user_id]);
    }
    
    /**
     * Clean up expired tokens
     */
    public function cleanupExpiredTokens() {
        $sql = "UPDATE api_tokens SET status = 'revoked' WHERE token_expiry < NOW() AND status = 'active'";
        $this->db->query($sql);
    }
}

// Get Authorization header
function getBearerToken() {
    $headers = null;
    
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $headers = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        if (isset($requestHeaders['Authorization'])) {
            $headers = $requestHeaders['Authorization'];
        }
    }
    
    if (!empty($headers)) {
        if (preg_match('/Bearer\s(\S+)/', $headers, $matches)) {
            return $matches[1];
        }
    }
    
    return null;
}

// Require authentication for protected endpoints
function requireAPIAuth() {
    $token = getBearerToken();
    
    if (empty($token)) {
        apiUnauthorized('No authentication token provided');
    }
    
    $auth = new APIAuth();
    $user = $auth->validateToken($token);
    
    if (!$user) {
        apiUnauthorized('Invalid or expired token');
    }
    
    return $user;
}

// Check user role
function requireAPIRole($requiredRole) {
    $user = requireAPIAuth();
    
    if (is_array($requiredRole)) {
        if (!in_array($user['role'], $requiredRole)) {
            apiForbidden('Insufficient permissions');
        }
    } else {
        if ($user['role'] !== $requiredRole) {
            apiForbidden('Insufficient permissions');
        }
    }
    
    return $user;
}

// Get JSON input
function getJsonInput() {
    $input = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        apiError('Invalid JSON input');
    }
    return $input ?: [];
}

// Sanitize input for API
function sanitizeApiInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeApiInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}
