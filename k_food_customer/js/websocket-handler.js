// websocket-handler.js
class WebSocketHandler {
  constructor() {
    this.socket = null;
    this.initialized = false;

    // Reconnect logic (per socket type)
    this.reconnectAttempts = {
      order: 0,
      payment: 0,
    };
    this.maxReconnectAttempts = 5;
    this.reconnectDelay = 1000; // Start with 1 second
    this.reconnectBackoff = 1.5; // Exponential backoff multiplier

    // Authentication
    this.authToken = null;
    this.role = null;

    // Message queues per socket type
    this.messageQueue = {
      order: [],
      payment: [],
    };

    // Authenticated state per socket type
    this.authenticated = {
      order: false,
      payment: false,
    };

    // Event callbacks
    this.callbacks = {
      order: new Map(),
      payment: new Map(),
    };

    // Bind methods
    this.handleOpen = this.handleOpen.bind(this);
    this.handleClose = this.handleClose.bind(this);
    this.handleError = this.handleError.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
    this.authenticate = this.authenticate.bind(this);
    this.handleAuthSuccess = this.handleAuthSuccess.bind(this);
    this.send = this.send.bind(this);
    this.scheduleReconnect = this.scheduleReconnect.bind(this);
    this.pingConnections = this.pingConnections.bind(this);

    // Initialize ping interval
    this.pingInterval = setInterval(this.pingConnections, 30000);
  }

  async init(token = null) {
    if (this.initialized) return;

    try {
      // Get auth token from parameter, meta tag, or config
      const metaToken = document.querySelector(
        'meta[name="auth-token"]'
      )?.content;
      const config = window.WS_CONFIG || {};

      this.authToken = token || metaToken || config.token;

      if (!this.authToken) {
        throw new Error("No authentication token found");
      }

      const wsProtocol =
        config.secure || window.location.protocol === "https:" ? "wss:" : "ws:";
      const host = config.host || window.location.hostname;
      const port = config.port || 8080;
      const path = config.path ? config.path.replace(/^\/+|\/+$/g, "") : "";

      // Create WebSocket URL for unified server
      const wsUrl = `${wsProtocol}//${host}:${port}${path ? "/" + path : ""}`;
      console.log("Initializing WebSocket connection to:", wsUrl);

      // Initialize single unified socket (for order as base)
      await this.initSocket("order", wsUrl);
      this.initialized = true;
    } catch (error) {
      console.error("Initialization failed:", error);
      throw error;
    }
  }

  initSocket(type, url) {
    if (!type || !url) {
      throw new Error("Type and URL are required for socket initialization");
    }

    if (!["order", "payment"].includes(type)) {
      throw new Error(
        'Invalid socket type. Must be either "order" or "payment"'
      );
    }

    return new Promise((resolve, reject) => {
      try {
        console.log(`Initializing ${type} socket connection to ${url}`);

        // Clear existing socket if any
        const currentSocket =
          type === "order" ? this.orderSocket : this.paymentSocket;
        if (currentSocket) {
          if (
            currentSocket.readyState === WebSocket.OPEN ||
            currentSocket.readyState === WebSocket.CONNECTING
          ) {
            currentSocket.close(1000, "Reconnecting");
          }
          if (type === "order") {
            this.orderSocket = null;
          } else {
            this.paymentSocket = null;
          }
        }

        // Create new socket with error handling
        const socket = new WebSocket(url);

        // Set up connection timeout
        const connectionTimeout = setTimeout(() => {
          if (socket.readyState === WebSocket.CONNECTING) {
            console.error(`${type} WebSocket connection timeout`);
            socket.close(4000, "Connection timeout");
            reject(new Error("Connection timeout"));
          }
        }, 5000);

        socket.onopen = () => {
          clearTimeout(connectionTimeout);
          console.log(`${type} WebSocket connected successfully`);
          this.handleOpen(type, socket);
          resolve(socket);
        };

        socket.onclose = (event) => {
          clearTimeout(connectionTimeout);
          console.log(`${type} WebSocket closed:`, event.code, event.reason);
          this.handleClose(type);
        };

        socket.onerror = (error) => {
          clearTimeout(connectionTimeout);
          console.error(`${type} WebSocket error:`, error);
          this.handleError(type, error);
          reject(error);
        };

        socket.onmessage = (event) => {
          try {
            const data = JSON.parse(event.data);
            console.debug(`${type} WebSocket message:`, data);
            this.handleMessage(type, { data: JSON.stringify(data) });
          } catch (error) {
            console.error(`Failed to parse ${type} WebSocket message:`, error);
            this.handleError(type, error);
          }
        };

        // Store socket reference
        if (type === "order") {
          this.orderSocket = socket;
        } else {
          this.paymentSocket = socket;
        }
      } catch (error) {
        console.error(`Failed to initialize ${type} WebSocket:`, error);
        this.handleError(type, error);
        this.scheduleReconnect(type);
        reject(error);
      }
    });
  }

