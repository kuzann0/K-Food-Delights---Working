/**
 * Crew Dashboard WebSocket Handler
 */
class CrewWebSocketHandler {
  constructor() {
    this.ws = new KFoodWebSocket({
      debug: true,
    });

    this.initializeHandlers();
  }

  async initialize() {
    await this.ws.initialize();
    this.setupEventListeners();
  }

  initializeHandlers() {
    // Order related handlers
    this.ws.on("new_order", this.handleNewOrder.bind(this));
    this.ws.on("order_status_change", this.handleOrderStatusChange.bind(this));

    // Kitchen related handlers
    this.ws.on("kitchen_update", this.handleKitchenUpdate.bind(this));

    // Inventory related handlers
    this.ws.on("inventory_alert", this.handleInventoryAlert.bind(this));
    this.ws.on("stock_update", this.handleStockUpdate.bind(this));

    // System events
    this.ws.on("error", this.handleError.bind(this));
  }

  setupEventListeners() {
    // Listen for UI events
    document.addEventListener(
      "orderStatusChange",
      this.sendOrderUpdate.bind(this)
    );
    document.addEventListener(
      "inventoryUpdate",
      this.sendInventoryUpdate.bind(this)
    );
    document.addEventListener(
      "kitchenUpdate",
      this.sendKitchenUpdate.bind(this)
    );
  }

  // Order Handlers
  handleNewOrder(data) {
    this.updateOrderQueue(data);
    this.playNotificationSound();
    this.showNotification("New Order", `Order #${data.order_id} received`);
  }

  handleOrderStatusChange(data) {
    this.updateOrderStatus(data);
    this.updateKitchenDisplay(data);
  }

  // Kitchen Handlers
  handleKitchenUpdate(data) {
    this.updateKitchenDisplay(data);
  }

  // Inventory Handlers
  handleInventoryAlert(data) {
    this.showInventoryAlert(data);
  }

  handleStockUpdate(data) {
    this.updateStockDisplay(data);
  }

  // UI Update Methods
  updateOrderQueue(order) {
    const queueContainer = document.getElementById("order-queue");
    if (!queueContainer) return;

    const orderCard = document.createElement("div");
    orderCard.className = "order-card new-order";
    orderCard.dataset.orderId = order.order_id;
    orderCard.innerHTML = this.getOrderCardTemplate(order);

    queueContainer.insertBefore(orderCard, queueContainer.firstChild);

    // Animate entrance
    setTimeout(() => orderCard.classList.remove("new-order"), 100);
  }

  updateOrderStatus(data) {
    const orderCard = document.querySelector(
      `[data-order-id="${data.order_id}"]`
    );
    if (!orderCard) return;

    orderCard.querySelector(
      ".status-badge"
    ).className = `status-badge status-${data.status.toLowerCase()}`;
    orderCard.querySelector(".status-badge").textContent = data.status;

    // Update available actions
    const actionsContainer = orderCard.querySelector(".order-actions");
    if (actionsContainer) {
      actionsContainer.innerHTML = this.getOrderActionButtons(
        data.order_id,
        data.status
      );
    }

    // Move card to appropriate section
    this.moveOrderCard(orderCard, data.status);
  }

  updateKitchenDisplay(data) {
    const kitchenDisplay = document.getElementById("kitchen-display");
    if (!kitchenDisplay) return;

    if (data.status === "in_preparation") {
      const orderSection = document.createElement("div");
      orderSection.className = "kitchen-order";
      orderSection.dataset.orderId = data.order_id;
      orderSection.innerHTML = this.getKitchenOrderTemplate(data);

      kitchenDisplay.appendChild(orderSection);
    } else if (data.status === "completed") {
      const orderSection = kitchenDisplay.querySelector(
        `[data-order-id="${data.order_id}"]`
      );
      if (orderSection) {
        orderSection.remove();
      }
    }
  }

