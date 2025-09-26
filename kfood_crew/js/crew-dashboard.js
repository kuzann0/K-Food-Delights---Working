"use strict";

class ConnectionStatusIndicator {
  constructor(elementId) {
    this.element = document.getElementById(elementId);
    if (!this.element) {
      console.error("Element with ID " + elementId + " not found");
      return;
    }
  }

  updateStatus(status, message = "") {
    if (!this.element) return;

    // Remove existing status classes
    this.element.classList.remove(
      "connected",
      "disconnected",
      "connecting",
      "error",
      "fallback"
    );

    // Add new status class
    this.element.classList.add(status);

    // Update status message
    const icon = '<i class="fas fa-circle"></i>';
    const statusText = message ? status + ": " + message : status;
    this.element.innerHTML = icon + "<span>" + statusText + "</span>";
  }
}

class CrewDashboard {
  constructor() {
    this.wsClient = null;
    this.orderHandler = null;
    this.pollingManager = null;
    this.config = null;
    this.connectionStatus = new ConnectionStatusIndicator("connection-status");
    this.orders = new Map();
    this.currentFilter = "all";
  }

  async initialize() {
    try {
      // Load configuration
      this.config = await this.loadConfig();

      // Initialize WebSocket
      this.wsClient = new CoreWebSocket(this.config.websocket);

      // Initialize order handler
      this.orderHandler = new OrderHandler(this.wsClient);

      // Initialize polling manager as fallback
      this.pollingManager = new PollingManager(this.config);

      // Set up event listeners
      this.setupEventHandlers();
    } catch (error) {
      console.error("Dashboard initialization error:", error);
      this.handleInitError(error);
    }
  }

  async loadConfig() {
    try {
      const response = await fetch("/api/get-ajax-config.php", {
        credentials: "include",
        headers: {
          "X-Requested-With": "XMLHttpRequest",
        },
      });

      if (!response.ok) {
        throw new Error("Config load failed: " + response.status);
      }

      const config = await response.json();
      if (!config.auth || !config.auth.token) {
        throw new Error("No WebSocket authentication token found");
      }

      return config;
    } catch (error) {
      console.error("Config load error:", error);
      throw error;
    }
  }

  setupEventHandlers() {
    // WebSocket connection events
    this.wsClient.on("open", () => {
      this.connectionStatus.updateStatus("connected", "Connected to server");
      if (this.pollingManager) {
        this.pollingManager.stopAll();
      }
    });

    this.wsClient.on("close", () => {
      this.connectionStatus.updateStatus("disconnected", "Connection lost");
      this.startPolling();
    });

    this.wsClient.on("error", (error) => {
      console.error("WebSocket error:", error);
      this.connectionStatus.updateStatus("error", "Connection error");
    });

    // Order events
    if (this.orderHandler) {
      this.orderHandler.on("orderCreated", this.handleNewOrder.bind(this));
      this.orderHandler.on("orderUpdated", this.handleOrderUpdate.bind(this));
      this.orderHandler.on("statusUpdated", this.handleStatusUpdate.bind(this));
    }
  }

  startPolling() {
    if (
      !this.config ||
      !this.config.polling ||
      !this.config.polling.enabled ||
      !this.pollingManager
    )
      return;
    this.connectionStatus.updateStatus("fallback", "Using polling fallback");
    this.pollingManager.start();
  }
}

window.ConnectionStatusIndicator = ConnectionStatusIndicator;

class CrewDashboard {
  constructor() {
    this.orders = new Map();
    this.currentFilter = "all";
    this.wsClient = null;
    this.pollManager = null;
    this.connectionStatus = new ConnectionStatusIndicator(
      "crew-connection-status"
    );
    this.retryCount = 0;
    this.maxRetries = 3;
    this.isInitialized = false;
    this.pendingUpdates = new Map();

    // Bind methods to this
    this.handleNewOrder = this.handleNewOrder.bind(this);
    this.handleOrderUpdate = this.handleOrderUpdate.bind(this);
    this.handleConnectionChange = this.handleConnectionChange.bind(this);

    this.init();
  }

  async init() {
    try {
      // Initialize both WebSocket and polling
      await Promise.all([this.initializeWebSocket(), this.initializePolling()]);

      this.setupEventListeners();
      await this.loadOrders();
      this.isInitialized = true;
    } catch (error) {
      console.error("Initialization error:", error);
      this.handleConnectionError(error);
    }
  }

