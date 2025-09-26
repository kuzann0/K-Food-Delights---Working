-- WebSocket related tables and indexes
-- Version: 2.0

-- Sessions table for WebSocket authentication
CREATE TABLE IF NOT EXISTS websocket_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL,
    client_id VARCHAR(36) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    last_activity TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_user_role (user_id, role),
    INDEX idx_expiry (expires_at),
    INDEX idx_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Order updates tracking
CREATE TABLE IF NOT EXISTS order_updates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(50) NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    metadata JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_order (order_id),
    INDEX idx_status (status),
    INDEX idx_user (updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- WebSocket events log for auditing
CREATE TABLE IF NOT EXISTS websocket_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    role VARCHAR(50) NULL,
    client_id VARCHAR(36) NULL,
    event_data JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_type (event_type),
    INDEX idx_user_role (user_id, role),
    INDEX idx_client (client_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- WebSocket metrics for monitoring
CREATE TABLE IF NOT EXISTS websocket_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    metric_name VARCHAR(50) NOT NULL,
    metric_value BIGINT NOT NULL,
    measured_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata JSON NULL,
    INDEX idx_metric (metric_name, measured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stored procedure for cleaning up expired sessions
DELIMITER //

CREATE PROCEDURE IF NOT EXISTS cleanup_websocket_sessions()
BEGIN
    DELETE FROM websocket_sessions 
    WHERE expires_at < NOW();
    
    -- Archive events older than 30 days
    DELETE FROM websocket_events 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    -- Archive metrics older than 7 days
    DELETE FROM websocket_metrics 
    WHERE measured_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
END //

DELIMITER ;

-- Event to automatically clean up expired sessions
CREATE EVENT IF NOT EXISTS websocket_cleanup
ON SCHEDULE EVERY 1 HOUR
DO CALL cleanup_websocket_sessions();