// Application Bootstrap
document.addEventListener("DOMContentLoaded", function () {
  // Initialize core services
  const services = {
    notifications: window.notificationManager,
    ajax: window.ajax,
    websocket: null,
    connectionStatus: null,
  };

  // Load WebSocket configuration
  WebSocketConfig.getServerUrl()
    .then((wsUrl) => {
      // Initialize WebSocket connection
      services.websocket = new WebSocketHandler(wsUrl);

      // Initialize connection status indicator
      services.connectionStatus = new ConnectionStatusIndicator();

      // Update UI on connection status changes
      services.websocket.on("connected", () => {
        services.connectionStatus.updateStatus("connected");
        services.notifications.success("Connected to server");
      });

      services.websocket.on("disconnected", () => {
        services.connectionStatus.updateStatus("disconnected");
        services.notifications.warning("Disconnected from server");
      });

      services.websocket.on("error", (error) => {
        services.connectionStatus.updateStatus("error");
        services.notifications.error("Connection error: " + error.message);
      });

      services.websocket.on("reconnecting", () => {
        services.connectionStatus.updateStatus("reconnecting");
        services.notifications.info("Attempting to reconnect...");
      });
    })
    .catch((error) => {
      services.notifications.error(
        "Failed to initialize WebSocket: " + error.message
      );
    });

  // Make services available globally (but safely)
  window.KFoodServices = Object.freeze(services);
});