  handleOpen(type, socket) {
    console.log(`${type} WebSocket connected`);
    this.reconnectAttempts[type] = 0;
    this.authenticate(type);
    this.triggerCallback(type, "connect");
  }

  handleClose(type) {
    console.log(`${type} WebSocket disconnected`);
    this.authenticated[type] = false;
    this.triggerCallback(type, "disconnect");
    this.scheduleReconnect(type);
  }

  handleError(type, error) {
    console.error(`${type} WebSocket error:`, error);
    this.triggerCallback(type, "error", error);

    const socket = type === "order" ? this.orderSocket : this.paymentSocket;
    if (
      socket &&
      socket.readyState !== WebSocket.CLOSING &&
      socket.readyState !== WebSocket.CLOSED
    ) {
      socket.close();
    }
  }

  handleMessage(type, event) {
    try {
      const data = JSON.parse(event.data);
      console.debug(`${type} message received:`, data);

      // Reset reconnect attempts on successful message
      this.reconnectAttempts[type] = 0;

      switch (data.type) {
        case "auth_success":
          this.handleAuthSuccess(type, data);
          break;

        case "pong":
          // Handle pong response
          break;

        case "order_update":
        case "order_status_changed":
          this.triggerCallback(type, "orderUpdate", data);
          break;

        case "payment_initiated":
        case "payment_processed":
        case "payment_verified":
          this.triggerCallback(type, "paymentUpdate", data);
          break;

        case "error":
          this.handleError(type, new Error(data.message));
          break;

        default:
          this.triggerCallback(type, "message", data);
      }
    } catch (error) {
      console.error(`Failed to handle ${type} message:`, error);
      this.handleError(type, error);
    }
  }

  authenticate(type) {
    if (!this.authToken) {
      console.error("No auth token available");
      return;
    }

    console.log(`Authenticating ${type} WebSocket connection...`);

    try {
      this.send(type, {
        type: "authenticate",
        token: this.authToken,
        client: "customer",
        timestamp: new Date().toISOString(),
      });
    } catch (error) {
      console.error(`Authentication failed for ${type}:`, error);
      this.handleError(type, error);
    }
  }

  handleAuthSuccess(type, data) {
    console.log(`${type} WebSocket authenticated`);
    this.authenticated[type] = true;
    this.triggerCallback(type, "authenticated", data);

    // Flush any queued messages
    if (this.messageQueue[type].length > 0) {
      console.log(
        `Flushing queued ${type} messages:`,
        this.messageQueue[type].length
      );
      this.flushMessageQueue(type);
    }

    if (type === "order") {
      this.send(type, { type: "subscribe_orders" });
    }
  }

  flushMessageQueue(type) {
    while (this.messageQueue[type].length > 0) {
      const message = this.messageQueue[type].shift();
      this.send(type, message);
    }
  }

  send(type, data) {
    const socket = type === "order" ? this.orderSocket : this.paymentSocket;

    if (!socket || socket.readyState !== WebSocket.OPEN) {
      console.warn(`${type} WebSocket is not connected, queueing message`);
      this.messageQueue[type].push(data);

      if (!this.reconnectAttempts[type]) {
        this.scheduleReconnect(type);
      }
      return;
    }

    try {
      const message = JSON.stringify(data);
      socket.send(message);
    } catch (error) {
      console.error(`Error sending message on ${type} WebSocket:`, error);
      this.messageQueue[type].push(data);
      this.handleError(type, error);
    }
  }

