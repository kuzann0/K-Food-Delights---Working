// WebSocket configuration
export const WebSocketConfig = {
  getServerUrl() {
    return fetch("/api/get-ajax-config.php")
      .then((response) => response.json())
      .then((config) => {
        const protocol = config.server.protocol;
        const host = config.server.host;
        const port = config.server.port;
        return `${protocol}://${host}:${port}/ws`;
      });
  },

  RECONNECT_INTERVAL: 5000,
  MAX_RECONNECT_ATTEMPTS: 5,
  HEARTBEAT_INTERVAL: 30000,

  // Connection status strings
  STATUS: {
    CONNECTED: "connected",
    DISCONNECTED: "disconnected",
    CONNECTING: "connecting",
    RECONNECTING: "reconnecting",
    ERROR: "error",
  },
};
