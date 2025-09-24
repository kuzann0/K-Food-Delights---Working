-- WebSocket System Tables
-- Version: 2.0

-- WebSocket Sessions
CREATE TABLE IF NOT EXISTS websocket_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(255) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role VARCHAR(50) NOT NULL,
    client_id VARCHAR(36) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP NULL,
    expires_at TIMESTAMP NOT NULL,
    metadata JSON NULL,
    INDEX idx_token (token),
    INDEX idx_user (user_id, role),
    INDEX idx_client (client_id),
    INDEX idx_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- WebSocket Subscriptions
CREATE TABLE IF NOT EXISTS websocket_subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    channel VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_subscription (session_id, channel),
    INDEX idx_channel (channel),
    FOREIGN KEY (session_id) REFERENCES websocket_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- WebSocket Events Log
CREATE TABLE IF NOT EXISTS websocket_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    role VARCHAR(50) NULL,
    client_id VARCHAR(36) NULL,
    channel VARCHAR(100) NULL,
    event_data JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event (event_type, created_at),
    INDEX idx_user_role (user_id, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- WebSocket Rate Limiting
CREATE TABLE IF NOT EXISTS websocket_rate_limits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id VARCHAR(36) NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    request_count INT UNSIGNED DEFAULT 1,
    window_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rate_limit (client_id, event_type, window_start),
    INDEX idx_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clean up procedures
DELIMITER //

CREATE PROCEDURE cleanup_websocket_sessions()
BEGIN
    -- Delete expired sessions
    DELETE FROM websocket_sessions 
    WHERE expires_at < NOW();
    
    -- Clean up old rate limiting data
    DELETE FROM websocket_rate_limits 
    WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 HOUR);
    
    -- Archive old events
    DELETE FROM websocket_events 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
END //

DELIMITER ;

-- Create event for automatic cleanup
CREATE EVENT IF NOT EXISTS websocket_cleanup_event
ON SCHEDULE EVERY 1 HOUR
DO CALL cleanup_websocket_sessions();