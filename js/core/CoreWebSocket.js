/**
 * Core WebSocket Module
 * Provides a unified WebSocket implementation for all modules
 */

class CoreWebSocket {
  static RECONNECT_DELAY_MS = 2000;
  static MAX_RECONNECT_ATTEMPTS = 5;
  static HEARTBEAT_INTERVAL_MS = 30000;

  constructor(config) {
    this.config = {
      protocol: window.location.protocol === "https:" ? "wss:" : "ws:",
      host: window.location.hostname || "127.0.0.1",
      port: config?.port || 8080,
      endpoint: config?.endpoint || "/ws",
      auth: config?.auth || null,
    };

    this.ws = null;
    this.reconnectAttempts = 0;
    this.messageQueue = [];
    this.eventHandlers = new Map();
    this.connectionStatus = {
      element: this.createStatusIndicator(),
      set: this.updateConnectionStatus.bind(this),
    };

    this.heartbeatInterval = null;
    this.init();
  }

  createStatusIndicator() {
    const indicator = document.createElement("div");
    indicator.id = "ws-status-indicator";
    indicator.style.cssText = `
            position: fixed;
            top: 10px;
            right: 10px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: gray;
            transition: background-color 0.3s;
            z-index: 9999;
        `;
    document.body.appendChild(indicator);
    return indicator;
  }

  updateConnectionStatus(status) {
    const colors = {
      connecting: "orange",
      connected: "green",
      disconnected: "red",
      error: "darkred",
    };
    this.connectionStatus.element.style.backgroundColor =
      colors[status] || "gray";
  }

  getWebSocketUrl() {
    const { protocol, host, port, endpoint } = this.config;
    return `${protocol}//${host}:${port}${endpoint}`;
  }

  init() {
    this.connect();
  }

  async connect() {
    if (this.ws?.readyState === WebSocket.CONNECTING) {
      console.log("Connection already in progress");
      return;
    }

    try {
      this.connectionStatus.set("connecting");
      this.ws = new WebSocket(this.getWebSocketUrl());
      this.setupEventHandlers();

      // Setup authentication if provided
      if (this.config.auth) {
        await this.authenticate();
      }

      this.startHeartbeat();
    } catch (error) {
      console.error("WebSocket connection error:", error);
      this.handleReconnect();
    }
  }

  async authenticate() {
    if (!this.ws || this.ws.readyState !== WebSocket.OPEN) {
      throw new Error("Cannot authenticate: WebSocket not connected");
    }

    return new Promise((resolve, reject) => {
      const authTimeout = setTimeout(() => {
        reject(new Error("Authentication timeout"));
      }, 5000);

      this.once("auth_response", (response) => {
        clearTimeout(authTimeout);
        if (response.success) {
          resolve();
        } else {
          reject(new Error(response.message || "Authentication failed"));
        }
      });

      this.send({
        type: "auth",
        token: this.config.auth,
      });
    });
  }

  setupEventHandlers() {
    this.ws.onopen = () => {
      console.log("WebSocket connected");
      this.connectionStatus.set("connected");
      this.reconnectAttempts = 0;
      this.processMessageQueue();
      this.emit("open");
    };

    this.ws.onclose = () => {
      console.log("WebSocket closed");
      this.connectionStatus.set("disconnected");
      this.clearHeartbeat();
      this.handleReconnect();
      this.emit("close");
    };

    this.ws.onerror = (error) => {
      console.error("WebSocket error:", error);
      this.connectionStatus.set("error");
      this.emit("error", error);
    };

    this.ws.onmessage = (event) => {
      try {
        const data = JSON.parse(event.data);
        if (data.type === "pong") {
          return; // Handle heartbeat response silently
        }
        this.emit(data.type, data.payload);
      } catch (error) {
        console.error("Error parsing message:", error);
        this.emit("error", { type: "parse_error", error });
      }
    };
  }

  handleReconnect() {
    if (this.reconnectAttempts >= CoreWebSocket.MAX_RECONNECT_ATTEMPTS) {
      console.error("Max reconnection attempts reached");
      this.emit("max_reconnect_attempts");
      return;
    }

    this.reconnectAttempts++;
    const delay = this.reconnectAttempts * CoreWebSocket.RECONNECT_DELAY_MS;
    console.log(
      `Reconnecting (${this.reconnectAttempts}/${CoreWebSocket.MAX_RECONNECT_ATTEMPTS}) in ${delay}ms...`
    );

    setTimeout(() => this.connect(), delay);
  }

  startHeartbeat() {
    this.clearHeartbeat();
    this.heartbeatInterval = setInterval(() => {
      if (this.ws?.readyState === WebSocket.OPEN) {
        this.send({ type: "ping", timestamp: Date.now() });
      }
    }, CoreWebSocket.HEARTBEAT_INTERVAL_MS);
  }

  clearHeartbeat() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
      this.heartbeatInterval = null;
    }
  }

  send(data) {
    const message = typeof data === "string" ? data : JSON.stringify(data);

    if (this.ws?.readyState === WebSocket.OPEN) {
      try {
        this.ws.send(message);
        return true;
      } catch (error) {
        console.error("Error sending message:", error);
        this.messageQueue.push(message);
        return false;
      }
    } else {
      this.messageQueue.push(message);
      return false;
    }
  }

  processMessageQueue() {
    while (this.messageQueue.length > 0) {
      const message = this.messageQueue.shift();
      this.send(message);
    }
  }

  on(event, callback) {
    if (!this.eventHandlers.has(event)) {
      this.eventHandlers.set(event, new Set());
    }
    this.eventHandlers.get(event).add(callback);
    return () => this.off(event, callback);
  }

  once(event, callback) {
    const wrapper = (...args) => {
      this.off(event, wrapper);
      callback(...args);
    };
    return this.on(event, wrapper);
  }

  off(event, callback) {
    const handlers = this.eventHandlers.get(event);
    if (handlers) {
      handlers.delete(callback);
    }
  }

  emit(event, data) {
    const handlers = this.eventHandlers.get(event);
    if (handlers) {
      handlers.forEach((callback) => {
        try {
          callback(data);
        } catch (error) {
          console.error(`Error in ${event} handler:`, error);
        }
      });
    }
  }

  disconnect() {
    this.clearHeartbeat();
    if (this.ws) {
      this.ws.close();
      this.ws = null;
    }
  }
}

// Export as singleton or constructor based on environment
if (typeof module !== "undefined" && module.exports) {
  module.exports = CoreWebSocket;
} else {
  window.CoreWebSocket = CoreWebSocket;
}
