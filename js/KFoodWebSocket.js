class KFoodWebSocket {
  constructor(role) {
    this.role = role;
    this.handlers = new Map();
    this.reconnectAttempts = 0;
    this.maxReconnectAttempts = 5;
    this.reconnectDelay = 5000;
    this.token = this.getAuthToken();
    this.connect();
  }

  getAuthToken() {
    return (
      document.querySelector('meta[name="auth-token"]')?.content ||
      sessionStorage.getItem("auth-token") ||
      localStorage.getItem("auth-token")
    );
  }

  connect() {
    try {
      const url = `ws://localhost:8080/ws?token=${this.token}&role=${this.role}`;
      this.ws = new WebSocket(url);

      this.ws.onopen = () => {
        console.log("WebSocket Connected");
        this.reconnectAttempts = 0;
        this.updateStatus(true);
      };

      this.ws.onclose = () => {
        console.log("WebSocket Disconnected");
        this.updateStatus(false);
        this.handleReconnect();
      };

      this.ws.onerror = (error) => {
        console.error("WebSocket Error:", error);
        this.updateStatus(false, error.message);
      };

      this.ws.onmessage = (event) => {
        try {
          const data = JSON.parse(event.data);
          this.handleMessage(data);
        } catch (e) {
          console.error("Message parsing error:", e);
        }
      };
    } catch (error) {
      console.error("Connection error:", error);
      this.handleReconnect();
    }
  }

  handleReconnect() {
    if (this.reconnectAttempts < this.maxReconnectAttempts) {
      this.reconnectAttempts++;
      const delay = Math.min(1000 * Math.pow(2, this.reconnectAttempts), 30000);

      console.log(
        `Reconnecting in ${delay / 1000} seconds... (Attempt ${
          this.reconnectAttempts
        })`
      );

      setTimeout(() => this.connect(), delay);
    } else {
      console.error("Max reconnection attempts reached");
      this.updateStatus(false, "Connection failed");
    }
  }

  updateStatus(isConnected, error = null) {
    // Update UI connection indicator
    const statusEl = document.getElementById("ws-status");
    if (statusEl) {
      statusEl.className = `connection-status ${
        isConnected ? "connected" : "disconnected"
      }`;
      statusEl.textContent = isConnected ? "Connected" : "Disconnected";
      if (error) {
        statusEl.title = error;
      }
    }

    // Trigger status change handlers
    this.handleMessage({
      type: "connection_status",
      data: { connected: isConnected, error },
    });
  }

  handleMessage(message) {
    const handlers = this.handlers.get(message.type) || [];
    handlers.forEach((handler) => {
      try {
        handler(message.data, message);
      } catch (e) {
        console.error(`Handler error for ${message.type}:`, e);
      }
    });
  }

  on(eventType, handler) {
    if (!this.handlers.has(eventType)) {
      this.handlers.set(eventType, new Set());
    }
    this.handlers.get(eventType).add(handler);
  }

  off(eventType, handler) {
    const handlers = this.handlers.get(eventType);
    if (handlers) {
      handlers.delete(handler);
    }
  }

  emit(type, data) {
    if (this.ws.readyState === WebSocket.OPEN) {
      const message = {
        type,
        data,
        timestamp: new Date().toISOString(),
      };
      this.ws.send(JSON.stringify(message));
      return true;
    }
    console.warn("WebSocket not connected, message not sent:", { type, data });
    return false;
  }
}
