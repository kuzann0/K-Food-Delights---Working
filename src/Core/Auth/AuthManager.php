<?php
namespace KFoodDelights\Core\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use KFoodDelights\Core\Database\DatabaseManager;
use Exception;

class AuthManager
{
    private $db;
    private $config;
    private $secretKey;

    public function __construct()
    {
        $this->db = DatabaseManager::getInstance()->getConnection();
        $this->config = require dirname(__DIR__, 3) . '/config/app.php';
        $this->secretKey = $this->config['jwt']['secret'];
    }

    public function validateToken($token)
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, 'HS256'));
            
            // Check if token is blacklisted
            $stmt = $this->db->prepare("SELECT id FROM revoked_tokens WHERE token_id = ?");
            $stmt->execute([$decoded->jti]);
            
            if ($stmt->fetch()) {
                throw new Exception('Token has been revoked');
            }

            // Verify user still exists and is active
            $stmt = $this->db->prepare("SELECT id, role, status FROM users WHERE id = ?");
            $stmt->execute([$decoded->sub]);
            $user = $stmt->fetch();

            if (!$user) {
                throw new Exception('User not found');
            }

            if ($user['status'] !== 'active') {
                throw new Exception('User account is not active');
            }

            return [
                'success' => true,
                'user_id' => $decoded->sub,
                'role' => $user['role']
            ];

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function generateToken($userId, $role)
    {
        $issuedAt = time();
        $expire = $issuedAt + 3600; // Token expires in 1 hour

        $tokenId = bin2hex(random_bytes(16));

        $data = [
            'iat' => $issuedAt,
            'exp' => $expire,
            'jti' => $tokenId,
            'sub' => $userId,
            'role' => $role
        ];

        return JWT::encode($data, $this->secretKey, 'HS256');
    }

    public function revokeToken($token)
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, 'HS256'));
            
            $stmt = $this->db->prepare("INSERT INTO revoked_tokens (token_id, expiration) VALUES (?, ?)");
            $stmt->execute([$decoded->jti, date('Y-m-d H:i:s', $decoded->exp)]);
            
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function refreshToken($token)
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, 'HS256'));
            
            // Check if token is about to expire (within 15 minutes)
            if ($decoded->exp - time() > 900) {
                throw new Exception('Token is not eligible for refresh yet');
            }

            // Generate new token
            return $this->generateToken($decoded->sub, $decoded->role);
            
        } catch (Exception $e) {
            return null;
        }
    }

    public function cleanupRevokedTokens()
    {
        $stmt = $this->db->prepare("DELETE FROM revoked_tokens WHERE expiration < NOW()");
        $stmt->execute();
    }
}