  async initializeWebSocket() {
    try {
      this.connectionStatus.updateStatus("connecting");

      // Get auth token
      const metaToken = document.querySelector(
        'meta[name="auth-token"]'
      )?.content;
      if (!metaToken) {
        throw new Error("No WebSocket authentication token found");
      }

      // Initialize WebSocket handler
      this.wsClient = new WebSocketClient();

      // Set up event listeners
      this.wsClient.on("connect", () => {
        this.connectionStatus.updateStatus("connected");
        this.handleConnectionChange(true);
      });

      this.wsClient.on("disconnect", () => {
        this.connectionStatus.updateStatus("disconnected");
        this.handleConnectionChange(false);
      });

      this.wsClient.on("error", (error) => {
        this.connectionStatus.updateStatus("error", error.message);
        this.handleConnectionError(error);
      });

      this.wsClient.on("new_order", this.handleNewOrder);
      this.wsClient.on("order_status_update", this.handleOrderUpdate);

      await this.wsClient.init(metaToken);
      return true;
    } catch (error) {
      console.error("WebSocket initialization error:", error);
      this.connectionStatus.updateStatus(
        "error",
        "Failed to initialize WebSocket"
      );
      throw error;
    }
  }

  handleConnectionChange(isConnected) {
    if (isConnected) {
      // Switch to WebSocket mode
      this.stopPolling();
      this.loadOrders(); // Refresh orders when connection is established
    } else {
      // Switch to polling mode
      this.startPolling();
    }
  }

  handleConnectionError(error) {
    console.error("Connection error:", error);
    if (window.notifications) {
      window.notifications.error(
        "Connection error. Falling back to polling mode."
      );
    }
    this.connectionStatus.updateStatus("fallback", "Using polling fallback");
    this.startPolling();
  }

  async initializePolling() {
    try {
      const configResponse = await fetch("api/get-ajax-config.php");
      const config = await configResponse.json();

      if (!config.enabled) {
        throw new Error("AJAX polling service is disabled");
      }

      // Initialize AJAX polling with configuration
      this.pollManager = {
        interval: config.pollInterval || 5000,
        maxRetries: config.maxRetries || 5,
        retryDelay: config.retryDelay || 3000,
        debug: config.debug || true,
        active: true,
        pollTimer: null,
        lastPollTime: 0,
        consecutiveErrors: 0,
      };

      return true;
    } catch (error) {
      console.error("Polling initialization error:", error);
      throw error;
    }
  }

  startPolling() {
    if (this.wsClient?.isConnected) {
      console.log("WebSocket is connected, no need for polling");
      return;
    }

    if (this.pollManager?.pollTimer) {
      clearTimeout(this.pollManager.pollTimer);
    }

    const poll = async () => {
      if (!this.pollManager.active) return;

      try {
        const now = Date.now();
        if (now - this.pollManager.lastPollTime < this.pollManager.interval) {
          return;
        }

        await this.loadOrders();
        this.pollManager.lastPollTime = now;
        this.pollManager.consecutiveErrors = 0;
      } catch (error) {
        console.error("Polling error:", error);
        this.pollManager.consecutiveErrors++;

        if (this.pollManager.consecutiveErrors >= this.pollManager.maxRetries) {
          this.handlePollingError(new Error("Max polling retries reached"));
          return;
        }
      }

      this.pollManager.pollTimer = setTimeout(poll, this.pollManager.interval);
    };

    poll();
    console.log(
      "Started polling for orders with interval:",
      this.pollManager.interval
    );
  }

  stopPolling() {
    if (this.pollManager) {
      this.pollManager.active = false;
      if (this.pollManager.pollTimer) {
        clearTimeout(this.pollManager.pollTimer);
        this.pollManager.pollTimer = null;
      }
    }
    console.log("Stopped polling");
  }

  handlePollingError(error) {
    console.error("Polling error:", error);
    this.connectionStatus.updateStatus("error", "Polling failed");
    this.stopPolling();

    if (window.notifications) {
      window.notifications.error(
        "Failed to fetch updates. Please refresh the page."
      );
    }
  }

  validateOrderData(data) {
    if (!data || typeof data !== "object") {
      return false;
    }

    const required = ["id", "customer_name", "items"];
    return required.every((field) => {
      if (!data[field]) {
        console.error(`Missing required field: ${field}`);
        return false;
      }
      return true;
    });
  }

