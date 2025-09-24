// WebSocket configuration
window.WS_CONFIG = {
  host: "127.0.0.1",
  port: 8080,
  path: "", // No extra path needed
  debug: true,
  // Default reconnection settings
  maxReconnectAttempts: 5,
  reconnectDelay: 1000,
  // Ping settings
  pingInterval: 30000,
};
