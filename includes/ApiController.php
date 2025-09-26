<?php
abstract class ApiController {
    protected $db;
    protected $ws;
    
    public function __construct() {
        header('Content-Type: application/json');
        $this->db = DatabaseManager::getInstance();
        $this->ws = WebSocketManager::getInstance();
    }
    
    protected function success($message = '', $data = null) {
        $response = ['success' => true];
        if ($message) $response['message'] = $message;
        if ($data !== null) $response['data'] = $data;
        echo json_encode($response);
        exit;
    }
    
    protected function error($message, $code = 400) {
        http_response_code($code);
        echo json_encode([
            'success' => false,
            'message' => $message
        ]);
        exit;
    }
    
    protected function requireMethod($method) {
        if ($_SERVER['REQUEST_METHOD'] !== strtoupper($method)) {
            $this->error('Method not allowed', 405);
        }
    }
    
    protected function requireParams($params) {
        foreach ($params as $param) {
            if (!isset($_POST[$param]) || empty($_POST[$param])) {
                $this->error("Missing required parameter: $param");
            }
        }
    }
    
    protected function getParam($key, $default = null) {
        return $_POST[$key] ?? $_GET[$key] ?? $default;
    }
    
    protected function sanitize($data) {
        if (is_array($data)) {
            return array_map([$this, 'sanitize'], $data);
        }
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }
    
    abstract public function handle();
}