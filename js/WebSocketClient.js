/**
 * WebSocket Client Manager
 * Handles WebSocket connections with automatic reconnection and message routing
 */
class WebSocketClient {
  constructor(config = {}) {
    this.config = {
      host: config.host || window.location.hostname,
      port: config.port || 8080,
      protocol: window.location.protocol === "https:" ? "wss" : "ws",
      endpoint: config.endpoint || "/ws",
      reconnectAttempts: config.reconnectAttempts || 5,
      reconnectInterval: config.reconnectInterval || 5000,
      heartbeatInterval: config.heartbeatInterval || 30000,
      debug: config.debug || false,
    };

    this.handlers = new Map();
    this.subscriptions = new Set();
    this.connectionAttempts = 0;
    this.heartbeatTimer = null;
    this.reconnectTimer = null;
    this.ws = null;
    this.token = null;

    // Bind methods
    this.connect = this.connect.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
    this.sendHeartbeat = this.sendHeartbeat.bind(this);
  }

  async initialize() {
    try {
      // Fetch WebSocket token
      const response = await fetch("/api/get-ws-token.php");
      const data = await response.json();

      if (!data.success || !data.token) {
        throw new Error("Failed to get WebSocket token");
      }

      this.token = data.token;
      this.connect();
    } catch (error) {
      console.error("WebSocket initialization failed:", error);
      this.scheduleReconnect();
    }
  }

  connect() {
    const url = `${this.config.protocol}://${this.config.host}:${this.config.port}${this.config.endpoint}`;

    try {
      this.ws = new WebSocket(url);

      this.ws.onopen = () => {
        this.connectionAttempts = 0;
        this.log("Connected to WebSocket server");

        // Authenticate
        this.send({
          type: "auth",
          token: this.token,
        });

        // Start heartbeat
        this.startHeartbeat();

        // Resubscribe to channels
        if (this.subscriptions.size > 0) {
          this.send({
            type: "subscribe",
            channels: Array.from(this.subscriptions),
          });
        }
      };

      this.ws.onmessage = this.handleMessage;

      this.ws.onclose = () => {
        this.log("WebSocket connection closed");
        this.stopHeartbeat();
        this.scheduleReconnect();
      };

      this.ws.onerror = (error) => {
        console.error("WebSocket error:", error);
      };
    } catch (error) {
      console.error("WebSocket connection failed:", error);
      this.scheduleReconnect();
    }
  }

  handleMessage(event) {
    try {
      const message = JSON.parse(event.data);

      if (!message.type) {
        throw new Error("Invalid message format");
      }

      // Handle system messages
      switch (message.type) {
        case "auth_success":
          this.log("Authentication successful");
          this.emit("authenticated", message);
          return;

        case "heartbeat_ack":
          this.log("Heartbeat acknowledged");
          return;

        case "error":
          console.error("WebSocket error:", message.message);
          this.emit("error", message);
          return;
      }

      // Route message to registered handlers
      if (this.handlers.has(message.type)) {
        this.handlers.get(message.type).forEach((handler) => {
          try {
            handler(message);
          } catch (error) {
            console.error(`Handler error for ${message.type}:`, error);
          }
        });
      }
    } catch (error) {
      console.error("Message handling error:", error);
    }
  }

  on(type, handler) {
    if (!this.handlers.has(type)) {
      this.handlers.set(type, new Set());
    }
    this.handlers.get(type).add(handler);
  }

  off(type, handler) {
    if (this.handlers.has(type)) {
      this.handlers.get(type).delete(handler);
    }
  }

  emit(type, data) {
    if (this.handlers.has(type)) {
      this.handlers.get(type).forEach((handler) => handler(data));
    }
  }

  subscribe(channels) {
    if (!Array.isArray(channels)) {
      channels = [channels];
    }

    channels.forEach((channel) => this.subscriptions.add(channel));

    if (this.isConnected()) {
      this.send({
        type: "subscribe",
        channels: channels,
      });
    }
  }

  unsubscribe(channels) {
    if (!Array.isArray(channels)) {
      channels = [channels];
    }

    channels.forEach((channel) => this.subscriptions.delete(channel));

    if (this.isConnected()) {
      this.send({
        type: "unsubscribe",
        channels: channels,
      });
    }
  }

  send(data) {
    if (!this.isConnected()) {
      console.warn("Cannot send message: WebSocket not connected");
      return false;
    }

    try {
      this.ws.send(JSON.stringify(data));
      return true;
    } catch (error) {
      console.error("Failed to send message:", error);
      return false;
    }
  }

  isConnected() {
    return this.ws && this.ws.readyState === WebSocket.OPEN;
  }

  startHeartbeat() {
    this.stopHeartbeat();
    this.heartbeatTimer = setInterval(
      this.sendHeartbeat,
      this.config.heartbeatInterval
    );
  }

  stopHeartbeat() {
    if (this.heartbeatTimer) {
      clearInterval(this.heartbeatTimer);
      this.heartbeatTimer = null;
    }
  }

  sendHeartbeat() {
    this.send({ type: "heartbeat" });
  }

  scheduleReconnect() {
    if (this.reconnectTimer) {
      return;
    }

    this.connectionAttempts++;

    if (this.connectionAttempts <= this.config.reconnectAttempts) {
      const delay = this.connectionAttempts * this.config.reconnectInterval;
      this.log(
        `Scheduling reconnection attempt ${this.connectionAttempts} in ${delay}ms`
      );

      this.reconnectTimer = setTimeout(() => {
        this.reconnectTimer = null;
        this.connect();
      }, delay);
    } else {
      console.error("Maximum reconnection attempts reached");
      this.emit("max_reconnects_reached");
    }
  }

  log(message) {
    if (this.config.debug) {
      console.log(`[WebSocket] ${message}`);
    }
  }

  disconnect() {
    this.stopHeartbeat();
    if (this.reconnectTimer) {
      clearTimeout(this.reconnectTimer);
      this.reconnectTimer = null;
    }
    if (this.ws) {
      this.ws.close();
    }
  }
}

// Export for module usage
if (typeof module !== "undefined" && module.exports) {
  module.exports = WebSocketClient;
}
