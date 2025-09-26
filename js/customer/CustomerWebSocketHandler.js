/**
 * Customer WebSocket Handler
 */
class CustomerWebSocketHandler {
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
    // Order status updates
    this.ws.on("order_status_change", this.handleOrderStatusChange.bind(this));

    // Menu updates
    this.ws.on("menu_update", this.handleMenuUpdate.bind(this));

    // Availability updates
    this.ws.on("item_availability", this.handleItemAvailability.bind(this));

    // System events
    this.ws.on("error", this.handleError.bind(this));
  }

  setupEventListeners() {
    // Listen for UI events
    document.addEventListener("placeOrder", this.handlePlaceOrder.bind(this));
  }

  // Order Handlers
  handleOrderStatusChange(data) {
    this.updateOrderStatus(data);
    this.showOrderNotification(data);
  }

  // Menu Handlers
  handleMenuUpdate(data) {
    this.updateMenuItem(data);
  }

  handleItemAvailability(data) {
    this.updateItemAvailability(data);
  }

  // UI Update Methods
  updateOrderStatus(data) {
    const orderCard = document.querySelector(
      `[data-order-id="${data.order_id}"]`
    );
    if (!orderCard) return;

    // Update status badge
    const statusBadge = orderCard.querySelector(".status-badge");
    if (statusBadge) {
      statusBadge.className = `status-badge status-${data.status.toLowerCase()}`;
      statusBadge.textContent = this.getStatusText(data.status);
    }

    // Update progress bar if exists
    const progressBar = orderCard.querySelector(".order-progress");
    if (progressBar) {
      progressBar.style.width = this.getProgressPercentage(data.status) + "%";
    }

    // Update estimated time
    const timeElement = orderCard.querySelector(".estimated-time");
    if (timeElement && data.estimated_time) {
      timeElement.textContent = `Estimated Time: ${data.estimated_time} minutes`;
    }

    // Show/hide elements based on status
    this.updateOrderCardElements(orderCard, data);
  }

  updateMenuItem(data) {
    const menuItem = document.querySelector(`[data-item-id="${data.item_id}"]`);

    if (data.action === "update" && menuItem) {
      // Update existing menu item
      menuItem.querySelector(".item-name").textContent = data.details.name;
      menuItem.querySelector(
        ".item-price"
      ).textContent = `₱${data.details.price}`;
      menuItem.querySelector(".item-description").textContent =
        data.details.description;

      if (data.details.image_url) {
        menuItem.querySelector(".item-image").src = data.details.image_url;
      }

      this.updateItemAvailability({
        item_id: data.item_id,
        available: data.details.available,
      });
    } else if (data.action === "add") {
      // Add new menu item
      const menuContainer = document.querySelector(".menu-items-container");
      if (menuContainer) {
        const newItem = document.createElement("div");
        newItem.className = "menu-item";
        newItem.dataset.itemId = data.item_id;
        newItem.innerHTML = this.getMenuItemTemplate(data.details);
        menuContainer.appendChild(newItem);
      }
    } else if (data.action === "delete" && menuItem) {
      // Remove menu item with animation
      menuItem.classList.add("removing");
      setTimeout(() => menuItem.remove(), 300);
    }
  }

  updateItemAvailability(data) {
    const menuItem = document.querySelector(`[data-item-id="${data.item_id}"]`);
    if (!menuItem) return;

    const addButton = menuItem.querySelector(".add-to-cart");
    const availabilityBadge = menuItem.querySelector(".availability-badge");

    if (data.available) {
      menuItem.classList.remove("unavailable");
      addButton.disabled = false;
      if (availabilityBadge) {
        availabilityBadge.className = "availability-badge available";
        availabilityBadge.textContent = "Available";
      }
    } else {
      menuItem.classList.add("unavailable");
      addButton.disabled = true;
      if (availabilityBadge) {
        availabilityBadge.className = "availability-badge unavailable";
        availabilityBadge.textContent = "Unavailable";
      }
    }
  }

  // Helper Methods
  getStatusText(status) {
    const statusMap = {
      new: "Order Placed",
      accepted: "Accepted",
      in_preparation: "Being Prepared",
      ready: "Ready for Pickup",
      completed: "Completed",
      cancelled: "Cancelled",
    };
    return statusMap[status.toLowerCase()] || status;
  }

  getProgressPercentage(status) {
    const progressMap = {
      new: 0,
      accepted: 25,
      in_preparation: 50,
      ready: 75,
      completed: 100,
      cancelled: 100,
    };
    return progressMap[status.toLowerCase()] || 0;
  }

  updateOrderCardElements(card, data) {
    // Show/hide action buttons based on status
    const actionButtons = card.querySelectorAll(".order-action");
    actionButtons.forEach((button) => {
      if (data.status === "ready" && button.dataset.action === "pickup") {
        button.style.display = "block";
      } else {
        button.style.display = "none";
      }
    });

    // Show cancellation option only for new orders
    const cancelButton = card.querySelector(".cancel-order");
    if (cancelButton) {
      cancelButton.style.display = data.status === "new" ? "block" : "none";
    }
  }

  getMenuItemTemplate(item) {
    return `
            <div class="menu-item-image">
                <img src="${item.image_url}" alt="${
      item.name
    }" class="item-image">
                <span class="availability-badge ${
                  item.available ? "available" : "unavailable"
                }">
                    ${item.available ? "Available" : "Unavailable"}
                </span>
            </div>
            <div class="menu-item-details">
                <h3 class="item-name">${item.name}</h3>
                <p class="item-description">${item.description}</p>
                <div class="item-price-action">
                    <span class="item-price">₱${item.price}</span>
                    <button class="btn btn-primary add-to-cart" 
                            onclick="handleAddToCart(${item.id})"
                            ${!item.available ? "disabled" : ""}>
                        Add to Cart
                    </button>
                </div>
            </div>
        `;
  }

  showOrderNotification(data) {
    let title, message;

    switch (data.status.toLowerCase()) {
      case "accepted":
        title = "Order Accepted";
        message = `Your order #${data.order_id} has been accepted and is being prepared.`;
        break;
      case "ready":
        title = "Order Ready";
        message = `Your order #${data.order_id} is ready for pickup!`;
        break;
      case "completed":
        title = "Order Completed";
        message = `Thank you for dining with us! Order #${data.order_id} completed.`;
        break;
      case "cancelled":
        title = "Order Cancelled";
        message = `Order #${data.order_id} has been cancelled.`;
        break;
      default:
        return;
    }

    // Show browser notification if permitted
    if ("Notification" in window && Notification.permission === "granted") {
      new Notification(title, { body: message });
    }

    // Also show in-app notification
    const notificationContainer = document.getElementById(
      "notification-container"
    );
    if (notificationContainer) {
      const notification = document.createElement("div");
      notification.className = `notification notification-${data.status.toLowerCase()}`;
      notification.innerHTML = `
                <h4>${title}</h4>
                <p>${message}</p>
            `;

      notificationContainer.appendChild(notification);
      setTimeout(() => notification.classList.add("show"), 100);
      setTimeout(() => {
        notification.classList.remove("show");
        setTimeout(() => notification.remove(), 300);
      }, 5000);
    }
  }

  handleError(error) {
    console.error("WebSocket error:", error);
    const errorContainer = document.getElementById("error-container");
    if (errorContainer) {
      const errorAlert = document.createElement("div");
      errorAlert.className = "alert alert-danger alert-dismissible fade show";
      errorAlert.innerHTML = `
                <strong>Error!</strong> ${error.message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
      errorContainer.appendChild(errorAlert);
    }
  }

  // Event Handlers
  handlePlaceOrder(event) {
    const orderData = event.detail;

    // Send order through WebSocket for real-time tracking
    this.ws.send({
      type: "place_order",
      data: orderData,
    });
  }
}
