const WS_CONFIG = {
  host: "127.0.0.1",
  port: 8080,
  path: "/ws",
  maxReconnectAttempts: 5,
  reconnectInterval: 2000,
};

// Export configuration
if (typeof module !== "undefined" && module.exports) {
  module.exports = WS_CONFIG;
} else {
  window.WS_CONFIG = WS_CONFIG;
}
