<?php
namespace KFood\Auth;

use KFood\Database\DatabaseManager;

class TokenValidator {
    private $db;
    private $sessionTable = 'user_sessions';
    private $userTable = 'users';

    public function __construct() {
        $this->db = DatabaseManager::getInstance()->getConnection();
    }

    public function validateToken(string $token): ?array {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    s.session_id,
                    s.user_id,
                    s.expires_at,
                    u.role,
                    u.username
                FROM {$this->sessionTable} s
                JOIN {$this->userTable} u ON u.id = s.user_id
                WHERE s.token = ? AND s.expires_at > NOW()
                AND s.is_active = 1
            ");

            $stmt->execute([$token]);
            $session = $stmt->fetch();

            if (!$session) {
                return null;
            }

            // Update last activity
            $this->updateSessionActivity($session['session_id']);

            return [
                'userId' => $session['user_id'],
                'role' => $session['role'],
                'username' => $session['username'],
                'sessionId' => $session['session_id'],
                'expiry' => strtotime($session['expires_at'])
            ];
        } catch (\PDOException $e) {
            throw new \RuntimeException("Token validation failed: " . $e->getMessage());
        }
    }

    private function updateSessionActivity(string $sessionId): void {
        try {
            $stmt = $this->db->prepare("
                UPDATE {$this->sessionTable}
                SET last_activity = NOW()
                WHERE session_id = ?
            ");
            $stmt->execute([$sessionId]);
        } catch (\PDOException $e) {
            // Log error but don't throw - this is not critical
            error_log("Failed to update session activity: " . $e->getMessage());
        }
    }

    public function invalidateToken(string $token): void {
        try {
            $stmt = $this->db->prepare("
                UPDATE {$this->sessionTable}
                SET is_active = 0
                WHERE token = ?
            ");
            $stmt->execute([$token]);
        } catch (\PDOException $e) {
            throw new \RuntimeException("Token invalidation failed: " . $e->getMessage());
        }
    }

    public function cleanupExpiredSessions(): void {
        try {
            $this->db->exec("
                DELETE FROM {$this->sessionTable}
                WHERE expires_at < NOW() OR
                (last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR) AND is_active = 0)
            ");
        } catch (\PDOException $e) {
            // Log error but don't throw - this is cleanup operation
            error_log("Session cleanup failed: " . $e->getMessage());
        }
    }
}