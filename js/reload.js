// WebSocket Configuration
const WS_CONFIG = {
  host: "127.0.0.1",
  port: 8080,
  endpoint: "/ws",
};

// Initialize WebSocket connection
const ws = new WebSocket(
  `ws://${WS_CONFIG.host}:${WS_CONFIG.port}${WS_CONFIG.endpoint}`
);

// Initialize connection status indicator
let connectionIndicator = document.createElement("div");
connectionIndicator.style.cssText =
  "position: fixed; top: 10px; right: 10px; padding: 5px; border-radius: 50%; width: 10px; height: 10px; background-color: red;";
document.body.appendChild(connectionIndicator);

// Setup WebSocket event handlers
ws.onopen = () => {
  connectionIndicator.style.backgroundColor = "green";
};

ws.onclose = () => {
  connectionIndicator.style.backgroundColor = "red";
};

ws.onerror = (error) => {
  connectionIndicator.style.backgroundColor = "orange";
  console.error("WebSocket error:", error);
};

// Listen for messages from the WebSocket server
ws.onmessage = (event) => {
  const data = JSON.parse(event.data);
  // Handle reload message
  if (data.type === "reload") {
    window.location.reload();
  }
};

// Export for use in other modules
module.exports = ws;
