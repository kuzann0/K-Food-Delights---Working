// Core WebSocket Client for KFood Delights
class KFoodWebSocket {
  constructor(config = {}) {
    this.config = {
      host: config.host || window.location.hostname,
      port: config.port || (window.location.protocol === "https:" ? 443 : 8080),
      protocol: window.location.protocol === "https:" ? "wss" : "ws",
      endpoint: config.endpoint || "/ws",
      reconnectAttempts: config.reconnectAttempts || 5,
      reconnectInterval: config.reconnectInterval || 5000,
      debug: config.debug || false,
    };

    this.handlers = new Map();
    this.ws = null;
    this.reconnectTimer = null;
    this.connectionAttempts = 0;
    this.isAuthenticated = false;

    // Bind methods
    this.connect = this.connect.bind(this);
    this.handleMessage = this.handleMessage.bind(this);
    this.reconnect = this.reconnect.bind(this);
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
      await this.connect();

      return true;
    } catch (error) {
      console.error("WebSocket initialization failed:", error);
      this.scheduleReconnect();
      return false;
    }
  }

  async connect() {
    if (this.ws && this.ws.readyState === WebSocket.OPEN) {
      return true;
    }

    const url = `${this.config.protocol}://${this.config.host}:${this.config.port}${this.config.endpoint}`;

    return new Promise((resolve, reject) => {
      try {
        this.ws = new WebSocket(url);

        this.ws.onopen = () => {
          this.log("Connected to WebSocket server");
          this.connectionAttempts = 0;

          // Authenticate
          this.send({
            type: "auth",
            token: this.token,
          });

          resolve(true);
        };

        this.ws.onmessage = this.handleMessage;

        this.ws.onclose = () => {
          this.log("WebSocket connection closed");
          this.isAuthenticated = false;
          this.scheduleReconnect();
        };

        this.ws.onerror = (error) => {
          this.log("WebSocket error:", error);
          reject(error);
        };
      } catch (error) {
        this.log("WebSocket connection failed:", error);
        reject(error);
      }
    });
  }

  handleMessage(event) {
    try {
      const message = JSON.parse(event.data);

      if (!message.type) {
        throw new Error("Invalid message format");
      }

      // Handle authentication response
      if (message.type === "auth_success") {
        this.isAuthenticated = true;
        this.emit("authenticated", message);
        return;
      }

      // Route message to handlers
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

  send(data) {
    if (!this.ws || this.ws.readyState !== WebSocket.OPEN) {
      console.warn("WebSocket not connected");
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

      this.reconnectTimer = setTimeout(async () => {
        this.reconnectTimer = null;
        try {
          await this.connect();
        } catch (error) {
          this.log("Reconnection failed:", error);
        }
      }, delay);
    } else {
      this.emit("max_reconnects_reached");
    }
  }

  disconnect() {
    if (this.reconnectTimer) {
      clearTimeout(this.reconnectTimer);
      this.reconnectTimer = null;
    }

    if (this.ws) {
      this.ws.close();
    }
  }

  log(...args) {
    if (this.config.debug) {
      console.log("[WebSocket]", ...args);
    }
  }
}
