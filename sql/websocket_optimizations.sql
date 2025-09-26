-- Optimize WebSocket tokens table
ALTER TABLE ws_tokens
    ADD INDEX idx_expires_at (expires_at),
    ADD INDEX idx_user_status (user_id, expires_at);

-- Optimize users table for WebSocket authentication
ALTER TABLE users
    ADD INDEX idx_auth_status (username, status),
    ADD INDEX idx_login_attempts (failed_login_attempts, last_failed_login);

-- Optimize orders table for real-time updates
ALTER TABLE orders
    ADD INDEX idx_status_timestamp (status, created_at),
    ADD INDEX idx_user_status (user_id, status);

-- Optimize inventory table for real-time alerts
ALTER TABLE inventory
    ADD INDEX idx_stock_alert (quantity, alert_threshold),
    ADD INDEX idx_expiry_date (expiry_date);

-- Optimize menu_items table for real-time updates
ALTER TABLE menu_items
    ADD INDEX idx_availability (status, availability);