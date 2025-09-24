// Import WebSocket handler
const wsHandler = require("./websocket-handler.js");

// Initialize connection status indicator
let connectionIndicator = document.createElement("div");
connectionIndicator.style.cssText =
  "position: fixed; top: 10px; right: 10px; padding: 5px; border-radius: 50%; width: 10px; height: 10px; background-color: red;";
document.body.appendChild(connectionIndicator);

// Setup WebSocket event handlers
wsHandler.on("connected", () => {
  connectionIndicator.style.backgroundColor = "green";
});

wsHandler.on("disconnected", () => {
  connectionIndicator.style.backgroundColor = "red";
});

wsHandler.on("error", (error) => {
  connectionIndicator.style.backgroundColor = "orange";
  console.error("WebSocket error:", error);
});

wsHandler.on("message", (data) => {
  // Handle reload message
  if (data.type === "reload") {
    window.location.reload();
  }
});

// Export for use in other modules
module.exports = wsHandler;
