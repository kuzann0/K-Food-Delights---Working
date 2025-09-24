/**
 * WebSocket Manager for crew dashboard
 * Handles WebSocket connections, authentication, and message routing
 */
class WebSocketManager {
  constructor(config) {
    this.config = config;
    this.ws = null;
    this.reconnectAttempts = 0;
    this.authenticated = false;
    this.eventHandlers = new Map();
    this.messageQueue = [];
  }

  /**
   * Initialize WebSocket connection
   */
  async connect() {
    if (this.ws?.readyState === WebSocket.CONNECTING) {
      console.log("WebSocket connection already in progress");
      return;
    }

    const protocol = window.location.protocol === "https:" ? "wss:" : "ws:";
    const wsUrl = `${protocol}//${this.config.host}:${this.config.port}${
      this.config.path || ""
    }`;

    try {
      this.ws = new WebSocket(wsUrl);
      this.setupEventHandlers();

      // Wait for connection to establish
      await new Promise((resolve, reject) => {
        this.ws.onopen = () => {
          console.log("WebSocket connection established");
          this.reconnectAttempts = 0;
          resolve();
        };
        this.ws.onerror = (error) => {
          reject(new Error("WebSocket connection failed"));
        };
      });

      // Authenticate after connection
      await this.authenticate();
    } catch (error) {
      console.error("WebSocket connection error:", error);
      this.handleReconnection();
      throw error;
    }
  }

  /**
   * Set up WebSocket event handlers
   */
  setupEventHandlers() {
    this.ws.onmessage = (event) => {
      try {
        const data = JSON.parse(event.data);
        this.handleMessage(data);
      } catch (error) {
        console.error("Error handling WebSocket message:", error);
      }
    };

    this.ws.onerror = (error) => {
      console.error("WebSocket error:", error);
      this.triggerEvent("error", error);
    };

    this.ws.onclose = () => {
      console.log("WebSocket connection closed");
      this.authenticated = false;
      this.handleReconnection();
    };
  }

  /**
   * Authenticate with the WebSocket server
   */
  async authenticate() {
    if (!this.ws || this.ws.readyState !== WebSocket.OPEN) {
      throw new Error("WebSocket not connected");
    }

    const authMessage = {
      type: "authenticate",
      token: window.WS_AUTH_TOKEN,
    };

    try {
      await this.send(authMessage);
      this.authenticated = true;
      console.log("WebSocket authenticated");
      this.flushMessageQueue();
    } catch (error) {
      console.error("Authentication failed:", error);
      throw error;
    }
  }

  /**
   * Handle incoming messages
   */
  handleMessage(data) {
    if (data.type === "auth_success") {
      this.authenticated = true;
      this.triggerEvent("authenticated", data);
      return;
    }

    if (this.eventHandlers.has(data.type)) {
      this.eventHandlers.get(data.type).forEach((handler) => {
        try {
          handler(data.payload || data);
        } catch (error) {
          console.error(`Error in ${data.type} handler:`, error);
        }
      });
    }
  }

  /**
   * Handle reconnection attempts
   */
  handleReconnection() {
    if (this.reconnectAttempts >= this.config.maxReconnectAttempts) {
      console.error("Max reconnection attempts reached");
      this.triggerEvent("maxReconnectAttemptsReached");
      return;
    }

    this.reconnectAttempts++;
    const delay =
      this.config.reconnectInterval * Math.pow(2, this.reconnectAttempts - 1);

    console.log(
      `Reconnecting in ${delay}ms... (Attempt ${this.reconnectAttempts})`
    );

    setTimeout(() => {
      this.connect().catch((error) => {
        console.error("Reconnection failed:", error);
      });
    }, delay);
  }

  /**
   * Send a message through the WebSocket
   */
  async send(data) {
    if (!this.ws || this.ws.readyState !== WebSocket.OPEN) {
      this.messageQueue.push(data);
      throw new Error("WebSocket not connected");
    }

    if (!this.authenticated && data.type !== "authenticate") {
      this.messageQueue.push(data);
      throw new Error("Not authenticated");
    }

    try {
      this.ws.send(JSON.stringify(data));
    } catch (error) {
      console.error("Error sending message:", error);
      throw error;
    }
  }

  /**
   * Flush queued messages after reconnection/authentication
   */
  flushMessageQueue() {
    while (this.messageQueue.length > 0) {
      const message = this.messageQueue.shift();
      this.send(message).catch((error) => {
        console.error("Error sending queued message:", error);
        this.messageQueue.unshift(message);
      });
    }
  }

  /**
   * Register an event handler
   */
  on(eventType, handler) {
    if (!this.eventHandlers.has(eventType)) {
      this.eventHandlers.set(eventType, new Set());
    }
    this.eventHandlers.get(eventType).add(handler);
  }

  /**
   * Remove an event handler
   */
  off(eventType, handler) {
    if (this.eventHandlers.has(eventType)) {
      this.eventHandlers.get(eventType).delete(handler);
    }
  }

  /**
   * Trigger event handlers
   */
  triggerEvent(eventType, data) {
    if (this.eventHandlers.has(eventType)) {
      this.eventHandlers.get(eventType).forEach((handler) => {
        try {
          handler(data);
        } catch (error) {
          console.error(`Error in ${eventType} handler:`, error);
        }
      });
    }
  }

  /**
   * Close the WebSocket connection
   */
  close() {
    if (this.ws) {
      this.ws.close();
    }
  }
}
