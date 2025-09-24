// websocket-handler.js

class WebSocketHandler {
  constructor(config = {}) {
    // Configuration with defaults
    this.config = {
      reconnect: {
        maxAttempts: 10,
        initialDelay: 1000,
        maxDelay: 30000,
        backoff: 1.5,
        resetTimer: 60000,
      },
      heartbeat: {
        interval: 30000,
        timeout: 5000,
      },
      ...config,
    };

    this.ws = null;
    this.reconnectAttempts = 0;
    this.reconnectTimeout = null;
    this.messageQueue = [];
    this.isConnected = false;
    this.eventListeners = new Map();
    this.heartbeatInterval = null;
    this.lastHeartbeat = null;
    this.authenticated = false;

    // Bind methods
    this.handleReconnect = this.handleReconnect.bind(this);
    this.processMessageQueue = this.processMessageQueue.bind(this);
    this.sendHeartbeat = this.sendHeartbeat.bind(this);

    this.init();
  }

  init() {
    this.connect();
  }

  async connect() {
    if (this.ws?.readyState === WebSocket.CONNECTING) {
      return; // Already trying to connect
    }

    try {
      this.updateConnectionStatus("connecting");

      // Reset reconnection attempts after successful connection for specified time
      if (this.reconnectResetTimer) {
        clearTimeout(this.reconnectResetTimer);
      }

      this.reconnectResetTimer = setTimeout(() => {
        this.reconnectAttempts = 0;
      }, this.config.reconnect.resetTimer);

      // Get config from server
      const response = await fetch("/api/get-ajax-config.php");
      if (!response.ok) throw new Error("Failed to fetch WebSocket config");

      const config = await response.json();
      const protocol = config.server.protocol;
      const host = config.server.host;
      const port = config.server.port;
      const wsUrl = `${protocol}://${host}:${port}/ws`;

      this.ws = new WebSocket(wsUrl);
      this.setupEventHandlers();

      // Set connection timeout
      const connectionTimeout = setTimeout(() => {
        if (this.ws.readyState !== WebSocket.OPEN) {
          this.ws.close();
          throw new Error("Connection timeout");
        }
      }, this.config.heartbeat.timeout);

      // Wait for connection
      await new Promise((resolve, reject) => {
        this.ws.onopen = () => {
          clearTimeout(connectionTimeout);
          resolve();
        };
        this.ws.onerror = (error) => {
          clearTimeout(connectionTimeout);
          reject(error);
        };
      });
    } catch (error) {
      console.error("WebSocket connection failed:", error);
      this.updateConnectionStatus("error");
      await this.handleReconnect();
    }
  }

  setupEventHandlers() {
    this.ws.onopen = () => {
      console.log("✅ WebSocket connected");
      this.isConnected = true;
      this.reconnectAttempts = 0;
      this.updateConnectionStatus("connected");

      // Process any queued messages
      this.processMessageQueue();
      this.emit("connected");

      // Start heartbeat
      this.startHeartbeat();

      // Send auth if we have credentials
      if (this.config.auth) {
        this.authenticate(this.config.auth);
      }
    };

    this.ws.onclose = () => {
      console.warn("⚠️ WebSocket closed");
      this.isConnected = false;

      this.stopHeartbeat();
      this.handleReconnect();
      this.emit("disconnected");
    };

    this.ws.onerror = (error) => {
      console.error("❌ WebSocket error:", error);
      this.emit("error", error);
    };

    this.ws.onmessage = (event) => {
      try {
        let data;
        try {
          data = JSON.parse(event.data);
        } catch (jsonError) {
          // Not JSON → wrap as plain text
          data = { type: "text", payload: event.data };
        }

        // If server reports an error, emit separately
        if (data.type === "error") {
          console.warn("⚠️ Server error message:", data.message);
          this.emit("serverError", data);
          return;
        }

        this.emit("message", data);
      } catch (error) {
        console.error("Error processing message:", error, "Raw:", event.data);
        this.emit("error", error);
      }
    };
  }

