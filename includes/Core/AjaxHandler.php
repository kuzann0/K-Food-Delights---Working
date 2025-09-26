<?php
namespace KFoodDelights\Core;

use PDO;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use KFood\Monitoring\ErrorTracker;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

class SecurityException extends Exception {}
class RateLimitException extends Exception {}
class ValidationException extends Exception {}

class AjaxHandler {
    private const DEFAULT_RATE_LIMIT = 60;
    private const DEFAULT_RATE_WINDOW = 60;
    private const HTTP_TOO_MANY_REQUESTS = 429;
    private const HTTP_BAD_REQUEST = 400;
    private const HTTP_SERVER_ERROR = 500;

    private static ?self $instance = null;
    private static ?PDO $dbConnection = null;
    private ?ErrorTracker $errorTracker = null;
    private ?Logger $logger = null;
    private array $rateLimit = [];
    private array $config = [];
    private string $csrfToken;
    private ?PDO $db = null;

    private function __construct() {
        $this->initializeComponents();
        $this->csrfToken = $_SESSION['csrf_token'] ?? $this->generateCsrfToken();
    }

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function initializeComponents(): void {
        try {
            // Load configuration
            $configPath = __DIR__ . '/../config/ajax-config.php';
            if (!file_exists($configPath)) {
                throw new RuntimeException('Ajax configuration file not found');
            }
            $this->config = require $configPath;

            // Validate configuration
            $this->validateConfiguration();
            
            // Initialize database connection
            if (self::$dbConnection === null) {
                require_once __DIR__ . '/../database.php';
                self::$dbConnection = initPDOConnection();
            }
            $this->db = self::$dbConnection;
            
            // Initialize logger
            $this->logger = new Logger('ajax');
            $this->logger->pushHandler(new StreamHandler(
                __DIR__ . '/../../logs/ajax.log',
                Logger::DEBUG
            ));
            
            // Initialize error tracker
            require_once __DIR__ . '/../ErrorTracker.php';
            $this->errorTracker = new ErrorTracker(self::$dbConnection, $this->logger);

        } catch (Exception $e) {
            error_log("Failed to initialize AjaxHandler: " . $e->getMessage());
            throw new RuntimeException('Failed to initialize system components', 0, $e);
        }
    }

    private function validateConfiguration(): void {
        $requiredKeys = ['rateLimit', 'rateWindowSeconds', 'endpoints'];
        foreach ($requiredKeys as $key) {
            if (!isset($this->config[$key])) {
                throw new RuntimeException("Missing required configuration key: {$key}");
            }
        }
    }

    private function generateCsrfToken(): string {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        return $token;
    }

    public function getCsrfToken(): string {
        return $this->csrfToken;
    }

    public function handleRequest(string $endpoint, ?array $data = null, string $method = 'GET'): string {
        try {
            // Validate CSRF token for non-GET requests
            if ($method !== 'GET' && !$this->validateCsrfToken()) {
                throw new SecurityException('Invalid CSRF token');
            }

            // Sanitize input data
            $data = $this->sanitizeInput($data);

            // Rate limiting check
            if (!$this->checkRateLimit()) {
                http_response_code(self::HTTP_TOO_MANY_REQUESTS);
                throw new RateLimitException('Rate limit exceeded');
            }

            // Validate request
            $this->validateRequest($endpoint, $data);

            // Process request based on endpoint
            $result = $this->processRequest($endpoint, $data, $method);

            // Format successful response
            return $this->formatResponse(true, $result);

        } catch (RateLimitException $e) {
            $this->logError($e, $endpoint, 'Rate Limit Error');
            return $this->formatResponse(false, null, $e->getMessage(), self::HTTP_TOO_MANY_REQUESTS);
        } catch (ValidationException $e) {
            $this->logError($e, $endpoint, 'Validation Error');
            return $this->formatResponse(false, null, $e->getMessage(), self::HTTP_BAD_REQUEST);
        } catch (SecurityException $e) {
            $this->logError($e, $endpoint, 'Security Error');
            return $this->formatResponse(false, null, 'Invalid request', self::HTTP_BAD_REQUEST);
        } catch (Exception $e) {
            $this->logError($e, $endpoint, 'System Error');
            return $this->formatResponse(false, null, 'An internal error occurred', self::HTTP_SERVER_ERROR);
        }
    }

