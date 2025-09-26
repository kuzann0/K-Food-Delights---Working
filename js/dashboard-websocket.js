class DashboardWebSocket {
  constructor(role) {
    this.ws = null;
    this.role = role;
    this.reconnectAttempts = 0;
    this.maxReconnectAttempts = 5;
    this.reconnectTimeout = null;
    this.handlers = new Map();
    this.connect();
  }

  connect() {
    try {
      // Get auth token from your session/storage
      const authToken =
        document.querySelector('meta[name="auth-token"]')?.content ||
        sessionStorage.getItem("auth-token");

      this.ws = new WebSocket(
        `ws://127.0.0.1:8080/ws?token=${authToken}&role=${this.role}`
      );

      this.ws.onopen = () => {
        console.log("WebSocket Connected");
        this.reconnectAttempts = 0;
        this.updateConnectionStatus(true);

        // Send authentication
        this.ws.send(
          JSON.stringify({
            type: "authenticate",
            token: authToken,
            role: this.role,
            timestamp: Date.now(),
          })
        );
      };

      this.ws.onclose = () => {
        console.log("WebSocket Disconnected");
        this.updateConnectionStatus(false);
        this.handleReconnect();
      };

      this.ws.onerror = (error) => {
        console.error("WebSocket Error:", error);
        this.updateConnectionStatus(false, error.message);
      };

      this.ws.onmessage = (event) => {
        try {
          const data = JSON.parse(event.data);
          this.handleMessage(data);
        } catch (e) {
          console.error("Invalid message received:", e);
        }
      };
    } catch (error) {
      console.error("WebSocket connection error:", error);
      this.handleReconnect();
    }
  }

  updateConnectionStatus(isConnected, error = null) {
    // Update UI connection indicator if it exists
    const statusIndicator = document.getElementById("ws-status");
    if (statusIndicator) {
      statusIndicator.className = `connection-status ${
        isConnected ? "connected" : "disconnected"
      }`;
      statusIndicator.textContent = isConnected ? "Connected" : "Disconnected";
      if (error) {
        statusIndicator.title = `Error: ${error}`;
      }
    }
  }

  handleReconnect() {
    if (this.reconnectAttempts < this.maxReconnectAttempts) {
      this.reconnectAttempts++;
      const delay = Math.min(1000 * Math.pow(2, this.reconnectAttempts), 30000);

      clearTimeout(this.reconnectTimeout);
      this.reconnectTimeout = setTimeout(() => {
        console.log(`Reconnecting... Attempt ${this.reconnectAttempts}`);
        this.connect();
      }, delay);
    }
  }

  handleMessage(data) {
    const { type } = data;

    if (this.handlers.has(type)) {
      this.handlers.get(type).forEach((handler) => {
        try {
          handler(data);
        } catch (e) {
          console.error(`Error in ${type} handler:`, e);
        }
      });
    }
  }

  on(eventType, handler) {
    if (!this.handlers.has(eventType)) {
      this.handlers.set(eventType, new Set());
    }
    this.handlers.get(eventType).add(handler);
  }

  off(eventType, handler) {
    if (this.handlers.has(eventType)) {
      this.handlers.get(eventType).delete(handler);
    }
  }

  send(data) {
    if (this.ws && this.ws.readyState === WebSocket.OPEN) {
      this.ws.send(JSON.stringify(data));
      return true;
    }
    console.warn("WebSocket not connected. Message not sent:", data);
    return false;
  }
}
