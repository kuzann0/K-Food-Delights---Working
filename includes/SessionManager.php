<?php
class SessionManager {
    private static $instance = null;
    private $config;
    
    private function __construct() {
        $this->config = require __DIR__ . '/../config/app.php';
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new SessionManager();
        }
        return self::$instance;
    }
    
    public function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            // Set secure session parameters
            ini_set('session.cookie_httponly', 1);
            ini_set('session.use_only_cookies', 1);
            ini_set('session.cookie_secure', 1);
            
            session_set_cookie_params([
                'lifetime' => $this->config['session']['lifetime'],
                'path' => '/',
                'domain' => '',
                'secure' => $this->config['session']['secure'],
                'httponly' => $this->config['session']['httponly']
            ]);
            
            session_start();
        }
        
        // Regenerate session ID periodically
        if (!isset($_SESSION['last_regeneration']) || 
            time() - $_SESSION['last_regeneration'] > 300) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
    
    public function validateSession($roleId = null) {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        if ($roleId !== null && $_SESSION['role_id'] !== $roleId) {
            return false;
        }
        
        // Check session timeout
        if (isset($_SESSION['last_activity']) && 
            (time() - $_SESSION['last_activity'] > $this->config['session']['lifetime'])) {
            $this->destroySession();
            return false;
        }
        
        $_SESSION['last_activity'] = time();
        return true;
    }
    
    public function destroySession() {
        session_unset();
        session_destroy();
        
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
    }
    
    public function setUserSession($userData) {
        $_SESSION['user_id'] = $userData['user_id'];
        $_SESSION['username'] = $userData['username'];
        $_SESSION['role_id'] = $userData['role_id'];
        $_SESSION['last_activity'] = time();
    }
}