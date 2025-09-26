<?php
namespace KFood\Auth;

use PDO;
use Exception;
use KFood\Core\DatabaseConnection;

// If not using Composer's autoloader, manually require the DatabaseConnection file:
require_once __DIR__ . '/../Core/DatabaseConnection.php';

class AuthManager {
    private $db;
    private static $instance = null;
    
    // Security settings
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOGIN_TIMEOUT = 900; // 15 minutes
    private const TOKEN_EXPIRY = 3600; // 1 hour
    private const WS_TOKEN_EXPIRY = 1800; // 30 minutes
    
    private function __construct() {
        $this->db = DatabaseConnection::getInstance()->getConnection();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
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
    
    public function validateWSToken($token) {
        // Clean expired tokens first
        $this->cleanExpiredWSTokens();
        
        // Validate token
        $stmt = $this->db->prepare('
            SELECT wt.*, u.role, u.status
            FROM ws_tokens wt
            JOIN users u ON wt.user_id = u.id
            WHERE wt.token = ? 
            AND wt.expires_at > NOW()
            AND u.status = "active"
        ');
        
        $stmt->execute([$token]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            return ['valid' => false];
        }
        
        return [
            'valid' => true,
            'user_id' => $result['user_id'],
            'role' => $result['role']
        ];
    }
    
    public function login($username, $password) {
        // Check for too many login attempts
        if ($this->isAccountLocked($username)) {
            throw new Exception('Account temporarily locked due to too many login attempts');
        }
        
        $stmt = $this->db->prepare('
            SELECT id, password_hash, role, status, failed_login_attempts
            FROM users 
            WHERE username = ?
        ');
        
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->incrementLoginAttempts($username);
            throw new Exception('Invalid username or password');
        }
        
        if ($user['status'] !== 'active') {
            throw new Exception('Account is not active');
        }
        
        // Reset failed login attempts
        $this->resetLoginAttempts($user['id']);
        
        // Set session data
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['last_activity'] = time();
        
        return [
            'user_id' => $user['id'],
            'role' => $user['role']
        ];
    }
    
    private function cleanExpiredWSTokens() {
        $stmt = $this->db->prepare('DELETE FROM ws_tokens WHERE expires_at < NOW()');
        $stmt->execute();
    }
    
    private function isAccountLocked($username) {
        $stmt = $this->db->prepare('
            SELECT failed_login_attempts, last_failed_login 
            FROM users 
            WHERE username = ?
        ');
        
        $stmt->execute([$username]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            return false;
        }
        
        if ($result['failed_login_attempts'] >= self::MAX_LOGIN_ATTEMPTS) {
            $lockoutTime = strtotime($result['last_failed_login']) + self::LOGIN_TIMEOUT;
            if (time() < $lockoutTime) {
                return true;
            }
            // Reset if lockout period has passed
            $this->resetLoginAttempts($username);
        }
        
        return false;
    }
    
    private function incrementLoginAttempts($username) {
        $stmt = $this->db->prepare('
            UPDATE users 
            SET failed_login_attempts = COALESCE(failed_login_attempts, 0) + 1,
                last_failed_login = NOW()
            WHERE username = ?
        ');
        $stmt->execute([$username]);
    }
    
    private function resetLoginAttempts($userId) {
        $stmt = $this->db->prepare('
            UPDATE users 
            SET failed_login_attempts = 0,
                last_failed_login = NULL
            WHERE id = ?
        ');
        $stmt->execute([$userId]);
    }
    
    public function logout() {
        // Clear WebSocket tokens for the user
        if (isset($_SESSION['user_id'])) {
            $stmt = $this->db->prepare('DELETE FROM ws_tokens WHERE user_id = ?');
            $stmt->execute([$_SESSION['user_id']]);
        }
        
        // Clear session
        session_destroy();
    }
}