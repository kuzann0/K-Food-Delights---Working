// Crew WebSocket Handler
class CrewWebSocketHandler {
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

      // Connect with crew token
      const token = localStorage.getItem("crewToken");
      await this.ws.connect(token, "crew");

      this.ws.on("authenticated", (data) => {
        console.log("Crew authenticated:", data);
        this.updateConnectionStatus(true);
      });

      this.ws.on("order_update", this.handleOrderUpdate.bind(this));
      this.ws.on("kitchen_status", this.handleKitchenStatus.bind(this));
      this.ws.on("error", this.handleError.bind(this));
      this.ws.on("disconnected", () => this.updateConnectionStatus(false));
    } catch (error) {
      console.error("WebSocket initialization failed:", error);
      this.updateConnectionStatus(false);
    }
  }

  setupEventListeners() {
    // Listen for order status updates from UI
    document.addEventListener("updateOrderStatus", (event) => {
      const { orderId, status, notes } = event.detail;
      this.ws.updateOrder(orderId, status, { notes });
    });

    // Listen for kitchen status changes
    document.addEventListener("updateKitchenStatus", (event) => {
      const { status, queueLength, estimatedWait } = event.detail;
      this.ws.updateKitchenStatus(status, {
        queueLength,
        estimatedWait,
      });
    });
  }

  handleOrderUpdate(data) {
    // Update order display
    document.dispatchEvent(
      new CustomEvent("wsOrderUpdate", {
        detail: data,
      })
    );

    // Play notification sound for new orders
    if (data.status === "new") {
      this.playNotificationSound();
    }

    // Show notification
    this.showNotification(
      "New Order",
      `Order #${data.orderId} - ${data.status}`
    );
  }

  handleKitchenStatus(data) {
    // Update kitchen status display
    document.dispatchEvent(
      new CustomEvent("wsKitchenStatus", {
        detail: data,
      })
    );
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    this.showNotification(
      "Connection Error",
      "Please check your network connection.",
      "error"
    );
  }

  updateConnectionStatus(connected) {
    const statusElement = document.getElementById("ws-status");
    if (statusElement) {
      statusElement.className = connected ? "connected" : "disconnected";
      statusElement.textContent = connected ? "Online" : "Offline";
    }
  }

  playNotificationSound() {
    const audio = document.getElementById("notification-sound");
    if (audio) {
      audio.play().catch((e) => console.log("Audio play failed:", e));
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
      console.log("Crew WebSocket manually disconnected");
    }
  }

  // Optionally expose a global disconnect function
}

window.crewDisconnectWebSocket = function () {
  if (window.crewWS) {
    window.crewWS.disconnect();
  }
};

// Initialize when document is ready
document.addEventListener("DOMContentLoaded", () => {
  window.crewWS = new CrewWebSocketHandler();
});
