const WS_CONFIG = {
  protocol: window.location.protocol === "https:" ? "wss:" : "ws:",
  host: window.location.hostname || "127.0.0.1",
  port: 8080,
  endpoint: "/ws",
};

const WS_SERVER_URL = `${WS_CONFIG.protocol}//${WS_CONFIG.host}:${WS_CONFIG.port}${WS_CONFIG.endpoint}`;
const WS_RECONNECT_INTERVAL = 2000; // 2 seconds
const WS_MAX_RECONNECT_ATTEMPTS = 5;

module.exports = {
  WS_SERVER_URL,
  WS_RECONNECT_INTERVAL,
  WS_MAX_RECONNECT_ATTEMPTS,
  WS_CONFIG,
};
