class OrderManager {
  constructor(wsManager) {
    this.orders = new Map();
    this.currentFilter = "all";
    this.wsManager = wsManager;
    this.init();
  }

  init() {
    // Set up WebSocket event handlers
    if (this.wsManager) {
      this.wsManager.on("new_order", this.handleNewOrder.bind(this));
      this.wsManager.on("order_update", this.handleOrderUpdate.bind(this));
    }

    // Load initial orders
    this.loadOrders();

    // Set up UI event listeners
    this.setupEventListeners();
  }

  async loadOrders() {
    try {
      const response = await fetch("api/get-orders.php");
      const data = await response.json();

      if (data.success) {
        this.orders.clear();
        data.orders.forEach((order) => {
          this.orders.set(order.id, order);
        });
        this.renderOrders();
      } else {
        throw new Error(data.message || "Failed to load orders");
      }
    } catch (error) {
      console.error("Error loading orders:", error);
      if (window.notificationManager) {
        window.notificationManager.error(
          "Failed to load orders. Please refresh the page."
        );
      }
    }
  }

  handleNewOrder(order) {
    if (!this.validateOrderData(order)) {
      console.error("Invalid order data received:", order);
      return;
    }

    this.orders.set(order.id, order);
    this.renderOrders();
    this.playNotificationSound();

    if (window.notificationManager) {
      window.notificationManager.info("New order received!");
    }
  }

  handleOrderUpdate(update) {
    const order = this.orders.get(update.orderId);
    if (!order) {
      console.error("Order not found:", update.orderId);
      return;
    }

    order.status = update.status;
    order.lastUpdated = update.timestamp;
    this.orders.set(update.orderId, order);
    this.renderOrders();
  }

  validateOrderData(data) {
    return data && data.id && data.items && data.customer;
  }

  setupEventListeners() {
    // Filter buttons
    document.querySelectorAll(".status-filter").forEach((button) => {
      button.addEventListener("click", () => {
        const status = button.dataset.status;
        this.setFilter(status);
      });
    });

    // View toggle
    document.querySelectorAll(".view-toggle").forEach((button) => {
      button.addEventListener("click", () => {
        const view = button.dataset.view;
        this.changeView(view);
      });
    });
  }

  setFilter(status) {
    this.currentFilter = status;
    this.renderOrders();

    // Update active filter button
    document.querySelectorAll(".status-filter").forEach((btn) => {
      btn.classList.toggle("active", btn.dataset.status === status);
    });
  }

  renderOrders() {
    const container = document.querySelector(".orders-container");
    if (!container) return;

    const filteredOrders = Array.from(this.orders.values())
      .filter(
        (order) =>
          this.currentFilter === "all" || order.status === this.currentFilter
      )
      .sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));

    if (filteredOrders.length === 0) {
      container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No orders</h3>
                    <p>No ${
                      this.currentFilter === "all" ? "" : this.currentFilter
                    } orders found</p>
                </div>
            `;
      return;
    }

    container.innerHTML = filteredOrders
      .map((order) => this.createOrderCard(order))
      .join("");
  }

  createOrderCard(order) {
    return `
            <div class="order-card ${order.status}" data-order-id="${order.id}">
                <div class="order-header">
                    <h3>Order #${order.id}</h3>
                    <span class="status-badge ${order.status}">${
      order.status
    }</span>
                </div>
                <div class="order-details">
                    ${this.renderOrderItems(order.items)}
                </div>
                <div class="customer-info">
                    <p><strong>Customer:</strong> ${order.customer.name}</p>
                    <p><strong>Phone:</strong> ${order.customer.phone}</p>
                </div>
                <div class="action-buttons">
                    ${this.renderActionButtons(order)}
                </div>
            </div>
        `;
  }

  renderOrderItems(items) {
    return `
            <div class="items-list">
                ${items
                  .map(
                    (item) => `
                    <div class="item">
                        <span class="item-name">${item.name}</span>
                        <span class="item-quantity">×${item.quantity}</span>
                    </div>
                `
                  )
                  .join("")}
            </div>
        `;
  }

  renderActionButtons(order) {
    const buttons = [];
    switch (order.status) {
      case "pending":
        buttons.push(`
                    <button class="btn-accept" onclick="orderManager.handleOrderAction('accept', ${order.id})">
                        Accept Order
                    </button>
                    <button class="btn-reject" onclick="orderManager.handleOrderAction('reject', ${order.id})">
                        Reject
                    </button>
                `);
        break;
      case "accepted":
        buttons.push(`
                    <button class="btn-prepare" onclick="orderManager.handleOrderAction('prepare', ${order.id})">
                        Start Preparing
                    </button>
                `);
        break;
      case "preparing":
        buttons.push(`
                    <button class="btn-complete" onclick="orderManager.handleOrderAction('complete', ${order.id})">
                        Mark Ready
                    </button>
                `);
        break;
    }

    return buttons.join("");
  }

  async handleOrderAction(action, orderId) {
    try {
      const response = await fetch("api/update-order-status.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          orderId,
          action,
        }),
      });

      const result = await response.json();
      if (!result.success) {
        throw new Error(result.message || "Failed to update order");
      }

      // Update local order status
      const order = this.orders.get(orderId);
      if (order) {
        order.status = result.newStatus;
        this.orders.set(orderId, order);
        this.renderOrders();
      }

      // Notify via WebSocket
      if (this.wsManager) {
        this.wsManager.send({
          type: "order_update",
          data: {
            orderId,
            status: result.newStatus,
            timestamp: new Date().toISOString(),
          },
        });
      }

      if (window.notificationManager) {
        window.notificationManager.success("Order updated successfully");
      }
    } catch (error) {
      console.error("Error updating order:", error);
      if (window.notificationManager) {
        window.notificationManager.error(
          "Failed to update order. Please try again."
        );
      }
    }
  }

  playNotificationSound() {
    // Implement sound notification if needed
  }
}
