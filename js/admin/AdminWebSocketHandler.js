/**
 * Admin Dashboard WebSocket Handler
 */
class AdminWebSocketHandler {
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

    // Inventory related handlers
    this.ws.on("inventory_alert", this.handleInventoryAlert.bind(this));
    this.ws.on("stock_update", this.handleStockUpdate.bind(this));

    // Menu related handlers
    this.ws.on("menu_update", this.handleMenuUpdate.bind(this));

    // System events
    this.ws.on("system_alert", this.handleSystemAlert.bind(this));
    this.ws.on("error", this.handleError.bind(this));
  }

  setupEventListeners() {
    // Listen for UI events
    document.addEventListener("orderAction", this.sendOrderUpdate.bind(this));
    document.addEventListener(
      "inventoryAction",
      this.sendInventoryUpdate.bind(this)
    );
    document.addEventListener("menuAction", this.sendMenuUpdate.bind(this));
  }

  // Order Handlers
  handleNewOrder(data) {
    this.updateOrdersTable(data);
    this.showNotification("New Order", `Order #${data.order_id} received`);
  }

  handleOrderStatusChange(data) {
    this.updateOrderStatus(data);
  }

  // Inventory Handlers
  handleInventoryAlert(data) {
    this.updateInventoryStatus(data);
    if (data.alert_type === "low_stock") {
      this.showNotification(
        "Low Stock Alert",
        `${data.item_name} is running low!`
      );
    }
  }

  handleStockUpdate(data) {
    this.updateStockLevel(data);
  }

  // Menu Handlers
  handleMenuUpdate(data) {
    this.updateMenuTable(data);
  }

  // System Handlers
  handleSystemAlert(data) {
    this.showSystemAlert(data);
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    this.showError(error.message);
  }

  // UI Update Methods
  updateOrdersTable(order) {
    const ordersTable = document.getElementById("orders-table");
    if (!ordersTable) return;

    // Add new order row
    const row = ordersTable.insertRow(1);
    row.dataset.orderId = order.order_id;
    row.innerHTML = `
            <td>#${order.order_id}</td>
            <td>${order.timestamp}</td>
            <td>${order.items.length} items</td>
            <td>₱${order.total}</td>
            <td>
                <span class="status-badge status-new">New</span>
            </td>
            <td>
                <button class="btn btn-sm btn-primary" onclick="handleOrderAction(${order.order_id}, 'accept')">Accept</button>
                <button class="btn btn-sm btn-danger" onclick="handleOrderAction(${order.order_id}, 'reject')">Reject</button>
            </td>
        `;
  }

  updateOrderStatus(data) {
    const row = document.querySelector(`tr[data-order-id="${data.order_id}"]`);
    if (!row) return;

    const statusCell = row.querySelector("td:nth-child(5)");
    const actionsCell = row.querySelector("td:nth-child(6)");

    statusCell.innerHTML = `<span class="status-badge status-${data.status.toLowerCase()}">${
      data.status
    }</span>`;

    // Update available actions based on status
    actionsCell.innerHTML = this.getOrderActionButtons(
      data.order_id,
      data.status
    );
  }

  updateInventoryStatus(data) {
    const row = document.querySelector(`tr[data-item-id="${data.item_id}"]`);
    if (!row) return;

    const stockCell = row.querySelector(".stock-level");
    const alertCell = row.querySelector(".alert-status");

    stockCell.textContent = data.quantity;
    stockCell.className = `stock-level ${this.getStockLevelClass(
      data.quantity,
      data.threshold
    )}`;

    if (data.alert_type) {
      alertCell.innerHTML = `<span class="alert-badge alert-${data.alert_type}">${data.alert_message}</span>`;
    }
  }

  updateStockLevel(data) {
    const element = document.querySelector(`[data-stock-id="${data.item_id}"]`);
    if (element) {
      element.textContent = data.quantity;
      element.className = this.getStockLevelClass(
        data.quantity,
        data.threshold
      );
    }
  }

  updateMenuTable(data) {
    const menuTable = document.getElementById("menu-table");
    if (!menuTable) return;

    const row = menuTable.querySelector(`tr[data-item-id="${data.item_id}"]`);
    if (data.action === "update" && row) {
      // Update existing row
      row.querySelector(".item-name").textContent = data.details.name;
      row.querySelector(".item-price").textContent = `₱${data.details.price}`;
      row.querySelector(".item-status").innerHTML = this.getStatusBadge(
        data.details.status
      );
    } else if (data.action === "add") {
      // Add new row
      const newRow = menuTable.insertRow(1);
      newRow.dataset.itemId = data.item_id;
      newRow.innerHTML = this.getMenuItemRow(data.details);
    } else if (data.action === "delete" && row) {
      // Remove row
      row.remove();
    }
  }

  // Helper Methods
  getStockLevelClass(quantity, threshold) {
    if (quantity <= 0) return "stock-level-out";
    if (quantity <= threshold) return "stock-level-low";
    return "stock-level-normal";
  }

  getStatusBadge(status) {
    return `<span class="status-badge status-${status.toLowerCase()}">${status}</span>`;
  }

  getOrderActionButtons(orderId, status) {
    switch (status.toLowerCase()) {
      case "new":
        return `
                    <button class="btn btn-sm btn-primary" onclick="handleOrderAction(${orderId}, 'accept')">Accept</button>
                    <button class="btn btn-sm btn-danger" onclick="handleOrderAction(${orderId}, 'reject')">Reject</button>
                `;
      case "accepted":
        return `
                    <button class="btn btn-sm btn-success" onclick="handleOrderAction(${orderId}, 'complete')">Complete</button>
                    <button class="btn btn-sm btn-warning" onclick="handleOrderAction(${orderId}, 'cancel')">Cancel</button>
                `;
      default:
        return "";
    }
  }

  getMenuItemRow(item) {
    return `
            <td>${item.name}</td>
            <td>₱${item.price}</td>
            <td>${this.getStatusBadge(item.status)}</td>
            <td>
                <button class="btn btn-sm btn-primary" onclick="handleMenuAction(${
                  item.id
                }, 'edit')">Edit</button>
                <button class="btn btn-sm btn-danger" onclick="handleMenuAction(${
                  item.id
                }, 'delete')">Delete</button>
            </td>
        `;
  }

  showNotification(title, message) {
    // Check if the browser supports notifications
    if (!("Notification" in window)) return;

    // Check if permission is already granted
    if (Notification.permission === "granted") {
      new Notification(title, { body: message });
    }
    // Otherwise, ask for permission
    else if (Notification.permission !== "denied") {
      Notification.requestPermission().then((permission) => {
        if (permission === "granted") {
          new Notification(title, { body: message });
        }
      });
    }
  }

  showSystemAlert(data) {
    const alertsContainer = document.getElementById("system-alerts");
    if (!alertsContainer) return;

    const alert = document.createElement("div");
    alert.className = `alert alert-${data.level} alert-dismissible fade show`;
    alert.innerHTML = `
            <strong>${data.title}</strong> ${data.message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;

    alertsContainer.insertBefore(alert, alertsContainer.firstChild);
  }

  showError(message) {
    const errorContainer = document.getElementById("error-container");
    if (!errorContainer) return;

    const error = document.createElement("div");
    error.className = "alert alert-danger alert-dismissible fade show";
    error.innerHTML = `
            <strong>Error:</strong> ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;

    errorContainer.insertBefore(error, errorContainer.firstChild);
  }
}