  validateOrderUpdate(data) {
    if (!data || typeof data !== "object") return false;

    const required = ["orderId", "status", "timestamp"];
    const result = required.every((field) => {
      if (!data[field]) {
        console.error(`Missing required field in update: ${field}`);
        return false;
      }
      return true;
    });

    // Additional validation for status field
    if (result && data.status) {
      const validStatuses = [
        "pending",
        "accepted",
        "preparing",
        "ready",
        "completed",
      ];
      if (!validStatuses.includes(data.status)) {
        console.error(`Invalid status value: ${data.status}`);
        return false;
      }
    }

    return result;
  }

  async loadOrders() {
    try {
      const response = await fetch("api/get_orders.php");

      if (!response.ok) {
        throw new Error(`HTTP error! status: ${response.status}`);
      }

      const data = await response.json();

      if (!data.success) {
        throw new Error(data.message || "Failed to load orders");
      }

      this.updateOrders(data.orders);
      this.renderOrders();

      return true;
    } catch (error) {
      console.error("Error loading orders:", error);
      throw error;
    }
  }

  updateOrders(newOrders) {
    // Clear old orders that aren't in the new set
    const newOrderIds = new Set(newOrders.map((o) => o.id));
    for (const [orderId, order] of this.orders) {
      if (!newOrderIds.has(orderId)) {
        this.orders.delete(orderId);
      }
    }

    // Update or add new orders
    newOrders.forEach((order) => {
      if (!this.validateOrderData(order)) {
        console.error("Invalid order data:", order);
        return;
      }

      const existing = this.orders.get(order.id);
      if (existing) {
        // Only update if the order has changed
        if (order.updated_at !== existing.updated_at) {
          this.orders.set(order.id, order);
        }
      } else {
        this.orders.set(order.id, order);
        this.handleNewOrder(order);
      }
    });
  }

  handleNewOrder(order) {
    if (!this.orders.has(order.id)) {
      if (!this.validateOrderData(order)) {
        console.error("Invalid new order data:", order);
        return;
      }

      this.orders.set(order.id, order);
      this.renderOrders();
      this.playNotificationSound();

      if (window.notifications) {
        window.notifications.info(`New order received: #${order.number}`);
      }
    }
  }

  handleOrderUpdate(update) {
    if (!this.validateOrderUpdate(update)) {
      console.error("Invalid order update:", update);
      return;
    }

    const order = this.orders.get(update.orderId);
    if (order) {
      order.status = update.status;
      order.updated_at = update.timestamp || new Date().toISOString();
      this.renderOrders();

      if (window.notifications) {
        window.notifications.info(
          `Order #${order.number} updated to ${update.status}`
        );
      }
    }
  }

  playNotificationSound() {
    try {
      const audio = new Audio("/assets/sounds/notification.mp3");
      audio.play().catch((error) => {
        console.warn("Could not play notification sound:", error);
      });
    } catch (error) {
      console.warn("Notification sound not supported:", error);
    }
  }

  setupEventListeners() {
    // Filter buttons
    document.querySelectorAll(".filter-btn").forEach((btn) => {
      btn.addEventListener("click", (e) => {
        this.setFilter(e.target.dataset.status);
      });
    });

    // Navigation links
    document.querySelectorAll(".nav-link").forEach((link) => {
      link.addEventListener("click", (e) => {
        if (e.target.dataset.view) {
          e.preventDefault();
          this.changeView(e.target.dataset.view);
        }
      });
    });
  }

  setFilter(status) {
    document.querySelectorAll(".filter-btn").forEach((btn) => {
      btn.classList.toggle("active", btn.dataset.status === status);
    });
    this.currentFilter = status;
    this.renderOrders();
  }

  changeView(view) {
    document.querySelectorAll(".nav-link").forEach((link) => {
      link.classList.toggle("active", link.dataset.view === view);
    });
    this.renderOrders();
  }

