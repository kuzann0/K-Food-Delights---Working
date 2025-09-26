<?php
namespace KFoodDelights\Auth;

use PDO;
use Exception;
use KFoodDelights\Core\DatabaseConnection;

class AuthManager {
    private $db;
    private static $instance = null;
    
    // Security settings
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOGIN_TIMEOUT = 900; // 15 minutes
    private const TOKEN_EXPIRY = 3600; // 1 hour
    private const WS_TOKEN_EXPIRY = 1800; // 30 minutes
    
    // Role constants
    private const ROLE_ADMIN = 1;
    private const ROLE_CUSTOMER = 2;
    private const ROLE_CREW = 3;
    
    private function __construct() {
        $this->db = DatabaseConnection::getInstance()->getConnection();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function isAuthenticated() {
        return isset($_SESSION['user_id']) && $this->validateSession($_SESSION['user_id']);
    }
    
    public function hasRole($roleName) {
        if (!$this->isAuthenticated()) {
            return false;
        }
        
        $roleMap = [
            'admin' => self::ROLE_ADMIN,
            'customer' => self::ROLE_CUSTOMER,
            'crew' => self::ROLE_CREW
        ];
        
        $roleId = $roleMap[strtolower($roleName)] ?? null;
        if (!$roleId) {
            return false;
        }
        
        return $_SESSION['role_id'] == $roleId;
    }
    
    public function generateWSToken($userId = null) {
        if (!$userId && isset($_SESSION['user_id'])) {
            $userId = $_SESSION['user_id'];
        }
        
        if (!$userId) {
            throw new Exception('User ID required for WebSocket token generation');
        }
        
        // Generate a secure random token
        $token = bin2hex(random_bytes(32));
        $expiryTime = date('Y-m-d H:i:s', time() + self::WS_TOKEN_EXPIRY);
        
        // Store token in database
        $stmt = $this->db->prepare('
            INSERT INTO ws_tokens (token, user_id, expires_at) 
            VALUES (?, ?, ?)
        ');
        
        if (!$stmt->execute([$token, $userId, $expiryTime])) {
            throw new Exception('Failed to store WebSocket token');
        }
        
        return $token;
    }
    
    public function login($username, $password) {
        // Get user from admin_users table
        $stmt = $this->db->prepare('
            SELECT admin_id, password, role_id, is_active
            FROM admin_users
            WHERE username = ?
        ');
        
        if (!$stmt->execute([$username])) {
            throw new Exception('Login failed');
        }
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Verify credentials and active status
        if (!$user || !$user['is_active'] || !password_verify($password, $user['password'])) {
            throw new Exception('Invalid username or password');
        }
        
        // Create session
        $this->createSession($user['admin_id']);
        $_SESSION['role_id'] = $user['role_id'];
        
        // Update last login
        $stmt = $this->db->prepare('
            UPDATE admin_users
            SET last_login = NOW()
            WHERE admin_id = ?
        ');
        $stmt->execute([$user['admin_id']]);
        
        return [
            'user_id' => $user['admin_id'],
            'role_id' => $user['role_id']
        ];
    }
    
    public function validateWSToken($token) {
        $stmt = $this->db->prepare('
            SELECT user_id, expires_at 
            FROM ws_tokens 
            WHERE token = ? 
            AND expires_at > NOW() 
            AND is_revoked = 0
        ');
        
        if (!$stmt->execute([$token])) {
            throw new Exception('Failed to validate WebSocket token');
        }
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            return false;
        }
        
        return $result['user_id'];
    }
    
    public function revokeWSToken($token) {
        $stmt = $this->db->prepare('
            UPDATE ws_tokens 
            SET is_revoked = 1 
            WHERE token = ?
        ');
        
        return $stmt->execute([$token]);
    }
    
    protected function createSession($userId) {
        $token = bin2hex(random_bytes(32));
        $expiryTime = date('Y-m-d H:i:s', time() + self::TOKEN_EXPIRY);
        
        $stmt = $this->db->prepare('
            INSERT INTO user_sessions (user_id, token, expires_at)
            VALUES (?, ?, ?)
        ');
        
        if (!$stmt->execute([$userId, $token, $expiryTime])) {
            throw new Exception('Failed to create session');
        }
        
        $_SESSION['user_id'] = $userId;
        return true;
    }
    
    public function validateSession($userId) {
        // First check if user exists and is active
        $stmt = $this->db->prepare('
            SELECT COUNT(*) 
            FROM admin_users 
            WHERE admin_id = ? 
            AND is_active = 1
        ');
        
        if (!$stmt->execute([$userId]) || (int)$stmt->fetchColumn() === 0) {
            return false;
        }
        
        // Then check for valid session
        $stmt = $this->db->prepare('
            SELECT COUNT(*) 
            FROM user_sessions 
            WHERE user_id = ? 
            AND expires_at > NOW()
        ');
        
        if (!$stmt->execute([$userId])) {
            return false;
        }
        
        return (int)$stmt->fetchColumn() > 0;
    }
    
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            // Mark sessions as expired
            $stmt = $this->db->prepare('
                UPDATE user_sessions 
                SET expires_at = NOW() 
                WHERE user_id = ?
            ');
            
            $stmt->execute([$_SESSION['user_id']]);
        }
        
        // Clear session data
        session_destroy();
    }
    
    public function cleanup() {
        // Clean up expired tokens and sessions
        $stmt = $this->db->prepare('
            DELETE FROM ws_tokens 
            WHERE expires_at < NOW() 
            OR is_revoked = 1
        ');
        $stmt->execute();
        
        $stmt = $this->db->prepare('
            DELETE FROM user_sessions 
            WHERE expires_at < NOW()
        ');
        
        return $stmt->execute();
    }
}