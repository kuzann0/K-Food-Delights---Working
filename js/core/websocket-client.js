/**
 * K-Food WebSocket Client Module
 * Provides unified WebSocket handling for all modules (admin, crew, customer)
 */
class KFoodWebSocketClient {
  constructor(config = {}) {
    this.config = {
      protocol: window.location.protocol === "https:" ? "wss" : "ws",
      host: config.host || window.location.hostname,
      port: config.port || 8080,
      reconnectInterval: config.reconnectInterval || 5000,
      maxReconnectAttempts: config.maxReconnectAttempts || 5,
      debug: config.debug || false,
      autoReconnect: config.autoReconnect !== false,
      heartbeatInterval: config.heartbeatInterval || 30000,
    };

    this.socket = null;
    this.token = null;
    this.role = null;
    this.userId = null;
    this.reconnectAttempts = 0;
    this.heartbeatTimer = null;
    this.subscriptions = new Set();
    this.eventHandlers = new Map();
    this.connected = false;
    this.connectionPromise = null;
    this.reconnectTimeout = null;

    // Bind methods
    this.connect = this.connect.bind(this);
    this.reconnect = this.reconnect.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
    this.sendHeartbeat = this.sendHeartbeat.bind(this);
  }

  /**
   * Initialize WebSocket connection with authentication
   * @param {string} token - Authentication token
   * @param {string} role - User role (admin/crew/customer)
   * @returns {Promise} Connection promise
   */
  connect(token, role) {
    if (this.connectionPromise) return this.connectionPromise;

    this.token = token;
    this.role = role;

    this.connectionPromise = new Promise((resolve, reject) => {
      try {
        const wsUrl = `${this.config.protocol}://${this.config.host}:${this.config.port}/ws`;
        this.socket = new WebSocket(wsUrl);

        this.socket.onopen = () => {
          this.log("WebSocket connection established");
          this.authenticate();
        };

        this.socket.onmessage = this.handleMessage;

        this.socket.onclose = () => {
          this.connected = false;
          this.connectionPromise = null;
          clearInterval(this.heartbeatTimer);
          this.log("WebSocket connection closed");
          this.trigger("disconnected");
          if (this.config.autoReconnect) this.handleReconnect();
        };

        this.socket.onerror = (error) => {
          this.log("WebSocket error:", error);
          this.trigger("error", error);
          reject(error);
        };

        // Set connection timeout
        setTimeout(() => {
          if (!this.connected) {
            reject(new Error("Connection timeout"));
            this.socket.close();
          }
        }, this.config.connectionTimeout || 5000);
      } catch (error) {
        this.log("WebSocket connection error:", error);
        reject(error);
        if (this.config.autoReconnect) this.handleReconnect();
      }
    });

    return this.connectionPromise;
  }

  /**
   * Send authentication request
   */
  authenticate() {
    this.send({
      type: "auth",
      token: this.token,
      role: this.role,
    });
  }

  /**
   * Handle incoming WebSocket messages
   * @param {MessageEvent} event
   */
  handleMessage(event) {
    try {
      const data = JSON.parse(event.data);
      this.log("Received:", data);

      switch (data.type) {
        case "welcome":
          // Server welcome message, send authentication
          this.authenticate();
          break;

        case "auth_success":
          this.connected = true;
          this.reconnectAttempts = 0;
          this.userId = data.userId;
          this.startHeartbeat();
          this.trigger("authenticated", data);
          break;

        case "error":
          this.trigger("error", data);
          break;

        // Real-time updates
        case "order_update":
        case "kitchen_status":
        case "payment_status":
          this.trigger(data.type, data);
          break;

        default:
          this.trigger("message", data);
      }
    } catch (error) {
      this.log("Error parsing message:", error);
    }
  }

  /**
   * Handle reconnection attempts
   */
  handleReconnect() {
    if (this.reconnectTimeout) clearTimeout(this.reconnectTimeout);

    if (this.reconnectAttempts < this.config.maxReconnectAttempts) {
      this.reconnectAttempts++;
      this.log(
        `Reconnecting (${this.reconnectAttempts}/${this.config.maxReconnectAttempts})...`
      );

      this.reconnectTimeout = setTimeout(() => {
        if (!this.connected && this.token && this.role) {
          this.connect(this.token, this.role).catch((error) =>
            this.log("Reconnection failed:", error)
          );
        }
      }, this.config.reconnectInterval);
    } else {
      this.trigger("max_reconnect_attempts");
    }
  }

  /**
   * Start heartbeat interval
   */
  startHeartbeat() {
    if (this.heartbeatTimer) clearInterval(this.heartbeatTimer);
    this.heartbeatTimer = setInterval(
      this.sendHeartbeat,
      this.config.heartbeatInterval
    );
  }

  /**
   * Send heartbeat message
   */
  sendHeartbeat() {
    this.send({ type: "ping" });
  }

  /**
   * Send message to WebSocket server
   * @param {Object} data - Message data
   * @throws {Error} If socket is not connected
   */
  send(data) {
    if (!this.socket || this.socket.readyState !== WebSocket.OPEN) {
      throw new Error("WebSocket not connected");
    }
    this.socket.send(JSON.stringify(data));
  }

  /**
   * Register event handler
   * @param {string} event - Event name
   * @param {Function} handler - Event handler function
   */
  on(event, handler) {
    if (!this.eventHandlers.has(event)) {
      this.eventHandlers.set(event, new Set());
    }
    this.eventHandlers.get(event).add(handler);
  }

  /**
   * Remove event handler
   * @param {string} event - Event name
   * @param {Function} handler - Event handler function
   */
  off(event, handler) {
    if (this.eventHandlers.has(event)) {
      this.eventHandlers.get(event).delete(handler);
    }
  }

  /**
   * Trigger event handlers
   * @param {string} event - Event name
   * @param {*} data - Event data
   */
  trigger(event, data) {
    if (this.eventHandlers.has(event)) {
      this.eventHandlers.get(event).forEach((handler) => {
        try {
          handler(data);
        } catch (error) {
          this.log("Error in event handler:", error);
        }
      });
    }
  }

  /**
   * Send order update
   * @param {string|number} orderId - Order ID
   * @param {string} status - Order status
   * @param {Object} additionalData - Additional order data
   */
  updateOrderStatus(orderId, status, additionalData = {}) {
    this.send({
      type: "order_update",
      orderId,
      status,
      timestamp: Date.now(),
      ...additionalData,
    });
  }

  /**
   * Send kitchen status update
   * @param {string} status - Kitchen status
   * @param {Object} additionalData - Additional status data
   */
  updateKitchenStatus(status, additionalData = {}) {
    this.send({
      type: "kitchen_status",
      status,
      timestamp: Date.now(),
      ...additionalData,
    });
  }

  /**
   * Clean disconnection
   */
  disconnect() {
    if (this.socket) {
      clearInterval(this.heartbeatTimer);
      clearTimeout(this.reconnectTimeout);
      this.socket.close();
      this.connected = false;
      this.connectionPromise = null;
    }
  }

  /**
   * Debug logging
   */
  log(...args) {
    if (this.config.debug) {
      console.log("[KFoodWebSocket]", ...args);
    }
  }
}