  showInventoryAlert(data) {
    const alertsContainer = document.getElementById("inventory-alerts");
    if (!alertsContainer) return;

    const alert = document.createElement("div");
    alert.className = `inventory-alert alert-${data.alert_type}`;
    alert.innerHTML = `
            <strong>${data.item_name}</strong>
            <span class="alert-message">${data.message}</span>
            <span class="quantity">${data.quantity} remaining</span>
        `;

    alertsContainer.insertBefore(alert, alertsContainer.firstChild);
  }

  updateStockDisplay(data) {
    const stockElement = document.querySelector(
      `[data-stock-id="${data.item_id}"]`
    );
    if (stockElement) {
      stockElement.textContent = data.quantity;
      stockElement.className = this.getStockLevelClass(
        data.quantity,
        data.threshold
      );
    }
  }

  // Helper Methods
  getOrderCardTemplate(order) {
    return `
            <div class="order-header">
                <h3>Order #${order.order_id}</h3>
                <span class="status-badge status-new">New</span>
            </div>
            <div class="order-items">
                ${this.getOrderItemsList(order.items)}
            </div>
            <div class="order-footer">
                <span class="order-time">${order.timestamp}</span>
                <div class="order-actions">
                    ${this.getOrderActionButtons(order.order_id, "new")}
                </div>
            </div>
        `;
  }

  getOrderItemsList(items) {
    return items
      .map(
        (item) => `
            <div class="order-item">
                <span class="quantity">${item.quantity}x</span>
                <span class="item-name">${item.name}</span>
            </div>
        `
      )
      .join("");
  }

  getKitchenOrderTemplate(data) {
    return `
            <div class="kitchen-order-header">
                <h4>Order #${data.order_id}</h4>
                <span class="prep-time">${data.prep_time || "15:00"}</span>
            </div>
            <div class="kitchen-items">
                ${this.getKitchenItemsList(data.items)}
            </div>
            <div class="kitchen-actions">
                <button class="btn btn-success" onclick="handleKitchenAction(${
                  data.order_id
                }, 'complete')">
                    Complete Order
                </button>
            </div>
        `;
  }

  getKitchenItemsList(items) {
    return items
      .map(
        (item) => `
            <div class="kitchen-item">
                <input type="checkbox" id="item-${item.id}" onchange="handleItemComplete(${item.id})">
                <label for="item-${item.id}">
                    <span class="quantity">${item.quantity}x</span>
                    <span class="item-name">${item.name}</span>
                </label>
            </div>
        `
      )
      .join("");
  }

  getOrderActionButtons(orderId, status) {
    switch (status.toLowerCase()) {
      case "new":
        return `
                    <button class="btn btn-primary" onclick="handleOrderAction(${orderId}, 'start_prep')">
                        Start Preparation
                    </button>
                `;
      case "in_preparation":
        return `
                    <button class="btn btn-success" onclick="handleOrderAction(${orderId}, 'complete')">
                        Complete
                    </button>
                `;
      default:
        return "";
    }
  }

  moveOrderCard(card, status) {
    const targetSection = document.getElementById(
      `${status.toLowerCase()}-orders`
    );
    if (!targetSection) return;

    card.classList.add("moving");
    setTimeout(() => {
      targetSection.appendChild(card);
      card.classList.remove("moving");
    }, 300);
  }

  getStockLevelClass(quantity, threshold) {
    if (quantity <= 0) return "stock-out";
    if (quantity <= threshold) return "stock-low";
    return "stock-normal";
  }

  playNotificationSound() {
    const audio = document.getElementById("notification-sound");
    if (audio) {
      audio.play().catch(() => {
        // Ignore autoplay errors
      });
    }
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    const errorContainer = document.getElementById("error-container");
    if (errorContainer) {
      const errorAlert = document.createElement("div");
      errorAlert.className = "alert alert-danger";
      errorAlert.textContent = error.message;
      errorContainer.appendChild(errorAlert);
    }
  }
}
