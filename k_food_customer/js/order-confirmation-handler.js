/**
 * OrderConfirmationHandler - Manages order confirmation UI and real-time updates
 */
const OrderConfirmationHandler = {
  modal: null,
  confirmBtn: null,
  cancelBtn: null,
  modalContent: null,
  currentOrder: null,

  init: function () {
    console.log("Initializing OrderConfirmationHandler");
    this.modal = document.getElementById("orderConfirmationModal");
    if (!this.modal) {
      console.error("Order confirmation modal not found");
      return this;
    }

    this.confirmBtn = this.modal.querySelector(".btn-confirm");
    this.cancelBtn = this.modal.querySelector(".btn-cancel");
    this.modalContent = this.modal.querySelector(".modal-body");
    this.orderStatusHandler = null;
    this.elements = null;
    this.ws = null;

    // Initialize WebSocket connection
    this.initWebSocket();
    this.bindEvents();

    return this;
  },

  show: function (orderData) {
    console.log("Showing confirmation for order data:", orderData);
    if (!this.modal || !this.modalContent) {
      console.error("Modal elements not found");
      return;
    }

    this.currentOrder = orderData;

    // Update modal content
    this.modalContent.innerHTML = this.generateOrderSummary(orderData);

    // Show modal
    this.modal.style.display = "block";
    requestAnimationFrame(() => {
      this.modal.classList.add("show");
    });
    document.body.style.overflow = "hidden"; // Prevent background scrolling
  },

  generateOrderSummary: function (orderData) {
    if (!orderData || !orderData.items) {
      return "<p>No order data available</p>";
    }

    let html = '<div class="order-summary">';
    html += "<h3>Order Summary</h3>";

    // Add items
    orderData.items.forEach((item) => {
      html += `
        <div class="order-item">
          <div class="item-details">
            <span class="item-name">${item.name}</span>
            <span class="item-quantity">x${item.quantity}</span>
          </div>
          <span class="item-price">₱${(item.price * item.quantity).toFixed(
            2
          )}</span>
        </div>
      `;
    });

    // Add customer details
    html += `
      <div class="customer-details">
        <h4>Delivery Details</h4>
        <p><strong>Name:</strong> ${orderData.customerName}</p>
        <p><strong>Phone:</strong> ${orderData.phone}</p>
        <p><strong>Address:</strong> ${orderData.address}</p>
        ${
          orderData.instructions
            ? `<p><strong>Instructions:</strong> ${orderData.instructions}</p>`
            : ""
        }
      </div>
    `;

    // Add total
    html += `
      <div class="order-total">
        <strong>Total Amount:</strong>
        <span class="total-price">₱${orderData.total || "0.00"}</span>
      </div>
    </div>`;

    return html;
  },

  close: function () {
    if (!this.modal) return;
    console.log("Closing modal");
    this.modal.classList.remove("show");
    // Wait for animation to complete before hiding
    setTimeout(() => {
      this.modal.style.display = "none";
      document.body.style.overflow = ""; // Restore scrolling

      // Clear current order data
      this.currentOrder = null;

      // Reset modal content
      if (this.modalContent) {
        this.modalContent.innerHTML = "";
      }
    }, 300); // Match transition duration
  },

  initWebSocket: function () {
    if (this.ws) {
      console.log("WebSocket handler already initialized");
      return;
    }

    try {
      // Create new WebSocketHandler instance
      this.ws = new WebSocketHandler();

      // Initialize WebSocket with callbacks
      this.ws = new WebSocketHandler({
        onMessage: (data) => this.handleBusinessMessage(data),
        onError: (error) =>
          this.showError(
            "Connection issues detected. Some features may be limited."
          ),
        onMaxReconnectAttemptsReached: () =>
          this.showError(
            "Unable to maintain connection. Please refresh the page."
          ),
        onAuthenticated: () => {
          console.log("WebSocket connection authenticated");
          this.authenticated = true;

          // Resubscribe to order updates if needed
          if (this.currentOrder) {
            this.ws.safeSend({
              type: "subscribe",
              channel: `order_${this.currentOrder.id}`,
            });
          }
        },
      });
    } catch (error) {
      console.error("Failed to initialize WebSocket:", error);
      this.showError(
        "Failed to establish connection. Some features may be limited."
      );
    }
  },

  handleBusinessMessage: function (data) {
    console.log("Received business message:", data);

    // Only handle business messages when connection is ready
    if (!this.ws.isReady()) {
      console.log("Ignoring message: Connection not ready");
      return;
    }

    switch (data.type) {
      case "order_update":
        this.handleOrderUpdate(data.data);
        break;

      case "payment_update":
        this.handlePaymentUpdate(data.data);
        break;

      case "order_confirmed":
        this.handleOrderConfirmed(data.data);
        break;
    }
  },

  onAuthenticated: function () {
    console.log("WebSocket connection authenticated");
    this.authenticated = true;

    // Resubscribe to order updates if needed
    if (this.currentOrder) {
      this.ws.safeSend({
        type: "subscribe",
        channel: `order_${this.currentOrder.id}`,
      });
    }
  },

  bindEvents: function () {
    // Main modal buttons
    if (this.confirmBtn) {
      this.confirmBtn.addEventListener("click", () =>
        this.showFinalConfirmation()
      );
    }

    if (this.cancelBtn) {
      this.cancelBtn.addEventListener("click", () => this.close());
    }

    // Modal close button
    const closeBtn = this.modal?.querySelector(".modal-close");
    if (closeBtn) {
      closeBtn.addEventListener("click", () => this.close());
    }

    // Click outside modal to close
    this.modal?.addEventListener("click", (e) => {
      if (e.target === this.modal) {
        this.close();
      }
    });

    // Final confirmation dialog buttons
    document
      .getElementById("btnFinalConfirm")
      ?.addEventListener("click", () => {
        document.getElementById("finalConfirmationDialog").style.display =
          "none";
        this.processOrder();
      });

    document
      .getElementById("btnCancelConfirmation")
      ?.addEventListener("click", () => {
        document.getElementById("finalConfirmationDialog").style.display =
          "none";
      });

    // Close modals on clicking outside
    window.addEventListener("click", (event) => {
      if (event.target.classList.contains("modal")) {
        if (event.target.id === "finalConfirmationDialog") {
          event.target.style.display = "none";
        } else if (event.target === this.modal) {
          this.close();
        }
      }
    });
  },

  handleOrderUpdate: function (data) {
    if (!data || !data.orderId) {
      console.error("Invalid order update data");
      return;
    }

    console.log("Processing order update:", data);

    // Show appropriate notification based on status
    switch (data.status) {
      case "confirmed":
        this.showSuccessNotification("Order confirmed!", data.orderId);
        break;
      case "preparing":
        this.showNotification("Your order is being prepared", "info");
        break;
      case "ready":
        this.showNotification("Your order is ready!", "success");
        break;
      case "delivered":
        this.showSuccessNotification(
          "Order delivered successfully!",
          data.orderId
        );
        break;
    }
  },

  handleOrderConfirmed(data) {
    if (!data || !data.orderId) {
      console.error("Invalid order confirmation data");
      return;
    }

    console.log("Order confirmed:", data);

    // Hide the confirmation modal
    this.close();

    // Show success notification
    this.showSuccessNotification("Order placed successfully!", data.orderId);

    // Clear the cart
    window.cartManager?.clearCart();

    // Redirect to order status page after a delay
    setTimeout(() => {
      window.location.href = `order_status.php?order_id=${data.orderId}`;
    }, 2000);
  },

  showSuccessNotification(message, orderId) {
    // Show toast notification
    this.showNotification(message, "success");

    // Update success modal
    const successModal = document.getElementById("successModal");
    if (successModal) {
      const orderNumber = successModal.querySelector(".order-number");
      if (orderNumber) {
        orderNumber.textContent = `Order #${orderId}`;
      }
      successModal.style.display = "block";
    }

    // Dispatch success event
    const event = new CustomEvent("orderSuccess", {
      detail: { orderId, message },
    });
    window.dispatchEvent(event);
  },

  showError(message) {
    this.showNotification(message, "error");
  },

  showNotification(message, type = "info") {
    if (
      window.notifications &&
      typeof window.notifications[type] === "function"
    ) {
      window.notifications[type](message);
    } else {
      console.log(`${type.toUpperCase()}: ${message}`);
    }
  },

  showConfirmation(orderData) {
    try {
      console.log("Showing confirmation for order data:", orderData);
      // Validate required order data fields
      if (!orderData) {
        throw new Error("Order data is missing");
      }

      // Validate items array
      if (!Array.isArray(orderData.items) || orderData.items.length === 0) {
        throw new Error("Order must contain items");
      }

      // Validate items data
      if (
        !orderData.items.every(
          (item) =>
            item &&
            typeof item.quantity === "number" &&
            item.quantity > 0 &&
            typeof item.price === "number" &&
            item.price > 0 &&
            typeof item.name === "string"
        )
      ) {
        throw new Error("Invalid item data structure");
      }

      // Validate customer information
      // Check both direct fields and nested customerInfo structure
      const requiredFields = ["customerName", "phone", "address"];
      const customerInfo = orderData.customerInfo || orderData;

      const missingFields = requiredFields.filter((field) => {
        if (field === "customerName") {
          return !customerInfo.customerName && !customerInfo.name;
        }
        return !customerInfo[field];
      });

      if (missingFields.length > 0) {
        throw new Error(`Missing required fields: ${missingFields.join(", ")}`);
      }

      // Normalize the data structure for consistent handling
      if (orderData.customerInfo) {
        orderData.customerName = orderData.customerInfo.name;
        orderData.phone = orderData.customerInfo.phone;
        orderData.address = orderData.customerInfo.address;
      }

      // Validate amounts structure with detailed error message
      if (!orderData.amounts) {
        throw new Error("Order amounts object is missing");
      }

      const requiredAmounts = ["subtotal", "total"];
      const invalidAmounts = requiredAmounts.filter(
        (field) =>
          typeof orderData.amounts[field] !== "number" ||
          isNaN(orderData.amounts[field])
      );
      if (invalidAmounts.length > 0) {
        throw new Error(`Invalid amounts for: ${invalidAmounts.join(", ")}`);
      }

      // If all validation passes, proceed with showing the modal
      this.currentOrder = orderData;
      this.updateModalContent(orderData);
      this.modal.style.display = "block";
      document.body.classList.add("modal-open");
      return true;
    } catch (error) {
      console.error("Order validation failed:", error);
      this.showError(error.message);
      return false;
    }
  },

  updateModalContent(orderData) {
    // Cache DOM elements for better performance
    if (!this.elements) {
      this.elements = {
        customerName: document.getElementById("modalCustomerName"),
        phone: document.getElementById("modalCustomerPhone"),
        address: document.getElementById("modalDeliveryAddress"),
        instructions: document.getElementById("modalDeliveryInstructions"),
        subtotal: document.getElementById("modalSubtotal"),
        totalAmount: document.getElementById("modalTotalAmount"),
        itemsContainer: document.getElementById("modalOrderItems"),
      };
    }

    const { elements } = this;

    // Update customer information with safe access
    if (elements.customerName) {
      elements.customerName.textContent = orderData.customerName || "";
    }
    if (elements.phone) {
      elements.phone.textContent = orderData.phone || "";
    }
    if (elements.address) {
      elements.address.textContent = orderData.address || "";
    }
    if (elements.instructions) {
      elements.instructions.textContent = orderData.instructions || "None";
    }

    // Update amounts with null checks
    if (elements.subtotal && orderData.amounts?.subtotal != null) {
      elements.subtotal.textContent = orderData.amounts.subtotal.toFixed(2);
    }

    if (elements.totalAmount && orderData.amounts?.total != null) {
      elements.totalAmount.textContent = orderData.amounts.total.toFixed(2);
    }

    // Update order items with safe HTML and error handling
    if (elements.itemsContainer && Array.isArray(orderData.items)) {
      try {
        elements.itemsContainer.innerHTML = orderData.items
          .map((item) => {
            if (!item || !item.name || !item.quantity || !item.price) {
              console.warn("Invalid item data:", item);
              return "";
            }
            return `
              <div class="order-item">
                <div class="item-details">
                  <span class="item-name">${this.escapeHtml(item.name)}</span>
                  <span class="item-quantity">x${item.quantity}</span>
                </div>
                <span class="item-price">₱${(
                  item.price * item.quantity
                ).toFixed(2)}</span>
              </div>
            `;
          })
          .filter((html) => html) // Remove empty strings from invalid items
          .join("");
      } catch (error) {
        console.error("Error updating order items:", error);
        this.showError("Failed to display order items");
      }
    }
  },

  async processOrder() {
    if (this.isProcessing || !this.currentOrder) {
      console.log("Process order stopped:", {
        isProcessing: this.isProcessing,
        hasCurrentOrder: Boolean(this.currentOrder),
      });
      return;
    }

    const confirmBtn = this.confirmBtn;
    if (!confirmBtn) {
      console.error("Confirm button not found");
      return;
    }

    try {
      console.log("Processing order:", this.currentOrder);
      this.isProcessing = true;
      confirmBtn.disabled = true;
      confirmBtn.innerHTML =
        '<i class="fas fa-spinner fa-spin"></i> Processing...';

      // Get CSRF token
      const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
      )?.content;
      if (!csrfToken) {
        throw new Error("CSRF token not found");
      }

      // Format order data according to database schema
      const orderData = {
        user_id: window.userId,
        customer_name: this.currentOrder.customerName,
        total_amount: this.currentOrder.amounts.total,
        status: "Pending",
        payment_status: "Pending",
        delivery_address: this.currentOrder.address,
        contact_number: this.currentOrder.phone,
        special_instructions: this.currentOrder.instructions || null,
        promo_id: this.currentOrder.promoId || null,
        discount_amount: this.currentOrder.amounts.discount || 0.0,
        senior_pwd_discount: this.currentOrder.amounts.seniorPwdDiscount || 0.0,
        senior_pwd_id: this.currentOrder.seniorPwdId || null,
        order_items: this.currentOrder.items.map((item) => ({
          product_name: item.name,
          quantity: item.quantity,
          price: item.price,
          subtotal: item.price * item.quantity,
        })),
      };

      // Send order to server
      const response = await fetch("process_order.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken,
        },
        body: JSON.stringify(orderData),
        credentials: "same-origin",
      });

      const result = await response.json();
      console.log("Order submission result:", result);

      if (!response.ok || !result.success) {
        throw new Error(result.message || "Failed to process order");
      }

      // Notify through WebSocket if connected
      if (this.ws?.readyState === WebSocket.OPEN) {
        try {
          console.log("Sending order notification through WebSocket");
          this.ws.send(
            JSON.stringify({
              type: "new_order",
              orderId: result.orderId,
              status: "pending",
            })
          );
        } catch (wsError) {
          console.warn("WebSocket notification failed:", wsError);
          // Continue processing as WebSocket is non-critical
        }
      }

      // Initialize order status polling
      this.setupOrderStatusPolling(result.orderId);

      // Handle successful order
      this.handleOrderConfirmed({
        orderId: result.orderId,
        status: "confirmed",
      });
    } catch (error) {
      console.error("Error processing order:", error);
      this.showError("Failed to process order. Please try again.");
      this.resetConfirmButton();
    }
  },

  setupOrderStatusPolling(orderId) {
    // Initialize order status handler if not exists
    if (!this.orderStatusHandler) {
      this.orderStatusHandler = new OrderStatusHandler({
        onSuccess: (data) => this.handleOrderStatusUpdate(data),
        onError: (error) => this.handleError(error),
      });
    }

    // Configure and start polling
    this.orderStatusHandler.updateConfig({
      body: { orderId },
    });
    this.orderStatusHandler.startPolling();
  },

  handleOrderStatusUpdate(data) {
    // Handle order cancellation
    if (data.status === "cancelled") {
      this.handleOrderCancelled(data);
      return;
    }

    // Update status in UI
    const statusElement = document.querySelector(".order-status");
    if (statusElement) {
      statusElement.textContent = data.status;
      statusElement.className =
        "order-status status-" + data.status.toLowerCase();
    }

    // Update estimated time if available
    const timeElement = document.querySelector(".estimated-time");
    if (timeElement && data.estimatedTime) {
      timeElement.textContent =
        "Estimated time: " + data.estimatedTime + " minutes";
    }

    // Handle order completion
    if (data.status === "completed") {
      this.orderStatusHandler.stopPolling();
    }
  },

  handleOrderConfirmed(data) {
    // Show success message
    const alert = document.createElement("div");
    alert.className = "alert alert-success";
    alert.innerHTML =
      '<i class="fas fa-check-circle"></i> Order confirmed successfully!';
    this.modal.querySelector(".modal-body").appendChild(alert);

    // Redirect after delay
    setTimeout(() => {
      this.close();
      window.location.href = `order_confirmation.php?orderId=${data.orderId}`;
    }, 2000);
  },

  handleOrderCancelled(data) {
    this.showError("Order was cancelled: " + (data.reason || ""));
    setTimeout(() => this.close(), 2000);
  },

  showError(message) {
    const alertContainer = this.modal.querySelector(".modal-body");
    const alert = document.createElement("div");
    alert.className = "alert alert-danger";
    alert.innerHTML = `<i class="fas fa-exclamation-circle"></i> ${message}`;
    alertContainer.insertBefore(alert, alertContainer.firstChild);
    setTimeout(() => alert.remove(), 5000);
  },

  resetConfirmButton() {
    if (this.confirmBtn) {
      this.confirmBtn.disabled = false;
      this.confirmBtn.innerHTML = '<i class="fas fa-check"></i> Place Order';
    }
    this.isProcessing = false;
  },

  // For backward compatibility with older onclick handlers
  confirm() {
    this.showFinalConfirmation();
  },

  showFinalConfirmation() {
    if (!this.currentOrder || !this.currentOrder.amounts?.total) return;

    const finalDialog = document.getElementById("finalConfirmationDialog");
    const amountSpan = document.getElementById("confirmationAmount");

    if (finalDialog && amountSpan) {
      amountSpan.textContent = this.currentOrder.amounts.total.toFixed(2);
      finalDialog.style.display = "block";
    }
  },

  close() {
    this.modal.style.display = "none";
    document.body.classList.remove("modal-open");
    this.resetConfirmButton();
    this.currentOrder = null;

    // Also close the final confirmation dialog if it's open
    const finalDialog = document.getElementById("finalConfirmationDialog");
    if (finalDialog) {
      finalDialog.style.display = "none";
    }
  },

  escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text;
    return div.innerHTML;
  },
};

// Initialize when DOM is ready
document.addEventListener("DOMContentLoaded", () => {
  // AJAX configuration is now handled through ajax-config.js
  // Initialize polling system
  try {
    window.orderConfirmationHandler = OrderConfirmationHandler.init();
  } catch (error) {
    console.error("Failed to initialize OrderConfirmationHandler:", error);
  }
});
