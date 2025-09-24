/**
 * OrderHandler Module
 * Manages order-related WebSocket communications
 */

class OrderHandler {
  constructor(webSocket) {
    this.ws = webSocket;
    this.orders = new Map();
    this.setupEventHandlers();
  }

  setupEventHandlers() {
    this.ws.on("order_update", (data) => this.handleOrderUpdate(data));
    this.ws.on("order_status", (data) => this.handleOrderStatus(data));
    this.ws.on("order_created", (data) => this.handleOrderCreated(data));
  }

  handleOrderUpdate(data) {
    try {
      const { orderId, status, ...details } = data;
      if (!orderId) {
        throw new Error("Invalid order update: missing orderId");
      }

      // Create or update order in the map
      this.orders.set(orderId, {
        ...(this.orders.get(orderId) || {}),
        ...details,
        status,
        lastUpdate: Date.now(),
      });

      this.emit("orderUpdated", { orderId, status, details });
    } catch (error) {
      console.error("Error handling order update:", error);
    }
  }

  handleOrderStatus(data) {
    try {
      const { orderId, status } = data;
      if (!orderId) {
        throw new Error("Invalid order status: missing orderId");
      }

      const order = this.orders.get(orderId);
      if (order) {
        order.status = status;
        order.lastUpdate = Date.now();
        this.orders.set(orderId, order);
      }

      this.emit("statusUpdated", { orderId, status });
    } catch (error) {
      console.error("Error handling order status:", error);
    }
  }

  handleOrderCreated(data) {
    try {
      const { orderId, ...details } = data;
      if (!orderId) {
        throw new Error("Invalid order creation: missing orderId");
      }

      this.orders.set(orderId, {
        ...details,
        status: "created",
        createdAt: Date.now(),
        lastUpdate: Date.now(),
      });

      this.emit("orderCreated", { orderId, details });
    } catch (error) {
      console.error("Error handling order creation:", error);
    }
  }

  // Helper methods for order management
  getOrder(orderId) {
    return this.orders.get(orderId);
  }

  updateOrder(orderId, update) {
    if (!this.orders.has(orderId)) {
      return false;
    }

    const order = this.orders.get(orderId);
    this.orders.set(orderId, {
      ...order,
      ...update,
      lastUpdate: Date.now(),
    });

    this.ws.send({
      type: "order_update",
      orderId,
      ...update,
    });

    return true;
  }

  // Event handling
  on(event, callback) {
    return this.ws.on(`order_${event}`, callback);
  }

  emit(event, data) {
    this.ws.emit(`order_${event}`, data);
  }
}

// Export as module or attach to window
if (typeof module !== "undefined" && module.exports) {
  module.exports = OrderHandler;
} else {
  window.OrderHandler = OrderHandler;
}
