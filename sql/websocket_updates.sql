-- WebSocket related table updates
CREATE TABLE IF NOT EXISTS order_updates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(50) NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_order_id (order_id),
    INDEX idx_updated_by (updated_by),
    INDEX idx_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ensure sessions table has required columns
ALTER TABLE sessions 
ADD COLUMN IF NOT EXISTS token VARCHAR(255) NOT NULL,
ADD COLUMN IF NOT EXISTS expires_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
ADD INDEX IF NOT EXISTS idx_token (token),
ADD INDEX IF NOT EXISTS idx_expires_at (expires_at);