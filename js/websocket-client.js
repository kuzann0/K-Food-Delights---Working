class WebSocketClient {
  constructor(role) {
    this.socket = null;
    this.role = role;
    this.isConnected = false;
    this.reconnectAttempts = 0;
    this.maxReconnectAttempts = 5;
    this.listeners = new Map();

    this.connect();
  }

  connect() {
    try {
      this.socket = new WebSocket("ws://localhost:8080");

      this.socket.onopen = () => {
        console.log("WebSocket Connected");
        this.isConnected = true;
        this.reconnectAttempts = 0;

        // Send authentication
        this.authenticate();
      };

      this.socket.onclose = () => {
        console.log("WebSocket Disconnected");
        this.isConnected = false;
        this.handleReconnect();
      };

      this.socket.onerror = (error) => {
        console.error("WebSocket Error:", error);
      };

      this.socket.onmessage = (event) => {
        this.handleMessage(event.data);
      };
    } catch (error) {
      console.error("WebSocket Connection Error:", error);
      this.handleReconnect();
    }
  }

  authenticate() {
    // Get token from localStorage or session
    const token =
      localStorage.getItem("authToken") || sessionStorage.getItem("authToken");

    if (!token) {
      console.error("No authentication token found");
      return;
    }

    this.send({
      type: "auth",
      token: token,
      role: this.role,
    });
  }

  handleReconnect() {
    if (this.reconnectAttempts < this.maxReconnectAttempts) {
      this.reconnectAttempts++;
      console.log(
        `Attempting to reconnect (${this.reconnectAttempts}/${this.maxReconnectAttempts})...`
      );

      setTimeout(() => {
        this.connect();
      }, 3000 * this.reconnectAttempts); // Exponential backoff
    } else {
      console.error("Max reconnection attempts reached");
    }
  }

  handleMessage(data) {
    try {
      const message = JSON.parse(data);

      if (!message.type) {
        console.error("Invalid message format:", message);
        return;
      }

      // Handle authentication response
      if (message.type === "auth_success") {
        console.log("Authentication successful");
        return;
      }

      if (message.type === "auth_error") {
        console.error("Authentication failed:", message.message);
        return;
      }

      // Notify all listeners for this message type
      const listeners = this.listeners.get(message.type) || [];
      listeners.forEach((callback) => {
        try {
          callback(message);
        } catch (error) {
          console.error("Error in message listener:", error);
        }
      });
    } catch (error) {
      console.error("Error parsing message:", error);
    }
  }

  send(data) {
    if (!this.isConnected) {
      console.error("Cannot send message: WebSocket is not connected");
      return;
    }

    try {
      this.socket.send(JSON.stringify(data));
    } catch (error) {
      console.error("Error sending message:", error);
    }
  }

  on(type, callback) {
    if (!this.listeners.has(type)) {
      this.listeners.set(type, []);
    }
    this.listeners.get(type).push(callback);
  }

  off(type, callback) {
    if (!this.listeners.has(type)) return;

    const listeners = this.listeners.get(type);
    const index = listeners.indexOf(callback);

    if (index !== -1) {
      listeners.splice(index, 1);
    }
  }

  close() {
    if (this.socket) {
      this.socket.close();
    }
  }
}
