const {
  WS_SERVER_URL,
  WS_RECONNECT_INTERVAL,
  WS_MAX_RECONNECT_ATTEMPTS,
} = require("./websocket-config");

class WebSocketClient {
  constructor() {
    this.ws = null;
    this.reconnectAttempts = 0;
    this.messageHandlers = new Set();
    this.initializeConnection();
  }

  initializeConnection() {
    try {
      this.ws = new WebSocket(WS_SERVER_URL);
      this.setupEventHandlers();
    } catch (error) {
      console.error("Error initializing WebSocket connection:", error);
      this.handleReconnection();
    }
  }

  setupEventHandlers() {
    this.ws.onopen = () => {
      console.log("WebSocket connection established");
      this.reconnectAttempts = 0;
    };

    this.ws.onmessage = (event) => {
      try {
        const data = JSON.parse(event.data);
        this.messageHandlers.forEach((handler) => handler(data));
      } catch (error) {
        console.error("Error parsing WebSocket message:", error);
      }
    };

    this.ws.onerror = (event) => {
      console.log("WebSocket error:", event);
    };

    this.ws.onclose = () => {
      console.log("WebSocket connection closed");
      this.handleReconnection();
    };
  }

  handleReconnection() {
    if (this.reconnectAttempts < WS_MAX_RECONNECT_ATTEMPTS) {
      this.reconnectAttempts++;
      console.log(
        `Reconnecting in ${WS_RECONNECT_INTERVAL / 1000} seconds... (Attempt ${
          this.reconnectAttempts
        })`
      );

      setTimeout(() => {
        this.initializeConnection();
      }, WS_RECONNECT_INTERVAL);
    } else {
      console.error("Max reconnection attempts reached");
    }
  }

  addMessageHandler(handler) {
    this.messageHandlers.add(handler);
  }

  removeMessageHandler(handler) {
    this.messageHandlers.delete(handler);
  }

  sendMessage(message) {
    if (this.ws && this.ws.readyState === WebSocket.OPEN) {
      try {
        this.ws.send(JSON.stringify(message));
      } catch (error) {
        console.error("Error sending WebSocket message:", error);
      }
    } else {
      console.error("WebSocket is not connected");
    }
  }
}

// Create a singleton instance
const wsClient = new WebSocketClient();
module.exports = wsClient;