    private function validateCsrfToken(): bool {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return hash_equals($this->csrfToken, $headerToken);
    }

    private function sanitizeInput(?array $data): ?array {
        if ($data === null) {
            return null;
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            // Sanitize string values
            if (is_string($value)) {
                $sanitized[$key] = htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
            } 
            // Recursively sanitize arrays
            elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeInput($value);
            }
            // Keep other types as is
            else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    private function logError(Exception $e, string $endpoint, string $type): void {
        // Log to Monolog
        $this->logger->error($type, [
            'endpoint' => $endpoint,
            'error' => $e->getMessage(),
            'code' => $e->getCode(),
            'trace' => $e->getTraceAsString(),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        
        // Track error with ErrorTracker
        $this->errorTracker->captureError($e, [
            'endpoint' => $endpoint,
            'type' => $type
        ]);
    }

    private function checkRateLimit(): bool {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $currentTime = time();
        $window = $this->config['rateWindowSeconds'] ?? self::DEFAULT_RATE_WINDOW;
        $limit = $this->config['rateLimit'] ?? self::DEFAULT_RATE_LIMIT;
        
        // Clean up old rate limit entries
        $this->rateLimit = array_filter($this->rateLimit, function($entry) use ($currentTime, $window) {
            return $entry['timestamp'] > ($currentTime - $window);
        });

        // Count requests in current window
        $requestCount = count(array_filter($this->rateLimit, function($entry) use ($clientIp) {
            return $entry['ip'] === $clientIp;
        }));

        // Check if limit exceeded
        if ($requestCount >= $limit) {
            $oldestRequest = current(array_filter($this->rateLimit, function($entry) use ($clientIp) {
                return $entry['ip'] === $clientIp;
            }));
            $resetTime = $oldestRequest['timestamp'] + $window;
            $retryAfter = max(0, $resetTime - $currentTime);
            
            header('X-RateLimit-Limit: ' . $limit);
            header('X-RateLimit-Remaining: 0');
            header('X-RateLimit-Reset: ' . $resetTime);
            header('Retry-After: ' . $retryAfter);
            return false;
        }

        // Add new request to tracking
        $this->rateLimit[] = [
            'ip' => $clientIp,
            'timestamp' => $currentTime
        ];

        // Set rate limit headers
        header('X-RateLimit-Limit: ' . $limit);
        header('X-RateLimit-Remaining: ' . ($limit - $requestCount - 1));
        header('X-RateLimit-Reset: ' . ($currentTime + $window));

        return true;
    }

    private function validateRequest(string $endpoint, ?array $data): void {
        if (!isset($this->config['endpoints'][$endpoint])) {
            throw new ValidationException('Invalid endpoint');
        }

        $endpointConfig = $this->config['endpoints'][$endpoint];
        
        // Validate HTTP method
        if (isset($endpointConfig['method']) && 
            $endpointConfig['method'] !== $_SERVER['REQUEST_METHOD']) {
            throw new ValidationException('Invalid HTTP method');
        }

        // Validate input data
        $validation = $endpointConfig['validation'] ?? [];
        if (!empty($validation) && !empty($data)) {
            foreach ($validation as $field => $rules) {
                $this->validateField($field, $data[$field] ?? null, $rules);
            }
        }
    }

    private function validateField(string $field, $value, array $rules): void {
        foreach ($rules as $rule => $constraint) {
            switch ($rule) {
                case 'required':
                    if ($constraint && $value === null) {
                        throw new ValidationException("Field '{$field}' is required");
                    }
                    break;
                    
                case 'type':
                    if ($value !== null && gettype($value) !== $constraint) {
                        throw new ValidationException("Field '{$field}' must be of type {$constraint}");
                    }
                    break;
                    
                case 'min':
                    if ($value !== null && is_numeric($value) && $value < $constraint) {
                        throw new ValidationException("Field '{$field}' must be at least {$constraint}");
                    }
                    break;
                    
                case 'max':
                    if ($value !== null && is_numeric($value) && $value > $constraint) {
                        throw new ValidationException("Field '{$field}' must be at most {$constraint}");
                    }
                    break;
                    
                case 'pattern':
                    if ($value !== null && !preg_match($constraint, $value)) {
                        throw new ValidationException("Field '{$field}' has invalid format");
                    }
                    break;
            }
        }
    }

    private function processRequest(string $endpoint, ?array $data, string $method): mixed {
        $handler = $this->config['endpoints'][$endpoint]['handler'] ?? null;
        
        if (!$handler || !method_exists($this, $handler)) {
            throw new ValidationException('Endpoint handler not implemented');
        }

        return $this->$handler($data, $method);
    }

    private function formatResponse(bool $success, mixed $data = null, ?string $error = null, int $statusCode = 200): string {
        http_response_code($statusCode);
        
        $response = [
            'success' => $success,
            'data' => $data,
            'error' => $error,
            'timestamp' => date('Y-m-d H:i:s'),
            'requestId' => uniqid('req_', true)
        ];

        if ($statusCode >= 400) {
            $response['code'] = $statusCode;
        }

        header('Content-Type: application/json; charset=utf-8');
        return json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Get order status
     * @throws ValidationException
     */
    protected function handleOrderStatus(?array $data): array {
        if (!isset($data['orderId'])) {
            throw new ValidationException('Order ID required');
        }

        $sql = "SELECT o.*, 
                       u.name as customer_name,
                       p.status as payment_status
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.id
                LEFT JOIN payments p ON o.order_id = p.order_id
                WHERE o.order_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$data['orderId']]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order) {
            throw new ValidationException('Order not found', 404);
        }

        return $order;
    }

    /**
     * Update order status
     * @throws ValidationException
     * @throws SecurityException
     */
    protected function handleOrderUpdate(?array $data): array {
        if (!isset($data['orderId']) || !isset($data['status'])) {
            throw new ValidationException('Order ID and status required');
        }

        // Validate status transition
        $validStatuses = ['pending', 'preparing', 'ready', 'completed', 'cancelled'];
        if (!in_array($data['status'], $validStatuses)) {
            throw new ValidationException('Invalid order status');
        }

        // Start transaction
        $this->db->beginTransaction();
        try {
            // Update order status
            $sql = "UPDATE orders 
                   SET status = ?, 
                       updated_at = NOW(), 
                       updated_by = ? 
                   WHERE order_id = ?";
                   
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                $data['status'], 
                $_SESSION['user_id'] ?? null,
                $data['orderId']
            ]);

            if ($stmt->rowCount() === 0) {
                throw new ValidationException('Order not found');
            }

            // Log status change
            $sql = "INSERT INTO order_status_history 
                   (order_id, status, changed_by, changed_at, notes) 
                   VALUES (?, ?, ?, NOW(), ?)";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                $data['orderId'],
                $data['status'],
                $_SESSION['user_id'] ?? null,
                $data['notes'] ?? null
            ]);

            $this->db->commit();
            
            return [
                'updated' => true,
                'status' => $data['status'],
                'timestamp' => date('Y-m-d H:i:s')
            ];

        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Get kitchen status metrics
     * @throws SecurityException
     */
    protected function handleKitchenStatus(): array {
        // Verify user has kitchen access
        if (!isset($_SESSION['user_role']) || 
            !in_array($_SESSION['user_role'], ['crew', 'admin'])) {
            throw new SecurityException('Unauthorized access');
        }

        // Get orders in the last 24 hours
        $sql = "SELECT 
                    status, 
                    COUNT(*) as count,
                    AVG(TIMESTAMPDIFF(MINUTE, created_at, updated_at)) as avg_time
                FROM orders 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                GROUP BY status";
                
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $statusMetrics = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get busy hours analysis
        $sql = "SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as order_count
                FROM orders
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY HOUR(created_at)
                ORDER BY order_count DESC
                LIMIT 5";
                
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $busyHours = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'current_status' => $statusMetrics,
            'busy_hours' => $busyHours,
            'last_updated' => date('Y-m-d H:i:s')
        ];
    }
}