  renderOrders() {
    const container = document.getElementById("ordersContainer");
    if (!container) return;

    container.innerHTML = "";

    const filteredOrders = Array.from(this.orders.values())
      .filter(
        (order) =>
          this.currentFilter === "all" || order.status === this.currentFilter
      )
      .sort((a, b) => new Date(b.created_at) - new Date(a.created_at));

    if (filteredOrders.length === 0) {
      container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No orders found</h3>
                    <p>No ${
                      this.currentFilter === "all" ? "" : this.currentFilter
                    } orders at the moment</p>
                </div>
            `;
      return;
    }

    filteredOrders.forEach((order) => {
      container.appendChild(this.createOrderCard(order));
    });
  }

  createOrderCard(order) {
    const card = document.createElement("div");
    card.className = `order-card ${order.status}`;
    card.innerHTML = `
            <div class="order-header">
                <h3>Order #${order.number}</h3>
                <span class="status-badge ${order.status}">${
      order.status
    }</span>
            </div>
            <div class="order-body">
                <div class="order-info">
                    <p><i class="fas fa-user"></i> ${order.customer_name}</p>
                    <p><i class="fas fa-clock"></i> ${new Date(
                      order.created_at
                    ).toLocaleString()}</p>
                    <p><i class="fas fa-money-bill"></i> ₱${
                      order.total_amount
                    }</p>
                </div>
                <div class="order-items">
                    ${this.renderOrderItems(order.items)}
                </div>
            </div>
            <div class="order-footer">
                ${this.renderActionButtons(order)}
            </div>
        `;

    // Add event listeners for action buttons
    card.querySelectorAll(".action-btn").forEach((btn) => {
      btn.addEventListener("click", () =>
        this.handleOrderAction(btn.dataset.action, order.id)
      );
    });

    return card;
  }

  renderOrderItems(items) {
    return items
      .map(
        (item) => `
            <div class="order-item">
                <span class="item-name">${item.name}</span>
                <span class="item-quantity">x${item.quantity}</span>
                ${
                  item.special_instructions
                    ? `
                    <span class="item-instructions">${item.special_instructions}</span>
                `
                    : ""
                }
            </div>
        `
      )
      .join("");
  }

  renderActionButtons(order) {
    const buttons = [];
    switch (order.status) {
      case "pending":
        buttons.push(`
                    <button class="action-btn accept" data-action="accept" data-order-id="${order.id}">
                        <i class="fas fa-check"></i> Accept
                    </button>
                `);
        break;
      case "preparing":
        buttons.push(`
                    <button class="action-btn ready" data-action="ready" data-order-id="${order.id}">
                        <i class="fas fa-utensils"></i> Mark Ready
                    </button>
                `);
        break;
      case "ready":
        buttons.push(`
                    <button class="action-btn complete" data-action="complete" data-order-id="${order.id}">
                        <i class="fas fa-check-circle"></i> Complete
                    </button>
                `);
        break;
    }
    return buttons.join("");
  }

  async handleOrderAction(action, orderId) {
    const retryDelay = 1000; // 1 second
    const maxRetries = 3;
    let attempt = 0;

    const updateStatus = async () => {
      try {
        // Add to pending updates
        this.pendingUpdates.set(orderId, { action, timestamp: Date.now() });

        const response = await fetch("api/update-order-status.php", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify({
            orderId: orderId,
            status: action,
          }),
        });

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const result = await response.json();
        if (!result.success) {
          throw new Error(result.message || "Failed to update order");
        }

        // Update local order status
        const order = this.orders.get(orderId);
        if (order) {
          order.status = result.status;
          order.updated_at = new Date().toISOString();
          this.renderOrders();

          if (window.notifications) {
            window.notifications.success(
              `Order #${order.number} ${action}ed successfully`
            );
          }

          // Notify via WebSocket if connected
          if (this.wsClient?.isConnected) {
            this.wsClient.send({
              type: "order_update",
              orderId: orderId,
              status: result.status,
              timestamp: order.updated_at,
            });
          }
        }

        // Remove from pending updates
        this.pendingUpdates.delete(orderId);
        return true;
      } catch (error) {
        console.error(
          `Error updating order (attempt ${attempt + 1}/${maxRetries}):`,
          error
        );

        if (attempt < maxRetries - 1) {
          attempt++;
          await new Promise((resolve) =>
            setTimeout(resolve, retryDelay * attempt)
          );
          return updateStatus();
        }

        // Remove from pending updates
        this.pendingUpdates.delete(orderId);

        if (window.notifications) {
          window.notifications.error(
            `Failed to update order after ${maxRetries} attempts. Please try again.`
          );
        }
        throw error;
      }
    };

    try {
      const actionButton = document.querySelector(
        `[data-action="${action}"][data-order-id="${orderId}"]`
      );
      if (actionButton) {
        actionButton.disabled = true;
        actionButton.classList.add("loading");
      }

      await updateStatus();
    } catch (error) {
      console.error("Failed to update order status:", error);
    } finally {
      const actionButton = document.querySelector(
        `[data-action="${action}"][data-order-id="${orderId}"]`
      );
      if (actionButton) {
        actionButton.disabled = false;
        actionButton.classList.remove("loading");
      }
    }
  }
}

// Initialize the dashboard when the DOM is ready
document.addEventListener("DOMContentLoaded", () => {
  window.crewDashboard = new CrewDashboard();
});