  handleReconnect() {
    if (this.reconnectTimeout) {
      return; // Already attempting to reconnect
    }

    if (this.reconnectAttempts >= this.config.reconnect.maxAttempts) {
      this.updateConnectionStatus("failed");
      this.emit("connectionFailed", "Max reconnection attempts reached");
      return;
    }

    this.reconnectAttempts++;
    const delay = Math.min(
      this.config.reconnect.initialDelay *
        Math.pow(this.config.reconnect.backoff, this.reconnectAttempts - 1),
      this.config.reconnect.maxDelay
    );

    this.updateConnectionStatus("reconnecting");
    this.emit("reconnecting", { attempt: this.reconnectAttempts, delay });

    this.reconnectTimeout = setTimeout(async () => {
      this.reconnectTimeout = null;
      try {
        await this.connect();
      } catch (error) {
        console.error("Reconnection failed:", error);
        this.handleReconnect();
      }
    }, delay);
  }

  startHeartbeat() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
    }

    this.heartbeatInterval = setInterval(() => {
      if (this.isConnected) {
        this.sendHeartbeat();
      }
    }, this.config.heartbeat.interval);
  }

  sendHeartbeat() {
    try {
      this.send({ type: "heartbeat", timestamp: Date.now() });
      this.lastHeartbeat = Date.now();

      // Check for heartbeat response timeout
      setTimeout(() => {
        const now = Date.now();
        if (
          this.lastHeartbeat &&
          now - this.lastHeartbeat > this.config.heartbeat.timeout
        ) {
          console.warn("Heartbeat timeout, reconnecting...");
          this.ws.close();
        }
      }, this.config.heartbeat.timeout);
    } catch (error) {
      console.error("Failed to send heartbeat:", error);
      this.ws.close();
    }
  }

  stopHeartbeat() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
      this.heartbeatInterval = null;
    }
  }

  processMessageQueue() {
    if (!this.isConnected || !this.authenticated) {
      return;
    }

    while (this.messageQueue.length > 0) {
      const message = this.messageQueue.shift();
      try {
        this.ws.send(JSON.stringify(message));
      } catch (error) {
        console.error("Failed to send queued message:", error);
        // Re-queue the message if it's important
        if (message.important) {
          this.messageQueue.unshift(message);
        }
        break;
      }
    }
  }

  authenticate(credentials) {
    const authMessage = {
      type: "auth",
      ...credentials,
      timestamp: Date.now(),
    };

    this.send(authMessage);
  }

  send(message) {
    if (!this.isConnected) {
      // Queue message for later
      this.messageQueue.push(message);
      return;
    }

    try {
      this.ws.send(JSON.stringify(message));
    } catch (error) {
      console.error("Failed to send message:", error);
      this.messageQueue.push(message);
      this.ws.close();
    }
  }

  updateConnectionStatus(status) {
    this.emit("connectionStatus", status);

    // Update UI if the status indicator exists
    const statusIndicator = document.getElementById("connection-status");
    if (statusIndicator) {
      const statusConfig = {
        connecting: { text: "🟡 Connecting...", class: "connecting" },
        connected: { text: "🟢 Connected", class: "connected" },
        disconnected: { text: "🔴 Disconnected", class: "disconnected" },
        reconnecting: { text: "🟡 Reconnecting...", class: "reconnecting" },
        error: { text: "❌ Connection Error", class: "error" },
        failed: { text: "⛔ Connection Failed", class: "failed" },
      };

      const config = statusConfig[status] || statusConfig.error;
      statusIndicator.textContent = config.text;
      statusIndicator.className = `connection-status ${config.class}`;
    }
  }

  close() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
    }
    if (this.reconnectTimeout) {
      clearTimeout(this.reconnectTimeout);
    }
    if (this.ws) {
      this.ws.close();
    }
  }

  send(message) {
    const messageStr =
      typeof message === "string" ? message : JSON.stringify(message);

    if (this.isConnected && this.ws.readyState === WebSocket.OPEN) {
      this.ws.send(messageStr);
    } else {
      console.log("⏳ Queued message:", messageStr);
      this.messageQueue.push(messageStr);
    }
  }

  processMessageQueue() {
    while (this.messageQueue.length > 0) {
      const message = this.messageQueue.shift();
      this.send(message);
    }
  }

  on(event, callback) {
    if (!this.eventListeners.has(event)) {
      this.eventListeners.set(event, []);
    }
    this.eventListeners.get(event).push(callback);
  }

  emit(event, data) {
    const listeners = this.eventListeners.get(event);
    if (listeners) {
      listeners.forEach((callback) => callback(data));
    }
  }

  close() {
    if (this.ws) {
      this.ws.close();
    }
    this.stopHeartbeat();
  }
}

// Export singleton instance
const wsHandler = new WebSocketHandler();
module.exports = wsHandler;
