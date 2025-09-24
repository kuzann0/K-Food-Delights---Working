// Admin WebSocket Handler
class AdminWebSocketHandler {
  constructor() {
    this.ws = null;
    this.initializeWebSocket();
    this.setupEventListeners();
  }

  async initializeWebSocket() {
    try {
      this.ws = new KFoodWebSocket({
        debug: process.env.NODE_ENV !== "production",
      });

      // Connect with admin token
      const token = localStorage.getItem("adminToken");
      await this.ws.connect(token, "admin");

      this.ws.on("authenticated", (data) => {
        console.log("Admin authenticated:", data);
        this.updateConnectionStatus(true);
      });

      this.ws.on("order_update", this.handleOrderUpdate.bind(this));
      this.ws.on("kitchen_status", this.handleKitchenStatus.bind(this));
      this.ws.on("payment_status", this.handlePaymentStatus.bind(this));
      this.ws.on("error", this.handleError.bind(this));
      this.ws.on("disconnected", () => this.updateConnectionStatus(false));
    } catch (error) {
      console.error("WebSocket initialization failed:", error);
      this.updateConnectionStatus(false);
    }
  }

  setupEventListeners() {
    // Listen for order status changes
    document.addEventListener("orderStatusChange", (event) => {
      const { orderId, status, data } = event.detail;
      this.ws.updateOrder(orderId, status, data);
    });

    // Listen for kitchen status updates
    document.addEventListener("kitchenStatusChange", (event) => {
      const { status, data } = event.detail;
      this.ws.updateKitchenStatus(status, data);
    });
  }

  handleOrderUpdate(data) {
    // Update order management UI
    document.dispatchEvent(
      new CustomEvent("wsOrderUpdate", {
        detail: data,
      })
    );

    // Update notifications
    this.showNotification(
      "Order Update",
      `Order #${data.orderId} status: ${data.status}`
    );
  }

  handleKitchenStatus(data) {
    // Update kitchen monitoring UI
    document.dispatchEvent(
      new CustomEvent("wsKitchenStatus", {
        detail: data,
      })
    );
  }

  handlePaymentStatus(data) {
    // Update payment tracking UI
    document.dispatchEvent(
      new CustomEvent("wsPaymentStatus", {
        detail: data,
      })
    );
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    this.showNotification(
      "WebSocket Error",
      "Connection error occurred. Please check your network.",
      "error"
    );
  }

  updateConnectionStatus(connected) {
    const statusElement = document.getElementById("ws-connection-status");
    if (statusElement) {
      statusElement.className = connected ? "connected" : "disconnected";
      statusElement.textContent = connected ? "Connected" : "Disconnected";
    }
  }

  showNotification(title, message, type = "info") {
    // Implement your notification system here
    console.log(`[${type}] ${title}: ${message}`);
  }

  disconnect() {
    if (this.ws) {
      this.ws.disconnect();
      this.updateConnectionStatus(false);
      console.log("Admin WebSocket manually disconnected");
    }
  }

  // Optionally expose a global disconnect function
}

window.adminDisconnectWebSocket = function() {
  if (window.adminWS) {
    window.adminWS.disconnect();
  }
};


// Initialize when document is ready
document.addEventListener("DOMContentLoaded", () => {
  window.adminWS = new AdminWebSocketHandler();
});
