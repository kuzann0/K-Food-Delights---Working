/**
 * K-Food Unified WebSocket Client
 * Version 2.0
 */
class KFoodWebSocket {
  constructor(config = {}) {
    this.config = {
      protocol: window.location.protocol === "https:" ? "wss" : "ws",
      host: config.host || window.location.hostname,
      port: config.port || 8080,
      endpoint: config.endpoint || "/ws",
      reconnectInterval: config.reconnectInterval || 5000,
      maxReconnectAttempts: config.maxReconnectAttempts || 5,
      heartbeatInterval: config.heartbeatInterval || 30000,
      debug: config.debug || false,
      autoReconnect: config.autoReconnect !== false,
    };

    this.socket = null;
    this.token = null;
    this.role = null;
    this.userId = null;
    this.reconnectAttempts = 0;
    this.heartbeatTimer = null;
    this.eventHandlers = new Map();
    this.connected = false;
    this.connectionPromise = null;
    this.pendingMessages = [];

    // Bind methods
    this.connect = this.connect.bind(this);
    this.reconnect = this.reconnect.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
  }

  /**
   * Initialize connection with authentication
   */
  async connect(token, role) {
    if (this.connectionPromise) return this.connectionPromise;

    this.token = token;
    this.role = role;

    this.connectionPromise = new Promise((resolve, reject) => {
      try {
        const wsUrl = `${this.config.protocol}://${this.config.host}:${this.config.port}${this.config.endpoint}`;
        this.socket = new WebSocket(wsUrl);

        this.socket.onopen = () => {
          this.log("WebSocket connection established");
          this.authenticate();
        };

        this.socket.onmessage = this.handleMessage;

        this.socket.onclose = () => {
          this.handleDisconnect();
        };

        this.socket.onerror = (error) => {
          this.log("WebSocket error:", error);
          this.trigger("error", { type: "connection_error", error });
          reject(error);
        };

        // Connection timeout
        setTimeout(() => {
          if (!this.connected) {
            const error = new Error("Connection timeout");
            this.trigger("error", { type: "timeout", error });
            reject(error);
          }
        }, 5000);
      } catch (error) {
        this.log("Connection initialization error:", error);
        reject(error);
      }
    });

    return this.connectionPromise;
  }

  /**
   * Handle disconnection and cleanup
   */
  handleDisconnect() {
    this.connected = false;
    this.connectionPromise = null;
    clearInterval(this.heartbeatTimer);

    this.trigger("disconnected");

    if (this.config.autoReconnect) {
      this.handleReconnect();
    }
  }

  /**
   * Authenticate with the server
   */
  authenticate() {
    this.send({
      type: "auth",
      token: this.token,
      role: this.role,
      metadata: {
        userAgent: navigator.userAgent,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      },
    });
  }

  /**
   * Handle incoming messages
   */
  handleMessage(event) {
    try {
      const data = JSON.parse(event.data);
      this.log("Received:", data);

      switch (data.type) {
        case "welcome":
          this.authenticate();
          break;

        case "auth_success":
          this.connected = true;
          this.reconnectAttempts = 0;
          this.userId = data.userId;
          this.startHeartbeat();
          this.processPendingMessages();
          this.trigger("authenticated", data);
          break;

        case "auth_error":
          this.trigger("auth_error", data);
          this.disconnect();
          break;

        case "error":
          this.trigger("error", data);
          break;

        case "order_update":
        case "kitchen_status":
        case "payment_status":
          if (this.validateMessage(data)) {
            this.trigger(data.type, data);
          }
          break;

        default:
          this.trigger("message", data);
      }
    } catch (error) {
      this.log("Message parsing error:", error);
    }
  }

  /**
   * Validate incoming message structure and permissions
   */
  validateMessage(data) {
    if (!data.type || !data.timestamp) {
      return false;
    }

    // Validate message age (prevent replay attacks)
    const messageAge = Date.now() - data.timestamp;
    if (messageAge > 60000) {
      // 1 minute
      this.log("Rejected old message:", data);
      return false;
    }

    return true;
  }

  /**
   * Handle reconnection attempts
   */
  handleReconnect() {
    if (this.reconnectAttempts < this.config.maxReconnectAttempts) {
      this.reconnectAttempts++;
      this.log(
        `Reconnecting (${this.reconnectAttempts}/${this.config.maxReconnectAttempts})...`
      );

      setTimeout(() => {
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
    this.heartbeatTimer = setInterval(() => {
      this.send({ type: "ping", timestamp: Date.now() });
    }, this.config.heartbeatInterval);
  }

  /**
   * Send message to server
   */
  send(data) {
    if (!this.connected) {
      this.pendingMessages.push(data);
      return;
    }

    try {
      this.socket.send(
        JSON.stringify({
          ...data,
          timestamp: Date.now(),
        })
      );
    } catch (error) {
      this.log("Send error:", error);
      throw error;
    }
  }

  /**
   * Process queued messages after reconnection
   */
  processPendingMessages() {
    while (this.pendingMessages.length > 0) {
      const message = this.pendingMessages.shift();
      try {
        this.send(message);
      } catch (error) {
        this.log("Failed to send queued message:", error);
        this.pendingMessages.unshift(message);
        break;
      }
    }
  }

  /**
   * Register event handler
   */
  on(event, handler) {
    if (!this.eventHandlers.has(event)) {
      this.eventHandlers.set(event, new Set());
    }
    this.eventHandlers.get(event).add(handler);
    return this;
  }

  /**
   * Remove event handler
   */
  off(event, handler) {
    if (this.eventHandlers.has(event)) {
      this.eventHandlers.get(event).delete(handler);
    }
    return this;
  }

  /**
   * Trigger event handlers
   */
  trigger(event, data) {
    if (this.eventHandlers.has(event)) {
      this.eventHandlers.get(event).forEach((handler) => {
        try {
          handler(data);
        } catch (error) {
          this.log("Event handler error:", error);
        }
      });
    }
  }

  /**
   * Send order update
   */
  updateOrder(orderId, status, data = {}) {
    this.send({
      type: "order_update",
      orderId,
      status,
      ...data,
    });
  }

  /**
   * Send kitchen status update
   */
  updateKitchenStatus(status, data = {}) {
    this.send({
      type: "kitchen_status",
      status,
      ...data,
    });
  }

  /**
   * Clean disconnection
   */
  disconnect() {
    if (this.socket) {
      clearInterval(this.heartbeatTimer);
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