  scheduleReconnect(type) {
    if (this.reconnectAttempts[type] >= this.maxReconnectAttempts) {
      console.error(`Max reconnection attempts reached for ${type}`);
      this.triggerCallback(type, "maxRetriesReached", {
        type,
        attempts: this.reconnectAttempts[type],
      });
      return;
    }

    const delay =
      this.reconnectDelay * Math.pow(2, this.reconnectAttempts[type]);
    console.log(`Scheduling ${type} reconnect in ${delay}ms`);

    setTimeout(() => {
      this.reconnectAttempts[type]++;
      const config = window.WS_CONFIG || {};
      const wsProtocol = window.location.protocol === "https:" ? "wss:" : "ws:";
      const host = config.host || window.location.hostname;
      const port =
        type === "order" ? config.port || "8080" : config.paymentPort || "8081";
      const path = config.path ? "/" + config.path.replace(/^\//, "") : "";

      this.initSocket(type, `${wsProtocol}//${host}:${port}${path}`).catch(
        (error) => {
          console.error(`Failed to reconnect ${type} socket:`, error);
          this.triggerCallback(type, "reconnectFailed", {
            error,
            attempt: this.reconnectAttempts[type],
          });
        }
      );
    }, delay);
  }

  pingConnections() {
    ["order", "payment"].forEach((type) => {
      const socket = type === "order" ? this.orderSocket : this.paymentSocket;
      if (socket && socket.readyState === WebSocket.OPEN) {
        try {
          this.send(type, { type: "ping" });
        } catch (error) {
          console.debug(`Failed to ping ${type} connection:`, error);
        }
      }
    });
  }

  on(type, event, callback) {
    if (!this.callbacks[type].has(event)) {
      this.callbacks[type].set(event, new Set());
    }
    this.callbacks[type].get(event).add(callback);
  }

  off(type, event, callback) {
    if (this.callbacks[type].has(event)) {
      this.callbacks[type].get(event).delete(callback);
    }
  }

  triggerCallback(type, event, data = null) {
    const callbacks = this.callbacks[type].get(event);
    if (callbacks) {
      callbacks.forEach((callback) => {
        try {
          callback(data);
        } catch (error) {
          console.error(`Error in ${type} ${event} callback:`, error);
        }
      });
    }
  }

  disconnect() {
    if (this.socket) {
      this.socket.close();
      this.initialized = false;
      console.log("Customer WebSocket manually disconnected");
    }
  }

  destroy() {
    clearInterval(this.pingInterval);

    ["order", "payment"].forEach((type) => {
      const socket = type === "order" ? this.orderSocket : this.paymentSocket;
      if (socket) {
        try {
          socket.close(1000, "Connection closed by user");
        } catch (error) {
          console.error(`Error closing ${type} socket:`, error);
        }
      }
    });

    this.orderSocket = null;
    this.paymentSocket = null;
    this.initialized = false;
    this.messageQueue.order = [];
    this.messageQueue.payment = [];
    this.callbacks.order.clear();
    this.callbacks.payment.clear();
  }

  static initialize() {
    if (!window.wsHandler) {
      window.wsHandler = new WebSocketHandler();

      const metaToken = document.querySelector(
        'meta[name="auth-token"]'
      )?.content;
      const config = window.WS_CONFIG || {};
      const token = metaToken || config.token;

      if (token) {
        window.wsHandler.init(token).catch((error) => {
          console.error("Failed to initialize WebSocket handler:", error);
        });
      } else {
        console.error("No authentication token found");
      }
    }
    return window.wsHandler;
  }
}

// Optionally expose a global disconnect function
window.customerDisconnectWebSocket = function () {
  if (window.wsHandler) {
    window.wsHandler.disconnect();
  }
};

// Initialize when document is ready
document.addEventListener("DOMContentLoaded", () =>
  WebSocketHandler.initialize()
);
